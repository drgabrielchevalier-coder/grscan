<?php
/* Atendente virtual do WhatsApp da GR Scan (IA da OpenAI, Responses API com ferramentas).
   Responde sozinha clientes e números novos, com nome fixo (padrão "Ana"), tempo de resposta natural
   (lida → digitando → mensagens curtas) e passa para a equipe quando não souber ou o assunto for sensível.
   Ferramentas: preços da tabela vigente, horários livres da agenda, atendimentos da própria clínica,
   pré-agendamento (confirmado depois no painel) e chamar a equipe. */
declare(strict_types=1);
require_once __DIR__ . '/whatsapp.php';
require_once __DIR__ . '/atendimentos.php';
require_once __DIR__ . '/publico.php';

const IA_MODELO_PADRAO = 'gpt-5.6-luna';
const IA_RITMOS = [
    // leitura (s, min-máx), digitação (caracteres por segundo, mín e máx s por mensagem), espera para juntar mensagens (s)
    'rapido' => ['nome' => 'Rápido', 'ler' => [2, 5], 'cps' => 28, 'digitar' => [2, 8], 'juntar' => 6],
    'natural' => ['nome' => 'Natural', 'ler' => [4, 15], 'cps' => 16, 'digitar' => [3, 25], 'juntar' => 15],
    'calmo' => ['nome' => 'Calmo', 'ler' => [15, 60], 'cps' => 11, 'digitar' => [5, 30], 'juntar' => 30],
];
const IA_LIMITE_SEGUIDAS = 12;   // respostas da IA sem uma pessoa entrar na conversa → passa para a equipe
const IA_TRAVA_SEG = 300;        // trava por conversa (contra responder em dobro)

/* ---------- Configuração ---------- */

function ia_cfg(): array {
    $c = db()->query('SELECT * FROM ia_config WHERE id = 1')->fetch();
    return $c ?: ['chave_cifrada' => '', 'chave_fim' => '', 'modelo' => '', 'ligado' => 0, 'nome' => 'Ana', 'ritmo' => 'natural', 'pausa_horas' => 12, 'so_fora_horario' => 0, 'instrucoes' => ''];
}
function ia_cfg_atualizar(array $campos): void {
    $campos['atualizado_em'] = agora();
    db()->prepare('UPDATE ia_config SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($campos))) . ' WHERE id = 1')->execute(array_values($campos));
}
function ia_chave(): string { return wa_decifrar(ia_cfg()['chave_cifrada']); }
function ia_modelo(): string { return ia_cfg()['modelo'] ?: IA_MODELO_PADRAO; }
function ia_nome(): string { return trim(ia_cfg()['nome']) ?: 'Ana'; }
function ia_configurada(): bool { return ia_cfg()['chave_cifrada'] !== ''; }
function ia_ligada(): bool { $c = ia_cfg(); return (int)$c['ligado'] === 1 && $c['chave_cifrada'] !== ''; }
function ia_url(): string { return rtrim(getenv('GRSCAN_OPENAI_URL') ?: 'https://api.openai.com/v1', '/'); }

/* POST /responses. Devolve ['ok', 'status', 'dados', 'erro', 'ms'] */
function ia_http(array $corpo, ?string $chave = null, int $timeout = 60): array {
    $chave ??= ia_chave();
    if ($chave === '') return ['ok' => false, 'status' => 0, 'dados' => null, 'erro' => 'Chave da OpenAI não configurada.', 'ms' => 0];
    $t0 = microtime(true);
    $ch = curl_init(ia_url() . '/responses');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $chave], CURLOPT_POSTFIELDS => json_enc($corpo)]);
    $raw = curl_exec($ch);
    $st = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $ms = (int)round((microtime(true) - $t0) * 1000);
    $d = is_string($raw) ? json_decode($raw, true) : null;
    $ok = $st >= 200 && $st < 300 && is_array($d);
    $erro = '';
    if (!$ok) {
        $erro = is_array($d) ? (string)($d['error']['message'] ?? '') : '';
        if ($erro === '') $erro = $err !== '' ? $err : 'HTTP ' . $st;
        if ($st === 401) $erro = 'a OpenAI recusou a chave (confira se foi copiada inteira e está ativa).';
    }
    return ['ok' => $ok, 'status' => $st, 'dados' => $d, 'erro' => $erro, 'ms' => $ms];
}

/* Confere a chave com uma chamada mínima e guarda cifrada. Chave vazia mantém a atual. Devolve erro ou null. */
function ia_salvar(array $d, int $adminId): ?string {
    $chave = trim((string)($d['chave'] ?? ''));
    $modelo = mb_substr(trim((string)($d['modelo'] ?? '')), 0, 60);
    if ($modelo !== '' && !preg_match('/^[\w.\-:]+$/', $modelo)) return 'Modelo inválido.';
    $campos = [
        'modelo' => $modelo,
        'ligado' => !empty($d['ligado']) ? 1 : 0,
        'nome' => mb_substr(trim((string)($d['nome'] ?? '')), 0, 30) ?: 'Ana',
        'ritmo' => isset(IA_RITMOS[$d['ritmo'] ?? '']) ? $d['ritmo'] : 'natural',
        'pausa_horas' => max(1, min(72, (int)($d['pausa_horas'] ?? 12))),
        'so_fora_horario' => !empty($d['so_fora_horario']) ? 1 : 0,
        'instrucoes' => mb_substr(trim((string)($d['instrucoes'] ?? '')), 0, 3000),
    ];
    if ($chave !== '') {
        if (!preg_match('/^sk-[\w\-]{20,}$/', $chave)) return 'A chave da OpenAI começa com "sk-". Copie a chave inteira em platform.openai.com → API keys.';
        $r = ia_http(['model' => $modelo ?: IA_MODELO_PADRAO, 'input' => 'Responda apenas: ok', 'max_output_tokens' => 16, 'store' => false], $chave, 30);
        if (!$r['ok']) return 'OpenAI: ' . $r['erro'];
        $campos['chave_cifrada'] = wa_cifrar($chave);
        $campos['chave_fim'] = substr($chave, -4);
    }
    if ($campos['ligado'] && $chave === '' && !ia_configurada()) return 'Informe a chave da OpenAI antes de ligar a atendente.';
    ia_cfg_atualizar($campos);
    auditar($adminId, 'ia_config', ['ligado' => $campos['ligado'], 'modelo' => $campos['modelo'], 'chave_nova' => $chave !== '']);
    return null;
}

function ia_uso_registrar(?int $conversaId, string $resultado, string $detalhe = '', array $usage = [], int $ms = 0): void {
    db()->prepare('INSERT INTO ia_uso (conversa_id, resultado, detalhe, tokens_entrada, tokens_saida, ms, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$conversaId, $resultado, mb_substr($detalhe, 0, 300), (int)($usage['input_tokens'] ?? 0), (int)($usage['output_tokens'] ?? 0), $ms, agora()]);
}

function ia_uso_resumo(int $dias = 7): array {
    $st = db()->prepare("SELECT substr(criado_em, 1, 10) AS dia, SUM(resultado = 'respondeu') AS respostas, SUM(resultado = 'atendente') AS passadas,
        SUM(resultado = 'erro') AS erros, SUM(tokens_entrada) AS entrada, SUM(tokens_saida) AS saida FROM ia_uso WHERE criado_em >= ? GROUP BY dia ORDER BY dia DESC");
    $st->execute([date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'))]);
    return $st->fetchAll();
}

/* ---------- Estado da conversa ---------- */

function ia_passar_para_equipe(int $conversaId, string $motivo): void {
    db()->prepare("UPDATE wa_conversas SET ia_estado = 'atendente', ia_motivo = ? WHERE id = ?")->execute([mb_substr($motivo, 0, 200), $conversaId]);
}
function ia_devolver(int $conversaId, int $adminId): void {
    db()->prepare("UPDATE wa_conversas SET ia_estado = 'ativa', ia_motivo = '', ia_pausa_ate = '', ia_seguidas = 0 WHERE id = ?")->execute([$conversaId]);
    auditar($adminId, 'ia_devolvida', ['conversa' => $conversaId]);
}
function ia_assumir(int $conversaId, int $adminId): void {
    ia_passar_para_equipe($conversaId, 'Equipe assumiu a conversa.');
    auditar($adminId, 'ia_assumida', ['conversa' => $conversaId]);
}

function ia_horario_comercial(?int $t = null): bool {
    $t ??= time();
    $dow = (int)date('N', $t); $h = (int)date('Hi', $t);
    return $dow <= 5 && $h >= 800 && $h < 1800;
}

/* A IA deve responder esta conversa agora? [sim, motivo] — se o motivo for de passar para a equipe, já passa. */
function ia_deve_responder(array $v): array {
    if (!ia_ligada()) return [false, 'desligada'];
    if (($v['ia_estado'] ?? 'ativa') !== 'ativa') return [false, 'com atendente'];
    if (($v['ia_pausa_ate'] ?? '') !== '' && $v['ia_pausa_ate'] > agora()) return [false, 'pausada (a equipe respondeu)'];
    if ((int)ia_cfg()['so_fora_horario'] && ia_horario_comercial()) return [false, 'horário comercial'];
    $st = db()->prepare('SELECT direcao, tipo, gatilho FROM wa_mensagens WHERE conversa_id = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$v['id']]);
    $ult = $st->fetch();
    if (!$ult || $ult['direcao'] !== 'entrada') return [false, 'nada a responder'];
    if ($ult['tipo'] !== 'texto') { ia_passar_para_equipe((int)$v['id'], 'Mandou ' . wa_tipo_rotulo($ult['tipo']) . '.'); return [false, 'mídia → equipe']; }
    if ((int)($v['ia_seguidas'] ?? 0) >= IA_LIMITE_SEGUIDAS) { ia_passar_para_equipe((int)$v['id'], 'Conversa longa com a atendente virtual.'); return [false, 'limite → equipe']; }
    return [true, ''];
}

/* ---------- Instruções e ferramentas ---------- */

function ia_contato(array $v): array {
    $cli = !empty($v['clinica_id']) ? clinica_por_id((int)$v['clinica_id']) : null;
    $den = null;
    if (!empty($v['dentista_id'])) { $st = db()->prepare('SELECT * FROM dentistas WHERE id = ?'); $st->execute([$v['dentista_id']]); $den = $st->fetch() ?: null; }
    return [$cli && $cli['excluido_em'] === null ? $cli : null, $den];
}

function ia_instrucoes(array $v): string {
    $nome = ia_nome();
    [$cli, $den] = ia_contato($v);
    $dias = ['', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado', 'domingo'];
    $quem = $cli
        ? "CLIENTE CADASTRADO: clínica \"{$cli['nome']}\"" . ($cli['cidade'] ? " ({$cli['cidade']})" : '') . ($den ? ", falando com o(a) dentista {$den['nome']}" : '') . '. Pode usar meus_atendimentos.'
        : 'NÚMERO NOVO (ainda não é cliente)' . ($v['nome_whats'] !== '' ? ", nome no WhatsApp: {$v['nome_whats']}" : '') . '. Trate como possível cliente. meus_atendimentos não está disponível.';
    $extra = trim(ia_cfg()['instrucoes']);
    $hoje = $dias[(int)date('N')] . ', ' . date('d/m/Y H:i');
    return <<<TXT
Você é {$nome}, atendente da GR Scan no WhatsApp. A GR Scan faz escaneamento intraoral digital com o iTero (Align) no Rio de Janeiro e região: vai até a clínica do dentista, escaneia o paciente e envia os arquivos (STL) para o laboratório ou para o dentista.

Hoje é {$hoje} (horário de Brasília).
Contato: {$quem}

COMO ESCREVER (muito importante):
- Escreva como uma pessoa no WhatsApp: frases curtas, cordiais, em português do Brasil, sem listas longas, sem markdown, sem asteriscos.
- No primeiro contato, apresente-se como "{$nome}, da GR Scan". Depois não repita a apresentação nem a saudação.
- Chame de Dr./Dra. quando souber que é dentista. Emoji só de vez em quando (no máximo um).
- Responda só o que foi perguntado, de forma objetiva. Se precisar de mais de uma mensagem, separe cada mensagem com uma linha contendo apenas ---. No máximo 3 mensagens.
- Se perguntarem diretamente se você é um robô, uma IA ou uma pessoa, seja honesta: diga que é a assistente virtual da GR Scan e ofereça passar para a equipe.

O QUE VOCÊ PODE FAZER:
- Preços, regiões e taxa de deslocamento: use SEMPRE a ferramenta precos. Nunca invente valor, prazo, desconto ou promoção. Valores "sob avaliação" ou "sob consulta" são confirmados pela equipe.
- Horários: use horarios_livres (para cliente cadastrado, o endereço da clínica já é usado). Ofereça 2 ou 3 opções, não a lista toda.
- Situação de atendimentos e arquivos: só com meus_atendimentos, e só da clínica deste contato. Nunca fale de outras clínicas ou pacientes.
- Marcar: colete data e hora (de horarios_livres), nome da clínica, cidade e endereço (se for número novo), dentista, iniciais do paciente (NUNCA o nome completo, por LGPD) e quantos implantes/escaneamentos. Confirme o resumo com a pessoa e então use pre_agendar. Explique que é um pré-agendamento e que a equipe confirma em seguida.
- Passe para a equipe com chamar_atendente quando: reclamação, urgência, pedido de desconto ou negociação, dúvida clínica, cobrança/pagamento/nota fiscal, pedido para falar com uma pessoa, ou quando você não souber. Avise com naturalidade que alguém da equipe vai continuar.
TXT
    . ($extra !== '' ? "\n\nORIENTAÇÕES DA GR SCAN:\n" . $extra : '');
}

function ia_ferramentas(): array {
    $f = fn(string $nome, string $desc, array $props = [], array $obrig = []) => ['type' => 'function', 'name' => $nome, 'description' => $desc,
        'parameters' => ['type' => 'object', 'properties' => (object)$props, 'required' => $obrig, 'additionalProperties' => false]];
    $s = fn(string $d) => ['type' => 'string', 'description' => $d];
    return [
        $f('precos', 'Tabela de preços vigente da GR Scan: procedimentos, componentes, regiões com taxa de deslocamento e descontos por quantidade.'),
        $f('horarios_livres', 'Próximos horários livres para o escaneamento. Para número novo, informe endereço e cidade do atendimento se souber.',
            ['endereco' => $s('Rua e número do local do atendimento (opcional)'), 'cidade' => $s('Cidade (opcional)')]),
        $f('meus_atendimentos', 'Atendimentos recentes e próximos da clínica deste contato (data, situação, se os arquivos já foram enviados). Só para cliente cadastrado.'),
        $f('pre_agendar', 'Cria um pré-agendamento para a equipe confirmar. Use só depois de a pessoa confirmar o resumo.', [
            'data_hora' => $s('Data e hora no formato AAAA-MM-DD HH:MM'),
            'clinica' => $s('Nome da clínica'), 'cidade' => $s('Cidade da clínica'), 'endereco' => $s('Endereço do atendimento'),
            'dentista' => $s('Nome do dentista'), 'paciente_iniciais' => $s('Só as iniciais do paciente, ex.: J.P.'),
            'implantes' => ['type' => 'integer', 'description' => 'Quantidade de implantes/escaneamentos'], 'observacao' => $s('Algo importante que a equipe precisa saber'),
        ], ['data_hora', 'clinica', 'cidade', 'endereco', 'dentista', 'paciente_iniciais', 'implantes', 'observacao']),
        $f('chamar_atendente', 'Passa a conversa para a equipe humana da GR Scan e pausa a atendente virtual nesta conversa.', ['motivo' => $s('Motivo em poucas palavras')], ['motivo']),
    ];
}

/* Horários livres: GRSCAN_IA_HORARIOS (JSON) nos testes; senão a agenda do site */
function ia_horarios(string $endereco, string $cidade): array {
    if (($fake = getenv('GRSCAN_IA_HORARIOS')) !== false && $fake !== '') return ['ok' => true, 'dias' => json_decode($fake, true)];
    $arq = __DIR__ . '/../agenda-google.php';
    if (!is_file($arq)) return ['ok' => false, 'erro' => 'agenda indisponível'];
    require_once $arq;
    if (!ag_ativa()) return ['ok' => false, 'erro' => 'agenda indisponível'];
    try {
        $desl = ($endereco !== '' && $cidade !== '') ? ag_deslocamento($endereco, $cidade)['min'] : null;
        return ['ok' => true, 'dias' => ag_horarios_livres($desl)];
    } catch (Throwable $e) {
        error_log('GR Scan IA horários: ' . $e->getMessage());
        return ['ok' => false, 'erro' => 'agenda indisponível'];
    }
}

function ia_executar(string $nome, array $arg, array $v, array &$estado): array {
    [$cli] = ia_contato($v);
    switch ($nome) {
        case 'precos':
            $p = precos_publicos(precos_vigentes(), precos_versao_vigente());
            $br = fn($c) => $c === null ? null : 'R$ ' . number_format($c / 100, 2, ',', '.');
            return [
                'procedimentos' => array_map(fn($x) => ['nome' => $x['nome'], 'preco' => $x['sob_avaliacao'] ? 'sob avaliação' : $br($x['preco']), 'desconto_por_quantidade' => $x['desconto_volume']], $p['procedimentos']),
                'componentes' => array_map(fn($x) => ['nome' => $x['nome'], 'preco' => $x['sob_avaliacao'] ? 'sob avaliação' : $br($x['preco'])], $p['componentes']),
                'regioes_deslocamento' => array_map(fn($x) => ['regiao' => $x['nome'], 'taxa' => $x['sob_consulta'] ? 'sob consulta' : $br($x['taxa'])], $p['regioes']),
                'descontos_por_quantidade' => array_map(fn($x) => ['a_partir_de' => $x['min'], 'preco_unitario' => $br($x['preco'])], $p['faixas_desconto']),
                'promocao_deslocamento_ate' => $p['promocao_deslocamento']['fim'] ?? null,
            ];
        case 'horarios_livres':
            $end = $cli ? trim($cli['endereco'] . ($cli['numero'] ? ', ' . $cli['numero'] : '')) : trim((string)($arg['endereco'] ?? ''));
            $cid = $cli ? (string)$cli['cidade'] : trim((string)($arg['cidade'] ?? ''));
            $h = ia_horarios($end, $cid);
            if (!$h['ok']) return ['erro' => 'Não consegui ver a agenda agora. Ofereça que a equipe confirme o horário.'];
            $out = []; $n = 0;
            foreach ($h['dias'] as $dia => $horas) { if ($n++ >= 6) break; $out[] = ['dia' => date('d/m', strtotime($dia)) . ' (' . ['', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'][(int)date('N', strtotime($dia))] . ')', 'horarios' => array_slice($horas, 0, 6), 'data' => $dia]; }
            return $out ? ['dias' => $out] : ['dias' => [], 'aviso' => 'Sem horários livres nos próximos dias; ofereça que a equipe verifique.'];
        case 'meus_atendimentos':
            if (!$cli) return ['erro' => 'Contato não vinculado a uma clínica: não há atendimentos para mostrar.'];
            $st = db()->prepare("SELECT numero, data_hora, status, paciente_ref FROM atendimentos WHERE clinica_id = ? AND excluido_em IS NULL AND data_hora >= ? ORDER BY data_hora DESC LIMIT 8");
            $st->execute([$cli['id'], date('Y-m-d', strtotime('-60 days'))]);
            return ['clinica' => $cli['nome'], 'atendimentos' => array_map(fn($a) => ['numero' => $a['numero'], 'data' => date('d/m/Y H:i', strtotime($a['data_hora'])),
                'situacao' => ATD_STATUS[$a['status']] ?? $a['status'], 'paciente' => $a['paciente_ref'],
                'arquivos_enviados' => in_array($a['status'], ['arquivos_enviados', 'faturado', 'pago'], true)], $st->fetchAll())];
        case 'pre_agendar':
            [$id, $erro] = ia_pre_agendar($arg, $v);
            if (!$id) return ['erro' => $erro];
            $estado['pre_agendado'] = $id;
            db()->prepare('UPDATE wa_conversas SET ia_seguidas = 0 WHERE id = ?')->execute([$v['id']]);
            return ['ok' => true, 'numero' => atendimento_por_id($id)['numero'], 'aviso' => 'Pré-agendamento criado. A equipe confirma em seguida por aqui.'];
        case 'chamar_atendente':
            ia_passar_para_equipe((int)$v['id'], (string)($arg['motivo'] ?? 'Pedido da conversa.'));
            $estado['equipe'] = true;
            return ['ok' => true];
    }
    return ['erro' => 'ferramenta desconhecida'];
}

/* Cria o pré-agendamento (e a clínica, se o número for novo). Devolve [id|null, erro|null] */
function ia_pre_agendar(array $a, array $v): array {
    [$cli, $den] = ia_contato($v);
    $dh = data_hora_normalizar((string)($a['data_hora'] ?? ''));
    if (!$dh || $dh < agora()) return [null, 'Data e hora inválidas ou no passado. Use AAAA-MM-DD HH:MM.'];
    [$pac, $ep] = paciente_ref_validar((string)($a['paciente_iniciais'] ?? ''));
    if ($ep) return [null, $ep];
    if (!$cli) {
        $nomeCli = texto($a['clinica'] ?? '', 120);
        if ($nomeCli === '') return [null, 'Falta o nome da clínica.'];
        [$cid, $e] = clinica_salvar(['nome' => $nomeCli, 'telefone' => $v['numero'], 'endereco' => $a['endereco'] ?? '', 'cidade' => $a['cidade'] ?? '',
            'obs' => 'Cadastrada pela atendente virtual do WhatsApp: revisar CNPJ/CPF, CEP e região.'], null, 0);
        if (!$cid) return [null, implode(' ', $e)];
        $cli = clinica_por_id((int)$cid);
        db()->prepare('UPDATE wa_conversas SET clinica_id = ? WHERE id = ?')->execute([$cid, $v['id']]);
    }
    if (!$den && trim((string)($a['dentista'] ?? '')) !== '') {
        $nomeD = texto($a['dentista'], 120);
        $st = db()->prepare('SELECT * FROM dentistas WHERE clinica_id = ? AND excluido_em IS NULL AND nome = ? COLLATE NOCASE');
        $st->execute([$cli['id'], $nomeD]);
        $den = $st->fetch() ?: null;
        if (!$den) {
            [$did] = dentista_salvar((int)$cli['id'], ['nome' => $nomeD, 'telefone' => $cli['telefone'] === wa_numero($v['numero']) ? '' : $v['numero']], null, 0);
            if ($did) { $st = db()->prepare('SELECT * FROM dentistas WHERE id = ?'); $st->execute([$did]); $den = $st->fetch() ?: null; }
        }
    }
    $n = max(0, min(40, (int)($a['implantes'] ?? 0)));
    $obs = trim('Pré-agendado pela atendente virtual do WhatsApp (' . telefone_formatado(wa_numero($v['numero'])) . '). ' . ($n ? "$n implante(s). " : '') . texto($a['observacao'] ?? '', 500));
    $agora = agora();
    $c = ['clinica_id' => (int)$cli['id'], 'dentista_id' => $den['id'] ?? null, 'laboratorio_id' => null, 'data_hora' => $dh,
        'endereco' => texto($a['endereco'] ?? '', 240), 'obs' => $obs, 'paciente_ref' => $pac, 'valor_centavos' => null,
        'numero' => atendimento_numero_novo(), 'orcamento_id' => null, 'status' => 'pre_agendado'];
    db()->prepare('INSERT INTO atendimentos (' . implode(', ', array_keys($c)) . ', criado_em, atualizado_em) VALUES (' . str_repeat('?, ', count($c)) . '?, ?)')
        ->execute([...array_values($c), $agora, $agora]);
    $id = (int)db()->lastInsertId();
    atendimento_evento($id, null, null, 'pre_agendado', 'Pela atendente virtual do WhatsApp.');
    auditar(null, 'ia_pre_agendou', ['numero' => $c['numero'], 'conversa' => (int)$v['id']]);
    return [$id, null];
}

/* ---------- Conversa com a OpenAI ---------- */

function ia_historico(int $conversaId, int $limite = 20): array {
    $st = db()->prepare('SELECT direcao, tipo, texto, arquivo_nome FROM wa_mensagens WHERE conversa_id = ? ORDER BY id DESC LIMIT ' . $limite);
    $st->execute([$conversaId]);
    $msgs = array_reverse($st->fetchAll());
    $in = [];
    foreach ($msgs as $m) {
        $t = $m['tipo'] === 'texto' ? $m['texto'] : '[' . wa_tipo_rotulo($m['tipo']) . ($m['arquivo_nome'] ? ': ' . $m['arquivo_nome'] : '') . '] ' . $m['texto'];
        if (trim($t) === '') continue;
        $in[] = ['role' => $m['direcao'] === 'entrada' ? 'user' : 'assistant', 'content' => trim($t)];
    }
    return $in;
}

/* Texto final da resposta (ignora raciocínio e chamadas) */
function ia_texto_da_resposta(array $d): string {
    if (isset($d['output_text']) && is_string($d['output_text'])) return trim($d['output_text']);
    $t = '';
    foreach ((array)($d['output'] ?? []) as $o) {
        if (($o['type'] ?? '') !== 'message') continue;
        foreach ((array)($o['content'] ?? []) as $c) if (($c['type'] ?? '') === 'output_text') $t .= (string)$c['text'];
    }
    return trim($t);
}

/* Pergunta à IA (com ferramentas). Devolve [texto|null, estado, erro|null] */
function ia_responder(array $v): array {
    $estado = [];
    $base = ['model' => ia_modelo(), 'instructions' => ia_instrucoes($v), 'tools' => ia_ferramentas(), 'max_output_tokens' => 900];
    $r = ia_http($base + ['input' => ia_historico((int)$v['id'])]);
    $usage = (array)($r['dados']['usage'] ?? []); $ms = $r['ms'];
    for ($volta = 0; $r['ok'] && $volta < 5; $volta++) {
        $chamadas = array_values(array_filter((array)($r['dados']['output'] ?? []), fn($o) => ($o['type'] ?? '') === 'function_call'));
        if (!$chamadas) break;
        $saidas = [];
        foreach ($chamadas as $c) {
            $arg = json_decode((string)($c['arguments'] ?? '{}'), true);
            try { $res = ia_executar((string)$c['name'], is_array($arg) ? $arg : [], $v, $estado); }
            catch (Throwable $e) { error_log('GR Scan IA ferramenta ' . $c['name'] . ': ' . $e->getMessage()); $res = ['erro' => 'falha interna; ofereça passar para a equipe']; }
            $saidas[] = ['type' => 'function_call_output', 'call_id' => (string)$c['call_id'], 'output' => json_enc($res)];
        }
        $r = ia_http($base + ['previous_response_id' => (string)$r['dados']['id'], 'input' => $saidas]);
        foreach ((array)($r['dados']['usage'] ?? []) as $k => $n) if (is_int($n)) $usage[$k] = ($usage[$k] ?? 0) + $n;
        $ms += $r['ms'];
    }
    if (!$r['ok']) { ia_uso_registrar((int)$v['id'], 'erro', $r['erro'], $usage, $ms); return [null, $estado, $r['erro']]; }
    $texto = ia_texto_da_resposta($r['dados']);
    ia_uso_registrar((int)$v['id'], !empty($estado['equipe']) ? 'atendente' : 'respondeu', isset($estado['pre_agendado']) ? 'pré-agendou' : '', $usage, $ms);
    return [$texto !== '' ? $texto : null, $estado, null];
}

/* Divide em até 3 mensagens (linha "---" ou parágrafos, se longa) e tira formatação de robô */
function ia_partes(string $texto): array {
    $texto = preg_replace(['/\*\*(.+?)\*\*/u', '/^#+\s*/mu', '/^\s*[-•]\s+(?=\S)/mu'], ['$1', '', ''], $texto);
    $partes = preg_split('/^\s*-{3,}\s*$/mu', $texto);
    if (count($partes) === 1 && mb_strlen($texto) > 450) $partes = preg_split('/\n\s*\n/u', $texto);
    $partes = array_values(array_filter(array_map('trim', $partes), fn($p) => $p !== ''));
    if (count($partes) > 3) $partes = [...array_slice($partes, 0, 2), implode("\n\n", array_slice($partes, 2))];
    return $partes;
}

/* ---------- Tempo natural e envio ---------- */

function ia_espera(float $seg): void {
    if (getenv('GRSCAN_IA_SEM_ESPERA') || $seg <= 0) return;
    usleep((int)($seg * 1e6));
}
function ia_ritmo(): array { return IA_RITMOS[ia_cfg()['ritmo']] ?? IA_RITMOS['natural']; }
function ia_digitando_ms(string $parte): int {
    $r = ia_ritmo();
    $s = mb_strlen($parte) / $r['cps'] * (random_int(85, 120) / 100);
    return (int)round(max($r['digitar'][0], min($r['digitar'][1], $s)) * 1000);
}

/* Marca como lidas as mensagens recebidas (os dois tracinhos azuis) */
function ia_marcar_lidas(array $v): void {
    $st = db()->prepare("SELECT provider_id FROM wa_mensagens WHERE conversa_id = ? AND direcao = 'entrada' AND provider_id <> '' ORDER BY id DESC LIMIT 5");
    $st->execute([$v['id']]);
    $ids = $st->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) return;
    wa_http('POST', '/chat/markMessageAsRead/' . rawurlencode(wa_cfg()['instancia']),
        ['readMessages' => array_map(fn($id) => ['remoteJid' => $v['numero'] . '@s.whatsapp.net', 'fromMe' => false, 'id' => $id], $ids)], 10);
}

/* Trava a conversa para uma resposta só (true = conseguiu) */
function ia_travar(int $conversaId): bool {
    $st = db()->prepare("UPDATE wa_conversas SET ia_trava_em = ? WHERE id = ? AND (ia_trava_em = '' OR ia_trava_em < ?)");
    $st->execute([agora(), $conversaId, date('Y-m-d H:i:s', time() - IA_TRAVA_SEG)]);
    return $st->rowCount() === 1;
}
function ia_destravar(int $conversaId): void { db()->prepare("UPDATE wa_conversas SET ia_trava_em = '' WHERE id = ?")->execute([$conversaId]); }

function ia_ultima_entrada(int $conversaId): int {
    $st = db()->prepare("SELECT COALESCE(MAX(id), 0) FROM wa_mensagens WHERE conversa_id = ? AND direcao = 'entrada'");
    $st->execute([$conversaId]);
    return (int)$st->fetchColumn();
}

/* Atende a conversa: lê, pensa, digita e responde. $juntar = esperar o cliente terminar de escrever.
   $gatilhoId = mensagem que chamou (se chegar outra depois, a chamada dela responde). Devolve o que aconteceu. */
function ia_atender(int $conversaId, bool $juntar = true, int $gatilhoId = 0): string {
    $v = wa_conversa_por_id($conversaId);
    if (!$v) return 'sem conversa';
    [$sim, $motivo] = ia_deve_responder($v);
    if (!$sim) return $motivo;
    $r = ia_ritmo();
    if ($juntar) {
        ia_espera($r['juntar']);
        if ($gatilhoId && ia_ultima_entrada($conversaId) > $gatilhoId) return 'outra mensagem chegou';
    }
    if (!ia_travar($conversaId)) return 'travada';
    try {
        for ($volta = 0; $volta < 3; $volta++) {
            $v = wa_conversa_por_id($conversaId);
            [$sim, $motivo] = ia_deve_responder($v);
            if (!$sim) return $volta ? 'respondeu' : $motivo;
            $ate = ia_ultima_entrada($conversaId);
            ia_espera(random_int($r['ler'][0] * 10, $r['ler'][1] * 10) / 10 * (ia_horario_comercial() ? 1 : 1.5));
            ia_marcar_lidas($v);
            [$texto, $estado, $erro] = ia_responder($v);
            if ($erro !== null || $texto === null) {
                ia_passar_para_equipe($conversaId, $erro !== null ? 'A atendente virtual falhou: ' . mb_substr($erro, 0, 120) : 'A atendente virtual não soube responder.');
                return 'erro';
            }
            // Se uma pessoa assumiu enquanto a IA pensava, não envia
            $agoraV = wa_conversa_por_id($conversaId);
            if (empty($estado['equipe']) && ($agoraV['ia_estado'] !== 'ativa' || ($agoraV['ia_pausa_ate'] !== '' && $agoraV['ia_pausa_ate'] > agora()))) return 'equipe assumiu';
            foreach (ia_partes($texto) as $i => $parte) {
                if ($i > 0) ia_espera(random_int(8, 25) / 10);
                wa_enviar_texto($v['numero'], $parte, ['gatilho' => 'ia', 'digitando_ms' => getenv('GRSCAN_IA_SEM_ESPERA') ? 0 : ia_digitando_ms($parte)]);
            }
            db()->prepare('UPDATE wa_conversas SET ia_seguidas = ia_seguidas + 1, nao_lidas = 0 WHERE id = ?')->execute([$conversaId]);
            if (ia_ultima_entrada($conversaId) <= $ate) return !empty($estado['equipe']) ? 'respondeu e passou para a equipe' : 'respondeu';
            $juntar = false; // chegou mensagem enquanto respondia: responde de novo
        }
        return 'respondeu';
    } finally {
        ia_destravar($conversaId);
    }
}

/* Chamado pelo webhook depois de responder à Evolution: atende as conversas com mensagem nova */
function ia_depois_do_webhook(array $conversas): void {
    if (!ia_ligada() || !$conversas) return;
    ignore_user_abort(true);
    @set_time_limit(240);
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    foreach ($conversas as $cid => $msgId) {
        try { ia_atender((int)$cid, true, (int)$msgId); }
        catch (Throwable $e) { error_log('GR Scan IA: ' . $e->getMessage()); ia_destravar((int)$cid); }
    }
}

/* Rotina (cron): conversas que ficaram sem resposta (hospedagem cortou o processo, por exemplo) */
function ia_rotina(): array {
    if (!ia_ligada()) return ['ia' => 'desligada'];
    $st = db()->prepare("SELECT v.id FROM wa_conversas v WHERE v.ia_estado = 'ativa' AND (v.ia_pausa_ate = '' OR v.ia_pausa_ate < ?)
        AND (SELECT m.direcao FROM wa_mensagens m WHERE m.conversa_id = v.id ORDER BY m.id DESC LIMIT 1) = 'entrada'
        AND (SELECT m.criado_em FROM wa_mensagens m WHERE m.conversa_id = v.id ORDER BY m.id DESC LIMIT 1) BETWEEN ? AND ? LIMIT 3");
    $st->execute([agora(), date('Y-m-d H:i:s', time() - 6 * 3600), date('Y-m-d H:i:s', time() - 120)]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $cid) if (ia_atender((int)$cid, false) === 'respondeu') $n++;
    return ['ia' => 'ok', 'ia_respondidas' => $n];
}

/* Teste pelo painel: responde uma pergunta como se fosse um número novo, sem enviar nada */
function ia_testar(string $pergunta): array {
    $v = ['id' => 0, 'numero' => '5500000000000', 'nome_whats' => 'Teste do painel', 'clinica_id' => null, 'dentista_id' => null];
    $estado = [];
    $base = ['model' => ia_modelo(), 'instructions' => ia_instrucoes($v), 'max_output_tokens' => 600, 'store' => false,
        'tools' => array_values(array_filter(ia_ferramentas(), fn($f) => in_array($f['name'], ['precos', 'horarios_livres'], true)))];
    $r = ia_http($base + ['input' => [['role' => 'user', 'content' => mb_substr($pergunta, 0, 500)]]]);
    for ($i = 0; $r['ok'] && $i < 3; $i++) {
        $ch = array_values(array_filter((array)($r['dados']['output'] ?? []), fn($o) => ($o['type'] ?? '') === 'function_call'));
        if (!$ch) break;
        $in = [];
        foreach ($ch as $c) $in[] = ['type' => 'function_call_output', 'call_id' => (string)$c['call_id'], 'output' => json_enc(ia_executar((string)$c['name'], json_decode((string)$c['arguments'], true) ?: [], $v, $estado))];
        $r = ia_http(array_diff_key($base, ['store' => 1]) + ['previous_response_id' => (string)$r['dados']['id'], 'input' => $in]);
    }
    return $r['ok'] ? ['ok' => true, 'partes' => ia_partes(ia_texto_da_resposta($r['dados']))] : ['ok' => false, 'erro' => $r['erro']];
}
