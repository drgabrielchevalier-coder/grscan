# Enviar a nota fiscal (PDF) pelo WhatsApp a partir da cobrança — desenho

**Pedido:** "Subo a DANFE no sistema e clico em enviar": a nota emitida fora do painel (Portal Nacional ou tela do
Asaas) chega ao dentista pelo WhatsApp da GR Scan, sem abrir a conversa e anexar à mão.

**Caminho escolhido:** na ficha da cobrança (Painel → Cobranças).

## Como fica

Na ficha da cobrança, um cartão **"Nota fiscal (PDF)"**:

- Campo de arquivo (só PDF, até 5 MB) e campo opcional **Nº da nota**.
- **Enviar para:** "Dentista do caso" (marcado quando a cobrança tem atendimento com dentista com WhatsApp) ou
  "Clínica" (telefone da clínica). Mostra o número que vai receber.
- Botão **Enviar nota no WhatsApp**:
  1. guarda o PDF na pasta de dados (fora do `public_html`), ligado à cobrança;
  2. manda o PDF como **documento** pelo WhatsApp, com a mensagem do modelo "Nota fiscal emitida" na legenda
     (o mesmo modelo editável de hoje; o `{nf}` vira "nº 6");
  3. registra na conversa do WhatsApp e no histórico (auditoria).
- Depois de guardado: link **Baixar nota (PDF)** e botão **Reenviar**; dá para **trocar o PDF** (ex.: nota
  cancelada e refeita).

Se o WhatsApp estiver desconectado ou o número faltar, o PDF fica guardado e o painel avisa para reenviar depois
(arquivo não vai para a fila, como já acontece com anexos hoje).

## Portal da clínica

- Financeiro → extrato: a coluna Nota fiscal mostra **Baixar** para o PDF enviado (Responsável e Secretaria; o
  Dentista não vê o Financeiro, como hoje). Download só da própria clínica (404 para outra).
- Novidade financeira: "Nota fiscal nº 6 disponível."

## Notas do Asaas

Nada muda para a nota emitida pelo próprio painel via Asaas: continua com o link do Asaas e o botão "Enviar a nota no
WhatsApp" (link). Se houver PDF guardado, o envio usa o PDF.

## Dados

- `cobrancas`: novas colunas `nf_arquivo` (caminho relativo na pasta de dados) e `nf_enviada_em`. O `nf_numero`
  existente recebe o nº digitado.
- Arquivos em `pasta_dados()/notas/AAAA-MM/cob-<id>-<aleatório>.pdf`; ao trocar, o anterior é apagado. Conferência
  de que é PDF de verdade (começa com `%PDF`).
- Lixeira: excluir a clínica de vez apaga os PDFs dela.

## Testes

- PHP: guarda só PDF válido; envio vai para o dentista ou a clínica conforme a escolha; troca apaga o anterior;
  cobrança de outra clínica não baixa no portal.
- Playwright: subir PDF → enviar (WhatsApp falso) → aviso de enviado; link Baixar no painel e no portal.

## Fora do escopo

- Ler o nº e o valor de dentro do PDF automaticamente.
- Enviar a nota por e-mail.
