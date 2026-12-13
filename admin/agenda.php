<?php
/* Agenda no modelo do Prótea: resumo, filtros, barra (← Hoje →, Dia/Semana/Mês), legenda e quadro.
   Parâmetros: vista=dia|semana|mes, data=AAAA-MM-DD (semana= continua valendo), status, clinica. */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/atendimentos.php';
$admin = exigir_admin();

$re = '/^\d{4}-\d{2}-\d{2}$/';
$ref = $_GET['data'] ?? $_GET['semana'] ?? '';
$ref = preg_match($re, $ref) && strtotime($ref) ? $ref : date('Y-m-d');
$vista = in_array($_GET['vista'] ?? '', ['dia', 'semana', 'mes'], true) ? $_GET['vista'] : 'semana';
$status = isset(ATD_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '';
$cli = (int)($_GET['clinica'] ?? 0);
$hoje = date('Y-m-d');

if ($vista === 'dia') { $ini = $fim = $ref; $ant = date('Y-m-d', strtotime("$ref -1 day")); $prox = date('Y-m-d', strtotime("$ref +1 day")); }
elseif ($vista === 'mes') {
    $ini = date('Y-m-01', strtotime($ref)); $fim = date('Y-m-t', strtotime($ref));
    $ant = date('Y-m-01', strtotime("$ini -1 month")); $prox = date('Y-m-01', strtotime("$ini +1 month"));
} else {
    $ini = date('Y-m-d', strtotime('monday this week', strtotime($ref))); $fim = date('Y-m-d', strtotime("$ini +6 days"));
    $ant = date('Y-m-d', strtotime("$ini -7 days")); $prox = date('Y-m-d', strtotime("$ini +7 days"));
}
$lista = agenda_listar($ini, $fim, $status, $cli);
$porDia = [];
foreach ($lista as $t) $porDia[substr($t['data_hora'], 0, 10)][] = $t;

// Resumo do período (sem os cancelados no valor)
$validos = array_filter($lista, fn($t) => $t['status'] !== 'cancelado');
$nConf = count(array_filter($lista, fn($t) => $t['status'] === 'confirmado'));
$nAConf = count(array_filter($lista, fn($t) => $t['status'] === 'agendado'));
$valor = array_sum(array_map(fn($t) => (int)$t['valor_centavos'], $validos));

$DIAS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
$MESES = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$curto = fn($d) => (int)date('d', strtotime($d)) . ' ' . mb_substr($MESES[(int)date('m', strtotime($d))], 0, 3);
$rotulo = $vista === 'dia' ? ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'][(int)date('w', strtotime($ref))] . ', ' . (int)date('d', strtotime($ref)) . ' de ' . $MESES[(int)date('m', strtotime($ref))] . ' de ' . date('Y', strtotime($ref))
    : ($vista === 'mes' ? ucfirst($MESES[(int)date('m', strtotime($ini))]) . ' de ' . date('Y', strtotime($ini))
    : $curto($ini) . ' – ' . $curto($fim) . ' ' . date('Y', strtotime($fim)));

/* Link mantendo os filtros */
$url = function (array $mudar = []) use ($vista, $ref, $status, $cli): string {
    $q = array_filter(array_merge(['vista' => $vista, 'data' => $ref, 'status' => $status, 'clinica' => $cli ?: ''], $mudar), fn($v) => $v !== '' && $v !== null);
    return 'agenda.php?' . http_build_query($q);
};
$selo = fn(string $s) => '<span class="ag-status ag-st--' . h($s) . '">' . h(ATD_STATUS[$s] ?? $s) . '</span>';
$cartao = function (array $t, bool $compacto) use ($selo): string {
    $hora = substr($t['data_hora'], 11, 5);
    $impl = (int)$t['n_itens'];
    $linha = h($t['paciente_ref']) . ($impl ? ' · ' . $impl . ' implante' . ($impl > 1 ? 's' : '') : '') . ($t['dentista_nome'] ? ' · ' . h($t['dentista_nome']) : '');
    return '<a class="ag-card ag-st--' . h($t['status']) . ($compacto ? ' ag-card--compacto' : '') . '" href="atendimentos.php?id=' . (int)$t['id'] . '">'
        . '<span class="ag-card-hora"><strong>' . h($hora) . '</strong></span>'
        . '<span class="ag-card-main"><strong>' . h($t['clinica_nome']) . '</strong><small>' . $linha . '</small>'
        . ((int)$t['n_outra_marca'] ? '<em class="ag-marca">componente de outra marca</em>' : '') . '</span>'
        . '<span class="ag-card-meta">' . $selo($t['status']) . ($t['valor_centavos'] !== null && !$compacto ? '<small>' . brl_painel((int)$t['valor_centavos']) . '</small>' : '') . '</span></a>';
};

painel_inicio('Agenda', $admin); ?>
<div class="ag-cabecalho">
  <div><span class="ag-eyebrow">OPERAÇÃO</span><h1>Agenda</h1><p class="dica">Atendimentos de escaneamento por dia, semana ou mês.</p></div>
  <a class="btn btn--gold" href="atendimentos.php?novo=1">+ Novo atendimento</a>
</div>

<div class="ag-resumo">
  <div><strong><?= count($lista) ?></strong><span>atendimento(s) no período</span></div>
  <div><strong><?= $nConf ?></strong><span>confirmado(s)</span></div>
  <div><strong><?= $nAConf ?></strong><span>a confirmar</span></div>
  <div><strong><?= brl_painel($valor) ?></strong><span>previsto (sem cancelados)</span></div>
</div>

<form class="ag-filtros" method="get">
  <input type="hidden" name="vista" value="<?= h($vista) ?>"><input type="hidden" name="data" value="<?= h($ref) ?>">
  <label class="ag-filtro"><span>Status</span><select name="status" class="auto-enviar"><option value="">Todos</option><?php foreach (ATD_STATUS as $k => $n): ?><option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
  <label class="ag-filtro"><span>Clínica</span><select name="clinica" class="auto-enviar"><option value="">Todas</option><?php foreach (clinicas_listar('', true) as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $cli === (int)$c['id'] ? ' selected' : '' ?>><?= h($c['nome']) ?></option><?php endforeach; ?></select></label>
  <button type="submit" class="btn btn--line btn--sm ag-filtrar">Filtrar</button>
  <?php if ($status || $cli): ?><a class="btn btn--line btn--sm" href="agenda.php?<?= h(http_build_query(['vista' => $vista, 'data' => $ref])) ?>">Limpar (<?= ($status ? 1 : 0) + ($cli ? 1 : 0) ?>)</a><?php endif; ?>
</form>

<div class="ag-barra">
  <div class="ag-nav">
    <a class="ag-seta" href="<?= h($url(['data' => $ant])) ?>" aria-label="Anterior">←</a>
    <a class="btn btn--line btn--sm" href="<?= h($url(['data' => $hoje])) ?>">Hoje</a>
    <strong class="ag-rotulo"><?= h($rotulo) ?></strong>
    <a class="ag-seta" href="<?= h($url(['data' => $prox])) ?>" aria-label="Próximo">→</a>
  </div>
  <nav class="ag-vistas" aria-label="Visão">
    <?php foreach (['dia' => 'Dia', 'semana' => 'Semana', 'mes' => 'Mês'] as $k => $n): ?>
      <a href="<?= h($url(['vista' => $k])) ?>"<?= $vista === $k ? ' class="ativo" aria-current="page"' : '' ?>><?= $n ?></a>
    <?php endforeach; ?>
  </nav>
</div>
<div class="ag-legenda" aria-label="Legenda dos status">
  <span class="ag-legenda-titulo">Legenda</span>
  <?php foreach (ATD_STATUS as $k => $n) echo $selo($k); ?>
  <span class="ag-legenda-item"><em class="ag-marca">componente de outra marca</em></span>
</div>

<?php if ($vista === 'semana'): ?>
<div class="ag-semana">
<?php for ($i = 0; $i < 7; $i++): $dia = date('Y-m-d', strtotime("$ini +$i days")); $itens = $porDia[$dia] ?? []; ?>
  <section class="ag-col<?= $dia === $hoje ? ' hoje' : '' ?><?= !$itens ? ' vazio' : '' ?>" data-dia="<?= $dia ?>">
    <header><strong><?= $DIAS[(int)date('w', strtotime($dia))] ?></strong><span><?= (int)date('d', strtotime($dia)) ?></span><?php if ($itens): ?><em><?= count($itens) ?></em><?php endif; ?></header>
    <div class="ag-col-lista">
      <?php foreach ($itens as $t) echo $cartao($t, true); ?>
      <a class="ag-livre" href="atendimentos.php?novo=1&amp;data=<?= $dia ?>T09:00" aria-label="Novo atendimento em <?= h($curto($dia)) ?>">+ agendar</a>
    </div>
  </section>
<?php endfor; ?>
</div>

<?php elseif ($vista === 'dia'): $itens = $porDia[$ref] ?? []; $porHora = [];
  foreach ($itens as $t) $porHora[max(7, min(20, (int)substr($t['data_hora'], 11, 2)))][] = $t; ?>
<div class="ag-dia">
  <p class="ag-dia-resumo"><strong><?= count($itens) ?></strong> atendimento(s) · <?= h($rotulo) ?></p>
  <div class="ag-slots">
  <?php for ($hr = 7; $hr <= 20; $hr++): $lst = $porHora[$hr] ?? []; ?>
    <div class="ag-slot<?= $lst ? ' com-itens' : '' ?>"><div class="ag-slot-hora"><?= sprintf('%02d:00', $hr) ?></div><div class="ag-slot-corpo">
      <?php if ($lst) { foreach ($lst as $t) echo $cartao($t, false); } else { ?><a class="ag-slot-vazio" href="atendimentos.php?novo=1&amp;data=<?= h($ref) ?>T<?= sprintf('%02d', $hr) ?>:00">+ Horário livre</a><?php } ?>
    </div></div>
  <?php endfor; ?>
  </div>
</div>

<?php else: $primeiro = (int)date('N', strtotime($ini)); $dias = (int)date('t', strtotime($ini)); ?>
<div class="ag-mes">
  <div class="ag-mes-dias"><?php foreach (['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'] as $d) echo "<span>$d</span>"; ?></div>
  <div class="ag-mes-grade">
    <?php for ($i = 1; $i < $primeiro; $i++) echo '<div class="ag-mes-cel vazia"></div>'; ?>
    <?php for ($d = 1; $d <= $dias; $d++): $dia = date('Y-m-', strtotime($ini)) . sprintf('%02d', $d); $itens = $porDia[$dia] ?? []; ?>
      <div class="ag-mes-cel<?= $dia === $hoje ? ' hoje' : '' ?>" data-dia="<?= $dia ?>">
        <a class="ag-mes-num" href="<?= h($url(['vista' => 'dia', 'data' => $dia])) ?>"><?= $d ?></a>
        <?php foreach (array_slice($itens, 0, 3) as $t): ?>
          <a class="ag-pilula ag-st--<?= h($t['status']) ?>" href="atendimentos.php?id=<?= (int)$t['id'] ?>"><?= h(substr($t['data_hora'], 11, 5)) ?> <?= h($t['clinica_nome']) ?></a>
        <?php endforeach; ?>
        <?php if (count($itens) > 3): ?><a class="ag-mais" href="<?= h($url(['vista' => 'dia', 'data' => $dia])) ?>">+<?= count($itens) - 3 ?> mais</a><?php endif; ?>
      </div>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>
<?php painel_fim();
