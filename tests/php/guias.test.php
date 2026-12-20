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
