<?php
/* Portal: lista de casos (no papel Dentista, só os dele), com busca, filtros e páginas */
require __DIR__ . '/../app/portal-layout.php';
$u = portal_exigir();
$ehDentista = $u['papel'] === 'dentista';
$f = ['filtro' => isset(PORTAL_FILTROS[$_GET['filtro'] ?? '']) ? (string)($_GET['filtro'] ?? '') : '', 'busca' => mb_substr(trim((string)($_GET['busca'] ?? '')), 0, 40),
      'dentista' => $ehDentista ? 0 : (int)($_GET['dentista'] ?? 0), 'pagina' => max(1, (int)($_GET['pagina'] ?? 1))];
[$casos, $total] = portal_casos(portal_clinica_id(), portal_dentista_id(), $f);
$paginas = max(1, (int)ceil($total / 30));
$url = fn(array $m) => 'casos.php?' . http_build_query(array_filter($m + $f, fn($v) => $v !== '' && $v !== 0 && $v !== 1));
$dentistas = $ehDentista ? [] : dentistas_da_clinica(portal_clinica_id());
portal_inicio('Casos', $u); ?>
<div class="ola"><div><span class="ag-eyebrow">CASOS</span><h1><?= $ehDentista ? 'Os seus <em>casos</em>' : 'Casos da <em>clínica</em>' ?></h1>
  <p>Cada escaneamento com a situação, os componentes e os arquivos para baixar.</p></div></div>
<div class="ag-vistas" id="filtros"><?php foreach (PORTAL_FILTROS as $k => [$nome]): ?><a href="<?= h($url(['filtro' => $k, 'pagina' => 1])) ?>"<?= $f['filtro'] === $k ? ' class="ativo" aria-current="true"' : '' ?>><?= $nome ?></a><?php endforeach; ?></div>
<form method="get" class="filtros casos-busca" id="form-busca">
  <?php if ($f['filtro'] !== ''): ?><input type="hidden" name="filtro" value="<?= h($f['filtro']) ?>"><?php endif; ?>
  <label>Buscar<input name="busca" id="busca" value="<?= h($f['busca']) ?>" placeholder="nº do caso ou paciente (iniciais)"></label>
  <?php if ($dentistas): ?><label>Dentista<select name="dentista" id="filtro-dentista"><option value="">Todos</option><?php foreach ($dentistas as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $f['dentista'] === (int)$d['id'] ? ' selected' : '' ?>><?= h($d['nome']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <button class="btn btn--line">Buscar</button>
</form>
<section class="cartao">
<?php if (!$casos): ?>
  <div class="vazio" id="casos-vazio"><p><?= $f['busca'] !== '' || $f['filtro'] !== '' || $f['dentista'] ? 'Nenhum caso encontrado com esses filtros.' : 'Ainda não há casos. Quando a GR Scan agendar um escaneamento, ele aparece aqui.' ?></p></div>
<?php else: ?>
  <div class="tabela-wrap"><table class="tabela" id="casos"><thead><tr><th>Nº</th><th>Data</th><?= $ehDentista ? '' : '<th>Dentista</th>' ?><th>Paciente</th><th>Arquivos</th><th>Situação</th></tr></thead><tbody>
  <?php foreach ($casos as $c): ?>
    <tr><td><a href="caso.php?id=<?= (int)$c['id'] ?>">#<?= h($c['numero']) ?></a></td><td><?= date('d/m/Y H:i', strtotime($c['data_hora'])) ?></td>
      <?= $ehDentista ? '' : '<td>' . h($c['dentista_nome'] ?: '—') . '</td>' ?><td><?= h($c['paciente_ref'] ?: '—') ?></td>
      <td><?= (int)$c['n_arquivos'] ? (int)$c['n_arquivos'] . ((int)$c['n_arquivos'] === 1 ? ' arquivo' : ' arquivos') : '—' ?></td><td><?= portal_status($c['status']) ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <p class="dica"><?= $total ?> <?= $total === 1 ? 'caso' : 'casos' ?><?php if ($paginas > 1): ?> · página <?= $f['pagina'] ?> de <?= $paginas ?>
    <?php if ($f['pagina'] > 1): ?> · <a href="<?= h($url(['pagina' => $f['pagina'] - 1])) ?>">← anteriores</a><?php endif; ?>
    <?php if ($f['pagina'] < $paginas): ?> · <a href="<?= h($url(['pagina' => $f['pagina'] + 1])) ?>" id="casos-mais">mais →</a><?php endif; ?><?php endif; ?></p>
<?php endif; ?>
</section>
<?php portal_fim();
