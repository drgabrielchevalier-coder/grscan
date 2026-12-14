<?php
/* Rotina do painel (a cada 10 minutos): WhatsApp (conexão, fila de reenvio, lembretes da véspera) e
   Asaas (confere cobranças em aberto, mensalidades das assinaturas e notas que falharam, a cada 30 min).
   Cron da Hostinger: php <caminho>/public_html/whatsapp/cron.php   (ou pela web com ?t=<token do webhook do WhatsApp>) */
require __DIR__ . '/../app/asaas.php';
if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json');
    header('X-Robots-Tag: noindex, nofollow');
    $t = (string)($_GET['t'] ?? '');
    if ($t === '' || !hash_equals(wa_cfg()['webhook_token'], $t)) { http_response_code(403); exit('{"ok":false}'); }
}
$r = wa_rotina(true);
try { $r += asaas_rotina(); } catch (Throwable $e) { error_log('GR Scan rotina Asaas: ' . $e->getMessage()); $r['asaas'] = 'erro'; }
echo json_enc($r) . "\n";
