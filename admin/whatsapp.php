<?php
/* WhatsApp · conversas: lista, conversa com balões, envio de texto/anexo, modelos, vincular contato,
   envios da ficha do atendimento (gatilhos manuais) e atualização a cada 5 s (JSON). */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/whatsapp.php';
$admin = exigir_admin();
$aid = (int)$admin['id'];
$cid = (int)($_GET['c'] ?? 0);

function wa_json(array $d): void { header('Content-Type: application/json'); echo json_enc($d); exit; }
function wa_msg_dados(array $m): array {
    return ['id' => (int)$m['id'], 'direcao' => $m['direcao'], 'tipo' => $m['tipo'], 'tipo_rotulo' => wa_tipo_rotulo($m['tipo']), 'texto' => $m['texto'],
        'arquivo' => $m['arquivo_nome'], 'status' => $m['status'], 'erro' => $m['erro'], 'hora' => date('d/m H:i', strtotime($m['criado_em'])),
        'quem' => $m['admin_nome'] ?? '', 'gatilho' => $m['gatilho'], 'midia' => $m['direcao'] === 'entrada' && $m['tipo'] !== 'texto' && $m['provider_id'] !== ''];
}

// ---------- JSON (atualização da tela) ----------
if (isset($_GET['json'])) {
    session_write_close();
    $d = ['status' => wa_cfg()['status'], 'nao_lidas' => wa_nao_lidas_total(), 'mensagens' => [],
        'conversas' => array_map(fn($v) => ['id' => (int)$v['id'], 'nao_lidas' => (int)$v['nao_lidas'], 'ultima' => $v['ultima_texto'], 'nome' => wa_conversa_nome($v),
            'hora' => $v['ultima_em'] ? date('d/m H:i', strtotime($v['ultima_em'])) : ''], wa_conversas_listar())];
    if ($cid) {
        foreach (wa_mensagens($cid, (int)($_GET['desde'] ?? 0)) as $m) $d['mensagens'][] = wa_msg_dados($m);
        // situação das que já estão na tela (entregue/lida)
        $st = db()->prepare("SELECT id, status FROM wa_mensagens WHERE conversa_id = ? AND direcao = 'saida' ORDER BY id DESC LIMIT 60");
        $st->execute([$cid]);
        $d['situacao'] = array_column($st->fetchAll(), 'status', 'id');
        wa_marcar_lida($cid);
    }
    wa_json($d);
}
if (isset($_GET['modelo'])) {
    $a = atendimento_por_id((int)($_GET['atendimento'] ?? 0));
    wa_json($a && isset(WA_GATILHOS[$_GET['modelo']]) && !in_array($_GET['modelo'], WA_GATILHOS_FINANCEIRO, true) ? ['ok' => true, 'texto' => wa_texto_gatilho((string)$_GET['modelo'], $a)] : ['ok' => false]);
}
if (isset($_GET['midia'])) {
    $r = wa_midia((int)$_GET['midia']);
    if (!$r) { http_response_code(404); exit('Não foi possível buscar este arquivo no WhatsApp (pode ter expirado no aparelho).'); }
    [$bin, $mime, $nome] = $r;
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', $nome) . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
    header('X-Content-Type-Options: nosniff');
    echo $bin;
    exit;
}

// ---------- Ações ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    $volta = fn(string $q) => header('Location: whatsapp.php?' . $q, true, 303);
    if ($acao === 'enviar') {
        $v = wa_conversa_por_id((int)($_POST['conversa'] ?? 0));
        if (!$v) { $volta('erro=conversa'); exit; }
        $texto = (string)($_POST['texto'] ?? '');
        $f = $_FILES['arquivo'] ?? null;
        if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($f['error'] !== UPLOAD_ERR_OK) $e = $f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE ? 'Arquivo grande demais para este envio: use o link de download do atendimento.' : 'Falha ao receber o arquivo.';
            else [, $e] = wa_enviar_arquivo($v['numero'], $f['tmp_name'], (string)$f['name'], $texto, ['admin_id' => $aid]);
        } else {
            [, $e] = wa_enviar_texto($v['numero'], $texto, ['admin_id' => $aid]);
        }
        $volta('c=' . $v['id'] . ($e ? '&aviso=' . rawurlencode(mb_substr($e, 0, 200)) : '')); exit;
    }
    if ($acao === 'nova') {
        $num = '';
        if (!empty($_POST['contato'])) {
            [$tipo, $idc] = array_pad(explode(':', (string)$_POST['contato']), 2, '0');
            $tab = $tipo === 'd' ? 'dentistas' : 'clinicas';
            $st = db()->prepare("SELECT telefone FROM $tab WHERE id = ?"); $st->execute([(int)$idc]);
            $num = (string)$st->fetchColumn();
        }
        if ($num === '') $num = (string)($_POST['numero'] ?? '');
        $num = wa_numero($num);
        if (strlen($num) < 12) { $volta('erro=numero'); exit; }
        $v = wa_conversa($num);
        $volta('c=' . $v['id']); exit;
    }
    if ($acao === 'vincular') {
        $v = wa_conversa_por_id((int)($_POST['conversa'] ?? 0));
        if ($v) {
            $den = inteiro_ou_null($_POST['dentista'] ?? '') ?: null; $cli = inteiro_ou_null($_POST['clinica'] ?? '') ?: null;
            if ($den) { $st = db()->prepare('SELECT clinica_id FROM dentistas WHERE id = ?'); $st->execute([$den]); $cli = (int)$st->fetchColumn() ?: $cli; }
            wa_vincular((int)$v['id'], $cli, $den, $aid);
        }
        $volta('c=' . (int)($_POST['conversa'] ?? 0)); exit;
    }
    if ($acao === 'gatilho') {
        // Envio manual a partir da ficha do atendimento
        $atd = (int)($_POST['atendimento'] ?? 0);
        $g = (string)($_POST['gatilho'] ?? '');
        $extra = [];
        if ($g === 'arquivos') {
            $cod = $_SESSION['links'][$atd] ?? null;
            [$l] = $cod ? link_validar($cod) : [null];
            if (!$l) { header('Location: atendimentos.php?id=' . $atd . '&wa_aviso=' . rawurlencode('Gere um link de download antes de enviar os arquivos.') . '#arquivos', true, 303); exit; }
            $extra = ['{link}' => link_url($cod), '{validade}' => data_br($l['vence_em'])];
        }
        [$id, $e] = wa_gatilho($g, $atd, $extra, $aid, true, (string)($_POST['destino'] ?? ''));
        $q = $id && !$e ? 'wa=enviado' : 'wa_aviso=' . rawurlencode($e ?: 'Não foi possível enviar.');
        header('Location: atendimentos.php?id=' . $atd . '&' . $q . '#whatsapp', true, 303); exit;
    }
    http_response_code(400); exit('Ação inválida.');
}

// ---------- Tela ----------
$busca = mb_substr(trim((string)($_GET['busca'] ?? '')), 0, 60);
$conversas = wa_conversas_listar($busca);
$v = $cid ? wa_conversa_por_id($cid) : null;
if ($v) wa_marcar_lida($cid);
$cfg = wa_cfg();
$contatos = db()->query("SELECT 'd:' || d.id AS id, d.nome || ' · ' || c.nome AS nome FROM dentistas d JOIN clinicas c ON c.id = d.clinica_id
    WHERE d.telefone <> '' AND d.excluido_em IS NULL AND c.excluido_em IS NULL
    UNION ALL SELECT 'c:' || id, nome FROM clinicas WHERE telefone <> '' AND excluido_em IS NULL ORDER BY 2 COLLATE NOCASE")->fetchAll();
$ERRO = ['numero' => 'Número de WhatsApp inválido.', 'conversa' => 'Conversa não encontrada.'];
painel_inicio('WhatsApp', $admin); ?>
<div class="ag-header"><div><span class="ag-eyebrow">INTEGRAÇÕES</span><h1>WhatsApp</h1></div>
  <?php if ($cfg['status'] === 'conectado'): ?><span class="status status--ok">conectado · <?= h(telefone_formatado($cfg['numero'])) ?></span>
  <?php else: ?><span class="status status--cancelado" id="wa-desconectado">WhatsApp <?= $cfg['status'] === 'nao_configurado' ? 'não configurado' : 'desconectado' ?></span><?php endif; ?></div>
<?php if ($cfg['status'] !== 'conectado'): ?>
<p class="aviso aviso--erro">As mensagens ficam na fila e saem quando o WhatsApp for conectado<?= !empty($admin['master']) ? ' — <a href="whatsapp-config.php">conectar agora</a>' : ' (peça ao master para conectar)' ?>.</p>
<?php endif; ?>
<?= isset($ERRO[$_GET['erro'] ?? '']) ? aviso($ERRO[$_GET['erro']]) : '' ?>
<?= isset($_GET['aviso']) ? aviso(mb_substr((string)$_GET['aviso'], 0, 200)) : '' ?>
<div class="wa-app<?= $v ? ' wa-app--aberta' : '' ?>" id="wa-app" data-conversa="<?= $v ? (int)$v['id'] : 0 ?>">
  <aside class="wa-lista">
    <form method="get" class="wa-busca"><input name="busca" value="<?= h($busca) ?>" placeholder="Buscar nome ou número" aria-label="Buscar conversa"></form>
    <details class="wa-nova"<?= !$conversas ? ' open' : '' ?>><summary>+ Nova conversa</summary>
      <form method="post" class="form"><?= csrf_campo() ?><input type="hidden" name="acao" value="nova">
        <label>Dentista ou clínica<select name="contato"><option value="">—</option><?php foreach ($contatos as $ct): ?><option value="<?= h($ct['id']) ?>"><?= h($ct['nome']) ?></option><?php endforeach; ?></select></label>
        <label>ou número<input name="numero" inputmode="tel" maxlength="25" placeholder="(21) 9…"></label>
        <button class="btn btn--gold btn--sm">Abrir conversa</button>
      </form>
    </details>
    <ul id="wa-conversas">
    <?php foreach ($conversas as $x): ?>
      <li><a href="whatsapp.php?c=<?= (int)$x['id'] ?>" class="wa-item<?= $v && (int)$v['id'] === (int)$x['id'] ? ' ativo' : '' ?>" data-id="<?= (int)$x['id'] ?>">
        <span class="wa-avatar"><?= h(mb_strtoupper(mb_substr(wa_conversa_nome($x), 0, 1))) ?></span>
        <span class="wa-item-txt"><b><?= h(wa_conversa_nome($x)) ?></b><small><?= h($x['ultima_texto'] ?: telefone_formatado($x['numero'])) ?></small></span>
        <span class="wa-item-lado"><small><?= $x['ultima_em'] ? h(date('d/m H:i', strtotime($x['ultima_em']))) : '' ?></small><span class="wa-badge"<?= (int)$x['nao_lidas'] ? '' : ' hidden' ?>><?= (int)$x['nao_lidas'] ?></span></span>
      </a></li>
    <?php endforeach; ?>
    <?php if (!$conversas): ?><li class="vazio">Nenhuma conversa ainda.</li><?php endif; ?>
    </ul>
  </aside>
  <section class="wa-conversa">
  <?php if (!$v): ?>
    <div class="wa-vazio"><p>Escolha uma conversa ao lado ou abra uma nova.</p></div>
  <?php else:
    $msgs = wa_mensagens((int)$v['id']);
    $atds = [];
    if ($v['clinica_id']) { $st = db()->prepare('SELECT id, numero, data_hora, status FROM atendimentos WHERE clinica_id = ? AND excluido_em IS NULL ORDER BY data_hora DESC LIMIT 20'); $st->execute([$v['clinica_id']]); $atds = $st->fetchAll(); } ?>
    <header class="wa-topo">
      <a href="whatsapp.php" class="wa-voltar" aria-label="Voltar às conversas">←</a>
      <div><b id="wa-nome"><?= h(wa_conversa_nome($v)) ?></b><small><?= h(telefone_formatado($v['numero'])) ?><?= $v['nome_whats'] && ($v['clinica_id'] || $v['dentista_id']) ? ' · ' . h($v['nome_whats']) : '' ?>
        <?= $v['clinica_id'] ? ' · <a href="clinicas.php?id=' . (int)$v['clinica_id'] . '">ver clínica</a>' : '' ?></small></div>
      <details class="wa-vincular"><summary><?= $v['clinica_id'] ? 'Trocar vínculo' : 'Vincular a uma clínica' ?></summary>
        <form method="post" class="form"><?= csrf_campo() ?><input type="hidden" name="acao" value="vincular"><input type="hidden" name="conversa" value="<?= (int)$v['id'] ?>">
          <label>Clínica<select name="clinica"><option value="">—</option><?php foreach (clinicas_listar('', true) as $cl): ?><option value="<?= (int)$cl['id'] ?>"<?= (int)$v['clinica_id'] === (int)$cl['id'] ? ' selected' : '' ?>><?= h($cl['nome']) ?></option><?php endforeach; ?></select></label>
          <label>Dentista<select name="dentista"><option value="">—</option><?php foreach (db()->query('SELECT d.id, d.nome, c.nome AS cn FROM dentistas d JOIN clinicas c ON c.id = d.clinica_id WHERE d.excluido_em IS NULL AND c.excluido_em IS NULL ORDER BY d.nome')->fetchAll() as $dd): ?><option value="<?= (int)$dd['id'] ?>"<?= (int)$v['dentista_id'] === (int)$dd['id'] ? ' selected' : '' ?>><?= h($dd['nome'] . ' · ' . $dd['cn']) ?></option><?php endforeach; ?></select></label>
          <button class="btn btn--line btn--sm">Salvar vínculo</button>
        </form></details>
    </header>
    <div class="wa-msgs" id="wa-msgs" data-ultimo="<?= $msgs ? (int)end($msgs)['id'] : 0 ?>">
      <?php foreach ($msgs as $m): $d = wa_msg_dados($m); ?>
      <div class="wa-bolha wa-bolha--<?= $d['direcao'] ?>" data-id="<?= $d['id'] ?>">
        <?php if ($d['tipo'] !== 'texto'): ?><div class="wa-anexo">[<?= h($d['tipo_rotulo']) ?><?= $d['arquivo'] ? ': ' . h($d['arquivo']) : '' ?>]<?= $d['midia'] ? ' <a href="whatsapp.php?midia=' . $d['id'] . '">Abrir</a>' : '' ?></div><?php endif; ?>
        <?php if ($d['texto'] !== ''): ?><div class="wa-texto"><?= nl2br(h($d['texto'])) ?></div><?php endif; ?>
        <div class="wa-meta"><?= $d['quem'] ? h($d['quem']) . ' · ' : ($d['gatilho'] !== 'manual' && $d['direcao'] === 'saida' ? h($d['gatilho'] === 'celular' ? 'pelo celular' : 'automática') . ' · ' : '') ?><?= h($d['hora']) ?>
          <?php if ($d['direcao'] === 'saida'): ?><span class="wa-check wa-check--<?= h($d['status']) ?>" title="<?= h($d['status'] . ($d['erro'] ? ': ' . $d['erro'] : '')) ?>"></span><?php endif; ?></div>
      </div>
      <?php endforeach; ?>
      <?php if (!$msgs): ?><p class="vazio wa-sem">Nenhuma mensagem nesta conversa.</p><?php endif; ?>
    </div>
    <form method="post" enctype="multipart/form-data" class="wa-compor" id="wa-compor"><?= csrf_campo() ?><input type="hidden" name="acao" value="enviar"><input type="hidden" name="conversa" value="<?= (int)$v['id'] ?>">
      <?php if ($atds): ?>
      <div class="wa-modelos" id="wa-modelos">
        <select id="wa-modelo-gatilho" aria-label="Modelo"><?php foreach (WA_GATILHOS as $g => $n) if ($g !== 'arquivos' && !in_array($g, WA_GATILHOS_FINANCEIRO, true)): ?><option value="<?= $g ?>"><?= h($n) ?></option><?php endif; ?></select>
        <select id="wa-modelo-atd" aria-label="Atendimento"><?php foreach ($atds as $t): ?><option value="<?= (int)$t['id'] ?>"><?= h($t['numero'] . ' · ' . date('d/m/Y', strtotime($t['data_hora']))) ?></option><?php endforeach; ?></select>
        <button type="button" class="btn btn--line btn--sm" id="wa-inserir">Inserir modelo</button>
      </div>
      <?php endif; ?>
      <textarea name="texto" id="wa-texto" rows="3" maxlength="4000" placeholder="Escreva a mensagem… (Enter envia, Shift+Enter quebra a linha)" aria-label="Mensagem"></textarea>
      <div class="wa-compor-acoes">
        <label class="wa-anexar"><input type="file" name="arquivo" id="wa-arquivo" accept=".pdf,.jpg,.jpeg,.png,.zip,.stl,.ply,.obj"><span>Anexar arquivo</span></label>
        <span class="dica" id="wa-arquivo-nome">até 16 MB · arquivos grandes: use o link de download</span>
        <button class="btn btn--gold" id="wa-enviar">Enviar</button>
      </div>
    </form>
  <?php endif; ?>
  </section>
</div>
<?php painel_fim();
