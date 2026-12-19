<?php
/* Portal: esqueci a senha → link de nova senha por e-mail (ou WhatsApp, se informar o celular) */
require __DIR__ . '/../app/portal-layout.php';
cabecalhos_painel();
$enviado = false; $erro = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    portal_csrf_verificar();
    $login = trim((string)($_POST['login'] ?? ''));
    if ($login === '') $erro = 'Informe seu e-mail ou celular.';
    elseif (!pedido_envio_permitido('portal_senha_pedida')) $erro = 'Muitos pedidos a partir desta conexão. Aguarde uma hora e tente de novo.';
    else { portal_senha_pedir($login); $enviado = true; }
}
portal_inicio_entrada('Nova senha'); ?>
<h1>Nova <em>senha</em></h1>
<?php if ($enviado): ?>
  <?= aviso('Se este acesso existir, enviamos um link para criar a nova senha (vale ' . PORTAL_SENHA_MIN . ' minutos). Confira o e-mail ou o WhatsApp.', 'ok') ?>
  <p class="login-links"><a href="entrar.php">← Voltar para entrar</a><a href="entrar.php?modo=codigo">Entrar com código</a></p>
<?php else: ?>
  <p class="sub">Informe o e-mail ou o celular do seu acesso. Mandamos um link para você criar uma senha nova.</p>
  <?= $erro ? aviso($erro) : '' ?>
  <form method="post" class="form" id="form-recuperar">
    <?= portal_csrf_campo() ?>
    <label>E-mail ou celular<input name="login" id="login" autocomplete="username" required></label>
    <button class="btn btn--gold" id="recuperar-enviar">Enviar link</button>
  </form>
  <p class="login-links"><a href="entrar.php">← Voltar para entrar</a></p>
<?php endif; ?>
<?php portal_fim_entrada();
