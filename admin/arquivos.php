<?php
/* Arquivos do escaneamento (painel): envio em partes (JSON), baixar, excluir, gerar e cancelar o link. */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/whatsapp.php';
$admin = exigir_admin();
$aid = (int)$admin['id'];

function responder_json(array $d, int $cod = 200): void {
    http_response_code($cod);
    header('Content-Type: application/json; charset=utf-8');
    echo json_enc($d);
    exit;
}

// Baixar pelo painel (não conta como download do link)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['baixar'])) {
    $f = arquivo_por_id((int)$_GET['baixar']);
    if (!$f) { http_response_code(404); exit('Arquivo não encontrado.'); }
    arquivo_enviar($f);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: atendimentos.php', true, 302); exit; }
csrf_verificar();
$acao = (string)($_GET['acao'] ?? $_POST['acao'] ?? '');

// ---------- Envio em partes (chamado pelo painel.js) ----------
if ($acao === 'iniciar') {
    [$uid, $e] = upload_iniciar((int)($_POST['atendimento'] ?? 0), (string)($_POST['nome'] ?? ''), (string)($_POST['tamanho'] ?? ''), $aid);
    responder_json($uid ? ['ok' => true, 'id' => $uid, 'parte' => ARQ_PARTE_BYTES] : ['ok' => false, 'erro' => $e], $uid ? 200 : 422);
}
if ($acao === 'parte') {
    session_write_close();
    $dados = (string)file_get_contents('php://input', false, null, 0, ARQ_PARTE_BYTES + 1);
    [$ok, $e] = upload_parte((string)($_GET['id'] ?? ''), (string)($_GET['i'] ?? ''), $dados);
    responder_json($ok ? ['ok' => true] : ['ok' => false, 'erro' => $e], $ok ? 200 : 422);
}
if ($acao === 'concluir') {
    [$fid, $e] = upload_concluir((string)($_POST['id'] ?? ''), $aid);
    responder_json($fid ? ['ok' => true, 'arquivo' => $fid] : ['ok' => false, 'erro' => $e], $fid ? 200 : 422);
}
if ($acao === 'cancelar_envio') {
    upload_cancelar((string)($_POST['id'] ?? ''));
    responder_json(['ok' => true]);
}

// ---------- Formulários da ficha ----------
$atd = (int)($_POST['atendimento'] ?? 0);
$volta = fn(string $ok) => header('Location: atendimentos.php?id=' . $atd . '&ok=' . $ok . '#arquivos', true, 303);
if ($acao === 'excluir') {
    $f = arquivo_por_id((int)($_POST['arquivo'] ?? 0));
    if ($f && (int)$f['atendimento_id'] === $atd) arquivo_excluir((int)$f['id'], $aid);
    $volta('arquivo_excluido'); exit;
}
if ($acao === 'gerar_link') {
    [$cod, $e] = link_gerar($atd, $aid);
    if (!$cod) { header('Location: atendimentos.php?id=' . $atd . '&erro=link#arquivos', true, 303); exit; }
    $_SESSION['links'][$atd] = $cod;
    [$lk] = link_validar($cod);
    header('Location: atendimentos.php?id=' . $atd . '&ok=link' . wa_auto('arquivos', $atd, ['{link}' => link_url($cod), '{validade}' => data_br($lk['vence_em'])], $aid) . '#arquivos', true, 303); exit;
}
if ($acao === 'cancelar_link') {
    $st = db()->prepare('SELECT id FROM links_download WHERE id = ? AND atendimento_id = ?');
    $st->execute([(int)($_POST['link'] ?? 0), $atd]);
    if ($lid = $st->fetchColumn()) link_cancelar((int)$lid, $aid);
    unset($_SESSION['links'][$atd]);
    $volta('link_cancelado'); exit;
}
http_response_code(400);
exit('Ação inválida.');
