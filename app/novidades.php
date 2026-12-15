<?php
/* Novidades do portal das clínicas: gravadas quando um caso muda de situação, quando sai uma cobrança,
   um pagamento ou uma nota fiscal. A clínica vê no sininho e no Início (o papel Dentista não vê as financeiras). */
declare(strict_types=1);

function portal_novidade(int $clinicaId, string $tipo, string $texto, ?int $atendimentoId = null, ?int $dentistaId = null, string $link = ''): void {
    try {
        db()->prepare('INSERT INTO portal_novidades (clinica_id, atendimento_id, dentista_id, tipo, texto, link, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$clinicaId, $atendimentoId, $dentistaId, $tipo, mb_substr($texto, 0, 300), $link, agora()]);
    } catch (Throwable $e) { error_log('portal_novidade: ' . $e->getMessage()); } // novidade nunca derruba a operação
}

/* Novidade a partir de uma mudança de situação do caso (chamada por atendimento_evento) */
function portal_novidade_do_evento(int $atendimentoId, ?string $de, string $para, string $nota): void {
    $st = db()->prepare('SELECT id, numero, clinica_id, dentista_id, data_hora FROM atendimentos WHERE id = ?');
    $st->execute([$atendimentoId]);
    $a = $st->fetch();
    if (!$a) return;
    $n = $a['numero']; $t = strtotime($a['data_hora']);
    $quando = date('d/m', $t) . ' às ' . date('H:i', $t);
    [$tipo, $texto] = match ($para) {
        'pre_agendado' => ['caso', "Pedido de escaneamento $n recebido. A GR Scan confirma o horário em breve."],
        'agendado' => ['caso', $de === 'pre_agendado' ? "Pedido $n confirmado: escaneamento em $quando." : "Escaneamento $n agendado para $quando."],
        'remarcado' => ['caso', "Escaneamento $n remarcado" . ($nota !== '' ? " ($nota)." : " para $quando.")],
        'confirmado' => ['caso', "Escaneamento $n confirmado para $quando."],
        'realizado' => ['caso', "Escaneamento $n realizado. Os arquivos chegam em seguida."],
        'arquivos_enviados' => ['caso', "Arquivos do caso $n disponíveis para baixar."],
        'faturado' => ['financeiro', "Caso $n faturado: a cobrança está no Financeiro."],
        'pago' => ['financeiro', "Pagamento do caso $n confirmado. Obrigado!"],
        'cancelado' => ['caso', $de === 'pre_agendado' ? "Pedido $n não pôde ser atendido nesse horário. Fale com a GR Scan para remarcar." : "Escaneamento $n cancelado."],
        default => [null, null],
    };
    if ($tipo === null) return;
    portal_novidade((int)$a['clinica_id'], $tipo, $texto, (int)$a['id'], $a['dentista_id'] !== null ? (int)$a['dentista_id'] : null,
        $tipo === 'financeiro' ? 'financeiro.php' : 'caso.php?id=' . (int)$a['id']);
}
