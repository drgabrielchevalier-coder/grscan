<?php
/* Operação → Acessos do portal: quem de cada clínica entra no portal das clínicas (/clinica). Convidar, reenviar, bloquear, remover. */
require __DIR__ . '/../app/painel.php';
require_once __DIR__ . '/../app/portal.php';
require_once __DIR__ . '/../app/clinicas.php';
$admin = exigir_admin();
$aid = (int)$admin['id'];

$erros = []; $ok = null; $f = ['clinica_id' => (string)($_GET['clinica'] ?? ''), 'papel' => 'responsavel'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    if ($acao === 'convidar') {
        $f = $_POST;
        $c = clinica_por_id((int)($_POST['clinica_id'] ?? 0));
        if (!$c || !$c['ativo']) $erros[] = 'Escolha a clínica.';
        else {
            [$id, $erros] = portal_usuario_salvar((int)$c['id'], $_POST + ['convidado_por' => 'admin:' . $aid]);
            if ($id) {
                $canais = portal_convidar_enviar(portal_usuario_por_id($id), 'A GR Scan');
                auditar($aid, 'portal_pessoa_convidada', ['pessoa' => $id, 'clinica' => (int)$c['id']]);
                $ok = 'Convite enviado' . ($canais ? ' por ' . implode(' e ', $canais) : ' — mas nenhum envio funcionou (confira WhatsApp e e-mail da pessoa)') . '.';
                $f = ['clinica_id' => '', 'papel' => 'responsavel'];
            }
        }
    } else {
        $p = portal_usuario_por_id((int)($_POST['id'] ?? 0));
        if (!$p || $p['excluido_em'] !== null) $erros[] = 'Pessoa não encontrada.';
        elseif ($acao === 'reenviar') {
            $canais = portal_convidar_enviar($p, 'A GR Scan');
            $ok = 'Convite reenviado para ' . $p['nome'] . ($canais ? ' por ' . implode(' e ', $canais) : '') . '.';
        } elseif (in_array($acao, ['bloquear', 'desbloquear', 'remover'], true)) {
            $acao === 'remover' ? portal_remover((int)$p['id']) : portal_bloquear((int)$p['id'], $acao === 'bloquear');
            auditar($aid, 'portal_pessoa_' . $acao, ['pessoa' => (int)$p['id'], 'clinica' => (int)$p['clinica_id']]);
            $ok = ['bloquear' => 'Acesso bloqueado', 'desbloquear' => 'Acesso liberado', 'remover' => 'Acesso removido'][$acao] . ': ' . $p['nome'] . '.';
        }
    }
}

$busca = mb_substr(trim((string)($_GET['busca'] ?? '')), 0, 80);
$pessoas = portal_usuarios_todos($busca);
$clinicas = clinicas_listar('', true);
$k = db()->query("SELECT
    (SELECT COUNT(DISTINCT clinica_id) FROM portal_usuarios WHERE excluido_em IS NULL AND ativo = 1) AS clinicas,
    (SELECT COUNT(*) FROM portal_usuarios WHERE excluido_em IS NULL AND ativo = 1 AND senha_hash <> '' ) AS ativas,
    (SELECT COUNT(*) FROM portal_usuarios WHERE excluido_em IS NULL AND ativo = 1 AND senha_hash = '' AND ultimo_acesso = '') AS convites")->fetch();
$st = db()->prepare("SELECT COUNT(*) FROM portal_usuarios WHERE excluido_em IS NULL AND ultimo_acesso >= ?");
$st->execute([date('Y-m-d H:i:s', strtotime('-7 days'))]);
$k['semana'] = (int)$st->fetchColumn();
$dentistas = db()->query('SELECT d.id, d.nome, d.clinica_id, c.nome AS clinica_nome FROM dentistas d JOIN clinicas c ON c.id = d.clinica_id
    WHERE d.excluido_em IS NULL AND d.ativo = 1 AND c.excluido_em IS NULL AND c.ativo = 1 ORDER BY c.nome, d.nome')->fetchAll();
$quando = function (string $d): string {
    if ($d === '') return '—';
    $t = strtotime($d); $hoje = strtotime('today');
    return $t >= $hoje ? 'hoje ' . date('H:i', $t) : ($t >= $hoje - 86400 ? 'ontem' : date('d/m/Y', $t));
};
painel_inicio('Acessos do portal', $admin); ?>
<h1>Acessos do portal</h1>
<p class="dica">Quem de cada clínica entra no <a href="../clinica/entrar.php" target="_blank" rel="noopener">portal das clínicas</a>. O convite chega por WhatsApp e e-mail; a pessoa cria a senha (ou entra com um código de 6 números).</p>
<?= $ok ? aviso($ok, 'ok') : '' ?>
<?= $erros ? aviso(implode("\n", $erros)) : '' ?>
<div class="kpis" id="acessos-kpis">
  <div class="kpi"><span>Clínicas com acesso</span><b><?= (int)$k['clinicas'] ?> de <?= count($clinicas) ?></b></div>
  <div class="kpi"><span>Pessoas com senha</span><b><?= (int)$k['ativas'] ?></b></div>
  <div class="kpi"><span>Convites pendentes</span><b><?= (int)$k['convites'] ?></b></div>
  <div class="kpi"><span>Acessos nos últimos 7 dias</span><b><?= $k['semana'] ?></b></div>
</div>
<section class="cartao">
  <form method="get" class="form--linha"><label>Buscar<input name="busca" value="<?= h($busca) ?>" placeholder="pessoa, e-mail ou clínica"></label><button class="btn btn--line">Buscar</button></form>
  <?php if (!$pessoas): ?><p class="vazio">Ninguém com acesso ainda. Convide a pessoa responsável de cada clínica abaixo.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela" id="acessos"><thead><tr><th>Pessoa</th><th>Clínica</th><th>Papel</th><th>Último acesso</th><th>Situação</th><th></th></tr></thead><tbody>
  <?php foreach ($pessoas as $p): [$sit, $sitNome, $sitCls] = portal_situacao($p); ?>
    <tr data-pessoa="<?= (int)$p['id'] ?>"><td><b><?= h($p['nome']) ?></b><br><small class="dica"><?= h($p['email'] ?: '') ?><?= $p['email'] && $p['celular'] ? ' · ' : '' ?><?= h($p['celular'] ? telefone_formatado($p['celular']) : '') ?></small></td>
      <td><a href="clinicas.php?id=<?= (int)$p['clinica_id'] ?>#portal"><?= h($p['clinica_nome']) ?></a></td>
      <td><span class="papel papel--<?= h($p['papel']) ?>"><?= h(PORTAL_PAPEIS[$p['papel']]) ?></span><?= $p['dentista_nome'] ? '<br><small class="dica">' . h($p['dentista_nome']) . '</small>' : '' ?></td>
      <td><?= $quando($p['ultimo_acesso']) ?></td>
      <td><span class="status status--<?= $sitCls ?>"><?= $sitNome ?></span></td>
      <td><div class="acoes-linha">
        <?php if ($sit === 'convidada'): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn--line btn--sm" name="acao" value="reenviar">Reenviar</button></form><?php endif; ?>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn--line btn--sm" name="acao" value="<?= (int)$p['ativo'] ? 'bloquear' : 'desbloquear' ?>"><?= (int)$p['ativo'] ? 'Bloquear' : 'Liberar' ?></button></form>
        <form method="post" class="confirmar" data-pergunta="Remover o acesso de <?= h($p['nome']) ?>?"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn--line btn--sm" name="acao" value="remover">Remover</button></form>
      </div></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<section class="cartao" id="convidar">
  <h2>Convidar pessoa</h2>
  <p class="dica">Comece pela pessoa <b>Responsável</b> de cada clínica: ela pode convidar a secretária e os dentistas pelo próprio portal.</p>
  <form method="post" class="form" id="form-acesso"><?= csrf_campo() ?><input type="hidden" name="acao" value="convidar">
    <label>Clínica<select name="clinica_id" id="a-clinica" required><option value="">Escolha…</option>
      <?php foreach ($clinicas as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (string)($f['clinica_id'] ?? '') === (string)$c['id'] ? ' selected' : '' ?>><?= h($c['nome']) ?></option><?php endforeach; ?></select></label>
    <label>Nome<input name="nome" id="a-nome" required maxlength="120" value="<?= h($f['nome'] ?? '') ?>"></label>
    <label>E-mail<input type="email" name="email" id="a-email" value="<?= h($f['email'] ?? '') ?>"></label>
    <label>Celular (WhatsApp)<input name="celular" id="a-celular" inputmode="tel" value="<?= h($f['celular'] ?? '') ?>"></label>
    <label>Papel<select name="papel" id="a-papel"><?php foreach (PORTAL_PAPEIS as $kp => $n): ?><option value="<?= $kp ?>"<?= ($f['papel'] ?? '') === $kp ? ' selected' : '' ?>><?= $n ?> — <?= h(PORTAL_PAPEL_DICA[$kp]) ?></option><?php endforeach; ?></select></label>
    <label>Se for Dentista, qual?<select name="dentista_id" id="a-dentista"><option value="">—</option>
      <?php $grupo = null; foreach ($dentistas as $d): if ($grupo !== $d['clinica_nome']) { echo ($grupo !== null ? '</optgroup>' : '') . '<optgroup label="' . h($d['clinica_nome']) . '">'; $grupo = $d['clinica_nome']; } ?>
        <option value="<?= (int)$d['id'] ?>"<?= (string)($f['dentista_id'] ?? '') === (string)$d['id'] ? ' selected' : '' ?>><?= h($d['nome']) ?></option>
      <?php endforeach; echo $grupo !== null ? '</optgroup>' : ''; ?></select></label>
    <button class="btn btn--gold" id="a-convidar">Enviar convite</button>
  </form>
</section>
<?php painel_fim();
