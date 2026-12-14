# Área restrita GR Scan — gestão, portal das clínicas, WhatsApp e Asaas — desenho

**Status:** aguardando aprovação · 13/12/2026

## 1. Por quê

Hoje o painel da GR Scan recebe orçamentos e controla preços, mas o resto da operação (agenda,
atendimentos, cobrança, nota fiscal, aviso de arquivos prontos, scan body usado) é feito à mão, no
WhatsApp e em planilhas. Objetivo: levar para uma área restrita, no próprio site, o que o Protea já
faz para clínicas — gestão completa para a equipe e um portal simples para as clínicas —, com
**WhatsApp automático** e **cobrança + NFS-e pelo Asaas**.

## 2. Decisões tomadas (13/12)

| Tema | Decisão |
|---|---|
| Quem acessa | Equipe GR Scan (painel interno) **e** clínicas (portal próprio) |
| WhatsApp | Envio automático pela Evolution API, como no Protea; número da GR Scan conectado por QR Code |
| Asaas | A GR Scan ainda não tem conta: tudo é construído e testado no **sandbox** do Asaas; vai ao ar depois que a conta (CNPJ 69.304.216/0001-47) e a NFS-e do Rio forem ativadas |
| Cobrança | Avulso: uma cobrança por atendimento. Parceira: fechamento mensal com os atendimentos do mês. **NF emitida sozinha quando o pagamento é confirmado** |
| Caminho | Ampliar o painel atual (PHP + SQLite fora do `public_html`, mesmo login e visual), trazendo e adaptando o código de Asaas e WhatsApp do Protea |

## 3. O que entra (módulos)

**Painel da equipe (`/admin`, login atual com 2FA)**
1. **Clínicas e dentistas** — cadastro (razão social, CNPJ/CPF, inscrição municipal, endereço, e-mail
   de NF, WhatsApp, região, modalidade avulso/parceira), dentistas da clínica, laboratórios parceiros.
2. **Agenda e atendimentos** — o orçamento aceito vira atendimento; agenda por dia/semana; status
   (agendado → confirmado → realizado → arquivos enviados → faturado → pago); por paciente:
   procedimento, dentes, e para implante a **marca, conexão, scan body e TiBase usados** (checagem
   "scan body e TiBase da mesma marca", do guia de compatibilidade).
3. **Arquivos do escaneamento** — registro de que os arquivos foram exportados (STL/PLY) e para onde
   (dentista, laboratório, MyiTero); upload opcional de um `.zip` por caso, guardado fora da pasta
   pública, com prazo de retenção (padrão 90 dias) e download só por link autenticado.
4. **Cobrança** — cobrança por atendimento ou fechamento mensal no Asaas (PIX, boleto, cartão);
   situação atualizada pelo webhook do Asaas; NFS-e emitida pelo Asaas na confirmação do pagamento,
   com o PDF/XML guardado no caso; cancelamento/estorno registrado, nunca apagado.
5. **WhatsApp** — conexão do número por QR Code; mensagens automáticas com modelo editável:
   confirmação do agendamento, lembrete na véspera, "arquivos salvos e disponíveis" (com os dados do
   scan body, como a mensagem enviada ao Dr. Caio), link de pagamento, NF emitida, cobrança vencida.
   Histórico de cada envio; se a conexão cair, vira botão "enviar com 1 clique".
6. **Componentes** — scan bodies e TiBases em estoque, baixa automática ao registrar no atendimento
   (Transfer Digital Singular = uso único), alerta de estoque mínimo.
7. **Financeiro e indicadores** — a receber, recebido, inadimplência, custos fixos e variáveis,
   faturamento por clínica e por mês, exportação CSV (a "Etapa C" do desenho de 18/11).

**Portal da clínica (`/clinica`)**
- Login por e-mail + senha (convite enviado pela GR Scan) com recuperação por e-mail; sem 2FA
  obrigatório, mas com bloqueio de tentativas e sessão separada da equipe.
- Ver atendimentos e status; baixar os arquivos do caso (quando houver upload) ou pedir envio ao
  laboratório; ver e pagar cobranças (link do Asaas); baixar NF; pedir novo agendamento (usa o
  orçamento online já existente, com os dados da clínica preenchidos).
- Cada clínica vê só os próprios casos (todas as consultas filtradas pela clínica da sessão).

## 4. Arquitetura

```
public_html/
  admin/            painel da equipe (amplia o atual)
  clinica/          portal das clínicas (novo)
  webhooks/asaas.php      recebe eventos de pagamento e de nota (token próprio)
  app/              código compartilhado (bloqueado por .htaccess)
    clinicas.php, atendimentos.php, arquivos.php, componentes.php
    asaas.php       cliente da API v3 (sandbox/produção), adaptado de protea/api/billing-lib.php
    whatsapp.php    cliente Evolution + fila de envio, adaptado de protea/api/whatsapp-lib.php
    mensagens.php   modelos de mensagem com variáveis ({clinica}, {paciente_iniciais}, {scanbody}…)
grscan-dados/ (fora do public_html)
  grscan.sqlite     banco atual + tabelas novas
  arquivos/         .zip dos casos (retenção configurável)
  config.local.php  chave do Asaas, token do webhook, URL/chave da Evolution (nunca no Git)
```

- **Tabelas novas:** `clinicas`, `dentistas`, `laboratorios`, `usuarios_clinica`, `atendimentos`,
  `atendimento_itens` (procedimento, dentes, implante: marca/conexão/scan body/TiBase),
  `arquivos`, `cobrancas` (id Asaas, valor em centavos, status, link), `notas_fiscais`,
  `mensagens_whatsapp` (fila e histórico), `componentes`, `componentes_movimentos`, `custos`.
- **Cron** (Hostinger, a cada 15 min): fila do WhatsApp, lembretes da véspera, sincronização de
  cobranças que o webhook não confirmou, limpeza de arquivos vencidos.
- **Dinheiro em centavos; datas no fuso de São Paulo**, como no resto do site.

## 5. Segurança e LGPD

- Segredos só em `config.local.php` fora do `public_html`; nada no Git.
- Webhook do Asaas validado por token; idempotente (o mesmo evento duas vezes não duplica nada).
- Portal: cada consulta filtrada por `clinica_id` da sessão; testes automáticos tentando acessar caso
  de outra clínica (deve dar 404).
- Paciente: só iniciais ou primeiro nome nas mensagens e no portal; nome completo só no painel da
  equipe; arquivos com retenção e exclusão; auditoria de quem baixou cada arquivo.
- WhatsApp: só para números de clínicas cadastradas que aceitaram receber mensagens (registro do aceite).
- CSRF, CSP sem inline, bloqueio de tentativas e sessão segura, como no painel atual.

## 6. Etapas (cada uma vai ao ar sozinha, com versão +0,1)

| Etapa | Conteúdo | Depende de você |
|---|---|---|
| **B1** | Clínicas, dentistas, laboratórios, agenda e atendimentos (orçamento → atendimento), scan body/TiBase por implante | — |
| **B2** | WhatsApp automático (Evolution), modelos e histórico; botão de 1 clique como reserva | URL e chave do servidor Evolution (o mesmo do Protea serve) e o número da GR Scan para escanear o QR |
| **B3** | Asaas: clientes, cobrança por atendimento, fechamento mensal, webhook, NFS-e automática — **no sandbox** | Conta sandbox do Asaas (gratuita); depois a conta real com NFS-e do Rio ativada |
| **B4** | Portal da clínica: login por convite, casos, arquivos, pagamentos, NF, novo agendamento | — |
| **B5** | Componentes e estoque, custos, financeiro, indicadores e exportação | — |

Cada etapa terá plano passo a passo em `docs/superpowers/plans/`, testes (PHP local + Playwright)
e um commit por tarefa. Nada vai para o branch de produção sem a sua autorização.

## 7. Pontos em aberto

1. Retenção dos arquivos no servidor: 90 dias está bom? (O plano da Hostinger tem limite de disco.)
2. Fechamento mensal das parceiras: vencimento em que dia do mês?
3. A NF deve sair no nome da clínica (CNPJ) ou pode sair para o dentista (CPF) quando a clínica
   não tiver CNPJ? (Proposta: o cadastro escolhe.)

## 7. Complemento (13/12/2026): arquivos do escaneamento e link para o WhatsApp

Pedido: "um espaço para subir os arquivos, que conste também no portal do dentista, e um link para mandar
no WhatsApp do dentista ou da clínica dizendo que os arquivos estão disponíveis para download".
Decisão do dono: **link seguro sem login** (o portal, na B4, mostrará os mesmos arquivos).

- **Envio (painel, ficha do atendimento):** cartão "Arquivos do escaneamento". Os arquivos podem ser arrastados ou
  escolhidos: `.zip`, `.stl`, `.ply`, `.obj`, `.pdf`, `.jpg`, `.png`, até 500 MB cada. O envio é feito em partes de 2 MB,
  para não depender do limite de upload da Hostinger, e mostra uma barra de progresso. Os arquivos ficam em
  `grscan-dados/arquivos/<atendimento>/`, fora do `public_html`, e são apagados sozinhos depois de 90 dias.
  A lista mostra nome, tamanho, data e quando o arquivo será apagado, com botão de excluir.
- **Link de download:**
  - **Segurança:** o botão "Gerar link" cria um endereço `/arquivos/?t=<código>` com 43 caracteres aleatórios.
    O banco guarda só o hash do código. O link vale 30 dias, pode ser cancelado e cada download fica registrado
    (data, IP, arquivo).
  - **Mostrado no painel:** o link aparece com os botões "Copiar", "WhatsApp da clínica" e "WhatsApp do dentista".
    Os botões do WhatsApp abrem a conversa com a mensagem pronta (dados do atendimento e dos scan bodies), e só
    aparecem quando há telefone.
  - **Status:** se o atendimento estiver "realizado", gerar o link passa o status para "arquivos enviados".
- **Página pública de download:** preta e dourada como o site, com `noindex`. Mostra a clínica, a data, as iniciais do
  paciente, os arquivos com botão de baixar e até quando o link vale. Um link vencido ou cancelado mostra uma
  mensagem com o WhatsApp da GR Scan.
- **Tabelas:**
  - `arquivos`: id, atendimento, nome, caminho, tamanho, sha256, quem enviou, data, data para apagar, data em que foi apagado;
  - `links_download`: id, atendimento, hash do código, quem criou, data de criação, vencimento, data de cancelamento;
  - `downloads`: arquivo, link, IP, data.
- **Portal (B4):** vai listar os mesmos arquivos para a clínica logada.

## 8. Complemento (13/12/2026): Asaas compartilhado com o Prótea (mesmo CNPJ)

Decisão do dono: a GR Scan usa **a mesma conta do Asaas do Prótea** (mesmo CNPJ), com uma forma clara de distinguir
o faturamento de cada um.

- **Chave da API:** a mesma conta, mas a chave fica só em `grscan-dados/config.local.php`. Se o Asaas permitir,
  usar uma chave própria da GR Scan, para poder revogar uma sem parar a outra.
- **Marcação em tudo que a GR Scan cria no Asaas:**
  - `externalReference` com prefixo `grscan-`:
    - `grscan-atd-<id>` para a cobrança avulsa;
    - `grscan-fech-<clínica>-<AAAA-MM>` para o fechamento mensal;
    - `grscan-cli-<id>` para o cliente.

    O Prótea já usa `protea-clinic-<id>`.
  - Descrição das cobranças começando com **"GR Scan —"**, por exemplo "GR Scan — escaneamento intraoral iTero ATD-2026-00012".
  - NFS-e com a descrição e o código de serviço da GR Scan (escaneamento), diferentes dos do Prótea (licença de software).
- **Clientes:** a GR Scan cria o próprio cliente no Asaas para cada clínica (`grscan-cli-<id>`), mesmo que a clínica
  também seja cliente do Prótea. Assim os relatórios não se misturam.
- **Webhook:** um endereço próprio (`/webhooks/asaas.php`) cadastrado como um segundo webhook na mesma conta, com
  token próprio. Cada sistema processa só os eventos com o seu prefixo e ignora os outros. O Prótea já faz isso:
  registra "sem organização correspondente" e segue.
- **No painel da GR Scan:** relatórios e fechamentos só consideram as cobranças `grscan-`. Na tela do Asaas, dá para
  filtrar pela descrição "GR Scan —".

## 9. Complemento (13/12/2026): B3 — Asaas (cobranças, Pix no WhatsApp, boleto, assinatura e NFS-e)

Pedido do dono: "vincular o Asaas para gerar pedido de pagamento, enviar QR Code Pix via WhatsApp, boletos, assinaturas
recorrentes e nota fiscal". Decisões: mesma conta do Prótea (seção 8), **assinatura = valor fixo mensal por clínica**
(substitui o "fechamento mensal" da seção 2), CNPJ já com o serviço de escaneamento, **ISS 6%**. A chave é digitada no
painel e fica cifrada fora do Git; vai direto para produção (o ambiente é reconhecido pelo começo da chave:
`$aact_prod_` produção, `$aact_hmlg_` sandbox).

- **Sistema → Asaas (master):** chave de API, ambiente, teste da chave, webhook cadastrado sozinho pela API (com token
  próprio; se o Asaas recusar, a página mostra o endereço e o token para cadastrar à mão), dados da nota fiscal (emitir
  sozinha ao confirmar o pagamento, código e nome do serviço municipal, descrição, ISS %).
- **Comercial → Cobranças:**
  - lista com filtro por situação e clínica; nova cobrança (clínica, atendimento opcional, valor, vencimento, forma:
    cliente escolhe/Pix/boleto/cartão, descrição) com a opção "enviar pelo WhatsApp agora";
  - em cada cobrança: abrir o link de pagamento e o boleto, enviar/reenviar no WhatsApp, atualizar, receber por fora
    (dinheiro), cancelar, emitir a nota e abrir o PDF da nota;
  - **assinaturas:** por clínica, valor fixo mensal, dia de vencimento, forma; alterar valor; cancelar.
- **WhatsApp:** dois modelos novos editáveis — "Cobrança" (valor, vencimento, link) e "Nota fiscal emitida". Com Pix, vai
  a imagem do QR Code com o texto como legenda e, em seguida, o código copia e cola numa mensagem separada. Automático
  (modelo ligado + aceite de WhatsApp da clínica): cada mensalidade criada pela assinatura e cada nota emitida. Vai para
  o telefone da clínica (ou do dentista do atendimento, se a clínica não tiver).
- **Ficha do atendimento:** cartão "Cobrança" com as cobranças do atendimento e o botão "Gerar cobrança" (valor do
  atendimento já preenchido). Gerar passa o atendimento a "Faturado"; o pagamento confirmado passa a "Pago".
- **Webhook** `/webhooks/asaas.php` (cabeçalho `asaas-access-token`), idempotente pelo id do evento; processa só o que é
  da GR Scan (`grscan-` ou ids já guardados) e ignora o resto (Prótea).
- **Rotina** (o mesmo cron do WhatsApp): confere no Asaas as cobranças em aberto que o webhook não atualizou e tenta de
  novo a nota que falhou.
- **Tabelas:** `asaas_config`, `asaas_eventos`, `cobrancas`, `assinaturas`; coluna `clinicas.asaas_cliente_id`.
- **Testes:** Asaas falso (`tests/asaas-falso.php`), testes PHP e de navegador.

## 10. Ajustes pedidos depois da B3 (2.12)

- **Nota de pagamento recebido fora do Asaas:** `cobranca_registrar_recebida()` grava uma cobrança local sem `asaas_id`
  (status `RECEIVED_IN_CASH`, `pago_em`), passa o atendimento a "Pago" e, se pedido, chama `nf_emitir()`, que sem
  `asaas_id` emite a nota com `customer` (cliente da clínica) em vez de `payment`. O webhook acha a nota também por
  `externalReference = grscan-nf-ID`.
- **WhatsApp do link de arquivos:** um seletor (Dentista · tel / Clínica · tel) e um botão "Enviar pelo WhatsApp"
  (API); sem a API conectada, "Abrir no WhatsApp" (wa.me).
- **Clique duplo:** `painel.js` ignora um segundo envio do mesmo formulário POST por 10 s e trava o botão; no servidor,
  `cobranca_repetida()` devolve a cobrança igual criada há menos de 30 s (sem criar nem enviar de novo) e
  `wa_repetida()` recusa a mesma mensagem para o mesmo número em 30 s.

## 11. Endereço da clínica e recuperação de senha (2.13)

- `clinicas` ganha `pessoa` (PJ/PF), `cep`, `numero`, `complemento`, `bairro`, `uf`; `endereco` passa a ser só a rua.
  `app/consulta.php` consulta CEP (BrasilAPI → ViaCEP) e CNPJ (BrasilAPI/Receita) pelo servidor;
  `admin/consulta.php` expõe em JSON só para quem está logado. `asaas_cliente()` envia postalCode, address,
  addressNumber, complement e province; `nf_emitir()` atualiza o cliente e recusa antes de chamar o Asaas se
  `clinica_pendencias_nf()` não estiver vazio.
- `admin/recuperar.php` + tabela `senha_recuperacao`: o token aleatório vai por e-mail, e o banco guarda só o
  sha256 do token. Vale 30 minutos e uma vez. O link usa o domínio fixo (sem Host injection) e pede TOTP quando ativo.
  Os pedidos são limitados pelo mesmo bloqueio do login.
