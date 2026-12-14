<?php
/* Webhook do Asaas da GR Scan: /webhooks/asaas.php. O Asaas manda o token no cabeçalho "asaas-access-token".
   A conta é a mesma do Prótea: eventos que não são da GR Scan são só ignorados. Cada evento é processado uma vez. */
require __DIR__ . '/../app/asaas.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('{"received":false}'); }
$esperado = asaas_cfg()['webhook_token'];
$veio = (string)($_SERVER['HTTP_ASAAS_ACCESS_TOKEN'] ?? '');
if ($esperado === '' || $veio === '' || !hash_equals($esperado, $veio)) { http_response_code(401); exit('{"received":false}'); }
$bruto = (string)file_get_contents('php://input', false, null, 0, 2 * 1024 * 1024);
$ev = json_decode($bruto, true);
if (!is_array($ev)) { http_response_code(400); exit('{"received":false}'); }
try {
    echo json_enc(['received' => true, 'feito' => asaas_webhook($ev, $bruto)]);
} catch (Throwable $e) {
    // 200 mesmo assim: o Asaas não pausa a fila; a rotina confere a cobrança depois
    error_log('GR Scan webhook Asaas: ' . $e->getMessage());
    echo '{"received":true,"erro":true}';
}
