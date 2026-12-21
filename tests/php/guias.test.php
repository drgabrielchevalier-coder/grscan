<?php
/* Guias: campos novos (etapa 1b) */
require_once __DIR__ . '/../../app/guias.php';
db()->exec("INSERT INTO admins (email, nome, senha_hash, criado_em) VALUES ('t@t.test', 'Gabriel Teste', 'x', '2026-01-01')");

// Sistema → Guias
afirmar(guias_config()['empresa'] === 'GR SCAN' && str_contains(guias_config()['aviso_agendamento'], 'remarcar'), 'config: sem nada salvo usa os textos-padrão');
guias_config_salvar(['empresa' => 'GR Scan Digital', 'site' => 'https://grscan.implantstore.com.br', 'documento' => '12.345.678/0001-90', 'aviso_agendamento' => "Linha 1\r\nLinha 2", 'telefone' => ''], 1);
$c = guias_config();
afirmar($c['empresa'] === 'GR Scan Digital' && $c['site'] === 'grscan.implantstore.com.br' && $c['documento'] === '12.345.678/0001-90', 'config: salva os dados da empresa (site sem https://)', $c);
afirmar($c['aviso_agendamento'] === "Linha 1\nLinha 2" && $c['telefone'] === GUIA_EMPRESA_PADRAO['telefone'], 'config: aviso com quebra de linha; campo vazio volta ao padrão');
guias_config_salvar(['empresa' => 'GR SCAN'], 1);
afirmar((int)db()->query('SELECT COUNT(*) FROM guias_config')->fetchColumn() === 1, 'config: uma linha só');

// Laboratório com endereço em partes e contato
[$lid, $e] = laboratorio_salvar(['nome' => 'Lab Exemplo', 'telefone' => '21 3333-4444', 'cep' => '22640-102', 'endereco' => 'Av. das Américas', 'numero' => '3500',
    'complemento' => 'Bloco 2, Sala 310', 'bairro' => 'Barra da Tijuca', 'cidade' => 'Rio de Janeiro', 'uf' => 'rj', 'contato' => 'Ana (recepção)'], null, 1);
$l = laboratorio_por_id((int)$lid);
afirmar(!$e && $l['cep'] === '22640102' && $l['uf'] === 'RJ' && $l['contato'] === 'Ana (recepção)' && $l['numero'] === '3500', 'laboratório: endereço em partes e contato gravados', $e);
afirmar(endereco_linha($l) === 'Av. das Américas, 3500, Bloco 2, Sala 310 · Barra da Tijuca · Rio de Janeiro/RJ · CEP 22640-102', 'laboratório: endereço numa linha', endereco_linha($l));
afirmar(laboratorio_salvar(['nome' => 'X', 'cep' => '2264'], null, 1)[0] === null && laboratorio_salvar(['nome' => 'X', 'uf' => 'ZZ'], null, 1)[0] === null, 'laboratório: CEP e UF inválidos recusados');
[, $e] = laboratorio_salvar(['nome' => 'Lab Exemplo', 'telefone' => '21 3333-4444', 'cidade' => 'Niterói', 'uf' => 'RJ'], (int)$lid, 1);
afirmar(!$e && laboratorio_por_id((int)$lid)['cidade'] === 'Niterói' && laboratorio_por_id((int)$lid)['cep'] === '', 'laboratório: edição grava os campos novos');

// Descrição do valor
[$cid] = clinica_salvar(['nome' => 'Clínica Alfa', 'telefone' => '21 98888-1111'], null, 1);
[$atd] = atendimento_criar(['clinica_id' => $cid, 'data_hora' => '2026-12-22T14:30', 'paciente_ref' => 'M.S.', 'valor' => '480,00',
    'itens' => [['dente' => '15'], ['dente' => '16'], ['dente' => '36']]], 1);
$a = atendimento_por_id((int)$atd);
afirmar(atendimento_valor_descricao($a) === 'Escaneamento (3 elementos)', 'valor: descrição automática pelo nº de elementos', atendimento_valor_descricao($a));
[, $e] = atendimento_editar((int)$atd, ['clinica_id' => $cid, 'data_hora' => '2026-12-22T14:30', 'paciente_ref' => 'M.S.', 'valor' => '480,00', 'valor_descricao' => 'Escaneamento de 3 implantes + deslocamento'], 1);
afirmar(!$e && atendimento_valor_descricao(atendimento_por_id((int)$atd)) === 'Escaneamento de 3 implantes + deslocamento', 'valor: descrição digitada no caso prevalece', $e);

// ---------- Etapa 2: tabela, código de rastreio, agendamento e realizado ----------
putenv('GRSCAN_PDF_SEM_COMPRESSAO=1');
$c1 = guia_codigo(); $c2 = guia_codigo();
afirmar(preg_match('/^GR[2-9A-HJKMNP-Z]{10}$/', $c1) && $c1 !== $c2, 'código: GR + 10 caracteres sem letras confundíveis', $c1);
afirmar(guia_codigo_normalizar('https://grscan.implantstore.com.br/guia/?c=' . strtolower($c1)) === $c1 && guia_codigo_normalizar(' ' . $c1 . ' ') === $c1 && guia_codigo_normalizar('GR0000000000') === '', 'código: aceita o link lido do QR, minúsculas e espaços; recusa caracteres fora do alfabeto');
[$did] = dentista_salvar((int)$cid, ['nome' => 'Dr. Rafael Teixeira', 'cro' => '54321', 'telefone' => '21 97777-2222'], null, 1);
[$at2] = atendimento_criar(['clinica_id' => $cid, 'dentista_id' => $did, 'laboratorio_id' => $lid, 'data_hora' => '2026-12-22T14:30', 'paciente_ref' => 'M.S.C.', 'valor' => '480,00',
    'endereco' => 'Av. das Américas, 3500, Sala 310', 'obs' => 'Levar scan bodies de reserva.',
    'itens' => [['dente' => '15', 'marca_implante' => 'Neodent', 'conexao' => 'GM', 'scan_body' => 'Neodent GM Scan Body', 'tibase' => 'TiBase GM']]], 1);
$at2 = (int)$at2; $A = atendimento_por_id($at2);
afirmar(guia_tipo_permitido('agendamento', $A) && !guia_tipo_permitido('realizado', $A), 'regras: agendado gera comprovante de agendamento, ainda não o de escaneamento');
$f = guia_form_padrao('agendamento', $A);
afirmar($f['endereco'] === 'Av. das Américas, 3500, Sala 310' && $f['telefone_de'] === 'dentista' && $f['paciente'] === 'M.S.C.' && $f['valor'] === '480,00' && $f['valor_descricao'] === 'Escaneamento (1 elemento)' && str_contains($f['aviso'], 'Remarc') === false, 'formulário: vem preenchido com os dados do caso', $f);
[$g1, $e] = guia_gerar_do_caso('agendamento', $at2, $f, 1);
$G1 = guia_por_id((int)$g1);
afirmar($g1 && !$e && $G1['situacao'] === 'valida' && $G1['tipo'] === 'agendamento' && (int)$G1['atendimento_id'] === $at2 && (int)$G1['dentista_id'] === (int)$did, 'agendamento: guia gerada e ligada ao caso', $e);
$pdf = file_get_contents(guia_caminho($G1));
afirmar(str_starts_with($pdf, '%PDF-') && str_contains($pdf, $G1['codigo']) && str_contains($pdf, 'Ter' . "\xE7" . 'a, 22/12/2026') && str_contains($pdf, 'CRO 54321') && str_contains($pdf, 'R$ 480,00') && str_contains($pdf, 'Neodent GM'), 'agendamento: PDF com código, data por extenso, CRO, valor e itens');
afirmar(str_contains(guia_caminho($G1), '/guias/' . date('Y-m') . '/guia-' . guia_numero_fmt((int)$g1) . '-') && !str_contains(guia_caminho($G1), raiz_site()), 'agendamento: PDF guardado fora do site, na pasta das guias');
// mudar o caso não muda a guia
atendimento_editar($at2, ['clinica_id' => $cid, 'dentista_id' => $did, 'laboratorio_id' => $lid, 'data_hora' => '2026-12-23T09:00', 'paciente_ref' => 'X.Y.', 'valor' => '999,00'], 1);
afirmar(guia_por_id((int)$g1)['dados']['paciente'] === 'M.S.C.' && guia_por_id((int)$g1)['dados']['valor'] === 48000, 'cópia: editar o caso não muda a guia já gerada');
// formulário editado: sem paciente, sem valores, telefone digitado
$f2 = guia_form_padrao('agendamento', atendimento_por_id($at2));
unset($f2['mostrar_paciente'], $f2['mostrar_valores']); $f2['telefone_de'] = 'outro'; $f2['telefone_outro'] = '(21) 3000-0000'; $f2['obs'] = 'Portaria: avisar recepção.';
[$g2, $e] = guia_gerar_do_caso('agendamento', $at2, $f2, 1);
$G2 = guia_por_id((int)$g2); $pdf2 = file_get_contents(guia_caminho($G2));
afirmar($g2 && !str_contains($pdf2, 'X.Y.') && !str_contains($pdf2, 'R$') && str_contains($pdf2, '3000-0000') && str_contains($pdf2, 'Portaria'), 'formulário: sem paciente, sem valores, telefone e observação digitados', $e);
afirmar(guia_por_id((int)$g1)['situacao'] === 'substituida' && (int)guia_por_id((int)$g1)['substituida_por'] === (int)$g2, 'substituição: a guia nova substitui a anterior do mesmo tipo');
$f3 = $f2; $f3['telefone_outro'] = ''; $f3['data_hora'] = 'amanhã';
[$x, $e] = guia_gerar_do_caso('agendamento', $at2, $f3, 1);
afirmar(!$x && count($e) === 2, 'validação: data inválida e "outro" telefone vazio são recusados', $e);
afirmar(guia_gerar_do_caso('realizado', $at2, $f2, 1)[0] === null, 'regras: comprovante de escaneamento recusado antes de realizado');
// realizado
atendimento_mudar_status($at2, 'confirmado', 1); atendimento_mudar_status($at2, 'realizado', 1);
$fr = guia_form_padrao('realizado', atendimento_por_id($at2));
afirmar($fr['laboratorio'] === 'Lab Exemplo' && $fr['formatos'] === ['STL'] && $fr['cobranca'] === 'Ainda não cobrado' && $fr['realizado_em'] !== '', 'realizado: formulário com laboratório, formato e situação da cobrança', $fr);
$fr['formatos'] = ['STL', 'PLY', 'EXE'];
[$g3, $e] = guia_gerar_do_caso('realizado', $at2, $fr, 1);
$G3 = guia_por_id((int)$g3); $pdf3 = file_get_contents(guia_caminho($G3));
afirmar($g3 && $G3['dados']['formatos'] === ['STL', 'PLY'] && str_contains($pdf3, 'STL + PLY') && str_contains($pdf3, 'Recebi\\(emos\\)') && str_contains($pdf3, 'Lab Exemplo'), 'realizado: formatos só da lista, laboratório e linha de assinatura', $e);
afirmar(guia_por_id((int)$g2)['situacao'] === 'valida', 'substituição: o comprovante de escaneamento não substitui o de agendamento');
afirmar(guia_cancelar((int)$g3, 1) && guia_por_id((int)$g3)['situacao'] === 'cancelada' && !guia_cancelar((int)$g3, 1), 'cancelar: guia cancelada uma vez só');
afirmar(count(guias_do_caso($at2)) === 3 && guia_por_codigo(strtolower($G2['codigo']))['id'] === $G2['id'] && guia_por_codigo('GR2222222222') === null, 'leitura: guias do caso e busca pelo código');
afirmar(guia_nome_arquivo($G3) === 'comprovante-escaneamento-' . guia_numero_fmt((int)$g3) . '-gr-scan.pdf', 'arquivo: nome do PDF para baixar');
// Lixeira: caso apagado de vez leva as guias e os PDFs (LGPD)
require_once __DIR__ . '/../../app/lixeira.php';
$arqG2 = guia_caminho(guia_por_id((int)$g2));
[$exG] = lixeira_excluir('atendimento', $at2, 1);
afirmar(guia_por_id((int)$g2) !== null, 'lixeira: na lixeira as guias continuam (dá para restaurar)');
lixeira_apagar((int)$exG, 1);
afirmar(!guias_do_caso($at2) && guia_por_id((int)$g2) === null && !is_file($arqG2), 'lixeira: apagar de vez remove as guias e os PDFs');
putenv('GRSCAN_PDF_SEM_COMPRESSAO');

// ---------- Etapa 3: guia do motoboy ----------
putenv('GRSCAN_PDF_SEM_COMPRESSAO=1');
[$at3] = atendimento_criar(['clinica_id' => $cid, 'dentista_id' => $did, 'laboratorio_id' => $lid, 'data_hora' => '2026-12-22T14:30', 'paciente_ref' => 'P.Q.R.', 'valor' => '480,00'], 1);
$at3 = (int)$at3; $A3 = atendimento_por_id($at3);
$dest = guia_motoboy_destinos($A3);
afirmar(isset($dest['clinica'], $dest['laboratorio'], $dest['outro']) && str_contains($dest['clinica']['nome'], 'Dr. Rafael Teixeira') && str_starts_with($dest['laboratorio']['nome'], 'Lab Exemplo'), 'motoboy: destinos clínica (com o dentista), laboratório do caso e outro', $dest);
$fm = guia_motoboy_form_padrao($A3);
afirmar($fm['destino'] === 'clinica' && $fm['data'] === date('Y-m-d') && $fm['o_que'] === '', 'motoboy: formulário começa na clínica, hoje, texto vazio', $fm);
[$x, $e] = guia_gerar_do_caso('motoboy', $at3, ['destino' => 'clinica', 'nome' => '', 'endereco' => '', 'data' => date('Y-m-d', strtotime('-1 day')), 'periodo' => 'livre', 'uf' => 'XX', 'cep' => '123'], 1);
afirmar(!$x && count($e) === 8, 'motoboy: obrigatórios, data passada, horário, UF e CEP recusados', $e);
$lab = $dest['laboratorio'];
$pm = ['visita_tipo' => 'coleta', 'destino' => 'laboratorio', 'nome' => 'Lab Exemplo · Sr. Paulo', 'telefone' => '(21) 3333-4444', 'endereco' => 'Rua da Assembleia', 'numero' => '10',
    'complemento' => 'Sala 1201', 'bairro' => 'Centro', 'cidade' => 'Rio de Janeiro', 'uf' => 'rj', 'cep' => '20011000', 'data' => '2099-03-04', 'periodo' => 'T', 'horario' => '',
    'o_que' => "Coletar a moldagem de transferência e o modelo de estudo.\nEntregar no laboratório até 18h."];
[$gm, $e] = guia_gerar_do_caso('motoboy', $at3, $pm, 1);
$GM = guia_por_id((int)$gm); $pdfm = file_get_contents(guia_caminho($GM));
afirmar($gm && !$e && $GM['dados']['visita_tipo'] === 'Coleta' && $GM['dados']['visita'] === 'Quarta, 04/03/2099 · T (tarde)' && $GM['dados']['uf'] === 'RJ' && $GM['dados']['cep'] === '20011-000', 'motoboy: guia gerada com visita, período, UF e CEP formatados', $e);
afirmar(substr_count($pdfm, 'Via GR Scan') === 1 && substr_count($pdfm, 'Via do cliente') === 1 && substr_count($pdfm, $GM['codigo']) >= 2 && str_contains($pdfm, 'corte aqui') && str_contains($pdfm, 'Sala 1201') && str_contains($pdfm, 'O QUE COLETAR'), 'motoboy: PDF com as 2 vias, código nas duas, linha de corte e endereço');
afirmar(!str_contains($pdfm, 'P.Q.R.') && !str_contains($pdfm, 'R$') && !isset($GM['dados']['paciente']) && !isset($GM['dados']['valor']), 'motoboy: sem paciente e sem valores (LGPD)');
afirmar(preg_match_all('/\/Type \/Page\b/', $pdfm) === 1, 'motoboy: as 2 vias cabem numa folha só');
[$gm2] = guia_gerar_do_caso('motoboy', $at3, ['visita_tipo' => 'entrega', 'periodo' => 'livre', 'horario' => 'até 16h', 'o_que' => str_repeat('Componentes do implante; ', 40)] + $pm, 1);
$GM2 = guia_por_id((int)$gm2); $pdfm2 = file_get_contents(guia_caminho($GM2));
afirmar($gm2 && $GM2['dados']['visita'] === 'Quarta, 04/03/2099 · até 16h' && str_contains($pdfm2, 'O QUE ENTREGAR') && preg_match_all('/\/Type \/Page\b/', $pdfm2) === 1 && guia_por_id((int)$gm)['situacao'] === 'valida', 'motoboy: horário livre, texto longo cabe na meia folha, guias do motoboy não se substituem');
[$gm3] = guia_gerar_do_caso('motoboy', $at3, ['o_que' => implode("\n", array_map(fn($i) => "Item $i", range(1, 9)))] + $pm, 1);
$pdfm3 = file_get_contents(guia_caminho(guia_por_id((int)$gm3)));
afirmar(str_contains($pdfm3, '(Item 5 ...)') && !str_contains($pdfm3, 'Item 6') && preg_match_all('/\/Type \/Page\b/', $pdfm3) === 1, 'motoboy: mais de 5 linhas param na 5ª com reticências');
$st = 'cancelado'; db()->prepare('UPDATE atendimentos SET status = ? WHERE id = ?')->execute([$st, $at3]);
afirmar(guia_gerar_do_caso('motoboy', $at3, $pm, 1)[0] === null, 'motoboy: caso cancelado não gera guia');
putenv('GRSCAN_PDF_SEM_COMPRESSAO');

// ---------- Etapa 4: extrato do período ----------
putenv('GRSCAN_PDF_SEM_COMPRESSAO=1');
[$cx] = clinica_salvar(['nome' => 'Clínica Extrato', 'telefone' => '21 98888-2222', 'documento' => '11.222.333/0001-81'], null, 1); $cx = (int)$cx;
[$dA] = dentista_salvar($cx, ['nome' => 'Dra. Paula Moura', 'cro' => '111'], null, 1);
[$dB] = dentista_salvar($cx, ['nome' => 'Dr. Bruno Lima', 'cro' => '222'], null, 1);
$mk = function (string $quando, $den, string $valor, string $pac) use ($cx) {
    [$i, $e] = atendimento_criar(['clinica_id' => $cx, 'dentista_id' => $den, 'data_hora' => date('Y-m-d', strtotime('+2 days')) . 'T10:00', 'paciente_ref' => $pac, 'valor' => $valor, 'itens' => [['dente' => '11'], ['dente' => '21']]], 1);
    if (!$i) throw new RuntimeException(implode(' ', $e));
    db()->prepare('UPDATE atendimentos SET data_hora = ? WHERE id = ?')->execute([str_replace('T', ' ', $quando) . ':00', (int)$i]); return (int)$i; };
$x1 = $mk('2026-11-03T10:00', $dA, '250,00', 'A.L.'); $x2 = $mk('2026-11-10T10:00', $dB, '380,00', 'J.P.');
$x3 = $mk('2026-11-20T10:00', $dA, '650,00', 'C.F.'); $x4 = $mk('2026-12-02T10:00', $dA, '999,00', 'FORA');
db()->prepare("UPDATE atendimentos SET status = 'cancelado' WHERE id = ?")->execute([$x3]);
$cob = function (int $atd, int $v, string $venc, string $status, ?string $pago = null) use ($cx) {
    db()->prepare('INSERT INTO cobrancas (clinica_id, atendimento_id, descricao, valor_centavos, vencimento, status, pago_em, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$cx, $atd, '', $v, $venc, $status, $pago, agora(), agora()]); };
$futuro = date('Y-m-d', strtotime('+5 days')); $passado = date('Y-m-d', strtotime('-3 days'));
$cob($x1, 25000, '2026-11-05', 'RECEIVED', '2026-11-04 09:00:00');
$cob($x2, 38000, '2026-11-12', 'OVERDUE');
$cob($x1, 10000, '2026-11-15', 'DELETED');
$cob($x2, 5000, '2026-11-16', 'REFUNDED');
$cob($x4, 99900, '2026-12-10', 'PENDING');
$CX = clinica_por_id($cx);
[$dx, $e] = guia_dados_extrato($CX, ['de' => '2026-11-01', 'ate' => '2026-11-30', 'mostrar_pacientes' => '1', 'mostrar_cobrancas' => '1']);
afirmar(!$e && count($dx['atendimentos']) === 2 && $dx['atendimentos'][0]['caso'] === atendimento_por_id($x1)['numero'] && $dx['atendimentos'][1]['itens'] === '2 elementos' && $dx['atendimentos'][0]['paciente'] === 'A.L.', 'extrato: atendimentos do período sem os cancelados e sem os de fora', $dx['atendimentos'] ?? $e);
afirmar(count($dx['cobrancas']) === 3 && $dx['cobrancas'][0]['situacao'] === 'Paga' && $dx['cobrancas'][0]['pago_em'] === '04/11/2026' && $dx['cobrancas'][1]['situacao'] === 'Vencida' && str_starts_with($dx['cobrancas'][0]['descricao'], 'Escaneamento ATD-'), 'extrato: cobranças do período (sem as excluídas), situação e pago em', $dx['cobrancas']);
afirmar($dx['totais'] === ['servicos' => 63000, 'pago' => 25000, 'vencer' => 0, 'vencido' => 38000, 'saldo' => 38000], 'extrato: totais conferem (estornada fica fora)', $dx['totais']);
// a vencer x vencida pelo dia de hoje
$x5 = $mk(date('Y-m-d') . 'T08:00', $dB, '100,00', 'H.J.');
$cob((int)$x5, 10000, $futuro, 'PENDING'); $cob((int)$x5, 7000, $passado, 'PENDING');
[$dh] = guia_dados_extrato($CX, ['de' => $passado, 'ate' => $futuro, 'mostrar_cobrancas' => '1']);
afirmar($dh['totais']['vencer'] === 10000 && $dh['totais']['vencido'] === 7000 && $dh['totais']['saldo'] === 17000 && $dh['atendimentos'][0]['paciente'] === '', 'extrato: em aberto com vencimento passado conta como vencido; pacientes ocultos', $dh['totais']);
[$db_] = guia_dados_extrato($CX, ['de' => '2026-11-01', 'ate' => '2026-11-30', 'dentista' => (string)$dB, 'mostrar_cobrancas' => '1']);
afirmar(count($db_['atendimentos']) === 1 && $db_['atendimentos'][0]['dentista'] === 'Dr. Bruno Lima' && count($db_['cobrancas']) === 2 && $db_['totais']['vencido'] === 38000 && $db_['totais']['pago'] === 0 && $db_['dentista'] === 'Dr. Bruno Lima · CRO 222', 'extrato: filtro por dentista', $db_);
afirmar(count(guia_dados_extrato($CX, ['de' => '2026-11-30', 'ate' => '2026-11-01'])[1]) === 1 && count(guia_dados_extrato($CX, ['de' => '2025-01-01', 'ate' => '2026-11-01'])[1]) === 1
    && count(guia_dados_extrato($CX, ['de' => 'x', 'ate' => '2026-11-01'])[1]) === 1 && count(guia_dados_extrato($CX, ['de' => '2026-11-01', 'ate' => '2026-11-30', 'dentista' => (string)$did])[1]) === 1, 'extrato: período invertido, maior que 1 ano, data inválida e dentista de outra clínica recusados');
[$gx, $e] = guia_gerar_extrato($cx, ['de' => '2026-11-01', 'ate' => '2026-11-30', 'mostrar_pacientes' => '1', 'mostrar_cobrancas' => '1', 'obs' => 'Pagamento por Pix.'], 1);
$GX = guia_por_id((int)$gx); $pdfx = file_get_contents(guia_caminho($GX));
afirmar($gx && !$e && $GX['tipo'] === 'extrato' && $GX['atendimento_id'] === null && (int)$GX['clinica_id'] === $cx, 'extrato: guia gerada na clínica, sem caso', $e);
afirmar(str_contains($pdfx, '01/11/2026 a 30/11/2026') && str_contains($pdfx, 'A.L.') && str_contains($pdfx, 'R$ 630,00') && str_contains($pdfx, 'R$ 380,00') && str_contains($pdfx, 'Saldo em aberto') && str_contains($pdfx, '11.222.333/0001-81') && str_contains($pdfx, 'Pix'), 'extrato: PDF com período, paciente, totais, saldo, CNPJ e observação');
[$gx2] = guia_gerar_extrato($cx, ['de' => '2026-01-01', 'ate' => '2026-01-31'], 1);
$pdfx2 = file_get_contents(guia_caminho(guia_por_id((int)$gx2)));
afirmar($gx2 && str_contains($pdfx2, 'Nenhum movimento no per') && !str_contains($pdfx2, 'Saldo em aberto') && !str_contains($pdfx2, 'COBRAN'), 'extrato: período vazio gera "Nenhum movimento"; sem cobranças não mostra saldo');
afirmar(guia_por_id((int)$gx)['situacao'] === 'valida' && count(guias_da_clinica($cx, 'extrato')) === 2, 'extrato: extratos não se substituem');
// muitas linhas: quebra de página com cabeçalho repetido
for ($i = 0; $i < 45; $i++) $mk('2026-10-' . sprintf('%02d', 1 + $i % 28) . 'T09:00', $dA, '100,00', 'P.' . chr(65 + $i % 26) . '.');
[$gx3] = guia_gerar_extrato($cx, ['de' => '2026-10-01', 'ate' => '2026-10-31', 'mostrar_cobrancas' => '1'], 1);
$pdfx3 = file_get_contents(guia_caminho(guia_por_id((int)$gx3)));
afirmar(preg_match_all('/\/Type \/Page\b/', $pdfx3) >= 2 && substr_count($pdfx3, '(Dentista)') >= 2 && str_contains($pdfx3, 'R$ 4.500,00'), 'extrato: várias páginas, cabeçalho da tabela repetido e total');
putenv('GRSCAN_PDF_SEM_COMPRESSAO');

// ---------- Etapa 5: WhatsApp e portal ----------
putenv('GRSCAN_PDF_SEM_COMPRESSAO=1');
$evoG = sys_get_temp_dir() . '/evo-guias-' . getmypid();
@mkdir($evoG, 0700, true); array_map('unlink', glob("$evoG/*") ?: []);
$peG = proc_open([PHP_BINARY, '-S', '127.0.0.1:8187', __DIR__ . '/../evolution-falsa.php'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pG, null, ['FAKE_EVO_DIR' => $evoG]);
register_shutdown_function(function () use ($peG) { @proc_terminate($peG); });
usleep(400000);
$enviosG = fn() => is_file("$evoG/envios.log") ? array_map(fn($l) => json_decode($l, true), file("$evoG/envios.log", FILE_IGNORE_NEW_LINES)) : [];
[$at4] = atendimento_criar(['clinica_id' => $cid, 'dentista_id' => $did, 'data_hora' => date('Y-m-d', strtotime('+3 days')) . 'T09:00', 'paciente_ref' => 'L.M.', 'valor' => '300,00'], 1);
$at4 = (int)$at4;
[$ga4] = guia_gerar_do_caso('agendamento', $at4, guia_form_padrao('agendamento', atendimento_por_id($at4)), 1);
$GA4 = guia_por_id((int)$ga4);
$dg = guia_destinos($GA4);
afirmar(($dg['dentista'][0] ?? '') === '5521977772222' && ($dg['clinica'][0] ?? '') === '5521988881111' && $dg['dentista'][1] === 'Dr. Rafael Teixeira', 'envio: destinos dentista do caso e clínica', $dg);
afirmar(array_keys(guia_destinos(guia_por_id((int)$gx))) === ['clinica'], 'envio: extrato sem dentista vai para a clínica');
afirmar(str_contains((string)guia_enviar((int)$ga4, 'dentista', 1)[1], 'não conectado') && guia_por_id((int)$ga4)['enviada_em'] === null, 'envio: sem WhatsApp configurado avisa e não marca como enviada');
wa_salvar_servidor('http://127.0.0.1:8187', 'chave-teste', 1); wa_conectar(1);
file_put_contents("$evoG/estado", 'open'); wa_atualizar_status();
$antesG = count($enviosG());
[$okG, $avG] = guia_enviar((int)$ga4, 'dentista', 1);
$evG = array_slice($enviosG(), $antesG);
afirmar($okG && count($evG) === 1 && $evG[0]['number'] === '5521977772222' && $evG[0]['mediatype'] === 'document' && $evG[0]['fileName'] === guia_nome_arquivo($GA4)
    && str_contains($evG[0]['caption'], 'Dr. Rafael Teixeira') && str_contains($evG[0]['caption'], 'comprovante de agendamento nº ' . guia_numero_fmt((int)$ga4)) && str_contains($evG[0]['caption'], $GA4['codigo'])
    && str_contains($evG[0]['caption'], 'grscan.implantstore.com.br/guia/?c=' . $GA4['codigo']) && str_contains($evG[0]['caption'], 'caso ' . $GA4['atendimento_numero']), 'envio: PDF como documento para o dentista, com código e link de rastreio', [$avG, $evG]);
$GA4 = guia_por_id((int)$ga4);
afirmar($GA4['enviada_em'] !== null && $GA4['enviada_para'] === 'dentista', 'envio: grava quando e para quem');
$stN = db()->prepare("SELECT * FROM portal_novidades WHERE clinica_id = ? ORDER BY id DESC LIMIT 1"); $stN->execute([$cid]); $nov = $stN->fetch();
afirmar($nov && $nov['tipo'] === 'caso' && (int)$nov['atendimento_id'] === $at4 && (int)$nov['dentista_id'] === (int)$did && str_contains($nov['texto'], 'Comprovante de agendamento') && $nov['link'] === 'caso.php?id=' . $at4 . '#comprovantes', 'envio: vira novidade no portal, no caso', $nov);
$nNov = (int)db()->query('SELECT COUNT(*) FROM portal_novidades')->fetchColumn();
sleep(1);
[$okM] = guia_enviar((int)$gm, 'clinica', 1);
afirmar($okM && end($enviosG())['number'] === '5521988881111' && (int)db()->query('SELECT COUNT(*) FROM portal_novidades')->fetchColumn() === $nNov, 'envio: guia do motoboy vai pelo WhatsApp mas não vira novidade');
guia_cancelar((int)$gm2, 1);
afirmar(guia_enviar((int)$gm2, 'clinica', 1)[0] === false, 'envio: guia cancelada não é enviada');
// Portal: quem pode ver
$resp = ['clinica_id' => $cid, 'papel' => 'responsavel', 'dentista_id' => null];
$sec = ['clinica_id' => $cid, 'papel' => 'secretaria', 'dentista_id' => null];
[$dOutro] = dentista_salvar((int)$cid, ['nome' => 'Dra. Outra', 'cro' => '999'], null, 1);
$denOk = ['clinica_id' => $cid, 'papel' => 'dentista', 'dentista_id' => (int)$did];
$denOutro = ['clinica_id' => $cid, 'papel' => 'dentista', 'dentista_id' => (int)$dOutro];
$outraCli = ['clinica_id' => $cx, 'papel' => 'responsavel', 'dentista_id' => null];
afirmar(guia_portal_pode($GA4, $resp) && guia_portal_pode($GA4, $sec) && guia_portal_pode($GA4, $denOk), 'portal: comprovante para responsável, secretaria e o dentista do caso');
afirmar(!guia_portal_pode($GA4, $denOutro) && !guia_portal_pode($GA4, $outraCli), 'portal: dentista de outro caso e outra clínica não veem');
afirmar(!guia_portal_pode(guia_por_id((int)$gm), $resp), 'portal: guia do motoboy nunca');
afirmar(!guia_portal_pode(guia_por_id((int)$gm2), $resp), 'portal: guia cancelada não aparece');
$GX = guia_por_id((int)$gx); $respX = ['clinica_id' => $cx, 'papel' => 'responsavel', 'dentista_id' => null];
afirmar(!guia_portal_pode($GX, $respX) && !guias_portal_extratos($respX), 'portal: extrato só aparece depois de enviado');
guia_enviar((int)$gx, 'clinica', 1);
$GX = guia_por_id((int)$gx);
afirmar(guia_portal_pode($GX, $respX) && count(guias_portal_extratos($respX)) === 1 && !guia_portal_pode($GX, ['clinica_id' => $cx, 'papel' => 'dentista', 'dentista_id' => (int)$dA]) && !guia_portal_pode($GX, $resp), 'portal: extrato enviado para responsável e secretaria, não para dentista nem outra clínica');
$stN->execute([$cx]); $novX = $stN->fetch();
afirmar($novX['tipo'] === 'financeiro' && $novX['link'] === 'financeiro.php#extratos' && str_contains($novX['texto'], '01/11/2026 a 30/11/2026'), 'portal: novidade do extrato no financeiro', $novX);
afirmar(array_column(guias_portal_do_caso($at4, $resp), 'id') === [(int)$ga4] && !guias_portal_do_caso($at4, $denOutro), 'portal: lista de comprovantes do caso');
afirmar(isset(WA_GATILHOS['guia']) && str_contains(wa_modelos_padrao()['guia'], '{codigo}'), 'whatsapp: modelo "guia" editável em Modelos');
proc_terminate($peG);
putenv('GRSCAN_PDF_SEM_COMPRESSAO');

// ---------- Etapa 6: rastreio ----------
afirmar(guia_painel_url($GA4) === 'atendimentos.php?id=' . $at4 . '&guia=' . (int)$ga4 . '#guias' && guia_painel_url($GX) === 'clinicas.php?id=' . $cx . '&guia=' . (int)$gx . '#extrato', 'rastreio: caminho no painel (caso ou extrato na clínica)');
afirmar((int)guia_por_codigo(guia_codigo_normalizar(GUIA_URL_RASTREIO . strtolower($GA4['codigo'])))['id'] === (int)$ga4 && guia_por_codigo(guia_codigo_normalizar('GR' . str_repeat('2', 10))) === null, 'rastreio: acha pelo link lido do QR; código inexistente não acha');
