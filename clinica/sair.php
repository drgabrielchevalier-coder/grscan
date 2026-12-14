<?php
require __DIR__ . '/../app/portal.php';
cabecalhos_painel();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    portal_csrf_verificar();
    if ($u = portal_atual()) portal_auditar($u, 'portal_logout');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']); }
    session_destroy();
}
header('Location: entrar.php?saiu=1', true, 303);
