<?php
/* Gestão: atendimentos (agenda), status, componentes por implante e conversão de orçamento.
   LGPD: do paciente guardamos só iniciais ou primeiro nome (paciente_ref). */
declare(strict_types=1);
require_once __DIR__ . '/clinicas.php';
require_once __DIR__ . '/novidades.php';
require_once __DIR__ . '/agenda-atendimentos.php';

const ATD_STATUS = [
    'pre_agendado' => 'Pré-agendado', 'agendado' => 'Agendado', 'confirmado' => 'Confirmado', 'realizado' => 'Realizado',
    'arquivos_enviados' => 'Arquivos enviados', 'faturado' => 'Faturado', 'pago' => 'Pago', 'cancelado' => 'Cancelado',
];
/* Para onde cada status pode ir (remarcar é feito mudando a data, em agendado/confirmado) */
const ATD_TRANSICOES = [
    'pre_agendado' => ['agendado', 'cancelado'],
    'agendado' => ['confirmado', 'cancelado'],
    'confirmado' => ['realizado', 'cancelado'],
    'realizado' => ['arquivos_enviados'],
    'arquivos_enviados' => ['faturado'],
    'faturado' => ['pago'],
    'pago' => [],
    'cancelado' => ['agendado'],
];
const ATD_ACAO_ROTULO = [
    'confirmado' => 'Confirmar', 'realizado' => 'Marcar como realizado', 'arquivos_enviados' => 'Arquivos enviados',
    'faturado' => 'Faturar', 'pago' => 'Marcar como pago', 'cancelado' => 'Cancelar', 'agendado' => 'Reabrir (agendado)',
];

/* "2026-12-15T10:00" ou "2026-12-15 10:00[:00]" → "2026-12-15 10:00:00"; inválido → null */
function data_hora_normalizar($v): ?string {
    $v = str_replace('T', ' ', trim((string)$v));
    foreach (['!Y-m-d H:i', '!Y-m-d H:i:s'] as $f) {
        $d = DateTime::createFromFormat($f, $v);
        if ($d && $d->format(strlen($v) === 16 ? 'Y-m-d H:i' : 'Y-m-d H:i:s') === $v) return $d->format('Y-m-d H:i:00');
    }
    return null;
}

/* Iniciais ou primeiro nome; recusa nome completo, números (CPF/telefone) e textos longos */
function paciente_ref_validar($v): array {
    $r = preg_replace('/\s+/u', ' ', trim((string)$v));
    if ($r === '') return ['', 'Informe as iniciais ou o primeiro nome do paciente.'];
    if (mb_strlen($r) > 30) return [$r, 'Paciente: use só iniciais ou o primeiro nome (até 30 caracteres).'];
    if (preg_match('/\d/', $r)) return [$r, 'Paciente: não use números (CPF, telefone ou prontuário).'];
    if (count(explode(' ', $r)) > 2) return [$r, 'Paciente: use só iniciais ou o primeiro nome, não o nome completo (LGPD).'];
    return [$r, null];
}

function normalizar_marca(string $s): string {
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
    return preg_replace('/[^a-z0-9]+/', ' ', str_replace(['.', "'"], '', $s));
}

/* 1 quando scan body e TiBase preenchidos são da mesma marca do implante (o nome da marca aparece neles) */
function componentes_mesma_marca(string $marca, string $scanBody, string $tibase): int {
    $m = trim(normalizar_marca($marca));
    if ($m === '') return 1;
    foreach ([$scanBody, $tibase] as $comp) {
        $c = ' ' . trim(normalizar_marca($comp)) . ' ';
        if (trim($c) !== '' && !str_contains($c, ' ' . $m . ' ')) return 0;
    }
    return 1;
}

function atendimento_numero_novo(): string {
    $ano = date('Y');
    $st = db()->prepare("SELECT numero FROM (SELECT numero FROM atendimentos UNION ALL SELECT numero FROM numeros_apagados) AS t WHERE numero LIKE ? ORDER BY numero DESC LIMIT 1");
    $st->execute(["ATD-$ano-%"]);
    $ult = (string)$st->fetchColumn();
    $n = $ult ? (int)substr($ult, -5) + 1 : 1;
    return sprintf('ATD-%s-%05d', $ano, $n);
}

/* Descrição do valor nas guias: a digitada no caso ou "Escaneamento (N elementos)" (+ deslocamento, se o orçamento cobrou) */
function atendimento_valor_descricao(array $a, ?array $itens = null): string {
    if (trim((string)($a['valor_descricao'] ?? '')) !== '') return trim((string)$a['valor_descricao']);
    $n = count($itens ?? atendimento_itens((int)$a['id']));
    $t = 'Escaneamento' . ($n ? ' (' . $n . ($n === 1 ? ' elemento)' : ' elementos)') : '');
    if (!empty($a['orcamento_id'])) {
        $st = db()->prepare('SELECT calculo_json FROM orcamentos WHERE id = ?'); $st->execute([(int)$a['orcamento_id']]);
        foreach ((json_decode((string)$st->fetchColumn(), true)['itens'] ?? []) as $it)
            if (($it['tipo'] ?? '') === 'deslocamento' && (int)($it['total'] ?? 0) > 0) { $t .= ' + deslocamento'; break; }
    }
    return $t;
}

/* Valida os campos comuns de criar/editar. Devolve [dados, erros] */
function atendimento_validar(array $d): array {
    $e = [];
    $c = [
        'clinica_id' => inteiro_ou_null($d['clinica_id'] ?? null),
        'dentista_id' => inteiro_ou_null($d['dentista_id'] ?? '') ?: null,
        'laboratorio_id' => inteiro_ou_null($d['laboratorio_id'] ?? '') ?: null,
        'data_hora' => data_hora_normalizar($d['data_hora'] ?? ''),
        'endereco' => texto($d['endereco'] ?? '', 240),
        'obs' => texto($d['obs'] ?? '', 2000),
        'valor_descricao' => texto($d['valor_descricao'] ?? '', 160),
    ];
    [$c['paciente_ref'], $ep] = paciente_ref_validar($d['paciente_ref'] ?? '');
    if ($ep) $e[] = $ep;
    $cli = $c['clinica_id'] ? clinica_por_id($c['clinica_id']) : null;
    if (!$cli || !$cli['ativo']) $e[] = 'Escolha uma clínica ativa.';
    if ($c['dentista_id']) {
        $st = db()->prepare('SELECT COUNT(*) FROM dentistas WHERE id = ? AND clinica_id = ? AND excluido_em IS NULL');
        $st->execute([$c['dentista_id'], $c['clinica_id'] ?? 0]);
        if (!(int)$st->fetchColumn()) $e[] = 'O dentista escolhido não é desta clínica.';
    }
    if ($c['laboratorio_id'] && !laboratorio_por_id($c['laboratorio_id'])) $e[] = 'Laboratório não encontrado.';
    if (!$c['data_hora']) $e[] = 'Informe data e hora válidas.';
    $v = $d['valor'] ?? '';
    if (is_int($v)) $c['valor_centavos'] = $v;
    else {
        $c['valor_centavos'] = dinheiro_para_centavos((string)$v);
        if ($c['valor_centavos'] === false) { $e[] = 'Valor inválido (ex.: 385,00).'; $c['valor_centavos'] = null; }
    }
    return [$c, $e];
}

function atendimento_evento(int $id, ?int $adminId, ?string $de, string $para, string $nota = ''): void {
    db()->prepare('INSERT INTO atendimento_eventos (atendimento_id, admin_id, de_status, para_status, nota, criado_em) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$id, $adminId, $de, $para, mb_substr($nota, 0, 500), agora()]);
    portal_novidade_do_evento($id, $de, $para, $nota);
    atd_google_do_evento($id, $de, $para);
}

/* Cria um atendimento. Devolve [id|null, erros] */
function atendimento_criar(array $d, int $adminId, ?int $orcamentoId = null): array {
    [$c, $e] = atendimento_validar($d);
    if ($e) return [null, $e];
    $agora = agora();
    $c['numero'] = atendimento_numero_novo();
    $c['orcamento_id'] = $orcamentoId;
    $c['status'] = 'agendado';
    $campos = array_keys($c);
    db()->prepare('INSERT INTO atendimentos (' . implode(', ', $campos) . ', criado_em, atualizado_em) VALUES (' . str_repeat('?, ', count($campos)) . '?, ?)')
        ->execute([...array_values($c), $agora, $agora]);
    $id = (int)db()->lastInsertId();
    atendimento_evento($id, $adminId, null, 'agendado', $orcamentoId ? 'criado a partir do orçamento' : '');
    auditar($adminId, 'atendimento_criado', ['numero' => $c['numero']]);
    if (isset($d['itens']) && is_array($d['itens'])) atendimento_itens_salvar($id, $d['itens']);
    return [$id, []];
}

/* Edita os dados (não o status). Mudar a data de um atendimento agendado/confirmado registra "remarcado". */
function atendimento_editar(int $id, array $d, int $adminId): array {
    $a = atendimento_por_id($id);
    if (!$a) return [null, ['Atendimento não encontrado.']];
    [$c, $e] = atendimento_validar($d);
    if ($e) return [null, $e];
    if ($c['data_hora'] !== $a['data_hora'] && !in_array($a['status'], ['agendado', 'confirmado', 'cancelado'], true)) {
        return [null, ['A data só pode mudar enquanto o atendimento não foi realizado.']];
    }
    $campos = array_keys($c);
    db()->prepare('UPDATE atendimentos SET ' . implode(', ', array_map(fn($k) => "$k = ?", $campos)) . ', atualizado_em = ? WHERE id = ?')
        ->execute([...array_values($c), agora(), $id]);
    if ($c['data_hora'] !== $a['data_hora']) {
        atendimento_evento($id, $adminId, $a['status'], 'remarcado', 'de ' . date('d/m/Y H:i', strtotime($a['data_hora'])) . ' para ' . date('d/m/Y H:i', strtotime($c['data_hora'])));
    }
    auditar($adminId, 'atendimento_editado', ['numero' => $a['numero']]);
    if (isset($d['itens']) && is_array($d['itens'])) atendimento_itens_salvar($id, $d['itens']);
    return [$id, []];
}

/* Remarca: exige data nova válida */
function atendimento_remarcar(int $id, string $novaData, int $adminId): array {
    $a = atendimento_por_id($id);
    if (!$a) return [false, 'Atendimento não encontrado.'];
    $nd = data_hora_normalizar($novaData);
    if (!$nd) return [false, 'Para remarcar, informe a nova data e hora.'];
    $d = $a; $d['data_hora'] = $nd; $d['valor'] = $a['valor_centavos'] === null ? '' : (int)$a['valor_centavos'];
    [$ok, $e] = atendimento_editar($id, $d, $adminId);
    return [(bool)$ok, $e ? implode(' ', $e) : null];
}

function atendimento_mudar_status(int $id, string $para, int $adminId, string $nota = ''): array {
    $a = atendimento_por_id($id);
    if (!$a) return [false, 'Atendimento não encontrado.'];
    if (!in_array($para, ATD_TRANSICOES[$a['status']] ?? [], true)) {
        return [false, 'Não é possível passar de "' . (ATD_STATUS[$a['status']] ?? $a['status']) . '" para "' . (ATD_STATUS[$para] ?? $para) . '".'];
    }
    $nota = trim($nota);
    if ($para === 'pago' && $nota === '') return [false, 'Para marcar como pago à mão, informe uma nota (ex.: PIX recebido em 12/12).'];
    db()->prepare('UPDATE atendimentos SET status = ?, atualizado_em = ? WHERE id = ?')->execute([$para, agora(), $id]);
    atendimento_evento($id, $adminId, $a['status'], $para, $nota);
    auditar($adminId, 'atendimento_status', ['numero' => $a['numero'], 'de' => $a['status'], 'para' => $para]);
    return [true, null];
}

/* Substitui os itens (um por implante). Linhas totalmente vazias são ignoradas. */
function atendimento_itens_salvar(int $id, array $itens): int {
    db()->prepare('DELETE FROM atendimento_itens WHERE atendimento_id = ?')->execute([$id]);
    $ins = db()->prepare('INSERT INTO atendimento_itens (atendimento_id, dente, marca_implante, conexao, plataforma, scan_body, tibase, mesma_marca, obs) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $n = 0;
    foreach (array_slice($itens, 0, 40) as $it) {
        if (!is_array($it)) continue;
        $x = [];
        foreach (['dente' => 10, 'marca_implante' => 60, 'conexao' => 60, 'plataforma' => 30, 'scan_body' => 120, 'tibase' => 120, 'obs' => 300] as $k => $max) $x[$k] = texto($it[$k] ?? '', $max);
        if (implode('', $x) === '') continue;
        $mesma = componentes_mesma_marca($x['marca_implante'], $x['scan_body'], $x['tibase']);
        $ins->execute([$id, $x['dente'], $x['marca_implante'], $x['conexao'], $x['plataforma'], $x['scan_body'], $x['tibase'], $mesma, $x['obs']]);
        $n++;
    }
    return $n;
}

function atendimento_itens(int $id): array {
    $st = db()->prepare('SELECT * FROM atendimento_itens WHERE atendimento_id = ? ORDER BY id');
    $st->execute([$id]);
    return $st->fetchAll();
}

function atendimento_eventos(int $id): array {
    $st = db()->prepare('SELECT e.*, a.nome AS admin_nome FROM atendimento_eventos e LEFT JOIN admins a ON a.id = e.admin_id WHERE atendimento_id = ? ORDER BY e.id');
    $st->execute([$id]);
    return $st->fetchAll();
}

function atendimento_por_id(int $id): ?array {
    $st = db()->prepare('SELECT t.*, c.nome AS clinica_nome, d.nome AS dentista_nome, l.nome AS laboratorio_nome
        FROM atendimentos t JOIN clinicas c ON c.id = t.clinica_id LEFT JOIN dentistas d ON d.id = t.dentista_id
        LEFT JOIN laboratorios l ON l.id = t.laboratorio_id WHERE t.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/* Agenda/lista: período em Y-m-d (inclusive), filtros opcionais */
function agenda_listar(string $de, string $ate, string $status = '', int $clinicaId = 0): array {
    $w = ['t.data_hora >= ?', 't.data_hora <= ?', 't.excluido_em IS NULL']; $p = ["$de 00:00:00", "$ate 23:59:59"];
    if ($status !== '' && isset(ATD_STATUS[$status])) { $w[] = 't.status = ?'; $p[] = $status; }
    if ($clinicaId) { $w[] = 't.clinica_id = ?'; $p[] = $clinicaId; }
    $st = db()->prepare('SELECT t.*, c.nome AS clinica_nome, d.nome AS dentista_nome,
        (SELECT COUNT(*) FROM atendimento_itens i WHERE i.atendimento_id = t.id) AS n_itens,
        (SELECT COUNT(*) FROM atendimento_itens i WHERE i.atendimento_id = t.id AND i.mesma_marca = 0) AS n_outra_marca
        FROM atendimentos t JOIN clinicas c ON c.id = t.clinica_id LEFT JOIN dentistas d ON d.id = t.dentista_id
        WHERE ' . implode(' AND ', $w) . ' ORDER BY t.data_hora LIMIT 1000');
    $st->execute($p);
    return $st->fetchAll();
}

function atendimento_do_orcamento(int $orcamentoId): ?array {
    $st = db()->prepare('SELECT id, numero FROM atendimentos WHERE orcamento_id = ? AND excluido_em IS NULL');
    $st->execute([$orcamentoId]);
    return $st->fetch() ?: null;
}

/* Prévia da conversão: acha a clínica (e-mail ou telefone, nos cadastros de clínica e de dentista) e o dentista */
function orcamento_previa_conversao(array $o): array {
    $d = json_decode($o['dados_json'], true) ?: [];
    $email = mb_strtolower(trim($d['email'] ?? ''));
    $tel = telefone_normalizar($d['telefone'] ?? '') ?: '';
    $clinica = null;
    if ($email !== '') {
        $st = db()->prepare('SELECT * FROM clinicas WHERE ativo = 1 AND excluido_em IS NULL AND lower(email) = ? LIMIT 1'); $st->execute([$email]); $clinica = $st->fetch() ?: null;
        if (!$clinica) { $st = db()->prepare('SELECT c.* FROM dentistas d JOIN clinicas c ON c.id = d.clinica_id WHERE c.ativo = 1 AND c.excluido_em IS NULL AND d.excluido_em IS NULL AND lower(d.email) = ? LIMIT 1'); $st->execute([$email]); $clinica = $st->fetch() ?: null; }
    }
    if (!$clinica && $tel !== '') {
        $st = db()->prepare('SELECT * FROM clinicas WHERE ativo = 1 AND excluido_em IS NULL AND telefone = ? LIMIT 1'); $st->execute([$tel]); $clinica = $st->fetch() ?: null;
        if (!$clinica) { $st = db()->prepare('SELECT c.* FROM dentistas d JOIN clinicas c ON c.id = d.clinica_id WHERE c.ativo = 1 AND c.excluido_em IS NULL AND d.excluido_em IS NULL AND d.telefone = ? LIMIT 1'); $st->execute([$tel]); $clinica = $st->fetch() ?: null; }
    }
    $dentista = null;
    if ($clinica) {
        foreach (dentistas_da_clinica((int)$clinica['id'], true) as $x) {
            if (($email !== '' && mb_strtolower($x['email']) === $email) || ($tel !== '' && $x['telefone'] === $tel)
                || normalizar_marca($x['nome']) === normalizar_marca($d['nome'] ?? '')) { $dentista = $x; break; }
        }
    }
    $valor = $o['pendente'] ? (int)$o['subtotal_centavos'] : (int)$o['total_centavos'];
    $obs = trim(($d['dentes'] ?? '') !== '' ? 'Dentes: ' . $d['dentes'] . '. ' : '') . trim($d['obs'] ?? '');
    return [
        'clinica' => $clinica, 'dentista' => $dentista,
        'nova_clinica' => ['nome' => ($d['clinica'] ?? '') !== '' ? $d['clinica'] : ($d['nome'] ?? ''), 'email' => $d['email'] ?? '', 'telefone' => $tel, 'regiao' => $d['regiao'] ?? ''],
        'novo_dentista' => ['nome' => $d['nome'] ?? '', 'cro' => $d['cro'] ?? '', 'telefone' => $tel, 'email' => $d['email'] ?? ''],
        'valor' => $valor, 'pendente' => (bool)$o['pendente'], 'obs' => trim($obs),
        'data_desejada' => $d['data_desejada'] ?? '',
    ];
}

/* Converte: usa/cria clínica e dentista, cria o atendimento e marca o orçamento como convertido.
   Um orçamento vira no máximo um atendimento (a segunda vez devolve o existente). */
function atendimento_de_orcamento(int $orcamentoId, array $extra, int $adminId): array {
    $ja = atendimento_do_orcamento($orcamentoId);
    if ($ja) return [(int)$ja['id'], [], true];
    $st = db()->prepare('SELECT * FROM orcamentos WHERE id = ? AND excluido_em IS NULL'); $st->execute([$orcamentoId]);
    $o = $st->fetch();
    if (!$o) return [null, ['Orçamento não encontrado.'], false];
    $pv = orcamento_previa_conversao($o);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $regiao = $pv['nova_clinica']['regiao'];
        if ($pv['clinica']) $clinicaId = (int)$pv['clinica']['id'];
        else {
            $nova = $pv['nova_clinica'];
            if (!isset(regioes_ids()[$regiao])) $nova['regiao'] = '';
            [$clinicaId, $e] = clinica_salvar($nova, null, $adminId);
            if ($e) throw new RuntimeException(implode(' ', $e));
        }
        $dentistaId = $pv['dentista']['id'] ?? null;
        if (!$dentistaId && $pv['novo_dentista']['nome'] !== '') {
            [$dentistaId, $e] = dentista_salvar((int)$clinicaId, $pv['novo_dentista'], null, $adminId);
            if ($e) throw new RuntimeException(implode(' ', $e));
        }
        $dados = [
            'clinica_id' => $clinicaId, 'dentista_id' => $dentistaId, 'laboratorio_id' => $extra['laboratorio_id'] ?? '',
            'data_hora' => $extra['data_hora'] ?? '', 'paciente_ref' => $extra['paciente_ref'] ?? '',
            'endereco' => $extra['endereco'] ?? '', 'obs' => ($extra['obs'] ?? '') !== '' ? $extra['obs'] : $pv['obs'],
            'valor' => array_key_exists('valor', $extra) ? $extra['valor'] : $pv['valor'],
        ];
        if (isset($extra['itens'])) $dados['itens'] = $extra['itens'];
        [$id, $e] = atendimento_criar($dados, $adminId, $orcamentoId);
        if ($e) throw new RuntimeException(implode("\n", $e));
        $pdo->prepare("UPDATE orcamentos SET status = 'convertido' WHERE id = ?")->execute([$orcamentoId]);
        auditar($adminId, 'orcamento_convertido', ['numero' => $o['numero'], 'atendimento' => $id]);
        $pdo->commit();
        return [$id, [], false];
    } catch (Throwable $t) {
        $pdo->rollBack();
        return [null, explode("\n", $t->getMessage()), false];
    }
}
