<?php
/* Portal das clínicas (B4): sessão própria (cookie só em /clinica/), papéis, convite, código de entrada e nova senha.
   Regra de ouro: tudo que o portal mostra passa por portal_clinica_id() (e portal_dentista_id() no papel Dentista). */
declare(strict_types=1);
require_once __DIR__ . '/auth.php';      // h(), auditar(), https(), cabecalhos, senha_gerar_hash, painel_url_base
require_once __DIR__ . '/clinicas.php';
require_once __DIR__ . '/arquivos.php';     // atendimentos, arquivos e downloads

const PORTAL_PAPEIS = ['responsavel' => 'Responsável', 'secretaria' => 'Secretaria', 'dentista' => 'Dentista'];
const PORTAL_PAPEL_DICA = [
    'responsavel' => 'vê e faz tudo, inclusive convidar e remover pessoas',
    'secretaria' => 'casos, pedidos de escaneamento e financeiro',
    'dentista' => 'só os próprios casos e pedidos de escaneamento',
];
const PORTAL_INATIVIDADE = 4 * 3600;   // 4 h sem usar: entra de novo
const PORTAL_CONVITE_DIAS = 7;
const PORTAL_SENHA_MIN = 30;           // link de nova senha
const PORTAL_CODIGO_MIN = 10;
const PORTAL_CODIGO_TENTATIVAS = 5;

/* ---------- Sessão ---------- */

function portal_sessao(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $dir = pasta_dados() . '/sessoes';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    session_save_path($dir);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)PORTAL_INATIVIDADE);
    session_name('grscan_clinica');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/clinica/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (isset($_SESSION['visto']) && time() - $_SESSION['visto'] > PORTAL_INATIVIDADE) { $_SESSION = []; session_regenerate_id(true); }
    $_SESSION['visto'] = time();
}

function portal_csrf(): string { portal_sessao(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function portal_csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . h(portal_csrf()) . '">'; }
function portal_csrf_verificar(): void {
    portal_sessao();
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Sessão expirada ou formulário inválido. Recarregue a página.');
    }
}

function portal_usuario_por_id(int $id): ?array {
    $st = db()->prepare('SELECT u.*, c.nome AS clinica_nome, c.cidade AS clinica_cidade, c.ativo AS clinica_ativa, c.excluido_em AS clinica_excluida
        FROM portal_usuarios u JOIN clinicas c ON c.id = u.clinica_id WHERE u.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/* Pode entrar? (pessoa ativa, não removida, clínica ativa) */
function portal_pode_entrar(?array $u): bool {
    return $u && (int)$u['ativo'] === 1 && $u['excluido_em'] === null && (int)$u['clinica_ativa'] === 1 && $u['clinica_excluida'] === null;
}

function portal_atual(): ?array {
    portal_sessao();
    if (empty($_SESSION['portal_id'])) return null;
    $u = portal_usuario_por_id((int)$_SESSION['portal_id']);
    if (!portal_pode_entrar($u)) { $_SESSION = []; return null; }
    if ($u['papel'] === 'dentista' && empty($u['dentista_id'])) { $_SESSION = []; return null; }
    return $u;
}

/* Exige login (e, se informado, um dos papéis). Papel errado: 404, sem confirmar que a página existe. */
function portal_exigir(string ...$papeis): array {
    cabecalhos_painel();
    $u = portal_atual();
    if (!$u) { header('Location: entrar.php', true, 302); exit; }
    if ($papeis && !in_array($u['papel'], $papeis, true)) portal_404($u);
    $GLOBALS['__portal_usuario'] = $u;
    return $u;
}

function portal_clinica_id(): int { return (int)$GLOBALS['__portal_usuario']['clinica_id']; }
/* No papel Dentista, o dentista dele; nos outros, null (vê a clínica toda) */
function portal_dentista_id(): ?int { $u = $GLOBALS['__portal_usuario']; return $u['papel'] === 'dentista' ? (int)$u['dentista_id'] : null; }

function portal_404(?array $u = null): void {
    http_response_code(404);
    require_once __DIR__ . '/portal-layout.php';
    $u ? portal_inicio('Não encontrado', $u) : portal_inicio_entrada('Não encontrado');
    echo '<div class="vazio"><h1>Página <em>não encontrada</em></h1><p>Ela não existe ou não está disponível para o seu acesso.</p><p><a class="btn btn--line" href="index.php">Voltar ao início</a></p></div>';
    $u ? portal_fim() : portal_fim_entrada();
    exit;
}

function portal_login_concluir(array $u, string $como): void {
    session_regenerate_id(true);
    $_SESSION = ['portal_id' => (int)$u['id'], 'visto' => time(), 'csrf' => bin2hex(random_bytes(32))];
    db()->prepare('UPDATE portal_usuarios SET ultimo_acesso = ? WHERE id = ?')->execute([agora(), $u['id']]);
    portal_auditar($u, 'portal_login', ['como' => $como]);
}

function portal_auditar(array $u, string $acao, array $d = []): void {
    auditar(null, $acao, ['portal' => $u['nome'], 'usuario' => (int)$u['id'], 'clinica' => (int)$u['clinica_id']] + $d);
}

/* ---------- Encontrar a pessoa pelo e-mail ou celular ---------- */

/* Primeiro nome para saudação ("Dra. Ana Costa" → "Dra. Ana") */
function portal_primeiro_nome(string $nome): string {
    $p = preg_split('/\s+/', trim($nome)) ?: [''];
    return preg_match('/^(dra?|dr\(a\))\.?$/iu', $p[0]) && isset($p[1]) ? $p[0] . ' ' . $p[1] : $p[0];
}

function portal_celular(string $t): string {
    $d = preg_replace('/\D/', '', $t);
    if (strlen($d) === 10 || strlen($d) === 11) $d = '55' . $d;
    return (strlen($d) >= 12 && strlen($d) <= 13) ? $d : '';
}

/* E-mail ou celular → pessoa ativa (ou null) */
function portal_achar(string $login): ?array {
    $login = trim($login);
    if ($login === '') return null;
    if (str_contains($login, '@')) { $st = db()->prepare('SELECT id FROM portal_usuarios WHERE lower(email) = lower(?) AND excluido_em IS NULL'); $st->execute([$login]); }
    else { $cel = portal_celular($login); if ($cel === '') return null; $st = db()->prepare('SELECT id FROM portal_usuarios WHERE celular = ? AND excluido_em IS NULL'); $st->execute([$cel]); }
    $ids = $st->fetchAll(PDO::FETCH_COLUMN);
    if (count($ids) !== 1) return null; // nenhum ou ambíguo
    $u = portal_usuario_por_id((int)$ids[0]);
    return portal_pode_entrar($u) ? $u : null;
}

/* E-mail + senha → pessoa ou null */
function portal_entrar_senha(string $email, string $senha): ?array {
    $u = str_contains($email, '@') ? portal_achar($email) : null;
    if ($u && $u['senha_hash'] !== '' && password_verify($senha, $u['senha_hash'])) return $u;
    login_falhou();
    return null;
}

/* ---------- Envio (WhatsApp e e-mail) ---------- */

/* Mensagens de teste ficam num arquivo (GRSCAN_SEM_EMAIL); WhatsApp só sai se a conexão estiver configurada */
function portal_teste_registrar(string $canal, string $para, string $texto): void {
    @file_put_contents(pasta_dados() . '/portal-mensagens-teste.txt', json_enc(['canal' => $canal, 'para' => $para, 'texto' => $texto]) . "\n", FILE_APPEND);
}

function portal_enviar_whatsapp(string $celular, string $texto): bool {
    if ($celular === '') return false;
    if (getenv('GRSCAN_SEM_EMAIL')) portal_teste_registrar('whatsapp', $celular, $texto);
    require_once __DIR__ . '/whatsapp.php';
    if (!wa_configurado()) return (bool)getenv('GRSCAN_SEM_EMAIL');
    [$id, $erro] = wa_enviar_texto($celular, $texto, ['gatilho' => 'portal']);
    return $id && !$erro;
}

function portal_enviar_email(string $email, string $assunto, string $titulo, string $corpoHtml, string $texto, ?string $botao = null, ?string $link = null): bool {
    if ($email === '') return false;
    if (getenv('GRSCAN_SEM_EMAIL')) { portal_teste_registrar('email', $email, $texto); return true; }
    $cfg = require __DIR__ . '/../email-config.php';
    require_once __DIR__ . '/../email-template.php';
    $html = em_layout($titulo, $titulo, 'Portal da clínica · GR Scan', $corpoHtml . ($botao && $link ? em_botao($botao, $link) : ''));
    return (bool)em_enviar($email, $cfg['REMETENTE'], $cfg['REMETENTE'], $assunto, $html, $texto);
}

function portal_url(string $caminho): string { return painel_url_base() . '/clinica/' . ltrim($caminho, '/'); }

/* ---------- Links de uso único: convite (7 dias) e nova senha (30 min) ---------- */

function portal_link_criar(int $usuarioId, string $tipo): string {
    db()->prepare('UPDATE portal_links SET usado_em = ? WHERE usuario_id = ? AND tipo = ? AND usado_em IS NULL')->execute([agora(), $usuarioId, $tipo]);
    $token = bin2hex(random_bytes(32));
    $vale = $tipo === 'convite' ? PORTAL_CONVITE_DIAS * 86400 : PORTAL_SENHA_MIN * 60;
    db()->prepare('INSERT INTO portal_links (usuario_id, tipo, token_hash, expira_em, criado_em) VALUES (?, ?, ?, ?, ?)')
        ->execute([$usuarioId, $tipo, hash('sha256', $token), time() + $vale, agora()]);
    return $token;
}

/* Link válido → [link, pessoa] ou null */
function portal_link_validar(string $token): ?array {
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) return null;
    $st = db()->prepare('SELECT * FROM portal_links WHERE token_hash = ? AND usado_em IS NULL AND expira_em > ?');
    $st->execute([hash('sha256', $token), time()]);
    $l = $st->fetch();
    if (!$l) return null;
    $u = portal_usuario_por_id((int)$l['usuario_id']);
    return portal_pode_entrar($u) ? [$l, $u] : null;
}

function portal_senha_valida(string $s, string $confirma): ?string {
    if (mb_strlen($s) < 8) return 'A senha precisa de pelo menos 8 caracteres.';
    if (mb_strlen($s) > 200) return 'Senha longa demais.';
    if (!preg_match('/\pL/u', $s) || !preg_match('/\d/', $s)) return 'Use letras e números na senha.';
    if ($s !== $confirma) return 'As duas senhas não são iguais.';
    return null;
}

/* Cria a senha pelo link (convite ou nova senha) e já entra. Devolve [pessoa|null, erro|null] */
function portal_link_concluir(string $token, string $senha, string $confirma): array {
    $v = portal_link_validar($token);
    if (!$v) return [null, 'Este link venceu ou já foi usado. Peça outro à GR Scan ou use "Esqueci a senha".'];
    [$l, $u] = $v;
    if ($e = portal_senha_valida($senha, $confirma)) return [null, $e];
    db()->prepare('UPDATE portal_usuarios SET senha_hash = ? WHERE id = ?')->execute([senha_gerar_hash($senha), $u['id']]);
    db()->prepare('UPDATE portal_links SET usado_em = ? WHERE usuario_id = ? AND usado_em IS NULL')->execute([agora(), $u['id']]);
    portal_auditar($u, $l['tipo'] === 'convite' ? 'portal_convite_aceito' : 'portal_senha_nova');
    return [portal_usuario_por_id((int)$u['id']), null];
}

/* Convite: link por WhatsApp e e-mail. Devolve os canais usados. */
function portal_convidar_enviar(array $u, string $quem): array {
    $token = portal_link_criar((int)$u['id'], 'convite');
    $link = portal_url('convite.php?t=' . $token);
    $primeiro = portal_primeiro_nome($u['nome']);
    $texto = "Olá, {$primeiro}! {$quem} convidou você para o portal da {$u['clinica_nome']} na GR Scan.\n\n"
        . "No portal você acompanha os escaneamentos, baixa os arquivos, pede horário e vê pagamentos e notas fiscais.\n\n"
        . "Crie sua senha por este link (vale por " . PORTAL_CONVITE_DIAS . " dias):\n$link";
    $canais = [];
    if (portal_enviar_whatsapp($u['celular'], $texto)) $canais[] = 'WhatsApp';
    if (portal_enviar_email($u['email'], 'GR Scan — convite para o portal da ' . $u['clinica_nome'], 'Convite para o portal',
        '<p style="margin:0 0 18px;">Olá, ' . h($primeiro) . '. ' . h($quem) . ' convidou você para o portal da <b>' . h($u['clinica_nome']) . '</b> na GR Scan: escaneamentos, arquivos, horários, pagamentos e notas fiscais num lugar só.</p>',
        $texto, 'Criar minha senha', $link)) $canais[] = 'e-mail';
    portal_auditar($u, 'portal_convite_enviado', ['por' => $quem, 'canais' => $canais]);
    return $canais;
}

/* Esqueci a senha: sempre "enviado" para quem pede (não revela se existe) */
function portal_senha_pedir(string $login): void {
    $u = portal_achar($login);
    if (!$u) { login_falhou(); return; }
    $link = portal_url('convite.php?t=' . portal_link_criar((int)$u['id'], 'senha'));
    $texto = "GR Scan · portal da clínica\n\nPara criar uma nova senha, abra o link (vale " . PORTAL_SENHA_MIN . " minutos, uma vez só):\n$link\n\nSe não foi você que pediu, ignore: a senha atual continua valendo.";
    if (!str_contains($login, '@') || !portal_enviar_email($u['email'], 'GR Scan — nova senha do portal', 'Nova senha do portal',
        '<p style="margin:0 0 18px;">Para criar uma nova senha do portal da GR Scan, toque no botão (vale ' . PORTAL_SENHA_MIN . ' minutos):</p>', $texto, 'Criar nova senha', $link))
        portal_enviar_whatsapp($u['celular'], $texto);
    portal_auditar($u, 'portal_senha_pedida');
}

/* ---------- Código de 6 dígitos ---------- */

/* Envia o código para o celular (WhatsApp) ou e-mail informado. Devolve o canal ("WhatsApp"/"e-mail") ou '' (não revela se a pessoa existe). */
function portal_codigo_pedir(string $login): string {
    $u = portal_achar($login);
    $canal = str_contains($login, '@') ? 'e-mail' : 'WhatsApp';
    if (!$u) { login_falhou(); return $canal; }
    $st = db()->prepare('SELECT COUNT(*) FROM portal_codigos WHERE usuario_id = ? AND criado_em >= ?');
    $st->execute([$u['id'], date('Y-m-d H:i:s', time() - 3600)]);
    if ((int)$st->fetchColumn() >= 6) return $canal; // no máximo 6 códigos por hora
    db()->prepare('UPDATE portal_codigos SET usado_em = ? WHERE usuario_id = ? AND usado_em IS NULL')->execute([agora(), $u['id']]);
    $codigo = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db()->prepare('INSERT INTO portal_codigos (usuario_id, codigo_hash, canal, expira_em, criado_em) VALUES (?, ?, ?, ?, ?)')
        ->execute([$u['id'], hash('sha256', $u['id'] . ':' . $codigo), $canal, time() + PORTAL_CODIGO_MIN * 60, agora()]);
    $texto = "Seu código de acesso ao portal da GR Scan: $codigo\n\nVale por " . PORTAL_CODIGO_MIN . " minutos. Não compartilhe com ninguém.";
    if ($canal === 'e-mail') portal_enviar_email($u['email'], "GR Scan — código $codigo", 'Seu código de acesso',
        '<p style="margin:0 0 10px;">Seu código de acesso ao portal:</p><p style="font-size:32px;letter-spacing:8px;font-weight:600;margin:0 0 14px;">' . $codigo . '</p><p style="margin:0;color:#8a7f6e;">Vale por ' . PORTAL_CODIGO_MIN . ' minutos. Não compartilhe com ninguém.</p>', $texto);
    else portal_enviar_whatsapp($u['celular'], $texto);
    portal_auditar($u, 'portal_codigo_enviado', ['canal' => $canal]);
    return $canal;
}

/* Confere o código → pessoa ou null (5 tentativas por código) */
function portal_codigo_conferir(string $login, string $codigo): ?array {
    $u = portal_achar($login);
    $codigo = preg_replace('/\D/', '', $codigo);
    if (!$u || strlen($codigo) !== 6) { login_falhou(); return null; }
    $st = db()->prepare('SELECT * FROM portal_codigos WHERE usuario_id = ? AND usado_em IS NULL AND expira_em > ? ORDER BY id DESC LIMIT 1');
    $st->execute([$u['id'], time()]);
    $c = $st->fetch();
    if (!$c || (int)$c['tentativas'] >= PORTAL_CODIGO_TENTATIVAS) { login_falhou(); return null; }
    if (!hash_equals($c['codigo_hash'], hash('sha256', $u['id'] . ':' . $codigo))) {
        db()->prepare('UPDATE portal_codigos SET tentativas = tentativas + 1 WHERE id = ?')->execute([$c['id']]);
        login_falhou();
        return null;
    }
    db()->prepare('UPDATE portal_codigos SET usado_em = ? WHERE id = ?')->execute([agora(), $c['id']]);
    return $u;
}

/* ---------- Equipe da clínica ---------- */

function portal_usuarios_da_clinica(int $clinicaId): array {
    $st = db()->prepare('SELECT u.*, d.nome AS dentista_nome,
        (SELECT MAX(l.criado_em) FROM portal_links l WHERE l.usuario_id = u.id AND l.tipo = \'convite\') AS convidado_em
        FROM portal_usuarios u LEFT JOIN dentistas d ON d.id = u.dentista_id
        WHERE u.clinica_id = ? AND u.excluido_em IS NULL ORDER BY CASE u.papel WHEN \'responsavel\' THEN 0 WHEN \'secretaria\' THEN 1 ELSE 2 END, u.nome');
    $st->execute([$clinicaId]);
    return $st->fetchAll();
}

/* Situação de uma pessoa: ativa, convidada (sem senha ainda) ou bloqueada */
function portal_situacao(array $u): array {
    if (!(int)$u['ativo']) return ['bloqueada', 'Bloqueada', 'cancelado'];
    if ($u['senha_hash'] === '' && $u['ultimo_acesso'] === '') return ['convidada', 'Convite enviado', 'convite'];
    return ['ativa', 'Ativa', 'ok'];
}

/* Valida e grava uma pessoa (nova ou existente). $porPortal = quem faz pelo portal (responsável) ou null (equipe GR Scan).
   Devolve [id|null, erros]. */
function portal_usuario_salvar(int $clinicaId, array $d, ?int $id = null): array {
    $e = [];
    $nome = texto($d['nome'] ?? '', 120);
    $email = mb_strtolower(trim((string)($d['email'] ?? '')));
    $celular = trim((string)($d['celular'] ?? '')) !== '' ? portal_celular((string)$d['celular']) : '';
    $papel = (string)($d['papel'] ?? '');
    $dentistaId = inteiro_ou_null($d['dentista_id'] ?? null);
    if ($nome === '') $e[] = 'Informe o nome da pessoa.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $e[] = 'E-mail inválido.';
    if (trim((string)($d['celular'] ?? '')) !== '' && $celular === '') $e[] = 'Celular inválido (DDD + número).';
    if ($email === '' && $celular === '') $e[] = 'Informe o e-mail ou o celular (WhatsApp) para enviar o convite.';
    if (!isset(PORTAL_PAPEIS[$papel])) $e[] = 'Escolha o papel.';
    if ($papel === 'dentista') {
        $st = db()->prepare('SELECT id FROM dentistas WHERE id = ? AND clinica_id = ? AND excluido_em IS NULL');
        $st->execute([$dentistaId, $clinicaId]);
        if (!$st->fetchColumn()) $e[] = 'Escolha qual dentista da clínica é esta pessoa.';
    } else $dentistaId = null;
    foreach (['email' => $email, 'celular' => $celular] as $campo => $v) {
        if ($v === '') continue;
        $st = db()->prepare("SELECT COUNT(*) FROM portal_usuarios WHERE " . ($campo === 'email' ? 'lower(email) = ?' : 'celular = ?') . " AND excluido_em IS NULL AND id <> ?");
        $st->execute([$v, $id ?? 0]);
        if ((int)$st->fetchColumn()) $e[] = ($campo === 'email' ? 'Este e-mail' : 'Este celular') . ' já tem acesso ao portal.';
    }
    if ($e) return [null, $e];
    if ($id) {
        db()->prepare('UPDATE portal_usuarios SET nome = ?, email = ?, celular = ?, papel = ?, dentista_id = ? WHERE id = ? AND clinica_id = ?')
            ->execute([$nome, $email, $celular, $papel, $dentistaId, $id, $clinicaId]);
        return [$id, []];
    }
    db()->prepare('INSERT INTO portal_usuarios (clinica_id, nome, email, celular, papel, dentista_id, convidado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$clinicaId, $nome, $email, $celular, $papel, $dentistaId, (string)($d['convidado_por'] ?? ''), agora()]);
    return [(int)db()->lastInsertId(), []];
}

/* Pessoa da clínica (para editar/bloquear) — nunca de outra clínica */
function portal_usuario_da_clinica(int $clinicaId, int $id): ?array {
    $u = portal_usuario_por_id($id);
    return ($u && (int)$u['clinica_id'] === $clinicaId && $u['excluido_em'] === null) ? $u : null;
}

/* A clínica precisa de pelo menos um Responsável ativo */
function portal_responsaveis_ativos(int $clinicaId, int $exceto = 0): int {
    $st = db()->prepare("SELECT COUNT(*) FROM portal_usuarios WHERE clinica_id = ? AND papel = 'responsavel' AND ativo = 1 AND excluido_em IS NULL AND id <> ?");
    $st->execute([$clinicaId, $exceto]);
    return (int)$st->fetchColumn();
}

function portal_bloquear(int $id, bool $bloquear): void {
    db()->prepare('UPDATE portal_usuarios SET ativo = ? WHERE id = ?')->execute([$bloquear ? 0 : 1, $id]);
}
function portal_remover(int $id): void {
    db()->prepare('UPDATE portal_usuarios SET excluido_em = ?, ativo = 0 WHERE id = ?')->execute([agora(), $id]);
    db()->prepare('UPDATE portal_links SET usado_em = ? WHERE usuario_id = ? AND usado_em IS NULL')->execute([agora(), $id]);
}

/* Todas as pessoas (painel → Acessos do portal) */
function portal_usuarios_todos(string $busca = ''): array {
    $w = 'u.excluido_em IS NULL'; $p = [];
    if ($busca !== '') { $w .= ' AND (u.nome LIKE ? OR u.email LIKE ? OR c.nome LIKE ?)'; $b = '%' . $busca . '%'; $p = [$b, $b, $b]; }
    $st = db()->prepare("SELECT u.*, c.nome AS clinica_nome, d.nome AS dentista_nome FROM portal_usuarios u JOIN clinicas c ON c.id = u.clinica_id
        LEFT JOIN dentistas d ON d.id = u.dentista_id WHERE $w ORDER BY c.nome, CASE u.papel WHEN 'responsavel' THEN 0 WHEN 'secretaria' THEN 1 ELSE 2 END, u.nome LIMIT 500");
    $st->execute($p);
    return $st->fetchAll();
}

/* ---------- Início ---------- */

/* Resumo da clínica (filtrado pelo dentista no papel Dentista) */
function portal_resumo(int $clinicaId, ?int $dentistaId): array {
    $f = 'clinica_id = ? AND excluido_em IS NULL' . ($dentistaId ? ' AND dentista_id = ?' : '');
    $p = $dentistaId ? [$clinicaId, $dentistaId] : [$clinicaId];
    $q = function (string $sql, array $extra = []) use ($p) { $st = db()->prepare($sql); $st->execute([...$p, ...$extra]); return $st; };
    $prox = $q("SELECT a.*, d.nome AS dentista_nome FROM atendimentos a LEFT JOIN dentistas d ON d.id = a.dentista_id WHERE a." . str_replace(' AND ', ' AND a.', $f)
        . " AND a.status IN ('pre_agendado','agendado','confirmado') AND a.data_hora >= ? ORDER BY a.data_hora LIMIT 1", [date('Y-m-d 00:00:00')])->fetch() ?: null;
    $andamento = (int)$q("SELECT COUNT(*) FROM atendimentos WHERE $f AND status IN ('pre_agendado','agendado','confirmado','realizado')")->fetchColumn();
    $aguardando = (int)$q("SELECT COUNT(*) FROM atendimentos WHERE $f AND status IN ('pre_agendado','agendado','confirmado')")->fetchColumn();
    $arquivos = (int)$q("SELECT COUNT(*) FROM atendimentos WHERE $f AND status IN ('arquivos_enviados','faturado','pago') AND data_hora >= ?", [date('Y-m-d', strtotime('-30 days'))])->fetchColumn();
    $aberto = ['total' => 0, 'n' => 0, 'vence' => null];
    if (!$dentistaId) {
        $st = db()->prepare("SELECT COALESCE(SUM(valor_centavos), 0) AS total, COUNT(*) AS n, MIN(vencimento) AS vence FROM cobrancas WHERE clinica_id = ? AND status IN ('PENDING','OVERDUE')");
        $st->execute([$clinicaId]);
        $aberto = $st->fetch();
    }
    $recentes = $q("SELECT a.*, d.nome AS dentista_nome FROM atendimentos a LEFT JOIN dentistas d ON d.id = a.dentista_id WHERE a." . str_replace(' AND ', ' AND a.', $f)
        . " ORDER BY a.data_hora DESC LIMIT 6")->fetchAll();
    return compact('prox', 'andamento', 'aguardando', 'arquivos', 'aberto', 'recentes');
}

/* ---------- Casos (B4, etapa 2) ---------- */

const PORTAL_FILTROS = [
    '' => ['Todos', null],
    'andamento' => ['Em andamento', ['pre_agendado', 'agendado', 'confirmado', 'realizado']],
    'arquivos' => ['Arquivos prontos', ['arquivos_enviados']],
    'concluidos' => ['Concluídos', ['faturado', 'pago']],
    'cancelados' => ['Cancelados', ['cancelado']],
];

/* Lista de casos da clínica (no papel Dentista, só os dele). $f: filtro, busca, dentista, pagina. Devolve [linhas, total]. */
function portal_casos(int $clinicaId, ?int $dentistaId, array $f = []): array {
    $w = ['a.clinica_id = ?', 'a.excluido_em IS NULL']; $p = [$clinicaId];
    if ($dentistaId) { $w[] = 'a.dentista_id = ?'; $p[] = $dentistaId; }
    elseif (!empty($f['dentista'])) { $w[] = 'a.dentista_id = ?'; $p[] = (int)$f['dentista']; }
    $sts = PORTAL_FILTROS[$f['filtro'] ?? ''][1] ?? null;
    if ($sts) $w[] = "a.status IN ('" . implode("','", $sts) . "')";
    $busca = trim((string)($f['busca'] ?? ''));
    if ($busca !== '') { $w[] = '(a.numero LIKE ? OR a.paciente_ref LIKE ?)'; $b = '%' . $busca . '%'; array_push($p, $b, $b); }
    $where = implode(' AND ', $w);
    $st = db()->prepare("SELECT COUNT(*) FROM atendimentos a WHERE $where"); $st->execute($p);
    $total = (int)$st->fetchColumn();
    $pag = max(1, (int)($f['pagina'] ?? 1));
    $st = db()->prepare("SELECT a.*, d.nome AS dentista_nome, l.nome AS laboratorio_nome,
        (SELECT COUNT(*) FROM arquivos x WHERE x.atendimento_id = a.id AND x.apagado_em IS NULL) AS n_arquivos
        FROM atendimentos a LEFT JOIN dentistas d ON d.id = a.dentista_id LEFT JOIN laboratorios l ON l.id = a.laboratorio_id
        WHERE $where ORDER BY a.data_hora DESC, a.id DESC LIMIT 30 OFFSET " . (($pag - 1) * 30));
    $st->execute($p);
    return [$st->fetchAll(), $total];
}

/* Um caso, só se for da clínica (e do dentista, no papel Dentista). Senão null (a página responde 404). */
function portal_caso(int $id, int $clinicaId, ?int $dentistaId): ?array {
    $a = atendimento_por_id($id);
    if (!$a || $a['excluido_em'] !== null || (int)$a['clinica_id'] !== $clinicaId) return null;
    if ($dentistaId && (int)$a['dentista_id'] !== $dentistaId) return null;
    return $a;
}

/* Linha do tempo para a clínica: só a situação e a data (sem nomes da equipe nem notas internas, salvo a remarcação) */
function portal_linha_do_tempo(int $atendimentoId): array {
    $r = [];
    foreach (atendimento_eventos($atendimentoId) as $e) {
        $nome = $e['para_status'] === 'remarcado' ? 'Remarcado' : (ATD_STATUS[$e['para_status']] ?? $e['para_status']);
        $r[] = ['nome' => $nome, 'quando' => $e['criado_em'], 'nota' => $e['para_status'] === 'remarcado' ? $e['nota'] : '', 'status' => $e['para_status']];
    }
    return $r;
}

/* Arquivo para baixar: confere a clínica e o papel; registra o download */
function portal_arquivo(int $arquivoId, int $clinicaId, ?int $dentistaId): ?array {
    $f = arquivo_por_id($arquivoId);
    if (!$f || !portal_caso((int)$f['atendimento_id'], $clinicaId, $dentistaId)) return null;
    return $f;
}

/* Link de download (30 dias) para mandar ao laboratório. Devolve [texto da mensagem, telefone do laboratório] ou [null, erro]. */
function portal_link_laboratorio(array $a, array $u): array {
    $itens = atendimento_itens((int)$a['id']);
    if (!arquivos_do_atendimento((int)$a['id'])) return [null, 'Este caso ainda não tem arquivos.'];
    $codigo = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    db()->prepare('INSERT INTO links_download (atendimento_id, codigo_hash, admin_id, criado_em, vence_em) VALUES (?, ?, NULL, ?, ?)')
        ->execute([$a['id'], link_codigo_hash($codigo), agora(), data_mais_dias(LINK_DIAS)]);
    portal_auditar($u, 'portal_link_laboratorio', ['atendimento' => (int)$a['id']]);
    $tel = '';
    if ($a['laboratorio_id']) { $st = db()->prepare('SELECT telefone FROM laboratorios WHERE id = ?'); $st->execute([$a['laboratorio_id']]); $tel = (string)$st->fetchColumn(); }
    $msg = "Olá! Seguem os arquivos do escaneamento intraoral (GR Scan) do caso {$a['numero']}"
        . ($a['paciente_ref'] !== '' ? ", paciente {$a['paciente_ref']}" : '') . ", da {$a['clinica_nome']}.\n";
    $sb = [];
    foreach ($itens as $it) {
        $comp = implode(' | ', array_filter([$it['scan_body'], $it['tibase'] !== '' ? 'TiBase ' . $it['tibase'] : '']));
        if ($comp !== '' || $it['dente'] !== '') $sb[] = '• ' . ($it['dente'] !== '' ? 'Dente ' . $it['dente'] . ($comp !== '' ? ': ' : '') : '') . $comp;
    }
    if ($sb) $msg .= "\n*Componentes:*\n" . implode("\n", $sb) . "\n";
    $msg .= "\n*Download:* " . link_url($codigo) . "\nLink válido até " . date('d/m/Y', time() + LINK_DIAS * 86400) . '.';
    return [$msg, $tel];
}

/* ---------- Novidades e sininho ---------- */

function portal_novidades_where(array $u): array {
    $w = 'clinica_id = ?'; $p = [(int)$u['clinica_id']];
    if ($u['papel'] === 'dentista') { $w .= " AND tipo <> 'financeiro' AND dentista_id = ?"; $p[] = (int)$u['dentista_id']; }
    return [$w, $p];
}

function portal_novidades(array $u, int $limite = 50): array {
    [$w, $p] = portal_novidades_where($u);
    $st = db()->prepare("SELECT * FROM portal_novidades WHERE $w ORDER BY id DESC LIMIT " . max(1, min(200, $limite)));
    $st->execute($p);
    return $st->fetchAll();
}

/* Quantas novidades a pessoa ainda não viu (dos últimos 30 dias) */
function portal_novidades_novas(array $u): int {
    [$w, $p] = portal_novidades_where($u);
    $desde = max((string)$u['visto_ate'], date('Y-m-d H:i:s', strtotime('-30 days')));
    $st = db()->prepare("SELECT COUNT(*) FROM portal_novidades WHERE $w AND criado_em > ?");
    $st->execute([...$p, $desde]);
    return (int)$st->fetchColumn();
}

function portal_novidades_vistas(array $u): void {
    db()->prepare('UPDATE portal_usuarios SET visto_ate = ? WHERE id = ?')->execute([agora(), $u['id']]);
}

/* "hoje 10:12", "ontem", "12/12" */
function portal_quando(string $d): string {
    if ($d === '') return '—';
    $t = strtotime($d); $hoje = strtotime('today');
    return $t >= $hoje ? 'hoje ' . date('H:i', $t) : ($t >= $hoje - 86400 ? 'ontem ' . date('H:i', $t) : date('d/m/Y', $t));
}
