# B2 — WhatsApp pela Evolution: plano

> **Execução:** o Claude executa nesta sessão, com testes e um commit por tarefa. A publicação foi autorizada pelo dono.

**Desenho:** `docs/superpowers/specs/2026-12-13-b2-whatsapp-evolution-design.md`.

1. **Biblioteca `app/whatsapp.php`:**
   - tabelas `wa_config`, `wa_conversas`, `wa_mensagens` e `wa_modelos`;
   - chave da Evolution cifrada (AES-256-GCM, com uma chave em `grscan-dados/`);
   - cliente HTTP;
   - conectar (QR), situação e desconectar;
   - enviar texto e documento, com a fila de reenvio (até 3 tentativas);
   - webhook: QR, conexão, mensagem recebida ou enviada pelo celular, situação da entrega;
   - número no formato canônico (com o 9 do celular);
   - vínculo automático com clínica ou dentista;
   - modelos com os campos `{dentista}`, `{data}` etc.;
   - gatilhos: agendado, remarcado, cancelado, arquivos, véspera;
   - `wa_rotina` (véspera e fila).

   Testes PHP com uma Evolution falsa (`tests/evolution-falsa.php`).
2. **Webhook e cron públicos:** `whatsapp/webhook.php?t=` e `whatsapp/cron.php` (pela linha de comando ou com `?t=`),
   e o `.htaccess` da pasta.
3. **Painel:**
   - `admin/whatsapp-config.php` (master): servidor, conectar com o QR, teste, desconectar, modelos e a linha do cron;
   - `admin/whatsapp.php`: conversas, envio de texto e de anexo, nova conversa, vincular contato e atualização a cada 5 s;
   - na ficha do atendimento: botões de envio e histórico;
   - menu com o número de não lidas;
   - gatilhos nas ações do painel.
4. **Testes de navegador** com a Evolution falsa.
5. **Versão 2.10 e publicação.**
