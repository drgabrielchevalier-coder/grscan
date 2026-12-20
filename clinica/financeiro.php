<?php
/* Portal: financeiro da clínica (Responsável e Secretaria) — em aberto com Pagar e Pix, pagas com a nota fiscal,
   extrato do mês e CSV. Tudo filtrado pela clínica de quem entrou. */
require __DIR__ . '/../app/portal-layout.php';
require_once __DIR__ . '/../app/asaas.php';
require_once __DIR__ . '/../app/guias.php';
$u = portal_exigir('responsavel', 'secretaria');
$cid = portal_clinica_id();
$mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)($_GET['mes'] ?? '')) ? (string)$_GET['mes'] : date('Y-m');
$extrato = portal_extrato($cid, $mes);
if (isset($_GET['csv'])) {
    portal_auditar($u, 'portal_extrato_csv', ['mes' => $mes]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="gr-scan-extrato-' . $mes . '.csv"');
    echo portal_extrato_csv($extrato);
    exit;
}
$pix = null; $pixDe = null;
if (isset($_GET['pix'])) {
    $pixDe = portal_cobranca((int)$_GET['pix'], $cid);
    if (!$pixDe) portal_404($u);
    $pix = in_array($pixDe['status'], ASAAS_ABERTOS, true) ? cobranca_pix($pixDe) : null;
}
$abertas = portal_cobrancas_abertas($cid);
$extratosPdf = guias_portal_extratos($u);
$totalAberto = array_sum(array_map(fn($c) => (int)$c['valor_centavos'], $abertas));
$res = portal_financeiro_resumo($cid, $mes);
$cli = clinica_por_id($cid);
$falta = clinica_pendencias_nf($cli);
$MESES = ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
$nomeMes = fn(string $m) => $MESES[(int)substr($m, 5, 2)] . '/' . substr($m, 0, 4);
$FORMA = ['PIX' => 'Pix', 'BOLETO' => 'Boleto', 'CREDIT_CARD' => 'Cartão', 'UNDEFINED' => '—'];
$hoje = date('Y-m-d');
portal_inicio('Financeiro', $u); ?>
<div class="ola"><div><span class="ag-eyebrow">FINANCEIRO</span><h1>Pagamentos e <em>notas fiscais</em></h1><p>Pague por Pix, boleto ou cartão e baixe a nota fiscal de cada pagamento.</p></div></div>
<?php if ($falta): ?><div class="aviso aviso--alerta faixa-nf" id="faixa-nf"><span><b>Dados para a nota fiscal:</b> falta <?= h(implode(', ', $falta)) ?>.</span>
  <a class="btn btn--line btn--sm" href="https://wa.me/<?= GRSCAN_WHATSAPP ?>?text=<?= rawurlencode('Olá, GR Scan! Quero completar os dados da ' . $cli['nome'] . ' para a nota fiscal.') ?>" target="_blank" rel="noopener">Completar com a GR Scan</a></div><?php endif; ?>
<div class="cards" id="fin-cards">
  <div class="card<?= $abertas ? ' card--alerta' : '' ?>" id="fin-aberto"><span>Em aberto</span><b><?= brl_painel($totalAberto) ?></b><small><?= $abertas ? count($abertas) . (count($abertas) === 1 ? ' cobrança' : ' cobranças') : 'Nada em aberto' ?></small></div>
  <div class="card" id="fin-pago"><span>Pago em <?= h(mb_strtolower($MESES[(int)substr($mes, 5, 2)])) ?></span><b><?= brl_painel($res['pago']) ?></b><small><?= $res['pagas'] ?> <?= $res['pagas'] === 1 ? 'pagamento' : 'pagamentos' ?></small></div>
  <div class="card" id="fin-casos"><span>Casos no mês</span><b><?= $res['casos'] ?></b><small><?= $res['sem_cobranca'] ? $res['sem_cobranca'] . ' ainda sem cobrança' : 'todos com cobrança ou a realizar' ?></small></div>
</div>
<?php if ($pixDe): ?>
<section class="cartao pix" id="pix"><h2>Pix · <em><?= h(portal_cobranca_nome($pixDe)) ?></em></h2>
<?php if ($pix): ?>
  <div class="pix-grade"><?php if ($pix['imagem'] !== ''): ?><img src="data:image/png;base64,<?= h($pix['imagem']) ?>" alt="QR Code Pix" width="180" height="180"><?php endif; ?>
  <div><p class="dica">Valor: <b><?= brl_painel((int)$pixDe['valor_centavos']) ?></b> · vence <?= date('d/m/Y', strtotime($pixDe['vencimento'])) ?>. Aponte a câmera do app do banco para o QR Code, ou copie o código:</p>
  <textarea id="pix-codigo" class="pix-codigo" readonly rows="3"><?= h($pix['copia_cola']) ?></textarea>
  <button type="button" class="btn btn--gold" id="pix-copiar" data-copiar="pix-codigo">Copiar código Pix</button> <a class="btn btn--line" href="financeiro.php?mes=<?= h($mes) ?>">Fechar</a></div></div>
<?php else: ?>
  <p class="dica" id="pix-indisponivel">O Pix desta cobrança não está disponível agora. Use o botão <b>Pagar</b> (abre a página do Asaas com Pix, boleto e cartão).</p>
<?php endif; ?>
</section>
<?php endif; ?>
<section class="cartao" id="abertas"><h2>Em <em>aberto</em></h2>
<?php if (!$abertas): ?><p class="recentes-vazio">Nenhuma cobrança em aberto. Tudo em dia!</p>
<?php else: ?><div class="tabela-wrap"><table class="tabela" id="tabela-abertas"><thead><tr><th>Caso</th><th>Vencimento</th><th class="num">Valor</th><th></th></tr></thead><tbody>
<?php foreach ($abertas as $c): $venceu = $c['vencimento'] < $hoje; ?>
  <tr><td><?= h(portal_cobranca_nome($c)) ?></td><td><?= date('d/m/Y', strtotime($c['vencimento'])) ?><?= $venceu ? ' <span class="status status--cancelado">vencida</span>' : '' ?></td>
    <td class="num"><b><?= brl_painel((int)$c['valor_centavos']) ?></b></td>
    <td><div class="acoes-pessoa"><?php if ($c['link'] !== ''): ?><a class="btn btn--gold btn--sm" href="<?= h($c['link']) ?>" target="_blank" rel="noopener">Pagar</a><?php endif; ?>
      <?php if ($c['asaas_id'] && $c['forma'] !== 'CREDIT_CARD'): ?><a class="btn btn--line btn--sm" href="financeiro.php?mes=<?= h($mes) ?>&amp;pix=<?= (int)$c['id'] ?>#pix">Pix</a><?php endif; ?></div></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<section class="cartao" id="extrato"><div class="extrato-topo"><h2>Extrato de <em><?= h($nomeMes($mes)) ?></em></h2>
  <div class="ag-vistas" id="meses"><?php for ($i = 0; $i < 4; $i++): $m = date('Y-m', strtotime(date('Y-m-01') . " -$i months")); ?><a href="financeiro.php?mes=<?= $m ?>"<?= $m === $mes ? ' class="ativo"' : '' ?>><?= h(mb_substr($MESES[(int)substr($m, 5, 2)], 0, 3)) ?></a><?php endfor; ?>
  <a href="financeiro.php?mes=<?= h($mes) ?>&amp;csv=1" id="csv">CSV</a></div></div>
<?php if (!$extrato): ?><p class="recentes-vazio" id="extrato-vazio">Nada neste mês.</p>
<?php else: ?><div class="tabela-wrap"><table class="tabela" id="tabela-extrato"><thead><tr><th>Caso</th><th>Vencimento</th><th>Pago em</th><th>Forma</th><th class="num">Valor</th><th>Situação</th><th>Nota fiscal</th></tr></thead><tbody>
<?php foreach ($extrato as $c): [$nf, $nfLink] = portal_nf($c); $pago = in_array($c['status'], ASAAS_PAGOS, true); ?>
  <tr><td><?= h(portal_cobranca_nome($c)) ?></td><td><?= date('d/m', strtotime($c['vencimento'])) ?></td><td><?= $c['pago_em'] ? date('d/m', strtotime($c['pago_em'])) : '—' ?></td>
    <td><?= $pago ? h($FORMA[$c['forma']] ?? $c['forma']) : '—' ?></td><td class="num"><?= brl_painel((int)$c['valor_centavos']) ?></td>
    <td><span class="status status--<?= $pago ? 'ok' : ($c['status'] === 'OVERDUE' ? 'cancelado' : 'convite') ?>"><?= h(ASAAS_STATUS[$c['status']] ?? $c['status']) ?></span></td>
    <td><?= $nfLink ? '<a class="btn btn--line btn--sm" href="' . h($nfLink) . '" target="_blank" rel="noopener">' . portal_icone('baixar') . h($nf) . '</a>' : '<span class="dica">' . h($nf) . '</span>' ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php if ($extratosPdf): ?>
<section class="cartao" id="extratos"><h2>Extratos <em>em PDF</em></h2>
  <div class="tabela-wrap"><table class="tabela" id="tabela-extratos-pdf"><thead><tr><th>Período</th><th>Dentista</th><th>Enviado</th><th></th></tr></thead><tbody>
  <?php foreach ($extratosPdf as $g): $dd = json_decode($g['dados_json'], true) ?: []; ?>
    <tr><td><?= h($dd['periodo'] ?? '') ?></td><td><?= h($dd['dentista'] ?? '') ?></td><td><?= h(date('d/m/Y', strtotime($g['enviada_em']))) ?></td>
      <td class="num"><a class="btn btn--line btn--sm" href="guia.php?id=<?= (int)$g['id'] ?>" target="_blank" rel="noopener" data-extrato-pdf="<?= (int)$g['id'] ?>"><?= portal_icone('baixar') ?> PDF</a></td></tr>
  <?php endforeach; ?></tbody></table></div>
</section>
<?php endif; ?>
<?php portal_fim();
