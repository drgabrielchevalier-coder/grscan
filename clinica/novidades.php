<?php
/* Portal: novidades (sininho). Abrir a página marca tudo como visto. */
require __DIR__ . '/../app/portal-layout.php';
$u = portal_exigir();
$lista = portal_novidades($u, 100);
$antes = (string)$u['visto_ate'];
portal_novidades_vistas($u);
$u["visto_ate"] = agora(); // o sininho desta página já aparece zerado
portal_inicio('Novidades', $u); ?>
<div class="ola"><div><span class="ag-eyebrow">NOVIDADES</span><h1>O que <em>mudou</em></h1><p>Agendamentos, arquivos prontos<?= $u['papel'] === 'dentista' ? '' : ', cobranças e notas fiscais' ?>.</p></div></div>
<section class="cartao">
<?php if (!$lista): ?><p class="recentes-vazio" id="novidades-vazio">Nenhuma novidade por enquanto.</p>
<?php else: ?><ul class="nov nov--lista" id="novidades">
<?php foreach ($lista as $n): ?>
  <li class="<?= $n['criado_em'] > $antes ? 'nova' : '' ?>"><span><?= $n['link'] !== '' ? '<a href="' . h($n['link']) . '">' . h($n['texto']) . '</a>' : h($n['texto']) ?></span><small><?= portal_quando($n['criado_em']) ?></small></li>
<?php endforeach; ?></ul><?php endif; ?>
</section>
<?php portal_fim();
