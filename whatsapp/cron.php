<?php
/* Rotina do WhatsApp (a cada 10 minutos): situação da conexão, fila de reenvio e lembretes da véspera.
   Cron da Hostinger: php <caminho>/public_html/whatsapp/cron.php   (ou pela web com ?t=<token do webhook>) */
require __DIR__ . '/../app/whatsapp.php';
if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json');
    header('X-Robots-Tag: noindex, nofollow');
    $t = (string)($_GET['t'] ?? '');
    if ($t === '' || !hash_equals(wa_cfg()['webhook_token'], $t)) { http_response_code(403); exit('{"ok":false}'); }
}
echo json_enc(wa_rotina(true)) . "\n";
