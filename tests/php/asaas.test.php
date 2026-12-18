<?php
require_once __DIR__ . '/../../app/asaas.php';
// Asaas e Evolution falsos em servidores PHP à parte
$tmp = sys_get_temp_dir() . '/asaas-falso-' . getmypid();
@mkdir("$tmp/asaas", 0700, true); @mkdir("$tmp/evo", 0700, true);
array_map('unlink', array_merge(glob("$tmp/asaas/*") ?: [], glob("$tmp/evo/*") ?: []));
$pa = proc_open([PHP_BINARY, '-S', '127.0.0.1:8198', __DIR__ . '/../asaas-falso.php'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $p1, null, ['FAKE_ASAAS_DIR' => "$tmp/asaas"]);
$pe = proc_open([PHP_BINARY, '-S', '127.0.0.1:8199', __DIR__ . '/../evolution-falsa.php'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $p2, null, ['FAKE_EVO_DIR' => "$tmp/evo"]);
register_shutdown_function(function () use ($pa, $pe) { @proc_terminate($pa); @proc_terminate($pe); });
putenv('GRSCAN_ASAAS_URL=http://127.0.0.1:8198/v3');
usleep(500000);
$estado = fn() => json_decode((string)file_get_contents("$tmp/asaas/estado.json"), true);
$chamadas = fn() => (string)@file_get_contents("$tmp/asaas/chamadas.log");
$envios = fn() => is_file("$tmp/evo/envios.log") ? array_map(fn($l) => json_decode($l, true), file("$tmp/evo/envios.log", FILE_IGNORE_NEW_LINES)) : [];
db()->exec("INSERT INTO admins (email, nome, senha_hash, criado_em) VALUES ('t@t.test', 'Teste', 'x', '2026-01-01')");

// Configuração
afirmar(!asaas_configurado() && asaas_http('GET', '/finance/balance')['ok'] === false, 'config: sem chave não chama o Asaas');
afirmar(asaas_ambiente_da_chave('$aact_prod_x') === 'producao' && asaas_ambiente_da_chave('$aact_hmlg_x') === 'sandbox' && asaas_ambiente_da_chave('xyz', 'sandbox') === 'sandbox', 'config: ambiente pelo começo da chave');
[$e] = asaas_salvar_chave('$aact_prod_errada', '', 1, 'grscan@implantstore.com.br');
afirmar($e && str_contains($e, 'recusou') && !asaas_configurado(), 'config: chave errada é recusada e não é guardada', $e);
[$e, $av] = asaas_salvar_chave('$aact_prod_teste', '', 1, 'grscan@implantstore.com.br');
$c = asaas_cfg();
afirmar(!$e && !$av && asaas_configurado() && $c['ambiente'] === 'producao' && $c['chave_fim'] === 'este' && !str_contains($c['chave_cifrada'], 'aact') && asaas_chave() === '$aact_prod_teste', 'config: chave salva cifrada, só o final à mostra', [$e, $av]);
afirmar($c['conta'] === 'GR SCAN LTDA', 'config: nome da conta conferido');
$wh = array_values($estado()['webhooks']);
afirmar(count($wh) === 1 && str_ends_with($wh[0]['url'], '/webhooks/asaas.php') && $wh[0]['authToken'] === $c['webhook_token'] && in_array('PAYMENT_RECEIVED', $wh[0]['events'], true) && in_array('INVOICE_AUTHORIZED', $wh[0]['events'], true), 'config: webhook cadastrado com token e eventos', $wh);
asaas_salvar_chave('', '', 1, 'grscan@implantstore.com.br');
afirmar(count($estado()['webhooks']) === 1 && asaas_chave() === '$aact_prod_teste', 'config: salvar de novo mantém a chave e não duplica o webhook');
asaas_salvar_nf(['nf_auto' => '1', 'nf_servico_codigo' => '04.03', 'nf_servico_nome' => 'Escaneamento intraoral', 'nf_iss' => '6,00', 'nf_descricao' => 'Escaneamento intraoral iTero — {descricao}'], 1);
afirmar((float)asaas_cfg()['nf_iss'] === 6.0 && asaas_cfg()['nf_servico_codigo'] === '04.03', 'config: dados da nota (ISS 6%)');

// Clínica sem CNPJ não pode ser cobrada
[$cid] = clinica_salvar(['nome' => 'Clínica Alfa', 'telefone' => '21 3333-4444'], null, 1);
[$id, $e] = cobranca_criar(['clinica_id' => $cid, 'valor' => '385,00', 'vencimento' => date('Y-m-d', strtotime('+3 days'))], 1);
afirmar(!$id && str_contains(implode(' ', $e), 'CPF ou CNPJ'), 'cobrança: exige CPF/CNPJ da clínica', $e);
clinica_salvar(['nome' => 'Clínica Alfa', 'razao_social' => 'Alfa Odontologia Ltda', 'documento' => '69.304.216/0001-47', 'telefone' => '21 3333-4444', 'email' => 'fin@alfa.test', 'cep' => '20040-002', 'endereco' => 'Avenida Rio Branco', 'numero' => '156', 'complemento' => 'Sala 1201', 'bairro' => 'Centro', 'cidade' => 'Rio de Janeiro', 'uf' => 'RJ'], (int)$cid, 1);
[$did] = dentista_salvar((int)$cid, ['nome' => 'Dra. Ana', 'telefone' => '21 97777-2222'], null, 1);
afirmar(cobranca_criar(['clinica_id' => $cid, 'valor' => '3,00', 'vencimento' => date('Y-m-d')], 1)[0] === null, 'cobrança: valor mínimo de R$ 5,00');
afirmar(cobranca_criar(['clinica_id' => $cid, 'valor' => '50', 'vencimento' => date('Y-m-d', strtotime('-1 day'))], 1)[0] === null, 'cobrança: vencimento no passado é recusado');

// Cobrança de um atendimento
[$a1] = atendimento_criar(['clinica_id' => $cid, 'dentista_id' => $did, 'data_hora' => date('Y-m-d') . 'T09:00', 'paciente_ref' => 'J.P.', 'valor' => '385,00'], 1);
db()->prepare("UPDATE atendimentos SET status = 'arquivos_enviados' WHERE id = ?")->execute([$a1]);
[$cob, $e] = cobranca_criar(['clinica_id' => $cid, 'atendimento_id' => $a1, 'valor' => '385,00', 'vencimento' => date('Y-m-d', strtotime('+3 days')), 'forma' => 'UNDEFINED'], 1);
$c1 = cobranca_por_id((int)$cob);
$p = $estado()['payments'][$c1['asaas_id']] ?? [];
afirmar($cob && !$e && $c1['valor_centavos'] === 38500 && $c1['status'] === 'PENDING' && str_starts_with($c1['link'], 'https://'), 'cobrança: criada no Asaas com link de pagamento', $e);
afirmar(($p['externalReference'] ?? '') === 'grscan-cob-' . $cob && str_starts_with($p['description'], 'GR Scan — ') && (float)$p['value'] === 385.0 && str_contains($p['description'], atendimento_por_id((int)$a1)['numero']), 'cobrança: marcada com grscan- e descrição "GR Scan —"', $p);
$cus = array_values($estado()['customers'])[0];
afirmar(($cus['postalCode'] ?? '') === '20040002' && ($cus['addressNumber'] ?? '') === '156' && ($cus['province'] ?? '') === 'Centro' && ($cus['address'] ?? '') === 'Avenida Rio Branco', 'cliente: endereço completo com CEP (exigido pela prefeitura na nota)', $cus);
afirmar($cus['externalReference'] === 'grscan-cli-' . $cid && $cus['cpfCnpj'] === '69304216000147' && $cus['name'] === 'Alfa Odontologia Ltda' && clinica_por_id((int)$cid)['asaas_cliente_id'] === $cus['id'], 'cliente: criado com a razão social e marcado grscan-cli-');
afirmar(atendimento_por_id((int)$a1)['status'] === 'faturado', 'atendimento: passa a Faturado ao gerar a cobrança');
cobranca_criar(['clinica_id' => $cid, 'valor' => '100', 'vencimento' => date('Y-m-d', strtotime('+5 days')), 'forma' => 'BOLETO'], 1);
afirmar(count($estado()['customers']) === 1, 'cliente: reaproveitado na segunda cobrança');
$bol = cobrancas_listar(['clinica' => $cid])[0];
afirmar($bol['forma'] === 'BOLETO' && str_contains($bol['boleto_url'], '/b/pdf/'), 'boleto: link do boleto guardado');

// Pix pelo WhatsApp
wa_salvar_servidor('http://127.0.0.1:8199', 'chave-teste', 1); wa_conectar(1);
file_put_contents("$tmp/evo/estado", 'open'); wa_atualizar_status();
[$ok, $av, $reserva] = cobranca_whatsapp((int)$cob, 'cobranca', 1);
$ev = $envios();
afirmar($ok && count($ev) === 2 && $ev[0]['mediatype'] === 'image' && $ev[0]['number'] === '552133334444' && str_contains($ev[0]['caption'], 'R$ 385,00') && str_contains($ev[0]['caption'], 'QR Code Pix'), 'WhatsApp: QR Code Pix como imagem, com o texto da cobrança', $ev);
afirmar(str_starts_with($ev[1]['text'], '000201') && str_contains($ev[1]['text'], 'br.gov.bcb.pix'), 'WhatsApp: código copia e cola em mensagem separada');
afirmar(cobranca_por_id((int)$cob)['wa_enviado_em'] !== null && str_starts_with($reserva, 'https://wa.me/552133334444'), 'WhatsApp: envio registrado e link de reserva pronto');
afirmar(cobranca_whatsapp((int)$cob, 'cobranca', null, false)[0] === false && count($envios()) === 2, 'WhatsApp automático: sem o aceite da clínica, não sai');

// Webhook: pagamento confirmado → pago, atendimento pago e nota emitida
$tok = asaas_cfg()['webhook_token'];
$pg = ['id' => $c1['asaas_id'], 'status' => 'RECEIVED', 'value' => 385, 'billingType' => 'PIX', 'dueDate' => $c1['vencimento'], 'paymentDate' => date('Y-m-d'), 'externalReference' => 'grscan-cob-' . $cob];
afirmar(asaas_webhook(['id' => 'evt_1', 'event' => 'PAYMENT_RECEIVED', 'payment' => $pg]) === 'cobranca:' . $cob, 'webhook: pagamento da GR Scan reconhecido');
$c1 = cobranca_por_id((int)$cob);
afirmar($c1['status'] === 'RECEIVED' && $c1['pago_em'] === date('Y-m-d') && $c1['forma'] === 'PIX', 'webhook: cobrança paga com data e forma');
afirmar(atendimento_por_id((int)$a1)['status'] === 'pago', 'webhook: atendimento passa a Pago');
afirmar($c1['nf_status'] === 'AUTHORIZED' && $c1['nf_numero'] === '000123' && str_ends_with($c1['nf_pdf'], '.pdf'), 'nota: emitida sozinha ao confirmar o pagamento', $c1);
$inv = array_values($estado()['invoices'])[0];
afirmar($inv['payment'] === $c1['asaas_id'] && (float)$inv['taxes']['iss'] === 6.0 && $inv['municipalServiceCode'] === '04.03' && str_contains($inv['serviceDescription'], 'Escaneamento intraoral iTero'), 'nota: ISS 6%, serviço e descrição da GR Scan', $inv);
afirmar(asaas_webhook(['id' => 'evt_1', 'event' => 'PAYMENT_RECEIVED', 'payment' => $pg]) === 'repetido' && count($estado()['invoices']) === 1, 'webhook: evento repetido não duplica nada');
afirmar(asaas_webhook(['id' => 'evt_2', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_protea', 'externalReference' => 'protea-clinic-7', 'status' => 'RECEIVED']]) === 'outro-sistema', 'webhook: pagamento do Prótea é ignorado');
afirmar(asaas_webhook(['id' => 'evt_3', 'event' => 'INVOICE_AUTHORIZED', 'invoice' => ['id' => $c1['nf_id'], 'payment' => $c1['asaas_id'], 'status' => 'AUTHORIZED', 'number' => '000123', 'pdfUrl' => $c1['nf_pdf']]]) === 'nota:' . $cob, 'webhook: evento da nota atualiza a cobrança');

// Nota com erro e reemissão
$cob2 = cobranca_criar(['clinica_id' => $cid, 'valor' => '200', 'vencimento' => date('Y-m-d')], 1)[0];
touch("$tmp/asaas/falhar_nf");
asaas_webhook(['id' => 'evt_4', 'event' => 'PAYMENT_CONFIRMED', 'payment' => ['id' => cobranca_por_id((int)$cob2)['asaas_id'], 'status' => 'CONFIRMED', 'value' => 200, 'confirmedDate' => date('Y-m-d')]]);
afirmar(cobranca_por_id((int)$cob2)['nf_status'] === 'ERROR' && str_contains(cobranca_por_id((int)$cob2)['nf_erro'], 'Inscrição'), 'nota: erro da prefeitura fica registrado');
unlink("$tmp/asaas/falhar_nf");
afirmar(nf_emitir((int)$cob2, 1) === null && cobranca_por_id((int)$cob2)['nf_status'] === 'AUTHORIZED', 'nota: emitir de novo depois do erro');
afirmar(nf_emitir((int)$cob2, 1) !== null, 'nota: não emite duas vezes');

// Cancelar e receber por fora
$cob3 = cobranca_criar(['clinica_id' => $cid, 'valor' => '90', 'vencimento' => date('Y-m-d', strtotime('+2 days'))], 1)[0];
afirmar(cobranca_cancelar((int)$cob3, 1) === null && cobranca_por_id((int)$cob3)['status'] === 'DELETED' && $estado()['payments'][cobranca_por_id((int)$cob3)['asaas_id']]['status'] === 'DELETED', 'cancelar: cobrança removida no Asaas');
afirmar(cobranca_cancelar((int)$cob, 1) !== null, 'cancelar: cobrança paga não pode ser cancelada');
$cob4 = cobranca_criar(['clinica_id' => $cid, 'valor' => '90', 'vencimento' => date('Y-m-d', strtotime('+2 days'))], 1)[0];
afirmar(cobranca_receber_por_fora((int)$cob4, date('d/m/Y'), 1) === null && cobranca_por_id((int)$cob4)['status'] === 'RECEIVED_IN_CASH' && cobranca_por_id((int)$cob4)['nf_id'] === '', 'receber por fora: registrado no Asaas, sem nota automática');

// Pagamento recebido fora do Asaas: registra e emite a nota em nome da clínica
[$a2] = atendimento_criar(['clinica_id' => $cid, 'dentista_id' => $did, 'data_hora' => date('Y-m-d') . 'T11:00', 'paciente_ref' => 'R.T.', 'valor' => '385,00'], 1);
db()->prepare("UPDATE atendimentos SET status = 'realizado' WHERE id = ?")->execute([$a2]);
$nPay = count($estado()['payments']);
afirmar(cobranca_registrar_recebida(['clinica_id' => $cid, 'valor' => '385', 'pago_em' => date('Y-m-d', strtotime('+2 days'))], 1)[0] === null, 'recebido por fora: data futura recusada');
[$rf, $e, $avNf] = cobranca_registrar_recebida(['clinica_id' => $cid, 'atendimento_id' => $a2, 'valor' => '385,00', 'pago_em' => date('Y-m-d'), 'emitir_nf' => '1'], 1);
$crf = cobranca_por_id((int)$rf);
$inv = $estado()['invoices'][$crf['nf_id']] ?? [];
afirmar($rf && !$e && $avNf === null && $crf['asaas_id'] === null && $crf['status'] === 'RECEIVED_IN_CASH' && $crf['pago_em'] === date('Y-m-d'), 'recebido por fora: registrado sem cobrança no Asaas', [$e, $avNf]);
afirmar(count($estado()['payments']) === $nPay && ($inv['customer'] ?? '') === clinica_por_id((int)$cid)['asaas_cliente_id'] && !isset($inv['payment']) && (float)$inv['value'] === 385.0 && $crf['nf_status'] === 'AUTHORIZED', 'recebido por fora: nota emitida em nome do cliente, sem criar cobrança', $inv);
afirmar(atendimento_por_id((int)$a2)['status'] === 'pago', 'recebido por fora: atendimento passa a Pago');
afirmar(asaas_webhook(['id' => 'evt_rf', 'event' => 'INVOICE_AUTHORIZED', 'invoice' => ['id' => 'inv_outro', 'externalReference' => 'grscan-nf-' . $rf, 'status' => 'AUTHORIZED', 'number' => '000777']]) === 'nota:' . $rf, 'recebido por fora: webhook da nota achado pela referência');
[$cBeta] = clinica_salvar(['nome' => 'Clínica Beta', 'pessoa' => 'PF', 'documento' => '529.982.247-25'], null, 1);
[$rb, $eb] = cobranca_registrar_recebida(['clinica_id' => $cBeta, 'valor' => '100', 'pago_em' => date('Y-m-d'), 'emitir_nf' => '1'], 1);
afirmar(!$rb && str_contains(implode(' ', $eb), 'falta CEP, endereço, número'), 'nota: sem CEP e endereço no cadastro, avisa antes de chamar o Asaas', $eb);
[$rf2, $e2, $avNf2] = cobranca_registrar_recebida(['clinica_id' => $cid, 'valor' => '90', 'pago_em' => date('Y-m-d')], 1);
afirmar($rf2 && $avNf2 === null && cobranca_por_id((int)$rf2)['nf_id'] === '' && nf_emitir((int)$rf2, 1) === null && cobranca_por_id((int)$rf2)['nf_status'] === 'AUTHORIZED', 'recebido por fora: nota pode ser emitida depois');

// Clique duplo: a mesma cobrança em menos de 30 s não é criada nem enviada de novo
$nPay = count($estado()['payments']); $nEnv = count($envios());
[$d1, , $rep1] = cobranca_criar(['clinica_id' => $cid, 'valor' => '77,00', 'vencimento' => date('Y-m-d', strtotime('+3 days'))], 1);
[$d2, , $rep2] = cobranca_criar(['clinica_id' => $cid, 'valor' => '77,00', 'vencimento' => date('Y-m-d', strtotime('+3 days'))], 1);
afirmar($d1 && $d2 === $d1 && $rep1 === false && $rep2 === true && count($estado()['payments']) === $nPay + 1, 'clique duplo: segunda cobrança igual devolve a primeira, sem criar outra no Asaas');
[$w1] = cobranca_whatsapp((int)$d1, 'cobranca', 1); [$w2, $av2] = cobranca_whatsapp((int)$d1, 'cobranca', 1);
afirmar($w1 && !$w2 && str_contains((string)$av2, 'acabou de ser enviad') && count($envios()) === $nEnv + 2, 'clique duplo: a mesma mensagem não sai duas vezes em 30 s', [$av2, count($envios()) - $nEnv]);
db()->prepare("UPDATE cobrancas SET criado_em = '2026-01-01 00:00:00' WHERE id = ?")->execute([$d1]);
afirmar(cobranca_criar(['clinica_id' => $cid, 'valor' => '77,00', 'vencimento' => date('Y-m-d', strtotime('+3 days'))], 1)[0] !== $d1, 'clique duplo: depois de 30 s uma nova cobrança igual é permitida');

// Assinatura mensal de valor fixo
afirmar(assinatura_primeiro_vencimento(10, '2026-12-05') === '2026-12-10' && assinatura_primeiro_vencimento(10, '2026-12-13') === '2027-01-10', 'assinatura: primeiro vencimento no próximo dia escolhido');
clinica_salvar(['nome' => 'Clínica Alfa', 'razao_social' => 'Alfa Odontologia Ltda', 'documento' => '69.304.216/0001-47', 'telefone' => '21 3333-4444', 'email' => 'fin@alfa.test', 'cep' => '20040-002', 'endereco' => 'Avenida Rio Branco', 'numero' => '156', 'complemento' => 'Sala 1201', 'bairro' => 'Centro', 'cidade' => 'Rio de Janeiro', 'uf' => 'RJ', 'whatsapp_consentimento' => '1'], (int)$cid, 1);
$antes = count($envios());
[$sid, $e] = assinatura_criar(['clinica_id' => $cid, 'valor' => '1.500,00', 'dia' => '10', 'forma' => 'UNDEFINED'], 1);
$s = assinatura_por_id((int)$sid);
$sub = $estado()['subscriptions'][$s['asaas_id']] ?? [];
afirmar($sid && !$e && $s['status'] === 'ativa' && $sub['cycle'] === 'MONTHLY' && (float)$sub['value'] === 1500.0 && $sub['externalReference'] === 'grscan-ass-' . $sid, 'assinatura: criada mensal no Asaas com valor fixo', [$e, $sub]);
$mens = cobrancas_listar(['clinica' => $cid]);
$m1 = array_values(array_filter($mens, fn($x) => (int)$x['assinatura_id'] === (int)$sid));
afirmar(count($m1) === 1 && $m1[0]['valor_centavos'] === 150000 && str_contains($m1[0]['descricao'], 'Assinatura'), 'assinatura: primeira mensalidade aparece nas cobranças');
afirmar(clinica_por_id((int)$cid)['parceira'] == 1 && assinatura_criar(['clinica_id' => $cid, 'valor' => '100', 'dia' => '5'], 1)[0] === null, 'assinatura: uma ativa por clínica');
// Mensalidade nova chega pelo webhook → vai sozinha pelo WhatsApp com o Pix
$nova = ['id' => 'pay_mes2', 'subscription' => $s['asaas_id'], 'status' => 'PENDING', 'value' => 1500, 'billingType' => 'UNDEFINED', 'dueDate' => date('Y-m-d', strtotime('+40 days')), 'externalReference' => 'grscan-ass-' . $sid, 'invoiceUrl' => 'https://sandbox.asaas.com/i/pay_mes2'];
afirmar(str_starts_with(asaas_webhook(['id' => 'evt_5', 'event' => 'PAYMENT_CREATED', 'payment' => $nova]), 'mensalidade:'), 'assinatura: mensalidade nova registrada pelo webhook');
$ev = array_slice($envios(), $antes);
afirmar(count($ev) >= 1 && str_contains(json_encode($ev, JSON_UNESCAPED_UNICODE), 'R$ 1.500,00'), 'assinatura: mensalidade enviada sozinha no WhatsApp (clínica com aceite)', $ev);
afirmar(assinatura_alterar_valor((int)$sid, '1.800,00', 1) === null && assinatura_por_id((int)$sid)['valor_centavos'] === 180000 && (float)$estado()['subscriptions'][$s['asaas_id']]['value'] === 1800.0, 'assinatura: valor alterado no Asaas');
afirmar(assinatura_cancelar((int)$sid, 1) === null && assinatura_por_id((int)$sid)['status'] === 'cancelada' && !empty($estado()['subscriptions'][$s['asaas_id']]['deleted']), 'assinatura: cancelada no Asaas');

// Rotina e resumo
db()->prepare("UPDATE cobrancas SET atualizado_em = '2026-01-01 00:00:00', vencimento = ? WHERE id = ?")->execute([date('Y-m-d'), $cob4]);
afirmar(asaas_rotina(true)['asaas'] === 'ok' && asaas_rotina()['asaas'] === 'aguardando', 'rotina: roda e espera 30 minutos');
// Rotina não repete sozinha nota recusada (cada tentativa criaria outra nota com erro); repete a que nunca saiu
$cobNf = function ($nfStatus, $nfErro) use ($cid) {
    db()->prepare("INSERT INTO cobrancas (clinica_id, descricao, valor_centavos, forma, vencimento, status, pago_em, nf_status, nf_erro, criado_em, atualizado_em) VALUES (?, 'NF rotina', 1000, 'PIX', ?, 'RECEIVED', ?, ?, ?, ?, ?)")
        ->execute([$cid, date('Y-m-d'), date('Y-m-d'), $nfStatus, $nfErro, agora(), agora()]);
    return (int)db()->lastInsertId();
};
$nfRecusada = $cobNf('ERROR', 'GW000004 código de tributação municipal incorreto');
$nfNunca = $cobNf('', 'Complete o cadastro da clínica para emitir a nota: falta CEP.');
$nInv = count($estado()['invoices']);
asaas_rotina(true);
afirmar(cobranca_por_id($nfNunca)['nf_id'] !== '' && cobranca_por_id($nfRecusada)['nf_id'] === '' && count($estado()['invoices']) === $nInv + 1, 'rotina: refaz só a nota que nunca saiu, não a recusada');
// Nota fiscal em PDF (emitida fora do painel) enviada pelo WhatsApp
db()->prepare("INSERT INTO cobrancas (clinica_id, atendimento_id, descricao, valor_centavos, forma, vencimento, status, pago_em, criado_em, atualizado_em) VALUES (?, ?, 'Escaneamento PDF', 15000, 'PIX', ?, 'RECEIVED', ?, ?, ?)")
    ->execute([$cid, $a2, date('Y-m-d'), date('Y-m-d'), agora(), agora()]);
$cobPdf = (int)db()->lastInsertId();
$falsoTxt = tempnam(sys_get_temp_dir(), 'nf'); file_put_contents($falsoTxt, 'isto não é pdf');
afirmar(str_contains((string)nf_pdf_guardar($cobPdf, $falsoTxt), 'não é um PDF') && cobranca_por_id($cobPdf)['nf_arquivo'] === '', 'nota PDF: arquivo que não é PDF é recusado');
$pdf1 = tempnam(sys_get_temp_dir(), 'nf'); file_put_contents($pdf1, "%PDF-1.4\nnota um\n%%EOF");
afirmar(nf_pdf_guardar($cobPdf, $pdf1, '6') === null && nf_pdf_caminho(cobranca_por_id($cobPdf)) !== null && cobranca_por_id($cobPdf)['nf_numero'] === '6', 'nota PDF: guardada com o número');
$primeiro = nf_pdf_caminho(cobranca_por_id($cobPdf));
afirmar(!str_starts_with($primeiro, raiz_site()), 'nota PDF: fica fora do site público');
$pdf2 = tempnam(sys_get_temp_dir(), 'nf'); file_put_contents($pdf2, "%PDF-1.7\nnota dois\n%%EOF");
nf_pdf_guardar($cobPdf, $pdf2);
afirmar(!is_file($primeiro) && str_contains((string)file_get_contents(nf_pdf_caminho(cobranca_por_id($cobPdf))), 'nota dois') && cobranca_por_id($cobPdf)['nf_numero'] === '6', 'nota PDF: trocar apaga o anterior e mantém o número');
$dests = cobranca_destinos_nf(cobranca_por_id($cobPdf));
afirmar(($dests['dentista'][0] ?? '') === '5521977772222' && ($dests['clinica'][0] ?? '') === '552133334444', 'nota PDF: destinos dentista do caso e clínica', $dests);
$antesPdf = count($envios());
[$okPdf, $avPdf] = nf_pdf_enviar($cobPdf, 'dentista', 1);
$evPdf = array_slice($envios(), $antesPdf);
afirmar($okPdf && count($evPdf) === 1 && $evPdf[0]['mediatype'] === 'document' && $evPdf[0]['number'] === '5521977772222' && $evPdf[0]['fileName'] === 'nota-fiscal-6-gr-scan.pdf'
    && str_contains($evPdf[0]['caption'], 'nº 6') && str_contains($evPdf[0]['caption'], 'R$ 150,00') && cobranca_por_id($cobPdf)['nf_enviada_em'] !== '', 'nota PDF: vai como documento para o dentista, com a mensagem da nota', [$avPdf, $evPdf]);
sleep(1);
[$okCli] = nf_pdf_enviar($cobPdf, 'clinica', 1);
$evCli = array_slice($envios(), $antesPdf + 1);
afirmar($okCli && ($evCli[0]['number'] ?? '') === '552133334444', 'nota PDF: ou para a clínica');
$stN = db()->prepare("SELECT texto FROM portal_novidades WHERE clinica_id = ? ORDER BY id DESC"); $stN->execute([$cid]);
afirmar(str_contains(implode(' | ', $stN->fetchAll(PDO::FETCH_COLUMN)), 'Nota fiscal nº 6 disponível'), 'nota PDF: a clínica é avisada no portal');
$r = cobrancas_resumo();
afirmar($r['recebido_mes'] >= 38500 + 20000 + 9000 && $r['a_receber'] >= 10000, 'resumo: a receber e recebido no mês', $r);
afirmar(!str_contains($chamadas(), '$aact'), 'segurança: a chave nunca vai no corpo das chamadas');

proc_terminate($pa); proc_terminate($pe);
putenv('GRSCAN_ASAAS_URL');
