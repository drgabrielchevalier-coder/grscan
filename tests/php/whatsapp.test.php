<?php
require_once __DIR__ . '/../../app/whatsapp.php';
// Evolution falsa num servidor PHP à parte
$evo = sys_get_temp_dir() . '/evo-falsa-' . getmypid();
@mkdir($evo, 0700, true);
array_map('unlink', glob("$evo/*") ?: []);
putenv("FAKE_EVO_DIR=$evo");
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:8195', __DIR__ . '/../evolution-falsa.php'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, null, ['FAKE_EVO_DIR' => $evo]);
usleep(400000);
$envios = function () use ($evo) { return is_file("$evo/envios.log") ? array_map(fn($l) => json_decode($l, true), file("$evo/envios.log", FILE_IGNORE_NEW_LINES)) : []; };
db()->exec("INSERT INTO admins (email, nome, senha_hash, criado_em) VALUES ('t@t.test', 'Teste', 'x', '2026-01-01')");

// Números
afirmar(wa_numero('(21) 99211-4630') === '5521992114630' && wa_numero('552192114630') === '5521992114630' && wa_numero('+55 21 2671-8077') === '552126718077', 'número: formato único, com o 9 do celular e sem mexer no fixo');

// Servidor e chave cifrada
afirmar(wa_salvar_servidor('', 'x', 1) !== null && wa_salvar_servidor('http://127.0.0.1:8195', '', 1) !== null, 'servidor: URL e chave obrigatórias');
afirmar(wa_salvar_servidor('http://127.0.0.1:8195/', 'chave-teste', 1) === null, 'servidor: salvo');
$c = wa_cfg();
afirmar($c['url'] === 'http://127.0.0.1:8195' && $c['chave_fim'] === 'este' && strpos($c['chave_cifrada'], 'chave-teste') === false && wa_decifrar($c['chave_cifrada']) === 'chave-teste', 'servidor: chave cifrada no banco, só o final à mostra');
afirmar(strlen($c['webhook_token']) === 48 && $c['status'] === 'desconectado', 'servidor: token do webhook criado');

// Conexão
afirmar(wa_conectar(1) === null && wa_cfg()['status'] === 'conectando' && str_starts_with(wa_cfg()['qr'], 'data:image/png;base64,'), 'conectar: instância criada e QR guardado');
$cham = file_get_contents("$evo/chamadas.log");
afirmar(strpos($cham, '"instanceName":"grscan"') !== false && strpos($cham, 'whatsapp/webhook.php?t=' . $c['webhook_token']) !== false && strpos($cham, 'MESSAGES_UPSERT') !== false, 'conectar: webhook com token e eventos de mensagem');
afirmar(wa_conectar(1) === null && strpos(file_get_contents("$evo/chamadas.log"), '/webhook/set/grscan') !== false, 'conectar de novo: reaproveita a instância e atualiza o webhook');
[$id0, $e] = wa_enviar_texto('21 98888-1111', 'Antes de conectar');
afirmar($id0 && strpos($e, 'fila') !== false && wa_mensagem_por_id($id0)['status'] === 'fila', 'envio: sem conexão fica na fila');
file_put_contents("$evo/estado", 'open');
wa_atualizar_status();
afirmar(wa_cfg()['status'] === 'conectado' && wa_cfg()['numero'] === '5521992114630' && wa_cfg()['qr'] === '', 'conexão: conectado com o número da GR Scan');
afirmar(wa_processar_fila() === 1 && wa_mensagem_por_id($id0)['status'] === 'enviada' && $envios()[0]['number'] === '5521988881111', 'fila: sai quando conecta');

// Envio
[$id1, $e] = wa_enviar_texto('5521988881111', 'Olá, teste.', ['admin_id' => 1]);
$m1 = wa_mensagem_por_id($id1);
afirmar(!$e && $m1['status'] === 'enviada' && str_starts_with($m1['provider_id'], 'EVO') && end($envios())['text'] === 'Olá, teste.', 'envio: texto enviado com id da Evolution');
afirmar(wa_enviar_texto('123', 'x')[1] === 'Número de WhatsApp inválido.' && wa_enviar_texto('21988881111', '  ')[1] === 'Escreva a mensagem.', 'envio: número e texto validados');
file_put_contents("$evo/falhar", '1');
[$idf] = wa_enviar_texto('21988881111', 'vai falhar');
wa_tentar_envio($idf); wa_tentar_envio($idf);
afirmar(wa_mensagem_por_id($idf)['status'] === 'erro' && (int)wa_mensagem_por_id($idf)['tentativas'] === 3, 'envio: depois de 3 falhas fica como erro');
unlink("$evo/falhar");
$pdf = tempnam(sys_get_temp_dir(), 'pdf'); file_put_contents($pdf, '%PDF-1.4 x');
[$idd, $e] = wa_enviar_arquivo('21988881111', $pdf, 'Relatório.pdf', 'Segue');
$ult = end($envios());
afirmar(!$e && $ult['mediatype'] === 'document' && $ult['fileName'] === 'Relatório.pdf' && $ult['mimetype'] === 'application/pdf' && wa_mensagem_por_id($idd)['tipo'] === 'documento', 'envio: documento enviado como anexo');

// Webhook: mensagem recebida (número sem o 9) vincula ao dentista cadastrado
[$cid] = clinica_salvar(['nome' => 'Clínica Alfa', 'telefone' => '21 3333-4444'], null, 1);
[$did] = dentista_salvar((int)$cid, ['nome' => 'Dr. Bruno', 'telefone' => '21 97777-2222'], null, 1);
$rec = ['event' => 'messages.upsert', 'instance' => 'grscan', 'data' => ['key' => ['remoteJid' => '552177772222@s.whatsapp.net', 'fromMe' => false, 'id' => 'IN1'],
    'pushName' => 'Bruno', 'message' => ['conversation' => 'Bom dia, recebi?'], 'messageTimestamp' => time()]];
afirmar(wa_webhook($rec) === 'mensagens:1', 'webhook: mensagem recebida registrada');
afirmar(wa_webhook($rec) === 'mensagens:0', 'webhook: repetida é ignorada');
$conv = wa_conversa('5521977772222');
afirmar((int)$conv['dentista_id'] === (int)$did && (int)$conv['clinica_id'] === (int)$cid && (int)$conv['nao_lidas'] === 1 && $conv['ultima_texto'] === 'Bom dia, recebi?', 'webhook: conversa vinculada ao dentista (número sem o 9) e não lida');
afirmar(wa_nao_lidas_total() === 1 && wa_conversa_nome(wa_conversa_por_id((int)$conv['id'])) === 'Dr. Bruno · Clínica Alfa', 'conversa: nome e não lidas');
wa_marcar_lida((int)$conv['id']);
afirmar(wa_nao_lidas_total() === 0, 'conversa: marcada como lida');
afirmar(wa_webhook(['event' => 'messages.upsert', 'data' => ['key' => ['remoteJid' => '1203630@g.us', 'fromMe' => false, 'id' => 'G1'], 'message' => ['conversation' => 'grupo']]]) === 'mensagens:0', 'webhook: grupos são ignorados');
wa_webhook(['event' => 'messages.upsert', 'data' => ['key' => ['remoteJid' => '123456789@lid', 'senderPn' => '5521966665555@s.whatsapp.net', 'fromMe' => false, 'id' => 'L1'],
    'message' => ['documentMessage' => ['fileName' => 'foto.pdf', 'caption' => 'segue']]]]);
$cl = wa_conversa('5521966665555'); $ml = wa_mensagens((int)$cl['id']);
afirmar(count($ml) === 1 && $ml[0]['tipo'] === 'documento' && $ml[0]['arquivo_nome'] === 'foto.pdf' && $cl['ultima_texto'] === '[documento: foto.pdf] segue', 'webhook: endereço @lid e documento recebido');
$mid = wa_midia((int)$ml[0]['id']);
afirmar($mid && $mid[0] === '%PDF-1.4 teste' && $mid[2] === 'foto.pdf', 'mídia: baixada da Evolution na hora');
// Eco da própria mensagem e mensagem enviada pelo celular
afirmar(wa_webhook(['event' => 'send.message', 'data' => ['key' => ['remoteJid' => '5521988881111@s.whatsapp.net', 'fromMe' => true, 'id' => $m1['provider_id']], 'message' => ['conversation' => 'Olá, teste.']]]) === 'mensagens:0', 'webhook: eco do que saiu daqui não duplica');
wa_webhook(['event' => 'messages.upsert', 'data' => ['key' => ['remoteJid' => '5521977772222@s.whatsapp.net', 'fromMe' => true, 'id' => 'CEL1'], 'message' => ['conversation' => 'Enviei pelo celular']]]);
$mc = wa_mensagens((int)$conv['id']);
afirmar(end($mc)['direcao'] === 'saida' && end($mc)['gatilho'] === 'celular' && wa_conversa('5521977772222')['nao_lidas'] == 0, 'webhook: mensagem enviada pelo celular aparece na conversa');
// Situação da entrega
wa_webhook(['event' => 'messages.update', 'data' => ['keyId' => $m1['provider_id'], 'status' => 'READ']]);
wa_webhook(['event' => 'messages.update', 'data' => ['keyId' => $m1['provider_id'], 'status' => 'DELIVERY_ACK']]);
afirmar(wa_mensagem_por_id($id1)['status'] === 'lida', 'webhook: lida (e não volta para entregue)');
wa_webhook(['event' => 'connection.update', 'data' => ['state' => 'close']]);
afirmar(wa_cfg()['status'] === 'desconectado', 'webhook: queda de conexão registrada');
wa_webhook(['event' => 'qrcode.updated', 'data' => ['qrcode' => ['base64' => 'data:image/png;base64,QQ==']]]);
afirmar(wa_cfg()['qr'] === 'data:image/png;base64,QQ==', 'webhook: QR novo guardado');
wa_webhook(['event' => 'connection.update', 'data' => ['state' => 'open']]);
afirmar(wa_cfg()['status'] === 'conectado' && wa_cfg()['qr'] === '', 'webhook: reconectado');

// Gatilhos
[$a1] = atendimento_criar(['clinica_id' => $cid, 'dentista_id' => $did, 'data_hora' => date('Y-m-d', strtotime('+1 day')) . 'T10:00', 'paciente_ref' => 'J.P.',
    'itens' => [['dente' => '36', 'marca_implante' => 'Neodent', 'scan_body' => 'Neodent GM', 'tibase' => 'Neodent TiBase']]], 1);
$antes = count($envios());
afirmar(wa_gatilho('agendado', (int)$a1)[0] === null && count($envios()) === $antes, 'gatilho: sem o aceite da clínica, automático não sai');
clinica_salvar(['nome' => 'Clínica Alfa', 'telefone' => '21 3333-4444', 'whatsapp_consentimento' => '1'], (int)$cid, 1);
[$g, $e] = wa_gatilho('agendado', (int)$a1);
$t = end($envios());
afirmar($g && $t['number'] === '5521977772222' && strpos($t['text'], 'Olá, Dr. Bruno.') === 0 && strpos($t['text'], 'Dente 36: Neodent GM | TiBase Neodent TiBase') !== false && strpos($t['text'], '{') === false, 'gatilho: confirmação ao dentista com componentes, sem campos sobrando', $t['text'] ?? '');
afirmar(!preg_match('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}]/u', $t['text']), 'gatilho: sem emojis');
wa_modelo_salvar('agendado', false, wa_modelos_padrao()['agendado'], 1);
afirmar(wa_gatilho('agendado', (int)$a1)[0] === null, 'gatilho: modelo desligado não envia automático');
[$g2] = wa_gatilho('agendado', (int)$a1, [], 1, true, 'clinica');
afirmar($g2 && end($envios())['number'] === '552133334444', 'gatilho: manual envia mesmo desligado, para a clínica quando escolhido');
wa_modelo_salvar('agendado', true, "Teste {numero} {paciente}", 1);
afirmar(wa_texto_gatilho('agendado', atendimento_por_id((int)$a1)) === 'Teste ' . atendimento_por_id((int)$a1)['numero'] . ' J.P.', 'modelo: texto editado é usado', wa_texto_gatilho('agendado', atendimento_por_id((int)$a1)));
afirmar(count(wa_mensagens_atendimento((int)$a1)) === 2, 'ficha: histórico do atendimento');
$txArq = wa_texto_gatilho('arquivos', atendimento_por_id((int)$a1), ['{link}' => 'https://exemplo.test/arquivos/?t=abc', '{validade}' => '20/12/2026']);
afirmar(str_contains($txArq, 'https://exemplo.test/arquivos/?t=abc') && str_contains($txArq, '20/12/2026') && str_contains($txArq, 'TiBase Neodent TiBase'), 'arquivos: link, validade e componentes no texto', $txArq);

// Lembrete da véspera: só a partir das 18h, uma vez
db()->prepare('UPDATE atendimentos SET criado_em = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', strtotime('-2 days')), $a1]);
afirmar(wa_lembretes(strtotime('today 15:00')) === 0, 'véspera: antes das 18h não envia');
afirmar(wa_lembretes(strtotime('today 18:30')) === 1 && strpos(end($envios())['text'], 'amanhã') !== false, 'véspera: às 18h envia o lembrete de amanhã');
afirmar(wa_lembretes(strtotime('today 19:30')) === 0, 'véspera: não repete');
afirmar(wa_rotina(true)['ok'] === true && wa_rotina()['pulou'] === true, 'rotina: roda e espera 10 minutos');

proc_terminate($proc);
