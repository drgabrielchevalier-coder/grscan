# B4 — Portal das clínicas (no MySQL) — desenho

Data: 14/12/2026 · Situação: **aguardando aprovação**

## 1. Por quê

1. **Menos WhatsApp e ligação:** a clínica consulta sozinha a situação do caso, baixa os arquivos, paga, pega a NF e pede horário.
2. **Imagem profissional:** um portal organizado e bonito vira argumento de venda para clínicas novas.

O LabStar, o Evident, o Sirona Connect e o Medit Link oferecem praticamente a mesma coisa: pedido feito pelo próprio dentista,
situação do caso em tempo real, fatura e pagamento no portal, e arquivos do caso. Esses são os quatro pilares da primeira versão.

## 2. Decisões tomadas

| Tema | Decisão |
|---|---|
| Caminho | **A — portal próprio em `/clinica`**, com páginas em PHP que usam as mesmas regras de `app/` do painel |
| Banco | **MySQL da Hostinger.** Primeiro ligar o MySQL e copiar tudo do SQLite (etapa 0); o portal já nasce no MySQL |
| Quem entra | Várias pessoas por clínica, cada uma com o próprio login |
| Papéis | **Responsável** (tudo, inclusive equipe), **Secretaria** (casos, agendamentos, financeiro), **Dentista** (só os próprios casos e pedidos de horário, sem financeiro) |
| Entrada | Convite (e-mail ou WhatsApp) → criar senha. Depois: e-mail + senha **ou** código de 6 dígitos no WhatsApp/e-mail |
| Funções | Casos e arquivos · Financeiro · Pedir agendamento · Cadastro e equipe |
| Avisos | WhatsApp atual + link do portal · sininho de novidades · e-mail opcional por pessoa (a cada evento ou resumo diário) |
| Visual | **Claro, premium e minimalista**, seguindo a linguagem do Prótea na paleta GR Scan (ver §3.1) |
| Segurança | Etapa própria depois. Desde já, toda consulta é filtrada pela clínica da sessão (base mínima e inegociável) |

## 3. O que a clínica vê

**Layout: a mesma barra lateral do painel**
- O portal usa o layout com barra lateral que já funciona no painel (`.sidebar`, ícone ☰ que abre e fecha o menu no celular),
  com a paleta clara do painel (creme, branco e dourado) e o subtítulo "portal da clínica" no lugar de "gestão".
- Itens da barra lateral:
  - Início, Casos, Pedir escaneamento, Financeiro (Responsável/Secretaria), Clínica e equipe;
  - embaixo: Meus avisos, "Falar com a GR Scan" (WhatsApp) e Sair.
- O menu mostra só o que o papel da pessoa pode ver. No topo ficam o sininho, o nome da pessoa e a clínica.
- Uma única peça de código (`layout_sidebar()`) passa a servir ao painel e ao portal, para não haver duas barras para manter.

**3.1 Visual (ajustado em 14/12 a partir das prévias)**
- **Traço fino:**
  - Inter em peso leve: títulos em ≈330, texto em ≈380 e destaques em ≈450–520, sem negrito pesado.
  - Títulos grandes com letras mais juntas, e uma palavra em *itálico serifado* com degradê dourado ("Olá, *Mariana*"), como no Prótea.
  - Rótulos pequenos em CAIXA ALTA espaçada.
- **Superfícies:**
  - barra lateral, topo e cartões em "vidro" (branco translúcido com desfoque), bordas de 1 px e sombras suaves;
  - números dos cartões finos, em degradê escuro→dourado.
- **Degradês e movimento:**
  - fundo com manchas de luz dourada desfocadas que se deslocam devagar, órbitas finas e uma grade sutil;
  - botões dourados em degradê que deslizam no hover;
  - brilho que atravessa o cartão no hover;
  - entrada suave dos blocos (sobe e desfoca → nítido);
  - sininho e etapa atual do caso pulsando.
  - Tudo é desligado para quem pede "reduzir movimento" no sistema.
- **Celular** (compacto, não linear):
  - cartões de resumo em grade 2×2;
  - tabelas viram lista de cartõezinhos (linha principal + detalhes · separados + situação/botões à direita);
  - **barra de atalhos fixa embaixo** (Início, Casos, botão central Pedir, Financeiro, Mais = menu lateral);
  - topo enxuto;
  - campos com 16 px para o iPhone não dar zoom, sem rolagem lateral (verificado em 390 px) e respeito à área segura do iPhone.
- **Exceção: telas de entrada** (login, convite, recuperar senha) têm **fundo escuro**, quase preto, com degradê dourado e luzes em movimento,
  no tom da página `/entrar`. O cartão de login continua claro por cima. As páginas internas seguem claras.
  Título neutro "Acesse o *portal*" (sem "bem-vinda/bem-vindo").
- Todo esse visual fica em `clinica/portal.css`. O CSS do painel continua igual; a barra lateral compartilhada só herda as cores.

**Meio de acesso das clínicas**
- Na página `/entrar`, o cartão **"Clínica parceira"** (hoje "em breve") vira um link para `/clinica/entrar.php`, ao lado do cartão "Equipe GR Scan".
- No site, o botão "Entrar · área restrita" continua levando a `/entrar`.
- O convite que você envia pelo painel traz o link direto para criar a senha, e as mensagens automáticas trazem o link do caso.
- No painel, a barra lateral ganha o item **Clínicas → Acessos do portal**: uma lista de todas as pessoas de todas as clínicas,
  com papel, último acesso, situação (convidada/ativa/bloqueada) e botões para convidar, reenviar e bloquear.

**Entrada (`/clinica/entrar`)**
- Duas abas: "Senha" e "Receber código". O código vale 10 minutos e é enviado ao WhatsApp ou ao e-mail cadastrado da pessoa.
- Link "Esqueci a senha".
- O botão "Clínica parceira" da página `/entrar` passa a levar para cá.

**Início**
- Saudação com o nome da clínica.
- Cartões grandes:
  - **Próximo escaneamento** (data, dentista, endereço);
  - **Casos em andamento** (quantos);
  - **Arquivos prontos para baixar**;
  - **Em aberto para pagar** (só Responsável e Secretaria).
- Botão principal: **"Pedir escaneamento"**.
- Lista "Novidades desde a sua última visita", a mesma do sininho.

**Casos**
- Lista com busca e filtros: situação, dentista e mês.
- Cada linha mostra o número, a data, o dentista, as iniciais do paciente e uma etiqueta colorida com a situação.
- **Ficha do caso:**
  - linha do tempo (pedido → agendado → escaneado → arquivos enviados → faturado → pago);
  - itens (implantes, scan body, TiBase);
  - laboratório;
  - arquivos para baixar, com cada download registrado;
  - botão "Reenviar ao laboratório", que manda o link por WhatsApp ou e-mail ao laboratório cadastrado;
  - cobrança e NF do caso;
  - botão "Falar sobre este caso", que abre o WhatsApp da GR Scan já com o número do caso.
- O Dentista só vê os casos em que é o dentista.

**Pedir escaneamento**
- Fluxo de 3 passos:
  1. **Quando:** horários livres da agenda, a partir do endereço da clínica.
  2. **O quê:** dentista, iniciais do paciente, quantidade de implantes e observação.
  3. **Confirmar:** resumo com o valor estimado pela tabela vigente.
- O pedido vira um **pré-agendamento**, o mesmo estado que a IA usa.
- Você confirma no painel e a clínica recebe a confirmação no WhatsApp e no portal.
- Sem a agenda do Google configurada, a pessoa escolhe dia e período (manhã/tarde) e você define o horário.

**Financeiro** (Responsável e Secretaria)
- **Em aberto:** valor, vencimento, botão "Pagar" (link do Asaas com Pix, boleto ou cartão) e "Copiar Pix".
- **Pagas:** data e forma, botão "Baixar NF" e "Comprovante".
- **Extrato do mês:** total de casos, pago e em aberto, com exportação em CSV.
- Faixa "**Seus dados para a nota fiscal**" mostrando o que falta (CNPJ/CPF, CEP, número), com a mesma regra do painel.

**Clínica e equipe**
- **Dados da clínica**, apenas para o Responsável:
  - pessoa física ou jurídica, CNPJ/CPF, CEP com busca automática, endereço, telefone e e-mail de cobrança;
  - mesmas validações do painel;
  - cada alteração fica registrada no histórico do painel.
- **Dentistas e laboratórios:** cadastrar, editar e desativar.
- **Equipe** (Responsável): convidar pessoas (nome, e-mail, celular, papel e, para o papel Dentista, qual dentista ela é), trocar papel, remover e reenviar convite.
- **Meus avisos** (todos): e-mail a cada novidade / resumo diário às 18h / só no portal e WhatsApp.

**Sininho**
- Mostra as novidades da clínica desde a última visita de cada pessoa:
  - agendamento confirmado;
  - caso escaneado;
  - arquivos disponíveis;
  - cobrança nova;
  - pagamento confirmado;
  - NF emitida.
- Cada item leva ao lugar certo.

## 4. O que muda para você (painel)

- **Barra lateral → Clínicas → Acessos do portal:** a lista geral de quem tem acesso (descrita acima).
- **Clínicas → ficha da clínica:**
  - nova seção "**Acesso ao portal**" com as pessoas, o papel e o último acesso de cada uma;
  - botões "Convidar", "Reenviar convite" e "Bloquear".
- **Início:** alerta "**N pedidos de escaneamento para confirmar**". A agenda destaca os pré-agendados com borda tracejada.
- **Atendimento pré-agendado:** botões **Confirmar** (vira agendado e dispara o WhatsApp "agendado") e **Recusar / propor outro horário**.
- **Mensagens automáticas do WhatsApp:** passam a terminar com "Acompanhe no portal: link". Pode ser desligado por modelo.
- **Sistema → Banco de dados:**
  - página para digitar a conexão do MySQL;
  - testar;
  - copiar os dados;
  - conferir as contagens tabela por tabela;
  - ligar.
  - Até ligar, o SQLite continua valendo; depois ele vira cópia de segurança, só para leitura.

## 5. Como é construído

```
clinica/                 portal (novo) — sessão própria "grscan_clinica", cookie só em /clinica/
  entrar.php  convite.php  recuperar.php  sair.php
  index.php (início)  casos.php  caso.php  pedir.php  financeiro.php  clinica.php  equipe.php  avisos.php
  baixar.php (arquivo do caso, conferindo a clínica)  portal.css  portal.js
app/
  portal.php             sessão, papéis, convite, código, novidades, e-mails (novo)
  banco.php              já existe: GrPDO SQLite↔MySQL, cópia, comparação (passa a ser usado por db())
  (clinicas, atendimentos, arquivos, asaas, whatsapp, publico: reaproveitados sem duplicar regra)
admin/banco.php          página Sistema → Banco de dados (nova)
```

**Tabelas novas** (criadas igual no SQLite e no MySQL pela migração que já existe):

| Tabela | Conteúdo |
|---|---|
| `portal_usuarios` | clinica_id, nome, email (único), celular, papel (`responsavel`/`secretaria`/`dentista`), dentista_id, senha_hash, ativo, avisos_email (`nao`/`evento`/`diario`), visto_ate, ultimo_acesso, criado_em, excluido_em |
| `portal_convites` | usuario_id, token_hash, expira_em (7 dias), usado_em, enviado_por |
| `portal_codigos` | usuario_id, codigo_hash, canal, expira_em (10 min), tentativas, usado_em |
| `portal_novidades` | clinica_id, atendimento_id, dentista_id, tipo, texto, link, criado_em |
| `portal_emails` | fila de e-mails de aviso (usuario_id, assunto, corpo, enviado_em, erro). Enviada pelo cron que já existe |

**Regras fixas no código**
- Toda consulta do portal passa por `portal_clinica_id()` (e `portal_dentista_id()` para o papel Dentista). Não existe consulta "por id" sem a clínica junto.
- Caso de outra clínica devolve **404**, e não "sem permissão", para não confirmar que o caso existe.
- As novidades são gravadas nos mesmos pontos onde o WhatsApp automático já dispara (`wa_auto`) e no webhook do Asaas. Não há segunda lógica.
- O paciente aparece só pelas iniciais, como já é hoje (LGPD).
- O que a clínica altera fica em `auditoria`, com "portal: nome da pessoa", visível no Histórico do painel.

## 6. Etapas (cada uma vai ao ar sozinha, versão +0,1)

| Etapa | Conteúdo | Depende de você |
|---|---|---|
| **0. MySQL** | `db()` passa a usar `banco.php`; página Sistema → Banco de dados; cópia + conferência; testes rodando nos dois bancos | Criar ou confirmar o banco e o usuário no hPanel e digitar a senha **na página do painel** (nunca no chat) |
| **1. Entrada e equipe** | Barra lateral compartilhada (painel + portal), login (senha e código), convite, recuperar senha, papéis, "Acessos do portal" no painel, cartão "Clínica parceira" do `/entrar` ligado ao portal | — |
| **2. Casos e arquivos** | Início, lista e ficha do caso, downloads registrados, reenviar ao laboratório | — |
| **3. Financeiro** | Em aberto, pagas, NF, extrato e CSV, faixa de dados para NF | — |
| **4. Pedir escaneamento** | Fluxo em 3 passos → pré-agendamento; Confirmar/Recusar no painel | — |
| **5. Cadastro e avisos** | Dados da clínica, dentistas e laboratórios, sininho, e-mails (evento/resumo), link do portal nas mensagens do WhatsApp | — |
| **Depois** | Etapa de segurança dedicada: 2FA opcional, limite de tentativas, revisão de sessão, testes de invasão entre clínicas, política de senhas | — |

**Testes de cada etapa**
- PHP: regras e isolamento entre clínicas. Toda página é testada tentando abrir dados de outra clínica.
- Playwright: fluxos completos no celular (390 px) e no computador, com screenshot para revisão.
- O que já existe continua passando, nos dois bancos.

## 7. Fora desta versão

- Envio de arquivos pela clínica (fotos e pedidos em PDF).
- Chat dentro do portal; o botão abre o WhatsApp.
- Aplicativo de celular; o portal funciona no navegador e pode ser "adicionado à tela inicial".
