<?php
/* Asaas FALSO para os testes (php -S 127.0.0.1:PORTA tests/asaas-falso.php). Estado em FAKE_ASAAS_DIR/estado.json;
   cada chamada vai para chamadas.log. Arquivo "falhar_nf" faz a nota dar erro. Chave aceita: $aact_prod_teste ou $aact_hmlg_teste. */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$dir = (string)getenv('FAKE_ASAAS_DIR');
$arq = "$dir/estado.json";
$e = is_file($arq) ? json_decode((string)file_get_contents($arq), true) : [];
$e += ['customers' => [], 'payments' => [], 'subscriptions' => [], 'invoices' => [], 'webhooks' => [], 'seq' => 0];
$metodo = $_SERVER['REQUEST_METHOD'];
$path = preg_replace('~^/v3~', '', (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$corpo = json_decode((string)file_get_contents('php://input'), true) ?: [];
header('Content-Type: application/json');
file_put_contents("$dir/chamadas.log", "$metodo $path " . json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
$chave = $_SERVER['HTTP_ACCESS_TOKEN'] ?? '';
if (!in_array($chave, ['$aact_prod_teste', '$aact_hmlg_teste'], true)) { http_response_code(401); echo '{"errors":[{"code":"invalid_access_token","description":"A chave de API fornecida é inválida"}]}'; exit; }
$salvar = function () use (&$e, $arq) { file_put_contents($arq, json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX); };
$novoId = function (string $p) use (&$e) { $e['seq']++; return $p . '_' . str_pad((string)$e['seq'], 6, '0', STR_PAD_LEFT); };
$erro = function (int $st, string $msg) { http_response_code($st); echo json_encode(['errors' => [['code' => 'invalid', 'description' => $msg]]], JSON_UNESCAPED_UNICODE); exit; };
$ok = function ($d) use ($salvar) { $salvar(); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
$pagamento = function (array $base) use (&$e, $novoId) {
    $id = $novoId('pay');
    $p = ['object' => 'payment', 'id' => $id, 'status' => 'PENDING', 'invoiceUrl' => "https://sandbox.asaas.com/i/$id",
        'bankSlipUrl' => ($base['billingType'] ?? '') === 'BOLETO' ? "https://sandbox.asaas.com/b/pdf/$id" : null] + $base;
    $e['payments'][$id] = $p;
    return $p;
};
$m = [];
if ($path === '/finance/balance') $ok(['balance' => 1234.56]);
if ($path === '/myAccount/commercialInfo') $ok(['companyName' => 'GR SCAN LTDA']);
if ($path === '/webhooks' && $metodo === 'GET') $ok(['data' => array_values($e['webhooks'])]);
if ($path === '/webhooks' && $metodo === 'POST') {
    if (strlen((string)($corpo['authToken'] ?? '')) < 32) $erro(400, 'authToken inválido');
    $id = $novoId('wh'); $e['webhooks'][$id] = ['id' => $id] + $corpo; $ok($e['webhooks'][$id]);
}
if (preg_match('~^/webhooks/([\w-]+)$~', $path, $m) && $metodo === 'PUT') {
    if (!isset($e['webhooks'][$m[1]])) $erro(404, 'não encontrado');
    $e['webhooks'][$m[1]] = ['id' => $m[1]] + $corpo; $ok($e['webhooks'][$m[1]]);
}
if ($path === '/customers' && $metodo === 'POST') {
    if (empty($corpo['cpfCnpj'])) $erro(400, 'CPF/CNPJ obrigatório');
    $id = $novoId('cus'); $e['customers'][$id] = ['id' => $id] + $corpo; $ok($e['customers'][$id]);
}
if (preg_match('~^/customers/([\w-]+)$~', $path, $m) && $metodo === 'PUT') {
    if (!isset($e['customers'][$m[1]])) $erro(404, 'não encontrado');
    $e['customers'][$m[1]] = $corpo + $e['customers'][$m[1]]; $ok($e['customers'][$m[1]]);
}
if ($path === '/payments' && $metodo === 'POST') {
    if (!isset($e['customers'][$corpo['customer'] ?? ''])) $erro(400, 'Cliente inexistente');
    if (($corpo['value'] ?? 0) < 5) $erro(400, 'O valor mínimo é R$ 5,00');
    $ok($pagamento($corpo));
}
if (preg_match('~^/payments/([\w-]+)(/\w+)?$~', $path, $m)) {
    $id = $m[1]; $sub = $m[2] ?? '';
    if (!isset($e['payments'][$id])) $erro(404, 'Cobrança não encontrada');
    $p = &$e['payments'][$id];
    if ($sub === '' && $metodo === 'GET') $ok($p);
    if ($sub === '' && $metodo === 'DELETE') { $p['status'] = 'DELETED'; $p['deleted'] = true; $ok(['deleted' => true, 'id' => $id]); }
    if ($sub === '/pixQrCode') $ok(['encodedImage' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'payload' => '00020126580014br.gov.bcb.pix0136' . $id . '5204000053039865802BR', 'expirationDate' => '2030-01-01 23:59:59']);
    if ($sub === '/receiveInCash') { $p['status'] = 'RECEIVED_IN_CASH'; $p['paymentDate'] = $corpo['paymentDate'] ?? date('Y-m-d'); $ok($p); }
}
if ($path === '/subscriptions' && $metodo === 'POST') {
    if (!isset($e['customers'][$corpo['customer'] ?? ''])) $erro(400, 'Cliente inexistente');
    $id = $novoId('sub');
    $e['subscriptions'][$id] = ['object' => 'subscription', 'id' => $id, 'status' => 'ACTIVE'] + $corpo;
    // como o Asaas: a primeira mensalidade já nasce, herdando a marcação
    $pagamento(['customer' => $corpo['customer'], 'subscription' => $id, 'billingType' => $corpo['billingType'], 'value' => $corpo['value'],
        'dueDate' => $corpo['nextDueDate'], 'description' => $corpo['description'] ?? '', 'externalReference' => $corpo['externalReference'] ?? null]);
    $ok($e['subscriptions'][$id]);
}
if (preg_match('~^/subscriptions/([\w-]+)(/payments)?$~', $path, $m)) {
    $id = $m[1];
    if (!isset($e['subscriptions'][$id])) $erro(404, 'Assinatura não encontrada');
    if (!empty($m[2])) $ok(['data' => array_values(array_filter($e['payments'], fn($p) => ($p['subscription'] ?? '') === $id && empty($p['deleted'])))]);
    if ($metodo === 'DELETE') {
        $e['subscriptions'][$id]['deleted'] = true;
        foreach ($e['payments'] as &$p) if (($p['subscription'] ?? '') === $id && $p['status'] === 'PENDING') { $p['status'] = 'DELETED'; $p['deleted'] = true; }
        $ok(['deleted' => true, 'id' => $id]);
    }
    if ($metodo === 'POST') {
        $e['subscriptions'][$id] = $corpo + $e['subscriptions'][$id];
        if (!empty($corpo['updatePendingPayments'])) foreach ($e['payments'] as &$p) if (($p['subscription'] ?? '') === $id && $p['status'] === 'PENDING') $p['value'] = $corpo['value'];
        $ok($e['subscriptions'][$id]);
    }
}
if ($path === '/invoices' && $metodo === 'POST') {
    if (isset($corpo['customer'])) { if (!isset($e['customers'][$corpo['customer']])) $erro(400, 'Cliente inexistente'); }
    elseif (!isset($e['payments'][$corpo['payment'] ?? ''])) $erro(400, 'Cobrança inexistente');
    if (empty($corpo['municipalServiceCode']) && empty($corpo['municipalServiceId'])) $erro(400, 'Informe o serviço municipal');
    $id = $novoId('inv'); $e['invoices'][$id] = ['object' => 'invoice', 'id' => $id, 'status' => 'SCHEDULED'] + $corpo; $ok($e['invoices'][$id]);
}
if (preg_match('~^/invoices/([\w-]+)/authorize$~', $path, $m)) {
    if (!isset($e['invoices'][$m[1]])) $erro(404, 'Nota não encontrada');
    $i = &$e['invoices'][$m[1]];
    if (is_file("$dir/falhar_nf")) { $i['status'] = 'ERROR'; $i['statusDescription'] = 'Inscrição municipal não informada'; }
    else { $i['status'] = 'AUTHORIZED'; $i['number'] = '000123'; $i['pdfUrl'] = 'https://sandbox.asaas.com/nf/' . $m[1] . '.pdf'; $i['xmlUrl'] = 'https://sandbox.asaas.com/nf/' . $m[1] . '.xml'; }
    $ok($i);
}
$erro(404, 'rota desconhecida: ' . $metodo . ' ' . $path);
