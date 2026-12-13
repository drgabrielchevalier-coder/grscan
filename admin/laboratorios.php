<?php
/* Laboratórios que recebem os arquivos do escaneamento */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/lixeira.php';
$admin = exigir_admin();
$erros = [];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    if (($_POST['acao'] ?? '') === 'ativo') {
        laboratorio_ativar((int)($_POST['lab_id'] ?? 0), ($_POST['valor'] ?? '') === '1', (int)$admin['id']);
        header('Location: laboratorios.php?ok=1', true, 303); exit;
    }
    [$sid, $erros] = laboratorio_salvar($_POST, $id, (int)$admin['id']);
    if ($sid) { header('Location: laboratorios.php?ok=1', true, 303); exit; }
}
if ($id && laboratorio_por_id($id)) lixeira_bloquear_ficha('laboratorio', $id, $admin, 'laboratorios.php');
$lab = $id ? laboratorio_por_id($id) : null;
$v = fn($k) => h($erros ? ($_POST[$k] ?? '') : ($lab[$k] ?? ''));
$lista = laboratorios_listar(null);
painel_inicio('Laboratórios', $admin); ?>
<p><a href="clinicas.php">← Clínicas</a></p>
<h1>Laboratórios</h1>
<p class="dica">Laboratórios que recebem os arquivos do escaneamento (podem ser diferentes da clínica que pediu).</p>
<?= isset($_GET['ok']) ? aviso('Laboratórios atualizados.', 'ok') : '' ?>
<?= $erros ? aviso(implode("\n", $erros)) : '' ?>
<section class="cartao">
<?php if (!$lista): ?><p class="vazio">Nenhum laboratório cadastrado.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Nome</th><th>Telefone</th><th>E-mail</th><th>Endereço</th><th>Situação</th><th></th></tr></thead><tbody>
  <?php foreach ($lista as $l): ?>
    <tr><td><a href="laboratorios.php?id=<?= (int)$l['id'] ?>"><?= h($l['nome']) ?></a></td><td class="nowrap"><?= h($l['telefone'] ? telefone_formatado($l['telefone']) : '—') ?></td><td><?= h($l['email'] ?: '—') ?></td><td class="endereco"><?= h($l['endereco'] ?: '—') ?></td>
      <td><span class="status"><?= $l['ativo'] ? 'ativo' : 'inativo' ?></span></td>
      <td class="acoes-linha"><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="ativo"><input type="hidden" name="lab_id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="valor" value="<?= $l['ativo'] ? '0' : '1' ?>">
        <button type="submit" class="btn btn--line btn--sm"><?= $l['ativo'] ? 'Desativar' : 'Reativar' ?></button></form>
        <?= botao_excluir('laboratorio', (int)$l['id'], 'btn btn--line btn--sm btn--excluir') ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<section class="cartao">
  <h2><?= $lab ? 'Editar ' . h($lab['nome']) : 'Novo laboratório' ?></h2>
  <form method="post" class="form form--grade"><?= csrf_campo() ?><input type="hidden" name="acao" value="salvar">
    <label>Nome<input name="nome" required maxlength="120" value="<?= $v('nome') ?>"></label>
    <label>Telefone / WhatsApp<input name="telefone" inputmode="tel" maxlength="25" value="<?= h($erros ? ($_POST['telefone'] ?? '') : telefone_formatado($lab['telefone'] ?? '')) ?>"></label>
    <label>E-mail<input name="email" type="email" maxlength="160" value="<?= $v('email') ?>"></label>
    <label class="largo">Endereço<input name="endereco" maxlength="240" value="<?= $v('endereco') ?>"></label>
    <label class="largo">Observações<textarea name="obs" rows="2" maxlength="1000"><?= $v('obs') ?></textarea></label>
    <div class="acoes largo"><button type="submit" class="btn btn--gold"><?= $lab ? 'Salvar' : 'Cadastrar laboratório' ?></button><?php if ($lab): ?> <a class="btn btn--line" href="laboratorios.php">Cancelar</a><?php endif; ?></div>
  </form>
</section>
<?php painel_fim();
