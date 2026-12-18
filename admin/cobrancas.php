<?php
/* Cobranças (Asaas): lista, nova cobrança (Pix, boleto, cartão), detalhe com QR Code Pix, WhatsApp, nota fiscal,
   cancelar / receber por fora, e assinaturas mensais de valor fixo. */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/asaas.php';
$admin = exigir_admin();
$aid = (int)$admin['id'];

function cob_status_classe(string $s): string {
    if (in_array($s, ASAAS_PAGOS, true)) return 'status--pago';
    if (in_array($s, ['OVERDUE', 'DELETED', 'REFUNDED', 'CHARGEBACK_REQUESTED'], true)) return 'status--cancelado';
    return 'status--agendado';
}
function cob_status(array $c): string {
    return '<span class="status ' . cob_status_classe($c['status']) . '">' . h(ASAAS_STATUS[$c['status']] ?? $c['status']) . '</span>';
}
function cob_nf(array $c): string {
    if (nf_pdf_caminho($c)) return '<a href="cobrancas.php?nf_pdf=' . (int)$c['id'] . '">NF' . ($c['nf_numero'] !== '' ? ' nº ' . h($c['nf_numero']) : '') . ' (PDF)</a>';
    if ($c['nf_status'] === '') return '';
    $t = ASAAS_NF_STATUS[$c['nf_status']] ?? $c['nf_status'];
    return $c['nf_pdf'] !== '' ? '<a href="' . h($c['nf_pdf']) . '" target="_blank" rel="noopener">NF ' . h($c['nf_numero'] ?: $t) . '</a>' : h('NF: ' . $t);
}

if (isset($_GET['nf_pdf'])) {
    $cp = cobranca_por_id((int)$_GET['nf_pdf']);
    $arq = $cp ? nf_pdf_caminho($cp) : null;
    if (!$arq) { http_response_code(404); exit('Nota não encontrada.'); }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . nf_pdf_nome($cp) . '"');
    header('Content-Length: ' . filesize($arq));
    readfile($arq); exit;
}

$erro = []; $ok = (string)($_GET['ok'] ?? ''); $reserva = '';
$id = (int)($_GET['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    $cid = (int)($_POST['cobranca'] ?? 0);
    $vai = function (string $o, int $para = 0, string $extra = '') { header('Location: cobrancas.php?' . ($para ? 'id=' . $para . '&' : '') . 'ok=' . $o . $extra, true, 303); exit; };
    if ($acao === 'nova') {
        [$novo, $erro, $repetida] = cobranca_criar($_POST, $aid) + [2 => false];
        if ($novo && $repetida) $vai('repetida', (int)$novo);
        if ($novo) {
            $q = '';
            if (!empty($_POST['enviar_whatsapp'])) { [$env, $av] = cobranca_whatsapp((int)$novo, 'cobranca', $aid); $q = $env ? '&wa=1' : '&wa=0'; }
            $vai('criada', (int)$novo, $q);
        }
    } elseif ($acao === 'recebido') {
        [$novo, $erro, $avNf, $repetida] = cobranca_registrar_recebida($_POST, $aid) + [3 => false];
        if ($novo && $repetida) $vai('repetida', (int)$novo);
        if ($novo) $vai($avNf === null && !empty($_POST['emitir_nf']) ? 'recebido_nf' : 'recebido', (int)$novo, $avNf !== null ? '&nf_erro=' . rawurlencode($avNf) : '');
    } elseif ($acao === 'whatsapp' || $acao === 'whatsapp_nf') {
        [$env, $av, $reserva] = cobranca_whatsapp($cid, $acao === 'whatsapp_nf' ? 'nf' : 'cobranca', $aid);
        if ($env) $vai('whatsapp', $cid);
        $erro[] = $av ?: 'A mensagem ficou na fila do WhatsApp.'; $id = $cid;
    } elseif ($acao === 'nf_pdf' || $acao === 'nf_pdf_reenviar') {
        $f = $_FILES['nf_arquivo'] ?? null;
        $e = null;
        if ($acao === 'nf_pdf') {
            if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) $e = 'Escolha o PDF da nota.';
            elseif ($f['error'] !== UPLOAD_ERR_OK) $e = in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'O PDF passa de 5 MB.' : 'Falha ao receber o arquivo.';
            else $e = nf_pdf_guardar($cid, $f['tmp_name'], (string)($_POST['nf_numero'] ?? ''));
        }
        if ($e) { $erro[] = $e; $id = $cid; }
        else {
            [$env, $av] = nf_pdf_enviar($cid, (string)($_POST['para'] ?? ''), $aid);
            if ($env) $vai('nf_pdf_enviada', $cid);
            $erro[] = ($acao === 'nf_pdf' ? 'PDF guardado, mas não enviado: ' : '') . $av; $id = $cid;
        }
    } elseif ($acao === 'atualizar') {
        if ($e = cobranca_atualizar($cid)) { $erro[] = $e; $id = $cid; } else { asaas_depois_de_pago($cid, ''); $vai('atualizada', $cid); }
    } elseif ($acao === 'cancelar') {
        if ($e = cobranca_cancelar($cid, $aid)) { $erro[] = $e; $id = $cid; } else $vai('cancelada', $cid);
    } elseif ($acao === 'receber') {
        if ($e = cobranca_receber_por_fora($cid, (string)($_POST['data'] ?? ''), $aid)) { $erro[] = $e; $id = $cid; } else $vai('recebida', $cid);
    } elseif ($acao === 'nf') {
        if ($e = nf_emitir($cid, $aid)) { $erro[] = $e; $id = $cid; } else $vai('nf', $cid);
    } elseif ($acao === 'assinar') {
        [$sid, $erro] = assinatura_criar($_POST, $aid);
        if ($sid) $vai('assinatura', 0, '&ver=assinaturas#assinaturas');
        $_GET['ver'] = 'assinaturas';
    } elseif ($acao === 'assinatura_valor') {
        if ($e = assinatura_alterar_valor((int)$_POST['assinatura'], (string)($_POST['valor'] ?? ''), $aid)) { $erro[] = $e; $_GET['ver'] = 'assinaturas'; }
        else $vai('assinatura_valor', 0, '&ver=assinaturas#assinaturas');
    } elseif ($acao === 'assinatura_cancelar') {
        if ($e = assinatura_cancelar((int)$_POST['assinatura'], $aid)) { $erro[] = $e; $_GET['ver'] = 'assinaturas'; }
        else $vai('assinatura_cancelada', 0, '&ver=assinaturas#assinaturas');
    }
}
$MSG = ['criada' => 'Cobrança criada no Asaas.', 'repetida' => 'Esta cobrança acabou de ser criada (clique repetido): nada foi gerado nem enviado de novo.', 'whatsapp' => 'Enviada pelo WhatsApp.', 'atualizada' => 'Situação atualizada pelo Asaas.', 'cancelada' => 'Cobrança cancelada.',
    'recebida' => 'Recebimento por fora registrado.', 'recebido' => 'Recebimento registrado (fora do Asaas).', 'recebido_nf' => 'Recebimento registrado e nota fiscal pedida ao Asaas.', 'nf' => 'Nota fiscal pedida ao Asaas.', 'nf_pdf_enviada' => 'Nota fiscal (PDF) enviada pelo WhatsApp.', 'assinatura' => 'Assinatura criada no Asaas. A primeira mensalidade já está na lista.',
    'assinatura_valor' => 'Valor da assinatura alterado (vale também para a mensalidade em aberto).', 'assinatura_cancelada' => 'Assinatura cancelada no Asaas.'];
$clinicas = clinicas_listar('', true);

if ($id) {
    $c = cobranca_por_id($id);
    if (!$c) { http_response_code(404); painel_inicio('Cobrança', $admin); echo aviso('Cobrança não encontrada.'); painel_fim(); exit; }
    $pix = asaas_configurado() ? cobranca_pix($c) : null;
    $aberta = in_array($c['status'], ASAAS_ABERTOS, true);
    painel_inicio('Cobrança', $admin); ?>
<p class="voltar"><a href="cobrancas.php">← Cobranças</a></p>
<h1><?= h(brl_painel((int)$c['valor_centavos'])) ?> · <?= h($c['clinica_nome']) ?> <?= cob_status($c) ?></h1>
<?= !$erro && isset($MSG[$ok]) ? aviso($MSG[$ok] . (isset($_GET['wa']) ? ($_GET['wa'] === '1' ? ' Enviada também pelo WhatsApp.' : ' O WhatsApp não foi enviado: use o botão abaixo.') : ''), 'ok') : '' ?>
<?php foreach ($erro as $e) echo aviso($e); ?>
<?php if (!empty($_GET['nf_erro'])) echo aviso('A nota não foi emitida: ' . mb_substr((string)$_GET['nf_erro'], 0, 300) . ' Corrija e use "Emitir nota fiscal".', 'alerta'); ?>
<?php if ($reserva !== ''): ?><p class="aviso aviso--alerta"><a class="btn btn--line btn--sm" id="cob-wa-reserva" href="<?= h($reserva) ?>" target="_blank" rel="noopener">Enviar pelo meu WhatsApp</a> (abre a conversa com a mensagem pronta)</p><?php endif; ?>
<div class="grade2">
<section class="cartao">
  <h2>Dados</h2>
  <dl class="chave">
    <dt>Referente a</dt><dd><?= h($c['descricao']) ?></dd>
    <?php if ($c['atendimento_id']): ?><dt>Atendimento</dt><dd><a href="atendimentos.php?id=<?= (int)$c['atendimento_id'] ?>"><?= h($c['atendimento_numero']) ?></a></dd><?php endif; ?>
    <?php if ($c['assinatura_id']): ?><dt>Origem</dt><dd>Mensalidade da assinatura</dd><?php endif; ?>
    <?php if ($c['asaas_id']): ?><dt>Vencimento</dt><dd><?= h(date('d/m/Y', strtotime($c['vencimento']))) ?></dd>
    <dt>Forma</dt><dd><?= h(ASAAS_FORMAS[$c['forma']] ?? $c['forma']) ?></dd>
    <?php else: ?><dt>Forma</dt><dd>Recebido fora do Asaas</dd><?php endif; ?>
    <?php if ($c['pago_em']): ?><dt>Pago em</dt><dd><?= h(date('d/m/Y', strtotime($c['pago_em']))) ?></dd><?php endif; ?>
    <dt>Nota fiscal</dt><dd id="cob-nf"><?= cob_nf($c) ?: '—' ?><?= $c['nf_erro'] !== '' ? ' <small class="dica">(' . h($c['nf_erro']) . ')</small>' : '' ?></dd>
    <?php if ($c['wa_enviado_em']): ?><dt>WhatsApp</dt><dd>enviada em <?= h(date('d/m/Y H:i', strtotime($c['wa_enviado_em']))) ?></dd><?php endif; ?>
  </dl>
  <div class="acoes">
    <?php if ($c['link']): ?><a class="btn btn--gold" href="<?= h($c['link']) ?>" target="_blank" rel="noopener" id="cob-link">Abrir link de pagamento</a><?php endif; ?>
    <?php if ($c['boleto_url']): ?><a class="btn btn--line" href="<?= h($c['boleto_url']) ?>" target="_blank" rel="noopener">Boleto (PDF)</a><?php endif; ?>
    <?php if ($aberta): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="whatsapp"><input type="hidden" name="cobranca" value="<?= $id ?>"><button class="btn btn--line" id="cob-whatsapp"><?= $c['wa_enviado_em'] ? 'Reenviar' : 'Enviar' ?> no WhatsApp</button></form><?php endif; ?>
    <?php if ($c['nf_status'] === 'AUTHORIZED'): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="whatsapp_nf"><input type="hidden" name="cobranca" value="<?= $id ?>"><button class="btn btn--line">Enviar a nota no WhatsApp</button></form><?php endif; ?>
    <?php if ($c['asaas_id']): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="atualizar"><input type="hidden" name="cobranca" value="<?= $id ?>"><button class="btn btn--line">Atualizar situação</button></form><?php endif; ?>
    <?php if (in_array($c['status'], ASAAS_PAGOS, true) && ($c['nf_id'] === '' || in_array($c['nf_status'], ['ERROR', 'CANCELED'], true))): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="nf"><input type="hidden" name="cobranca" value="<?= $id ?>"><button class="btn btn--line" id="cob-nf-emitir">Emitir nota fiscal</button></form><?php endif; ?>
  </div>
  <?php if ($aberta): ?>
  <details class="cob-mais"><summary>Recebido por fora ou cancelar</summary>
    <form method="post" class="form form--linha"><?= csrf_campo() ?><input type="hidden" name="acao" value="receber"><input type="hidden" name="cobranca" value="<?= $id ?>">
      <label>Recebido em<input type="date" name="data" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label><button class="btn btn--line">Registrar recebimento</button></form>
    <form method="post" class="confirmar" data-pergunta="Cancelar esta cobrança no Asaas? O link de pagamento deixa de funcionar."><?= csrf_campo() ?><input type="hidden" name="acao" value="cancelar"><input type="hidden" name="cobranca" value="<?= $id ?>"><button class="btn btn--perigo" id="cob-cancelar">Cancelar cobrança</button></form>
  </details>
  <?php endif; ?>
</section>
<?php $nfDest = cobranca_destinos_nf($c); $nfTem = nf_pdf_caminho($c) !== null; $nfPara = isset($nfDest['dentista']) ? 'dentista' : 'clinica'; ?>
<section class="cartao" id="nf-pdf">
  <h2>Nota fiscal (PDF)</h2>
  <p class="dica">Para nota emitida fora do painel (Portal Nacional ou tela do Asaas): suba o PDF e envie. Ele fica guardado e a clínica baixa pelo portal.</p>
  <?php if ($nfTem): ?><p id="nf-guardada"><a class="btn btn--line btn--sm" id="nf-baixar" href="cobrancas.php?nf_pdf=<?= $id ?>">Baixar <?= h(nf_pdf_nome($c)) ?></a>
    <?= $c['nf_enviada_em'] !== '' ? ' <span class="dica">enviada pelo WhatsApp em ' . h(date('d/m/Y H:i', strtotime($c['nf_enviada_em']))) . '</span>' : ' <span class="dica">ainda não enviada</span>' ?></p><?php endif; ?>
  <?php if (!$nfDest): ?><p class="aviso aviso--alerta">Nem o dentista do caso nem a clínica têm WhatsApp cadastrado: o PDF fica guardado, mas não dá para enviar.</p><?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="form" id="nf-pdf-form"><?= csrf_campo() ?><input type="hidden" name="cobranca" value="<?= $id ?>">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= NF_PDF_MAX ?>">
    <label>PDF da nota (DANFSe)<input type="file" name="nf_arquivo" id="nf-arquivo" accept="application/pdf,.pdf"></label>
    <label>Nº da nota (opcional)<input name="nf_numero" id="nf-numero" maxlength="30" inputmode="numeric" value="<?= h($c['nf_numero']) ?>"></label>
    <?php if ($nfDest): ?><fieldset class="largo nf-para"><legend>Enviar para</legend>
      <?php foreach (['dentista' => 'Dentista do caso', 'clinica' => 'Clínica'] as $k => $rot) if (isset($nfDest[$k])): ?>
        <label class="check"><input type="radio" name="para" value="<?= $k ?>" id="nf-para-<?= $k ?>"<?= $nfPara === $k ? ' checked' : '' ?>> <?= h($rot) ?>: <?= h($nfDest[$k][2]) ?> · <?= h(telefone_formatado($nfDest[$k][0])) ?></label>
      <?php endif; ?></fieldset><?php endif; ?>
    <div class="largo acoes"><button class="btn btn--gold" name="acao" value="nf_pdf" id="nf-enviar"><?= $nfTem ? 'Trocar o PDF e enviar' : 'Enviar nota no WhatsApp' ?></button>
      <?php if ($nfTem && $nfDest): ?><button class="btn btn--line" name="acao" value="nf_pdf_reenviar" id="nf-reenviar" formnovalidate>Reenviar a nota guardada</button><?php endif; ?></div>
  </form>
</section>
<section class="cartao">
  <h2>Pix</h2>
  <?php if ($pix): ?>
    <?php if ($pix['imagem'] !== ''): ?><img class="cob-qr" id="cob-qr" src="data:image/png;base64,<?= h($pix['imagem']) ?>" alt="QR Code Pix da cobrança" width="220" height="220"><?php endif; ?>
    <label class="dica">Pix copia e cola<textarea readonly rows="4" id="cob-pix" class="cob-pix"><?= h($pix['copia_cola']) ?></textarea></label>
    <button type="button" class="btn btn--line btn--sm" data-copiar="cob-pix">Copiar código</button>
  <?php elseif ($aberta && $c['forma'] === 'CREDIT_CARD'): ?><p class="vazio">Cobrança no cartão: o cliente paga pelo link.</p>
  <?php elseif (!$c['asaas_id']): ?><p class="vazio">Recebido fora do Asaas: não há Pix.</p>
  <?php elseif ($aberta): ?><p class="vazio">O Asaas não devolveu o QR Code agora. Confira se a conta tem chave Pix cadastrada.</p>
  <?php else: ?><p class="vazio">Sem Pix: a cobrança não está em aberto.</p><?php endif; ?>
</section>
</div>
<?php painel_fim(); exit;
}

// ---------- Lista ----------
$ver = (string)($_GET['ver'] ?? '');
$f = ['situacao' => (string)($_GET['situacao'] ?? ''), 'clinica' => (int)($_GET['clinica'] ?? 0)];
$novaAtd = !empty($_GET['atendimento']) ? atendimento_por_id((int)$_GET['atendimento']) : null;
$r = cobrancas_resumo();
painel_inicio('Cobranças', $admin); ?>
<span class="ag-eyebrow">COMERCIAL</span>
<div class="ag-header"><h1>Cobranças</h1>
  <nav class="abas"><a href="cobrancas.php"<?= $ver !== 'assinaturas' ? ' class="ativo"' : '' ?>>Cobranças</a><a href="cobrancas.php?ver=assinaturas#assinaturas"<?= $ver === 'assinaturas' ? ' class="ativo"' : '' ?> id="aba-assinaturas">Assinaturas</a></nav></div>
<?php if (!asaas_configurado()): ?><p class="aviso aviso--alerta">O Asaas ainda não está configurado. <?= !empty($admin['master']) ? '<a href="asaas-config.php">Coloque a chave em Sistema → Asaas.</a>' : 'Peça ao administrador master para colocar a chave.' ?></p><?php endif; ?>
<?= isset($MSG[$ok]) ? aviso($MSG[$ok], 'ok') : '' ?>
<?php foreach ($erro as $e) echo aviso($e); ?>
<div class="cob-resumo">
  <div><small>A receber</small><b><?= h(brl_painel($r['a_receber'])) ?></b></div>
  <div><small>Vencido</small><b class="<?= $r['vencido'] ? 'cob-vencido' : '' ?>"><?= h(brl_painel($r['vencido'])) ?></b></div>
  <div><small>Recebido no mês</small><b><?= h(brl_painel($r['recebido_mes'])) ?></b></div>
</div>
<?php if ($ver === 'assinaturas'): $ass = assinaturas_listar(); ?>
<section class="cartao" id="assinaturas">
  <h2>Assinaturas mensais (valor fixo)</h2>
  <?php if (!$ass): ?><p class="vazio">Nenhuma assinatura ainda.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela">
    <thead><tr><th>Clínica</th><th>Valor mensal</th><th>Vence todo dia</th><th>Forma</th><th>Situação</th><th></th></tr></thead><tbody>
    <?php foreach ($ass as $s): ?><tr>
      <td><a href="cobrancas.php?clinica=<?= (int)$s['clinica_id'] ?>"><?= h($s['clinica_nome']) ?></a><br><small class="dica"><?= h($s['descricao']) ?></small></td>
      <td class="nowrap"><?= h(brl_painel((int)$s['valor_centavos'])) ?></td><td><?= (int)$s['dia'] ?></td><td><?= h(ASAAS_FORMAS[$s['forma']] ?? $s['forma']) ?></td>
      <td><span class="status <?= $s['status'] === 'ativa' ? 'status--pago' : 'status--cancelado' ?>"><?= $s['status'] === 'ativa' ? 'ativa' : 'cancelada' ?></span></td>
      <td><?php if ($s['status'] === 'ativa'): ?><div class="acoes-linha">
        <form method="post" class="form--linha cob-valor"><?= csrf_campo() ?><input type="hidden" name="acao" value="assinatura_valor"><input type="hidden" name="assinatura" value="<?= (int)$s['id'] ?>">
          <input name="valor" inputmode="decimal" placeholder="novo valor" aria-label="Novo valor mensal" required><button class="btn btn--line btn--sm">Alterar</button></form>
        <form method="post" class="confirmar" data-pergunta="Cancelar a assinatura de <?= h($s['clinica_nome']) ?> no Asaas? As mensalidades em aberto também são canceladas."><?= csrf_campo() ?><input type="hidden" name="acao" value="assinatura_cancelar"><input type="hidden" name="assinatura" value="<?= (int)$s['id'] ?>"><button class="btn btn--perigo btn--sm">Cancelar</button></form>
      </div><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<section class="cartao">
  <h2>Nova assinatura</h2>
  <p class="dica">O Asaas gera a mensalidade todo mês e, para clínicas com o aceite de WhatsApp, a GR Scan manda sozinha o link e o QR Code Pix. Paga a mensalidade, a nota sai sozinha.</p>
  <form method="post" class="form form--grade" id="form-assinatura"><?= csrf_campo() ?><input type="hidden" name="acao" value="assinar">
    <label>Clínica<select name="clinica_id" required><option value="">—</option><?php foreach ($clinicas as $cl): ?><option value="<?= (int)$cl['id'] ?>"<?= (int)($_POST['clinica_id'] ?? 0) === (int)$cl['id'] ? ' selected' : '' ?>><?= h($cl['nome']) ?></option><?php endforeach; ?></select></label>
    <label>Valor mensal (R$)<input name="valor" inputmode="decimal" required placeholder="1.500,00" value="<?= h($_POST['valor'] ?? '') ?>"></label>
    <label>Vence todo dia<input name="dia" type="number" min="1" max="28" required value="<?= h($_POST['dia'] ?? '10') ?>"></label>
    <label>Primeiro vencimento<input name="inicio" type="date" min="<?= date('Y-m-d') ?>" value="<?= h($_POST['inicio'] ?? '') ?>"><small class="dica">em branco: o próximo dia escolhido</small></label>
    <label>Forma<select name="forma"><?php foreach (ASAAS_FORMAS as $k => $n): ?><option value="<?= $k ?>"<?= ($_POST['forma'] ?? 'UNDEFINED') === $k ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
    <label class="largo">Descrição<input name="descricao" maxlength="200" placeholder="Assinatura mensal de escaneamento intraoral iTero" value="<?= h($_POST['descricao'] ?? '') ?>"></label>
    <div class="acoes largo"><button class="btn btn--gold"<?= asaas_configurado() ? '' : ' disabled' ?>>Criar assinatura</button></div>
  </form>
</section>
<?php else: $lista = cobrancas_listar($f); ?>
<section class="cartao" id="nova">
  <details<?= ($novaAtd && empty($_GET['recebido'])) || ($_POST['acao'] ?? '') === 'nova' ? ' open' : '' ?>><summary class="btn btn--gold" id="cob-nova">+ Nova cobrança</summary>
  <form method="post" class="form form--grade" id="form-cobranca"><?= csrf_campo() ?><input type="hidden" name="acao" value="nova">
    <?php $selCli = (int)($_POST['clinica_id'] ?? ($novaAtd['clinica_id'] ?? 0)); ?>
    <label>Clínica<select name="clinica_id" required><option value="">—</option><?php foreach ($clinicas as $cl): ?><option value="<?= (int)$cl['id'] ?>"<?= $selCli === (int)$cl['id'] ? ' selected' : '' ?>><?= h($cl['nome']) ?></option><?php endforeach; ?></select></label>
    <?php if ($novaAtd): ?><input type="hidden" name="atendimento_id" value="<?= (int)$novaAtd['id'] ?>"><label>Atendimento<input value="<?= h($novaAtd['numero']) ?>" readonly></label><?php endif; ?>
    <label>Valor (R$)<input name="valor" inputmode="decimal" required placeholder="385,00" value="<?= h($_POST['valor'] ?? ($novaAtd && $novaAtd['valor_centavos'] !== null ? number_format((int)$novaAtd['valor_centavos'] / 100, 2, ',', '.') : '')) ?>"></label>
    <label>Vencimento<input name="vencimento" type="date" required min="<?= date('Y-m-d') ?>" value="<?= h($_POST['vencimento'] ?? date('Y-m-d', strtotime('+3 days'))) ?>"></label>
    <label>Forma<select name="forma"><?php foreach (ASAAS_FORMAS as $k => $n): ?><option value="<?= $k ?>"<?= ($_POST['forma'] ?? 'UNDEFINED') === $k ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
    <label class="largo">Descrição<input name="descricao" maxlength="200" placeholder="<?= h($novaAtd ? 'Escaneamento intraoral iTero ' . $novaAtd['numero'] : 'Escaneamento intraoral iTero') ?>" value="<?= h($_POST['descricao'] ?? '') ?>"></label>
    <label class="check largo"><input type="checkbox" name="enviar_whatsapp" value="1"<?= wa_configurado() ? ' checked' : '' ?>> Enviar pelo WhatsApp da GR Scan agora (link e QR Code Pix)</label>
    <div class="acoes largo"><button class="btn btn--gold"<?= asaas_configurado() ? '' : ' disabled' ?>>Gerar cobrança</button></div>
  </form></details>
</section>
<section class="cartao" id="recebido">
  <details<?= !empty($_GET['recebido']) || ($_POST['acao'] ?? '') === 'recebido' ? ' open' : '' ?>><summary class="btn btn--line" id="cob-recebido">Já recebi por fora · registrar e emitir nota</summary>
  <p class="dica">Para pagamento feito fora do Asaas (dinheiro, Pix direto na conta, transferência). Nada é cobrado da clínica: o recebimento fica registrado e a nota fiscal sai pelo Asaas em nome da clínica.</p>
  <form method="post" class="form form--grade" id="form-recebido"><?= csrf_campo() ?><input type="hidden" name="acao" value="recebido">
    <?php $selCli = (int)($_POST['clinica_id'] ?? ($novaAtd['clinica_id'] ?? 0)); ?>
    <label>Clínica<select name="clinica_id" required><option value="">—</option><?php foreach ($clinicas as $cl): ?><option value="<?= (int)$cl['id'] ?>"<?= $selCli === (int)$cl['id'] ? ' selected' : '' ?>><?= h($cl['nome']) ?></option><?php endforeach; ?></select></label>
    <?php if ($novaAtd): ?><input type="hidden" name="atendimento_id" value="<?= (int)$novaAtd['id'] ?>"><label>Atendimento<input value="<?= h($novaAtd['numero']) ?>" readonly></label><?php endif; ?>
    <label>Valor recebido (R$)<input name="valor" inputmode="decimal" required placeholder="385,00" value="<?= h($_POST['valor'] ?? ($novaAtd && $novaAtd['valor_centavos'] !== null ? number_format((int)$novaAtd['valor_centavos'] / 100, 2, ',', '.') : '')) ?>"></label>
    <label>Recebido em<input name="pago_em" type="date" required max="<?= date('Y-m-d') ?>" value="<?= h($_POST['pago_em'] ?? date('Y-m-d')) ?>"></label>
    <label class="largo">Descrição (vai na nota)<input name="descricao" maxlength="200" placeholder="<?= h($novaAtd ? 'Escaneamento intraoral iTero ' . $novaAtd['numero'] : 'Escaneamento intraoral iTero') ?>" value="<?= h($_POST['descricao'] ?? '') ?>"></label>
    <label class="check largo"><input type="checkbox" name="emitir_nf" value="1"<?= ($_POST['acao'] ?? '') !== 'recebido' || !empty($_POST['emitir_nf']) ? ' checked' : '' ?>> Emitir a nota fiscal agora</label>
    <div class="acoes largo"><button class="btn btn--gold" id="recebido-salvar"<?= asaas_configurado() ? '' : ' disabled' ?>>Registrar recebimento</button></div>
  </form></details>
</section>
<form method="get" class="form form--linha filtros">
  <label>Situação<select name="situacao"><?php foreach (['' => 'Todas', 'abertas' => 'Em aberto', 'vencidas' => 'Vencidas', 'pagas' => 'Pagas', 'canceladas' => 'Canceladas'] as $k => $n): ?><option value="<?= $k ?>"<?= $f['situacao'] === $k ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
  <label>Clínica<select name="clinica"><option value="0">Todas</option><?php foreach ($clinicas as $cl): ?><option value="<?= (int)$cl['id'] ?>"<?= $f['clinica'] === (int)$cl['id'] ? ' selected' : '' ?>><?= h($cl['nome']) ?></option><?php endforeach; ?></select></label>
  <button class="btn btn--line">Filtrar</button>
</form>
<section class="cartao">
  <?php if (!$lista): ?><p class="vazio">Nenhuma cobrança<?= $f['situacao'] || $f['clinica'] ? ' com esse filtro' : ' ainda' ?>.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela" id="tabela-cobrancas">
    <thead><tr><th>Vencimento</th><th>Clínica</th><th>Referente a</th><th>Valor</th><th>Situação</th><th>Nota</th></tr></thead><tbody>
    <?php foreach ($lista as $c): ?><tr>
      <td class="nowrap"><a href="cobrancas.php?id=<?= (int)$c['id'] ?>"><?= h(date('d/m/Y', strtotime($c['vencimento']))) ?></a></td>
      <td><?= h($c['clinica_nome']) ?></td>
      <td><a href="cobrancas.php?id=<?= (int)$c['id'] ?>"><?= h($c['descricao']) ?></a></td>
      <td class="nowrap"><?= h(brl_painel((int)$c['valor_centavos'])) ?></td>
      <td><?= cob_status($c) ?></td><td><?= cob_nf($c) ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php endif;
painel_fim();
