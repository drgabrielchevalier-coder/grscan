<?php
require_once __DIR__ . '/clinicas.php';

/* Consulta de CEP e CNPJ em fontes públicas confiáveis, feita pelo servidor (o navegador do painel só fala com o
   próprio site): CEP na BrasilAPI (Correios e outras bases) com o ViaCEP de reserva; CNPJ na BrasilAPI (Receita
   Federal). Devolvem [dados|null, erro|null]. */

function consulta_base(string $qual): string {
    return $qual === 'viacep' ? (getenv('GRSCAN_VIACEP_URL') ?: 'https://viacep.com.br/ws') : (getenv('GRSCAN_BRASILAPI_URL') ?: 'https://brasilapi.com.br/api');
}

/* GET JSON: [status, dados|null] (status 0 = sem resposta) */
function consulta_get(string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: GRScan']]);
    $corpo = curl_exec($ch);
    $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $d = is_string($corpo) ? json_decode($corpo, true) : null;
    return [$corpo === false ? 0 : $st, is_array($d) ? $d : null];
}

function cep_buscar(string $cep): array {
    $cep = so_digitos($cep);
    if (strlen($cep) !== 8) return [null, 'CEP inválido: são 8 dígitos.'];
    [$st, $d] = consulta_get(consulta_base('brasilapi') . '/cep/v2/' . $cep);
    if ($st === 200 && $d && !empty($d['city'])) {
        return [['cep' => $cep, 'endereco' => (string)($d['street'] ?? ''), 'bairro' => (string)($d['neighborhood'] ?? ''),
            'cidade' => (string)$d['city'], 'uf' => (string)($d['state'] ?? ''), 'fonte' => 'BrasilAPI'], null];
    }
    $naoExiste = $st === 404;
    [$st2, $v] = consulta_get(consulta_base('viacep') . '/' . $cep . '/json/');
    if ($st2 === 200 && $v && empty($v['erro']) && !empty($v['localidade'])) {
        return [['cep' => $cep, 'endereco' => (string)($v['logradouro'] ?? ''), 'bairro' => (string)($v['bairro'] ?? ''),
            'cidade' => (string)$v['localidade'], 'uf' => (string)($v['uf'] ?? ''), 'fonte' => 'ViaCEP'], null];
    }
    if ($naoExiste || ($st2 === 200 && !empty($v['erro']))) return [null, 'CEP não encontrado. Confira os números.'];
    return [null, 'Não foi possível consultar o CEP agora. Preencha o endereço à mão.'];
}

function cnpj_buscar(string $cnpj): array {
    $cnpj = so_digitos($cnpj);
    if (strlen($cnpj) !== 14 || !cnpj_valido($cnpj)) return [null, 'CNPJ inválido (confira os dígitos).'];
    [$st, $d] = consulta_get(consulta_base('brasilapi') . '/cnpj/v1/' . $cnpj);
    if ($st === 404) return [null, 'CNPJ não encontrado na Receita Federal.'];
    if ($st !== 200 || !$d || empty($d['razao_social'])) return [null, 'Não foi possível consultar o CNPJ agora. Preencha à mão.'];
    $rua = trim(($d['descricao_tipo_de_logradouro'] ?? '') . ' ' . ($d['logradouro'] ?? ''));
    $tel = so_digitos((string)($d['ddd_telefone_1'] ?? ''));
    return [['razao_social' => (string)$d['razao_social'], 'nome_fantasia' => (string)($d['nome_fantasia'] ?? ''),
        'situacao' => (string)($d['descricao_situacao_cadastral'] ?? ''), 'cep' => so_digitos((string)($d['cep'] ?? '')),
        'endereco' => mb_convert_case(mb_strtolower($rua), MB_CASE_TITLE), 'numero' => (string)($d['numero'] ?? ''),
        'complemento' => (string)($d['complemento'] ?? ''), 'bairro' => mb_convert_case(mb_strtolower((string)($d['bairro'] ?? '')), MB_CASE_TITLE),
        'cidade' => mb_convert_case(mb_strtolower((string)($d['municipio'] ?? '')), MB_CASE_TITLE), 'uf' => (string)($d['uf'] ?? ''),
        'email' => mb_strtolower((string)($d['email'] ?? '')), 'telefone' => $tel, 'fonte' => 'Receita Federal (BrasilAPI)'], null];
}
