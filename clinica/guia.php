<?php
/* Portal: PDF de um comprovante (agendamento ou escaneamento) ou de um extrato enviado.
   Só da própria clínica; Dentista só os casos dele; a guia do motoboy nunca (documento de rota). */
require __DIR__ . '/../app/portal.php';
require_once __DIR__ . '/../app/guias.php';
$u = portal_exigir();
$g = guia_por_id((int)($_GET['id'] ?? 0));
$arq = $g && guia_portal_pode($g, $u) ? guia_caminho($g) : null;
if (!$arq) portal_404($u);
portal_auditar($u, 'portal_guia_pdf', ['guia' => (int)$g['id']]);
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . guia_nome_arquivo($g) . '"');
header('Content-Length: ' . filesize($arq));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($arq);
