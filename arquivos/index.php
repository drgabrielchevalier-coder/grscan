<?php
/* Página pública dos arquivos do escaneamento: /arquivos/?t=<código>. Sem login; o código vale 30 dias. */
require __DIR__ . '/../app/visualizador.php'; // já traz o arquivos.php
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self'; script-src 'none'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'");

$codigo = (string)($_GET['t'] ?? '');
arquivos_limpar_vencidos();
[$l, $motivo] = link_validar($codigo);
$arquivos = $l ? arquivos_do_atendimento((int)$l['atendimento_id']) : [];
if (!$l) http_response_code($motivo === 'invalido' ? 404 : 410);
$wa = 'https://wa.me/' . GRSCAN_WHATSAPP . '?text=' . rawurlencode('Olá! Preciso de um novo link para baixar os arquivos do escaneamento.');
?><!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="referrer" content="no-referrer">
  <title>Arquivos do escaneamento · GR Scan</title>
  <!-- Prévia do link no WhatsApp: só texto genérico, nunca dados do paciente ou do atendimento (LGPD). -->
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="GR Scan">
  <meta property="og:title" content="Arquivos do escaneamento · GR Scan">
  <meta property="og:description" content="Os arquivos do escaneamento intraoral iTero estão prontos para download.">
  <meta property="og:image" content="https://grscan.implantstore.com.br/assets/arquivos-og.jpg?v=1">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:type" content="image/jpeg">
  <meta property="og:image:alt" content="GR Scan — arquivos do escaneamento prontos para download">
  <meta name="twitter:card" content="summary_large_image">
  <link rel="icon" href="../assets/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="arquivos.css?v=2">
</head>
<body>
  <a class="marca" href="../"><img src="../assets/logo.svg" alt="" width="42" height="38"><span>GR SCAN<small>DIGITAL SCAN</small></span></a>
  <main class="caixa">
<?php if (!$l): ?>
    <h1 id="indisponivel">Link indisponível</h1>
    <p class="aviso"><?= $motivo === 'vencido' ? 'Este link venceu.' : ($motivo === 'cancelado' ? 'Este link foi cancelado.' : 'Este link não existe ou está incompleto. Confira se copiou o endereço inteiro.') ?>
      Fale com a GR Scan para receber um novo link.</p>
    <p><a class="btn" href="<?= h($wa) ?>" rel="noopener">Falar no WhatsApp</a></p>
<?php else: ?>
    <h1>Arquivos do escaneamento</h1>
    <p class="sub">Os arquivos estão prontos para download.</p>
    <dl>
      <dt>Clínica</dt><dd><?= h($l['clinica_nome']) ?></dd>
      <?php if ($l['dentista_nome']): ?><dt>Dentista</dt><dd><?= h($l['dentista_nome']) ?></dd><?php endif; ?>
      <dt>Atendimento</dt><dd><?= h($l['numero']) ?> · <?= h(data_br($l['data_hora'])) ?></dd>
      <?php if (trim($l['paciente_ref']) !== ''): ?><dt>Paciente</dt><dd><?= h($l['paciente_ref']) ?></dd><?php endif; ?>
      <dt>Link válido até</dt><dd><?= h(data_br($l['vence_em'])) ?></dd>
    </dl>
    <?php if (!$arquivos): ?><p class="aviso">Os arquivos deste atendimento não estão mais disponíveis. Fale com a GR Scan.</p><?php else: ?>
    <?php if (ver_arquivos_3d($arquivos)): ?><p class="ver3d"><a class="btn" href="ver.php?t=<?= h(rawurlencode($codigo)) ?>">Ver em 3D</a></p><?php endif; ?>
    <ul class="lista">
      <?php foreach ($arquivos as $f): ?>
      <li><span class="nome"><?= h($f['nome']) ?></span><span class="tam"><?= tamanho_legivel((int)$f['tamanho']) ?></span>
        <a class="btn" href="baixar.php?t=<?= h(rawurlencode($codigo)) ?>&amp;f=<?= (int)$f['id'] ?>" download>Baixar</a></li>
      <?php endforeach; ?>
    </ul><?php endif; ?>
<?php endif; ?>
  </main>
  <p class="rodape">GR Scan · escaneamento intraoral iTero · <a href="<?= h($wa) ?>" rel="noopener">WhatsApp (21) 99211-4630</a></p>
</body>
</html>
