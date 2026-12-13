<?php
/* Download de um arquivo pelo link público: confere o código, registra o download e envia o arquivo. */
require __DIR__ . '/../app/arquivos.php';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
[$l] = link_validar((string)($_GET['t'] ?? ''));
$f = $l ? arquivo_por_id((int)($_GET['f'] ?? 0)) : null;
if (!$l || !$f || (int)$f['atendimento_id'] !== (int)$l['atendimento_id']) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Link indisponível. Fale com a GR Scan para receber um novo link.');
}
download_registrar((int)$f['id'], (int)$l['id'], ip_cliente());
arquivo_enviar($f);
