<?php
/* Gestão: cadastro de clínicas (e dentistas/laboratórios clientes), dentistas e laboratórios que recebem arquivos.
   Tudo validado aqui; as páginas do painel só exibem e repassam. */
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/precos.php';

const CLINICA_TIPOS = ['clinica' => 'Clínica', 'dentista' => 'Dentista (consultório)', 'laboratorio' => 'Laboratório'];

function so_digitos($v): string { return preg_replace('/\D/', '', (string)$v); }

function cpf_valido(string $c): bool {
    if (!preg_match('/^\d{11}$/', $c) || preg_match('/^(\d)\1{10}$/', $c)) return false;
    for ($t = 9; $t < 11; $t++) {
        $s = 0;
        for ($i = 0; $i < $t; $i++) $s += (int)$c[$i] * ($t + 1 - $i);
        if ((int)$c[$t] !== ((10 * $s) % 11) % 10) return false;
    }
    return true;
}

function cnpj_valido(string $c): bool {
    if (!preg_match('/^\d{14}$/', $c) || preg_match('/^(\d)\1{13}$/', $c)) return false;
    foreach ([12, 13] as $t) {
        $pesos = $t === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $s = 0;
        for ($i = 0; $i < $t; $i++) $s += (int)$c[$i] * $pesos[$i];
        $d = $s % 11 < 2 ? 0 : 11 - $s % 11;
        if ((int)$c[$t] !== $d) return false;
    }
    return true;
}

function documento_formatado(string $d): string {
    if (strlen($d) === 14) return preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d);
    if (strlen($d) === 11) return preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $d);
    return $d;
}

/* Telefone brasileiro → 55DDDNNNNNNNN; vazio fica vazio; inválido devolve null */
function telefone_normalizar($v): ?string {
    $d = so_digitos($v);
    if ($d === '') return '';
    if (strlen($d) >= 12 && str_starts_with($d, '55')) $d = substr($d, 2);
    if (strlen($d) === 10 || strlen($d) === 11) return '55' . $d;
    return null;
}

function telefone_formatado(string $t): string {
    if (preg_match('/^55(\d{2})(\d{4,5})(\d{4})$/', $t, $m)) return "($m[1]) $m[2]-$m[3]";
    return $t;
}

function regioes_ids(): array {
    $r = [];
    foreach (precos_vigentes()['regioes'] ?? [] as $x) $r[$x['id']] = $x['nome'];
    return $r;
}

const UFS = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];

/* Endereço numa linha: "Rua, nº, complemento · bairro · cidade/UF · CEP 00000-000" (campos vazios somem) */
function endereco_linha(array $r): string {
    $rua = implode(', ', array_filter([trim((string)($r['endereco'] ?? '')), trim((string)($r['numero'] ?? '')), trim((string)($r['complemento'] ?? ''))], 'strlen'));
    $cid = implode('/', array_filter([trim((string)($r['cidade'] ?? '')), trim((string)($r['uf'] ?? ''))], 'strlen'));
    $cep = so_digitos((string)($r['cep'] ?? ''));
    return implode(' · ', array_filter([$rua, trim((string)($r['bairro'] ?? '')), $cid, $cep !== '' ? 'CEP ' . cep_formatado($cep) : ''], 'strlen'));
}

function cep_formatado(string $c): string { $c = so_digitos($c); return strlen($c) === 8 ? substr($c, 0, 5) . '-' . substr($c, 5) : $c; }

/* O que falta no cadastro para emitir a nota fiscal (vazio = completo) */
function clinica_pendencias_nf(array $c): array {
    $f = [];
    if (!in_array(strlen($c['documento'] ?? ''), [11, 14], true)) $f[] = ($c['pessoa'] ?? '') === 'PF' ? 'CPF' : 'CNPJ ou CPF';
    if (strlen($c['cep'] ?? '') !== 8) $f[] = 'CEP';
    if (trim($c['endereco'] ?? '') === '') $f[] = 'endereço';
    if (trim($c['numero'] ?? '') === '') $f[] = 'número';
    return $f;
}

function texto($v, int $max): string { return mb_substr(trim((string)$v), 0, $max); }

/* Normaliza o formulário e devolve [dados, erros] */
function clinica_validar(array $d, ?int $id = null): array {
    $c = [
        'nome' => texto($d['nome'] ?? '', 120),
        'tipo' => array_key_exists($d['tipo'] ?? '', CLINICA_TIPOS) ? $d['tipo'] : 'clinica',
        'pessoa' => in_array($d['pessoa'] ?? '', ['PJ', 'PF'], true) ? $d['pessoa'] : (strlen(so_digitos($d['documento'] ?? '')) === 11 ? 'PF' : 'PJ'),
        'documento' => so_digitos($d['documento'] ?? ''),
        'razao_social' => texto($d['razao_social'] ?? '', 160),
        'email' => texto($d['email'] ?? '', 160),
        'telefone' => telefone_normalizar($d['telefone'] ?? ''),
        'cep' => so_digitos($d['cep'] ?? ''),
        'endereco' => texto($d['endereco'] ?? '', 240),
        'numero' => texto($d['numero'] ?? '', 20),
        'complemento' => texto($d['complemento'] ?? '', 80),
        'bairro' => texto($d['bairro'] ?? '', 80),
        'cidade' => texto($d['cidade'] ?? '', 80),
        'uf' => mb_strtoupper(texto($d['uf'] ?? '', 2)),
        'regiao' => (string)($d['regiao'] ?? ''),
        'parceira' => !empty($d['parceira']) ? 1 : 0,
        'dia_vencimento' => inteiro_ou_null($d['dia_vencimento'] ?? 10),
        'obs' => texto($d['obs'] ?? '', 2000),
    ];
    $e = [];
    if ($c['nome'] === '') $e[] = 'Informe o nome.';
    if ($c['documento'] !== '') {
        if ($c['pessoa'] === 'PJ' && strlen($c['documento']) === 11) $e[] = 'Pessoa jurídica usa CNPJ (14 dígitos). Para CPF, marque "Pessoa física".';
        elseif ($c['pessoa'] === 'PF' && strlen($c['documento']) === 14) $e[] = 'Pessoa física usa CPF (11 dígitos). Para CNPJ, marque "Pessoa jurídica".';
        elseif (strlen($c['documento']) === 14) { if (!cnpj_valido($c['documento'])) $e[] = 'CNPJ inválido (confira os dígitos).'; }
        elseif (strlen($c['documento']) === 11) { if (!cpf_valido($c['documento'])) $e[] = 'CPF inválido (confira os dígitos).'; }
        else $e[] = 'O documento precisa ser um CNPJ (14 dígitos) ou CPF (11 dígitos).';
        $st = db()->prepare('SELECT COUNT(*) FROM clinicas WHERE documento = ? AND ativo = 1 AND excluido_em IS NULL AND id <> ?');
        $st->execute([$c['documento'], $id ?? 0]);
        if ((int)$st->fetchColumn() > 0) $e[] = 'Já existe um cadastro ativo com este documento.';
    }
    if ($c['cep'] !== '' && strlen($c['cep']) !== 8) $e[] = 'CEP inválido: são 8 dígitos.';
    if ($c['uf'] !== '' && !in_array($c['uf'], UFS, true)) $e[] = 'UF inválida.';
    if ($c['email'] !== '' && !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) $e[] = 'E-mail inválido.';
    if ($c['telefone'] === null) { $e[] = 'Telefone inválido: use DDD + número.'; $c['telefone'] = ''; }
    if ($c['regiao'] !== '' && !isset(regioes_ids()[$c['regiao']])) $e[] = 'Região inválida.';
    if ($c['dia_vencimento'] === null || $c['dia_vencimento'] < 1 || $c['dia_vencimento'] > 28) { $e[] = 'Dia de vencimento: de 1 a 28.'; $c['dia_vencimento'] = 10; }
    // A nota fiscal sai no documento cadastrado: CNPJ (14) ou CPF (11)
    $c['nf_tomador'] = strlen($c['documento']) === 14 ? 'cnpj' : (strlen($c['documento']) === 11 ? 'cpf' : '');
    return [$c, $e];
}

/* Grava (cria ou edita). Devolve [id|null, erros] */
function clinica_salvar(array $d, ?int $id, int $adminId): array {
    [$c, $e] = clinica_validar($d, $id);
    if ($e) return [null, $e];
    $agora = agora();
    $antes = $id ? clinica_por_id($id) : null;
    if ($id && !$antes) return [null, ['Cadastro não encontrado.']];
    // Consentimento para mensagens no WhatsApp: guarda quando foi dado; desmarcar apaga
    $consent = !empty($d['whatsapp_consentimento']);
    $c['whatsapp_consentimento'] = $consent ? (($antes['whatsapp_consentimento'] ?? null) ?: $agora) : null;
    $campos = array_keys($c);
    if ($id) {
        $sql = 'UPDATE clinicas SET ' . implode(', ', array_map(fn($k) => "$k = ?", $campos)) . ', atualizado_em = ? WHERE id = ?';
        db()->prepare($sql)->execute([...array_values($c), $agora, $id]);
        auditar($adminId, 'clinica_editada', ['id' => $id]);
    } else {
        $sql = 'INSERT INTO clinicas (' . implode(', ', $campos) . ', criado_em, atualizado_em) VALUES (' . str_repeat('?, ', count($campos)) . '?, ?)';
        db()->prepare($sql)->execute([...array_values($c), $agora, $agora]);
        $id = (int)db()->lastInsertId();
        auditar($adminId, 'clinica_criada', ['id' => $id]);
    }
    $tinha = !empty($antes['whatsapp_consentimento']);
    if ($consent !== $tinha) auditar($adminId, $consent ? 'whatsapp_consentimento_dado' : 'whatsapp_consentimento_retirado', ['clinica' => $id]);
    return [$id, []];
}

function clinica_por_id(int $id): ?array {
    $st = db()->prepare('SELECT * FROM clinicas WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function clinica_ativar(int $id, bool $ativo, int $adminId): void {
    db()->prepare('UPDATE clinicas SET ativo = ?, atualizado_em = ? WHERE id = ?')->execute([$ativo ? 1 : 0, agora(), $id]);
    auditar($adminId, $ativo ? 'clinica_reativada' : 'clinica_desativada', ['id' => $id]);
}

function clinicas_listar(string $busca = '', ?bool $ativo = true): array {
    $w = ['excluido_em IS NULL']; $p = [];
    if ($ativo !== null) { $w[] = 'ativo = ?'; $p[] = $ativo ? 1 : 0; }
    if ($busca !== '') {
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $busca) . '%';
        $w[] = "(nome LIKE ? ESCAPE '\\' OR razao_social LIKE ? ESCAPE '\\' OR email LIKE ? ESCAPE '\\' OR documento LIKE ? ESCAPE '\\' OR telefone LIKE ? ESCAPE '\\')";
        $dig = so_digitos($busca);
        array_push($p, $like, $like, $like, $dig !== '' ? "%$dig%" : $like, $dig !== '' ? "%$dig%" : $like);
    }
    $st = db()->prepare('SELECT * FROM clinicas WHERE ' . implode(' AND ', $w) . ' ORDER BY nome COLLATE NOCASE LIMIT 500');
    $st->execute($p);
    return $st->fetchAll();
}

/* ---------- Dentistas ---------- */
function dentista_salvar(int $clinicaId, array $d, ?int $id, int $adminId): array {
    $x = ['nome' => texto($d['nome'] ?? '', 120), 'cro' => texto($d['cro'] ?? '', 30), 'telefone' => telefone_normalizar($d['telefone'] ?? ''), 'email' => texto($d['email'] ?? '', 160)];
    $e = [];
    if (!clinica_por_id($clinicaId)) $e[] = 'Clínica não encontrada.';
    if ($x['nome'] === '') $e[] = 'Informe o nome do dentista.';
    if ($x['telefone'] === null) { $e[] = 'Telefone do dentista inválido.'; }
    if ($x['email'] !== '' && !filter_var($x['email'], FILTER_VALIDATE_EMAIL)) $e[] = 'E-mail do dentista inválido.';
    if ($e) return [null, $e];
    if ($id) {
        db()->prepare('UPDATE dentistas SET nome = ?, cro = ?, telefone = ?, email = ? WHERE id = ? AND clinica_id = ?')
            ->execute([$x['nome'], $x['cro'], $x['telefone'], $x['email'], $id, $clinicaId]);
        auditar($adminId, 'dentista_editado', ['id' => $id]);
    } else {
        db()->prepare('INSERT INTO dentistas (clinica_id, nome, cro, telefone, email) VALUES (?, ?, ?, ?, ?)')
            ->execute([$clinicaId, $x['nome'], $x['cro'], $x['telefone'], $x['email']]);
        $id = (int)db()->lastInsertId();
        auditar($adminId, 'dentista_criado', ['id' => $id, 'clinica' => $clinicaId]);
    }
    return [$id, []];
}

function dentista_ativar(int $clinicaId, int $id, bool $ativo, int $adminId): void {
    db()->prepare('UPDATE dentistas SET ativo = ? WHERE id = ? AND clinica_id = ?')->execute([$ativo ? 1 : 0, $id, $clinicaId]);
    auditar($adminId, $ativo ? 'dentista_reativado' : 'dentista_desativado', ['id' => $id]);
}

function dentistas_da_clinica(int $clinicaId, bool $soAtivos = false): array {
    $st = db()->prepare('SELECT * FROM dentistas WHERE clinica_id = ? AND excluido_em IS NULL' . ($soAtivos ? ' AND ativo = 1' : '') . ' ORDER BY ativo DESC, nome COLLATE NOCASE');
    $st->execute([$clinicaId]);
    return $st->fetchAll();
}

/* ---------- Laboratórios (recebem os arquivos) ---------- */
function laboratorio_salvar(array $d, ?int $id, int $adminId): array {
    $x = ['nome' => texto($d['nome'] ?? '', 120), 'telefone' => telefone_normalizar($d['telefone'] ?? ''), 'email' => texto($d['email'] ?? '', 160),
        'endereco' => texto($d['endereco'] ?? '', 240), 'obs' => texto($d['obs'] ?? '', 1000),
        'cep' => so_digitos($d['cep'] ?? ''), 'numero' => texto($d['numero'] ?? '', 20), 'complemento' => texto($d['complemento'] ?? '', 80),
        'bairro' => texto($d['bairro'] ?? '', 80), 'cidade' => texto($d['cidade'] ?? '', 80), 'uf' => mb_strtoupper(texto($d['uf'] ?? '', 2)),
        'contato' => texto($d['contato'] ?? '', 120)];
    $e = [];
    if ($x['nome'] === '') $e[] = 'Informe o nome do laboratório.';
    if ($x['cep'] !== '' && strlen($x['cep']) !== 8) $e[] = 'CEP do laboratório inválido: são 8 dígitos.';
    if ($x['uf'] !== '' && !in_array($x['uf'], UFS, true)) $e[] = 'UF do laboratório inválida.';
    if ($x['telefone'] === null) $e[] = 'Telefone do laboratório inválido.';
    if ($x['email'] !== '' && !filter_var($x['email'], FILTER_VALIDATE_EMAIL)) $e[] = 'E-mail do laboratório inválido.';
    if ($e) return [null, $e];
    if ($id) {
        db()->prepare('UPDATE laboratorios SET ' . implode(' = ?, ', array_keys($x)) . ' = ? WHERE id = ?')->execute([...array_values($x), $id]);
        auditar($adminId, 'laboratorio_editado', ['id' => $id]);
    } else {
        db()->prepare('INSERT INTO laboratorios (' . implode(', ', array_keys($x)) . ') VALUES (' . implode(', ', array_fill(0, count($x), '?')) . ')')->execute(array_values($x));
        $id = (int)db()->lastInsertId();
        auditar($adminId, 'laboratorio_criado', ['id' => $id]);
    }
    return [$id, []];
}

function laboratorio_ativar(int $id, bool $ativo, int $adminId): void {
    db()->prepare('UPDATE laboratorios SET ativo = ? WHERE id = ?')->execute([$ativo ? 1 : 0, $id]);
    auditar($adminId, $ativo ? 'laboratorio_reativado' : 'laboratorio_desativado', ['id' => $id]);
}

function laboratorios_listar(?bool $ativo = true): array {
    $st = db()->prepare('SELECT * FROM laboratorios WHERE excluido_em IS NULL' . ($ativo !== null ? ' AND ativo = ' . ($ativo ? 1 : 0) : '') . ' ORDER BY nome COLLATE NOCASE');
    $st->execute();
    return $st->fetchAll();
}

function laboratorio_por_id(int $id): ?array {
    $st = db()->prepare('SELECT * FROM laboratorios WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
