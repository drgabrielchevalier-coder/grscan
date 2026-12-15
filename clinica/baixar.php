<?php
/* Portal: baixar um arquivo do caso (confere a clínica e o papel; registra o download) */
require __DIR__ . '/../app/portal.php';
$u = portal_exigir();
$f = portal_arquivo((int)($_GET['id'] ?? 0), portal_clinica_id(), portal_dentista_id());
if (!$f || !is_file(arquivo_caminho_completo($f))) portal_404($u);
download_registrar((int)$f['id'], null, ip_cliente());
portal_auditar($u, 'portal_download', ['arquivo' => (int)$f['id'], 'atendimento' => (int)$f['atendimento_id']]);
arquivo_enviar($f);
