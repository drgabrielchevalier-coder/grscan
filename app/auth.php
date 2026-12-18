<?php
/* Autenticação do painel: sessão segura, CSRF, bloqueio por tentativas, auditoria.
   Tudo é verificado no servidor; nenhuma página do painel funciona sem sessão válida. */
declare(strict_types=1);
require_once __DIR__ . '/base.php';
require_once __DIR__ . '/totp.php';

const SESSAO_INATIVIDADE = 1800;       // 30 min

function https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function ip_cliente(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

function cabecalhos_painel(): void {
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store, max-age=0');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
}

function sessao_iniciar(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $dir = pasta_dados() . '/sessoes';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    session_save_path($dir);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)SESSAO_INATIVIDADE);
    session_name('grscan_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    $agora = time();
    if (isset($_SESSION['visto']) && $agora - $_SESSION['visto'] > SESSAO_INATIVIDADE) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['visto'] = $agora;
}

function admin_por_id(int $id): ?array {
    $st = db()->prepare('SELECT id, email, nome, senha_hash, totp_segredo, totp_ativo, totp_ultimo, ativo, master, criado_em FROM admins WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function admin_atual(): ?array {
    sessao_iniciar();
    if (($_SESSION['etapa'] ?? '') !== 'ok' || empty($_SESSION['admin_id'])) return null;
    $a = admin_por_id((int)$_SESSION['admin_id']);
    if (!$a || !$a['ativo']) { $_SESSION = []; return null; }
    return $a;
}

function exigir_admin(): array {
    cabecalhos_painel();
    $a = admin_atual();
    if ($a) return $a;
    $json = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    if ($json) { http_response_code(401); header('Content-Type: application/json'); echo '{"ok":false}'; exit; }
    header('Location: entrar.php', true, 302);
    exit;
}

/* Páginas só do master: administradores, preços e configurações */
function exigir_master(): array {
    $a = exigir_admin();
    if (!empty($a['master'])) return $a;
    http_response_code(403);
    require_once __DIR__ . '/painel.php';
    painel_inicio('Acesso restrito', $a);
    echo '<h1>Acesso restrito</h1><p>Esta página é só do login master.</p><p><a href="index.php">Voltar ao início</a></p>';
    painel_fim();
    exit;
}

function csrf_token(): string {
    sessao_iniciar();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }

function csrf_verificar(): void {
    sessao_iniciar();
    $t = (string)($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
        http_response_code(403);
        exit('Sessão expirada ou formulário inválido. Recarregue a página.');
    }
}

/* ---------- Tentativas suspeitas: registro e limite por IP ----------
   Cada erro de senha/código fica no histórico (auditoria, ação "login_falhou", com o IP e o login mascarado) e
   demora 1 segundo para responder. Depois de LOGIN_FALHAS_MAX erros do mesmo IP em LOGIN_BLOQUEIO_MIN minutos,
   o IP fica bloqueado nesse intervalo (a conta não é travada: quem erra não tranca o dono). */
const LOGIN_FALHAS_MAX = 10;
const LOGIN_BLOQUEIO_MIN = 15;
const LOGIN_BLOQUEIO_MSG = 'Muitas tentativas com erro a partir desta conexão. Aguarde 15 minutos e tente de novo.';

function limite_ativo(): bool { return !getenv('GRSCAN_SEM_LIMITE') || (bool)getenv('GRSCAN_TESTE_LIMITE'); }

/* Quantas vezes este IP registrou $acao nos últimos $janelaSeg segundos passou de $max? */
function limite_ip_excedido(string $acao, int $max, int $janelaSeg): bool {
    if (!limite_ativo()) return false;
    $st = db()->prepare('SELECT COUNT(*) FROM auditoria WHERE acao = ? AND ip = ? AND criado_em >= ?');
    $st->execute([$acao, ip_cliente(), date('Y-m-d H:i:s', time() - $janelaSeg)]);
    return (int)$st->fetchColumn() >= $max;
}

function login_mascarado(string $login): string {
    $login = trim($login);
    if ($login === '') return '';
    if (str_contains($login, '@')) { [$u, $d] = explode('@', $login, 2); return mb_substr($u, 0, 2) . '***@' . mb_substr($d, 0, 60); }
    $n = preg_replace('/\D/', '', $login);
    return $n !== '' ? '***' . substr($n, -4) : '***';
}

function login_falhou(string $onde = 'painel', string $login = ''): void {
    try { auditar(null, 'login_falhou', ['onde' => $onde, 'login' => login_mascarado($login)]); } catch (Throwable $e) { error_log('GR Scan login_falhou: ' . $e->getMessage()); }
    if (!getenv('GRSCAN_SEM_LIMITE')) sleep(1);
}

function login_bloqueado(): bool {
    $b = limite_ip_excedido('login_falhou', LOGIN_FALHAS_MAX, LOGIN_BLOQUEIO_MIN * 60);
    if ($b) { try { auditar(null, 'login_bloqueado', []); } catch (Throwable $e) {} }
    return $b;
}

/* Pedidos que mandam e-mail/WhatsApp (nova senha, código): no máximo 5 por hora por IP */
function pedido_envio_permitido(string $acao): bool {
    if (limite_ip_excedido($acao, 5, 3600)) return false;
    try { auditar(null, $acao, []); } catch (Throwable $e) {}
    return true;
}

/* Resumo para o início do painel: falhas de login nas últimas 24 h, por IP */
function login_falhas_recentes(): array {
    $st = db()->prepare("SELECT ip, COUNT(*) AS n FROM auditoria WHERE acao = 'login_falhou' AND criado_em >= ? GROUP BY ip ORDER BY n DESC");
    $st->execute([date('Y-m-d H:i:s', time() - 86400)]);
    return $st->fetchAll();
}

function senha_gerar_hash(string $senha): string {
    return password_hash($senha, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

function senha_valida(string $senha): ?string {
    if (mb_strlen($senha) < 12) return 'A senha precisa de pelo menos 12 caracteres.';
    if (mb_strlen($senha) > 200) return 'Senha longa demais.';
    return null;
}

function auditar(?int $adminId, string $acao, array $detalhe = []): void {
    db()->prepare('INSERT INTO auditoria (admin_id, acao, detalhe_json, ip, criado_em) VALUES (?, ?, ?, ?, ?)')
        ->execute([$adminId, $acao, json_enc($detalhe), ip_cliente(), agora()]);
}

/* Conclui o login (depois da senha e do código): nova sessão e marca como autenticado */
function login_concluir(array $admin): void {
    session_regenerate_id(true);
    $_SESSION = ['admin_id' => (int)$admin['id'], 'etapa' => 'ok', 'visto' => time(), 'csrf' => bin2hex(random_bytes(32))];
    auditar((int)$admin['id'], 'login');
}

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ---------- Esqueci minha senha ---------- */

const RECUPERACAO_MIN = 15;

/* Endereço do painel para o link do e-mail: só o domínio do site (ou o local dos testes), nunca o Host de quem pediu */
function painel_url_base(): string {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if (preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/', $host)) return 'http://' . $host;
    return 'https://grscan.implantstore.com.br';
}

/* Cria o código e manda o e-mail. Sempre "sucesso" para quem pede (não revela se o e-mail existe). */
function senha_recuperacao_pedir(string $email, string $ip): void {
    $st = db()->prepare('SELECT * FROM admins WHERE email = ? AND ativo = 1');
    $st->execute([trim($email)]);
    $a = $st->fetch();
    if (!$a) return;
    db()->prepare('UPDATE senha_recuperacao SET usado_em = ? WHERE admin_id = ? AND usado_em IS NULL')->execute([agora(), $a['id']]);
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO senha_recuperacao (admin_id, token_hash, expira_em, criado_em) VALUES (?, ?, ?, ?)')
        ->execute([$a['id'], hash('sha256', $token), time() + RECUPERACAO_MIN * 60, agora()]);
    auditar((int)$a['id'], 'senha_recuperacao_pedida', ['ip' => $ip]);
    $link = painel_url_base() . '/admin/recuperar.php?t=' . $token;
    $texto = "Olá, {$a['nome']}.\n\nPara criar uma nova senha do painel da GR Scan, abra o link abaixo (vale por " . RECUPERACAO_MIN . " minutos e só uma vez):\n\n$link\n\n"
        . "Depois da senha nova, o painel ainda pede o código do aplicativo autenticador.\nSe não foi você que pediu, ignore este e-mail: a senha atual continua valendo.\n\nGR Scan";
    if (getenv('GRSCAN_SEM_EMAIL')) { @file_put_contents(pasta_dados() . '/ultimo-email-teste.txt', $texto); return; } // só nos testes
    $cfg = require __DIR__ . '/../email-config.php';
    require_once __DIR__ . '/../email-template.php';
    $html = em_layout('Crie uma nova senha do painel', 'Nova senha do painel', 'O link vale por ' . RECUPERACAO_MIN . ' minutos e só uma vez.',
        '<p style="margin:0 0 18px;">Olá, ' . em_e($a['nome']) . '. Para criar uma nova senha do painel da GR Scan, toque no botão:</p>'
        . em_botao('Criar nova senha', $link)
        . '<p style="margin:18px 0 0;font-size:13px;color:#8a7f6e;">Depois da senha nova, o painel ainda pede o código do aplicativo autenticador. Se não foi você que pediu, ignore este e-mail: a senha atual continua valendo.</p>');
    em_enviar($a['email'], $cfg['REMETENTE'], $cfg['REMETENTE'], 'GR Scan — nova senha do painel', $html, $texto);
}

/* Código válido → linha (com o administrador) ou null */
function senha_recuperacao_validar(string $token): ?array {
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) return null;
    $st = db()->prepare('SELECT r.id AS rec_id, a.* FROM senha_recuperacao r JOIN admins a ON a.id = r.admin_id
        WHERE r.token_hash = ? AND r.usado_em IS NULL AND r.expira_em > ? AND a.ativo = 1');
    $st->execute([hash('sha256', $token), time()]);
    return $st->fetch() ?: null;
}

/* Troca a senha (exige o código do autenticador, se ativado). Devolve erro ou null. */
function senha_recuperacao_concluir(string $token, string $nova, string $confirma, string $codigo, string $ip): ?string {
    $r = senha_recuperacao_validar($token);
    if (!$r) return 'Este link venceu ou já foi usado. Peça outro.';
    if ($e = senha_valida($nova)) return $e;
    if ($nova !== $confirma) return 'As duas senhas não são iguais.';
    if ((int)$r['totp_ativo']) {
        $passo = totp_passo((string)$r['totp_segredo'], $codigo);
        if ($passo === null || $passo <= (int)$r['totp_ultimo']) { login_falhou('painel-recuperar', (string)$r['email']); return 'Código do autenticador inválido.'; }
        db()->prepare('UPDATE admins SET totp_ultimo = ? WHERE id = ?')->execute([$passo, $r['id']]);
    }
    db()->prepare('UPDATE admins SET senha_hash = ? WHERE id = ?')->execute([senha_gerar_hash($nova), $r['id']]);
    db()->prepare('UPDATE senha_recuperacao SET usado_em = ? WHERE admin_id = ? AND usado_em IS NULL')->execute([agora(), $r['id']]);
    auditar((int)$r['id'], 'senha_redefinida', ['ip' => $ip]);
    return null;
}
