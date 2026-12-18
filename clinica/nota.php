<?php
/* Portal: baixar o PDF da nota fiscal guardado pelo painel (só Responsável e Secretaria, só da própria clínica) */
require __DIR__ . '/../app/portal.php';
require_once __DIR__ . '/../app/asaas.php';
$u = portal_exigir('responsavel', 'secretaria');
$c = portal_cobranca((int)($_GET['id'] ?? 0), portal_clinica_id());
$arq = $c ? nf_pdf_caminho($c) : null;
if (!$arq) portal_404($u);
portal_auditar($u, 'portal_nota_pdf', ['cobranca' => (int)$c['id']]);
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . nf_pdf_nome($c) . '"');
header('Content-Length: ' . filesize($arq));
header('X-Content-Type-Options: nosniff');
readfile($arq);
