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
    <tr><td><a href="laboratorios.php?id=<?= (int)$l['id'] ?>"><?= h($l['nome']) ?></a></td><td class="nowrap"><?= h($l['telefone'] ? telefone_formatado($l['telefone']) : '—') ?></td><td><?= h($l['email'] ?: '—') ?></td><td class="endereco"><?= h(endereco_linha($l) ?: '—') ?></td>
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
    <label>Contato / responsável<input name="contato" id="lab-contato" maxlength="120" value="<?= $v('contato') ?>"></label>
    <label>CEP<input name="cep" id="lab-cep" data-cep="lab" inputmode="numeric" maxlength="9" placeholder="00000-000" autocomplete="postal-code" value="<?= h($erros ? ($_POST['cep'] ?? '') : cep_formatado($lab['cep'] ?? '')) ?>">
      <small class="dica consulta-status" id="lab-cep-status" aria-live="polite">Digite o CEP: o endereço vem sozinho.</small></label>
    <label class="cli-rua">Endereço (rua, avenida)<input name="endereco" id="lab-endereco" maxlength="240" value="<?= $v('endereco') ?>"></label>
    <label>Número<input name="numero" id="lab-numero" maxlength="20" value="<?= $v('numero') ?>"></label>
    <label>Complemento<input name="complemento" id="lab-complemento" maxlength="80" placeholder="sala, bloco…" value="<?= $v('complemento') ?>"></label>
    <label>Bairro<input name="bairro" id="lab-bairro" maxlength="80" value="<?= $v('bairro') ?>"></label>
    <label>Cidade<input name="cidade" id="lab-cidade" maxlength="80" value="<?= $v('cidade') ?>"></label>
    <label>UF<select name="uf" id="lab-uf"><option value="">—</option><?php $ufAtual = $erros ? ($_POST['uf'] ?? '') : ($lab['uf'] ?? ''); foreach (UFS as $u): ?><option<?= $ufAtual === $u ? ' selected' : '' ?>><?= $u ?></option><?php endforeach; ?></select></label>
    <label class="largo">Observações<textarea name="obs" rows="2" maxlength="1000"><?= $v('obs') ?></textarea></label>
    <div class="acoes largo"><button type="submit" class="btn btn--gold"><?= $lab ? 'Salvar' : 'Cadastrar laboratório' ?></button><?php if ($lab): ?> <a class="btn btn--line" href="laboratorios.php">Cancelar</a><?php endif; ?></div>
  </form>
</section>
<?php painel_fim();
