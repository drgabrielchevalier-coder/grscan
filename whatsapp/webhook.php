<?php
/* Webhook da Evolution API: /whatsapp/webhook.php?t=<token>. Só aceita POST com o token certo. */
require __DIR__ . '/../app/whatsapp.php';
header('Content-Type: application/json');
header('X-Robots-Tag: noindex, nofollow');
$t = (string)($_GET['t'] ?? '');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $t === '' || !hash_equals(wa_cfg()['webhook_token'], $t)) { http_response_code(403); exit('{"ok":false}'); }
$p = json_decode((string)file_get_contents('php://input', false, null, 0, 5 * 1024 * 1024), true);
if (!is_array($p)) exit('{"ok":true,"ignorado":true}');
try {
    echo json_enc(['ok' => true, 'feito' => wa_webhook($p)]);
} catch (Throwable $e) {
    error_log('GR Scan webhook WhatsApp: ' . $e->getMessage());
    http_response_code(500);
    echo '{"ok":false}';
}
