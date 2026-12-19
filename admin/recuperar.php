<?php
/* Esqueci minha senha: pede o e-mail e manda um link de uso único (15 min). Pelo link, cria a senha nova;
   se o aplicativo autenticador estiver ativo, o código dele também é pedido. */
require __DIR__ . '/../app/painel.php';
cabecalhos_painel();
sessao_iniciar();
if (admin_atual()) { header('Location: index.php', true, 303); exit; }
header('Referrer-Policy: no-referrer'); // o código do link não vaza para outros sites

$token = (string)($_GET['t'] ?? '');
$erro = ''; $enviado = false; $feito = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $ip = ip_cliente();
    if ($token === '') {
        $email = trim((string)($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $erro = 'Digite o e-mail de acesso ao painel.';
        elseif (!pedido_envio_permitido('recuperacao_pedida')) $erro = 'Muitos pedidos a partir desta conexão. Aguarde uma hora e tente de novo.';
        else { senha_recuperacao_pedir($email, $ip); $enviado = true; }
    } else {
        $erro = login_bloqueado() ? LOGIN_BLOQUEIO_MSG : senha_recuperacao_concluir($token, (string)($_POST['senha'] ?? ''), (string)($_POST['senha2'] ?? ''), (string)($_POST['codigo'] ?? ''), $ip) ?? '';
        $feito = $erro === '';
    }
}
$rec = $token !== '' && !$feito ? senha_recuperacao_validar($token) : null;

painel_inicio('Nova senha');
echo '<section class="cartao estreito">';
if ($feito) { ?>
  <h1>Senha alterada</h1>
  <?= aviso('Pronto: a senha nova já vale. Entre com ela.', 'ok') ?>
  <p><a class="btn btn--gold" href="entrar.php" id="ir-entrar">Entrar no painel</a></p>
<?php } elseif ($token !== '') { ?>
  <h1>Criar nova senha</h1>
  <?php if (!$rec): ?>
    <?= aviso($erro ?: 'Este link venceu ou já foi usado. Peça outro.') ?>
    <p><a href="recuperar.php">Pedir um novo link</a></p>
  <?php else: ?>
    <p>Conta: <b><?= h($rec['email']) ?></b></p>
    <?= $erro ? aviso($erro) : '' ?>
    <form method="post" class="form" id="form-nova-senha"><?= csrf_campo() ?>
      <input type="email" name="email" value="<?= h($rec['email']) ?>" autocomplete="username" hidden>
      <label>Nova senha (mínimo 12 caracteres)<input name="senha" type="password" minlength="12" maxlength="200" required autocomplete="new-password" autofocus></label>
      <label>Repita a nova senha<input name="senha2" type="password" minlength="12" maxlength="200" required autocomplete="new-password"></label>
      <?php if ((int)$rec['totp_ativo']): ?><label>Código do aplicativo autenticador<input name="codigo" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" required></label><?php endif; ?>
      <button type="submit" class="btn btn--gold">Salvar a nova senha</button>
    </form>
  <?php endif; ?>
<?php } elseif ($enviado) { ?>
  <h1>Confira seu e-mail</h1>
  <?= aviso('Se este e-mail tiver acesso ao painel, enviamos um link para criar a senha nova. Ele vale por ' . RECUPERACAO_MIN . ' minutos. Veja também a caixa de spam.', 'ok') ?>
  <p><a href="entrar.php">Voltar para entrar</a></p>
<?php } else { ?>
  <h1>Esqueci minha senha</h1>
  <p>Digite o e-mail de acesso ao painel. Enviamos um link para você criar uma senha nova.</p>
  <?= $erro ? aviso($erro) : '' ?>
  <form method="post" class="form" id="form-recuperar"><?= csrf_campo() ?>
    <label>E-mail<input name="email" type="email" required autocomplete="username" autofocus value="<?= h($_POST['email'] ?? '') ?>"></label>
    <button type="submit" class="btn btn--gold">Enviar o link</button>
  </form>
  <p class="dica"><a href="entrar.php">Voltar para entrar</a></p>
<?php }
echo '</section>';
painel_fim();
