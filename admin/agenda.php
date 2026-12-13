<?php
/* Agenda da semana (segunda a domingo). No celular vira lista por dia. */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/atendimentos.php';
$admin = exigir_admin();

$ref = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['semana'] ?? '') && strtotime($_GET['semana']) ? $_GET['semana'] : date('Y-m-d');
$seg = date('Y-m-d', strtotime('monday this week', strtotime($ref)));
$dom = date('Y-m-d', strtotime($seg . ' +6 days'));
$lista = agenda_listar($seg, $dom);
$porDia = [];
foreach ($lista as $t) $porDia[substr($t['data_hora'], 0, 10)][] = $t;
$DIAS = ['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'];
$MESES = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
$fmt = fn($d) => (int)date('d', strtotime($d)) . ' ' . $MESES[(int)date('m', strtotime($d))];
$hoje = date('Y-m-d');

painel_inicio('Agenda', $admin); ?>
<h1>Agenda <small class="dica">semana de <?= h($fmt($seg)) ?> a <?= h($fmt($dom)) ?></small></h1>
<p class="acoes">
  <a class="btn btn--line" href="agenda.php?semana=<?= date('Y-m-d', strtotime($seg . ' -7 days')) ?>" aria-label="Semana anterior">← anterior</a>
  <a class="btn btn--line" href="agenda.php">hoje</a>
  <a class="btn btn--line" href="agenda.php?semana=<?= date('Y-m-d', strtotime($seg . ' +7 days')) ?>" aria-label="Próxima semana">próxima →</a>
  <a class="btn btn--gold" href="atendimentos.php?novo=1">Novo atendimento</a>
</p>
<?php if (!$lista): ?><p class="vazio semana-vazia">Nenhum atendimento nesta semana.</p><?php endif; ?>
<div class="semana">
<?php for ($i = 0; $i < 7; $i++): $dia = date('Y-m-d', strtotime($seg . " +$i days")); $itens = $porDia[$dia] ?? []; ?>
  <section class="dia<?= $dia === $hoje ? ' dia--hoje' : '' ?><?= !$itens ? ' dia--vazio' : '' ?>" data-dia="<?= $dia ?>">
    <h2><span><?= $DIAS[$i] ?></span> <?= h($fmt($dia)) ?></h2>
    <?php if (!$itens): ?><p class="vazio">—</p><?php endif; ?>
    <?php foreach ($itens as $t): ?>
      <a class="evento evento--<?= h($t['status']) ?>" href="atendimentos.php?id=<?= (int)$t['id'] ?>">
        <b><?= h(substr($t['data_hora'], 11, 5)) ?></b> <?= h($t['clinica_nome']) ?>
        <small><?= h($t['paciente_ref']) ?> · <?= (int)$t['n_itens'] ?> impl.<?= $t['n_outra_marca'] ? ' · ⚠ marca' : '' ?></small>
        <span class="status status--<?= h($t['status']) ?>"><?= h(ATD_STATUS[$t['status']] ?? $t['status']) ?></span>
      </a>
    <?php endforeach; ?>
  </section>
<?php endfor; ?>
</div>
<?php painel_fim();
