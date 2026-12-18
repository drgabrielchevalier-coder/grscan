<?php
/* GR Scan — devolve os horários livres lidos do Google Agenda (JSON).
   O diagnóstico da conexão fica no painel (Sistema → Diagnóstico da agenda, só o master): aqui ele expunha
   a conta de serviço e a contagem de compromissos para qualquer visitante. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/agenda-google.php';

// Limite contra abuso (cada endereço novo consulta o Google): 30 consultas por IP a cada 10 minutos
if (!getenv('GRSCAN_SEM_LIMITE')) {
    $lock = sys_get_temp_dir() . '/grscan_disp_ip_' . md5((string)($_SERVER['REMOTE_ADDR'] ?? '0'));
    $hist = is_file($lock) ? array_filter(explode(',', (string)@file_get_contents($lock)), fn($t) => $t > time() - 600) : [];
    if (count($hist) >= 30) { http_response_code(429); echo json_encode(['ok' => false, 'motivo' => 'limite']); exit; }
    $hist[] = time(); @file_put_contents($lock, implode(',', $hist));
}

if (!ag_ativa()) {
    echo json_encode(['ok' => false, 'motivo' => 'nao_configurado']);
    exit;
}

$c = ag_config();
$endereco = mb_substr(trim((string)($_GET['endereco'] ?? '')), 0, 200);
$cidade   = mb_substr(trim((string)($_GET['cidade'] ?? '')), 0, 80);

// Sem endereço: só avisa que a agenda está conectada (os horários dependem do deslocamento)
if ($endereco === '' || $cidade === '') {
    echo json_encode(['ok' => true, 'precisa_endereco' => true, 'origem' => $c['ORIGEM']['nome']], JSON_UNESCAPED_UNICODE);
    exit;
}

// cache curto (60 s) por endereço, para não consultar o Google a cada visitante
$cache = sys_get_temp_dir() . '/grscan_disp_' . md5($c['AGENDA_COMPROMISSOS'] . '|' . mb_strtolower("$endereco|$cidade"));
if (is_file($cache) && filemtime($cache) > time() - 60) {
    readfile($cache);
    exit;
}

try {
    $desl = ag_deslocamento($endereco, $cidade);
    $out = json_encode([
        'ok' => true, 'fuso' => $c['FUSO'], 'duracao' => $c['DURACAO_MIN'],
        'deslocamento' => $desl + ['origem' => $c['ORIGEM']['nome']],
        'dias' => (object)ag_horarios_livres($desl['min']),
    ], JSON_UNESCAPED_UNICODE);
    @file_put_contents($cache, $out);
    echo $out;
} catch (Throwable $e) {
    error_log('[GR Scan] disponibilidade: ' . $e->getMessage());
    http_response_code(502);
    echo json_encode(['ok' => false, 'motivo' => 'erro_google', 'dica' => 'Veja o detalhe no painel: Sistema → Diagnóstico da agenda.']);
}
