<?php
/* Asaas (só o master): chave de API cifrada, ambiente, webhook e dados da nota fiscal. */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/asaas.php';
$admin = exigir_master();
$aid = (int)$admin['id'];

$erro = null; $alerta = null; $ok = (string)($_GET['ok'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    if ($acao === 'chave') {
        [$erro, $alerta] = asaas_salvar_chave((string)($_POST['chave'] ?? ''), (string)($_POST['ambiente'] ?? ''), $aid, (string)$admin['email']);
        if (!$erro && !$alerta) { header('Location: asaas-config.php?ok=chave', true, 303); exit; }
    } elseif ($acao === 'webhook') {
        $erro = asaas_registrar_webhook((string)$admin['email']);
        if (!$erro) { header('Location: asaas-config.php?ok=webhook#webhook', true, 303); exit; }
    } elseif ($acao === 'nf') {
        asaas_salvar_nf($_POST, $aid);
        header('Location: asaas-config.php?ok=nf#nf', true, 303); exit;
    }
}

$c = asaas_cfg();
$MSG = ['chave' => 'Chave conferida no Asaas e salva. Webhook cadastrado.', 'webhook' => 'Webhook cadastrado no Asaas.', 'nf' => 'Dados da nota fiscal salvos.'];
painel_inicio('Asaas', $admin); ?>
<span class="ag-eyebrow">SISTEMA</span>
<h1>Asaas · cobranças e nota fiscal</h1>
<p class="dica">Mesma conta do Asaas do Prótea (mesmo CNPJ). Tudo que a GR Scan cria lá é marcado com <b>grscan-</b> e a descrição começa com <b>"GR Scan —"</b>, para não misturar com o Prótea.</p>
<?= isset($MSG[$ok]) ? aviso($MSG[$ok], 'ok') : '' ?>
<?= $erro ? aviso($erro) : '' ?>
<?= $alerta ? aviso($alerta, 'alerta') : '' ?>
<div class="grade2">
<section class="cartao" id="chave">
  <h2>Chave de API</h2>
  <p class="as-situacao">Situação:
    <?php if (asaas_configurado()): ?><span class="status status--ok" id="as-status">conectado</span> · <?= $c['ambiente'] === 'sandbox' ? '<b>sandbox (testes)</b>' : '<b>produção</b>' ?><?= $c['conta'] !== '' ? ' · ' . h($c['conta']) : '' ?>
    <?php else: ?><span class="status status--cancelado" id="as-status">não configurado</span><?php endif; ?></p>
  <form method="post" class="form"><?= csrf_campo() ?><input type="hidden" name="acao" value="chave">
    <label>Chave de API do Asaas<input name="chave" type="password" autocomplete="new-password" maxlength="300" id="as-chave"
      placeholder="<?= $c['chave_fim'] !== '' ? 'guardada (termina em …' . h($c['chave_fim']) . ') — deixe em branco para manter' : 'cole aqui a chave ($aact_prod_…)' ?>"></label>
    <label>Ambiente<select name="ambiente">
      <option value="producao"<?= $c['ambiente'] !== 'sandbox' ? ' selected' : '' ?>>Produção (cobra de verdade)</option>
      <option value="sandbox"<?= $c['ambiente'] === 'sandbox' ? ' selected' : '' ?>>Sandbox (testes)</option></select></label>
    <p class="dica">O ambiente é reconhecido pelo começo da chave (<code>$aact_prod_</code> ou <code>$aact_hmlg_</code>). A chave é conferida no Asaas antes de salvar,
      fica cifrada no servidor do site (fora do Git) e não aparece de novo. Gere em Asaas → Integrações → Chaves de API.</p>
    <div class="acoes"><button class="btn btn--gold" id="as-salvar">Conferir e salvar</button></div>
  </form>
</section>
<section class="cartao" id="webhook">
  <h2>Webhook (avisos de pagamento)</h2>
  <?php if ($c['webhook_id'] !== ''): ?><p><span class="status status--ok">cadastrado</span> no Asaas: os pagamentos e as notas atualizam o painel sozinhos.</p>
  <?php elseif (asaas_configurado()): ?><p><span class="status status--cancelado">não cadastrado</span><?= $c['webhook_erro'] !== '' ? ' · ' . h($c['webhook_erro']) : '' ?></p>
  <?php else: ?><p class="vazio">Salve a chave primeiro: o webhook é cadastrado sozinho.</p><?php endif; ?>
  <?php if (asaas_configurado()): ?>
  <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="webhook"><button class="btn btn--line"><?= $c['webhook_id'] !== '' ? 'Cadastrar de novo' : 'Cadastrar agora' ?></button></form>
  <details><summary>Cadastrar à mão (se o Asaas recusar)</summary>
    <p class="dica">Asaas → Integrações → Webhooks → Adicionar. Eventos de cobrança e de nota fiscal, envio sequencial, API v3.</p>
    <label class="dica">URL<pre class="wa-cron" id="as-webhook-url"><?= h(asaas_webhook_url()) ?></pre></label>
    <label class="dica">Token de autenticação<pre class="wa-cron"><?= h($c['webhook_token']) ?></pre></label>
  </details>
  <?php endif; ?>
</section>
</div>
<section class="cartao" id="nf">
  <h2>Nota fiscal (NFS-e)</h2>
  <p class="dica">A nota é emitida pelo Asaas, no CNPJ da conta, com os dados abaixo. Confira com o contador o código do serviço na prefeitura do Rio.</p>
  <form method="post" class="form form--grade"><?= csrf_campo() ?><input type="hidden" name="acao" value="nf">
    <label class="check largo"><input type="checkbox" name="nf_auto" value="1"<?= (int)$c['nf_auto'] ? ' checked' : '' ?>> Emitir a nota sozinha quando o pagamento for confirmado (Pix, boleto ou cartão)</label>
    <label>Código do serviço municipal<input name="nf_servico_codigo" maxlength="40" value="<?= h($c['nf_servico_codigo']) ?>" placeholder="ex.: 04.03"></label>
    <label>ID do serviço no Asaas (opcional)<input name="nf_servico_id" maxlength="40" value="<?= h($c['nf_servico_id']) ?>" placeholder="se o Asaas listar o serviço da prefeitura"></label>
    <label class="largo">Nome do serviço<input name="nf_servico_nome" maxlength="250" value="<?= h($c['nf_servico_nome']) ?>" placeholder="ex.: Escaneamento intraoral digital"></label>
    <label class="largo">Descrição na nota<input name="nf_descricao" maxlength="500" value="<?= h($c['nf_descricao']) ?>">
      <small class="dica">Campos: {descricao} (da cobrança), {clinica}, {atendimento}</small></label>
    <label>ISS (%)<input name="nf_iss" inputmode="decimal" maxlength="6" value="<?= h(number_format((float)$c['nf_iss'], 2, ',', '')) ?>"></label>
    <div class="acoes largo"><button class="btn btn--gold">Salvar nota fiscal</button></div>
  </form>
</section>
<section class="cartao">
  <h2>WhatsApp e rotina</h2>
  <p>As mensagens de <b>cobrança</b> (com o QR Code Pix) e de <b>nota fiscal emitida</b> são editadas em <a href="whatsapp-config.php#modelos">WhatsApp · conexão → Mensagens automáticas</a>.
    As mensalidades das assinaturas e as notas saem sozinhas para clínicas com o aceite de WhatsApp.</p>
  <p class="dica">O mesmo cron do WhatsApp (a cada 10 minutos) também confere no Asaas as cobranças em aberto e tenta de novo as notas que falharam. Última conferência: <?= $c['rotina_em'] ? h(date('d/m/Y H:i', strtotime($c['rotina_em']))) : 'nunca' ?>.</p>
</section>
<?php painel_fim();
