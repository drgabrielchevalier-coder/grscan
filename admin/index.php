<?php
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/precos.php';
require __DIR__ . '/../app/atendimentos.php';
$admin = exigir_admin();

$hoje = date('Y-m-d');
$mes = date('Y-m-01');
$q = fn(string $sql, array $p = []) => (function () use ($sql, $p) { $st = db()->prepare($sql); $st->execute($p); return $st->fetchColumn(); })();
$novos = (int)$q("SELECT COUNT(*) FROM orcamentos WHERE status = 'solicitado' AND excluido_em IS NULL");
$noMes = (int)$q('SELECT COUNT(*) FROM orcamentos WHERE excluido_em IS NULL AND criado_em >= ?', [$mes]);
// Recebido no mês: cobranças pagas no mês (Asaas ou registradas por fora) + atendimentos marcados como "Pago" no mês
// que não têm cobrança paga (para não contar duas vezes)
$pagos = "'" . implode("','", ['CONFIRMED', 'RECEIVED', 'RECEIVED_IN_CASH', 'DUNNING_RECEIVED']) . "'";
$recCob = (int)$q("SELECT COALESCE(SUM(valor_centavos), 0) FROM cobrancas WHERE status IN ($pagos) AND pago_em >= ?", [$mes]);
$st = db()->prepare("SELECT COALESCE(SUM(t.valor_centavos), 0), COUNT(*) FROM atendimentos t WHERE t.excluido_em IS NULL AND t.status = 'pago'
    AND (SELECT MAX(e.criado_em) FROM atendimento_eventos e WHERE e.atendimento_id = t.id AND e.para_status = 'pago') >= ?
    AND NOT EXISTS (SELECT 1 FROM cobrancas c WHERE c.atendimento_id = t.id AND c.status IN ($pagos))");
$st->execute([$mes]);
[$recAtd, $nAtd] = array_map('intval', $st->fetch(PDO::FETCH_NUM));
$recebidoMes = $recCob + $recAtd;
$versao = precos_versao_vigente();
$precosEm = (string)$q('SELECT criado_em FROM precos_versoes WHERE id = ?', [$versao]);
$pedidos = (int)$q("SELECT COUNT(*) FROM atendimentos WHERE status = 'pre_agendado' AND excluido_em IS NULL");
$proximos = agenda_listar($hoje, date('Y-m-d', strtotime('+1 day')));
$ultimos = db()->query('SELECT id, numero, criado_em, dados_json, total_centavos, subtotal_centavos, pendente, status FROM orcamentos WHERE excluido_em IS NULL ORDER BY id DESC LIMIT 5')->fetchAll();

painel_inicio('Início', $admin);
?>
<h1>Painel GR Scan</h1>
<?php if ($pedidos): ?><p class="aviso aviso--marca" id="aviso-pedidos"><a href="atendimentos.php?status=pre_agendado&amp;de=<?= h(date('Y-m-d', strtotime('-1 year'))) ?>&amp;ate=<?= h(date('Y-m-d', strtotime('+1 year'))) ?>"><?= $pedidos === 1 ? '1 pedido de escaneamento aguarda confirmação' : $pedidos . ' pedidos de escaneamento aguardam confirmação' ?> →</a></p><?php endif; ?>
<div class="kpis">
  <div class="kpi"><span>Orçamentos aguardando resposta</span><b><?= $novos ?></b></div>
  <div class="kpi"><span>Orçamentos no mês</span><b><?= $noMes ?></b></div>
  <a class="kpi" id="kpi-recebido" href="cobrancas.php?situacao=pagas"><span>Recebido no mês</span><b><?= brl_painel($recebidoMes) ?></b>
    <small><?= $nAtd ? 'cobranças pagas + ' . $nAtd . ' atendimento(s) pago(s) sem cobrança' : 'cobranças pagas em ' . h(['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'][(int)date('n')]) ?></small></a>
  <a class="kpi" id="kpi-precos" href="precos.php"><span>Preços atualizados em</span><b><?= $precosEm ? h(date('d/m/Y', strtotime($precosEm))) : '—' ?></b>
    <small>tabela vigente (versão <?= $versao ?>)</small></a>
</div>
<section class="cartao" id="hoje-amanha">
  <h2>Hoje e amanhã</h2>
  <?php if (!$proximos): ?><p class="vazio">Nenhum atendimento hoje nem amanhã. <a href="agenda.php">Ver agenda</a></p><?php else: ?>
  <ul class="lista-dia">
  <?php foreach ($proximos as $t): ?>
    <li><a class="evento evento--<?= h($t['status']) ?>" href="atendimentos.php?id=<?= (int)$t['id'] ?>">
      <b><?= substr($t['data_hora'], 0, 10) === $hoje ? 'Hoje' : 'Amanhã' ?> <?= h(substr($t['data_hora'], 11, 5)) ?> · <?= h($t['clinica_nome']) ?></b>
      <small><?= h($t['paciente_ref']) ?> · <?= (int)$t['n_itens'] ?> implante(s)<?= $t['n_outra_marca'] ? ' · componente de outra marca' : '' ?> · <?= h(ATD_STATUS[$t['status']] ?? $t['status']) ?></small></a></li>
  <?php endforeach; ?>
  </ul><?php endif; ?>
</section>
<section class="cartao">
  <h2>Últimos orçamentos</h2>
  <?php if (!$ultimos): ?><p class="vazio">Nenhum orçamento recebido ainda.</p><?php else: ?>
  <table class="tabela"><thead><tr><th>Número</th><th>Data</th><th>Clínica / dentista</th><th class="num">Valor</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($ultimos as $o): $d = json_decode($o['dados_json'], true); ?>
    <tr><td><a href="orcamentos.php?id=<?= (int)$o['id'] ?>"><?= h($o['numero']) ?></a></td>
      <td><?= h(date('d/m/Y H:i', strtotime($o['criado_em']))) ?></td>
      <td><?= h($d['clinica'] ?: $d['nome']) ?></td>
      <td class="num"><?= $o['pendente'] ? brl_painel((int)$o['subtotal_centavos']) . ' <small>+ a confirmar</small>' : brl_painel((int)$o['total_centavos']) ?></td>
      <td><span class="status"><?= h($o['status']) ?></span><?= ($d['origem'] ?? '') === 'convite' ? ' <span class="status status--convite">convite</span>' : '' ?></td></tr>
  <?php endforeach; ?>
  </tbody></table><?php endif; ?>
</section>
<?php painel_fim();
