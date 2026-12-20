<?php
/* Página pública de rastreio das guias: /guia/?c=<código> (o QR Code impresso abre aqui). Sem login.
   Mostra só o que não é sigiloso: tipo, nº, código, data, caso nº, clínica, situação e, na guia do motoboy,
   Entrega/Coleta com data e período. Nunca: paciente, valores, telefone, endereço, itens nem observações (LGPD). */
require __DIR__ . '/../app/guias.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'self'; script-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

// Limite contra varredura de códigos: 60 consultas por IP a cada 10 minutos
$bloqueado = false;
if (limite_ativo()) {
    $lock = sys_get_temp_dir() . '/grscan_guia_' . md5(ip_cliente());
    $hist = is_file($lock) ? array_filter(explode(',', (string)@file_get_contents($lock)), fn($t) => (int)$t > time() - 600) : [];
    if (count($hist) >= 60) $bloqueado = true;
    else { $hist[] = time(); @file_put_contents($lock, implode(',', $hist), LOCK_EX); }
}
$codigo = guia_codigo_normalizar((string)($_GET['c'] ?? ''));
$g = !$bloqueado && $codigo !== '' ? guia_por_codigo($codigo) : null;
if ($bloqueado) http_response_code(429);
elseif (!$g) http_response_code(404);
$d = $g['dados'] ?? [];
$sit = $g ? ['valida' => ['Válida', 'ok'], 'substituida' => ['Substituída', 'alerta'], 'cancelada' => ['Cancelada', 'erro']][$g['situacao']] ?? [$g['situacao'], ''] : null;
$painel = $portal = '';
if ($g) {
    $painel = '../admin/' . guia_painel_url($g);
    if ($g['tipo'] === 'extrato') $portal = '../clinica/financeiro.php#extratos';
    elseif ($g['tipo'] !== 'motoboy' && $g['atendimento_id']) $portal = '../clinica/caso.php?id=' . (int)$g['atendimento_id'] . '#comprovantes';
}
$wa = 'https://wa.me/' . GRSCAN_WHATSAPP . '?text=' . rawurlencode('Olá! Quero conferir uma guia da GR Scan' . ($g ? ' (código ' . $g['codigo'] . ')' : '') . '.');
?><!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="referrer" content="no-referrer">
  <title>Conferir guia · GR Scan</title>
  <meta property="og:title" content="Conferir guia · GR Scan">
  <meta property="og:description" content="Confira se uma guia ou comprovante da GR Scan é válido.">
  <link rel="icon" href="../assets/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="guia.css?v=1">
</head>
<body>
  <a class="marca" href="../"><img src="../assets/logo.svg" alt="" width="42" height="38"><span>GR SCAN<small>DIGITAL SCAN</small></span></a>
  <main class="caixa">
<?php if ($bloqueado): ?>
    <h1>Muitas consultas</h1>
    <p class="aviso">Aguarde alguns minutos e tente de novo.</p>
<?php elseif (!$g): ?>
    <h1 id="nao-encontrada">Guia não encontrada</h1>
    <p class="aviso">Confira o código impresso ao lado do QR Code (começa com GR e tem 12 caracteres).</p>
    <form method="get" class="busca"><label>Código da guia<input name="c" maxlength="200" autocomplete="off" placeholder="GR..." value="<?= h((string)($_GET['c'] ?? '') !== '' ? mb_substr((string)$_GET['c'], 0, 200) : '') ?>"></label><button class="btn">Conferir</button></form>
<?php else: ?>
    <p class="eyebrow">Conferência de guia</p>
    <h1><?= h(GUIA_TIPOS[$g['tipo']] ?? 'Guia') ?></h1>
    <p class="situacao situacao--<?= h($sit[1]) ?>" id="situacao"><?= h($sit[0]) ?><?php if ($g['situacao'] === 'substituida' && $g['substituida_por']): ?> pela nº <?= h(guia_numero_fmt((int)$g['substituida_por'])) ?>, mais nova<?php elseif ($g['situacao'] === 'cancelada'): ?>: esta guia não vale mais<?php else: ?>: emitida pela GR Scan<?php endif; ?></p>
    <dl id="dados">
      <dt>Nº</dt><dd><?= h(guia_numero_fmt((int)$g['id'])) ?></dd>
      <dt>Código</dt><dd class="codigo"><?= h($g['codigo']) ?></dd>
      <dt>Gerada em</dt><dd><?= h(date('d/m/Y \à\s H:i', strtotime($g['criado_em']))) ?></dd>
      <?php if ($g['atendimento_numero']): ?><dt>Caso</dt><dd><?= h($g['atendimento_numero']) ?></dd><?php endif; ?>
      <dt>Clínica</dt><dd><?= h($g['clinica_nome']) ?></dd>
      <?php if ($g['tipo'] === 'motoboy'): ?><dt>Visita</dt><dd><?= h(($d['visita_tipo'] ?? '') . ' · ' . ($d['visita'] ?? '')) ?></dd><?php endif; ?>
      <?php if ($g['tipo'] === 'extrato'): ?><dt>Período</dt><dd><?= h($d['periodo'] ?? '') ?></dd><?php endif; ?>
    </dl>
    <p class="dica">Os detalhes ficam só no painel da GR Scan e no portal da clínica, depois do login.</p>
    <p class="acoes"><?php if ($painel): ?><a class="btn" href="<?= h($painel) ?>" id="abrir-painel">Abrir no painel</a><?php endif; ?>
      <?php if ($portal): ?><a class="btn btn--line" href="<?= h($portal) ?>" id="abrir-portal">Abrir no portal</a><?php endif; ?></p>
<?php endif; ?>
  </main>
  <p class="rodape">GR Scan · escaneamento intraoral iTero · <a href="<?= h($wa) ?>" rel="noopener">WhatsApp (21) 99211-4630</a></p>
</body>
</html>
