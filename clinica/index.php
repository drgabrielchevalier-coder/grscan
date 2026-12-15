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
  <a class="card" id="card-andamento" href="casos.php?filtro=andamento"><span>Casos em andamento</span><b><?= $r['andamento'] ?></b><small><?= $r['aguardando'] ?> aguardando escaneamento</small></a>
  <a class="card" id="card-arquivos" href="casos.php?filtro=arquivos"><span>Arquivos prontos</span><b><?= $r['arquivos'] ?></b><small>nos últimos 30 dias</small></a>
<?php if (!$ehDentista): $a = $r['aberto']; ?>
  <div class="card<?= (int)$a['n'] ? ' card--alerta' : '' ?>" id="card-aberto"><span>Em aberto para pagar</span><b><?= brl_painel((int)$a['total']) ?></b>
    <small><?= (int)$a['n'] ? (int)$a['n'] . ((int)$a['n'] === 1 ? ' cobrança' : ' cobranças') . ($a['vence'] ? ' · vence ' . date('d/m', strtotime($a['vence'])) : '') : 'Nada em aberto' ?></small></div>
<?php endif; ?>
</div>
<div class="grade"><section class="cartao"><h2>Casos <em>recentes</em></h2>
<p class="mais-link mais-link--topo"><a href="casos.php">Ver todos →</a></p>
<?php if (!$r['recentes']): ?><p class="recentes-vazio" id="recentes-vazio">Ainda não há casos. Quando a GR Scan agendar um escaneamento, ele aparece aqui.</p>
<?php else: ?><div class="tabela-wrap"><table class="tabela" id="recentes"><thead><tr><th>Nº</th><th>Data</th><?= $ehDentista ? '' : '<th>Dentista</th>' ?><th>Paciente</th><th>Situação</th></tr></thead><tbody>
<?php foreach ($r['recentes'] as $c): ?>
  <tr><td><a href="caso.php?id=<?= (int)$c['id'] ?>">#<?= h($c['numero']) ?></a></td><td><?= date('d/m H:i', strtotime($c['data_hora'])) ?></td><?= $ehDentista ? '' : '<td>' . h($c['dentista_nome'] ?: '—') . '</td>' ?><td><?= h($c['paciente_ref'] ?: '—') ?></td><td><?= portal_status($c['status']) ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<section class="cartao"><h2>Novidades <em>para você</em></h2>
<?php $nov = portal_novidades($u, 5); if (!$nov): ?><p class="recentes-vazio">Nenhuma novidade por enquanto. Avisamos aqui quando um caso mudar de situação.</p>
<?php else: ?><ul class="nov" id="inicio-novidades"><?php foreach ($nov as $n): ?><li><span><?= $n['link'] !== '' ? '<a href="' . h($n['link']) . '">' . h($n['texto']) . '</a>' : h($n['texto']) ?></span><small><?= portal_quando($n['criado_em']) ?></small></li><?php endforeach; ?></ul>
<p class="mais-link"><a href="novidades.php">Ver todas as novidades →</a></p><?php endif; ?>
</section></div>
<?php portal_fim();
