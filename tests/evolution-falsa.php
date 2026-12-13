<?php
/* Evolution API FALSA para os testes (php -S 127.0.0.1:PORTA tests/evolution-falsa.php).
   Estado em FAKE_EVO_DIR: "estado" (open/connecting/close), "existe", "chave" esperada e "envios.log" (um JSON por linha). */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$dir = (string)getenv('FAKE_EVO_DIR');
$ler = fn($n, $p = '') => is_file("$dir/$n") ? trim((string)file_get_contents("$dir/$n")) : $p;
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$corpo = json_decode((string)file_get_contents('php://input'), true) ?: [];
header('Content-Type: application/json');
if (($_SERVER['HTTP_APIKEY'] ?? '') !== $ler('chave', 'chave-teste')) { http_response_code(401); echo '{"status":401,"error":"Unauthorized","response":{"message":"Unauthorized"}}'; exit; }
file_put_contents("$dir/chamadas.log", $_SERVER['REQUEST_METHOD'] . ' ' . $path . ' ' . json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
$qr = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
if ($path === '/instance/create') {
    if ($ler('existe') === '1') { http_response_code(403); echo '{"status":403,"response":{"message":["This name \"grscan\" is already in use."]}}'; exit; }
    file_put_contents("$dir/existe", '1'); file_put_contents("$dir/estado", 'connecting');
    echo json_encode(['instance' => ['instanceName' => $corpo['instanceName'] ?? '', 'status' => 'created'], 'hash' => 'tok', 'qrcode' => ['base64' => 'data:image/png;base64,' . $qr]]); exit;
}
if (str_starts_with($path, '/webhook/set/')) { echo '{"webhook":{"enabled":true}}'; exit; }
if (str_starts_with($path, '/instance/connect/')) { echo json_encode(['base64' => 'data:image/png;base64,' . $qr, 'code' => '2@abc']); exit; }
if (str_starts_with($path, '/instance/connectionState/')) {
    if ($ler('existe') !== '1') { http_response_code(404); echo '{"status":404}'; exit; }
    echo json_encode(['instance' => ['instanceName' => 'grscan', 'state' => $ler('estado', 'close')]]); exit;
}
if (str_starts_with($path, '/instance/fetchInstances')) { echo '[{"name":"grscan","ownerJid":"5521992114630@s.whatsapp.net","profileName":"GR Scan","connectionStatus":"open"}]'; exit; }
if (str_starts_with($path, '/instance/logout/')) { file_put_contents("$dir/estado", 'close'); echo '{"status":"SUCCESS"}'; exit; }
if (str_starts_with($path, '/message/sendText/') || str_starts_with($path, '/message/sendMedia/')) {
    if ($ler('estado') !== 'open') { http_response_code(400); echo '{"status":400,"response":{"message":"Connection Closed"}}'; exit; }
    if ($ler('falhar') === '1') { http_response_code(500); echo '{"status":500,"response":{"message":"erro simulado"}}'; exit; }
    $id = 'EVO' . bin2hex(random_bytes(6));
    if (isset($corpo['media'])) $corpo['media'] = 'base64:' . strlen((string)$corpo['media']);
    file_put_contents("$dir/envios.log", json_encode(['id' => $id, 'rota' => $path] + $corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    echo json_encode(['key' => ['remoteJid' => ($corpo['number'] ?? '') . '@s.whatsapp.net', 'fromMe' => true, 'id' => $id], 'status' => 'PENDING']); exit;
}
if (str_starts_with($path, '/chat/getBase64FromMediaMessage/')) { echo json_encode(['mimetype' => 'application/pdf', 'base64' => base64_encode('%PDF-1.4 teste')]); exit; }
http_response_code(404);
echo '{}';
