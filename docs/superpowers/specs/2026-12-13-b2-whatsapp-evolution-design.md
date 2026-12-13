# B2 — WhatsApp da GR Scan pela Evolution API: desenho

Pedido: "vincular o WhatsApp da GR Scan a esse programa para eu poder mandar as coisas direto, da mesma forma do
Prótea, com painel de conversa, Evolution (já tenho o VPS)".

Decisões do dono:
- Usar a Evolution no VPS que já existe, a mesma do Prótea.
- Haverá um painel de conversas.
- Mensagens automáticas e também envio manual.

## 1. Conexão (Sistema → WhatsApp, só o master)

- **Servidor:** você informa a URL da Evolution e a chave global num formulário do painel. A chave nunca é colada no chat.
  - Fica gravada em `grscan-dados/` (fora do `public_html` e do Git), cifrada com uma chave local.
  - Só aparecem os 4 últimos caracteres.
- **Conectar:**
  - O painel cria a instância `grscan` (separada das do Prótea) e mostra o QR Code.
  - Você lê o QR no celular do número (21) 99211-4630, em WhatsApp → Aparelhos conectados.
  - O celular continua funcionando normalmente.
- **Situação:**
  - aparece "Conectado" com o número, ou "Desconectado" com o botão de reconectar;
  - há também os botões "Enviar teste" e "Desconectar".
- **Webhook:**
  - a Evolution avisa o site em `/whatsapp/webhook.php?t=<token>` sobre mensagens recebidas, situação da entrega
    (enviada, entregue, lida), mudança de conexão e QR novo;
  - o token é aleatório e conferido a cada aviso.

## 2. Painel de conversas (Operação → WhatsApp)

- **Lista de conversas:** à esquerda, com busca, contador de não lidas e a última mensagem.
  - O contato é identificado pelo telefone: mostra a clínica ou o dentista cadastrado, ou "Contato não cadastrado"
    com o botão "Vincular a uma clínica".
- **Conversa:** à direita, com balões (recebidas e enviadas), hora e situação da entrega (✓, ✓✓, lida).
  - **Campo de resposta:**
    - envia texto;
    - anexa arquivo (PDF, imagem ou .zip, até 16 MB, como documento);
    - "Inserir modelo" coloca no campo uma das mensagens prontas.
  - **Atalhos:** os atendimentos da clínica, com link para a ficha.
- **Atualização:** a cada 5 segundos enquanto a página está aberta, sem precisar recarregar. A barra lateral mostra
  o número de não lidas.
- **Mídias recebidas:** fotos, áudios e documentos aparecem como "[foto]", "[áudio]" ou "[documento: nome.pdf]",
  com o botão "Abrir", que busca o arquivo na Evolution na hora. Nada fica guardado no site sem necessidade.

## 3. Mensagens automáticas (modelos editáveis, cada uma liga/desliga)

| Quando | Para quem | Conteúdo |
|--------|-----------|----------|
| Atendimento agendado | dentista (ou clínica, se não houver dentista) | data, hora, endereço, implantes e scan bodies informados |
| Véspera, às 18h | idem | lembrete com data, hora e endereço |
| Remarcado / cancelado | idem | nova data ou aviso de cancelamento |
| Gerar o link de download | idem | a mensagem formal dos arquivos (a da versão 2.9) |

- **Modelos:**
  - têm campos como `{dentista}`, `{clinica}`, `{data}`, `{hora}`, `{endereco}`, `{paciente}`, `{componentes}` e `{link}`;
  - o texto é formal e sem emojis.
- **Autorização (LGPD):** só saem automaticamente para clínicas com o aceite de WhatsApp marcado no cadastro.
  - Sem o aceite, a ficha mostra "Enviar agora", um envio manual de 1 clique pela API.
  - Os envios manuais funcionam para qualquer número.
- **Na ficha do atendimento:**
  - aparecem os botões "Enviar confirmação", "Enviar lembrete" e "Enviar arquivos", que mandam direto pela API sem
    abrir o WhatsApp;
  - aparece o histórico do que já foi enviado.
- **Sem conexão:** se o WhatsApp estiver desconectado, as mensagens ficam na fila e a ficha volta a mostrar os
  botões wa.me (como hoje).
- **Fila:** cada envio é gravado antes de sair e tentado de novo até 3 vezes.
- **Disparo:** um cron da Hostinger, a cada 10 minutos, dispara os lembretes da véspera e reenvia a fila. Sem cron,
  isso roda ao abrir o painel.

## 4. Banco (SQLite, como o resto)

- `wa_config`: URL, chave cifrada, instância, token do webhook, situação, número conectado e QR atual.
- `wa_conversas`:
  - número, nome do WhatsApp, clínica e dentista vinculados;
  - última mensagem, quando chegou e quantas não lidas.
- `wa_mensagens`:
  - conversa, direção (entrada ou saída), tipo (texto, documento, imagem ou áudio) e texto;
  - id na Evolution, situação e erro;
  - gatilho (manual, agendado, véspera, arquivos…), atendimento, quem enviou e quando.
- `wa_modelos`: gatilho, ligado e texto.

## 5. Segurança

- Webhook só com o token. A chave da Evolution fica cifrada e só no servidor.
- O painel exige login (com o código de 2 etapas).
- O histórico fica guardado. Conversas antigas podem ir para a lixeira, que já existe.

## 6. O que vou precisar de você na hora de ativar

1. A URL da Evolution e a chave global, digitadas por você no próprio painel.
2. Ler o QR Code com o celular da GR Scan.
3. Cadastrar o cron na Hostinger (eu passo a linha pronta).

## 7. Etapas

1. Conexão, fila e envio, com os testes usando uma Evolution simulada, como no Prótea.
2. Webhook e painel de conversas.
3. Mensagens automáticas, modelos e botões na ficha.
4. Cron, versão e publicação.
