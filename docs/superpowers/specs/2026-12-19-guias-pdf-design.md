# Guias e comprovantes em PDF — desenho

**Data:** 19/12/2026 · **Status:** aguardando aprovação

## Por quê

A GR Scan precisa entregar comprovantes das movimentações e solicitações:
- à clínica, pelo WhatsApp e pelo portal;
- ao motoboy, impressos.

Os modelos de referência são os do laboratório: solicitação de visita (entrega e coleta), ficha do trabalho e extrato individual.

## Decisões já tomadas

- Quem usa: a **clínica e o motoboy**. O mesmo PDF serve para imprimir e para enviar.
- Primeira versão com **4 guias**: agendamento, escaneamento realizado, motoboy (entrega/coleta) e extrato do período.
- A guia do motoboy **sai sempre de um caso** (atendimento).
- O PDF é gerado com a **FPDF**: biblioteca PHP de um arquivo, gratuita, guardada em `app/vendor/fpdf/`, que já é bloqueada para a web.

## As 4 guias

Todas têm um cabeçalho com:
- logo e dados da GR Scan;
- título da guia;
- **Nº da guia** (sequência única: Nº 000001, 000002…);
- **código de rastreio** e **QR Code** (ver "Rastreio" abaixo), no lugar do código de barras;
- data e hora em que foi gerada.

No rodapé: "Gerada por <nome do admin>" e página X/Y.

### 1. Comprovante de agendamento (A4)
- **Quando:** caso agendado ou remarcado.
- **Conteúdo:**
  - caso nº, clínica, dentista, telefone;
  - endereço do atendimento;
  - data e hora;
  - paciente (como está no caso, normalmente as iniciais);
  - itens previstos: dente, marca/conexão, scan body, TiBase;
  - observações;
  - valor estimado, se houver.
- **Rodapé:** "Remarcações: fale com a GR Scan pelo WhatsApp".

### 2. Comprovante de escaneamento realizado (A4)
- **Quando:** caso realizado ou com arquivos enviados.
- **Conteúdo:**
  - o mesmo cabeçalho do caso;
  - o que foi escaneado (itens) e o laboratório que recebeu os arquivos;
  - data do envio dos arquivos, se já foram enviados;
  - valor do atendimento;
  - situação da cobrança: em aberto, paga em dd/mm ou vencida.
- **Rodapé:** linha de assinatura "Recebi(emos) o serviço acima".

### 3. Guia do motoboy: Entrega ou Coleta (meia folha A4, 2 vias na mesma folha)
- **Quando:** a partir da ficha do caso, com um formulário curto:
  - Entrega ou Coleta;
  - destinatário: clínica do caso (padrão) ou laboratório do caso;
  - endereço, já preenchido com o do caso ou da clínica e que dá para ajustar;
  - data;
  - período **M** (manhã) ou **T** (tarde);
  - "O que levar/coletar" (texto).
- **Layout:** como o modelo "Solicitação de visita":
  - destinatário, endereço, complemento, bairro, cidade/UF, CEP e telefone;
  - visita: data e período;
  - o texto;
  - nº do caso.
- **Duas vias na folha:** "Via GR Scan" e "Via do cliente". Cada via tem linhas para nome, assinatura e data/hora de quem recebeu ou entregou.
- **Sem valores e sem paciente** (LGPD). Se precisar, você escreve no texto.

### 4. Extrato do período (A4, pode ter várias páginas)
- **Onde:** na ficha da clínica, escolhendo o período (padrão: mês atual) e, se quiser, um dentista.
- **Tabela de atendimentos:** data, caso nº, dentista, paciente, itens resumidos, valor.
- **Tabela de cobranças:** descrição, vencimento, valor, situação, pago em.
- **Totais:** serviços no período, pago, em aberto a vencer, vencido e **saldo em aberto**.

## Rastreio: código e QR Code (padrão do Prótea)

- **O código:** cada guia recebe um código único e aleatório, como no Prótea.
  - Formato: `GR` + 10 caracteres sem letras confundíveis (ex.: `GR7KQ2M9XHT4`).
  - É impossível de adivinhar, então dá para usar numa página aberta.
  - Fica impresso ao lado do QR e no rodapé da guia.
- **O QR Code:** abre `grscan.implantstore.com.br/guia/?c=CÓDIGO`.
  - É gerado no próprio servidor, sem serviço externo.
  - Usa um gerador de QR pequeno e gratuito (qrcode-generator, MIT, o mesmo autor da biblioteca que o Prótea usa), guardado em `app/vendor/`.
- **A página de visualização** (`/guia/`) não pede login e mostra só o que não é sigiloso:
  - tipo da guia, nº, código e data em que foi gerada;
  - **vínculo:** caso nº e nome da clínica;
  - para a guia do motoboy, Entrega/Coleta, data e período M/T;
  - situação: válida, substituída por uma guia mais nova (com o nº da nova) ou cancelada.
- **A página não mostra nunca:** paciente, valores, telefone, endereço, itens e observações.
- **Detalhe com login:** botões "Abrir no painel" (equipe GR Scan) e "Abrir no portal" (clínica) levam ao caso ou extrato completo, depois do login de cada um.
- **Busca no painel:** campo "Rastrear guia" para digitar o código (ou colar o link lido pelo celular) e ir direto à guia e ao caso.
- **Proteção:** a página tem limite de consultas por IP e não aparece no Google (`noindex`). Código inválido ou inexistente recebe a mesma resposta "Guia não encontrada".

## Campos: de onde vem cada informação da guia

**Regra geral:** todo botão "Gerar guia" abre antes um **formulário já preenchido** com os dados do sistema. Tudo pode ser corrigido ou completado ali, em texto livre ou por seleção, antes de gerar. O que for mudado nesse formulário vale **só para aquela guia** (fica na cópia `dados_json`) e não altera o caso nem o cadastro. Para corrigir de vez, o caminho é o cadastro, e o formulário mostra um link "editar no cadastro".

| Informação na guia | De onde vem hoje | Campo para inserir/corrigir | Situação |
|---|---|---|---|
| Nome, descrição, telefone, site, CNPJ e endereço da GR Scan (cabeçalho e rodapé) | escrito no código | **Sistema → Guias** (só o master), texto livre | **novo** |
| Aviso do agendamento ("Precisa remarcar?…") | escrito no código | Sistema → Guias, texto livre, e no formulário da guia | **novo** |
| Texto da linha de assinatura ("Recebi(emos) o serviço acima") | escrito no código | Sistema → Guias, texto livre | **novo** |
| Caso nº | gerado pelo sistema | não editável (é a referência) | ok |
| Data e hora do atendimento | Caso → data/hora | ficha do caso; no formulário da guia | ok |
| "Realizado em" | evento de status "realizado" | formulário do comprovante (data/hora) | **novo no formulário** |
| Paciente (iniciais) | Caso → paciente | ficha do caso; no formulário, opção **mostrar / não mostrar** | ok + seleção |
| Clínica, CNPJ/CPF | Clínicas → nome, documento | cadastro da clínica | ok |
| Dentista e CRO | Clínicas → dentistas (nome, CRO) | cadastro do dentista; seleção no caso | ok |
| Telefone | clínica ou dentista | no formulário: **seleção** telefone da clínica / do dentista / outro (texto) | **novo no formulário** |
| Endereço do atendimento | Caso → endereço (texto) ou o da clínica | ficha do caso; no formulário | ok |
| Endereço completo (rua, nº, complemento, bairro, cidade, UF, CEP) da clínica | Clínicas (campos separados, CEP preenche o resto) | cadastro da clínica | ok |
| Endereço completo do **laboratório** | Laboratórios → só um campo de texto | **Laboratórios: rua, nº, complemento, bairro, cidade, UF, CEP (com busca do CEP) e contato/responsável** | **novo** |
| Itens: dente, implante/conexão/plataforma, scan body, TiBase | Caso → itens | ficha do caso (a plataforma passa a sair na guia junto com a conexão) | ok |
| Observações | Caso → observações | ficha do caso; no formulário, campo "Observação desta guia" | ok + texto livre |
| Valor | Caso → valor | ficha do caso; no formulário, opção **mostrar / não mostrar valores** | ok + seleção |
| Descrição do valor ("Escaneamento (3 elementos) + deslocamento") | não existe | **Caso: "Descrição do valor"** (texto livre; vazio = gerada sozinha: "Escaneamento (N elementos)", e "+ deslocamento" quando o orçamento tiver deslocamento) | **novo** |
| Laboratório que recebeu os arquivos | Caso → laboratório | ficha do caso | ok |
| Arquivos enviados em | link de download gerado | formulário do comprovante (data/hora) | **novo no formulário** |
| Formato dos arquivos (STL, PLY…) | extensões dos arquivos enviados | formulário: **seleção múltipla** STL / PLY / OBJ / ZIP / PDF, já marcada pelos arquivos | **novo no formulário** |
| Situação da cobrança | Cobranças | automática; o formulário pode esconder (junto com os valores) | ok |
| Motoboy: Entrega ou Coleta | — | formulário: **seleção** | novo (já no plano) |
| Motoboy: destinatário | — | formulário: **seleção** clínica do caso / laboratório do caso / **outro** (nome livre) | novo, com a opção "outro" |
| Motoboy: endereço em campos separados | clínica ou laboratório | formulário: rua, nº, complemento, bairro, cidade, UF, CEP (com busca do CEP) | novo (já no plano) |
| Motoboy: data e período | — | formulário: data + **seleção** M (manhã) / T (tarde) / horário livre (texto) | novo |
| Motoboy: o que levar/coletar | — | formulário: texto livre + **atalhos** (moldagem, modelo, componentes, scan bodies, documentos) que entram no texto | novo |
| Extrato: período e dentista | — | formulário: datas + **seleção** do dentista + opções mostrar pacientes / mostrar cobranças | novo |
| Assinatura, nome de quem recebeu, data/hora | — | preenchidos à mão no papel | — |

**Alterações em tabelas existentes (para sua aprovação):**
- `laboratorios`: colunas novas `cep`, `numero`, `complemento`, `bairro`, `cidade`, `uf`, `contato`. O campo `endereco` continua sendo a rua.
- `atendimentos`: coluna nova `valor_descricao`.
- Tabela nova `guias_config` (uma linha só) para os dados da GR Scan e os textos fixos das guias.

Tudo é criado pelo próprio sistema ao abrir (como as outras colunas), sem apagar nem mudar nada do que existe.

## Onde aparece no sistema

**Ficha do caso** (`admin/atendimentos.php`), cartão **"Guias"**:
- botões **Comprovante de agendamento**, **Comprovante de escaneamento** e **Guia do motoboy**, que abre o formulário curto;
- lista das guias já geradas do caso: nº, tipo, data, enviada ou não;
- em cada guia: **Abrir/Imprimir** (PDF na tela), **Enviar no WhatsApp** (para o dentista do caso ou para a clínica, como na nota fiscal) e **Gerar de novo**, que cria um novo nº e deixa o antigo registrado.

**Ficha da clínica** (`admin/clinicas.php`):
- cartão **"Extrato"** com o período, **Gerar extrato** e a mesma lista com Abrir/Enviar.

**Portal da clínica:**
- no caso (`clinica/caso.php`), lista "Comprovantes" para baixar os comprovantes de agendamento e de escaneamento;
- no Financeiro, os extratos já enviados;
- a guia do motoboy não aparece no portal, porque é documento de rota;
- quem pode baixar: Responsável e Secretaria, e o Dentista só os casos dele (mesmas regras de hoje);
- ao enviar uma guia, ela também vira novidade no sino do portal.

## Dados (tabela nova — precisa da sua aprovação)

Uma tabela **`guias`**, criada pelo próprio sistema como as outras (em `app/base.php`, funciona no SQLite e no MySQL):

| coluna | para quê |
|---|---|
| `id` | também é o nº da guia (Nº 000123) |
| `codigo` | código de rastreio (`GR…`, único), usado no QR e na página `/guia/` |
| `situacao` | `valida`, `substituida` (aponta para a guia nova) ou `cancelada` |
| `tipo` | `agendamento`, `realizado`, `motoboy`, `extrato` |
| `clinica_id`, `atendimento_id`, `dentista_id` | a quem se refere (o caso é vazio no extrato) |
| `dados_json` | **cópia dos dados no momento da geração**: reabrir a guia mostra exatamente o que foi entregue, mesmo que o caso mude depois |
| `arquivo` | o PDF, guardado em `grscan-dados/guias/AAAA-MM/`, fora do site |
| `criado_por`, `criado_em` | quem gerou e quando |
| `enviada_em`, `enviada_para` | último envio pelo WhatsApp |

Nenhuma tabela existente muda. Tudo vai para o histórico (`auditoria`): guia gerada, aberta e enviada.

## Testes

**PHP:**
- cada guia gera um PDF válido com os textos certos (acentos inclusive);
- o número é sequencial;
- o código de rastreio é único e o QR aponta para `/guia/?c=`;
- a página `/guia/` não mostra paciente, valores nem endereço, e mostra "substituída" quando há guia nova;
- a guia do motoboy não tem valor nem paciente;
- os totais do extrato conferem;
- o portal só entrega a guia da própria clínica.

**Navegador (Playwright):**
- botões na ficha do caso e na da clínica;
- formulário do motoboy;
- envio no WhatsApp (com o servidor falso);
- download no portal.

Tudo isso roda em SQLite e MySQL.

## Fora desta versão (dá para fazer depois)

- **Envio automático:** por exemplo, mandar o comprovante de agendamento sozinho quando o pedido for confirmado. Nesta versão o envio é pelo botão.
- **Registro de rota do motoboy:** saída, entregue, foto do recebido.
- **Registro de entrega pelo motoboy:** lendo o QR, ele marca Entregue/Coletado.
