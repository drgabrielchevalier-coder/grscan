<?php
/* Lixeira: o que foi excluído fica 30 dias aqui; dá para restaurar ou apagar de vez. Todos os administradores. */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/lixeira.php';
$admin = exigir_admin();
$aid = (int)$admin['id'];

const LIXEIRA_VOLTA = ['orcamento' => 'orcamentos.php', 'atendimento' => 'atendimentos.php', 'clinica' => 'clinicas.php', 'laboratorio' => 'laboratorios.php'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    if ($acao === 'excluir') {
        $tipo = (string)($_POST['tipo'] ?? ''); $id = (int)($_POST['id'] ?? 0);
        $it = lixeira_item($tipo, $id);
        [$ex, $e] = lixeira_excluir($tipo, $id, $aid);
        if (!$ex) { header('Location: lixeira.php?erro=excluir', true, 303); exit; }
        $volta = $tipo === 'dentista' ? 'clinicas.php?id=' . (int)$it['clinica_id'] . '&excluido=' . $ex . '#dentistas' : LIXEIRA_VOLTA[$tipo] . '?excluido=' . $ex;
        header('Location: ' . $volta, true, 303); exit;
    }
    if ($acao === 'restaurar') {
        $ex = lixeira_exclusao((int)($_POST['exclusao'] ?? 0));
        [$ok, $e] = lixeira_restaurar((int)($_POST['exclusao'] ?? 0), $aid);
        if (!$ok) { header('Location: lixeira.php?erro=' . ($e && strpos($e, 'clínica') !== false ? 'clinica' : 'restaurar'), true, 303); exit; }
        $t = $ex['tipo']; $i = (int)$ex['item_id'];
        $dest = ['orcamento' => "orcamentos.php?id=$i", 'atendimento' => "atendimentos.php?id=$i", 'clinica' => "clinicas.php?id=$i", 'laboratorio' => "laboratorios.php?id=$i"][$t] ?? null;
        if ($t === 'dentista') { $d = lixeira_item('dentista', $i); $dest = 'clinicas.php?id=' . (int)$d['clinica_id'] . '#dentistas'; }
        header('Location: ' . $dest . (strpos($dest, '#') === false ? '&restaurado=1' : ''), true, 303); exit;
    }
    if ($acao === 'apagar') {
        lixeira_apagar((int)($_POST['exclusao'] ?? 0), $aid);
        header('Location: lixeira.php?ok=apagado', true, 303); exit;
    }
    http_response_code(400); exit('Ação inválida.');
}

lixeira_limpar_vencidos();
$lista = lixeira_listar();
$ERRO = ['excluir' => 'Não foi possível excluir: o item não existe ou já está na lixeira.', 'restaurar' => 'Este item não está mais na lixeira.',
    'clinica' => 'A clínica deste item está na lixeira: restaure a clínica primeiro (ela volta com os dentistas e atendimentos que saíram junto).'];
painel_inicio('Lixeira', $admin); ?>
<span class="ag-eyebrow">SISTEMA</span>
<h1>Lixeira</h1>
<p class="dica">O que é excluído fica aqui por <?= LIXEIRA_DIAS ?> dias e pode ser restaurado. Depois disso é apagado de vez, com os arquivos do escaneamento.</p>
<?= ($_GET['ok'] ?? '') === 'apagado' ? aviso('Apagado de vez.', 'ok') : '' ?>
<?= isset($ERRO[$_GET['erro'] ?? '']) ? aviso($ERRO[$_GET['erro']]) : '' ?>
<section class="cartao">
<?php if (!$lista): ?><p class="vazio">A lixeira está vazia.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela tabela--lixeira"><thead><tr><th>Item</th><th>Foi junto</th><th>Excluído por</th><th>Quando</th><th>Apaga de vez em</th><th></th></tr></thead><tbody>
  <?php foreach ($lista as $e): ?>
    <tr data-exclusao="<?= (int)$e['id'] ?>"><td><b><?= h($e['descricao']) ?></b></td><td><?= h($e['detalhe'] !== '' ? str_replace('Vão junto: ', '', $e['detalhe']) : '—') ?></td>
      <td><?= h($e['admin_nome'] ?? '—') ?></td><td><?= h(date('d/m/Y H:i', strtotime($e['criado_em']))) ?></td><td><?= plural((int)$e['dias_restantes'], 'dia', 'dias') ?></td>
      <td class="acoes-linha">
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="restaurar"><input type="hidden" name="exclusao" value="<?= (int)$e['id'] ?>"><button type="submit" class="btn btn--gold btn--sm">Restaurar</button></form>
        <form method="post" class="confirmar" data-pergunta="Apagar de vez <?= h($e['descricao']) ?>? Não dá para desfazer."><?= csrf_campo() ?><input type="hidden" name="acao" value="apagar"><input type="hidden" name="exclusao" value="<?= (int)$e['id'] ?>"><button type="submit" class="btn btn--perigo btn--sm">Apagar agora</button></form>
      </td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php painel_fim();
