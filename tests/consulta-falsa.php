<?php
/* BrasilAPI e ViaCEP falsos para os testes (php -S 127.0.0.1:PORTA tests/consulta-falsa.php).
   /api/cep/v2/CEP, /api/cnpj/v1/CNPJ e /ws/CEP/json/. O CEP 99999999 não existe; o 01001000 só o ViaCEP conhece
   (a BrasilAPI responde 500, para testar a reserva). */
header('Content-Type: application/json; charset=utf-8');
$p = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$fim = function (int $st, array $d) { http_response_code($st); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
if (preg_match('~^/api/cep/v2/(\d{8})$~', $p, $m)) {
    if ($m[1] === '25065080') $fim(200, ['cep' => '25065080', 'state' => 'RJ', 'city' => 'Duque de Caxias', 'neighborhood' => 'Vila São Luís', 'street' => 'Rua Vereador José Pedro Barbosa Filho', 'service' => 'open-cep']);
    if ($m[1] === '01001000') $fim(500, ['message' => 'Todos os serviços de CEP retornaram erro.']);
    $fim(404, ['message' => 'Todos os serviços de CEP retornaram erro.', 'type' => 'service_error']);
}
if (preg_match('~^/ws/(\d{8})/json/$~', $p, $m)) {
    if ($m[1] === '01001000') $fim(200, ['cep' => '01001-000', 'logradouro' => 'Praça da Sé', 'bairro' => 'Sé', 'localidade' => 'São Paulo', 'uf' => 'SP']);
    $fim(200, ['erro' => 'true']);
}
if (preg_match('~^/api/cnpj/v1/(\d{14})$~', $p, $m)) {
    if ($m[1] === '69304216000147') $fim(200, ['cnpj' => $m[1], 'razao_social' => 'ALFA ODONTOLOGIA LTDA', 'nome_fantasia' => 'CLINICA ALFA', 'descricao_situacao_cadastral' => 'ATIVA',
        'cep' => '20040002', 'descricao_tipo_de_logradouro' => 'AVENIDA', 'logradouro' => 'RIO BRANCO', 'numero' => '156', 'complemento' => 'SALA 1201', 'bairro' => 'CENTRO',
        'municipio' => 'RIO DE JANEIRO', 'uf' => 'RJ', 'email' => 'FIN@ALFA.TEST', 'ddd_telefone_1' => '2133334444']);
    $fim(404, ['message' => 'CNPJ ' . $m[1] . ' não encontrado.']);
}
$fim(404, ['message' => 'rota desconhecida']);
