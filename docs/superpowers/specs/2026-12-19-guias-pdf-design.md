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
- **Nº da guia** (sequência única: Nº 000001, 000002…) com **código de barras** do número;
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
- o código de barras sai do número;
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
- **QR code** na guia para conferir a autenticidade no site.
