<?php
require_once __DIR__ . '/../../app/clinicas.php';
db()->exec("INSERT INTO admins (email, nome, senha_hash, criado_em) VALUES ('t@t.test', 'Teste', 'x', '2026-01-01')");

afirmar(cnpj_valido('69304216000147'), 'cnpj: CNPJ da GR Scan é válido');
afirmar(!cnpj_valido('69304216000148') && !cnpj_valido('11111111111111'), 'cnpj: dígito errado e repetido são inválidos');
afirmar(cpf_valido('52998224725') && !cpf_valido('52998224726') && !cpf_valido('00000000000'), 'cpf: válido e inválidos');
afirmar(telefone_normalizar('(21) 99211-4630') === '5521992114630' && telefone_normalizar('+55 21 3333-4444') === '552133334444', 'telefone: normalizado para 55DDD');
afirmar(telefone_normalizar('123') === null && telefone_normalizar('') === '', 'telefone: curto é inválido; vazio é permitido');

$base = ['nome' => 'Clínica Sorriso', 'documento' => '69.304.216/0001-47', 'email' => 'contato@sorriso.test', 'telefone' => '(21) 99999-0000',
    'regiao' => 'niteroi', 'dia_vencimento' => '10', 'parceira' => '1', 'whatsapp_consentimento' => '1'];
[$id, $e] = clinica_salvar($base, null, 1);
$c = clinica_por_id((int)$id);
afirmar($id && !$e && $c['documento'] === '69304216000147' && $c['nf_tomador'] === 'cnpj' && $c['telefone'] === '5521999990000', 'clínica: criada com documento, NF no CNPJ e telefone normalizados', $e);
afirmar($c['whatsapp_consentimento'] !== null && (int)$c['parceira'] === 1 && (int)$c['dia_vencimento'] === 10, 'clínica: consentimento do WhatsApp gravado com data');

[$id2, $e2] = clinica_salvar(['nome' => 'Outra'] + $base, null, 1);
afirmar(!$id2 && in_array('Já existe um cadastro ativo com este documento.', $e2, true), 'clínica: documento duplicado é recusado', $e2);
[, $e3] = clinica_salvar(['documento' => '69304216000148'] + $base, null, 1);
afirmar(in_array('CNPJ inválido (confira os dígitos).', $e3, true), 'clínica: CNPJ inválido é recusado');
[, $e4] = clinica_salvar(['dia_vencimento' => '31', 'documento' => ''] + $base, null, 1);
afirmar(in_array('Dia de vencimento: de 1 a 28.', $e4, true), 'clínica: vencimento dia 31 é recusado');
[, $e5] = clinica_salvar(['regiao' => 'marte', 'documento' => ''] + $base, null, 1);
afirmar(in_array('Região inválida.', $e5, true), 'clínica: região desconhecida é recusada');
[, $e6] = clinica_salvar(['nome' => '  '] + $base, null, 1);
afirmar(in_array('Informe o nome.', $e6, true), 'clínica: nome obrigatório');

// Pessoa física: NF no CPF
[$idCpf] = clinica_salvar(['nome' => 'Dr. Consultório', 'tipo' => 'dentista', 'documento' => '529.982.247-25'], null, 1);
afirmar(clinica_por_id((int)$idCpf)['nf_tomador'] === 'cpf', 'clínica: NF no CPF quando o documento é CPF');

// Edição: mantém a data do consentimento; desmarcar apaga
$antes = clinica_por_id((int)$id);
db()->prepare('UPDATE clinicas SET atualizado_em = ? WHERE id = ?')->execute(['2000-01-01 00:00:00', $id]);
clinica_salvar(['nome' => 'Clínica Sorriso Ltda'] + $base, (int)$id, 1);
$depois = clinica_por_id((int)$id);
afirmar($depois['nome'] === 'Clínica Sorriso Ltda' && $depois['whatsapp_consentimento'] === $antes['whatsapp_consentimento'] && $depois['atualizado_em'] !== '2000-01-01 00:00:00', 'clínica: edição grava e mantém a data do consentimento');
$sem = $base; unset($sem['whatsapp_consentimento']);
clinica_salvar($sem, (int)$id, 1);
afirmar(clinica_por_id((int)$id)['whatsapp_consentimento'] === null, 'clínica: desmarcar o consentimento apaga a data');
$acoes = array_column(db()->query('SELECT acao FROM auditoria')->fetchAll(), 'acao');
afirmar(in_array('clinica_criada', $acoes, true) && in_array('whatsapp_consentimento_dado', $acoes, true) && in_array('whatsapp_consentimento_retirado', $acoes, true), 'clínica: auditoria registra criação e consentimento');

// Busca
afirmar(count(clinicas_listar('sorriso')) === 1 && count(clinicas_listar('69304216')) === 1 && count(clinicas_listar('nada-disso')) === 0, 'clínica: busca por nome e documento');

// Dentistas
[$did, $de] = dentista_salvar((int)$id, ['nome' => 'Dra. Ana', 'cro' => 'RJ-123', 'telefone' => '21988887777'], null, 1);
afirmar($did && !$de && count(dentistas_da_clinica((int)$id)) === 1, 'dentista: criado na clínica');
[, $de2] = dentista_salvar((int)$id, ['nome' => ''], null, 1);
afirmar((bool)$de2, 'dentista: nome obrigatório');
dentista_ativar((int)$id, (int)$did, false, 1);
afirmar(count(dentistas_da_clinica((int)$id, true)) === 0, 'dentista: desativado sai da lista de ativos');

// Laboratórios
[$lid, $le] = laboratorio_salvar(['nome' => 'Lab Prótese RJ', 'telefone' => '2122223333'], null, 1);
afirmar($lid && !$le && count(laboratorios_listar()) === 1, 'laboratório: criado');
