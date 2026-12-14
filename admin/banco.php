<?php
/* Sistema → Banco de dados (só o master): conexão do MySQL da Hostinger, cópia dos dados e troca do banco em uso.
   A senha fica em grscan-dados/banco.php (fora do public_html e do Git) e nunca volta para a tela. */
require __DIR__ . '/../app/painel.php';
require_once __DIR__ . '/../app/banco.php';
$admin = exigir_master();
$aid = (int)$admin['id'];

$erro = null; $ok = (string)($_GET['ok'] ?? ''); $relatorio = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    $vai = fn(string $o) => header('Location: banco.php?ok=' . $o, true, 303);
    if ($acao === 'salvar') {
        if (banco_mysql_ativo()) $erro = 'Volte ao SQLite antes de trocar a conexão.';
        else {
            [$c, $erro] = banco_form($_POST);
            if ($c) {
                [$versao, $erro] = banco_testar($c);
                if (!$erro) { banco_config_gravar($c); auditar($aid, 'banco_conexao', ['banco' => $c['banco'], 'host' => $c['host']]); $vai('salvo'); exit; }
                $erro = 'Não conectou: ' . $erro;
            }
        }
    } elseif ($acao === 'copiar') {
        $c = banco_config();
        if (banco_mysql_ativo()) $erro = 'O MySQL já está em uso.';
        elseif (empty($c['banco'])) $erro = 'Salve a conexão primeiro.';
        else {
            auditar($aid, 'banco_copia', ['banco' => $c['banco']]);
            [$erro] = banco_copiar_para_mysql($c, !empty($_POST['substituir']));
            if (!$erro) { $vai('copiado'); exit; }
        }
    } elseif ($acao === 'ligar') {
        $erro = banco_ligar($aid);
        if (!$erro) { $vai('ligado'); exit; }
    } elseif ($acao === 'desligar') {
        if (($_POST['confirmo'] ?? '') !== '1') $erro = 'Marque a confirmação para voltar ao SQLite.';
        else { banco_desligar($aid); $vai('desligado'); exit; }
    }
}

$c = banco_config();
$ativo = banco_mysql_ativo();
// Depois de um erro, o formulário volta com o que foi digitado (menos a senha)
$f = ($_POST['acao'] ?? '') === 'salvar' ? array_map(fn($v) => is_string($v) ? trim($v) : '', $_POST) : $c;
$cmp = !empty($c['banco']) ? banco_comparar($c) : null;
$MSG = ['salvo' => 'Conexão testada e salva. Agora copie os dados.', 'copiado' => 'Dados copiados e conferidos. Confira a tabela e ligue o MySQL quando quiser.',
    'ligado' => 'Pronto: o sistema agora usa o MySQL.', 'desligado' => 'O sistema voltou a usar o SQLite.'];
painel_inicio('Banco de dados', $admin); ?>
<span class="ag-eyebrow">SISTEMA</span>
<h1>Banco de dados</h1>
<p class="dica">Onde ficam todas as informações do painel: clínicas, atendimentos, orçamentos, cobranças, WhatsApp e, depois, o portal das clínicas.</p>
<?= isset($MSG[$ok]) ? aviso($MSG[$ok], 'ok') : '' ?>
<?= $erro ? aviso($erro) : '' ?>

<section class="cartao" id="em-uso">
  <h2>Em uso agora</h2>
  <?php if ($ativo): ?>
    <p><span class="status status--ok" id="banco-atual">MySQL</span> <b><?= h($c['banco']) ?></b> em <?= h($c['host']) ?>
      <?= !empty($c['desde']) ? ' · desde ' . h(date('d/m/Y H:i', strtotime($c['desde']))) : '' ?></p>
    <p class="dica">O arquivo SQLite antigo continua guardado em <code>grscan-dados</code> como cópia de segurança (com os dados de antes da troca).</p>
  <?php else: ?>
    <p><span class="status" id="banco-atual">SQLite</span> arquivo <code>grscan-dados/grscan.sqlite</code> (fora do site).</p>
    <p class="dica">Para usar o MySQL da Hostinger: 1) salve a conexão, 2) copie os dados, 3) ligue. Nada muda até o passo 3.</p>
  <?php endif; ?>
</section>

<?php if (!$ativo): ?>
<div class="grade2">
<section class="cartao" id="conexao">
  <h2>1. Conexão do MySQL</h2>
  <p class="dica">No hPanel: <b>Bancos de dados → Gerenciamento</b>. Use o nome do banco e o usuário como aparecem lá (começam com <code>u…_</code>).
    A senha você digita só aqui: ela fica num arquivo fora do site e não aparece de novo.</p>
  <form method="post" class="form" id="form-banco" autocomplete="off">
    <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar">
    <div class="form--grade">
      <label>Servidor<input name="host" id="banco-host" value="<?= h($f['host'] ?? 'localhost') ?>" required></label>
      <label>Porta<input name="porta" id="banco-porta" inputmode="numeric" value="<?= h((string)($f['porta'] ?? 3306)) ?>" required></label>
    </div>
    <label>Nome do banco<input name="banco" id="banco-nome" value="<?= h($f['banco'] ?? '') ?>" required placeholder="u123456789_grscan"></label>
    <label>Usuário<input name="usuario" id="banco-usuario" value="<?= h($f['usuario'] ?? '') ?>" required placeholder="u123456789_grscan"></label>
    <label>Senha<input type="password" name="senha" id="banco-senha" autocomplete="new-password" placeholder="<?= !empty($c['senha']) ? 'gravada (deixe em branco para manter)' : '' ?>"></label>
    <button class="btn btn--gold" id="banco-salvar">Testar e salvar</button>
  </form>
</section>

<section class="cartao" id="copiar">
  <h2>2. Copiar os dados</h2>
  <?php if (empty($c['banco'])): ?>
    <p class="dica">Salve a conexão primeiro.</p>
  <?php else: ?>
    <p class="dica">Copia tudo do banco atual para o MySQL e confere tabela por tabela. Durante a cópia (alguns segundos) ninguém grava no painel.</p>
    <form method="post" class="form" id="form-copiar">
      <?= csrf_campo() ?><input type="hidden" name="acao" value="copiar">
      <label class="check"><input type="checkbox" name="substituir" value="1" id="banco-substituir"> Substituir o que já estiver no MySQL</label>
      <button class="btn btn--gold" id="banco-copiar">Copiar os dados agora</button>
    </form>
    <h2 style="margin-top:22px">3. Ligar o MySQL</h2>
    <?php if ($cmp && !$cmp['erro'] && array_filter($cmp['linhas'], fn($l) => $l['destino'])): ?>
      <p class="dica">Ao ligar, os dados são copiados <b>de novo na hora</b> (para pegar o que mudou desde a cópia acima), conferidos tabela por tabela
        e só então todo o sistema passa a ler e gravar no MySQL. Se algo não bater, nada é trocado.</p>
      <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="ligar"><button class="btn btn--gold" id="banco-ligar">Ligar o MySQL</button></form>
    <?php else: ?>
      <p class="dica">Disponível depois de copiar os dados uma vez (o passo 2 é um ensaio: confira a tabela abaixo).</p>
    <?php endif; ?>
  <?php endif; ?>
</section>
</div>
<?php endif; ?>

<?php if ($cmp): ?>
<section class="cartao" id="conferencia">
  <h2>Conferência tabela por tabela</h2>
  <?php if ($cmp['erro']): ?><?= aviso('Não conectou no MySQL: ' . $cmp['erro']) ?>
  <?php else: ?>
  <div class="tabela-wrap"><table class="tabela estreita" id="banco-tabelas">
    <thead><tr><th>Tabela</th><th class="num">SQLite</th><th class="num">MySQL</th><th></th></tr></thead>
    <tbody><?php foreach ($cmp['linhas'] as $t => $l): ?>
      <tr><td><?= h($t) ?></td><td class="num"><?= $l['origem'] ?></td><td class="num"><?= $l['destino'] ?? '—' ?></td>
        <td><?= $l['ok'] ? '<span class="status status--ok">igual</span>' : ($ativo ? '<span class="status">novo no MySQL</span>' : '<span class="status status--cancelado">diferente</span>') ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php if ($ativo): ?><p class="dica">Com o MySQL em uso, é normal o MySQL ter mais linhas: o SQLite ficou parado na data da troca.</p><?php endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($ativo): ?>
<section class="cartao" id="voltar">
  <h2>Voltar ao SQLite</h2>
  <p class="dica">Só para emergência: o sistema volta para o arquivo antigo, que <b>não tem</b> o que foi feito depois da troca.</p>
  <form method="post" class="form">
    <?= csrf_campo() ?><input type="hidden" name="acao" value="desligar">
    <label class="check"><input type="checkbox" name="confirmo" value="1" id="banco-confirmo"> Entendo que o que foi gravado no MySQL não vai junto</label>
    <button class="btn btn--perigo" id="banco-desligar">Voltar ao SQLite</button>
  </form>
</section>
<?php endif; ?>
<?php painel_fim();
