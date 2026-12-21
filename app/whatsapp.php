<?php
/* WhatsApp da GR Scan pela Evolution API (instância própria, no VPS do Prótea):
   conexão por QR, envio com fila, webhook (mensagens recebidas, entrega, conexão), conversas,
   modelos de mensagem e gatilhos automáticos (agendado, véspera, remarcado, cancelado, arquivos). */
declare(strict_types=1);
require_once __DIR__ . '/lixeira.php';

const WA_TENTATIVAS = 3;
const WA_ANEXO_MAX = 16 * 1024 * 1024;
const WA_EVENTOS = ['QRCODE_UPDATED', 'CONNECTION_UPDATE', 'MESSAGES_UPSERT', 'MESSAGES_UPDATE', 'SEND_MESSAGE'];
const WA_GATILHOS = [
    'agendado' => 'Confirmação do agendamento',
    'vespera' => 'Lembrete na véspera (18h)',
    'remarcado' => 'Atendimento remarcado',
    'cancelado' => 'Atendimento cancelado',
    'arquivos' => 'Arquivos disponíveis (ao gerar o link)',
    'cobranca' => 'Cobrança (link de pagamento e Pix)',
    'nf' => 'Nota fiscal emitida',
    'guia' => 'Guia ou comprovante em PDF (envio pelo painel)',
];
/* Modelos que não dependem de um atendimento (cobranças do Asaas e guias em PDF) */
const WA_GATILHOS_FINANCEIRO = ['cobranca', 'nf', 'guia'];
const WA_CAMPOS = ['{saudacao}', '{dentista}', '{clinica}', '{numero}', '{data}', '{hora}', '{quando}', '{endereco}', '{paciente}', '{componentes}', '{link}', '{validade}', '{data_anterior}',
    '{descricao}', '{valor}', '{vencimento}', '{pagamento}', '{pix}', '{nf}', '{guia}', '{nguia}', '{codigo}'];

function wa_modelos_padrao(): array {
    $ass = "\n\nAtenciosamente,\n*Equipe GR Scan*\nEscaneamento intraoral iTero";
    return [
        'agendado' => "Olá, {saudacao}.\n\nConfirmamos o agendamento do escaneamento intraoral:\n\n*Atendimento:* {numero}\n*Data:* {data} às {hora}\n*Local:* {endereco}\n*Paciente:* {paciente}\n{componentes}\nCaso precise remarcar, basta responder esta mensagem." . $ass,
        'vespera' => "Olá, {saudacao}.\n\nLembramos que o escaneamento intraoral está agendado para {quando}:\n\n*Atendimento:* {numero}\n*Data:* {data} às {hora}\n*Local:* {endereco}\n*Paciente:* {paciente}\n{componentes}\nSe houver qualquer alteração, por favor nos avise por aqui." . $ass,
        'remarcado' => "Olá, {saudacao}.\n\nO escaneamento intraoral foi remarcado:\n\n*Atendimento:* {numero}\n*Nova data:* {data} às {hora}\n*Data anterior:* {data_anterior}\n*Local:* {endereco}\n*Paciente:* {paciente}\n\nQualquer dúvida, estamos à disposição." . $ass,
        'cancelado' => "Olá, {saudacao}.\n\nInformamos que o escaneamento intraoral do atendimento *{numero}* ({data} às {hora}, paciente {paciente}) foi cancelado.\n\nQuando quiser reagendar, basta responder esta mensagem." . $ass,
        'arquivos' => "Olá, {saudacao}.\n\nInformamos que os arquivos do escaneamento intraoral estão disponíveis para download.\n\n*Atendimento:* {numero}\n*Data do escaneamento:* {data}\n*Clínica:* {clinica}\n*Paciente:* {paciente}\n{componentes}\n*Download:* {link}\nLink válido até {validade}.\n\nRecomendamos baixar e conferir os arquivos assim que possível. Em caso de dúvida ou necessidade de novo envio, estamos à disposição por este canal." . $ass,
        'cobranca' => "Olá, {saudacao}.\n\nSegue a cobrança da GR Scan:\n\n*Referente a:* {descricao}\n*Valor:* {valor}\n*Vencimento:* {vencimento}\n\n*Pagar por Pix, boleto ou cartão:* {pagamento}\n{pix}\nApós o pagamento, a nota fiscal é enviada por aqui. Qualquer dúvida, estamos à disposição." . $ass,
        'guia' => "Olá, {saudacao}.\n\nSegue {guia} nº {nguia} ({numero}), em PDF anexo.\n\n*Código de rastreio:* {codigo}\nConfira em {link}" . $ass,
        'nf' => "Olá, {saudacao}.\n\nRecebemos o pagamento de {valor} referente a {descricao}. Obrigado!\n\n*Nota fiscal:* {nf}\n\nQualquer dúvida, estamos à disposição." . $ass,
    ];
}

/* ---------- Configuração e chave cifrada ---------- */

function wa_cfg(): array {
    $r = db()->query('SELECT * FROM wa_config WHERE id = 1')->fetch();
    if ($r) return $r;
    db()->prepare("INSERT INTO wa_config (id, webhook_token, atualizado_em) VALUES (1, ?, ?)")->execute([bin2hex(random_bytes(24)), agora()]);
    return db()->query('SELECT * FROM wa_config WHERE id = 1')->fetch();
}

function wa_cfg_atualizar(array $campos): void {
    $campos['atualizado_em'] = agora();
    wa_cfg();
    db()->prepare('UPDATE wa_config SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($campos))) . ' WHERE id = 1')->execute(array_values($campos));
}

function wa_chave_local(): string {
    $arq = pasta_dados() . '/wa-chave.key';
    if (!is_file($arq)) { file_put_contents($arq, random_bytes(32), LOCK_EX); @chmod($arq, 0600); }
    return (string)file_get_contents($arq);
}

function wa_cifrar(string $txt): string {
    $iv = random_bytes(12); $tag = '';
    $c = openssl_encrypt($txt, 'aes-256-gcm', wa_chave_local(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $c);
}

function wa_decifrar(string $b64): string {
    $raw = base64_decode($b64, true);
    if ($raw === false || strlen($raw) < 29) return '';
    $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', wa_chave_local(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $p === false ? '' : $p;
}

function wa_configurado(): bool { $c = wa_cfg(); return $c['url'] !== '' && $c['chave_cifrada'] !== ''; }
function wa_conectado(): bool { return wa_cfg()['status'] === 'conectado'; }

/* Salva o servidor da Evolution. Chave em branco mantém a atual. Devolve erro ou null. */
function wa_salvar_servidor(string $url, string $chave, int $adminId): ?string {
    $url = rtrim(trim($url), '/');
    if ($url !== '' && !preg_match('~^https?://~i', $url)) $url = 'https://' . $url;
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) return 'Informe a URL da Evolution (ex.: https://evolution.seudominio.com).';
    $campos = ['url' => $url];
    $chave = trim($chave);
    if ($chave !== '') { $campos['chave_cifrada'] = wa_cifrar($chave); $campos['chave_fim'] = substr($chave, -4); }
    elseif (wa_cfg()['chave_cifrada'] === '') return 'Informe a chave global (AUTHENTICATION_API_KEY) da Evolution.';
    if (wa_cfg()['status'] === 'nao_configurado') $campos['status'] = 'desconectado';
    wa_cfg_atualizar($campos);
    auditar($adminId, 'whatsapp_servidor', ['url' => $url, 'chave_trocada' => $chave !== '']);
    return null;
}

/* ---------- HTTP ---------- */

function wa_http(string $metodo, string $caminho, ?array $corpo = null, int $timeout = 20): array {
    $c = wa_cfg();
    if ($c['url'] === '' || $c['chave_cifrada'] === '') return ['ok' => false, 'status' => 0, 'dados' => null, 'erro' => 'WhatsApp não configurado.'];
    $ch = curl_init($c['url'] . '/' . ltrim($caminho, '/'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => $timeout, CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'apikey: ' . wa_decifrar($c['chave_cifrada'])],
    ]);
    if ($corpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_enc($corpo));
    $raw = curl_exec($ch);
    $st = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if (!is_string($raw)) return ['ok' => false, 'status' => $st, 'dados' => null, 'erro' => $err !== '' ? $err : 'Sem resposta da Evolution.'];
    $d = json_decode($raw, true);
    $ok = $st >= 200 && $st < 300;
    $msg = '';
    if (!$ok) {
        $m = is_array($d) ? ($d['response']['message'] ?? $d['message'] ?? $d['error'] ?? '') : '';
        $msg = is_string($m) ? $m : json_enc($m);
        if ($msg === '') $msg = 'HTTP ' . $st;
    }
    return ['ok' => $ok, 'status' => $st, 'dados' => $d, 'erro' => $msg];
}

/* ---------- Conexão ---------- */

function wa_webhook_url(?string $base = null): string {
    $base ??= preg_replace('~/arquivos/\?t=.*$~', '', link_url('x'));
    return rtrim($base, '/') . '/whatsapp/webhook.php?t=' . wa_cfg()['webhook_token'];
}

function wa_extrair_qr(array $d): string {
    foreach ([$d['base64'] ?? null, $d['qrcode']['base64'] ?? null, $d['qrcode'] ?? null, $d['qr']['base64'] ?? null] as $c) {
        if (is_string($c) && $c !== '') return str_starts_with($c, 'data:image') ? $c : 'data:image/png;base64,' . ltrim($c, ',');
    }
    return '';
}

function wa_status_evolution(array $d): string {
    $s = strtolower((string)($d['instance']['state'] ?? $d['state'] ?? ''));
    return in_array($s, ['open', 'connected'], true) ? 'conectado' : (in_array($s, ['close', 'closed'], true) ? 'desconectado' : ($s !== '' ? 'conectando' : ''));
}

/* Cria a instância (ou reaproveita), registra o webhook e pede o QR. Devolve erro ou null. */
function wa_conectar(int $adminId): ?string {
    if (!wa_configurado()) return 'Informe primeiro a URL e a chave da Evolution.';
    $c = wa_cfg();
    $inst = $c['instancia'];
    $hook = ['url' => wa_webhook_url(), 'byEvents' => false, 'base64' => false, 'events' => WA_EVENTOS];
    $cria = wa_http('POST', '/instance/create', ['instanceName' => $inst, 'integration' => 'WHATSAPP-BAILEYS', 'qrcode' => true,
        'groupsIgnore' => true, 'rejectCall' => false, 'alwaysOnline' => false, 'readMessages' => false, 'syncFullHistory' => false, 'webhook' => $hook]);
    $qr = $cria['ok'] && is_array($cria['dados']) ? wa_extrair_qr($cria['dados']) : '';
    if (!$cria['ok']) {
        // Já existe: atualiza o webhook e pede o QR
        $set = wa_http('POST', '/webhook/set/' . rawurlencode($inst), ['webhook' => ['enabled' => true] + $hook]);
        if (!$set['ok'] && $set['status'] === 0) { wa_cfg_atualizar(['erro' => mb_substr($set['erro'], 0, 300)]); return 'Não foi possível falar com a Evolution: ' . $set['erro']; }
    }
    if ($qr === '') {
        $con = wa_http('GET', '/instance/connect/' . rawurlencode($inst));
        if ($con['ok'] && is_array($con['dados'])) $qr = wa_extrair_qr($con['dados']);
        elseif (!$cria['ok']) { wa_cfg_atualizar(['erro' => mb_substr($con['erro'], 0, 300)]); return 'Evolution: ' . $con['erro']; }
    }
    wa_cfg_atualizar(['status' => 'conectando', 'qr' => $qr, 'erro' => '']);
    wa_atualizar_status();
    auditar($adminId, 'whatsapp_conectar', ['instancia' => $inst]);
    return null;
}

/* Consulta a Evolution e atualiza situação, número e perfil */
function wa_atualizar_status(): array {
    if (!wa_configurado()) return wa_cfg();
    $c = wa_cfg();
    $st = wa_http('GET', '/instance/connectionState/' . rawurlencode($c['instancia']), null, 10);
    if (!$st['ok']) {
        if ($st['status'] === 404) wa_cfg_atualizar(['status' => 'desconectado']);
        return wa_cfg();
    }
    $s = is_array($st['dados']) ? wa_status_evolution($st['dados']) : '';
    $campos = [];
    if ($s !== '') $campos['status'] = $s;
    if ($s === 'conectado') {
        $campos['qr'] = '';
        $f = wa_http('GET', '/instance/fetchInstances?instanceName=' . rawurlencode($c['instancia']), null, 10);
        $l = is_array($f['dados']) ? ($f['dados'][0] ?? $f['dados']) : [];
        $l = $l['instance'] ?? $l;
        $num = preg_replace('/\D/', '', (string)($l['number'] ?? $l['ownerJid'] ?? $l['owner'] ?? ''));
        if ($num !== '') $campos['numero'] = wa_numero($num);
        if (!empty($l['profileName'])) $campos['perfil'] = mb_substr((string)$l['profileName'], 0, 80);
    }
    if ($campos) wa_cfg_atualizar($campos);
    return wa_cfg();
}

function wa_desconectar(int $adminId): void {
    if (wa_configurado()) wa_http('DELETE', '/instance/logout/' . rawurlencode(wa_cfg()['instancia']), null, 10);
    wa_cfg_atualizar(['status' => 'desconectado', 'qr' => '', 'numero' => '', 'perfil' => '']);
    auditar($adminId, 'whatsapp_desconectar', []);
}

/* ---------- Números e conversas ---------- */

/* Formato único: 55 + DDD + número, com o 9 nos celulares (o WhatsApp às vezes manda sem) */
function wa_numero(string $n): string {
    $d = preg_replace('/\D/', '', $n) ?? '';
    if (str_starts_with($d, '00')) $d = substr($d, 2);
    if ($d === '') return '';
    if (strlen($d) <= 11 && !str_starts_with($d, '55')) $d = '55' . $d;
    if (strlen($d) === 12 && str_starts_with($d, '55') && in_array($d[4], ['6', '7', '8', '9'], true)) $d = substr($d, 0, 4) . '9' . substr($d, 4);
    return $d;
}

/* Clínica/dentista com este telefone (comparando no formato único) */
function wa_identificar(string $numero): array {
    foreach (db()->query("SELECT id, clinica_id, telefone FROM dentistas WHERE telefone <> '' AND excluido_em IS NULL")->fetchAll() as $d) {
        if (wa_numero($d['telefone']) === $numero) return [(int)$d['clinica_id'], (int)$d['id']];
    }
    foreach (db()->query("SELECT id, telefone FROM clinicas WHERE telefone <> '' AND excluido_em IS NULL")->fetchAll() as $c) {
        if (wa_numero($c['telefone']) === $numero) return [(int)$c['id'], null];
    }
    return [null, null];
}

function wa_conversa(string $numero, string $nomeWhats = ''): array {
    $numero = wa_numero($numero);
    $st = db()->prepare('SELECT * FROM wa_conversas WHERE numero = ?');
    $st->execute([$numero]);
    $c = $st->fetch();
    if (!$c) {
        [$cli, $den] = wa_identificar($numero);
        db()->prepare('INSERT INTO wa_conversas (numero, nome_whats, clinica_id, dentista_id, criado_em) VALUES (?, ?, ?, ?, ?)')
            ->execute([$numero, mb_substr($nomeWhats, 0, 80), $cli, $den, agora()]);
        $st->execute([$numero]);
        $c = $st->fetch();
    } elseif ($nomeWhats !== '' && $c['nome_whats'] !== $nomeWhats) {
        db()->prepare('UPDATE wa_conversas SET nome_whats = ? WHERE id = ?')->execute([mb_substr($nomeWhats, 0, 80), $c['id']]);
        $c['nome_whats'] = $nomeWhats;
    }
    return $c;
}

function wa_conversa_por_id(int $id): ?array {
    $st = db()->prepare('SELECT v.*, c.nome AS clinica_nome, d.nome AS dentista_nome FROM wa_conversas v
        LEFT JOIN clinicas c ON c.id = v.clinica_id LEFT JOIN dentistas d ON d.id = v.dentista_id WHERE v.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function wa_conversas_listar(string $busca = ''): array {
    $w = ''; $p = [];
    if ($busca !== '') {
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $busca) . '%';
        $w = "WHERE v.numero LIKE ? ESCAPE '\\' OR v.nome_whats LIKE ? ESCAPE '\\' OR c.nome LIKE ? ESCAPE '\\' OR d.nome LIKE ? ESCAPE '\\'";
        $dig = preg_replace('/\D/', '', $busca);
        $p = [$dig !== '' ? "%$dig%" : $like, $like, $like, $like];
    }
    $st = db()->prepare("SELECT v.*, c.nome AS clinica_nome, d.nome AS dentista_nome FROM wa_conversas v
        LEFT JOIN clinicas c ON c.id = v.clinica_id LEFT JOIN dentistas d ON d.id = v.dentista_id $w
        ORDER BY CASE WHEN v.ultima_em = '' THEN v.criado_em ELSE v.ultima_em END DESC LIMIT 300");
    $st->execute($p);
    return $st->fetchAll();
}

function wa_conversa_nome(array $v): string {
    if (!empty($v['dentista_nome'])) return $v['dentista_nome'] . (!empty($v['clinica_nome']) ? ' · ' . $v['clinica_nome'] : '');
    if (!empty($v['clinica_nome'])) return $v['clinica_nome'];
    return $v['nome_whats'] !== '' ? $v['nome_whats'] : telefone_formatado($v['numero']);
}

function wa_vincular(int $conversaId, ?int $clinicaId, ?int $dentistaId, int $adminId): void {
    db()->prepare('UPDATE wa_conversas SET clinica_id = ?, dentista_id = ? WHERE id = ?')->execute([$clinicaId ?: null, $dentistaId ?: null, $conversaId]);
    auditar($adminId, 'whatsapp_vincular', ['conversa' => $conversaId, 'clinica' => $clinicaId, 'dentista' => $dentistaId]);
}

function wa_marcar_lida(int $conversaId): void { db()->prepare('UPDATE wa_conversas SET nao_lidas = 0 WHERE id = ?')->execute([$conversaId]); }

function wa_nao_lidas_total(): int { return (int)db()->query('SELECT COALESCE(SUM(nao_lidas), 0) FROM wa_conversas')->fetchColumn(); }

function wa_mensagens(int $conversaId, int $desde = 0, int $limite = 300): array {
    $st = db()->prepare('SELECT m.*, a.nome AS admin_nome FROM wa_mensagens m LEFT JOIN admins a ON a.id = m.admin_id
        WHERE conversa_id = ? AND m.id > ? ORDER BY m.id DESC LIMIT ' . $limite);
    $st->execute([$conversaId, $desde]);
    return array_reverse($st->fetchAll());
}

function wa_mensagens_atendimento(int $atendimentoId): array {
    $st = db()->prepare('SELECT m.*, v.numero, a.nome AS admin_nome FROM wa_mensagens m JOIN wa_conversas v ON v.id = m.conversa_id
        LEFT JOIN admins a ON a.id = m.admin_id WHERE m.atendimento_id = ? ORDER BY m.id DESC');
    $st->execute([$atendimentoId]);
    return $st->fetchAll();
}

function wa_registrar(int $conversaId, array $m): int {
    $agora = agora();
    db()->prepare('INSERT INTO wa_mensagens (conversa_id, direcao, tipo, texto, arquivo_nome, provider_id, status, erro, gatilho, atendimento_id, admin_id, criado_em, atualizado_em)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
        $conversaId, $m['direcao'], $m['tipo'] ?? 'texto', $m['texto'] ?? '', $m['arquivo_nome'] ?? '', $m['provider_id'] ?? '', $m['status'] ?? 'fila',
        $m['erro'] ?? '', $m['gatilho'] ?? 'manual', $m['atendimento_id'] ?? null, $m['admin_id'] ?? null, $m['criado_em'] ?? $agora, $agora]);
    $id = (int)db()->lastInsertId();
    $resumo = $m['texto'] ?? '';
    if (($m['tipo'] ?? 'texto') !== 'texto') $resumo = '[' . wa_tipo_rotulo($m['tipo']) . ($m['arquivo_nome'] ?? '' ? ': ' . $m['arquivo_nome'] : '') . '] ' . $resumo;
    db()->prepare('UPDATE wa_conversas SET ultima_em = ?, ultima_texto = ?, nao_lidas = nao_lidas + ? WHERE id = ?')
        ->execute([$m['criado_em'] ?? $agora, mb_substr(trim($resumo), 0, 120), $m['direcao'] === 'entrada' ? 1 : 0, $conversaId]);
    // Uma pessoa respondeu (pelo painel ou pelo celular): a atendente virtual fica pausada nesta conversa
    if ($m['direcao'] === 'saida' && in_array($m['gatilho'] ?? 'manual', ['manual', 'celular'], true)) {
        $h = (int)(db()->query('SELECT pausa_horas FROM ia_config WHERE id = 1')->fetchColumn() ?: 12);
        db()->prepare('UPDATE wa_conversas SET ia_pausa_ate = ?, ia_seguidas = 0 WHERE id = ?')->execute([date('Y-m-d H:i:s', time() + $h * 3600), $conversaId]);
    }
    return $id;
}

function wa_tipo_rotulo(string $t): string {
    return ['documento' => 'documento', 'imagem' => 'foto', 'audio' => 'áudio', 'video' => 'vídeo', 'figurinha' => 'figurinha', 'outro' => 'mensagem'][$t] ?? $t;
}

/* ---------- Envio ---------- */

function wa_mensagem_por_id(int $id): ?array {
    $st = db()->prepare('SELECT m.*, v.numero FROM wa_mensagens m JOIN wa_conversas v ON v.id = m.conversa_id WHERE m.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/* Tenta mandar uma mensagem de texto já registrada. Sem conexão (ou falha), fica na fila até 3 tentativas. */
function wa_tentar_envio(int $msgId, int $digitandoMs = 0): array {
    $m = wa_mensagem_por_id($msgId);
    if (!$m || $m['tipo'] !== 'texto') return [false, 'Mensagem não encontrada.'];
    if (!wa_conectado()) {
        db()->prepare("UPDATE wa_mensagens SET status = 'fila', erro = ?, atualizado_em = ? WHERE id = ?")->execute(['WhatsApp desconectado.', agora(), $msgId]);
        return [false, 'WhatsApp desconectado: a mensagem ficou na fila e sai quando reconectar.'];
    }
    // $digitandoMs: o WhatsApp do cliente mostra "digitando…" por esse tempo antes da mensagem (atendente virtual)
    $r = wa_http('POST', '/message/sendText/' . rawurlencode(wa_cfg()['instancia']), ['number' => $m['numero'], 'text' => $m['texto']] + ($digitandoMs > 0 ? ['delay' => $digitandoMs] : []), 20 + intdiv($digitandoMs, 1000));
    $tent = (int)$m['tentativas'] + 1;
    if ($r['ok']) {
        $pid = (string)($r['dados']['key']['id'] ?? '');
        db()->prepare("UPDATE wa_mensagens SET status = 'enviada', provider_id = ?, erro = '', tentativas = ?, atualizado_em = ? WHERE id = ?")->execute([$pid, $tent, agora(), $msgId]);
        return [true, null];
    }
    $status = $tent >= WA_TENTATIVAS ? 'erro' : 'fila';
    db()->prepare('UPDATE wa_mensagens SET status = ?, erro = ?, tentativas = ?, atualizado_em = ? WHERE id = ?')->execute([$status, mb_substr($r['erro'], 0, 300), $tent, agora(), $msgId]);
    if ($r['status'] === 0) wa_atualizar_status();
    return [false, 'Não foi enviada: ' . $r['erro'] . ($status === 'fila' ? ' (vai tentar de novo).' : '')];
}

/* Registra e envia texto. Devolve [id da mensagem, erro|null] */
/* Proteção contra clique duplo: a mesma mensagem para o mesmo número há menos de WA_REPETICAO_SEG segundos */
const WA_REPETICAO_SEG = 30;
function wa_repetida(int $conversaId, string $texto, string $arquivo = ''): bool {
    $st = db()->prepare("SELECT 1 FROM wa_mensagens WHERE conversa_id = ? AND direcao = 'saida' AND texto = ? AND arquivo_nome = ? AND criado_em >= ? LIMIT 1");
    $st->execute([$conversaId, $texto, $arquivo, date('Y-m-d H:i:s', time() - WA_REPETICAO_SEG)]);
    return (bool)$st->fetchColumn();
}

function wa_enviar_texto(string $numero, string $texto, array $meta = []): array {
    $numero = wa_numero($numero);
    $texto = trim($texto);
    if (strlen($numero) < 12) return [null, 'Número de WhatsApp inválido.'];
    if ($texto === '') return [null, 'Escreva a mensagem.'];
    $c = wa_conversa($numero);
    if (wa_repetida((int)$c['id'], mb_substr($texto, 0, 4000))) return [null, 'Esta mesma mensagem acabou de ser enviada para este número. Aguarde ' . WA_REPETICAO_SEG . ' segundos para repetir.'];
    $digitando = (int)($meta['digitando_ms'] ?? 0); unset($meta['digitando_ms']);
    $id = wa_registrar((int)$c['id'], ['direcao' => 'saida', 'texto' => mb_substr($texto, 0, 4000)] + $meta);
    [, $e] = wa_tentar_envio($id, $digitando);
    return [$id, $e];
}

/* Envia um arquivo como documento ou imagem (sem fila: o arquivo não fica guardado). */
function wa_enviar_arquivo(string $numero, string $caminho, string $nome, string $legenda, array $meta = []): array {
    $numero = wa_numero($numero);
    if (strlen($numero) < 12) return [null, 'Número de WhatsApp inválido.'];
    if (!is_file($caminho) || filesize($caminho) === 0) return [null, 'Arquivo vazio.'];
    if (filesize($caminho) > WA_ANEXO_MAX) return [null, 'Arquivo maior que 16 MB: envie pelo link de download.'];
    if (!wa_conectado()) return [null, 'WhatsApp desconectado: reconecte para enviar arquivos.'];
    $nome = arquivo_nome_limpo($nome) ?: 'arquivo';
    $ext = arquivo_extensao($nome);
    if (!arquivo_conteudo_valido($caminho, $ext)) return [null, 'O conteúdo do arquivo não corresponde ao tipo (' . ($ext ?: 'sem extensão') . ').'];
    $mimes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'zip' => 'application/zip', 'stl' => 'model/stl', 'ply' => 'application/octet-stream', 'obj' => 'application/octet-stream'];
    $mime = $mimes[$ext] ?? 'application/octet-stream';
    $tipo = str_starts_with($mime, 'image/') ? 'imagem' : 'documento';
    $c = wa_conversa($numero);
    if (wa_repetida((int)$c['id'], trim($legenda), $nome)) return [null, 'Este mesmo arquivo acabou de ser enviado para este número. Aguarde ' . WA_REPETICAO_SEG . ' segundos para repetir.'];
    $id = wa_registrar((int)$c['id'], ['direcao' => 'saida', 'tipo' => $tipo, 'texto' => trim($legenda), 'arquivo_nome' => $nome, 'status' => 'enviando'] + $meta);
    $r = wa_http('POST', '/message/sendMedia/' . rawurlencode(wa_cfg()['instancia']), ['number' => $numero, 'mediatype' => $tipo === 'imagem' ? 'image' : 'document',
        'mimetype' => $mime, 'caption' => trim($legenda), 'media' => base64_encode((string)file_get_contents($caminho)), 'fileName' => $nome], 120);
    if ($r['ok']) {
        db()->prepare("UPDATE wa_mensagens SET status = 'enviada', provider_id = ?, tentativas = 1, atualizado_em = ? WHERE id = ?")->execute([(string)($r['dados']['key']['id'] ?? ''), agora(), $id]);
        return [$id, null];
    }
    db()->prepare("UPDATE wa_mensagens SET status = 'erro', erro = ?, tentativas = 1, atualizado_em = ? WHERE id = ?")->execute([mb_substr($r['erro'], 0, 300), agora(), $id]);
    return [$id, 'O arquivo não foi enviado: ' . $r['erro']];
}

function wa_processar_fila(): int {
    if (!wa_conectado()) return 0;
    $n = 0;
    foreach (db()->query("SELECT id FROM wa_mensagens WHERE status = 'fila' AND direcao = 'saida' AND tipo = 'texto' AND tentativas < " . WA_TENTATIVAS . ' ORDER BY id LIMIT 30')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        if (wa_tentar_envio((int)$id)[0]) $n++;
        if (!wa_conectado()) break;
    }
    return $n;
}

/* ---------- Webhook ---------- */

function wa_jid_numero(array $key, array $d = []): string {
    $jid = (string)($key['remoteJid'] ?? $d['remoteJid'] ?? '');
    if (str_ends_with($jid, '@lid')) $jid = (string)($key['remoteJidAlt'] ?? $key['senderPn'] ?? $d['senderPn'] ?? '');
    if ($jid === '' || str_contains($jid, '@g.us') || str_contains($jid, '@broadcast') || str_contains($jid, '@newsletter')) return '';
    return wa_numero(explode('@', explode(':', $jid)[0])[0]);
}

/* Extrai [tipo, texto, nome do arquivo] de uma mensagem da Evolution */
function wa_conteudo(array $msg): array {
    if (isset($msg['ephemeralMessage']['message'])) $msg = $msg['ephemeralMessage']['message'];
    if (isset($msg['viewOnceMessage']['message'])) $msg = $msg['viewOnceMessage']['message'];
    if (isset($msg['conversation'])) return ['texto', (string)$msg['conversation'], ''];
    if (isset($msg['extendedTextMessage'])) return ['texto', (string)($msg['extendedTextMessage']['text'] ?? ''), ''];
    if (isset($msg['imageMessage'])) return ['imagem', (string)($msg['imageMessage']['caption'] ?? ''), ''];
    if (isset($msg['documentMessage'])) return ['documento', (string)($msg['documentMessage']['caption'] ?? ''), (string)($msg['documentMessage']['fileName'] ?? $msg['documentMessage']['title'] ?? 'documento')];
    if (isset($msg['documentWithCaptionMessage']['message']['documentMessage'])) { $dm = $msg['documentWithCaptionMessage']['message']['documentMessage']; return ['documento', (string)($dm['caption'] ?? ''), (string)($dm['fileName'] ?? 'documento')]; }
    if (isset($msg['audioMessage'])) return ['audio', '', ''];
    if (isset($msg['videoMessage'])) return ['video', (string)($msg['videoMessage']['caption'] ?? ''), ''];
    if (isset($msg['stickerMessage'])) return ['figurinha', '', ''];
    if (isset($msg['reactionMessage'])) return ['', '', ''];
    if (isset($msg['protocolMessage'])) return ['', '', ''];
    return ['outro', '', ''];
}

const WA_STATUS_ENTREGA = ['PENDING' => 'enviada', 'SERVER_ACK' => 'enviada', 'DELIVERY_ACK' => 'entregue', 'READ' => 'lida', 'PLAYED' => 'lida', 'ERROR' => 'erro'];
const WA_ORDEM_STATUS = ['fila' => 0, 'enviando' => 1, 'enviada' => 2, 'entregue' => 3, 'lida' => 4];

/* Processa um aviso da Evolution. Devolve o que foi feito (para log/teste). */
function wa_webhook(array $p): string {
    $ev = strtoupper(str_replace('.', '_', (string)($p['event'] ?? '')));
    $d = is_array($p['data'] ?? null) ? $p['data'] : [];
    if ($ev === 'QRCODE_UPDATED') {
        $qr = wa_extrair_qr($d['qrcode'] ?? $d);
        if ($qr !== '') wa_cfg_atualizar(['qr' => $qr, 'status' => 'conectando']);
        return 'qr';
    }
    if ($ev === 'CONNECTION_UPDATE') {
        $s = wa_status_evolution($d);
        if ($s === 'conectado') { wa_cfg_atualizar(['status' => 'conectado', 'qr' => '', 'erro' => '']); wa_atualizar_status(); wa_processar_fila(); }
        elseif ($s !== '') wa_cfg_atualizar(['status' => $s]);
        return 'conexao:' . $s;
    }
    if ($ev === 'MESSAGES_UPSERT' || $ev === 'SEND_MESSAGE') {
        $feito = 0;
        foreach (isset($d['key']) ? [$d] : (array)($d['messages'] ?? []) as $m) {
            if (!is_array($m) || !isset($m['key'])) continue;
            $num = wa_jid_numero($m['key'], $m);
            if ($num === '') continue;
            $pid = (string)($m['key']['id'] ?? '');
            if ($pid !== '') {
                $st = db()->prepare('SELECT 1 FROM wa_mensagens WHERE provider_id = ?'); $st->execute([$pid]);
                if ($st->fetchColumn()) continue; // enviada por aqui ou repetida
            }
            [$tipo, $texto, $arq] = wa_conteudo(is_array($m['message'] ?? null) ? $m['message'] : []);
            if ($tipo === '') continue;
            $deMim = !empty($m['key']['fromMe']);
            $c = wa_conversa($num, $deMim ? '' : (string)($m['pushName'] ?? ''));
            if ($deMim) { // eco de mensagem enviada por aqui que chegou antes de gravarmos o id
                $st = db()->prepare("SELECT 1 FROM wa_mensagens WHERE conversa_id = ? AND direcao = 'saida' AND texto = ? AND criado_em >= ? LIMIT 1");
                $st->execute([$c['id'], mb_substr($texto, 0, 4000), date('Y-m-d H:i:s', time() - 180)]);
                if ($st->fetchColumn()) continue;
            }
            $ts = (int)($m['messageTimestamp'] ?? 0);
            wa_registrar((int)$c['id'], ['direcao' => $deMim ? 'saida' : 'entrada', 'tipo' => $tipo, 'texto' => mb_substr($texto, 0, 4000), 'arquivo_nome' => $arq,
                'provider_id' => $pid, 'status' => $deMim ? 'enviada' : 'recebida', 'gatilho' => $deMim ? 'celular' : 'recebida',
                'criado_em' => $ts > 1000000000 ? date('Y-m-d H:i:s', $ts) : agora()]);
            $feito++;
        }
        return 'mensagens:' . $feito;
    }
    if ($ev === 'MESSAGES_UPDATE') {
        $n = 0;
        foreach (isset($d[0]) ? $d : [$d] as $u) {
            if (!is_array($u)) continue;
            $pid = (string)($u['keyId'] ?? $u['key']['id'] ?? $u['messageId'] ?? '');
            $novo = WA_STATUS_ENTREGA[strtoupper((string)($u['status'] ?? $u['update']['status'] ?? ''))] ?? null;
            if ($pid === '' || !$novo) continue;
            $st = db()->prepare("SELECT id, status FROM wa_mensagens WHERE provider_id = ? AND direcao = 'saida'"); $st->execute([$pid]);
            foreach ($st->fetchAll() as $m) {
                if ($novo !== 'erro' && (WA_ORDEM_STATUS[$novo] ?? 0) <= (WA_ORDEM_STATUS[$m['status']] ?? 0)) continue;
                db()->prepare('UPDATE wa_mensagens SET status = ?, atualizado_em = ? WHERE id = ?')->execute([$novo, agora(), $m['id']]);
                $n++;
            }
        }
        return 'entrega:' . $n;
    }
    return 'ignorado';
}

/* Busca na Evolution a mídia de uma mensagem recebida. Devolve [conteúdo binário, mime, nome] ou null. */
function wa_midia(int $msgId): ?array {
    $m = wa_mensagem_por_id($msgId);
    if (!$m || $m['provider_id'] === '' || $m['tipo'] === 'texto') return null;
    $r = wa_http('POST', '/chat/getBase64FromMediaMessage/' . rawurlencode(wa_cfg()['instancia']), ['message' => ['key' => ['id' => $m['provider_id']]], 'convertToMp4' => false], 60);
    if (!$r['ok'] || !is_array($r['dados']) || empty($r['dados']['base64'])) return null;
    $mime = (string)($r['dados']['mimetype'] ?? 'application/octet-stream');
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf', 'audio/ogg' => 'ogg', 'video/mp4' => 'mp4'][explode(';', $mime)[0]] ?? 'bin';
    $nome = $m['arquivo_nome'] !== '' ? $m['arquivo_nome'] : (wa_tipo_rotulo($m['tipo']) . '-' . $m['id'] . '.' . $ext);
    return [base64_decode((string)$r['dados']['base64']), $mime, $nome];
}

/* ---------- Modelos e gatilhos ---------- */

function wa_modelo(string $gatilho): array {
    $st = db()->prepare('SELECT * FROM wa_modelos WHERE gatilho = ?'); $st->execute([$gatilho]);
    return $st->fetch() ?: ['gatilho' => $gatilho, 'ligado' => 1, 'texto' => wa_modelos_padrao()[$gatilho] ?? ''];
}

function wa_modelo_salvar(string $gatilho, bool $ligado, string $texto, int $adminId): void {
    if (!isset(WA_GATILHOS[$gatilho])) return;
    $texto = trim(str_replace("\r\n", "\n", $texto));
    if ($texto === '') $texto = wa_modelos_padrao()[$gatilho];
    db()->prepare('INSERT INTO wa_modelos (gatilho, ligado, texto) VALUES (?, ?, ?) ON CONFLICT(gatilho) DO UPDATE SET ligado = excluded.ligado, texto = excluded.texto')
        ->execute([$gatilho, $ligado ? 1 : 0, mb_substr($texto, 0, 3000)]);
    auditar($adminId, 'whatsapp_modelo', ['gatilho' => $gatilho, 'ligado' => $ligado]);
}

/* Destinatário: o dentista (se tiver WhatsApp) ou a clínica. Devolve [número, 'dentista'|'clinica'] */
function wa_destino(array $a, string $preferir = ''): array {
    $tel = ['dentista' => '', 'clinica' => ''];
    if (!empty($a['dentista_id'])) { $st = db()->prepare('SELECT telefone FROM dentistas WHERE id = ?'); $st->execute([$a['dentista_id']]); $tel['dentista'] = (string)$st->fetchColumn(); }
    $cli = clinica_por_id((int)$a['clinica_id']);
    $tel['clinica'] = (string)($cli['telefone'] ?? '');
    if ($preferir !== '' && $tel[$preferir] !== '') return [wa_numero($tel[$preferir]), $preferir];
    if ($tel['dentista'] !== '') return [wa_numero($tel['dentista']), 'dentista'];
    return [$tel['clinica'] !== '' ? wa_numero($tel['clinica']) : '', 'clinica'];
}

function wa_variaveis(array $a, array $extra = []): array {
    $cli = clinica_por_id((int)$a['clinica_id']);
    $dent = trim((string)($a['dentista_nome'] ?? ''));
    $saud = $dent !== '' ? (preg_match('/^dr(a)?\.?\s/iu', $dent) ? $dent : 'Dr(a). ' . $dent) : 'equipe ' . ($a['clinica_nome'] ?? '');
    $end = trim((string)$a['endereco']) !== '' ? $a['endereco'] : trim(implode(' — ', array_filter([$cli['endereco'] ?? '', $cli['cidade'] ?? ''])));
    $sb = [];
    foreach (atendimento_itens((int)$a['id']) as $it) {
        $comp = implode(' | ', array_filter([$it['scan_body'], $it['tibase'] !== '' ? 'TiBase ' . $it['tibase'] : '']));
        if ($comp === '' && $it['dente'] === '') continue;
        $sb[] = '• ' . ($it['dente'] !== '' ? 'Dente ' . $it['dente'] . ($comp !== '' ? ': ' : '') : '') . $comp;
    }
    $t = strtotime($a['data_hora']);
    return array_merge([
        '{saudacao}' => $saud, '{dentista}' => $dent, '{clinica}' => (string)($a['clinica_nome'] ?? ''), '{numero}' => $a['numero'],
        '{data}' => date('d/m/Y', $t), '{hora}' => date('H:i', $t), '{quando}' => date('Y-m-d', $t) === date('Y-m-d') ? 'hoje' : (date('Y-m-d', $t) === date('Y-m-d', strtotime('+1 day')) ? 'amanhã' : 'o dia ' . date('d/m', $t)),
        '{endereco}' => $end !== '' ? $end : 'a confirmar', '{paciente}' => (string)$a['paciente_ref'],
        '{componentes}' => $sb ? "\n*Componentes (scan bodies):*\n" . implode("\n", $sb) . "\n" : '',
        '{link}' => '', '{validade}' => '', '{data_anterior}' => '',
    ], $extra);
}

function wa_preencher(string $texto, array $vars): string {
    $t = strtr($texto, $vars);
    $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? $t;
    return trim($t);
}

function wa_texto_gatilho(string $gatilho, array $a, array $extra = []): string {
    return wa_preencher(wa_modelo($gatilho)['texto'], wa_variaveis($a, $extra));
}

/* Manda a mensagem de um gatilho para o atendimento.
   Automático: só se o modelo estiver ligado, a clínica tiver o aceite de WhatsApp e o servidor estiver configurado.
   Devolve [id da mensagem|null, aviso|null]. */
function wa_gatilho(string $gatilho, int $atendimentoId, array $extra = [], ?int $adminId = null, bool $manual = false, string $preferir = ''): array {
    if (!isset(WA_GATILHOS[$gatilho]) || !wa_configurado()) return [null, $manual ? 'WhatsApp ainda não configurado (Sistema → WhatsApp).' : null];
    $a = atendimento_por_id($atendimentoId);
    if (!$a || $a['excluido_em'] !== null) return [null, 'Atendimento não encontrado.'];
    if (!$manual) {
        if (!(int)wa_modelo($gatilho)['ligado']) return [null, null];
        $cli = clinica_por_id((int)$a['clinica_id']);
        if (empty($cli['whatsapp_consentimento'])) return [null, null];
    }
    [$num, $quem] = wa_destino($a, $preferir);
    if ($num === '') return [null, $manual ? 'A clínica e o dentista não têm WhatsApp cadastrado.' : null];
    return wa_enviar_texto($num, wa_texto_gatilho($gatilho, $a, $extra), ['gatilho' => $gatilho, 'atendimento_id' => $atendimentoId, 'admin_id' => $adminId]);
}

/* Lembretes da véspera: a partir das 18h do dia anterior (ou no próprio dia, até 3h antes, se o cron atrasou) */
function wa_lembretes(?int $agora = null): int {
    $agora ??= time();
    $faixas = [];
    if ((int)date('H', $agora) >= 18) $faixas[] = [date('Y-m-d 00:00:00', strtotime('+1 day', $agora)), date('Y-m-d 23:59:59', strtotime('+1 day', $agora))];
    $faixas[] = [date('Y-m-d H:i:s', $agora + 3 * 3600), date('Y-m-d 23:59:59', $agora)];
    $n = 0;
    foreach ($faixas as [$de, $ate]) {
        $st = db()->prepare("SELECT t.id FROM atendimentos t WHERE t.excluido_em IS NULL AND t.status IN ('agendado', 'confirmado')
            AND t.data_hora BETWEEN ? AND ? AND t.criado_em < ?
            AND NOT EXISTS (SELECT 1 FROM wa_mensagens m WHERE m.atendimento_id = t.id AND m.gatilho = 'vespera')");
        $st->execute([$de, $ate, date('Y-m-d 00:00:00', $agora)]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) if (wa_gatilho('vespera', (int)$id)[0]) $n++;
    }
    return $n;
}

/* Rotina (cron a cada 10 min ou ao abrir o painel): status, fila e lembretes */
function wa_rotina(bool $forcar = false): array {
    if (!wa_configurado()) return ['ok' => false, 'motivo' => 'nao_configurado'];
    $c = wa_cfg();
    if (!$forcar && $c['rotina_em'] !== '' && strtotime($c['rotina_em']) > time() - 600) return ['ok' => true, 'pulou' => true];
    wa_cfg_atualizar(['rotina_em' => agora()]);
    wa_atualizar_status();
    return ['ok' => true, 'fila' => wa_processar_fila(), 'lembretes' => wa_lembretes()];
}

/* Gatilho automático a partir de uma ação do painel. Devolve o pedaço da URL para o aviso na ficha. */
function wa_auto(string $gatilho, int $atendimentoId, array $extra = [], ?int $adminId = null): string {
    try {
        [$id] = wa_gatilho($gatilho, $atendimentoId, $extra, $adminId);
        if (!$id) return '';
        $s = wa_mensagem_por_id((int)$id)['status'] ?? '';
        return '&wa=' . ($s === 'enviada' ? 'enviado' : ($s === 'fila' ? 'fila' : 'erro'));
    } catch (Throwable $e) {
        error_log('GR Scan WhatsApp automático: ' . $e->getMessage());
        return '&wa=erro';
    }
}
