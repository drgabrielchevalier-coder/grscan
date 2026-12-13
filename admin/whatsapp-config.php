<?php
/* WhatsApp · conexão (só o master): servidor Evolution, QR Code, teste, desconectar, modelos automáticos e rotina. */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/whatsapp.php';
$admin = exigir_master();
$aid = (int)$admin['id'];

// Situação em JSON (a página consulta a cada 3 s enquanto espera o QR ser lido)
if (isset($_GET['status'])) {
    $c = wa_atualizar_status();
    header('Content-Type: application/json');
    echo json_enc(['status' => $c['status'], 'qr' => $c['qr'], 'numero' => $c['numero']]);
    exit;
}

$erro = null; $ok = (string)($_GET['ok'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    $vai = fn(string $o) => header('Location: whatsapp-config.php?ok=' . $o . '#' . ($o === 'modelos' ? 'modelos' : 'conexao'), true, 303);
    if ($acao === 'servidor') {
        $erro = wa_salvar_servidor((string)($_POST['url'] ?? ''), (string)($_POST['chave'] ?? ''), $aid);
        if (!$erro) { $vai('servidor'); exit; }
    } elseif ($acao === 'conectar') {
        $erro = wa_conectar($aid);
        if (!$erro) { $vai('qr'); exit; }
    } elseif ($acao === 'atualizar') {
        wa_atualizar_status(); $vai('atualizado'); exit;
    } elseif ($acao === 'desconectar') {
        wa_desconectar($aid); $vai('desconectado'); exit;
    } elseif ($acao === 'teste') {
        [$id, $erro] = wa_enviar_texto((string)($_POST['numero'] ?? ''), "Mensagem de teste do painel GR Scan.\nSe chegou, o WhatsApp está funcionando.", ['gatilho' => 'teste', 'admin_id' => $aid]);
        if ($id && !$erro) { $vai('teste'); exit; }
    } elseif ($acao === 'modelos') {
        foreach (array_keys(WA_GATILHOS) as $g) {
            $texto = isset($_POST['padrao'][$g]) ? wa_modelos_padrao()[$g] : (string)($_POST['texto'][$g] ?? '');
            wa_modelo_salvar($g, !empty($_POST['ligado'][$g]), $texto, $aid);
        }
        $vai('modelos'); exit;
    }
}

$c = wa_cfg();
$MSG = ['servidor' => 'Servidor salvo.', 'qr' => 'Leia o QR Code com o celular da GR Scan.', 'atualizado' => 'Situação atualizada.',
    'desconectado' => 'WhatsApp desconectado.', 'teste' => 'Mensagem de teste enviada.', 'modelos' => 'Mensagens automáticas salvas.'];
$ROT = ['nao_configurado' => 'não configurado', 'desconectado' => 'desconectado', 'conectando' => 'aguardando o QR Code', 'conectado' => 'conectado'];
$cron = realpath(__DIR__ . '/../whatsapp/cron.php') ?: '…/public_html/whatsapp/cron.php';
painel_inicio('WhatsApp · conexão', $admin); ?>
<span class="ag-eyebrow">SISTEMA</span>
<h1>WhatsApp · conexão</h1>
<p class="dica">O número da GR Scan é conectado à Evolution API (no VPS) como aparelho vinculado: o celular continua funcionando normalmente.</p>
<?= isset($MSG[$ok]) ? aviso($MSG[$ok], 'ok') : '' ?>
<?= $erro ? aviso($erro) : '' ?>
<div class="grade2">
<section class="cartao" id="conexao">
  <h2>Conexão</h2>
  <p class="wa-situacao">Situação: <span class="status wa-st wa-st--<?= h($c['status']) ?>" id="wa-status" data-status="<?= h($c['status']) ?>"><?= h($ROT[$c['status']] ?? $c['status']) ?></span>
    <?= $c['status'] === 'conectado' && $c['numero'] ? ' · <b>' . h(telefone_formatado($c['numero'])) . '</b>' . ($c['perfil'] ? ' (' . h($c['perfil']) . ')' : '') : '' ?></p>
  <?php if ($c['erro'] !== ''): ?><p class="dica">Último erro: <?= h($c['erro']) ?></p><?php endif; ?>
  <?php if ($c['status'] === 'conectando' && $c['qr'] !== ''): ?>
  <div class="wa-qr" id="wa-qr">
    <img src="<?= h($c['qr']) ?>" alt="QR Code para conectar o WhatsApp" width="240" height="240">
    <ol><li>No celular da GR Scan, abra o WhatsApp.</li><li>Toque em <b>Aparelhos conectados</b> → <b>Conectar um aparelho</b>.</li><li>Aponte a câmera para este código. A página atualiza sozinha.</li></ol>
  </div>
  <?php endif; ?>
  <div class="acoes">
    <?php if (wa_configurado()): ?>
      <?php if ($c['status'] !== 'conectado'): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="conectar"><button class="btn btn--gold" id="wa-conectar"><?= $c['status'] === 'conectando' ? 'Gerar novo QR Code' : 'Conectar (QR Code)' ?></button></form><?php endif; ?>
      <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="atualizar"><button class="btn btn--line">Atualizar situação</button></form>
      <?php if ($c['status'] === 'conectado'): ?><form method="post" class="confirmar" data-pergunta="Desconectar o WhatsApp da GR Scan deste painel?"><?= csrf_campo() ?><input type="hidden" name="acao" value="desconectar"><button class="btn btn--perigo">Desconectar</button></form><?php endif; ?>
    <?php else: ?><p class="vazio">Informe o servidor ao lado para conectar.</p><?php endif; ?>
  </div>
  <?php if ($c['status'] === 'conectado'): ?>
  <form method="post" class="form form--linha"><?= csrf_campo() ?><input type="hidden" name="acao" value="teste">
    <label>Enviar mensagem de teste para<input name="numero" inputmode="tel" required maxlength="25" placeholder="(21) 9…" value="<?= h($_POST['numero'] ?? '') ?>"></label>
    <button class="btn btn--line" id="wa-teste">Enviar teste</button>
  </form>
  <?php endif; ?>
</section>
<section class="cartao">
  <h2>Servidor (Evolution API)</h2>
  <form method="post" class="form"><?= csrf_campo() ?><input type="hidden" name="acao" value="servidor">
    <label>URL da Evolution<input name="url" required maxlength="200" placeholder="https://evolution.seudominio.com" value="<?= h($_POST['url'] ?? $c['url']) ?>"></label>
    <label>Chave global (AUTHENTICATION_API_KEY)<input name="chave" type="password" autocomplete="new-password" maxlength="300"
      placeholder="<?= $c['chave_fim'] !== '' ? 'guardada (termina em …' . h($c['chave_fim']) . ') — deixe em branco para manter' : 'cole aqui a chave' ?>"></label>
    <p class="dica">A chave fica cifrada no servidor do site (fora do Git) e não aparece de novo. Instância usada: <b><?= h($c['instancia']) ?></b> (separada das do Prótea).</p>
    <div class="acoes"><button class="btn btn--gold">Salvar servidor</button></div>
  </form>
</section>
</div>
<section class="cartao" id="modelos">
  <h2>Mensagens automáticas</h2>
  <p class="dica">Saem sozinhas só para clínicas com o <b>aceite de WhatsApp</b> marcado no cadastro (LGPD). Vão para o dentista do atendimento (ou para a clínica, se o dentista não tiver WhatsApp).
    Campos: <?= h(implode(' ', WA_CAMPOS)) ?>. Use *texto* para negrito.</p>
  <form method="post" class="form"><?= csrf_campo() ?><input type="hidden" name="acao" value="modelos">
    <?php foreach (WA_GATILHOS as $g => $nome): $m = wa_modelo($g); ?>
    <fieldset class="wa-modelo">
      <legend><label class="check"><input type="checkbox" name="ligado[<?= $g ?>]" value="1"<?= (int)$m['ligado'] ? ' checked' : '' ?>> <?= h($nome) ?></label></legend>
      <textarea name="texto[<?= $g ?>]" rows="8" maxlength="3000" aria-label="Texto: <?= h($nome) ?>"><?= h($m['texto']) ?></textarea>
      <label class="check dica"><input type="checkbox" name="padrao[<?= $g ?>]" value="1"> voltar ao texto padrão</label>
    </fieldset>
    <?php endforeach; ?>
    <div class="acoes"><button class="btn btn--gold">Salvar mensagens</button></div>
  </form>
</section>
<section class="cartao">
  <h2>Rotina (lembretes da véspera e reenvios)</h2>
  <p>Cadastre na Hostinger (<b>Avançado → Cron Jobs</b>), a cada 10 minutos, o comando:</p>
  <pre class="wa-cron" id="wa-cron">php <?= h($cron) ?></pre>
  <p class="dica">Sem o cron, a rotina roda quando alguém abre o painel. Última execução: <?= $c['rotina_em'] ? h(date('d/m/Y H:i', strtotime($c['rotina_em']))) : 'nunca' ?>.</p>
  <details><summary>Endereço do webhook (configurado sozinho ao conectar)</summary><pre class="wa-cron" id="wa-webhook"><?= h(wa_webhook_url()) ?></pre></details>
</section>
<?php painel_fim();
