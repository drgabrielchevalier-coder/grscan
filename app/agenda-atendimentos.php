<?php
/* Google Agenda dos atendimentos: quando a GR Scan confirma um pedido (pré-agendado → agendado), cria na agenda de
   compromissos o escaneamento e o deslocamento de ida e volta, como o agendamento do site. Se o atendimento for
   remarcado, os eventos são refeitos; se for cancelado, são apagados.
   Testes: GRSCAN_GOOGLE_FALSO=1 não chama o Google e grava as chamadas em pasta_dados()/google-agenda-teste.txt. */

/* Resultado da última sincronização nesta requisição: '', 'criado', 'atualizado', 'apagado', 'sem_agenda' ou 'erro' */
$GLOBALS['atd_google_ultimo'] = '';

function atd_google_falso(): bool { return (bool)getenv('GRSCAN_GOOGLE_FALSO'); }

function atd_google_ativo(): bool {
    $arq = __DIR__ . '/../agenda-google.php';
    if (!is_file($arq)) return false;
    require_once $arq;
    return atd_google_falso() || ag_ativa();
}

/* Cria um evento (ou finge, nos testes). Devolve o id do evento. */
function atd_google_evento_criar(DateTimeImmutable $ini, DateTimeImmutable $fim, string $titulo, string $local, string $desc, ?string $cor = null): string {
    if (atd_google_falso()) {
        $id = 'teste' . bin2hex(random_bytes(5));
        file_put_contents(pasta_dados() . '/google-agenda-teste.txt', json_encode(['acao' => 'criar', 'id' => $id, 'titulo' => $titulo,
            'inicio' => $ini->format('Y-m-d H:i'), 'fim' => $fim->format('Y-m-d H:i'), 'local' => $local, 'descricao' => $desc], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
        return $id;
    }
    return (string)(ag_criar_evento($ini, $fim, $titulo, $local, $desc, $cor)['id'] ?? '');
}

function atd_google_evento_apagar(string $eventoId): void {
    if (atd_google_falso()) {
        file_put_contents(pasta_dados() . '/google-agenda-teste.txt', json_encode(['acao' => 'apagar', 'id' => $eventoId]) . "\n", FILE_APPEND);
        return;
    }
    $c = ag_config();
    try {
        ag_http('DELETE', 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode($c['AGENDA_COMPROMISSOS']) . '/events/' . rawurlencode($eventoId), ag_token());
    } catch (Throwable $e) {
        // já apagado à mão no Google: segue
        if (!preg_match('/deleted|not found|HTTP 410|HTTP 404/i', $e->getMessage())) throw $e;
    }
}

/* Cria os eventos do atendimento (se ainda não tem). Devolve 'criado', 'sem_agenda' ou 'erro'. */
function atd_google_criar(int $id): string {
    $a = atendimento_por_id($id);
    if (!$a || (string)$a['google_eventos'] !== '') return '';
    if (!atd_google_ativo()) return 'sem_agenda';
    try {
        $c = ag_config();
        $tz = new DateTimeZone($c['FUSO']);
        $cli = clinica_por_id((int)$a['clinica_id']) ?? [];
        $end = trim((string)$a['endereco']) !== '' ? trim((string)$a['endereco'])
            : trim((string)($cli['endereco'] ?? '') . (($cli['numero'] ?? '') !== '' ? ', ' . $cli['numero'] : ''));
        $cid = trim((string)($cli['cidade'] ?? ''));
        $padrao = ['min' => (int)$c['DESLOCAMENTO_PADRAO_MIN'], 'km' => null, 'aproximado' => true];
        $desl = atd_google_falso() ? ['min' => 30, 'km' => 12, 'aproximado' => false]
            : (($end !== '' && $cid !== '') ? ag_deslocamento($end, $cid) : $padrao);
        $ini = new DateTimeImmutable($a['data_hora'], $tz);
        $fim = $ini->modify('+' . (int)$c['DURACAO_MIN'] . ' minutes');
        $T = (int)$desl['min'];
        $local = trim($end . ($cid !== '' && stripos($end, $cid) === false ? ', ' . $cid : ''), ', ');
        $infoDesl = "Deslocamento estimado a partir de {$c['ORIGEM']['nome']}: {$T} min" . (!empty($desl['km']) ? " ({$desl['km']} km)" : '')
            . (!empty($desl['aproximado']) ? ' — endereço localizado só pela cidade (ou não localizado), confira.' : '');
        $desc = "Caso {$a['numero']} · {$a['clinica_nome']}\n"
            . ($a['dentista_nome'] ? "Dentista: {$a['dentista_nome']}\n" : '')
            . ($a['paciente_ref'] !== '' ? "Paciente: {$a['paciente_ref']}\n" : '')
            . ($a['obs'] !== '' ? "\n{$a['obs']}\n" : '')
            . "\n$infoDesl\nPainel: https://grscan.implantstore.com.br/admin/atendimentos.php?id=$id";
        $ids = [atd_google_evento_criar($ini, $fim, "Escaneamento — {$a['clinica_nome']} (caso {$a['numero']})", $local, $desc)];
        if (!empty($c['CRIAR_EVENTOS_DESLOCAMENTO']) && $T > 0) {
            $ids[] = atd_google_evento_criar($ini->modify("-{$T} minutes"), $ini, "🚗 Deslocamento (ida) → {$a['clinica_nome']}", $local,
                $infoDesl . "\nSaída: " . $c['ORIGEM']['nome'], $c['COR_DESLOCAMENTO'] ?? null);
            $ids[] = atd_google_evento_criar($fim, $fim->modify("+{$T} minutes"), "🚗 Deslocamento (volta) ← {$a['clinica_nome']}", $c['ORIGEM']['nome'],
                $infoDesl, $c['COR_DESLOCAMENTO'] ?? null);
        }
        db()->prepare('UPDATE atendimentos SET google_eventos = ? WHERE id = ?')->execute([json_encode(array_values(array_filter($ids))), $id]);
        foreach (glob(sys_get_temp_dir() . '/grscan_disp_*') ?: [] as $f) @unlink($f); // o site atualiza os horários na hora
        return 'criado';
    } catch (Throwable $e) {
        error_log('GR Scan Google Agenda (atendimento ' . $id . '): ' . $e->getMessage());
        return 'erro';
    }
}

/* Apaga os eventos do atendimento no Google. Devolve 'apagado', 'sem_agenda', 'erro' ou '' (não tinha). */
function atd_google_apagar(int $id): string {
    $a = atendimento_por_id($id);
    $ids = $a ? (json_decode((string)$a['google_eventos'], true) ?: []) : [];
    if (!$ids) return '';
    if (!atd_google_ativo()) return 'sem_agenda';
    try {
        foreach ($ids as $ev) atd_google_evento_apagar((string)$ev);
        db()->prepare("UPDATE atendimentos SET google_eventos = '' WHERE id = ?")->execute([$id]);
        foreach (glob(sys_get_temp_dir() . '/grscan_disp_*') ?: [] as $f) @unlink($f);
        return 'apagado';
    } catch (Throwable $e) {
        error_log('GR Scan Google Agenda (apagar atendimento ' . $id . '): ' . $e->getMessage());
        return 'erro';
    }
}

/* Chamado a cada mudança registrada do atendimento */
function atd_google_do_evento(int $id, ?string $de, string $para): void {
    $r = '';
    if ($para === 'agendado' && $de === 'pre_agendado') $r = atd_google_criar($id);
    elseif ($para === 'cancelado') $r = atd_google_apagar($id);
    elseif ($para === 'remarcado') {
        $tinha = ($a = atendimento_por_id($id)) && (string)$a['google_eventos'] !== '';
        if ($tinha) { $r = atd_google_apagar($id); if ($r === 'apagado') $r = atd_google_criar($id) === 'criado' ? 'atualizado' : 'erro'; }
    }
    if ($r !== '') $GLOBALS['atd_google_ultimo'] = $r;
}

/* Para o redirecionamento do painel: &google=... com o resultado da última sincronização */
function atd_google_param(): string {
    $r = $GLOBALS['atd_google_ultimo'] ?? '';
    return $r !== '' ? '&google=' . $r : '';
}

const ATD_GOOGLE_AVISOS = [
    'criado' => ['Escaneamento e deslocamento (ida e volta) criados no Google Agenda.', 'ok'],
    'atualizado' => ['Eventos do Google Agenda atualizados para a nova data.', 'ok'],
    'apagado' => ['Eventos apagados do Google Agenda.', 'ok'],
    'sem_agenda' => ['Google Agenda não conectado: crie o evento à mão na agenda.', 'erro'],
    'erro' => ['Não foi possível atualizar o Google Agenda agora: confira a agenda e ajuste à mão.', 'erro'],
];
