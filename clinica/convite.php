<?php
/* Portal: criar a senha pelo link do convite (ou de "esqueci a senha") e já entrar */
require __DIR__ . '/../app/portal-layout.php';
cabecalhos_painel();
$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$v = portal_link_validar($token);
$erro = null;
if ($v && $_SERVER['REQUEST_METHOD'] === 'POST') {
    portal_csrf_verificar();
    [$u, $erro] = portal_link_concluir($token, (string)($_POST['senha'] ?? ''), (string)($_POST['senha2'] ?? ''));
    if ($u) { portal_login_concluir($u, $v[0]['tipo']); header('Location: index.php?bemvindo=1', true, 303); exit; }
}
portal_inicio_entrada($v && $v[0]['tipo'] === 'convite' ? 'Convite' : 'Nova senha');
if (!$v): ?>
  <h1>Link <em>vencido</em></h1>
  <?= aviso('Este link venceu ou já foi usado. Peça um novo convite à GR Scan ou à pessoa responsável da clínica, ou use "Esqueci a senha".') ?>
  <p class="login-links"><a href="recuperar.php">Esqueci a senha</a><a href="entrar.php">Entrar</a></p>
<?php else: [$l, $u] = $v; $primeiro = portal_primeiro_nome($u['nome']); ?>
  <h1><?= $l['tipo'] === 'convite' ? 'Crie sua <em>senha</em>' : 'Nova <em>senha</em>' ?></h1>
  <p class="sub" id="convite-quem"><?= h($primeiro) ?>, acesso ao portal da <b><?= h($u['clinica_nome']) ?></b> como <?= h(PORTAL_PAPEIS[$u['papel']]) ?>.
    <?= $u['email'] !== '' ? 'Depois você entra com o e-mail <b>' . h($u['email']) . '</b>.' : 'Depois você entra com um código no WhatsApp.' ?></p>
  <?= $erro ? aviso($erro) : '' ?>
  <form method="post" class="form" id="form-convite">
    <?= portal_csrf_campo() ?><input type="hidden" name="t" value="<?= h($token) ?>">
    <?php if ($u['email'] !== ''): ?><input type="email" name="usuario" value="<?= h($u['email']) ?>" autocomplete="username" hidden><?php endif; ?>
    <label>Senha (8 ou mais, com letras e números)<input type="password" name="senha" id="senha" autocomplete="new-password" minlength="8" required></label>
    <label>Repita a senha<input type="password" name="senha2" id="senha2" autocomplete="new-password" minlength="8" required></label>
    <button class="btn btn--gold" id="convite-salvar">Salvar e entrar</button>
  </form>
<?php endif;
portal_fim_entrada();
