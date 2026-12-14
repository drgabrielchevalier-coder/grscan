<?php
/* Portal das clínicas: início (resumo da clínica; no papel Dentista, só os casos dele) */
require __DIR__ . '/../app/portal-layout.php';
cabecalhos_painel();
$u = portal_exigir();
$r = portal_resumo(portal_clinica_id(), portal_dentista_id());
$DIAS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
$primeiro = portal_primeiro_nome($u['nome']);
$ehDentista = $u['papel'] === 'dentista';
portal_inicio('Início', $u); ?>
<div class="ola"><div><span class="ag-eyebrow">PORTAL DA CLÍNICA</span><h1>Olá, <em><?= h($primeiro) ?></em></h1>
  <p><?= $ehDentista ? 'Os seus casos com a GR Scan, num lugar só.' : 'Tudo o que a ' . h($u['clinica_nome']) . ' tem com a GR Scan, num lugar só.' ?></p></div>
  <a class="btn btn--gold" href="https://wa.me/5521992114630" target="_blank" rel="noopener">+ Pedir escaneamento</a></div>
<?= isset($_GET['bemvindo']) ? aviso('Senha salva. Da próxima vez, entre com o seu e-mail e esta senha — ou com um código no WhatsApp.', 'ok') : '' ?>
<div class="cards" id="cards">
<?php $p = $r['prox']; $t = $p ? strtotime($p['data_hora']) : 0; ?>
  <div class="card" id="card-proximo"><span>Próximo escaneamento</span>
    <?php if ($p): ?><b><?= date('d/m', $t) ?> <i><?= $DIAS[(int)date('w', $t)] ?> · <?= date('H:i', $t) ?></i></b>
      <small><?= h($p['dentista_nome'] ?: 'Dentista a definir') ?><?= $p['paciente_ref'] !== '' ? ' · paciente ' . h($p['paciente_ref']) : '' ?></small>
    <?php else: ?><b>—</b><small>Nenhum horário marcado</small><?php endif; ?></div>
  <div class="card" id="card-andamento"><span>Casos em andamento</span><b><?= $r['andamento'] ?></b><small><?= $r['aguardando'] ?> aguardando escaneamento</small></div>
  <div class="card" id="card-arquivos"><span>Arquivos prontos</span><b><?= $r['arquivos'] ?></b><small>nos últimos 30 dias</small></div>
<?php if (!$ehDentista): $a = $r['aberto']; ?>
  <div class="card<?= (int)$a['n'] ? ' card--alerta' : '' ?>" id="card-aberto"><span>Em aberto para pagar</span><b><?= brl_painel((int)$a['total']) ?></b>
    <small><?= (int)$a['n'] ? (int)$a['n'] . ((int)$a['n'] === 1 ? ' cobrança' : ' cobranças') . ($a['vence'] ? ' · vence ' . date('d/m', strtotime($a['vence'])) : '') : 'Nada em aberto' ?></small></div>
<?php endif; ?>
</div>
<div class="grade"><section class="cartao"><h2>Casos <em>recentes</em></h2>
<?php if (!$r['recentes']): ?><p class="recentes-vazio" id="recentes-vazio">Ainda não há casos. Quando a GR Scan agendar um escaneamento, ele aparece aqui.</p>
<?php else: ?><div class="tabela-wrap"><table class="tabela" id="recentes"><thead><tr><th>Nº</th><th>Data</th><?= $ehDentista ? '' : '<th>Dentista</th>' ?><th>Paciente</th><th>Situação</th></tr></thead><tbody>
<?php foreach ($r['recentes'] as $c): ?>
  <tr><td>#<?= h($c['numero']) ?></td><td><?= date('d/m H:i', strtotime($c['data_hora'])) ?></td><?= $ehDentista ? '' : '<td>' . h($c['dentista_nome'] ?: '—') . '</td>' ?><td><?= h($c['paciente_ref'] ?: '—') ?></td><td><?= portal_status($c['status']) ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<section class="cartao"><h2>Chegando <em>em breve</em></h2><ul class="nov">
  <li><span>Casos com os <b>arquivos para baixar</b></span><small>próxima versão</small></li>
  <li><span><b>Pedir escaneamento</b> pelo portal, com a agenda da GR Scan</span><small>em breve</small></li>
  <?php if (!$ehDentista): ?><li><span><b>Financeiro</b>: boletos, Pix e notas fiscais</span><small>em breve</small></li><?php endif; ?>
</ul></section></div>
<?php portal_fim();
