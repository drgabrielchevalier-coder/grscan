<?php
/* Busca de CEP e CNPJ para os formulários do painel (JSON). Só para quem está logado. */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/consulta.php';
exigir_admin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (isset($_GET['cep'])) [$d, $e] = cep_buscar((string)$_GET['cep']);
elseif (isset($_GET['cnpj'])) [$d, $e] = cnpj_buscar((string)$_GET['cnpj']);
else { http_response_code(400); exit('{"ok":false}'); }
echo json_enc($d ? ['ok' => true] + $d : ['ok' => false, 'erro' => $e]);
