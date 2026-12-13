<?php
require_once __DIR__ . '/../../app/atendimentos.php';
require_once __DIR__ . '/../../app/orcamentos.php';
db()->exec("INSERT INTO admins (email, nome, senha_hash, criado_em) VALUES ('t@t.test', 'Teste', 'x', '2026-01-01')");
$ano = date('Y');

[$cid] = clinica_salvar(['nome' => 'Clínica Alfa', 'email' => 'alfa@clinica.test', 'telefone' => '21 98888-1111'], null, 1);
[$did] = dentista_salvar((int)$cid, ['nome' => 'Dr. Bruno'], null, 1);

// LGPD: paciente só com iniciais / primeiro nome
afirmar(paciente_ref_validar('M.S.')[1] === null && paciente_ref_validar('Maria')[1] === null && paciente_ref_validar('Maria S.')[1] === null, 'paciente: iniciais e primeiro nome aceitos');
afirmar(paciente_ref_validar('Maria da Silva')[1] !== null, 'paciente: nome completo é recusado');
afirmar(paciente_ref_validar('529.982.247-25')[1] !== null && paciente_ref_validar('Ana 21999990000')[1] !== null, 'paciente: CPF/telefone são recusados');

$novo = ['clinica_id' => $cid, 'dentista_id' => $did, 'data_hora' => '2026-12-15T10:00', 'paciente_ref' => 'J.P.', 'valor' => '385,00',
    'itens' => [
        ['dente' => '36', 'marca_implante' => 'Neodent', 'conexao' => 'GM', 'scan_body' => 'Neodent GM Scan Body', 'tibase' => 'Neodent GM TiBase'],
        ['dente' => '46', 'marca_implante' => 'Neodent', 'conexao' => 'GM', 'scan_body' => 'Singular Gold HE 4.1', 'tibase' => ''],
        ['dente' => '', 'marca_implante' => '', 'scan_body' => ''],
    ]];
[$id, $e] = atendimento_criar($novo, 1);
$a = atendimento_por_id((int)$id);
afirmar($id && !$e && $a['numero'] === "ATD-$ano-00001" && $a['status'] === 'agendado' && $a['data_hora'] === '2026-12-15 10:00:00' && (int)$a['valor_centavos'] === 38500, 'atendimento: criado com número, status, data e valor', $e);
[$id2] = atendimento_criar(['data_hora' => '2026-12-16 09:30'] + $novo, 1);
afirmar(atendimento_por_id((int)$id2)['numero'] === "ATD-$ano-00002", 'atendimento: número sequencial');

$it = atendimento_itens((int)$id);
afirmar(count($it) === 2, 'itens: linha vazia é ignorada');
afirmar((int)$it[0]['mesma_marca'] === 1 && (int)$it[1]['mesma_marca'] === 0, 'itens: Singular em implante Neodent é marcado como outra marca; Neodent em Neodent não');
afirmar(componentes_mesma_marca('Singular', 'Singular Gold HE 4.1', 'Singular TiBase HE') === 1 && componentes_mesma_marca('S.I.N.', 'SIN scan body', '') === 1, 'itens: comparação sem acento/pontuação');

[, $e] = atendimento_criar(['clinica_id' => 999] + $novo, 1);
afirmar(in_array('Escolha uma clínica ativa.', $e, true), 'atendimento: clínica inexistente é recusada');
[, $e] = atendimento_criar(['data_hora' => '31/12/2026'] + $novo, 1);
afirmar(in_array('Informe data e hora válidas.', $e, true), 'atendimento: data inválida é recusada');
[, $e] = atendimento_criar(['paciente_ref' => 'Maria da Silva Souza'] + $novo, 1);
afirmar((bool)$e, 'atendimento: nome completo do paciente é recusado');
[$cid2] = clinica_salvar(['nome' => 'Clínica Beta'], null, 1);
[, $e] = atendimento_criar(['clinica_id' => $cid2] + $novo, 1);
afirmar(in_array('O dentista escolhido não é desta clínica.', $e, true), 'atendimento: dentista de outra clínica é recusado');

// Status
[$ok, $m] = atendimento_mudar_status((int)$id, 'realizado', 1);
afirmar(!$ok && $m, 'status: agendado não pula para realizado');
afirmar(atendimento_mudar_status((int)$id, 'confirmado', 1)[0] && atendimento_mudar_status((int)$id, 'realizado', 1)[0], 'status: agendado → confirmado → realizado');
[$ok] = atendimento_mudar_status((int)$id, 'cancelado', 1);
afirmar(!$ok, 'status: realizado não pode ser cancelado');
atendimento_mudar_status((int)$id, 'arquivos_enviados', 1); atendimento_mudar_status((int)$id, 'faturado', 1);
[$ok, $m] = atendimento_mudar_status((int)$id, 'pago', 1, '');
afirmar(!$ok && str_contains($m, 'nota'), 'status: pago à mão exige nota');
afirmar(atendimento_mudar_status((int)$id, 'pago', 1, 'PIX recebido')[0] && atendimento_por_id((int)$id)['status'] === 'pago', 'status: pago com nota');
$ev = atendimento_eventos((int)$id);
afirmar(count($ev) === 6 && end($ev)['nota'] === 'PIX recebido', 'status: linha do tempo registra cada passo', count($ev));

// Remarcar
[$ok, $m] = atendimento_remarcar((int)$id2, '', 1);
afirmar(!$ok && str_contains($m, 'nova data'), 'remarcar: sem data é recusado');
[$ok] = atendimento_remarcar((int)$id2, '2026-12-18T14:00', 1);
$ev = atendimento_eventos((int)$id2);
afirmar($ok && atendimento_por_id((int)$id2)['data_hora'] === '2026-12-18 14:00:00' && end($ev)['para_status'] === 'remarcado', 'remarcar: nova data e evento "remarcado"');
[$ok] = atendimento_remarcar((int)$id, '2026-12-20T14:00', 1);
afirmar(!$ok, 'remarcar: atendimento já realizado/pago não muda de data');

// Agenda
afirmar(count(agenda_listar('2026-12-15', '2026-12-15')) === 1 && count(agenda_listar('2026-12-14', '2026-12-20')) === 2, 'agenda: filtra por período');
afirmar(count(agenda_listar('2026-12-01', '2026-12-31', 'pago')) === 1 && count(agenda_listar('2026-12-01', '2026-12-31', '', (int)$cid2)) === 0, 'agenda: filtra por status e clínica');
afirmar((int)agenda_listar('2026-12-15', '2026-12-15')[0]['n_outra_marca'] === 1, 'agenda: conta itens de outra marca');

// Conversão de orçamento
$orc = ['regiao' => 'niteroi', 'pacientes' => [['procedimento' => 'implante', 'implantes' => 1, 'transfers' => 1, 'tibases' => 1]],
    'dentes' => '36', 'elementos' => '1', 'data_desejada' => '', 'obs' => 'Paciente ansioso', 'nome' => 'Dra. Carla Nova', 'clinica' => 'Clínica Gama',
    'cro' => 'RJ-9', 'telefone' => '(21) 97777-0000', 'email' => 'carla@gama.test', 'preferencia' => 'WhatsApp', 'aceite_privacidade' => true, 'website' => ''];
[, $r] = orcamento_processar($orc, '127.0.0.1');
$oid = (int)db()->query('SELECT id FROM orcamentos ORDER BY id DESC LIMIT 1')->fetchColumn();
$o = db()->query("SELECT * FROM orcamentos WHERE id = $oid")->fetch();
$pv = orcamento_previa_conversao($o);
afirmar($pv['clinica'] === null && $pv['nova_clinica']['nome'] === 'Clínica Gama' && $pv['valor'] === 38500 && str_contains($pv['obs'], 'Dentes: 36'), 'conversão: prévia sem clínica cadastrada propõe nova', $pv);
[, $e] = atendimento_de_orcamento($oid, ['data_hora' => '', 'paciente_ref' => 'C.'], 1);
afirmar($e && (int)db()->query('SELECT COUNT(*) FROM clinicas')->fetchColumn() === 2, 'conversão: erro desfaz tudo (não cria clínica solta)');
[$aid, $e, $ja] = atendimento_de_orcamento($oid, ['data_hora' => '2026-12-17T08:00', 'paciente_ref' => 'C.'], 1);
$at = atendimento_por_id((int)$aid);
afirmar($aid && !$e && !$ja && $at['clinica_nome'] === 'Clínica Gama' && $at['dentista_nome'] === 'Dra. Carla Nova' && (int)$at['valor_centavos'] === 38500 && (int)$at['orcamento_id'] === $oid, 'conversão: cria clínica, dentista e atendimento', $e);
afirmar(db()->query("SELECT status FROM orcamentos WHERE id = $oid")->fetchColumn() === 'convertido', 'conversão: orçamento fica "convertido"');
[$aid2, , $ja2] = atendimento_de_orcamento($oid, ['data_hora' => '2026-12-19T08:00', 'paciente_ref' => 'C.'], 1);
afirmar($aid2 === $aid && $ja2 && (int)db()->query('SELECT COUNT(*) FROM atendimentos WHERE orcamento_id = ' . $oid)->fetchColumn() === 1, 'conversão: não converte duas vezes');
// Outro orçamento do mesmo e-mail encontra a clínica e o dentista
$orc['email'] = 'carla@gama.test'; $orc['dentes'] = '11';
orcamento_processar($orc, '127.0.0.2');
$o2 = db()->query('SELECT * FROM orcamentos ORDER BY id DESC LIMIT 1')->fetch();
$pv2 = orcamento_previa_conversao($o2);
afirmar($pv2['clinica'] && $pv2['clinica']['nome'] === 'Clínica Gama' && $pv2['dentista'] && $pv2['dentista']['nome'] === 'Dra. Carla Nova', 'conversão: reconhece clínica e dentista já cadastrados');
