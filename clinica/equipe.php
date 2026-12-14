<?php
/* Portal das clínicas: equipe (só o papel Responsável) — convidar, editar, bloquear e remover pessoas */
require __DIR__ . '/../app/portal-layout.php';
cabecalhos_painel();
$u = portal_exigir('responsavel');
$cid = portal_clinica_id();
$erros = []; $ok = null; $f = [];
$dentistas = dentistas_da_clinica($cid, true);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    portal_csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    $alvo = isset($_POST['id']) ? portal_usuario_da_clinica($cid, (int)$_POST['id']) : null;
    if ($acao === 'salvar') {
        $f = $_POST;
        $editando = $alvo ? (int)$alvo['id'] : null;
        if ($editando && $alvo['papel'] === 'responsavel' && ($_POST['papel'] ?? '') !== 'responsavel' && !portal_responsaveis_ativos($cid, $editando))
            $erros[] = 'A clínica precisa de pelo menos um Responsável. Promova outra pessoa antes.';
        else {
            [$id, $erros] = portal_usuario_salvar($cid, $_POST + ['convidado_por' => 'portal:' . $u['id']], $editando);
            if ($id && !$editando) {
                $novo = portal_usuario_por_id($id);
                $canais = portal_convidar_enviar($novo, $u['nome']);
                portal_auditar($u, 'portal_pessoa_convidada', ['pessoa' => $id]);
                $ok = 'Convite enviado para ' . $novo['nome'] . ($canais ? ' por ' . implode(' e ', $canais) : ' (não consegui enviar: avise a GR Scan)') . '.';
                $f = [];
            } elseif ($id) { portal_auditar($u, 'portal_pessoa_editada', ['pessoa' => $id]); $ok = 'Dados salvos.'; $f = []; }
        }
    } elseif (!$alvo) {
        $erros[] = 'Pessoa não encontrada.';
    } elseif ((int)$alvo['id'] === (int)$u['id'] && $acao !== 'reenviar') {
        $erros[] = 'Você não pode bloquear nem remover o seu próprio acesso.';
    } elseif ($acao === 'reenviar') {
        $canais = portal_convidar_enviar($alvo, $u['nome']);
        $ok = 'Convite reenviado para ' . $alvo['nome'] . ($canais ? ' por ' . implode(' e ', $canais) : '') . '.';
    } elseif (in_array($acao, ['bloquear', 'desbloquear', 'remover'], true)) {
        if ($acao !== 'desbloquear' && $alvo['papel'] === 'responsavel' && (int)$alvo['ativo'] && !portal_responsaveis_ativos($cid, (int)$alvo['id']))
            $erros[] = 'A clínica precisa de pelo menos um Responsável ativo.';
        else {
            $acao === 'remover' ? portal_remover((int)$alvo['id']) : portal_bloquear((int)$alvo['id'], $acao === 'bloquear');
            portal_auditar($u, 'portal_pessoa_' . $acao, ['pessoa' => (int)$alvo['id']]);
            $ok = ['bloquear' => 'Acesso bloqueado', 'desbloquear' => 'Acesso liberado', 'remover' => 'Acesso removido'][$acao] . ': ' . $alvo['nome'] . '.';
        }
    }
}
$editar = isset($_GET['editar']) ? portal_usuario_da_clinica($cid, (int)$_GET['editar']) : null;
if ($editar && !$f) $f = ['celular' => $editar['celular'] !== '' ? telefone_formatado($editar['celular']) : ''] + $editar;
$pessoas = portal_usuarios_da_clinica($cid);
$quando = function (?string $d): string {
    if (!$d) return '—';
    $t = strtotime($d); $hoje = strtotime('today');
    return $t >= $hoje ? 'hoje ' . date('H:i', $t) : ($t >= $hoje - 86400 ? 'ontem' : date('d/m', $t));
};
portal_inicio('Equipe', $u); ?>
<div class="ola"><div><span class="ag-eyebrow">CLÍNICA E EQUIPE</span><h1>Quem acessa o <em>portal</em></h1><p>Convide a secretária e os dentistas. Cada um vê só o que o papel permite.</p></div>
  <a class="btn btn--gold" href="#convidar">+ Convidar pessoa</a></div>
<?= $ok ? aviso($ok, 'ok') : '' ?>
<?php foreach ($erros as $e) echo aviso($e); ?>
<section class="cartao"><div class="tabela-wrap"><table class="tabela" id="equipe"><thead><tr><th>Pessoa</th><th>Papel</th><th>Último acesso</th><th>Situação</th><th></th></tr></thead><tbody>
<?php foreach ($pessoas as $p): [$sit, $sitNome, $sitCls] = portal_situacao($p); $eu = (int)$p['id'] === (int)$u['id']; ?>
  <tr data-pessoa="<?= (int)$p['id'] ?>"><td><b><?= h($p['nome']) ?></b><?= $eu ? ' <small>(você)</small>' : '' ?><small class="pessoa-sub"><?= h($p['email'] ?: ($p['celular'] ? telefone_formatado($p['celular']) : '')) ?><?= $p['dentista_nome'] ? ' · ' . h($p['dentista_nome']) : '' ?></small></td>
    <td><span class="papel papel--<?= h($p['papel']) ?>"><?= h(PORTAL_PAPEIS[$p['papel']]) ?></span></td>
    <td><?= $quando($p['ultimo_acesso'] ?: null) ?></td>
    <td><span class="status status--<?= $sitCls ?>"><?= $sitNome ?></span></td>
    <td><div class="acoes-pessoa">
      <a class="btn btn--line btn--sm" href="equipe.php?editar=<?= (int)$p['id'] ?>#convidar">Editar</a>
      <?php if ($sit === 'convidada'): ?><form method="post"><?= portal_csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn--line btn--sm" name="acao" value="reenviar">Reenviar</button></form><?php endif; ?>
      <?php if (!$eu): ?>
        <form method="post"><?= portal_csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn--line btn--sm" name="acao" value="<?= (int)$p['ativo'] ? 'bloquear' : 'desbloquear' ?>"><?= (int)$p['ativo'] ? 'Bloquear' : 'Liberar' ?></button></form>
        <form method="post"><?= portal_csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn--line btn--sm" name="acao" value="remover">Remover</button></form>
      <?php endif; ?></div></td></tr>
<?php endforeach; ?></tbody></table></div></section>

<section class="cartao" id="convidar"><h2><?= $editar ? 'Editar <em>' . h($editar['nome']) . '</em>' : 'Convidar <em>pessoa</em>' ?></h2>
<p class="dica"><?= $editar ? 'Mude os dados ou o papel. O acesso continua o mesmo.' : 'A pessoa recebe um link no WhatsApp e no e-mail para criar a senha (vale ' . PORTAL_CONVITE_DIAS . ' dias).' ?></p>
<form method="post" class="form-convite" id="form-pessoa">
  <?= portal_csrf_campo() ?><input type="hidden" name="acao" value="salvar"><?php if ($editar): ?><input type="hidden" name="id" value="<?= (int)$editar['id'] ?>"><?php endif; ?>
  <label class="largo">Nome<input name="nome" id="p-nome" value="<?= h($f['nome'] ?? '') ?>" required maxlength="120"></label>
  <label>E-mail<input type="email" name="email" id="p-email" value="<?= h($f['email'] ?? '') ?>"></label>
  <label>Celular (WhatsApp)<input name="celular" id="p-celular" value="<?= h($f['celular'] ?? '') ?>" inputmode="tel" placeholder="(21) 99999-9999"></label>
  <label>Papel<select name="papel" id="p-papel" required><?php foreach (PORTAL_PAPEIS as $k => $n): ?><option value="<?= $k ?>"<?= ($f['papel'] ?? 'secretaria') === $k ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
  <label>Se for Dentista, qual?<select name="dentista_id" id="p-dentista"><option value="">—</option><?php foreach ($dentistas as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (string)($f['dentista_id'] ?? '') === (string)$d['id'] ? ' selected' : '' ?>><?= h($d['nome']) ?></option><?php endforeach; ?></select></label>
  <ul class="papeis-dica largo"><?php foreach (PORTAL_PAPEL_DICA as $k => $d): ?><li><span class="papel papel--<?= $k ?>"><?= PORTAL_PAPEIS[$k] ?></span> <?= h($d) ?></li><?php endforeach; ?></ul>
  <div class="largo"><button class="btn btn--gold" id="p-salvar"><?= $editar ? 'Salvar' : 'Enviar convite' ?></button><?= $editar ? ' <a class="btn btn--line" href="equipe.php">Cancelar</a>' : '' ?></div>
</form>
<?php if (!$dentistas): ?><p class="dica">Nenhum dentista cadastrado nesta clínica ainda. Para convidar um dentista, peça à GR Scan para cadastrá-lo.</p><?php endif; ?>
</section>

<section class="cartao"><h2>O que cada <em>papel</em> vê</h2><div class="tabela-wrap"><table class="tabela" id="papeis"><thead><tr><th></th><th>Casos</th><th>Pedir escaneamento</th><th>Financeiro e NF</th><th>Clínica e equipe</th></tr></thead><tbody>
<tr><td><span class="papel papel--responsavel">Responsável</span></td><td>todos</td><td>✓</td><td>✓</td><td>✓</td></tr>
<tr><td><span class="papel papel--secretaria">Secretaria</span></td><td>todos</td><td>✓</td><td>✓</td><td>—</td></tr>
<tr><td><span class="papel papel--dentista">Dentista</span></td><td>só os dele</td><td>✓</td><td>—</td><td>—</td></tr></tbody></table></div></section>
<?php portal_fim();
