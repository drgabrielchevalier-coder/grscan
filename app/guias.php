<?php
/* ============================================================
   GR Scan — guias e comprovantes em PDF (agendamento, escaneamento realizado, motoboy e extrato)
   Desenho: docs/superpowers/specs/2026-12-19-guias-pdf-design.md
   ============================================================ */
declare(strict_types=1);
require_once __DIR__ . '/atendimentos.php';
require_once __DIR__ . '/arquivos.php';
require_once __DIR__ . '/asaas.php';
require_once __DIR__ . '/guias-pdf.php';

/* ---------- Sistema → Guias: dados da GR Scan e textos fixos ---------- */

const GUIAS_CONFIG_CAMPOS = ['empresa' => 60, 'descricao' => 120, 'telefone' => 40, 'site' => 80, 'documento' => 30, 'endereco' => 200,
    'aviso_agendamento' => 600, 'texto_recebimento' => 120];

function guias_config(): array {
    $r = db()->query('SELECT * FROM guias_config WHERE id = 1')->fetch() ?: [];
    $c = [];
    foreach (GUIAS_CONFIG_CAMPOS as $k => $_) $c[$k] = trim((string)($r[$k] ?? '')) !== '' ? (string)$r[$k] : GUIA_EMPRESA_PADRAO[$k];
    return $c;
}

/* Grava (campo vazio = volta ao padrão). Devolve erros. */
function guias_config_salvar(array $d, int $adminId): array {
    $x = [];
    foreach (GUIAS_CONFIG_CAMPOS as $k => $max) $x[$k] = mb_substr(trim(str_replace("\r\n", "\n", (string)($d[$k] ?? ''))), 0, $max);
    foreach (['empresa', 'descricao', 'telefone', 'site', 'documento', 'endereco', 'texto_recebimento'] as $k) $x[$k] = preg_replace('/\s+/', ' ', $x[$k]);
    if ($x['site'] !== '' && preg_match('#^https?://#i', $x['site'])) $x['site'] = preg_replace('#^https?://#i', '', $x['site']);
    $existe = (bool)db()->query('SELECT COUNT(*) FROM guias_config WHERE id = 1')->fetchColumn();
    $cols = array_keys($x);
    if ($existe) db()->prepare('UPDATE guias_config SET ' . implode(' = ?, ', $cols) . ' = ?, atualizado_em = ? WHERE id = 1')->execute([...array_values($x), agora()]);
    else db()->prepare('INSERT INTO guias_config (id, ' . implode(', ', $cols) . ', atualizado_em) VALUES (1, ' . str_repeat('?, ', count($cols)) . '?)')->execute([...array_values($x), agora()]);
    auditar($adminId, 'guias_config', ['campos' => array_keys(array_filter($x, 'strlen'))]);
    return [];
}

/* ---------- Tipos, código e leitura ---------- */

const GUIA_TIPOS = ['agendamento' => 'Comprovante de agendamento', 'realizado' => 'Comprovante de escaneamento', 'motoboy' => 'Guia do motoboy', 'extrato' => 'Extrato do período'];
const GUIA_SITUACOES = ['valida' => 'Válida', 'substituida' => 'Substituída', 'cancelada' => 'Cancelada'];
const GUIA_STATUS_AGENDAMENTO = ['agendado', 'confirmado'];
const GUIA_STATUS_REALIZADO = ['realizado', 'arquivos_enviados', 'faturado', 'pago'];
const GUIA_FORMATOS = ['STL', 'PLY', 'OBJ', 'ZIP', 'PDF'];
const GUIA_DIAS = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];
const GUIA_CODIGO_ALFABETO = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

function guia_codigo(): string {
    do {
        $c = 'GR';
        for ($i = 0; $i < 10; $i++) $c .= GUIA_CODIGO_ALFABETO[random_int(0, strlen(GUIA_CODIGO_ALFABETO) - 1)];
        $st = db()->prepare('SELECT COUNT(*) FROM guias WHERE codigo = ?'); $st->execute([$c]);
    } while ((int)$st->fetchColumn());
    return $c;
}

/* Código digitado ou lido do QR (link inteiro, minúsculas, espaços): devolve "GR…" ou '' */
function guia_codigo_normalizar(string $raw): string {
    $v = trim(rawurldecode($raw));
    if (preg_match('/[?&]c=([A-Za-z0-9]+)/', $v, $m)) $v = $m[1];
    $v = strtoupper(preg_replace('/[\s-]+/', '', $v));
    return preg_match('/^GR[' . GUIA_CODIGO_ALFABETO . ']{10}$/', $v) ? $v : '';
}

function guia_por_id(int $id): ?array {
    $st = db()->prepare('SELECT g.*, c.nome AS clinica_nome, a.numero AS atendimento_numero, ad.nome AS admin_nome FROM guias g
        JOIN clinicas c ON c.id = g.clinica_id LEFT JOIN atendimentos a ON a.id = g.atendimento_id LEFT JOIN admins ad ON ad.id = g.criado_por WHERE g.id = ?');
    $st->execute([$id]);
    $g = $st->fetch();
    if (!$g) return null;
    $g['dados'] = json_decode((string)$g['dados_json'], true) ?: [];
    return $g;
}

function guia_por_codigo(string $codigo): ?array {
    $c = guia_codigo_normalizar($codigo);
    if ($c === '') return null;
    $st = db()->prepare('SELECT id FROM guias WHERE codigo = ?'); $st->execute([$c]);
    $id = $st->fetchColumn();
    return $id ? guia_por_id((int)$id) : null;
}

function guias_do_caso(int $atendimentoId): array {
    $st = db()->prepare('SELECT g.*, ad.nome AS admin_nome FROM guias g LEFT JOIN admins ad ON ad.id = g.criado_por WHERE g.atendimento_id = ? ORDER BY g.id DESC');
    $st->execute([$atendimentoId]);
    return $st->fetchAll();
}

function guias_da_clinica(int $clinicaId, string $tipo = ''): array {
    $st = db()->prepare('SELECT g.*, ad.nome AS admin_nome FROM guias g LEFT JOIN admins ad ON ad.id = g.criado_por WHERE g.clinica_id = ?' . ($tipo !== '' ? ' AND g.tipo = ?' : '') . ' ORDER BY g.id DESC');
    $st->execute($tipo !== '' ? [$clinicaId, $tipo] : [$clinicaId]);
    return $st->fetchAll();
}

function guia_caminho(array $g): ?string {
    if ($g['arquivo'] === '' || str_contains($g['arquivo'], '..')) return null;
    $p = pasta_dados() . '/guias/' . $g['arquivo'];
    return is_file($p) ? $p : null;
}

function guia_nome_arquivo(array $g): string {
    $rot = ['agendamento' => 'comprovante-agendamento', 'realizado' => 'comprovante-escaneamento', 'motoboy' => 'guia-motoboy', 'extrato' => 'extrato'][$g['tipo']] ?? 'guia';
    return $rot . '-' . guia_numero_fmt((int)$g['id']) . '-gr-scan.pdf';
}

/* Pode gerar este tipo para o caso? */
function guia_tipo_permitido(string $tipo, array $a): bool {
    if ($tipo === 'agendamento') return in_array($a['status'], GUIA_STATUS_AGENDAMENTO, true);
    if ($tipo === 'realizado') return in_array($a['status'], GUIA_STATUS_REALIZADO, true);
    if ($tipo === 'motoboy') return $a['status'] !== 'cancelado';
    return false;
}

/* ---------- Dados do caso (o que o formulário traz preenchido) ---------- */

function guia_brl(int $c): string { return 'R$ ' . number_format($c / 100, 2, ',', '.'); }

function guia_quando(string $dataHora, bool $comHora = true): string {
    $t = strtotime($dataHora);
    if (!$t) return '';
    return GUIA_DIAS[(int)date('w', $t)] . ', ' . date('d/m/Y', $t) . ($comHora ? ' às ' . date('H:i', $t) : '');
}

function guia_itens_caso(array $itens): array {
    return array_map(fn($it) => [
        'dente' => (string)$it['dente'],
        'implante' => implode(' ', array_filter([trim((string)$it['marca_implante']), trim((string)$it['conexao']), trim((string)$it['plataforma'])], 'strlen')),
        'scan_body' => (string)$it['scan_body'], 'tibase' => (string)$it['tibase'],
    ], $itens);
}

/* Quando o caso foi realizado e quando os arquivos foram enviados (pela linha do tempo e pelos links) */
function guia_datas_caso(int $atendimentoId): array {
    $st = db()->prepare("SELECT para_status, MIN(criado_em) AS em FROM atendimento_eventos WHERE atendimento_id = ? AND para_status IN ('realizado', 'arquivos_enviados') GROUP BY para_status");
    $st->execute([$atendimentoId]);
    $ev = array_column($st->fetchAll(), 'em', 'para_status');
    $st = db()->prepare('SELECT MIN(criado_em) FROM links_download WHERE atendimento_id = ?'); $st->execute([$atendimentoId]);
    $link = $st->fetchColumn() ?: null;
    return ['realizado' => $ev['realizado'] ?? null, 'arquivos' => $ev['arquivos_enviados'] ?? $link];
}

function guia_formatos_caso(int $atendimentoId): array {
    $f = [];
    foreach (arquivos_do_atendimento($atendimentoId) as $a) { $e = strtoupper(arquivo_extensao($a['nome'])); if (in_array($e, GUIA_FORMATOS, true)) $f[$e] = true; }
    return array_keys($f);
}

/* Situação da cobrança do caso em texto ("Paga em 09/12/2026", "Em aberto · vence 05/01/2027") */
function guia_situacao_cobranca(int $atendimentoId): string {
    $l = array_values(array_filter(cobrancas_listar(['atendimento' => $atendimentoId]), fn($c) => $c['status'] !== 'DELETED'));
    if (!$l) return 'Ainda não cobrado';
    $c = $l[0];
    if (in_array($c['status'], ASAAS_PAGOS, true)) return 'Paga' . ($c['pago_em'] ? ' em ' . date('d/m/Y', strtotime($c['pago_em'])) : '');
    if ($c['status'] === 'OVERDUE') return 'Vencida em ' . date('d/m/Y', strtotime($c['vencimento']));
    if (in_array($c['status'], ASAAS_ABERTOS, true)) return 'Em aberto · vence ' . date('d/m/Y', strtotime($c['vencimento']));
    return ASAAS_STATUS[$c['status']] ?? $c['status'];
}

function guia_telefones_caso(array $a): array {
    $cli = clinica_por_id((int)$a['clinica_id']);
    $den = null;
    if ($a['dentista_id']) { $st = db()->prepare('SELECT * FROM dentistas WHERE id = ?'); $st->execute([(int)$a['dentista_id']]); $den = $st->fetch() ?: null; }
    return ['clinica' => $cli && $cli['telefone'] !== '' ? telefone_formatado($cli['telefone']) : '', 'dentista' => $den && $den['telefone'] !== '' ? telefone_formatado($den['telefone']) : ''];
}

/* Valores iniciais do formulário de cada guia do caso */
function guia_form_padrao(string $tipo, array $a): array {
    $cli = clinica_por_id((int)$a['clinica_id']);
    $tel = guia_telefones_caso($a);
    $cfg = guias_config();
    $datas = guia_datas_caso((int)$a['id']);
    $dt = fn(?string $x) => $x ? str_replace(' ', 'T', substr($x, 0, 16)) : '';
    $f = [
        'data_hora' => $dt($a['data_hora']),
        'endereco' => trim((string)$a['endereco']) !== '' ? trim((string)$a['endereco']) : ($cli ? endereco_linha($cli) : ''),
        'telefone_de' => $tel['dentista'] !== '' ? 'dentista' : 'clinica', 'telefone_outro' => '',
        'mostrar_paciente' => '1', 'paciente' => (string)$a['paciente_ref'],
        'obs' => (string)$a['obs'],
        'mostrar_valores' => '1',
        'valor' => $a['valor_centavos'] !== null ? number_format((int)$a['valor_centavos'] / 100, 2, ',', '.') : '',
        'valor_descricao' => atendimento_valor_descricao($a),
    ];
    if ($tipo === 'agendamento') $f['aviso'] = $cfg['aviso_agendamento'];
    if ($tipo === 'realizado') $f += [
        'realizado_em' => $dt($datas['realizado'] ?? $a['data_hora']),
        'arquivos_em' => $dt($datas['arquivos']),
        'formatos' => guia_formatos_caso((int)$a['id']) ?: ['STL'],
        'laboratorio' => (string)($a['laboratorio_nome'] ?? ''),
        'cobranca' => guia_situacao_cobranca((int)$a['id']),
    ];
    return $f;
}

/* Valida o formulário e monta a cópia dos dados que vai para a guia. Devolve [dados, erros] */
function guia_dados_validar(string $tipo, array $a, array $p): array {
    $e = [];
    $txt = fn(string $k, int $max) => texto((string)($p[$k] ?? ''), $max);
    $quando = data_hora_normalizar((string)($p['data_hora'] ?? ''));
    if (!$quando) $e[] = 'Informe a data e a hora do atendimento.';
    $tel = guia_telefones_caso($a);
    $de = in_array($p['telefone_de'] ?? '', ['clinica', 'dentista', 'outro', 'nenhum'], true) ? $p['telefone_de'] : 'clinica';
    $telefone = $de === 'outro' ? $txt('telefone_outro', 40) : ($de === 'nenhum' ? '' : $tel[$de]);
    if ($de === 'outro' && $telefone === '') $e[] = 'Informe o telefone (opção "outro").';
    $valor = null;
    if (!empty($p['mostrar_valores']) && trim((string)($p['valor'] ?? '')) !== '') {
        $valor = dinheiro_para_centavos((string)$p['valor']);
        if ($valor === false) { $e[] = 'Valor inválido (ex.: 480,00).'; $valor = null; }
    }
    $cli = clinica_por_id((int)$a['clinica_id']);
    $den = '';
    if ($a['dentista_id']) { $st = db()->prepare('SELECT nome, cro FROM dentistas WHERE id = ?'); $st->execute([(int)$a['dentista_id']]); $dd = $st->fetch(); if ($dd) $den = $dd['nome'] . ($dd['cro'] !== '' ? ' · CRO ' . $dd['cro'] : ''); }
    $d = [
        'caso' => (string)$a['numero'],
        'data_hora' => $quando ?: '', 'quando' => $quando ? guia_quando($quando) : '',
        'paciente' => !empty($p['mostrar_paciente']) ? $txt('paciente', 30) : '',
        'clinica' => (string)($cli['nome'] ?? ''), 'clinica_documento' => $cli && $cli['documento'] !== '' ? documento_formatado($cli['documento']) : '',
        'dentista' => $den, 'telefone' => $telefone,
        'endereco' => $txt('endereco', 240),
        'itens' => guia_itens_caso(atendimento_itens((int)$a['id'])),
        'obs' => texto((string)($p['obs'] ?? ''), 1000),
        'mostrar_valores' => !empty($p['mostrar_valores']),
        'valor' => $valor, 'valor_descricao' => $txt('valor_descricao', 160),
    ];
    if ($tipo === 'agendamento') $d['aviso'] = texto(str_replace("\r\n", "\n", (string)($p['aviso'] ?? '')), 600);
    if ($tipo === 'realizado') {
        $re = data_hora_normalizar((string)($p['realizado_em'] ?? ''));
        if (!$re) $e[] = 'Informe quando o escaneamento foi realizado.';
        $ae = trim((string)($p['arquivos_em'] ?? '')) !== '' ? data_hora_normalizar((string)$p['arquivos_em']) : '';
        if ($ae === null || $ae === false) { $e[] = 'Data de envio dos arquivos inválida.'; $ae = ''; }
        $d += [
            'realizado_em' => $re ? date('d/m/Y \à\s H:i', strtotime($re)) : '',
            'arquivos_em' => $ae ? date('d/m/Y \à\s H:i', strtotime($ae)) : '',
            'formatos' => array_values(array_intersect(GUIA_FORMATOS, (array)($p['formatos'] ?? []))),
            'laboratorio' => $txt('laboratorio', 120),
            'cobranca' => !empty($p['mostrar_valores']) ? $txt('cobranca', 80) : '',
            'texto_recebimento' => guias_config()['texto_recebimento'],
        ];
    }
    return [$d, $e];
}

/* ---------- Guia do motoboy ---------- */

const GUIA_MOTOBOY_PERIODOS = ['M' => 'M (manhã)', 'T' => 'T (tarde)', 'livre' => 'Horário'];
const GUIA_MOTOBOY_ATALHOS = ['Moldagem', 'Modelo de gesso', 'Componentes do implante', 'Scan bodies', 'Documentos'];
const GUIA_ENDERECO_CAMPOS = ['endereco' => 160, 'numero' => 20, 'complemento' => 80, 'bairro' => 80, 'cidade' => 80, 'uf' => 2, 'cep' => 9];

/* Destinos possíveis do motoboy: clínica do caso e, se houver, o laboratório do caso, com o endereço do cadastro */
function guia_motoboy_destinos(array $a): array {
    $parte = fn(array $r) => ['endereco' => (string)($r['endereco'] ?? ''), 'numero' => (string)($r['numero'] ?? ''), 'complemento' => (string)($r['complemento'] ?? ''),
        'bairro' => (string)($r['bairro'] ?? ''), 'cidade' => (string)($r['cidade'] ?? ''), 'uf' => (string)($r['uf'] ?? ''), 'cep' => cep_formatado((string)($r['cep'] ?? ''))];
    $cli = clinica_por_id((int)$a['clinica_id']) ?: [];
    $tel = guia_telefones_caso($a);
    $nomeCli = (string)($cli['nome'] ?? '');
    if (!empty($a['dentista_nome'])) $nomeCli .= ' · ' . $a['dentista_nome'];
    $end = $parte($cli);
    // Endereço próprio do atendimento (texto livre) vale para a clínica
    if (trim((string)$a['endereco']) !== '') $end = ['endereco' => trim((string)$a['endereco'])] + array_fill_keys(array_keys(GUIA_ENDERECO_CAMPOS), '');
    $d = ['clinica' => ['rotulo' => 'Clínica do caso', 'nome' => $nomeCli, 'telefone' => $tel['clinica'] ?: $tel['dentista']] + $end];
    if (!empty($a['laboratorio_id']) && ($lab = laboratorio_por_id((int)$a['laboratorio_id'])))
        $d['laboratorio'] = ['rotulo' => 'Laboratório do caso', 'nome' => $lab['nome'] . (($lab['contato'] ?? '') !== '' ? ' · ' . $lab['contato'] : ''),
            'telefone' => ($lab['telefone'] ?? '') !== '' ? telefone_formatado($lab['telefone']) : ''] + $parte($lab);
    $d['outro'] = ['rotulo' => 'Outro', 'nome' => '', 'telefone' => ''] + array_fill_keys(array_keys(GUIA_ENDERECO_CAMPOS), '');
    return $d;
}

function guia_motoboy_form_padrao(array $a): array {
    $c = guia_motoboy_destinos($a)['clinica'];
    unset($c['rotulo']);
    return ['visita_tipo' => 'coleta', 'destino' => 'clinica', 'data' => date('Y-m-d'), 'periodo' => (int)date('H') < 12 ? 'M' : 'T', 'horario' => '', 'o_que' => ''] + $c;
}

/* Valida o formulário do motoboy. Sem paciente e sem valores. Devolve [dados, erros] */
function guia_motoboy_validar(array $a, array $p): array {
    $e = [];
    $txt = fn(string $k, int $max) => texto((string)($p[$k] ?? ''), $max);
    $tipo = in_array($p['visita_tipo'] ?? '', ['entrega', 'coleta'], true) ? $p['visita_tipo'] : '';
    if ($tipo === '') $e[] = 'Escolha Entrega ou Coleta.';
    $destinos = guia_motoboy_destinos($a);
    $destino = isset($destinos[$p['destino'] ?? '']) ? $p['destino'] : 'clinica';
    $nome = $txt('nome', 120);
    if ($nome === '') $e[] = 'Informe o destinatário.';
    $end = [];
    foreach (GUIA_ENDERECO_CAMPOS as $k => $max) $end[$k] = $txt($k, $max);
    $end['uf'] = strtoupper($end['uf']);
    if ($end['endereco'] === '') $e[] = 'Informe o endereço.';
    if ($end['uf'] !== '' && !in_array($end['uf'], UFS, true)) $e[] = 'UF inválida.';
    $cep = so_digitos($end['cep']);
    if ($cep !== '' && strlen($cep) !== 8) $e[] = 'CEP inválido (8 dígitos).';
    $end['cep'] = cep_formatado($cep);
    $data = (string)($p['data'] ?? '');
    $dt = DateTime::createFromFormat('!Y-m-d', $data);
    if (!$dt || $dt->format('Y-m-d') !== $data) { $e[] = 'Informe a data da visita.'; $data = ''; }
    elseif ($data < date('Y-m-d')) $e[] = 'A data da visita não pode ser antes de hoje.';
    $periodo = isset(GUIA_MOTOBOY_PERIODOS[$p['periodo'] ?? '']) ? $p['periodo'] : 'M';
    $horario = $txt('horario', 40);
    if ($periodo === 'livre' && $horario === '') $e[] = 'Informe o horário (opção "Horário").';
    $oque = texto(str_replace("\r\n", "\n", (string)($p['o_que'] ?? '')), 500);
    if ($oque === '') $e[] = 'Informe o que levar ou coletar.';
    $quando = $data !== '' ? GUIA_DIAS[(int)date('w', strtotime($data))] . ', ' . date('d/m/Y', strtotime($data)) : '';
    $per = $periodo === 'livre' ? $horario : GUIA_MOTOBOY_PERIODOS[$periodo];
    return [[
        'caso' => (string)$a['numero'],
        'visita_tipo' => $tipo === 'entrega' ? 'Entrega' : 'Coleta',
        'data' => $data, 'periodo' => $periodo, 'horario' => $horario,
        'visita' => trim($quando . ' · ' . $per, ' ·'),
        'destino' => $destino, 'destinatario' => $nome, 'telefone' => $txt('telefone', 40),
        'o_que' => $oque,
    ] + $end, $e];
}

function guia_pdf_motoboy(GuiaPDF $p, array $g): void {
    $d = $g['dados'];
    $p->rodapeTxt = '';
    $p->SetAutoPageBreak(false);
    $gerada = date('d/m/Y H:i', strtotime($g['criado_em']));
    $cid = implode(' / ', array_filter([$d['cidade'], $d['uf']], 'strlen'));
    $rua = implode(', ', array_filter([$d['endereco'], $d['numero']], 'strlen'));
    foreach (['Via GR Scan', 'Via do cliente'] as $i => $via) {
        $y0 = $i ? 158 : 12;
        $y = $p->cabecalho('Motoboy: ' . $d['visita_tipo'], $via . ' · gerada em ' . $gerada, (int)$g['id'], (string)$g['codigo'], $y0, 22);
        $y = $p->secao('Destinatário', $y);
        $y = $p->campos([['Destinatário', $d['destinatario'], 125], ['Telefone', $d['telefone'] ?: '-', 55]], $y, 15, 10);
        $y = $p->campos([['Endereço', $rua ?: '-', 90], ['Complemento', $d['complemento'] ?: '-', 90]], $y, 15, 10);
        $y = $p->campos([['Bairro', $d['bairro'] ?: '-', 60], ['Cidade / UF', $cid ?: '-', 70], ['CEP', $d['cep'] ?: '-', 50]], $y, 15, 10);
        $y = $p->campos([['Visita', $d['visita'], 125], ['Caso', $d['caso'], 55]], $y + 2, 15, 11);
        $y = $p->secao($d['visita_tipo'] === 'Entrega' ? 'O que entregar' : 'O que coletar', $y + 3);
        // O texto cabe até as linhas de assinatura (no máximo 5 linhas na meia folha)
        $p->SetFont('Helvetica', '', 9.5);
        $linhas = [];
        foreach (explode("\n", $p->t($d['o_que'])) as $par) {
            $l = '';
            foreach (explode(' ', $par) as $w) {
                if ($l !== '' && $p->GetStringWidth($l . ' ' . $w) > 178) { $linhas[] = $l; $l = $w; } else $l = $l === '' ? $w : $l . ' ' . $w;
            }
            $linhas[] = $l;
        }
        if (count($linhas) > 5) { $linhas = array_slice($linhas, 0, 5); $l4 = $linhas[4]; while ($l4 !== '' && $p->GetStringWidth($l4 . ' ...') > 178) $l4 = substr($l4, 0, -1); $linhas[4] = rtrim($l4) . ' ...'; }
        $p->cor(GUIA_TINTA);
        foreach ($linhas as $k => $l) { $p->SetXY(15, $y + $k * 4.6); $p->Cell(180, 4.6, $l, 0, 0, 'L'); }
        $ya = $y0 + 124;
        $p->assinatura('Recebido / entregue por (nome)', 15, $ya, 70);
        $p->assinatura('Assinatura', 92, $ya, 58);
        $p->assinatura('Data e hora', 157, $ya, 38);
    }
    $p->cor(GUIA_SUAVE, 'D'); $p->SetLineWidth(0.2);
    for ($x = 15; $x < 195; $x += 4) $p->Line($x, 148.5, $x + 2, 148.5);
    $p->SetFillColor(255, 255, 255); $p->Rect(91, 146.5, 28, 4, 'F');
    $p->SetXY(91, 147); $p->SetFont('Helvetica', '', 6.5); $p->cor(GUIA_SUAVE); $p->Cell(28, 3, $p->t('✂ corte aqui'), 0, 0, 'C');
}

/* ---------- Extrato do período (ficha da clínica) ---------- */

function guia_extrato_form_padrao(): array {
    return ['de' => date('Y-m-01'), 'ate' => date('Y-m-t'), 'dentista' => '', 'mostrar_pacientes' => '1', 'mostrar_cobrancas' => '1', 'obs' => ''];
}

/* Situação da cobrança no extrato e o grupo dela nos totais (pago, vencer, vencido ou fora) */
function guia_extrato_situacao(array $c): array {
    if (in_array($c['status'], ASAAS_PAGOS, true)) return ['Paga', 'pago'];
    if (in_array($c['status'], ASAAS_ABERTOS, true))
        return $c['status'] === 'OVERDUE' || $c['vencimento'] < date('Y-m-d') ? ['Vencida', 'vencido'] : ['A vencer', 'vencer'];
    return [ASAAS_STATUS[$c['status']] ?? $c['status'], 'fora'];
}

/* Monta o extrato: atendimentos (menos os cancelados) e cobranças com vencimento no período. Devolve [dados, erros] */
function guia_dados_extrato(array $cli, array $p): array {
    $e = [];
    $data = function (string $k) use ($p) { $v = (string)($p[$k] ?? ''); $d = DateTime::createFromFormat('!Y-m-d', $v); return $d && $d->format('Y-m-d') === $v ? $v : ''; };
    $de = $data('de'); $ate = $data('ate');
    if ($de === '' || $ate === '') $e[] = 'Informe o período (de e até).';
    elseif ($de > $ate) $e[] = 'O início do período é depois do fim.';
    elseif ((strtotime($ate) - strtotime($de)) / 86400 > 366) $e[] = 'O período pode ter no máximo 1 ano.';
    $dent = null;
    $did = (int)($p['dentista'] ?? 0);
    if ($did) {
        $st = db()->prepare('SELECT id, nome, cro FROM dentistas WHERE id = ? AND clinica_id = ?'); $st->execute([$did, (int)$cli['id']]);
        $dent = $st->fetch() ?: null;
        if (!$dent) $e[] = 'Dentista não encontrado nesta clínica.';
    }
    if ($e) return [[], $e];
    $mostrarPac = !empty($p['mostrar_pacientes']); $mostrarCob = !empty($p['mostrar_cobrancas']);
    $w = $did ? ' AND t.dentista_id = ?' : '';
    $st = db()->prepare("SELECT t.id, t.numero, t.data_hora, t.paciente_ref, t.valor_centavos, d.nome AS dentista_nome FROM atendimentos t LEFT JOIN dentistas d ON d.id = t.dentista_id
        WHERE t.clinica_id = ? AND t.excluido_em IS NULL AND t.status <> 'cancelado' AND substr(t.data_hora, 1, 10) BETWEEN ? AND ?$w ORDER BY t.data_hora, t.id");
    $st->execute($did ? [(int)$cli['id'], $de, $ate, $did] : [(int)$cli['id'], $de, $ate]);
    $atds = []; $servicos = 0;
    foreach ($st->fetchAll() as $t) {
        $n = count(atendimento_itens((int)$t['id']));
        $servicos += (int)$t['valor_centavos'];
        $atds[] = ['data' => date('d/m', strtotime($t['data_hora'])), 'caso' => (string)$t['numero'], 'dentista' => (string)($t['dentista_nome'] ?? ''),
            'paciente' => $mostrarPac ? (string)$t['paciente_ref'] : '', 'itens' => $n ? $n . ($n === 1 ? ' elemento' : ' elementos') : '',
            'valor' => $t['valor_centavos'] === null ? null : (int)$t['valor_centavos']];
    }
    $cobs = []; $tot = ['servicos' => $servicos, 'pago' => 0, 'vencer' => 0, 'vencido' => 0];
    if ($mostrarCob) {
        $st = db()->prepare("SELECT b.*, t.numero AS atendimento_numero FROM cobrancas b LEFT JOIN atendimentos t ON t.id = b.atendimento_id
            WHERE b.clinica_id = ? AND b.status <> 'DELETED' AND b.vencimento BETWEEN ? AND ?" . ($did ? ' AND t.dentista_id = ?' : '') . ' ORDER BY b.vencimento, b.id');
        $st->execute($did ? [(int)$cli['id'], $de, $ate, $did] : [(int)$cli['id'], $de, $ate]);
        foreach ($st->fetchAll() as $c) {
            [$sit, $grupo] = guia_extrato_situacao($c);
            if (isset($tot[$grupo])) $tot[$grupo] += (int)$c['valor_centavos'];
            $cobs[] = ['descricao' => $c['descricao'] !== '' ? $c['descricao'] : 'Escaneamento' . ($c['atendimento_numero'] ? ' ' . $c['atendimento_numero'] : ''),
                'vencimento' => date('d/m/Y', strtotime($c['vencimento'])), 'valor' => (int)$c['valor_centavos'], 'situacao' => $sit,
                'pago_em' => $grupo === 'pago' && $c['pago_em'] ? date('d/m/Y', strtotime($c['pago_em'])) : '—'];
        }
    }
    $tot['saldo'] = $tot['vencer'] + $tot['vencido'];
    return [[
        'de' => $de, 'ate' => $ate, 'periodo' => date('d/m/Y', strtotime($de)) . ' a ' . date('d/m/Y', strtotime($ate)),
        'clinica' => (string)$cli['nome'], 'clinica_documento' => $cli['documento'] !== '' ? documento_formatado($cli['documento']) : '',
        'dentista' => $dent ? $dent['nome'] . ($dent['cro'] !== '' ? ' · CRO ' . $dent['cro'] : '') : 'Todos',
        'mostrar_pacientes' => $mostrarPac, 'mostrar_cobrancas' => $mostrarCob,
        'atendimentos' => $atds, 'cobrancas' => $cobs, 'totais' => $tot,
        'obs' => texto(str_replace("\r\n", "\n", (string)($p['obs'] ?? '')), 600),
    ], []];
}

/* Gera o extrato da clínica a partir do formulário. Devolve [id|null, erros] */
function guia_gerar_extrato(int $clinicaId, array $post, int $adminId): array {
    $cli = clinica_por_id($clinicaId);
    if (!$cli) return [null, ['Clínica não encontrada.']];
    [$d, $e] = guia_dados_extrato($cli, $post);
    if ($e) return [null, $e];
    [$id, $erro] = guia_criar('extrato', ['clinica_id' => $clinicaId, 'atendimento_id' => null, 'dentista_id' => ((int)($post['dentista'] ?? 0)) ?: null], $d, $adminId);
    return [$id, $erro ? [$erro] : []];
}

function guia_pdf_extrato(GuiaPDF $p, array $g): void {
    $d = $g['dados'];
    $y = $p->cabecalho(GUIA_TIPOS['extrato'], $d['periodo'], (int)$g['id'], (string)$g['codigo']);
    $y = $p->campos([['Clínica', $d['clinica'] . ($d['clinica_documento'] !== '' ? ' · ' . $d['clinica_documento'] : ''), 120], ['Dentista', $d['dentista'], 60]], $y);
    $y = $p->secao('Atendimentos', $y + 6);
    if ($d['atendimentos']) {
        $pac = $d['mostrar_pacientes'];
        $cab = $pac ? ['Data', 'Caso', 'Dentista', 'Paciente', 'Itens', 'Valor'] : ['Data', 'Caso', 'Dentista', 'Itens', 'Valor'];
        $larg = $pac ? [18, 32, 50, 25, 30, 25] : [18, 32, 70, 35, 25];
        $y = $p->tabela($cab, $larg, array_map(function ($a) use ($pac) {
            $l = [$a['data'], $a['caso'], $a['dentista'] ?: '-'];
            if ($pac) $l[] = $a['paciente'] ?: '-';
            return array_merge($l, [$a['itens'] ?: '-', $a['valor'] === null ? '-' : guia_brl((int)$a['valor'])]);
        }, $d['atendimentos']), $y, [count($cab) - 1 => 'R']);
    } else $y = $p->texto('Nenhum movimento no período.', $y, 9, 'I');
    if ($d['mostrar_cobrancas']) {
        $y = $p->secao('Cobranças', $y + 6);
        if ($d['cobrancas']) $y = $p->tabela(['Descrição', 'Vencimento', 'Valor', 'Situação', 'Pago em'], [66, 28, 28, 30, 28],
            array_map(fn($c) => [$c['descricao'], $c['vencimento'], guia_brl((int)$c['valor']), $c['situacao'], $c['pago_em']], $d['cobrancas']), $y, [2 => 'R', 3 => 'C', 4 => 'C']);
        else $y = $p->texto('Nenhuma cobrança com vencimento no período.', $y, 9, 'I');
    }
    if ($d['obs'] !== '') { $y = $p->secao('Observações', $y + 6); $y = $p->texto($d['obs'], $y); }
    $t = $d['totais'];
    $linhas = [['Serviços no período', $t['servicos']]];
    if ($d['mostrar_cobrancas']) $linhas = array_merge($linhas, [['Pago', $t['pago']], ['Em aberto a vencer', $t['vencer']], ['Vencido', $t['vencido']]]);
    $y = $p->garantir($y + 8, count($linhas) * 6 + ($d['mostrar_cobrancas'] ? 12 : 0));
    foreach ($linhas as [$k, $v]) {
        $p->SetXY(115, $y); $p->SetFont('Helvetica', '', 9); $p->cor(GUIA_SUAVE); $p->Cell(45, 6, $p->t($k));
        $p->cor(GUIA_TINTA); $p->Cell(35, 6, $p->t(guia_brl((int)$v)), 0, 0, 'R'); $y += 6;
    }
    if ($d['mostrar_cobrancas']) {
        $p->cor(GUIA_OURO, 'F'); $p->Rect(115, $y + 1, 80, 9, 'F'); $p->SetXY(117, $y + 2.5); $p->SetFont('Helvetica', 'B', 10); $p->SetTextColor(255, 255, 255);
        $p->Cell(43, 6, $p->t('Saldo em aberto')); $p->Cell(33, 6, $p->t(guia_brl((int)$t['saldo'])), 0, 0, 'R');
    }
}

/* ---------- Gerar, substituir, cancelar ---------- */

/* Grava a guia e o PDF. $ref: ['clinica_id', 'atendimento_id', 'dentista_id']. Devolve [id|null, erro] */
function guia_criar(string $tipo, array $ref, array $dados, int $adminId): array {
    if (!isset(GUIA_TIPOS[$tipo])) return [null, 'Tipo de guia inválido.'];
    $pdo = db();
    $codigo = guia_codigo();
    $pdo->prepare('INSERT INTO guias (codigo, tipo, clinica_id, atendimento_id, dentista_id, dados_json, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$codigo, $tipo, (int)$ref['clinica_id'], $ref['atendimento_id'] ?? null, $ref['dentista_id'] ?? null, json_enc($dados), $adminId, agora()]);
    $id = (int)$pdo->lastInsertId();
    $g = guia_por_id($id);
    try {
        $pdf = guia_pdf($g);
    } catch (Throwable $e) {
        $pdo->prepare('DELETE FROM guias WHERE id = ?')->execute([$id]);
        error_log('GR Scan guia_pdf: ' . $e->getMessage());
        return [null, 'Não foi possível gerar o PDF da guia.'];
    }
    $rel = date('Y-m') . '/guia-' . guia_numero_fmt($id) . '-' . bin2hex(random_bytes(6)) . '.pdf';
    $dir = pasta_dados() . '/guias/' . date('Y-m');
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) { $pdo->prepare('DELETE FROM guias WHERE id = ?')->execute([$id]); return [null, 'Não foi possível criar a pasta das guias.']; }
    if (@file_put_contents(pasta_dados() . '/guias/' . $rel, $pdf) === false) { $pdo->prepare('DELETE FROM guias WHERE id = ?')->execute([$id]); return [null, 'Não foi possível guardar o PDF.']; }
    $pdo->prepare('UPDATE guias SET arquivo = ? WHERE id = ?')->execute([$rel, $id]);
    // Comprovantes do caso: a guia nova substitui a anterior do mesmo tipo (que continua registrada)
    if (in_array($tipo, ['agendamento', 'realizado'], true) && !empty($ref['atendimento_id']))
        $pdo->prepare("UPDATE guias SET situacao = 'substituida', substituida_por = ? WHERE atendimento_id = ? AND tipo = ? AND situacao = 'valida' AND id <> ?")
            ->execute([$id, (int)$ref['atendimento_id'], $tipo, $id]);
    auditar($adminId, 'guia_gerada', ['guia' => $id, 'tipo' => $tipo, 'atendimento' => $ref['atendimento_id'] ?? null]);
    return [$id, null];
}

function guia_cancelar(int $id, int $adminId): bool {
    $g = guia_por_id($id);
    if (!$g || $g['situacao'] !== 'valida') return false;
    db()->prepare("UPDATE guias SET situacao = 'cancelada' WHERE id = ?")->execute([$id]);
    auditar($adminId, 'guia_cancelada', ['guia' => $id]);
    return true;
}

/* Gera a guia de um caso a partir do formulário. Devolve [id|null, erros] */
function guia_gerar_do_caso(string $tipo, int $atendimentoId, array $post, int $adminId): array {
    $a = atendimento_por_id($atendimentoId);
    if (!$a || $a['excluido_em'] !== null) return [null, ['Atendimento não encontrado.']];
    if (!guia_tipo_permitido($tipo, $a)) return [null, ['Esta guia não pode ser gerada com o atendimento em "' . (ATD_STATUS[$a['status']] ?? $a['status']) . '".']];
    [$d, $e] = $tipo === 'motoboy' ? guia_motoboy_validar($a, $post) : guia_dados_validar($tipo, $a, $post);
    if ($e) return [null, $e];
    [$id, $erro] = guia_criar($tipo, ['clinica_id' => (int)$a['clinica_id'], 'atendimento_id' => (int)$a['id'], 'dentista_id' => $a['dentista_id'] ? (int)$a['dentista_id'] : null], $d, $adminId);
    return [$id, $erro ? [$erro] : []];
}

/* Onde a guia aparece no painel (caminho relativo a admin/) */
function guia_painel_url(array $g): string {
    if ($g['tipo'] === 'extrato' || !$g['atendimento_id']) return 'clinicas.php?id=' . (int)$g['clinica_id'] . '&guia=' . (int)$g['id'] . '#extrato';
    return 'atendimentos.php?id=' . (int)$g['atendimento_id'] . '&guia=' . (int)$g['id'] . '#guias';
}

/* Campo "Rastrear guia" do painel (lista de atendimentos e início) */
function guia_form_rastrear_html(): string {
    return '<form class="filtros rastrear" method="get" action="atendimentos.php" id="rastrear"><label>Rastrear guia<input name="rastrear" id="rastrear-codigo" maxlength="200" autocomplete="off" placeholder="Código GR... ou link lido do QR"></label><button type="submit" class="btn btn--line">Rastrear</button></form>';
}

/* ---------- Envio pelo WhatsApp ---------- */

/* Quem pode receber a guia: ['dentista' => [número, saudação, rótulo], 'clinica' => [...]] (só quem tem WhatsApp) */
function guia_destinos(array $g): array {
    $r = [];
    if ($g['dentista_id']) {
        $st = db()->prepare('SELECT nome, telefone FROM dentistas WHERE id = ?'); $st->execute([(int)$g['dentista_id']]);
        $d = $st->fetch();
        $n = $d ? wa_numero((string)$d['telefone']) : '';
        if ($n !== '') $r['dentista'] = [$n, preg_match('/^dr(a)?\.?\s/iu', $d['nome']) ? $d['nome'] : 'Dr(a). ' . $d['nome'], 'Dentista · ' . telefone_formatado($n)];
    }
    $cli = clinica_por_id((int)$g['clinica_id']);
    $n = wa_numero((string)($cli['telefone'] ?? ''));
    if ($n !== '' && !(isset($r['dentista']) && $r['dentista'][0] === $n)) $r['clinica'] = [$n, 'equipe ' . $cli['nome'], 'Clínica · ' . telefone_formatado($n)];
    return $r;
}

function guia_texto_whatsapp(array $g, string $saudacao): string {
    $num = $g['atendimento_numero'] ? 'caso ' . $g['atendimento_numero'] : (string)($g['dados']['periodo'] ?? '');
    return wa_preencher(wa_modelo('guia')['texto'], ['{saudacao}' => $saudacao, '{guia}' => mb_strtolower(GUIA_TIPOS[$g['tipo']] ?? 'guia'),
        '{nguia}' => guia_numero_fmt((int)$g['id']), '{numero}' => $num, '{codigo}' => $g['codigo'], '{link}' => GUIA_URL_RASTREIO . $g['codigo'],
        '{clinica}' => (string)$g['clinica_nome']]);
}

/* Envia o PDF da guia ('dentista' ou 'clinica'). Grava quando e para quem foi e avisa no portal. Devolve [enviado, aviso]. */
function guia_enviar(int $id, string $para, int $adminId): array {
    $g = guia_por_id($id);
    if (!$g) return [false, 'Guia não encontrada.'];
    if ($g['situacao'] !== 'valida') return [false, 'Só dá para enviar guia válida.'];
    $arq = guia_caminho($g);
    if (!$arq) return [false, 'O PDF da guia não foi encontrado.'];
    $dest = guia_destinos($g);
    if (!$dest) return [false, 'Nem o dentista nem a clínica têm WhatsApp cadastrado.'];
    if (!isset($dest[$para])) $para = array_key_first($dest);
    [$num, $saud] = $dest[$para];
    if (!wa_configurado()) return [false, 'WhatsApp da GR Scan não conectado: abra o PDF e envie pelo seu WhatsApp.'];
    [$mid, $e] = wa_enviar_arquivo($num, $arq, guia_nome_arquivo($g), guia_texto_whatsapp($g, $saud),
        ['gatilho' => 'guia', 'atendimento_id' => $g['atendimento_id'] ? (int)$g['atendimento_id'] : null, 'admin_id' => $adminId]);
    if (!$mid || $e) return [false, $e ?: 'A guia não foi enviada.'];
    db()->prepare('UPDATE guias SET enviada_em = ?, enviada_para = ? WHERE id = ?')->execute([agora(), $para, $id]);
    auditar($adminId, 'guia_enviada', ['guia' => $id, 'para' => $para]);
    // Novidade no portal (a guia do motoboy é documento de rota: não vai para o portal)
    $nome = GUIA_TIPOS[$g['tipo']] . ' nº ' . guia_numero_fmt($id);
    if (in_array($g['tipo'], ['agendamento', 'realizado'], true))
        portal_novidade((int)$g['clinica_id'], 'caso', $nome . ' do caso ' . $g['atendimento_numero'] . ' disponível.', (int)$g['atendimento_id'], $g['dentista_id'] ? (int)$g['dentista_id'] : null, 'caso.php?id=' . (int)$g['atendimento_id'] . '#comprovantes');
    elseif ($g['tipo'] === 'extrato')
        portal_novidade((int)$g['clinica_id'], 'financeiro', $nome . ' (' . ($g['dados']['periodo'] ?? '') . ') disponível.', null, null, 'financeiro.php#extratos');
    return [true, null];
}

/* Formulário curto "Enviar no WhatsApp" das listas do painel (escolhe dentista ou clínica) */
function guia_form_enviar_html(array $g): string {
    if ($g['situacao'] !== 'valida') return '';
    $dest = guia_destinos($g);
    if (!$dest) return '<small class="dica">sem WhatsApp cadastrado</small>';
    $h = '<form method="post" class="guia-enviar">' . csrf_campo() . '<input type="hidden" name="acao" value="guia_enviar"><input type="hidden" name="guia" value="' . (int)$g['id'] . '">';
    if (count($dest) > 1) {
        $h .= '<select name="para" aria-label="Enviar para">';
        foreach ($dest as $k => $d) $h .= '<option value="' . $k . '">' . h($d[2]) . '</option>';
        $h .= '</select>';
    } else $h .= '<input type="hidden" name="para" value="' . h((string)array_key_first($dest)) . '" title="' . h(reset($dest)[2]) . '">';
    return $h . '<button class="btn btn--line btn--sm" data-guia-enviar="' . (int)$g['id'] . '">' . ($g['enviada_em'] ? 'Enviar de novo' : 'Enviar no WhatsApp') . '</button></form>';
}

/* ---------- Portal da clínica ---------- */

/* A pessoa do portal pode ver esta guia? Só da própria clínica, só válidas, nunca a do motoboy;
   extrato só enviado e só para Responsável e Secretaria; Dentista só os casos dele. */
function guia_portal_pode(array $g, array $u): bool {
    if ((int)$g['clinica_id'] !== (int)$u['clinica_id'] || $g['situacao'] !== 'valida' || $g['tipo'] === 'motoboy') return false;
    if ($g['tipo'] === 'extrato') return in_array($u['papel'], ['responsavel', 'secretaria'], true) && $g['enviada_em'] !== null;
    if (!$g['atendimento_id']) return false;
    $a = atendimento_por_id((int)$g['atendimento_id']);
    if (!$a || $a['excluido_em'] !== null) return false;
    return $u['papel'] !== 'dentista' || (int)$a['dentista_id'] === (int)$u['dentista_id'];
}

function guias_portal_do_caso(int $atendimentoId, array $u): array {
    return array_values(array_filter(guias_do_caso($atendimentoId), fn($g) => guia_portal_pode($g, $u)));
}

function guias_portal_extratos(array $u): array {
    return array_values(array_filter(guias_da_clinica((int)$u['clinica_id'], 'extrato'), fn($g) => guia_portal_pode($g, $u)));
}

/* ---------- PDFs ---------- */

function guia_pdf(array $g): string {
    $p = new GuiaPDF(guias_config());
    $d = $g['dados'];
    $codigo = (string)$g['codigo']; $num = (int)$g['id'];
    $gerada = 'Gerada em ' . date('d/m/Y \à\s H:i', strtotime($g['criado_em']));
    $p->rodapeTxt = 'Gerada por ' . ($g['admin_nome'] ?: 'GR Scan') . ' em ' . date('d/m/Y H:i', strtotime($g['criado_em'])) . ' · Código ' . $codigo . ' · confira em ' . guias_config()['site'] . '/guia';
    if ($g['tipo'] === 'agendamento' || $g['tipo'] === 'realizado') {
        $real = $g['tipo'] === 'realizado';
        $y = $p->cabecalho(GUIA_TIPOS[$g['tipo']], $gerada, $num, $codigo);
        $y = $p->secao($real ? 'Atendimento realizado' : 'Atendimento', $y);
        $l1 = [['Caso', $d['caso'], 40], [$real ? 'Realizado em' : 'Data e hora', $real ? $d['realizado_em'] : $d['quando'], $d['paciente'] !== '' ? 80 : 140]];
        if ($d['paciente'] !== '') $l1[] = ['Paciente', $d['paciente'], 60];
        $y = $p->campos($l1, $y);
        $l2 = [['Clínica', $d['clinica'], $d['dentista'] !== '' ? 70 : 140]];
        if ($d['dentista'] !== '') $l2[] = ['Dentista', $d['dentista'], 70];
        $l2[] = ['Telefone', $d['telefone'] ?: '-', 40];
        $y = $p->campos($l2, $y);
        if (!$real && $d['endereco'] !== '') $y = $p->campos([['Endereço do atendimento', $d['endereco'], 180]], $y);
        if ($d['itens']) {
            $y = $p->secao($real ? 'O que foi escaneado' : 'Itens previstos', $y + 6);
            $y = $p->tabela(['Dente', 'Implante / conexão', $real ? 'Scan body usado' : 'Scan body', 'TiBase'], [20, 55, 60, 45],
                array_map(fn($i) => [$i['dente'] ?: '-', $i['implante'] ?: '-', $i['scan_body'] ?: '-', $i['tibase'] ?: '-'], $d['itens']), $y);
        }
        if ($real) {
            $y = $p->secao('Arquivos', $y + 6);
            $y = $p->campos([['Laboratório', $d['laboratorio'] ?: '-', 90], ['Arquivos enviados em', $d['arquivos_em'] ?: '-', 50], ['Formato', $d['formatos'] ? implode(' + ', $d['formatos']) : '-', 40]], $y);
        }
        if ($d['obs'] !== '') { $y = $p->secao('Observações', $y + 6); $y = $p->texto($d['obs'], $y); }
        if ($d['mostrar_valores'] && $d['valor'] !== null) {
            $y = $p->secao($real ? 'Valores' : 'Valor estimado', $y + 5);
            $cols = [[$d['valor_descricao'] ?: 'Escaneamento', guia_brl((int)$d['valor']), $real && $d['cobranca'] !== '' ? 110 : 180]];
            if ($real && $d['cobranca'] !== '') $cols[] = ['Cobrança', $d['cobranca'], 70];
            $y = $p->campos($cols, $y);
        }
        if (!$real && ($d['aviso'] ?? '') !== '') $p->aviso($d['aviso'], $y + 8);
        if ($real) {
            $y = $p->garantir($y + 26, 8);
            $p->assinatura($d['texto_recebimento'] ?: GUIA_EMPRESA_PADRAO['texto_recebimento'], 15, $y, 110);
            $p->assinatura('Data', 140, $y, 55);
        }
    } elseif ($g['tipo'] === 'motoboy') guia_pdf_motoboy($p, $g);
    elseif ($g['tipo'] === 'extrato') guia_pdf_extrato($p, $g);
    return $p->Output('S');
}
