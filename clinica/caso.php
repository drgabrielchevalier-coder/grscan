<?php
/* Portal: um caso — situação, linha do tempo, componentes, arquivos para baixar e envio ao laboratório */
require __DIR__ . '/../app/portal-layout.php';
require_once __DIR__ . '/../app/guias.php';
require_once __DIR__ . '/../app/visualizador.php';
$u = portal_exigir();
$a = portal_caso((int)($_GET['id'] ?? $_POST['id'] ?? 0), portal_clinica_id(), portal_dentista_id());
if (!$a) portal_404($u);
$id = (int)$a['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'laboratorio') {
    portal_csrf_verificar();
    [$msg, $tel] = portal_link_laboratorio($a, $u);
    if ($msg !== null) { header('Location: ' . 'https://wa.me/' . preg_replace('/\D/', '', $tel) . '?text=' . rawurlencode($msg), true, 303); exit; }
    $erro = $tel;
}
$itens = atendimento_itens($id);
$arquivos = arquivos_do_atendimento($id);
$comprovantes = guias_portal_do_caso($id, $u);
$tl = portal_linha_do_tempo($id);
if (!$tl) $tl = [['nome' => ATD_STATUS[$a['status']] ?? $a['status'], 'quando' => $a['atualizado_em'], 'nota' => '', 'status' => $a['status']]]; // casos antigos, sem histórico
$ultimo = $arquivos ? max(array_column($arquivos, 'apagar_em')) : null;
$fala = 'https://wa.me/' . GRSCAN_WHATSAPP . '?text=' . rawurlencode("Olá, GR Scan! Sou da {$a['clinica_nome']} e queria falar sobre o caso {$a['numero']}.");
$DIAS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
$t = strtotime($a['data_hora']);
$etapas = ['agendado' => 'Agendado', 'realizado' => 'Escaneado', 'arquivos_enviados' => 'Arquivos prontos', 'faturado' => 'Faturado', 'pago' => 'Pago'];
$ordem = array_keys(ATD_STATUS);
portal_inicio('Caso ' . $a['numero'], $u); ?>
<p class="voltar"><a href="casos.php">← Casos</a></p>
<div class="ola"><div><span class="ag-eyebrow">CASO #<?= h($a['numero']) ?></span><h1>Escaneamento<?= $a['paciente_ref'] !== '' ? ' · <em>' . h($a['paciente_ref']) . '</em>' : '' ?></h1>
  <p id="caso-quando"><?= ucfirst($DIAS[(int)date('w', $t)]) ?>, <?= date('d/m/Y', $t) ?> às <?= date('H:i', $t) ?><?= $a['dentista_nome'] ? ' · ' . h($a['dentista_nome']) : '' ?><?= $a['laboratorio_nome'] ? ' · ' . h($a['laboratorio_nome']) : '' ?></p></div>
  <div><?= portal_status($a['status']) ?></div></div>
<?= !empty($erro) ? aviso($erro) : '' ?>
<?= isset($_GET['pedido']) && $a['status'] === 'pre_agendado' ? aviso('Pedido enviado. A GR Scan confirma o horário em breve e você recebe o aviso aqui no portal.', 'ok') : '' ?>
<div class="grade"><div>
<section class="cartao" id="arquivos"><h2>Arquivos do <em>caso</em></h2>
<?php if (!$arquivos): ?>
  <p class="recentes-vazio"><?= in_array($a['status'], ['pre_agendado', 'agendado', 'confirmado'], true) ? 'Os arquivos aparecem aqui depois do escaneamento.' : ($a['status'] === 'cancelado' ? 'Caso cancelado.' : 'Ainda não há arquivos neste caso (ou já passaram 90 dias e foram apagados).') ?></p>
<?php else: ?>
  <div class="tabela-wrap"><table class="tabela" id="tabela-arquivos"><thead><tr><th>Arquivo</th><th>Tamanho</th><th></th></tr></thead><tbody>
  <?php foreach ($arquivos as $f): ?>
    <tr><td class="arq-nome"><?= h($f['nome']) ?></td><td><?= tamanho_legivel((int)$f['tamanho']) ?></td>
      <td class="num"><a class="btn btn--line btn--sm" href="baixar.php?id=<?= (int)$f['id'] ?>" download><?= portal_icone('baixar') ?> Baixar</a></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php if (ver_arquivos_3d($arquivos)): ?><p class="ver3d"><a class="btn btn--gold" id="ver-3d" href="ver.php?id=<?= $id ?>">Ver em 3D</a></p><?php endif; ?>
  <form method="post" class="acoes-caso"><?= portal_csrf_campo() ?><input type="hidden" name="id" value="<?= $id ?>">
    <button class="btn btn--line" name="acao" value="laboratorio" id="enviar-lab" formtarget="_blank"><?= portal_icone('enviar') ?> Enviar ao laboratório</button></form>
  <p class="dica">Disponível até <?= date('d/m/Y', strtotime((string)$ultimo)) ?>. "Enviar ao laboratório" abre o WhatsApp com um link de download que vale <?= LINK_DIAS ?> dias.</p>
<?php endif; ?>
</section>
<?php if ($comprovantes): ?>
<section class="cartao" id="comprovantes"><h2>Comprovantes</h2>
  <div class="tabela-wrap"><table class="tabela" id="tabela-comprovantes"><thead><tr><th>Comprovante</th><th>Gerado</th><th></th></tr></thead><tbody>
  <?php foreach ($comprovantes as $g): ?>
    <tr><td><?= h(GUIA_TIPOS[$g['tipo']]) ?> <small class="dica">nº <?= h(guia_numero_fmt((int)$g['id'])) ?></small></td><td><?= h(date('d/m/Y', strtotime($g['criado_em']))) ?></td>
      <td class="num"><a class="btn btn--line btn--sm" href="guia.php?id=<?= (int)$g['id'] ?>" target="_blank" rel="noopener" data-comprovante="<?= (int)$g['id'] ?>"><?= portal_icone('baixar') ?> PDF</a></td></tr>
  <?php endforeach; ?></tbody></table></div>
</section>
<?php endif; ?>
<section class="cartao" id="itens"><h2>Componentes</h2>
<?php if (!$itens): ?><p class="recentes-vazio">Sem implantes registrados neste caso.</p>
<?php else: ?><div class="tabela-wrap"><table class="tabela"><thead><tr><th>Dente</th><th>Implante</th><th>Scan body / TiBase</th></tr></thead><tbody>
  <?php foreach ($itens as $it): ?>
    <tr><td><?= h($it['dente'] ?: '—') ?></td><td><?= h(trim($it['marca_implante'] . ' ' . $it['conexao'] . ' ' . $it['plataforma']) ?: '—') ?></td>
      <td><?= h(implode(' · ', array_filter([$it['scan_body'], $it['tibase'] !== '' ? 'TiBase ' . $it['tibase'] : ''])) ?: '—') ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section></div>
<div><section class="cartao"><h2>Andamento</h2><ol class="tl" id="linha-do-tempo">
<?php foreach ($tl as $i => $e): ?>
  <li class="<?= $i === count($tl) - 1 && $a['status'] !== 'cancelado' ? 'atual' : 'ok' ?>"><?= h($e['nome']) ?><small><?= portal_quando($e['quando']) ?><?= $e['nota'] !== '' ? ' · ' . h($e['nota']) : '' ?></small></li>
<?php endforeach; ?>
<?php if ($a['status'] !== 'cancelado'): $pos = array_search($a['status'], $ordem, true);
  foreach ($etapas as $st => $nome) if (array_search($st, $ordem, true) > $pos): ?><li class="fut"><?= $nome ?></li><?php endif; endif; ?>
</ol></section>
<section class="cartao"><h2>Dúvidas?</h2><p class="dica">Fale com a GR Scan pelo WhatsApp: a mensagem já vai com o número do caso.</p>
  <a class="btn btn--line" id="falar-caso" href="<?= h($fala) ?>" target="_blank" rel="noopener"><?= portal_icone('wa') ?> Falar sobre este caso</a></section></div></div>
<?php portal_fim();
