<?php
/* Portal das clínicas: entrar com e-mail e senha, ou com um código de 6 dígitos (WhatsApp ou e-mail) */
require __DIR__ . '/../app/portal-layout.php';
cabecalhos_painel();
if (portal_atual()) { header('Location: index.php', true, 302); exit; }

$modo = ($_GET['modo'] ?? $_POST['modo'] ?? '') === 'codigo' ? 'codigo' : 'senha';
$erro = null; $aviso = null; $login = ''; $etapaCodigo = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    portal_csrf_verificar();
    $login = trim((string)($_POST['login'] ?? ''));
    if (login_bloqueado()) {
        $erro = LOGIN_BLOQUEIO_MSG;
    } elseif ($modo === 'senha') {
        $u = portal_entrar_senha($login, (string)($_POST['senha'] ?? ''));
        if ($u) { portal_login_concluir($u, 'senha'); header('Location: index.php', true, 303); exit; }
        $erro = 'E-mail ou senha não conferem.';
    } elseif (isset($_POST['codigo'])) {
        $u = portal_codigo_conferir($login, (string)$_POST['codigo']);
        if ($u) { portal_login_concluir($u, 'codigo'); header('Location: index.php', true, 303); exit; }
        $erro = 'Código inválido ou vencido. Confira os 6 números ou peça outro.';
        $etapaCodigo = true;
    } else {
        if ($login === '') $erro = 'Informe seu e-mail ou celular.';
        elseif (!pedido_envio_permitido('portal_codigo_pedido')) $erro = 'Muitos pedidos de código a partir desta conexão. Aguarde uma hora e tente de novo.';
        else {
            $canal = portal_codigo_pedir($login);
            $aviso = "Se este acesso existir, o código chegou por $canal. Ele vale " . PORTAL_CODIGO_MIN . ' minutos.';
            $etapaCodigo = true;
        }
    }
}
$ok = isset($_GET['saiu']) ? 'Você saiu do portal.' : (isset($_GET['senha']) ? 'Senha criada. Entre com o seu e-mail e a nova senha.' : null);
portal_inicio_entrada('Entrar'); ?>
<h1>Acesse o <em>portal</em></h1>
<p class="sub">Acompanhe seus casos, baixe os arquivos e pague por aqui.</p>
<div class="tabs" role="tablist">
  <a href="entrar.php" id="aba-senha" class="<?= $modo === 'senha' ? 'ativo' : '' ?>" role="tab" aria-selected="<?= $modo === 'senha' ? 'true' : 'false' ?>">Com senha</a>
  <a href="entrar.php?modo=codigo" id="aba-codigo" class="<?= $modo === 'codigo' ? 'ativo' : '' ?>" role="tab" aria-selected="<?= $modo === 'codigo' ? 'true' : 'false' ?>">Receber código</a>
</div>
<?= $ok ? aviso($ok, 'ok') : '' ?>
<?= $aviso ? aviso($aviso, 'ok') : '' ?>
<?= $erro ? aviso($erro) : '' ?>
<?php if ($modo === 'senha'): ?>
<form method="post" class="form" id="form-senha">
  <?= portal_csrf_campo() ?><input type="hidden" name="modo" value="senha">
  <label>E-mail<input type="email" name="login" id="login" value="<?= h($login) ?>" autocomplete="username" required></label>
  <label>Senha<input type="password" name="senha" id="senha" autocomplete="current-password" required></label>
  <button class="btn btn--gold" id="entrar">Entrar</button>
</form>
<?php elseif (!$etapaCodigo): ?>
<form method="post" class="form" id="form-pedir-codigo">
  <?= portal_csrf_campo() ?><input type="hidden" name="modo" value="codigo">
  <label>Celular (WhatsApp) ou e-mail<input name="login" id="login" value="<?= h($login) ?>" autocomplete="username" inputmode="email" required placeholder="(21) 99999-9999 ou seu@email.com"></label>
  <button class="btn btn--gold" id="pedir-codigo">Receber código</button>
</form>
<?php else: ?>
<form method="post" class="form" id="form-codigo">
  <?= portal_csrf_campo() ?><input type="hidden" name="modo" value="codigo"><input type="hidden" name="login" value="<?= h($login) ?>">
  <label>Código de 6 números<input name="codigo" id="codigo" class="codigo-campo" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus></label>
  <button class="btn btn--gold" id="entrar-codigo">Entrar</button>
</form>
<p class="login-links"><a href="entrar.php?modo=codigo">Pedir outro código</a></p>
<?php endif; ?>
<p class="login-links"><a href="recuperar.php" id="esqueci">Esqueci a senha</a><a href="entrar.php?modo=codigo">Entrar sem senha</a></p>
<?php portal_fim_entrada();
