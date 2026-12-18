<?php
/* Sistema → Diagnóstico da agenda (só o master): testa cada etapa da conexão com o Google Agenda.
   Antes ficava em disponibilidade.php?diagnostico=1, aberto a qualquer visitante. */
require __DIR__ . '/../app/painel.php';
require_once __DIR__ . '/../agenda-google.php';
$admin = exigir_master();
$r = ag_diagnostico();
painel_inicio('Diagnóstico da agenda', $admin);
?>
<h1>Diagnóstico da agenda</h1>
<p class="sub">Cada linha testa uma etapa da conexão com o Google Agenda (conta de serviço, login e leitura das agendas).</p>
<div class="tabela-wrap"><table class="tabela" id="agenda-diagnostico">
  <tbody>
  <?php foreach ($r as $etapa => $res): ?>
    <tr><th><?= h(str_replace('_', ' ', (string)$etapa)) ?></th><td><?= h((string)$res) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php painel_fim();
