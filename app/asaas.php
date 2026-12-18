<?php
/* Asaas da GR Scan (mesma conta do Prótea, tudo marcado com "grscan-"): clientes, cobranças avulsas (Pix, boleto,
   cartão), assinatura mensal de valor fixo, nota fiscal (NFS-e) automática, webhook e envio pelo WhatsApp. */
declare(strict_types=1);
require_once __DIR__ . '/whatsapp.php';
require_once __DIR__ . '/precos.php';

const ASAAS_FORMAS = ['UNDEFINED' => 'Cliente escolhe (Pix, boleto ou cartão)', 'PIX' => 'Pix', 'BOLETO' => 'Boleto (com Pix)', 'CREDIT_CARD' => 'Cartão de crédito'];
const ASAAS_STATUS = [
    'PENDING' => 'Aguardando pagamento', 'AWAITING_RISK_ANALYSIS' => 'Em análise', 'OVERDUE' => 'Vencida',
    'CONFIRMED' => 'Pago (a compensar)', 'RECEIVED' => 'Pago', 'RECEIVED_IN_CASH' => 'Recebido por fora',
    'REFUND_REQUESTED' => 'Estorno pedido', 'REFUND_IN_PROGRESS' => 'Estornando', 'REFUNDED' => 'Estornada',
    'CHARGEBACK_REQUESTED' => 'Contestada', 'CHARGEBACK_DISPUTE' => 'Em disputa', 'AWAITING_CHARGEBACK_REVERSAL' => 'Contestação revertendo',
    'DUNNING_REQUESTED' => 'Em negativação', 'DUNNING_RECEIVED' => 'Recuperada', 'DELETED' => 'Cancelada',
];
const ASAAS_PAGOS = ['CONFIRMED', 'RECEIVED', 'RECEIVED_IN_CASH', 'DUNNING_RECEIVED'];
const ASAAS_ABERTOS = ['PENDING', 'OVERDUE', 'AWAITING_RISK_ANALYSIS'];
const ASAAS_NF_STATUS = ['SCHEDULED' => 'Agendada', 'SYNCHRONIZED' => 'Enviada à prefeitura', 'AUTHORIZED' => 'Emitida',
    'PROCESSING_CANCELLATION' => 'Cancelando', 'CANCELED' => 'Cancelada', 'CANCELLATION_DENIED' => 'Cancelamento negado', 'ERROR' => 'Erro'];
/* Novidade financeira para o portal da clínica */
function cobranca_novidade(int $id, string $tipo): void {
    $c = cobranca_por_id($id);
    if (!$c) return;
    $v = 'R$ ' . number_format((int)$c['valor_centavos'] / 100, 2, ',', '.');
    $texto = match ($tipo) {
        'nova' => "Nova cobrança de $v (" . $c['descricao'] . '), vence em ' . date('d/m', strtotime($c['vencimento'])) . '.',
        'paga' => "Pagamento de $v recebido (" . $c['descricao'] . '). Obrigado!',
        'nf' => 'Nota fiscal' . ($c['nf_numero'] !== '' ? ' nº ' . $c['nf_numero'] : '') . " emitida ($v).",
        default => '',
    };
    if ($texto !== '') portal_novidade((int)$c['clinica_id'], 'financeiro', $texto, $c['atendimento_id'] ? (int)$c['atendimento_id'] : null, null, 'financeiro.php');
}
const ASAAS_EVENTOS = ['PAYMENT_CREATED', 'PAYMENT_UPDATED', 'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED', 'PAYMENT_OVERDUE', 'PAYMENT_DELETED',
    'PAYMENT_RESTORED', 'PAYMENT_REFUNDED', 'INVOICE_CREATED', 'INVOICE_UPDATED', 'INVOICE_SYNCHRONIZED', 'INVOICE_AUTHORIZED', 'INVOICE_CANCELED', 'INVOICE_ERROR'];

/* ---------- Configuração ---------- */

function asaas_cfg(): array {
    $r = db()->query('SELECT * FROM asaas_config WHERE id = 1')->fetch();
    if ($r) return $r;
    db()->prepare('INSERT INTO asaas_config (id, webhook_token, nf_descricao, atualizado_em) VALUES (1, ?, ?, ?)')
        ->execute([bin2hex(random_bytes(24)), 'Serviço de escaneamento intraoral digital (scanner iTero) — {descricao}', agora()]);
    return db()->query('SELECT * FROM asaas_config WHERE id = 1')->fetch();
}

function asaas_cfg_atualizar(array $campos): void {
    asaas_cfg();
    $campos['atualizado_em'] = agora();
    db()->prepare('UPDATE asaas_config SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($campos))) . ' WHERE id = 1')->execute(array_values($campos));
}

function asaas_chave(): string { return wa_decifrar(asaas_cfg()['chave_cifrada']); }
function asaas_configurado(): bool { return asaas_cfg()['chave_cifrada'] !== ''; }

/* Ambiente pelo começo da chave: $aact_prod_ = produção, $aact_hmlg_ = sandbox */
function asaas_ambiente_da_chave(string $chave, string $padrao = 'producao'): string {
    if (str_starts_with($chave, '$aact_hmlg_')) return 'sandbox';
    if (str_starts_with($chave, '$aact_prod_')) return 'producao';
    return $padrao === 'sandbox' ? 'sandbox' : 'producao';
}

function asaas_base_url(): string {
    $teste = trim((string)getenv('GRSCAN_ASAAS_URL')); // só nos testes (Asaas falso)
    if ($teste !== '') return rtrim($teste, '/');
    return asaas_cfg()['ambiente'] === 'sandbox' ? 'https://api-sandbox.asaas.com/v3' : 'https://api.asaas.com/v3';
}

/* Chama a API. Devolve ['ok', 'status', 'dados', 'erro'] (nunca lança). */
function asaas_http(string $metodo, string $caminho, ?array $corpo = null, ?string $chave = null): array {
    $chave ??= asaas_chave();
    if ($chave === '') return ['ok' => false, 'status' => 0, 'dados' => [], 'erro' => 'Asaas ainda não configurado (Sistema → Asaas).'];
    $ch = curl_init(asaas_base_url() . $caminho);
    $cab = ['Accept: application/json', 'access_token: ' . $chave, 'User-Agent: GRScan'];
    if ($corpo !== null) $cab[] = 'Content-Type: application/json';
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $cab]
        + ($corpo !== null ? [CURLOPT_POSTFIELDS => json_enc($corpo)] : []));
    $raw = curl_exec($ch);
    $st = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return ['ok' => false, 'status' => 0, 'dados' => [], 'erro' => 'Sem resposta do Asaas (' . $err . '). Tente de novo em instantes.'];
    $d = json_decode((string)$raw, true);
    $d = is_array($d) ? $d : [];
    if ($st >= 200 && $st < 300) return ['ok' => true, 'status' => $st, 'dados' => $d, 'erro' => ''];
    $msg = implode(' ', array_filter(array_map(fn($e) => (string)($e['description'] ?? ''), (array)($d['errors'] ?? []))));
    if ($st === 401) $msg = 'Chave do Asaas inválida ou de outro ambiente (sandbox × produção).';
    return ['ok' => false, 'status' => $st, 'dados' => $d, 'erro' => $msg !== '' ? $msg : 'erro HTTP ' . $st];
}

function asaas_webhook_url(): string {
    return preg_replace('~/arquivos/\?t=.*$~', '', link_url('x')) . '/webhooks/asaas.php';
}

/* Cadastra (ou atualiza) o webhook da GR Scan na conta. Devolve erro ou null. */
function asaas_registrar_webhook(string $email): ?string {
    $c = asaas_cfg();
    $url = asaas_webhook_url();
    $corpo = ['name' => 'GR Scan (painel)', 'url' => $url, 'email' => $email, 'enabled' => true, 'interrupted' => false,
        'apiVersion' => 3, 'authToken' => $c['webhook_token'], 'sendType' => 'SEQUENTIALLY', 'events' => ASAAS_EVENTOS];
    $id = $c['webhook_id'];
    if ($id === '') {
        $l = asaas_http('GET', '/webhooks?limit=100');
        foreach ((array)($l['dados']['data'] ?? []) as $w) if (($w['url'] ?? '') === $url) $id = (string)($w['id'] ?? '');
    }
    $r = $id !== '' ? asaas_http('PUT', '/webhooks/' . rawurlencode($id), $corpo) : asaas_http('POST', '/webhooks', $corpo);
    if (!$r['ok'] && $id !== '' && $r['status'] === 404) $r = asaas_http('POST', '/webhooks', $corpo);
    if (!$r['ok']) { asaas_cfg_atualizar(['webhook_erro' => mb_substr($r['erro'], 0, 300)]); return $r['erro']; }
    asaas_cfg_atualizar(['webhook_id' => (string)($r['dados']['id'] ?? $id), 'webhook_erro' => '']);
    return null;
}

/* Salva a chave (em branco mantém a atual), testa e cadastra o webhook. Devolve [erro|null, aviso|null]. */
function asaas_salvar_chave(string $chave, string $ambiente, int $adminId, string $email): array {
    $chave = trim($chave);
    $c = asaas_cfg();
    if ($chave === '' && $c['chave_cifrada'] === '') return ['Cole a chave de API do Asaas.', null];
    $usar = $chave !== '' ? $chave : asaas_chave();
    $amb = asaas_ambiente_da_chave($usar, $ambiente);
    $antes = $c['ambiente'];
    asaas_cfg_atualizar(['ambiente' => $amb]);
    $t = asaas_http('GET', '/finance/balance', null, $usar);
    if (!$t['ok']) { asaas_cfg_atualizar(['ambiente' => $antes]); return ['O Asaas recusou a chave: ' . $t['erro'], null]; }
    $campos = ['ambiente' => $amb];
    if ($chave !== '') { $campos['chave_cifrada'] = wa_cifrar($chave); $campos['chave_fim'] = mb_substr($chave, -4); }
    $conta = asaas_http('GET', '/myAccount/commercialInfo', null, $usar);
    if ($conta['ok']) $campos['conta'] = mb_substr(trim((string)($conta['dados']['companyName'] ?? $conta['dados']['name'] ?? '')), 0, 120);
    asaas_cfg_atualizar($campos);
    auditar($adminId, 'asaas_chave', ['ambiente' => $amb, 'trocada' => $chave !== '']);
    $e = asaas_registrar_webhook($email);
    return [null, $e ? 'Chave salva, mas o webhook não foi cadastrado sozinho (' . $e . '). Cadastre à mão com o endereço e o token abaixo.' : null];
}

function asaas_salvar_nf(array $d, int $adminId): void {
    $iss = (float)str_replace(',', '.', (string)($d['nf_iss'] ?? '6'));
    asaas_cfg_atualizar([
        'nf_auto' => !empty($d['nf_auto']) ? 1 : 0,
        'nf_servico_id' => texto($d['nf_servico_id'] ?? '', 40),
        'nf_servico_codigo' => texto($d['nf_servico_codigo'] ?? '', 40),
        'nf_servico_nome' => texto($d['nf_servico_nome'] ?? '', 250),
        'nf_descricao' => texto($d['nf_descricao'] ?? '', 500),
        'nf_iss' => max(0, min(20, $iss)),
    ]);
    auditar($adminId, 'asaas_nf_config', ['auto' => !empty($d['nf_auto'])]);
}

/* ---------- Clientes ---------- */

/* Cliente da clínica no Asaas (cria na primeira vez). Devolve [id, erro]. */
function asaas_cliente(int $clinicaId): array {
    $cli = clinica_por_id($clinicaId);
    if (!$cli) return [null, 'Clínica não encontrada.'];
    $doc = so_digitos($cli['documento']);
    if (!in_array(strlen($doc), [11, 14], true)) return [null, 'Cadastre o CPF ou CNPJ da clínica antes de cobrar (o Asaas exige).'];
    $tel = so_digitos($cli['telefone']);
    if (str_starts_with($tel, '55') && strlen($tel) >= 12) $tel = substr($tel, 2);
    $corpo = ['name' => $cli['razao_social'] !== '' ? $cli['razao_social'] : $cli['nome'], 'cpfCnpj' => $doc, 'externalReference' => 'grscan-cli-' . $clinicaId,
        'notificationDisabled' => false] + ($cli['email'] !== '' ? ['email' => $cli['email']] : [])
        + ($tel !== '' ? [strlen($tel) === 11 ? 'mobilePhone' : 'phone' => $tel] : [])
        + array_filter(['postalCode' => $cli['cep'] ?? '', 'address' => mb_substr($cli['endereco'], 0, 200), 'addressNumber' => $cli['numero'] ?? '',
            'complement' => $cli['complemento'] ?? '', 'province' => $cli['bairro'] ?? ''], fn($x) => $x !== '');
    if ($cli['asaas_cliente_id'] !== '') {
        $r = asaas_http('PUT', '/customers/' . rawurlencode($cli['asaas_cliente_id']), $corpo); // mantém nome, e-mail e telefone em dia
        if ($r['ok'] || $r['status'] !== 404) return [$cli['asaas_cliente_id'], null];
    }
    $r = asaas_http('POST', '/customers', $corpo);
    if (!$r['ok']) return [null, 'Asaas (cliente): ' . $r['erro']];
    $id = (string)($r['dados']['id'] ?? '');
    db()->prepare('UPDATE clinicas SET asaas_cliente_id = ? WHERE id = ?')->execute([$id, $clinicaId]);
    return [$id, null];
}

/* ---------- Cobranças ---------- */

function cobranca_por_id(int $id): ?array {
    $st = db()->prepare('SELECT b.*, c.nome AS clinica_nome, t.numero AS atendimento_numero FROM cobrancas b JOIN clinicas c ON c.id = b.clinica_id
        LEFT JOIN atendimentos t ON t.id = b.atendimento_id WHERE b.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function cobranca_por_asaas(string $asaasId): ?array {
    if ($asaasId === '') return null;
    $st = db()->prepare('SELECT id FROM cobrancas WHERE asaas_id = ?'); $st->execute([$asaasId]);
    $id = (int)$st->fetchColumn();
    return $id ? cobranca_por_id($id) : null;
}

function cobrancas_listar(array $f = []): array {
    $w = ['1 = 1']; $p = [];
    if (!empty($f['clinica'])) { $w[] = 'b.clinica_id = ?'; $p[] = (int)$f['clinica']; }
    if (!empty($f['atendimento'])) { $w[] = 'b.atendimento_id = ?'; $p[] = (int)$f['atendimento']; }
    $grupo = (string)($f['situacao'] ?? '');
    if ($grupo === 'abertas') $w[] = "b.status IN ('" . implode("','", ASAAS_ABERTOS) . "')";
    elseif ($grupo === 'vencidas') $w[] = "b.status = 'OVERDUE'";
    elseif ($grupo === 'pagas') $w[] = "b.status IN ('" . implode("','", ASAAS_PAGOS) . "')";
    elseif ($grupo === 'canceladas') $w[] = "b.status IN ('DELETED','REFUNDED')";
    $st = db()->prepare('SELECT b.*, c.nome AS clinica_nome, t.numero AS atendimento_numero FROM cobrancas b JOIN clinicas c ON c.id = b.clinica_id
        LEFT JOIN atendimentos t ON t.id = b.atendimento_id WHERE ' . implode(' AND ', $w) . ' ORDER BY b.vencimento DESC, b.id DESC LIMIT 300');
    $st->execute($p);
    return $st->fetchAll();
}

function cobrancas_resumo(): array {
    $r = db()->query("SELECT
        COALESCE(SUM(CASE WHEN status IN ('PENDING','AWAITING_RISK_ANALYSIS') THEN valor_centavos END), 0) AS a_receber,
        COALESCE(SUM(CASE WHEN status = 'OVERDUE' THEN valor_centavos END), 0) AS vencido,
        COALESCE(SUM(CASE WHEN status IN ('" . implode("','", ASAAS_PAGOS) . "') AND substr(pago_em, 1, 7) = '" . date('Y-m') . "' THEN valor_centavos END), 0) AS recebido_mes
        FROM cobrancas")->fetch();
    return array_map('intval', $r);
}

function asaas_data($v): ?string {
    $v = trim((string)$v);
    if (preg_match('~^(\d{2})/(\d{2})/(\d{4})$~', $v, $m)) $v = "$m[3]-$m[2]-$m[1]";
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
}

/* Grava no banco o que o Asaas devolveu sobre uma cobrança */
function cobranca_aplicar(int $id, array $p): void {
    $pago = (string)($p['clientPaymentDate'] ?? $p['paymentDate'] ?? $p['confirmedDate'] ?? '');
    $st = (string)($p['status'] ?? '');
    $c = cobranca_por_id($id);
    if (!$c) return;
    $campos = [
        'status' => $st !== '' ? $st : $c['status'],
        'valor_centavos' => isset($p['value']) ? (int)round((float)$p['value'] * 100) : (int)$c['valor_centavos'],
        'forma' => (string)($p['billingType'] ?? $c['forma']),
        'vencimento' => asaas_data($p['dueDate'] ?? '') ?? $c['vencimento'],
        'link' => mb_substr((string)($p['invoiceUrl'] ?? $c['link']), 0, 300),
        'boleto_url' => mb_substr((string)($p['bankSlipUrl'] ?? $c['boleto_url']), 0, 300),
        'pago_em' => in_array($st, ASAAS_PAGOS, true) ? (asaas_data(substr($pago, 0, 10)) ?? ($c['pago_em'] ?: date('Y-m-d'))) : ($st !== '' && !in_array($st, ASAAS_PAGOS, true) ? null : $c['pago_em']),
        'atualizado_em' => agora(),
    ];
    db()->prepare('UPDATE cobrancas SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($campos))) . ' WHERE id = ?')->execute([...array_values($campos), $id]);
    if (!$c['atendimento_id'] && in_array($st, ASAAS_PAGOS, true) && !in_array($c['status'], ASAAS_PAGOS, true)) cobranca_novidade($id, 'paga');
    // Atendimento: pago no Asaas → "Pago"
    if ($c['atendimento_id'] && in_array($st, ASAAS_PAGOS, true) && !in_array($c['status'], ASAAS_PAGOS, true)) {
        $a = atendimento_por_id((int)$c['atendimento_id']);
        if ($a && !in_array($a['status'], ['pago', 'cancelado'], true)) {
            db()->prepare("UPDATE atendimentos SET status = 'pago', atualizado_em = ? WHERE id = ?")->execute([agora(), $a['id']]);
            atendimento_evento((int)$a['id'], null, $a['status'], 'pago', 'Pagamento confirmado pelo Asaas (' . (ASAAS_FORMAS[$campos['forma']] ?? $campos['forma']) . ').');
        }
    }
}

/* Proteção contra clique duplo: mesma clínica, atendimento e valor criados há menos de 30 s → id da que já existe */
const COBRANCA_REPETICAO_SEG = 30;
function cobranca_repetida(int $clinicaId, $atendimentoId, int $valor): ?int {
    $st = db()->prepare('SELECT id FROM cobrancas WHERE clinica_id = ? AND ' . ($atendimentoId ? 'atendimento_id = ?' : 'atendimento_id IS NULL') . "
        AND valor_centavos = ? AND assinatura_id IS NULL AND status <> 'DELETED' AND criado_em >= ? ORDER BY id DESC LIMIT 1");
    $st->execute(array_merge([$clinicaId], $atendimentoId ? [(int)$atendimentoId] : [], [$valor, date('Y-m-d H:i:s', time() - COBRANCA_REPETICAO_SEG)]));
    $id = $st->fetchColumn();
    return $id ? (int)$id : null;
}

/* Cria uma cobrança avulsa. $d: clinica_id, atendimento_id?, valor (texto), vencimento, forma, descricao. Devolve [id|null, erros[]]. */
function cobranca_criar(array $d, int $adminId): array {
    $e = [];
    $cli = clinica_por_id((int)($d['clinica_id'] ?? 0));
    if (!$cli || $cli['excluido_em'] !== null) $e[] = 'Escolha a clínica.';
    $valor = dinheiro_para_centavos((string)($d['valor'] ?? ''));
    if (!$valor || $valor < 500) $e[] = 'Informe o valor (mínimo R$ 5,00, exigido pelo Asaas).';
    $venc = asaas_data($d['vencimento'] ?? '');
    if (!$venc || $venc < date('Y-m-d')) $e[] = 'O vencimento deve ser hoje ou uma data futura.';
    $forma = isset(ASAAS_FORMAS[$d['forma'] ?? '']) ? $d['forma'] : 'UNDEFINED';
    $atd = !empty($d['atendimento_id']) ? atendimento_por_id((int)$d['atendimento_id']) : null;
    if ($atd && $cli && (int)$atd['clinica_id'] !== (int)$cli['id']) $e[] = 'O atendimento é de outra clínica.';
    $desc = texto($d['descricao'] ?? '', 200);
    if ($desc === '') $desc = $atd ? 'Escaneamento intraoral iTero ' . $atd['numero'] : 'Escaneamento intraoral iTero';
    if ($e) return [null, $e];
    if ($rep = cobranca_repetida((int)$cli['id'], $atd['id'] ?? null, $valor)) return [$rep, [], true];
    [$clienteId, $erro] = asaas_cliente((int)$cli['id']);
    if (!$clienteId) return [null, [$erro]];
    db()->prepare('INSERT INTO cobrancas (clinica_id, atendimento_id, descricao, valor_centavos, forma, vencimento, criado_por, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$cli['id'], $atd['id'] ?? null, $desc, $valor, $forma, $venc, $adminId, agora(), agora()]);
    $id = (int)db()->lastInsertId();
    $r = asaas_http('POST', '/payments', ['customer' => $clienteId, 'billingType' => $forma, 'value' => $valor / 100, 'dueDate' => $venc,
        'description' => 'GR Scan — ' . $desc, 'externalReference' => 'grscan-cob-' . $id]);
    if (!$r['ok']) { db()->prepare('DELETE FROM cobrancas WHERE id = ?')->execute([$id]); return [null, ['Asaas: ' . $r['erro']]]; }
    db()->prepare('UPDATE cobrancas SET asaas_id = ? WHERE id = ?')->execute([(string)$r['dados']['id'], $id]);
    cobranca_aplicar($id, $r['dados']);
    if ($atd && in_array($atd['status'], ['realizado', 'arquivos_enviados'], true)) {
        db()->prepare("UPDATE atendimentos SET status = 'faturado', atualizado_em = ? WHERE id = ?")->execute([agora(), $atd['id']]);
        atendimento_evento((int)$atd['id'], $adminId, $atd['status'], 'faturado', 'Cobrança gerada no Asaas.');
    } else cobranca_novidade($id, 'nova');
    auditar($adminId, 'cobranca_criar', ['id' => $id, 'clinica' => $cli['nome'], 'valor' => $valor]);
    return [$id, [], false];
}

/* Pagamento recebido fora do Asaas (dinheiro, Pix direto, transferência): registra sem cobrar no Asaas e,
   se pedido, emite a nota em nome da clínica. $d: clinica_id, atendimento_id?, valor, pago_em, descricao, emitir_nf.
   Devolve [id|null, erros[], aviso da nota|null]. */
function cobranca_registrar_recebida(array $d, int $adminId): array {
    $e = [];
    $cli = clinica_por_id((int)($d['clinica_id'] ?? 0));
    if (!$cli || $cli['excluido_em'] !== null) $e[] = 'Escolha a clínica.';
    $valor = dinheiro_para_centavos((string)($d['valor'] ?? ''));
    if (!$valor || $valor <= 0) $e[] = 'Informe o valor recebido.';
    $pago = asaas_data($d['pago_em'] ?? '') ?? date('Y-m-d');
    if ($pago > date('Y-m-d')) $e[] = 'A data do recebimento não pode ser no futuro.';
    $atd = !empty($d['atendimento_id']) ? atendimento_por_id((int)$d['atendimento_id']) : null;
    if ($atd && $cli && (int)$atd['clinica_id'] !== (int)$cli['id']) $e[] = 'O atendimento é de outra clínica.';
    $nf = !empty($d['emitir_nf']);
    if ($nf && $cli && ($falta = clinica_pendencias_nf($cli))) $e[] = 'Complete o cadastro da clínica para emitir a nota: falta ' . implode(', ', $falta) . '.';
    $desc = texto($d['descricao'] ?? '', 200);
    if ($desc === '') $desc = $atd ? 'Escaneamento intraoral iTero ' . $atd['numero'] : 'Escaneamento intraoral iTero';
    if ($e) return [null, $e, null];
    if ($rep = cobranca_repetida((int)$cli['id'], $atd['id'] ?? null, $valor)) return [$rep, [], null, true];
    db()->prepare("INSERT INTO cobrancas (clinica_id, atendimento_id, descricao, valor_centavos, forma, vencimento, status, pago_em, criado_por, criado_em, atualizado_em)
        VALUES (?, ?, ?, ?, 'UNDEFINED', ?, 'RECEIVED_IN_CASH', ?, ?, ?, ?)")->execute([$cli['id'], $atd['id'] ?? null, $desc, $valor, $pago, $pago, $adminId, agora(), agora()]);
    $id = (int)db()->lastInsertId();
    if ($atd && !in_array($atd['status'], ['pago', 'cancelado'], true)) {
        db()->prepare("UPDATE atendimentos SET status = 'pago', atualizado_em = ? WHERE id = ?")->execute([agora(), $atd['id']]);
        atendimento_evento((int)$atd['id'], $adminId, $atd['status'], 'pago', 'Pagamento recebido fora do Asaas.');
    } elseif (!$atd) cobranca_novidade($id, 'paga');
    auditar($adminId, 'cobranca_recebida_fora', ['id' => $id, 'clinica' => $cli['nome'], 'valor' => $valor]);
    return [$id, [], $nf ? nf_emitir($id, $adminId) : null, false];
}

/* Busca a situação no Asaas e atualiza */
function cobranca_atualizar(int $id): ?string {
    $c = cobranca_por_id($id);
    if (!$c || !$c['asaas_id']) return 'Cobrança não encontrada.';
    $r = asaas_http('GET', '/payments/' . rawurlencode($c['asaas_id']));
    if (!$r['ok']) return 'Asaas: ' . $r['erro'];
    cobranca_aplicar($id, $r['dados']);
    return null;
}

function cobranca_cancelar(int $id, int $adminId): ?string {
    $c = cobranca_por_id($id);
    if (!$c || !$c['asaas_id']) return 'Cobrança não encontrada.';
    if (!in_array($c['status'], ASAAS_ABERTOS, true)) return 'Só dá para cancelar cobrança em aberto.';
    $r = asaas_http('DELETE', '/payments/' . rawurlencode($c['asaas_id']));
    if (!$r['ok'] && $r['status'] !== 404) return 'Asaas: ' . $r['erro'];
    db()->prepare("UPDATE cobrancas SET status = 'DELETED', atualizado_em = ? WHERE id = ?")->execute([agora(), $id]);
    auditar($adminId, 'cobranca_cancelar', ['id' => $id]);
    return null;
}

function cobranca_receber_por_fora(int $id, string $data, int $adminId): ?string {
    $c = cobranca_por_id($id);
    if (!$c || !$c['asaas_id']) return 'Cobrança não encontrada.';
    if (!in_array($c['status'], ASAAS_ABERTOS, true)) return 'Esta cobrança não está em aberto.';
    $data = asaas_data($data) ?? date('Y-m-d');
    $r = asaas_http('POST', '/payments/' . rawurlencode($c['asaas_id']) . '/receiveInCash', ['paymentDate' => $data, 'value' => $c['valor_centavos'] / 100, 'notifyCustomer' => false]);
    if (!$r['ok']) return 'Asaas: ' . $r['erro'];
    cobranca_aplicar($id, $r['dados'] + ['status' => 'RECEIVED_IN_CASH', 'paymentDate' => $data]);
    auditar($adminId, 'cobranca_recebida_por_fora', ['id' => $id, 'data' => $data]);
    return null;
}

/* QR Code Pix da cobrança: ['imagem' => base64 PNG, 'copia_cola' => texto] ou null */
function cobranca_pix(array $c): ?array {
    if (!$c['asaas_id'] || !in_array($c['status'], ASAAS_ABERTOS, true) || $c['forma'] === 'CREDIT_CARD') return null;
    $r = asaas_http('GET', '/payments/' . rawurlencode($c['asaas_id']) . '/pixQrCode');
    if (!$r['ok']) return null;
    $img = (string)($r['dados']['encodedImage'] ?? ''); $cc = (string)($r['dados']['payload'] ?? '');
    return $cc !== '' || $img !== '' ? ['imagem' => $img, 'copia_cola' => $cc] : null;
}

/* ---------- Assinatura mensal (valor fixo) ---------- */

function assinatura_por_id(int $id): ?array {
    $st = db()->prepare('SELECT s.*, c.nome AS clinica_nome FROM assinaturas s JOIN clinicas c ON c.id = s.clinica_id WHERE s.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function assinaturas_listar(int $clinicaId = 0, bool $soAtivas = false): array {
    $w = ['1 = 1']; $p = [];
    if ($clinicaId) { $w[] = 's.clinica_id = ?'; $p[] = $clinicaId; }
    if ($soAtivas) $w[] = "s.status = 'ativa'";
    $st = db()->prepare('SELECT s.*, c.nome AS clinica_nome FROM assinaturas s JOIN clinicas c ON c.id = s.clinica_id WHERE ' . implode(' AND ', $w) . " ORDER BY s.status = 'ativa' DESC, c.nome");
    $st->execute($p);
    return $st->fetchAll();
}

/* Primeiro vencimento: o próximo dia N (a partir de hoje) */
function assinatura_primeiro_vencimento(int $dia, ?string $hoje = null): string {
    $hoje ??= date('Y-m-d');
    $dia = max(1, min(28, $dia));
    $d = substr($hoje, 0, 8) . str_pad((string)$dia, 2, '0', STR_PAD_LEFT);
    return $d >= $hoje ? $d : date('Y-m-d', strtotime($d . ' +1 month'));
}

function assinatura_criar(array $d, int $adminId): array {
    $e = [];
    $cli = clinica_por_id((int)($d['clinica_id'] ?? 0));
    if (!$cli || $cli['excluido_em'] !== null) $e[] = 'Escolha a clínica.';
    elseif (assinaturas_listar((int)$cli['id'], true)) $e[] = 'Esta clínica já tem uma assinatura ativa: altere o valor ou cancele a atual.';
    $valor = dinheiro_para_centavos((string)($d['valor'] ?? ''));
    if (!$valor || $valor < 500) $e[] = 'Informe o valor mensal (mínimo R$ 5,00).';
    $dia = (int)($d['dia'] ?? 10);
    if ($dia < 1 || $dia > 28) $e[] = 'O dia de vencimento vai de 1 a 28.';
    $inicio = asaas_data($d['inicio'] ?? '') ?? assinatura_primeiro_vencimento($dia);
    if ($inicio < date('Y-m-d')) $e[] = 'O primeiro vencimento deve ser hoje ou uma data futura.';
    $forma = isset(ASAAS_FORMAS[$d['forma'] ?? '']) ? $d['forma'] : 'UNDEFINED';
    $desc = texto($d['descricao'] ?? '', 200) ?: 'Assinatura mensal de escaneamento intraoral iTero';
    if ($e) return [null, $e];
    [$clienteId, $erro] = asaas_cliente((int)$cli['id']);
    if (!$clienteId) return [null, [$erro]];
    db()->prepare('INSERT INTO assinaturas (clinica_id, descricao, valor_centavos, forma, dia, inicio, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$cli['id'], $desc, $valor, $forma, $dia, $inicio, $adminId, agora()]);
    $id = (int)db()->lastInsertId();
    $r = asaas_http('POST', '/subscriptions', ['customer' => $clienteId, 'billingType' => $forma, 'value' => $valor / 100, 'nextDueDate' => $inicio,
        'cycle' => 'MONTHLY', 'description' => 'GR Scan — ' . $desc, 'externalReference' => 'grscan-ass-' . $id]);
    if (!$r['ok']) { db()->prepare('DELETE FROM assinaturas WHERE id = ?')->execute([$id]); return [null, ['Asaas: ' . $r['erro']]]; }
    db()->prepare('UPDATE assinaturas SET asaas_id = ?, dia = ? WHERE id = ?')->execute([(string)$r['dados']['id'], (int)substr($inicio, 8, 2), $id]);
    db()->prepare('UPDATE clinicas SET parceira = 1, dia_vencimento = ?, atualizado_em = ? WHERE id = ?')->execute([(int)substr($inicio, 8, 2), agora(), $cli['id']]);
    auditar($adminId, 'assinatura_criar', ['id' => $id, 'clinica' => $cli['nome'], 'valor' => $valor]);
    assinatura_sincronizar($id); // traz a primeira mensalidade já criada pelo Asaas
    return [$id, []];
}

function assinatura_alterar_valor(int $id, string $valorTxt, int $adminId): ?string {
    $s = assinatura_por_id($id);
    if (!$s || $s['status'] !== 'ativa') return 'Assinatura não encontrada.';
    $valor = dinheiro_para_centavos($valorTxt);
    if (!$valor || $valor < 500) return 'Informe o novo valor (mínimo R$ 5,00).';
    $r = asaas_http('POST', '/subscriptions/' . rawurlencode((string)$s['asaas_id']), ['value' => $valor / 100, 'updatePendingPayments' => true]);
    if (!$r['ok']) return 'Asaas: ' . $r['erro'];
    db()->prepare('UPDATE assinaturas SET valor_centavos = ? WHERE id = ?')->execute([$valor, $id]);
    auditar($adminId, 'assinatura_valor', ['id' => $id, 'de' => $s['valor_centavos'], 'para' => $valor]);
    assinatura_sincronizar($id);
    return null;
}

function assinatura_cancelar(int $id, int $adminId): ?string {
    $s = assinatura_por_id($id);
    if (!$s || $s['status'] !== 'ativa') return 'Assinatura não encontrada.';
    $r = asaas_http('DELETE', '/subscriptions/' . rawurlencode((string)$s['asaas_id']));
    if (!$r['ok'] && $r['status'] !== 404) return 'Asaas: ' . $r['erro'];
    db()->prepare("UPDATE assinaturas SET status = 'cancelada', cancelada_em = ? WHERE id = ?")->execute([agora(), $id]);
    // As mensalidades em aberto são removidas pelo Asaas junto com a assinatura
    db()->prepare("UPDATE cobrancas SET status = 'DELETED', atualizado_em = ? WHERE assinatura_id = ? AND status IN ('PENDING','OVERDUE')")->execute([agora(), $id]);
    auditar($adminId, 'assinatura_cancelar', ['id' => $id, 'clinica' => $s['clinica_nome']]);
    return null;
}

/* Guarda (ou atualiza) uma mensalidade gerada pela assinatura. Devolve [id, nova?] */
function cobranca_da_assinatura(array $s, array $p): array {
    $c = cobranca_por_asaas((string)$p['id']);
    if ($c) { cobranca_aplicar((int)$c['id'], $p); return [(int)$c['id'], false]; }
    $venc = asaas_data($p['dueDate'] ?? '') ?? date('Y-m-d');
    db()->prepare('INSERT INTO cobrancas (asaas_id, clinica_id, assinatura_id, descricao, valor_centavos, forma, vencimento, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([(string)$p['id'], $s['clinica_id'], $s['id'], $s['descricao'] . ' — ' . substr($venc, 5, 2) . '/' . substr($venc, 0, 4),
            (int)round((float)($p['value'] ?? 0) * 100), (string)($p['billingType'] ?? $s['forma']), $venc, agora(), agora()]);
    $id = (int)db()->lastInsertId();
    cobranca_aplicar($id, $p);
    if (in_array((string)($p['status'] ?? 'PENDING'), ASAAS_ABERTOS, true)) cobranca_novidade($id, 'nova');
    return [$id, true];
}

function assinatura_sincronizar(int $id): void {
    $s = assinatura_por_id($id);
    if (!$s || !$s['asaas_id']) return;
    $r = asaas_http('GET', '/subscriptions/' . rawurlencode($s['asaas_id']) . '/payments?limit=20');
    foreach ((array)($r['dados']['data'] ?? []) as $p) if (!empty($p['id'])) cobranca_da_assinatura($s, (array)$p);
}

/* ---------- Nota fiscal (NFS-e) ---------- */

function nf_emitir(int $cobrancaId, ?int $adminId = null): ?string {
    $c = cobranca_por_id($cobrancaId);
    $cfg = asaas_cfg();
    if (!$c) return 'Cobrança não encontrada.';
    if (!$c['asaas_id'] && !in_array($c['status'], ASAAS_PAGOS, true)) return 'A cobrança ainda não foi paga.';
    if ($c['nf_id'] !== '' && !in_array($c['nf_status'], ['ERROR', 'CANCELED'], true)) return 'A nota desta cobrança já foi pedida.';
    if ($cfg['nf_servico_codigo'] === '' && $cfg['nf_servico_id'] === '') return 'Informe o serviço municipal da nota em Sistema → Asaas.';
    if ($falta = clinica_pendencias_nf(clinica_por_id((int)$c['clinica_id']) ?? [])) {
        $m = 'Complete o cadastro da clínica para emitir a nota: falta ' . implode(', ', $falta) . '.';
        db()->prepare("UPDATE cobrancas SET nf_erro = ?, atualizado_em = ? WHERE id = ?")->execute([$m, agora(), $cobrancaId]);
        return $m;
    }
    // Atualiza o cliente no Asaas (endereço e documento em dia: a prefeitura confere o CEP)
    [$clienteId, $erro] = asaas_cliente((int)$c['clinica_id']);
    if (!$clienteId) return $erro;
    // Recebido fora do Asaas: a nota sai em nome do cliente, sem cobrança vinculada
    $alvo = $c['asaas_id'] ? ['payment' => $c['asaas_id']] : ['customer' => $clienteId];
    $desc = strtr($cfg['nf_descricao'] ?: '{descricao}', ['{descricao}' => $c['descricao'], '{clinica}' => $c['clinica_nome'], '{atendimento}' => (string)$c['atendimento_numero']]);
    $corpo = $alvo + ['serviceDescription' => mb_substr($desc, 0, 500), 'observations' => 'GR Scan — ' . ($c['atendimento_numero'] ?: $c['descricao']),
        'value' => $c['valor_centavos'] / 100, 'deductions' => 0, 'effectiveDate' => date('Y-m-d'), 'externalReference' => 'grscan-nf-' . $cobrancaId,
        'municipalServiceName' => $cfg['nf_servico_nome'] ?: 'Escaneamento intraoral digital',
        'taxes' => ['retainIss' => false, 'iss' => (float)$cfg['nf_iss'], 'cofins' => 0, 'csll' => 0, 'inss' => 0, 'ir' => 0, 'pis' => 0]]
        + ($cfg['nf_servico_id'] !== '' ? ['municipalServiceId' => $cfg['nf_servico_id']] : ['municipalServiceCode' => $cfg['nf_servico_codigo']]);
    $r = asaas_http('POST', '/invoices', $corpo);
    if (!$r['ok']) {
        db()->prepare("UPDATE cobrancas SET nf_status = 'ERROR', nf_erro = ?, atualizado_em = ? WHERE id = ?")->execute([mb_substr($r['erro'], 0, 300), agora(), $cobrancaId]);
        return 'Asaas (nota): ' . $r['erro'];
    }
    $nf = $r['dados'];
    $a = asaas_http('POST', '/invoices/' . rawurlencode((string)$nf['id']) . '/authorize'); // emite agora, sem esperar o agendamento
    if ($a['ok']) $nf = $a['dados'] + $nf;
    nf_aplicar($cobrancaId, $nf);
    auditar($adminId, 'nf_emitir', ['cobranca' => $cobrancaId]);
    return null;
}

function nf_aplicar(int $cobrancaId, array $nf): void {
    $st = (string)($nf['status'] ?? '');
    $antes = cobranca_por_id($cobrancaId);
    db()->prepare('UPDATE cobrancas SET nf_id = ?, nf_status = ?, nf_numero = ?, nf_pdf = ?, nf_xml = ?, nf_erro = ?, atualizado_em = ? WHERE id = ?')->execute([
        (string)($nf['id'] ?? ''), $st, (string)($nf['number'] ?? ''), mb_substr((string)($nf['pdfUrl'] ?? ''), 0, 300), mb_substr((string)($nf['xmlUrl'] ?? ''), 0, 300),
        $st === 'ERROR' ? mb_substr((string)($nf['statusDescription'] ?? 'Erro na prefeitura.'), 0, 300) : '', agora(), $cobrancaId]);
    if ($st === 'AUTHORIZED' && $antes && $antes['nf_status'] !== 'AUTHORIZED') cobranca_novidade($cobrancaId, 'nf');
}

/* ---------- Nota fiscal em PDF (emitida fora do painel: Portal Nacional ou tela do Asaas) ---------- */

const NF_PDF_MAX = 5 * 1024 * 1024;

/* Guarda o PDF da nota na pasta de dados (fora do site) ligado à cobrança. Troca o anterior. Devolve erro ou null. */
function nf_pdf_guardar(int $cobrancaId, string $tmp, string $numero = ''): ?string {
    $c = cobranca_por_id($cobrancaId);
    if (!$c) return 'Cobrança não encontrada.';
    if (!is_file($tmp) || filesize($tmp) === 0) return 'Escolha o PDF da nota.';
    if (filesize($tmp) > NF_PDF_MAX) return 'O PDF passa de 5 MB.';
    $fh = fopen($tmp, 'rb'); $ini = (string)fread($fh, 1024); fclose($fh);
    if (!str_contains($ini, '%PDF-')) return 'O arquivo não é um PDF.';
    $numero = mb_substr(preg_replace('/[^\w.\/-]/u', '', trim($numero)), 0, 30);
    $rel = 'notas/' . date('Y-m') . '/cob-' . $cobrancaId . '-' . bin2hex(random_bytes(6)) . '.pdf';
    $dest = pasta_dados() . '/' . $rel;
    if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0700, true) && !is_dir(dirname($dest))) return 'Não foi possível guardar o PDF.';
    if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : copy($tmp, $dest))) return 'Não foi possível guardar o PDF.';
    if ($antigo = nf_pdf_caminho($c)) @unlink($antigo);
    db()->prepare('UPDATE cobrancas SET nf_arquivo = ?, nf_numero = ?, atualizado_em = ? WHERE id = ?')
        ->execute([$rel, $numero !== '' ? $numero : $c['nf_numero'], agora(), $cobrancaId]);
    $c = cobranca_por_id($cobrancaId);
    $v = 'R$ ' . number_format((int)$c['valor_centavos'] / 100, 2, ',', '.');
    portal_novidade((int)$c['clinica_id'], 'financeiro', 'Nota fiscal' . ($c['nf_numero'] !== '' ? ' nº ' . $c['nf_numero'] : '') . " disponível ($v).",
        $c['atendimento_id'] ? (int)$c['atendimento_id'] : null, null, 'financeiro.php');
    return null;
}

/* Caminho completo do PDF guardado (null se não há ou sumiu) */
function nf_pdf_caminho(array $c): ?string {
    $rel = (string)($c['nf_arquivo'] ?? '');
    if ($rel === '' || !preg_match('~^notas/\d{4}-\d{2}/cob-\d+-[0-9a-f]+\.pdf$~', $rel)) return null;
    $p = pasta_dados() . '/' . $rel;
    return is_file($p) ? $p : null;
}

function nf_pdf_nome(array $c): string {
    return 'nota-fiscal' . ($c['nf_numero'] !== '' ? '-' . preg_replace('/[^\w-]/', '-', $c['nf_numero']) : '-' . $c['id']) . '-gr-scan.pdf';
}

/* Quem pode receber a nota: ['dentista' => [número, saudação, nome], 'clinica' => [...]] (só com número) */
function cobranca_destinos_nf(array $c): array {
    $r = [];
    if ($c['atendimento_id'] && ($a = atendimento_por_id((int)$c['atendimento_id'])) && $a['dentista_id']) {
        $st = db()->prepare('SELECT telefone FROM dentistas WHERE id = ?'); $st->execute([$a['dentista_id']]);
        $n = wa_numero((string)$st->fetchColumn());
        if ($n !== '') $r['dentista'] = [$n, wa_variaveis($a)['{saudacao}'], (string)$a['dentista_nome']];
    }
    $cli = clinica_por_id((int)$c['clinica_id']);
    $n = wa_numero((string)($cli['telefone'] ?? ''));
    if ($n !== '') $r['clinica'] = [$n, 'equipe ' . $c['clinica_nome'], $c['clinica_nome']];
    return $r;
}

/* Envia o PDF guardado pelo WhatsApp ('dentista' ou 'clinica'). Devolve [enviado, aviso]. */
function nf_pdf_enviar(int $cobrancaId, string $para = '', ?int $adminId = null): array {
    $c = cobranca_por_id($cobrancaId);
    if (!$c) return [false, 'Cobrança não encontrada.'];
    $arq = nf_pdf_caminho($c);
    if (!$arq) return [false, 'Suba o PDF da nota primeiro.'];
    $dest = cobranca_destinos_nf($c);
    if (!$dest) return [false, 'Nem o dentista do caso nem a clínica têm WhatsApp cadastrado.'];
    [$num, $saud] = $dest[$para] ?? reset($dest);
    if (!wa_configurado()) return [false, 'WhatsApp da GR Scan não conectado: o PDF ficou guardado; envie depois.'];
    $vars = ['{nf}' => $c['nf_numero'] !== '' ? 'nº ' . $c['nf_numero'] . ' (PDF anexo)' : 'em anexo'] + cobranca_variaveis($c, $saud, false);
    $texto = wa_preencher(wa_modelo('nf')['texto'], $vars);
    [$mid, $e] = wa_enviar_arquivo($num, $arq, nf_pdf_nome($c), $texto, ['gatilho' => 'nf', 'atendimento_id' => $c['atendimento_id'] ? (int)$c['atendimento_id'] : null, 'admin_id' => $adminId]);
    if (!$mid || $e) return [false, $e ?: 'O PDF não foi enviado.'];
    db()->prepare('UPDATE cobrancas SET nf_enviada_em = ? WHERE id = ?')->execute([agora(), $cobrancaId]);
    auditar($adminId, 'nf_pdf_enviada', ['cobranca' => $cobrancaId]);
    return [true, null];
}

/* ---------- WhatsApp ---------- */

/* Para quem vai a cobrança: telefone da clínica; sem ele, o dentista do atendimento. Devolve [número, saudação]. */
function cobranca_destino(array $c): array {
    $cli = clinica_por_id((int)$c['clinica_id']);
    $tel = wa_numero((string)($cli['telefone'] ?? ''));
    if ($tel !== '') return [$tel, 'equipe ' . $c['clinica_nome']];
    if ($c['atendimento_id']) {
        $a = atendimento_por_id((int)$c['atendimento_id']);
        if ($a) { [$n] = wa_destino($a, 'dentista'); if ($n !== '') return [$n, wa_variaveis($a)['{saudacao}']]; }
    }
    return ['', ''];
}

function cobranca_variaveis(array $c, string $saudacao, bool $temPix): array {
    return ['{saudacao}' => $saudacao, '{clinica}' => $c['clinica_nome'], '{descricao}' => $c['descricao'], '{numero}' => (string)$c['atendimento_numero'],
        '{valor}' => 'R$ ' . number_format((int)$c['valor_centavos'] / 100, 2, ',', '.'), '{vencimento}' => date('d/m/Y', strtotime($c['vencimento'])),
        '{pagamento}' => $c['link'] ?: $c['boleto_url'],
        '{pix}' => $temPix ? "O QR Code Pix vai nesta mensagem e o código Pix copia e cola, na mensagem a seguir.\n" : '',
        '{nf}' => $c['nf_pdf'] !== '' ? $c['nf_pdf'] : ($c['nf_numero'] !== '' ? 'nº ' . $c['nf_numero'] : '')];
}

/* Envia a cobrança (com o Pix) ou a nota pelo WhatsApp. Automático só com o modelo ligado e o aceite da clínica.
   Devolve [enviado?, aviso|null, link wa.me de reserva]. */
function cobranca_whatsapp(int $id, string $modelo = 'cobranca', ?int $adminId = null, bool $manual = true): array {
    $c = cobranca_por_id($id);
    if (!$c) return [false, 'Cobrança não encontrada.', ''];
    if ($modelo === 'nf' && $manual && nf_pdf_caminho($c)) { [$ok, $av] = nf_pdf_enviar($id, '', $adminId); return [$ok, $av, '']; }
    [$num, $saud] = cobranca_destino($c);
    if ($num === '') return [false, 'A clínica não tem telefone cadastrado.', ''];
    $cli = clinica_por_id((int)$c['clinica_id']);
    if (!$manual && (!(int)wa_modelo($modelo)['ligado'] || empty($cli['whatsapp_consentimento']) || !wa_configurado())) return [false, null, ''];
    $pix = $modelo === 'cobranca' ? cobranca_pix($c) : null;
    $texto = wa_preencher(wa_modelo($modelo)['texto'], cobranca_variaveis($c, $saud, $pix !== null && wa_conectado()));
    $meta = ['gatilho' => $modelo, 'atendimento_id' => $c['atendimento_id'] ? (int)$c['atendimento_id'] : null, 'admin_id' => $adminId];
    $reserva = whatsapp_link($num, wa_preencher(wa_modelo($modelo)['texto'], cobranca_variaveis($c, $saud, false)) . ($pix && $pix['copia_cola'] !== '' ? "\n\n*Pix copia e cola:*\n" . $pix['copia_cola'] : ''));
    if (!wa_configurado()) return [false, 'WhatsApp da GR Scan não conectado: use o botão para enviar pelo seu WhatsApp.', $reserva];
    if ($pix && $pix['imagem'] !== '' && wa_conectado()) {
        $tmp = tempnam(sys_get_temp_dir(), 'pix');
        file_put_contents($tmp, base64_decode($pix['imagem']));
        [$mid, $e] = wa_enviar_arquivo($num, $tmp, 'pix-gr-scan.png', $texto, $meta);
        @unlink($tmp);
        if ($mid && !$e && $pix['copia_cola'] !== '') wa_enviar_texto($num, $pix['copia_cola'], $meta);
    } else {
        [$mid, $e] = wa_enviar_texto($num, $texto . ($pix && $pix['copia_cola'] !== '' ? "\n\n*Pix copia e cola:*\n" . $pix['copia_cola'] : ''), $meta);
    }
    if (!$mid) return [false, $e, $reserva];
    if ($modelo === 'cobranca') db()->prepare('UPDATE cobrancas SET wa_enviado_em = ? WHERE id = ?')->execute([agora(), $id]);
    $m = wa_mensagem_por_id((int)$mid);
    return [in_array($m['status'] ?? '', ['enviada', 'entregue', 'lida'], true), $e, $reserva];
}

/* ---------- Webhook ---------- */

/* Assinatura dona de uma cobrança do Asaas (pela id da assinatura ou pela marcação grscan-ass-N) */
function asaas_assinatura_do_pagamento(array $p): ?array {
    if (!empty($p['subscription'])) {
        $st = db()->prepare('SELECT id FROM assinaturas WHERE asaas_id = ?'); $st->execute([(string)$p['subscription']]);
        if ($id = (int)$st->fetchColumn()) return assinatura_por_id($id);
    }
    if (preg_match('/^grscan-ass-(\d+)$/', (string)($p['externalReference'] ?? ''), $m)) return assinatura_por_id((int)$m[1]);
    return null;
}

/* Processa um evento do Asaas. Devolve o que foi feito (para o log/teste). */
function asaas_webhook(array $ev, string $bruto = ''): string {
    $evento = mb_substr((string)($ev['event'] ?? ''), 0, 60);
    if ($evento === '') return 'ignorado';
    $eid = mb_substr((string)($ev['id'] ?? ''), 0, 100) ?: 'h:' . hash('sha256', $bruto !== '' ? $bruto : json_enc($ev));
    $ins = db()->prepare('INSERT OR IGNORE INTO asaas_eventos (evento_id, evento, recebido_em) VALUES (?, ?, ?)');
    $ins->execute([$eid, $evento, agora()]);
    if ($ins->rowCount() === 0) return 'repetido';
    if (str_starts_with($evento, 'PAYMENT_') && is_array($ev['payment'] ?? null)) {
        $p = $ev['payment'];
        $c = cobranca_por_asaas((string)($p['id'] ?? ''));
        if (!$c && preg_match('/^grscan-cob-(\d+)$/', (string)($p['externalReference'] ?? ''), $m)) $c = cobranca_por_id((int)$m[1]);
        if ($c) {
            $antes = $c['status'];
            if (!$c['asaas_id']) db()->prepare('UPDATE cobrancas SET asaas_id = ? WHERE id = ?')->execute([(string)$p['id'], $c['id']]);
            cobranca_aplicar((int)$c['id'], $p);
            asaas_depois_de_pago((int)$c['id'], $antes);
            return 'cobranca:' . $c['id'];
        }
        $s = asaas_assinatura_do_pagamento($p);
        if ($s && !empty($p['id'])) {
            [$id, $nova] = cobranca_da_assinatura($s, $p);
            if ($nova && in_array((string)($p['status'] ?? ''), ASAAS_ABERTOS, true)) cobranca_whatsapp($id, 'cobranca', null, false); // mensalidade nova → WhatsApp
            asaas_depois_de_pago($id, $nova ? 'PENDING' : '');
            return 'mensalidade:' . $id;
        }
        return 'outro-sistema';
    }
    if (str_starts_with($evento, 'INVOICE_') && is_array($ev['invoice'] ?? null)) {
        $nf = $ev['invoice'];
        $st = db()->prepare('SELECT id, nf_status FROM cobrancas WHERE nf_id = ? OR (asaas_id = ? AND asaas_id <> \'\')');
        $st->execute([(string)($nf['id'] ?? ''), (string)($nf['payment'] ?? '')]);
        $r = $st->fetch();
        if (!$r && preg_match('/^grscan-nf-(\d+)$/', (string)($nf['externalReference'] ?? ''), $m)) {
            $st = db()->prepare('SELECT id, nf_status FROM cobrancas WHERE id = ?'); $st->execute([(int)$m[1]]); $r = $st->fetch();
        }
        if (!$r) return 'outro-sistema';
        nf_aplicar((int)$r['id'], $nf);
        if (($nf['status'] ?? '') === 'AUTHORIZED' && $r['nf_status'] !== 'AUTHORIZED') cobranca_whatsapp((int)$r['id'], 'nf', null, false);
        return 'nota:' . $r['id'];
    }
    return 'ignorado';
}

/* Pagamento acabou de ser confirmado: emite a nota (se ligada) */
function asaas_depois_de_pago(int $id, string $statusAntes): void {
    $c = cobranca_por_id($id);
    if (!$c || !in_array($c['status'], ASAAS_PAGOS, true) || in_array($statusAntes, ASAAS_PAGOS, true)) return;
    if ((int)asaas_cfg()['nf_auto'] && $c['nf_id'] === '' && $c['status'] !== 'RECEIVED_IN_CASH') nf_emitir($id);
}

/* ---------- Rotina ---------- */

/* Confere as cobranças em aberto que o webhook não atualizou e tenta de novo as notas que falharam. A cada 30 min. */
function asaas_rotina(bool $forcar = false): array {
    if (!asaas_configurado()) return ['asaas' => 'nao_configurado'];
    $c = asaas_cfg();
    if (!$forcar && $c['rotina_em'] !== '' && strtotime($c['rotina_em']) > time() - 1800) return ['asaas' => 'aguardando'];
    asaas_cfg_atualizar(['rotina_em' => agora()]);
    $n = 0; $nfs = 0;
    $st = db()->prepare("SELECT id, status FROM cobrancas WHERE asaas_id IS NOT NULL AND status IN ('PENDING','OVERDUE','AWAITING_RISK_ANALYSIS','CONFIRMED')
        AND vencimento <= ? AND atualizado_em < ? ORDER BY atualizado_em LIMIT 20");
    $st->execute([date('Y-m-d', strtotime('+1 day')), date('Y-m-d H:i:s', time() - 3600)]);
    foreach ($st->fetchAll() as $r) {
        if (cobranca_atualizar((int)$r['id']) === null) { $n++; asaas_depois_de_pago((int)$r['id'], $r['status']); }
    }
    if ((int)$c['nf_auto']) {
        // Só tenta de novo as notas que nunca saíram (ex.: cadastro da clínica incompleto). Nota recusada pelo Asaas ou pela
        // prefeitura não é repetida sozinha: cada tentativa criaria outra nota com erro. Essas são reemitidas no painel.
        $q = db()->query("SELECT id FROM cobrancas WHERE status IN ('CONFIRMED','RECEIVED') AND nf_id = '' AND nf_status = '' AND pago_em >= '" . date('Y-m-d', strtotime('-30 days')) . "' LIMIT 5");
        foreach ($q->fetchAll() as $r) if (nf_emitir((int)$r['id']) === null) $nfs++;
    }
    foreach (assinaturas_listar(0, true) as $s) assinatura_sincronizar((int)$s['id']);
    return ['asaas' => 'ok', 'atualizadas' => $n, 'notas' => $nfs];
}
