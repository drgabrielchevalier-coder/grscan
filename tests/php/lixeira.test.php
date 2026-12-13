<?php
require_once __DIR__ . '/../../app/lixeira.php';
db()->exec("INSERT INTO admins (email, nome, senha_hash, criado_em) VALUES ('t@t.test', 'Teste', 'x', '2026-01-01')");
$ano = date('Y');

[$cid] = clinica_salvar(['nome' => 'Clínica Alfa', 'telefone' => '21 98888-1111'], null, 1);
[$did] = dentista_salvar((int)$cid, ['nome' => 'Dr. Bruno'], null, 1);
[$did2] = dentista_salvar((int)$cid, ['nome' => 'Dra. Carla'], null, 1);
[$lab] = laboratorio_salvar(['nome' => 'Lab Prótese'], null, 1);
$base = ['clinica_id' => $cid, 'dentista_id' => $did, 'laboratorio_id' => $lab, 'data_hora' => date('Y-m-d') . 'T10:00', 'paciente_ref' => 'J.P.'];
[$a1] = atendimento_criar($base, 1);
[$a2] = atendimento_criar(['data_hora' => date('Y-m-d') . 'T14:00'] + $base, 1);
$a1 = (int)$a1; $a2 = (int)$a2;
[$u] = upload_iniciar($a1, 'scan.stl', 4, 1); upload_parte($u, 0, 'abcd'); [$fid] = upload_concluir($u, 1);
$caminho = arquivo_caminho_completo(arquivo_por_id((int)$fid));
atendimento_mudar_status($a1, 'confirmado', 1); atendimento_mudar_status($a1, 'realizado', 1);
[$cod] = link_gerar($a1, 1);

// Prévia
$pre = lixeira_previa('clinica', (int)$cid);
afirmar($pre['descricao'] === 'Clínica Alfa' && lixeira_previa('laboratorio', (int)$lab)['descricao'] === 'Laboratório Lab Prótese' && $pre['junto'] === 'Vão junto: 2 dentistas, 2 atendimentos, 1 arquivo.', 'prévia: clínica mostra o que vai junto', $pre);
afirmar(strpos(lixeira_previa('atendimento', $a1)['junto'], '1 link ativo') !== false, 'prévia: atendimento avisa do link ativo');

// Atendimento sozinho
[$ex1] = lixeira_excluir('atendimento', $a2, 1);
afirmar($ex1 && count(agenda_listar(date('Y-m-d'), date('Y-m-d'))) === 1, 'atendimento: excluído some da agenda');
afirmar(lixeira_excluir('atendimento', $a2, 1)[0] === null, 'atendimento: não exclui duas vezes');
afirmar(lixeira_restaurar((int)$ex1, 1)[0] && count(agenda_listar(date('Y-m-d'), date('Y-m-d'))) === 2, 'atendimento: restaurado volta para a agenda');

// Clínica leva dentistas e atendimentos
[$exC] = lixeira_excluir('clinica', (int)$cid, 1);
afirmar(!clinicas_listar('', null) && !dentistas_da_clinica((int)$cid) && !agenda_listar(date('Y-m-d'), date('Y-m-d')), 'clínica: some da lista, com dentistas e atendimentos');
afirmar(link_validar($cod)[1] === 'invalido', 'clínica: link de download para de abrir');
afirmar(lixeira_exclusao_do_item('atendimento', $a1)['id'] === $exC, 'clínica: atendimento aponta para a exclusão da clínica');
afirmar(count(lixeira_listar()) === 1 && lixeira_listar()[0]['dias_restantes'] === 30, 'lixeira: lista com 30 dias restantes');
afirmar(lixeira_restaurar((int)$exC, 1)[0] && count(dentistas_da_clinica((int)$cid)) === 2 && count(agenda_listar(date('Y-m-d'), date('Y-m-d'))) === 2, 'clínica: restaurada volta com dentistas e atendimentos');
afirmar(link_validar($cod)[0] !== null, 'clínica: link volta a abrir');

// Atendimento excluído antes da clínica: restaurar o atendimento pede a clínica primeiro
[$exA] = lixeira_excluir('atendimento', $a2, 1);
[$exC2] = lixeira_excluir('clinica', (int)$cid, 1);
[$ok, $e] = lixeira_restaurar((int)$exA, 1);
afirmar(!$ok && strpos($e, 'restaure a clínica primeiro') !== false, 'restaurar: atendimento de clínica na lixeira pede a clínica primeiro');
lixeira_restaurar((int)$exC2, 1);
afirmar(lixeira_exclusao_do_item('atendimento', $a2)['id'] === $exA, 'restaurar a clínica não traz o atendimento excluído antes');

// Dentista e laboratório apagados de vez: atendimento guarda o nome
[$exL] = lixeira_excluir('laboratorio', (int)$lab, 1);
afirmar(!laboratorios_listar(null) && atendimento_por_id($a1)['laboratorio_nome'] === 'Lab Prótese', 'laboratório: some da lista e o atendimento ainda mostra o nome');
lixeira_apagar((int)$exL, 1);
$at = atendimento_por_id($a1);
afirmar($at['laboratorio_id'] === null && strpos($at['obs'], 'Laboratório: Lab Prótese (cadastro apagado)') !== false, 'laboratório apagado: nome guardado nas observações');

// Orçamento
db()->prepare("INSERT INTO orcamentos (numero, criado_em, dados_json, pedido_json, calculo_json, total_centavos, subtotal_centavos, pendente, status, assinatura, ip) VALUES (?, ?, '{}', '{}', '{}', 100, 100, 0, 'solicitado', 'x', '')")
    ->execute(["GRS-$ano-00001", agora()]);
$oid = (int)db()->lastInsertId();
db()->prepare('UPDATE atendimentos SET orcamento_id = ? WHERE id = ?')->execute([$oid, $a1]);
[$exO] = lixeira_excluir('orcamento', $oid, 1);
afirmar(lixeira_previa('orcamento', $oid) === null && (int)atendimento_por_id($a1)['orcamento_id'] === $oid, 'orçamento: na lixeira e o atendimento continua');
lixeira_apagar((int)$exO, 1);
afirmar(atendimento_por_id($a1)['orcamento_id'] === null && (int)db()->query("SELECT COUNT(*) FROM numeros_apagados WHERE numero = 'GRS-$ano-00001'")->fetchColumn() === 1, 'orçamento apagado: vínculo zerado e número guardado');

// Limpeza de 30 dias: clínica apagada de vez com tudo (inclusive o atendimento excluído antes)
[$exC3] = lixeira_excluir('clinica', (int)$cid, 1);
db()->prepare('UPDATE exclusoes SET criado_em = ? WHERE id = ?')->execute(['2020-01-01 00:00:00', $exC3]);
afirmar(lixeira_limpar_vencidos() === 1, 'limpeza: exclusão vencida apagada');
$n = fn($t) => (int)db()->query("SELECT COUNT(*) FROM $t")->fetchColumn();
afirmar($n('clinicas') === 0 && $n('dentistas') === 0 && $n('atendimentos') === 0 && $n('arquivos') === 0 && $n('links_download') === 0, 'limpeza: linhas apagadas (clínica, dentistas, atendimentos, arquivos, links)');
afirmar(!is_file($caminho), 'limpeza: arquivo apagado do disco');
afirmar($n('exclusoes') === 0, 'limpeza: exclusão do atendimento que saiu junto também some');
afirmar((int)db()->query("SELECT COUNT(*) FROM auditoria WHERE acao = 'lixeira_apagar'")->fetchColumn() >= 3, 'auditoria: exclusões ficam no histórico');

// Numeração não é reaproveitada
[$c2] = clinica_salvar(['nome' => 'Clínica Beta'], null, 1);
[$a3] = atendimento_criar(['clinica_id' => $c2, 'data_hora' => '2026-12-20T10:00', 'paciente_ref' => 'A.B.'], 1);
afirmar(atendimento_por_id((int)$a3)['numero'] === "ATD-$ano-00003", 'numeração: número de atendimento apagado não volta');
