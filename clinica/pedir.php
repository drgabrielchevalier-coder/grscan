<?php
/* Portal: pedir escaneamento em 3 passos — 1) quando (horário livre ou dia e período), 2) o quê, 3) confirmar com o valor estimado.
   O pedido vira um atendimento "pré-agendado"; a GR Scan confirma (ou recusa) no painel e a clínica recebe a novidade. */
require __DIR__ . '/../app/portal-layout.php';
$u = portal_exigir();
$cid = portal_clinica_id();
$ehDentista = $u['papel'] === 'dentista';
$cli = clinica_por_id($cid);
$DIAS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
$quandoTexto = function (array $d) use ($DIAS): string {
    if (($d['quando'] ?? '') !== '') { $t = strtotime($d['quando']); return ucfirst($DIAS[(int)date('w', $t)]) . ', ' . date('d/m', $t) . ' às ' . date('H:i', $t); }
    if (($d['dia'] ?? '') !== '' && isset(PORTAL_PERIODOS[$d['periodo'] ?? ''])) { $t = strtotime($d['dia']); return ucfirst($DIAS[(int)date('w', $t)]) . ', ' . date('d/m', $t) . ' · ' . mb_strtolower(PORTAL_PERIODOS[$d['periodo']][0]); }
    return '';
};
$CAMPOS = ['quando', 'dia', 'periodo', 'dentista_id', 'paciente', 'procedimento', 'implantes', 'laboratorio_id', 'obs'];
$d = [];
foreach ($CAMPOS as $k) $d[$k] = trim((string)($_POST[$k] ?? $_GET[$k] ?? ''));
$passo = 1; $erros = [];
$acao = (string)($_POST['acao'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    portal_csrf_verificar();
    if ($acao === 'enviar') {
        [$id, $erros] = portal_pedido_criar($d, $u);
        if ($id) { header('Location: caso.php?id=' . $id . '&pedido=1', true, 303); exit; }
        $passo = 2;
    } elseif ($acao === 'revisar') {
        [$p, $erros] = portal_pedido_validar($d, $cid, $ehDentista ? (int)$u['dentista_id'] : null);
        $passo = $erros ? 2 : 3;
    } else $passo = 2;
} elseif ($d['quando'] !== '' || ($d['dia'] !== '' && $d['periodo'] !== '')) $passo = 2;
if ($passo === 2 && $d['quando'] === '' && ($d['dia'] === '' || $d['periodo'] === '')) $passo = 1;
$escondidos = function (array $d, array $so) { $o = ''; foreach ($so as $k) if ($d[$k] !== '') $o .= '<input type="hidden" name="' . $k . '" value="' . h($d[$k]) . '">'; return $o; };
$procs = portal_procedimentos();
portal_inicio('Pedir escaneamento', $u); ?>
<div class="ola"><div><span class="ag-eyebrow">PEDIR ESCANEAMENTO</span>
<?php if ($passo === 1): ?><h1>Quando fica <em>bom</em> para vocês?</h1><p>Horários livres na agenda da GR Scan<?= $cli['endereco'] !== '' ? ', já contando o deslocamento até a clínica (' . h($cli['endereco']) . ')' : '' ?>.</p>
<?php elseif ($passo === 2): ?><h1>O que vamos <em>escanear</em>?</h1><p id="pedir-quando"><?= h($quandoTexto($d)) ?> · <a href="pedir.php">trocar</a></p>
<?php else: ?><h1>Confira o <em>pedido</em></h1><p id="pedir-quando"><?= h($quandoTexto($d)) ?></p><?php endif; ?>
</div></div>
<div class="passos" aria-label="Passos"><span<?= $passo === 1 ? ' class="ativo"' : '' ?>>1 · Quando</span><span<?= $passo === 2 ? ' class="ativo"' : '' ?>>2 · O quê</span><span<?= $passo === 3 ? ' class="ativo"' : '' ?>>3 · Confirmar</span></div>
<?php foreach ($erros as $e) echo aviso($e); ?>

<?php if ($passo === 1): $livres = portal_horarios_livres($cli); ?>
<section class="cartao"><?php if (!$livres): ?><p class="recentes-vazio">Não foi possível mostrar os horários livres agora. Escolha o dia e o período abaixo: a GR Scan confirma o horário.</p>
<?php else: ?><div class="slots" id="slots"><?php foreach ($livres as $dia => $horas): $t = strtotime($dia); ?>
  <div class="slot-dia"><h3><?= ucfirst($DIAS[(int)date('w', $t)]) ?>, <?= date('d/m', $t) ?></h3><div><?php foreach ($horas as $hr): ?><a href="pedir.php?quando=<?= rawurlencode("$dia $hr") ?>"><?= $hr ?></a><?php endforeach; ?></div></div>
<?php endforeach; ?></div><?php endif; ?></section>
<section class="cartao" id="sugerir"><h2>Prefiro que a GR Scan <em>sugira</em></h2>
  <form method="get" class="form-convite" id="form-periodo">
    <label>Dia<input type="date" name="dia" id="dia" min="<?= date('Y-m-d', strtotime('tomorrow')) ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" required></label>
    <label>Período<select name="periodo" id="periodo"><?php foreach (PORTAL_PERIODOS as $k => [$nome]): ?><option value="<?= $k ?>"><?= $nome ?></option><?php endforeach; ?></select></label>
    <div class="largo"><button class="btn btn--line" id="periodo-continuar">Continuar →</button></div>
  </form></section>

<?php elseif ($passo === 2): $dentistas = $ehDentista ? [] : dentistas_da_clinica($cid, true); $labs = db()->query('SELECT id, nome FROM laboratorios WHERE excluido_em IS NULL AND ativo = 1 ORDER BY nome')->fetchAll(); ?>
<form method="post" class="grade" id="form-pedido"><?= portal_csrf_campo() ?><?= $escondidos($d, ['quando', 'dia', 'periodo']) ?>
<section class="cartao"><div class="form form--pedido">
  <?php if ($ehDentista): ?><p class="dica">Dentista: <b><?= h($u['nome']) ?></b></p>
  <?php else: ?><label>Dentista<select name="dentista_id" id="p-dentista"><option value="">A definir</option><?php foreach ($dentistas as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $d['dentista_id'] === (string)$x['id'] ? ' selected' : '' ?>><?= h($x['nome']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <label>Paciente (só as iniciais ou o primeiro nome, por LGPD)<input name="paciente" id="p-paciente" value="<?= h($d['paciente']) ?>" maxlength="30" required autocomplete="off"></label>
  <label>O que vai ser escaneado<select name="procedimento" id="p-procedimento" required><option value="">Escolha…</option><?php foreach ($procs as $k => $x): ?><option value="<?= h($k) ?>"<?= $d['procedimento'] === $k ? ' selected' : '' ?>><?= h($x['nome']) ?></option><?php endforeach; ?></select></label>
  <label>Quantos implantes (só para implantes)<input name="implantes" id="p-implantes" type="number" min="1" max="32" inputmode="numeric" value="<?= h($d['implantes']) ?>"></label>
  <label>Laboratório que recebe os arquivos<select name="laboratorio_id" id="p-lab"><option value="">Nenhum / informo depois</option><?php foreach ($labs as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $d['laboratorio_id'] === (string)$x['id'] ? ' selected' : '' ?>><?= h($x['nome']) ?></option><?php endforeach; ?></select></label>
  <label>Observação para a equipe<textarea name="obs" id="p-obs" rows="3" maxlength="500" placeholder="Ex.: scan body Neodent GM nos dentes 36 e 46"><?= h($d['obs']) ?></textarea></label>
</div></section>
<aside class="cartao resumo-lado"><h2>Seu <em>pedido</em></h2><p><b><?= h($quandoTexto($d)) ?></b><br><span class="dica"><?= h($cli['nome']) ?></span></p>
  <button class="btn btn--gold btn--largo" name="acao" value="revisar" id="p-revisar">Revisar e confirmar →</button>
  <p class="dica">É um pré-agendamento: a GR Scan confirma pelo WhatsApp e aqui no portal.</p></aside>
</form>

<?php else: $calc = portal_pedido_estimativa($p, $cli); ?>
<form method="post" class="grade" id="form-confirmar"><?= portal_csrf_campo() ?><?= $escondidos($d, $CAMPOS) ?>
<section class="cartao"><h2>Resumo</h2><dl class="chave resumo-pedido" id="resumo">
  <dt>Quando</dt><dd><?= h($quandoTexto($d)) ?><?= $d['quando'] === '' ? ' (a GR Scan sugere o horário)' : '' ?></dd>
  <dt>Dentista</dt><dd><?= h($ehDentista ? $u['nome'] : ($p['dentista_id'] ? (string)(array_column(dentistas_da_clinica($cid), 'nome', 'id')[$p['dentista_id']] ?? '—') : 'A definir')) ?></dd>
  <dt>Paciente</dt><dd><?= h($p['paciente_ref']) ?></dd>
  <dt>Escaneamento</dt><dd><?= h($procs[$p['procedimento']]['nome']) ?><?= $p['implantes'] ? ' · ' . $p['implantes'] . ($p['implantes'] === 1 ? ' implante' : ' implantes') : '' ?></dd>
  <?php if ($p['obs'] !== ''): ?><dt>Observação</dt><dd><?= nl2br(h($p['obs'])) ?></dd><?php endif; ?>
</dl><button class="btn btn--line" name="acao" value="editar" formnovalidate>← Corrigir</button></section>
<aside class="cartao resumo-lado"><h2>Valor <em>estimado</em></h2><div class="tabela-wrap"><table class="tabela" id="estimativa"><tbody>
  <?php foreach ($calc['itens'] as $it): ?><tr><td><?= h($it['descricao']) ?></td><td class="num"><?= $it['total'] === null ? 'sob avaliação' : ($it['total'] === 0 && !empty($it['promocao']) ? 'grátis' : brl_painel((int)$it['total'])) ?></td></tr><?php endforeach; ?>
  <tr><th>Total estimado</th><th class="num" id="estimativa-total"><?= $calc['total'] === null ? 'sob avaliação' : brl_painel((int)$calc['total']) ?></th></tr></tbody></table></div>
  <button class="btn btn--gold btn--largo" name="acao" value="enviar" id="p-enviar">Enviar pedido</button>
  <p class="dica">Pela tabela de preços vigente. O valor final é confirmado pela GR Scan.</p></aside>
</form>
<?php endif; ?>
<?php portal_fim();
