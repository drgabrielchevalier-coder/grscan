<?php
/* Arquivos do escaneamento: envio em partes, guarda fora do public_html, apagados após 90 dias,
   e link de download sem login (o banco guarda só o hash do código). */
declare(strict_types=1);
require_once __DIR__ . '/atendimentos.php';

const ARQ_EXTENSOES = ['zip', 'stl', 'ply', 'obj', 'pdf', 'jpg', 'jpeg', 'png'];
const ARQ_MAX_BYTES = 500 * 1024 * 1024;
const ARQ_PARTE_BYTES = 2 * 1024 * 1024;
const ARQ_DIAS = 90;
const LINK_DIAS = 30;
const GRSCAN_WHATSAPP = '5521992114630';

function pasta_arquivos(): string {
    $p = pasta_dados() . '/arquivos';
    if (!is_dir($p . '/_partes') && !@mkdir($p . '/_partes', 0700, true) && !is_dir($p . '/_partes')) {
        throw new RuntimeException('Não foi possível criar a pasta de arquivos.');
    }
    return $p;
}

function data_mais_dias(int $dias): string { return date('Y-m-d H:i:s', time() + $dias * 86400); }

function tamanho_legivel(int $b): string {
    if ($b >= 1073741824) return number_format($b / 1073741824, 1, ',', '.') . ' GB';
    if ($b >= 1048576) return number_format($b / 1048576, 1, ',', '.') . ' MB';
    if ($b >= 1024) return number_format($b / 1024, 0, ',', '.') . ' KB';
    return $b . ' B';
}

/* Nome mostrado ao baixar: sem pastas, sem caracteres de controle, até 120 caracteres (mantém a extensão) */
function arquivo_nome_limpo(string $nome): string {
    $nome = preg_replace('/[\x00-\x1F\x7F"\\\\\/:*?<>|]+/u', '', basename(str_replace('\\', '/', $nome))) ?? '';
    $nome = trim($nome, " .");
    if (mb_strlen($nome) > 120) {
        $ext = pathinfo($nome, PATHINFO_EXTENSION);
        $nome = mb_substr(pathinfo($nome, PATHINFO_FILENAME), 0, 110) . ($ext !== '' ? '.' . $ext : '');
    }
    return $nome;
}

function arquivo_extensao(string $nome): string { return strtolower(pathinfo($nome, PATHINFO_EXTENSION)); }

/* ---------- Envio em partes ---------- */

function upload_meta_caminho(string $uid): ?string {
    if (!preg_match('/^[a-f0-9]{32}$/', $uid)) return null;
    return pasta_arquivos() . '/_partes/' . $uid;
}

function upload_meta(string $uid): ?array {
    $p = upload_meta_caminho($uid);
    if (!$p || !is_file("$p.json")) return null;
    $m = json_decode((string)file_get_contents("$p.json"), true);
    return is_array($m) ? $m : null;
}

/* Começa um envio: confere atendimento, tipo e tamanho. Devolve [id do envio, erro] */
function upload_iniciar(int $atendimentoId, string $nome, $tamanho, int $adminId): array {
    $a = atendimento_por_id($atendimentoId);
    if (!$a) return [null, 'Atendimento não encontrado.'];
    $nome = arquivo_nome_limpo($nome);
    if ($nome === '' || !in_array(arquivo_extensao($nome), ARQ_EXTENSOES, true)) {
        return [null, 'Tipo de arquivo não aceito. Envie .zip, .stl, .ply, .obj, .pdf, .jpg ou .png.'];
    }
    $tamanho = inteiro_ou_null(is_string($tamanho) || is_int($tamanho) ? $tamanho : null);
    if ($tamanho === null || $tamanho <= 0) return [null, 'Arquivo vazio.'];
    if ($tamanho > ARQ_MAX_BYTES) return [null, 'Arquivo maior que 500 MB.'];
    $uid = bin2hex(random_bytes(16));
    $p = upload_meta_caminho($uid);
    file_put_contents("$p.part", '');
    file_put_contents("$p.json", json_enc([
        'atendimento_id' => $atendimentoId, 'nome' => $nome, 'tamanho' => $tamanho, 'recebido' => 0,
        'proxima' => 0, 'ultima' => 0, 'admin_id' => $adminId, 'criado_em' => agora(),
    ]), LOCK_EX);
    return [$uid, null];
}

/* Recebe a parte $indice (0, 1, 2…). Só aceita a próxima na ordem; reenviar a anterior (nova tentativa) não duplica. */
function upload_parte(string $uid, $indice, string $dados): array {
    $m = upload_meta($uid);
    if (!$m) return [false, 'Envio não encontrado. Comece de novo.'];
    $indice = inteiro_ou_null($indice);
    $n = strlen($dados);
    if ($indice !== null && $indice === $m['proxima'] - 1 && $n === $m['ultima']) return [true, null];
    if ($indice !== $m['proxima']) return [false, 'Parte fora de ordem.'];
    if ($n === 0 || $n > ARQ_PARTE_BYTES) return [false, 'Parte com tamanho inválido.'];
    if ($m['recebido'] + $n > $m['tamanho']) return [false, 'O arquivo ficou maior do que o informado.'];
    $p = upload_meta_caminho($uid);
    if (file_put_contents("$p.part", $dados, FILE_APPEND | LOCK_EX) !== $n) return [false, 'Falha ao gravar a parte.'];
    $m['recebido'] += $n; $m['proxima']++; $m['ultima'] = $n;
    file_put_contents("$p.json", json_enc($m), LOCK_EX);
    return [true, null];
}

/* Fecha o envio: confere o tamanho, calcula o sha256 e guarda em arquivos/<atendimento>/. Devolve [id do arquivo, erro] */
/* Confere o conteúdo real do arquivo (não só a extensão). zip/pdf/jpg/png têm assinatura fixa no começo;
   stl/ply/obj não têm assinatura obrigatória, então só recusamos o que é claramente programa ou página. */
function arquivo_conteudo_valido(string $caminho, string $ext): bool {
    $h = (string)@file_get_contents($caminho, false, null, 0, 1024);
    if ($h === '') return false;
    $ext = strtolower($ext);
    $fixas = ['zip' => ["PK\x03\x04", "PK\x05\x06"], 'pdf' => ['%PDF-'], 'jpg' => ["\xFF\xD8\xFF"], 'jpeg' => ["\xFF\xD8\xFF"], 'png' => ["\x89PNG\r\n\x1A\n"]];
    if (isset($fixas[$ext])) {
        foreach ($fixas[$ext] as $a) if (str_starts_with($h, $a)) return true;
        return false;
    }
    if (str_starts_with($h, 'MZ') || str_starts_with($h, "\x7FELF") || str_starts_with($h, '#!') || str_starts_with($h, "\xCA\xFE\xBA\xBE")) return false;
    return !preg_match('/<\?php|<script|<html|<!doctype html/i', $h);
}

function upload_concluir(string $uid, int $adminId): array {
    $m = upload_meta($uid);
    if (!$m) return [null, 'Envio não encontrado. Comece de novo.'];
    $p = upload_meta_caminho($uid);
    clearstatcache();
    if ($m['recebido'] !== $m['tamanho'] || filesize("$p.part") !== $m['tamanho']) {
        return [null, 'O arquivo chegou incompleto. Envie de novo.'];
    }
    if (!arquivo_conteudo_valido("$p.part", arquivo_extensao($m['nome']))) {
        upload_cancelar($uid);
        return [null, 'O conteúdo do arquivo não corresponde ao tipo (' . arquivo_extensao($m['nome']) . '). Confira se é o arquivo certo.'];
    }
    $atd = (int)$m['atendimento_id'];
    $pasta = pasta_arquivos() . '/' . $atd;
    if (!is_dir($pasta) && !@mkdir($pasta, 0700, true) && !is_dir($pasta)) return [null, 'Não foi possível criar a pasta do atendimento.'];
    $rel = $atd . '/' . bin2hex(random_bytes(12)) . '.' . arquivo_extensao($m['nome']);
    $sha = hash_file('sha256', "$p.part");
    if (!rename("$p.part", pasta_arquivos() . '/' . $rel)) return [null, 'Falha ao guardar o arquivo.'];
    @unlink("$p.json");
    db()->prepare('INSERT INTO arquivos (atendimento_id, nome, caminho, tamanho, sha256, admin_id, criado_em, apagar_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$atd, $m['nome'], $rel, $m['tamanho'], $sha, $adminId, agora(), data_mais_dias(ARQ_DIAS)]);
    $id = (int)db()->lastInsertId();
    auditar($adminId, 'arquivo_enviado', ['atendimento_id' => $atd, 'arquivo_id' => $id, 'nome' => $m['nome'], 'tamanho' => $m['tamanho']]);
    return [$id, null];
}

function upload_cancelar(string $uid): void {
    $p = upload_meta_caminho($uid);
    if ($p) { @unlink("$p.part"); @unlink("$p.json"); }
}

/* ---------- Arquivos guardados ---------- */

function arquivos_do_atendimento(int $atendimentoId): array {
    $st = db()->prepare('SELECT f.*, (SELECT COUNT(*) FROM downloads d WHERE d.arquivo_id = f.id) AS n_downloads
        FROM arquivos f WHERE atendimento_id = ? AND apagado_em IS NULL ORDER BY id');
    $st->execute([$atendimentoId]);
    return $st->fetchAll();
}

function arquivo_por_id(int $id): ?array {
    $st = db()->prepare('SELECT * FROM arquivos WHERE id = ? AND apagado_em IS NULL');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function arquivo_caminho_completo(array $f): string { return pasta_arquivos() . '/' . $f['caminho']; }

function arquivo_excluir(int $id, ?int $adminId): bool {
    $f = arquivo_por_id($id);
    if (!$f) return false;
    @unlink(arquivo_caminho_completo($f));
    db()->prepare('UPDATE arquivos SET apagado_em = ? WHERE id = ?')->execute([agora(), $id]);
    if ($adminId) auditar($adminId, 'arquivo_excluido', ['atendimento_id' => (int)$f['atendimento_id'], 'arquivo_id' => $id, 'nome' => $f['nome']]);
    return true;
}

/* Apaga os arquivos vencidos (90 dias) e envios abandonados há mais de 1 dia. Devolve quantos arquivos apagou. */
function arquivos_limpar_vencidos(): int {
    $st = db()->prepare('SELECT id FROM arquivos WHERE apagado_em IS NULL AND apagar_em < ?');
    $st->execute([agora()]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) if (arquivo_excluir((int)$id, null)) $n++;
    foreach (glob(pasta_arquivos() . '/_partes/*') ?: [] as $f) {
        if (is_file($f) && filemtime($f) < time() - 86400) @unlink($f);
    }
    return $n;
}

/* ---------- Link de download ---------- */

function link_codigo_hash(string $codigo): string { return hash('sha256', $codigo); }

/* Cria o link (vale 30 dias). Devolve [código em texto (só agora), erro]. Se o atendimento estava "realizado", passa a "arquivos enviados". */
function link_gerar(int $atendimentoId, int $adminId): array {
    $a = atendimento_por_id($atendimentoId);
    if (!$a) return [null, 'Atendimento não encontrado.'];
    if (!arquivos_do_atendimento($atendimentoId)) return [null, 'Envie pelo menos um arquivo antes de gerar o link.'];
    $codigo = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    db()->prepare('INSERT INTO links_download (atendimento_id, codigo_hash, admin_id, criado_em, vence_em) VALUES (?, ?, ?, ?, ?)')
        ->execute([$atendimentoId, link_codigo_hash($codigo), $adminId, agora(), data_mais_dias(LINK_DIAS)]);
    auditar($adminId, 'link_gerado', ['atendimento_id' => $atendimentoId, 'link_id' => (int)db()->lastInsertId()]);
    if ($a['status'] === 'realizado') atendimento_mudar_status($atendimentoId, 'arquivos_enviados', $adminId, 'Link de download gerado.');
    return [$codigo, null];
}

/* Confere o código. Devolve [link com dados do atendimento, motivo] — motivo: invalido, vencido ou cancelado */
function link_validar(string $codigo): array {
    if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $codigo)) return [null, 'invalido'];
    $st = db()->prepare('SELECT l.*, t.numero, t.data_hora, t.paciente_ref, t.status, c.nome AS clinica_nome, d.nome AS dentista_nome
        FROM links_download l JOIN atendimentos t ON t.id = l.atendimento_id JOIN clinicas c ON c.id = t.clinica_id
        LEFT JOIN dentistas d ON d.id = t.dentista_id WHERE l.codigo_hash = ? AND t.excluido_em IS NULL');
    $st->execute([link_codigo_hash($codigo)]);
    $l = $st->fetch();
    if (!$l) return [null, 'invalido'];
    if ($l['cancelado_em'] !== null) return [null, 'cancelado'];
    if ($l['vence_em'] < agora()) return [null, 'vencido'];
    return [$l, null];
}

function link_cancelar(int $linkId, int $adminId): bool {
    $st = db()->prepare('UPDATE links_download SET cancelado_em = ? WHERE id = ? AND cancelado_em IS NULL');
    $st->execute([agora(), $linkId]);
    if ($st->rowCount()) auditar($adminId, 'link_cancelado', ['link_id' => $linkId]);
    return $st->rowCount() > 0;
}

function links_do_atendimento(int $atendimentoId): array {
    $st = db()->prepare('SELECT l.*, a.nome AS admin_nome, (SELECT COUNT(*) FROM downloads d WHERE d.link_id = l.id) AS n_downloads
        FROM links_download l LEFT JOIN admins a ON a.id = l.admin_id WHERE atendimento_id = ? ORDER BY l.id DESC');
    $st->execute([$atendimentoId]);
    return $st->fetchAll();
}

function download_registrar(int $arquivoId, ?int $linkId, string $ip): void {
    db()->prepare('INSERT INTO downloads (arquivo_id, link_id, ip, criado_em) VALUES (?, ?, ?, ?)')
        ->execute([$arquivoId, $linkId, substr($ip, 0, 45), agora()]);
}

function downloads_do_atendimento(int $atendimentoId): array {
    $st = db()->prepare('SELECT d.*, f.nome FROM downloads d JOIN arquivos f ON f.id = d.arquivo_id
        WHERE f.atendimento_id = ? ORDER BY d.id DESC LIMIT 50');
    $st->execute([$atendimentoId]);
    return $st->fetchAll();
}

/* ---------- WhatsApp ---------- */

function data_br(string $dataHora): string {
    $t = strtotime($dataHora);
    return $t ? date('d/m/Y', $t) : '';
}

/* Mensagem pronta para o dentista/clínica: tom formal, sem emojis (alguns WhatsApp mostram "�"),
   com atendimento, paciente (só iniciais), scan bodies e o link */
function mensagem_whatsapp_arquivos(array $a, array $itens, string $url, string $vence): string {
    $dent = trim((string)($a['dentista_nome'] ?? ''));
    if ($dent !== '' && !preg_match('/^dr(a)?\.?\s/iu', $dent)) $dent = 'Dr(a). ' . $dent;
    $l = [$dent !== '' ? "Olá, $dent." : 'Olá, equipe ' . ($a['clinica_nome'] ?? '') . '.', ''];
    $l[] = 'Informamos que os arquivos do escaneamento intraoral estão disponíveis para download.';
    $l[] = '';
    $l[] = '*Atendimento:* ' . $a['numero'];
    $l[] = '*Data do escaneamento:* ' . data_br($a['data_hora']);
    if (!empty($a['clinica_nome'])) $l[] = '*Clínica:* ' . $a['clinica_nome'];
    if (trim((string)$a['paciente_ref']) !== '') $l[] = '*Paciente:* ' . $a['paciente_ref'];
    $sb = [];
    foreach ($itens as $it) {
        $comp = implode(' | ', array_filter([$it['scan_body'], $it['tibase'] !== '' ? 'TiBase ' . $it['tibase'] : '']));
        if ($comp === '' && $it['dente'] === '') continue;
        $sb[] = '• ' . ($it['dente'] !== '' ? 'Dente ' . $it['dente'] . ($comp !== '' ? ': ' : '') : '') . $comp;
    }
    if ($sb) { $l[] = ''; $l[] = '*Componentes (scan bodies):*'; array_push($l, ...$sb); }
    $l[] = '';
    $l[] = '*Download:* ' . $url;
    $l[] = 'Link válido até ' . data_br($vence) . '.';
    $l[] = '';
    $l[] = 'Recomendamos baixar e conferir os arquivos assim que possível. Em caso de dúvida ou necessidade de novo envio, estamos à disposição por este canal.';
    $l[] = '';
    $l[] = 'Atenciosamente,';
    $l[] = '*Equipe GR Scan*';
    $l[] = 'Escaneamento intraoral iTero';
    return implode("\n", $l);
}

function whatsapp_link(string $telefone, string $texto): string {
    return 'https://wa.me/' . preg_replace('/\D/', '', $telefone) . '?text=' . rawurlencode($texto);
}

/* Endereço público do link (/arquivos/?t=…) a partir do domínio desta requisição */
function link_url(string $codigo): string {
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'grscan.implantstore.com.br');
    if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host)) $host = 'grscan.implantstore.com.br';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https' : 'http') . '://' . $host . '/arquivos/?t=' . $codigo;
}

/* Envia o arquivo ao navegador aos poucos, com o nome original */
function arquivo_enviar(array $f): void {
    $p = arquivo_caminho_completo($f);
    if (!is_file($p)) { http_response_code(404); exit('Arquivo não encontrado.'); }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    @set_time_limit(0);
    while (ob_get_level()) ob_end_clean();
    $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $f['nome']);
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($p));
    header("Content-Disposition: attachment; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($f['nome']));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    $h = fopen($p, 'rb');
    while (!feof($h)) { echo fread($h, 1048576); flush(); }
    fclose($h);
}
