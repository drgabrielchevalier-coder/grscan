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
