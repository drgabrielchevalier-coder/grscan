<?php
require_once __DIR__ . '/../../app/consulta.php';
// BrasilAPI e ViaCEP falsos
$pc = proc_open([PHP_BINARY, '-S', '127.0.0.1:8197', __DIR__ . '/../consulta-falsa.php'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $p1);
register_shutdown_function(function () use ($pc) { @proc_terminate($pc); });
putenv('GRSCAN_BRASILAPI_URL=http://127.0.0.1:8197/api'); putenv('GRSCAN_VIACEP_URL=http://127.0.0.1:8197/ws');
usleep(400000);

[$d, $e] = cep_buscar('25065-080');
afirmar(!$e && $d['cidade'] === 'Duque de Caxias' && $d['uf'] === 'RJ' && $d['bairro'] === 'Vila São Luís' && str_starts_with($d['endereco'], 'Rua Vereador') && $d['fonte'] === 'BrasilAPI', 'CEP: endereço pela BrasilAPI', [$d, $e]);
[$d, $e] = cep_buscar('01001-000');
afirmar(!$e && $d['cidade'] === 'São Paulo' && $d['endereco'] === 'Praça da Sé' && $d['fonte'] === 'ViaCEP', 'CEP: ViaCEP de reserva quando a BrasilAPI falha', [$d, $e]);
afirmar(cep_buscar('99999-999')[1] === 'CEP não encontrado. Confira os números.', 'CEP: inexistente avisa');
afirmar(str_contains((string)cep_buscar('2506508')[1], '8 dígitos'), 'CEP: menos de 8 dígitos recusado sem consultar');
[$d, $e] = cnpj_buscar('69.304.216/0001-47');
afirmar(!$e && $d['razao_social'] === 'ALFA ODONTOLOGIA LTDA' && $d['situacao'] === 'ATIVA' && $d['cep'] === '20040002' && $d['endereco'] === 'Avenida Rio Branco' && $d['numero'] === '156' && $d['cidade'] === 'Rio De Janeiro' && $d['email'] === 'fin@alfa.test', 'CNPJ: razão social e endereço da Receita', $d);
afirmar(str_contains((string)cnpj_buscar('11.111.111/1111-11')[1], 'inválido'), 'CNPJ: dígitos errados recusados sem consultar');
afirmar(str_contains((string)cnpj_buscar('11.222.333/0001-81')[1], 'não encontrado'), 'CNPJ: inexistente avisa');
putenv('GRSCAN_BRASILAPI_URL=http://127.0.0.1:1/api'); putenv('GRSCAN_VIACEP_URL=http://127.0.0.1:1/ws');
afirmar(str_contains((string)cep_buscar('25065080')[1], 'à mão'), 'CEP: fora do ar pede para preencher à mão');
putenv('GRSCAN_BRASILAPI_URL'); putenv('GRSCAN_VIACEP_URL');

// Cadastro: pessoa física/jurídica e CEP
[$c, $e] = clinica_validar(['nome' => 'X', 'pessoa' => 'PJ', 'documento' => '529.982.247-25']);
afirmar($e && str_contains(implode(' ', $e), 'Pessoa jurídica usa CNPJ'), 'cadastro: CPF com pessoa jurídica é recusado', $e);
[$c, $e] = clinica_validar(['nome' => 'X', 'pessoa' => 'PF', 'documento' => '529.982.247-25', 'cep' => '25065-080', 'uf' => 'rj']);
afirmar(!$e && $c['pessoa'] === 'PF' && $c['cep'] === '25065080' && $c['uf'] === 'RJ' && $c['nf_tomador'] === 'cpf', 'cadastro: pessoa física com CPF e CEP', $e);
afirmar(clinica_validar(['nome' => 'X', 'documento' => '529.982.247-25'])[0]['pessoa'] === 'PF', 'cadastro: sem escolha, a pessoa vem do documento (orçamento convertido)');
afirmar(str_contains(implode(' ', clinica_validar(['nome' => 'X', 'cep' => '2506'])[1]), 'CEP inválido'), 'cadastro: CEP incompleto recusado');
afirmar(clinica_pendencias_nf(['pessoa' => 'PJ', 'documento' => '69304216000147', 'cep' => '', 'endereco' => 'Rua A', 'numero' => '']) === ['CEP', 'número'], 'nota: lista o que falta no cadastro');
proc_terminate($pc);

// Esqueci minha senha
db()->exec("INSERT INTO admins (email, nome, senha_hash, totp_segredo, totp_ativo, criado_em) VALUES ('rec@t.test', 'Rec', '" . senha_gerar_hash('senha-antiga-123456') . "', 'JBSWY3DPEHPK3PXP', 0, '2026-01-01')");
@unlink(pasta_dados() . '/ultimo-email-teste.txt');
$_SERVER['HTTP_HOST'] = 'site-falso.example';
senha_recuperacao_pedir('rec@t.test', '1.2.3.4');
$mail = (string)@file_get_contents(pasta_dados() . '/ultimo-email-teste.txt');
preg_match('~https://grscan\.implantstore\.com\.br/admin/recuperar\.php\?t=([0-9a-f]{64})~', $mail, $m);
afirmar(!empty($m[1]), 'senha: link sempre no domínio do site, nunca no Host de quem pediu', $mail);
$tok = $m[1] ?? '';
afirmar(!str_contains(json_enc(db()->query('SELECT * FROM senha_recuperacao')->fetchAll()), $tok), 'senha: só o hash do código fica no banco');
afirmar(senha_recuperacao_concluir($tok, 'curta', 'curta', '', '1.2.3.4') !== null, 'senha: senha curta recusada');
afirmar(senha_recuperacao_concluir($tok, 'senha-nova-123456', 'outra-coisa-123456', '', '1.2.3.4') === 'As duas senhas não são iguais.', 'senha: confirmação diferente recusada');
afirmar(senha_recuperacao_concluir($tok, 'senha-nova-123456', 'senha-nova-123456', '', '1.2.3.4') === null, 'senha: nova senha salva pelo link');
$hash = db()->query("SELECT senha_hash FROM admins WHERE email = 'rec@t.test'")->fetchColumn();
afirmar(password_verify('senha-nova-123456', $hash) && senha_recuperacao_validar($tok) === null, 'senha: vale a nova e o link não serve mais');
db()->exec("UPDATE senha_recuperacao SET usado_em = NULL, expira_em = " . (time() - 1));
afirmar(senha_recuperacao_validar($tok) === null, 'senha: link vencido não vale');
senha_recuperacao_pedir('naoexiste@t.test', '1.2.3.4');
afirmar((int)db()->query("SELECT COUNT(*) FROM senha_recuperacao")->fetchColumn() === 1, 'senha: e-mail desconhecido não cria link');
unset($_SERVER['HTTP_HOST']);
