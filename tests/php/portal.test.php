<?php
/* Portal das clínicas (B4, etapa 1): pessoas, convite, senha, código, papéis e isolamento entre clínicas */
require_once __DIR__ . '/../../app/clinicas.php';
require_once __DIR__ . '/../../app/portal.php';
putenv('GRSCAN_SEM_LIMITE=1');
db()->exec("INSERT INTO admins (email, nome, senha_hash, criado_em) VALUES ('t@t.test', 'Teste', 'x', '2026-01-01')");
[$cA] = clinica_salvar(['nome' => 'Clínica A', 'documento' => '69.304.216/0001-47', 'regiao' => 'niteroi'], null, 1);
[$cB] = clinica_salvar(['nome' => 'Clínica B', 'regiao' => 'niteroi'], null, 1);
[$dA] = dentista_salvar((int)$cA, ['nome' => 'Dra. Ana'], null, 1);
[$dB] = dentista_salvar((int)$cB, ['nome' => 'Dr. Beto'], null, 1);
$msgs = function (): array {
    $f = pasta_dados() . '/portal-mensagens-teste.txt';
    return is_file($f) ? array_map(fn($l) => json_decode($l, true), file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
};

afirmar(portal_celular('(21) 99999-1234') === '5521999991234' && portal_celular('123') === '', 'portal: celular normalizado para 55DDD');

// Cadastro
[$r, $e] = portal_usuario_salvar((int)$cA, ['nome' => 'Mariana', 'email' => 'Mariana@A.test', 'celular' => '(21) 99999-1234', 'papel' => 'responsavel']);
afirmar($r && !$e, 'portal: responsável cadastrada', $e);
[$x, $e] = portal_usuario_salvar((int)$cB, ['nome' => 'Outra', 'email' => 'mariana@a.test', 'papel' => 'secretaria']);
afirmar(!$x && str_contains(implode(' ', $e), 'e-mail já tem acesso'), 'portal: e-mail repetido é recusado (mesmo em outra clínica)', $e);
[$x, $e] = portal_usuario_salvar((int)$cA, ['nome' => 'Sem contato', 'papel' => 'secretaria']);
afirmar(!$x && str_contains(implode(' ', $e), 'e-mail ou o celular'), 'portal: precisa de e-mail ou celular');
[$x, $e] = portal_usuario_salvar((int)$cA, ['nome' => 'Dr. Errado', 'email' => 'beto@a.test', 'papel' => 'dentista', 'dentista_id' => $dB]);
afirmar(!$x && str_contains(implode(' ', $e), 'dentista da clínica'), 'portal: dentista de outra clínica é recusado');
[$x, $e] = portal_usuario_salvar((int)$cA, ['nome' => 'X', 'email' => 'x@a.test', 'papel' => 'chefe']);
afirmar(!$x, 'portal: papel inventado é recusado');
[$dent] = portal_usuario_salvar((int)$cA, ['nome' => 'Dra. Ana', 'celular' => '21988887777', 'papel' => 'dentista', 'dentista_id' => $dA]);
[$sec] = portal_usuario_salvar((int)$cA, ['nome' => 'Júlia', 'email' => 'julia@a.test', 'papel' => 'secretaria', 'dentista_id' => $dA]);
afirmar(portal_usuario_por_id((int)$sec)['dentista_id'] === null, 'portal: dentista só fica ligado no papel Dentista');
[$bResp] = portal_usuario_salvar((int)$cB, ['nome' => 'Bruno', 'email' => 'bruno@b.test', 'papel' => 'responsavel']);

// Convite → senha
$u = portal_usuario_por_id((int)$r);
afirmar(portal_situacao($u)[0] === 'convidada', 'portal: sem senha nem acesso = convite enviado');
$canais = portal_convidar_enviar($u, 'A GR Scan');
afirmar($canais === ['WhatsApp', 'e-mail'], 'portal: convite sai por WhatsApp e e-mail', $canais);
$ult = $msgs();
preg_match('/convite\.php\?t=([0-9a-f]{64})/', end($ult)['texto'], $m);
afirmar(!empty($m[1]) && str_contains(end($ult)['texto'], 'Clínica A'), 'portal: convite traz o link e o nome da clínica');
$token = $m[1];
afirmar(portal_link_validar($token) !== null && portal_link_validar(str_repeat('a', 64)) === null && portal_link_validar('x') === null, 'portal: só o link certo vale');
[$x, $e] = portal_link_concluir($token, 'curta1', 'curta1');
afirmar(!$x && str_contains($e, '8 caracteres'), 'portal: senha curta é recusada');
[$x, $e] = portal_link_concluir($token, 'somenteletras', 'somenteletras');
afirmar(!$x && str_contains($e, 'letras e números'), 'portal: senha só com letras é recusada');
[$x, $e] = portal_link_concluir($token, 'senhaboa123', 'senhaboa124');
afirmar(!$x && str_contains($e, 'não são iguais'), 'portal: confirmação diferente é recusada');
[$u, $e] = portal_link_concluir($token, 'senhaboa123', 'senhaboa123');
afirmar($u && !$e && password_verify('senhaboa123', $u['senha_hash']), 'portal: senha criada pelo convite');
afirmar(portal_link_validar($token) === null, 'portal: o link do convite só vale uma vez');
afirmar(portal_situacao($u)[0] === 'ativa', 'portal: com senha = ativa');

// Entrar com senha
afirmar(portal_entrar_senha('MARIANA@a.test', 'senhaboa123') !== null, 'portal: entra com e-mail (sem diferenciar maiúsculas) e senha');
afirmar(portal_entrar_senha('mariana@a.test', 'errada123') === null, 'portal: senha errada não entra');
afirmar(portal_entrar_senha('5521999991234', 'senhaboa123') === null, 'portal: senha só com e-mail (celular usa código)');

// Código de 6 números
$canal = portal_codigo_pedir('(21) 98888-7777');
$ult = $msgs(); preg_match('/(\d{6})/', end($ult)['texto'], $m);
afirmar($canal === 'WhatsApp' && end($ult)['canal'] === 'whatsapp' && !empty($m[1]), 'portal: código pelo celular vai no WhatsApp');
afirmar(portal_codigo_conferir('21988887777', $m[1] === '000000' ? '111111' : '000000') === null, 'portal: código errado não entra');
$ok = portal_codigo_conferir('21988887777', $m[1]);
afirmar($ok && (int)$ok['id'] === (int)$dent, 'portal: código certo entra');
afirmar(portal_codigo_conferir('21988887777', $m[1]) === null, 'portal: código só vale uma vez');
portal_codigo_pedir('julia@a.test');
$ult = $msgs(); preg_match('/(\d{6})/', end($ult)['texto'], $m);
afirmar(end($ult)['canal'] === 'email', 'portal: código pelo e-mail vai no e-mail');
for ($i = 0; $i < PORTAL_CODIGO_TENTATIVAS; $i++) portal_codigo_conferir('julia@a.test', $m[1] === '000000' ? '111111' : '000000');
afirmar(portal_codigo_conferir('julia@a.test', $m[1]) === null, 'portal: depois de 5 erros o código para de valer');
afirmar(portal_codigo_pedir('ninguem@x.test') === 'e-mail', 'portal: pedir código de quem não existe responde igual');

// Esqueci a senha
$antes = count($msgs());
portal_senha_pedir('mariana@a.test');
$ult = $msgs(); preg_match('/t=([0-9a-f]{64})/', end($ult)['texto'], $m);
afirmar(count($ult) === $antes + 1 && end($ult)['canal'] === 'email' && !empty($m[1]), 'portal: link de nova senha por e-mail');
[$u] = portal_link_concluir($m[1], 'novasenha456', 'novasenha456');
afirmar($u && portal_entrar_senha('mariana@a.test', 'novasenha456') && !portal_entrar_senha('mariana@a.test', 'senhaboa123'), 'portal: nova senha vale e a antiga não');
$antes = count($msgs()); portal_senha_pedir('ninguem@x.test');
afirmar(count($msgs()) === $antes, 'portal: esqueci a senha de quem não existe não envia nada');

// Bloquear, remover, clínica inativa
portal_bloquear((int)$sec, true);
afirmar(portal_achar('julia@a.test') === null && portal_situacao(portal_usuario_por_id((int)$sec))[0] === 'bloqueada', 'portal: bloqueada não entra');
portal_bloquear((int)$sec, false);
afirmar(portal_achar('julia@a.test') !== null, 'portal: liberada volta a entrar');
afirmar(portal_responsaveis_ativos((int)$cA) === 1 && portal_responsaveis_ativos((int)$cA, (int)$r) === 0, 'portal: conta responsáveis ativos');
clinica_ativar((int)$cB, false, 1);
afirmar(portal_achar('bruno@b.test') === null, 'portal: clínica inativa não entra');
clinica_ativar((int)$cB, true, 1);
portal_remover((int)$bResp);
afirmar(portal_achar('bruno@b.test') === null && count(portal_usuarios_da_clinica((int)$cB)) === 0, 'portal: removida some da equipe e não entra');
afirmar(portal_usuario_da_clinica((int)$cB, (int)$sec) === null && portal_usuario_da_clinica((int)$cA, (int)$sec) !== null, 'portal: pessoa só é achada na própria clínica');
[$x] = portal_usuario_salvar((int)$cB, ['nome' => 'Bruno de volta', 'email' => 'bruno@b.test', 'papel' => 'responsavel']);
afirmar($x, 'portal: e-mail de pessoa removida pode ser usado de novo');

// Resumo: dentista só vê os dele; clínica B não vê os da A
$ag = function ($cid, $did, $num, $st, $dias) {
    db()->prepare('INSERT INTO atendimentos (numero, clinica_id, dentista_id, paciente_ref, data_hora, status, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$num, $cid, $did, 'J.P.', date('Y-m-d H:i:s', strtotime("$dias days")), $st, agora(), agora()]);
};
$ag($cA, $dA, 'A-1', 'agendado', 2); $ag($cA, null, 'A-2', 'confirmado', 5); $ag($cA, $dA, 'A-3', 'arquivos_enviados', -3); $ag($cB, $dB, 'B-1', 'agendado', 1);
db()->exec("INSERT INTO cobrancas (clinica_id, valor_centavos, vencimento, status, criado_em, atualizado_em) VALUES ($cA, 78000, '" . date('Y-m-d', strtotime('+4 days')) . "', 'PENDING', '" . agora() . "', '" . agora() . "')");
$rs = portal_resumo((int)$cA, null);
afirmar($rs['andamento'] === 2 && $rs['aguardando'] === 2 && $rs['arquivos'] === 1 && count($rs['recentes']) === 3 && $rs['prox']['numero'] === 'A-1', 'portal: resumo da clínica toda', $rs);
afirmar((int)$rs['aberto']['total'] === 78000 && (int)$rs['aberto']['n'] === 1, 'portal: valor em aberto da clínica');
$rd = portal_resumo((int)$cA, (int)$dA);
afirmar($rd['andamento'] === 1 && count($rd['recentes']) === 2 && (int)$rd['aberto']['total'] === 0, 'portal: dentista vê só os casos dele e não vê o financeiro');
$rb = portal_resumo((int)$cB, null);
afirmar(count($rb['recentes']) === 1 && $rb['recentes'][0]['numero'] === 'B-1', 'portal: clínica B não vê os casos da A');
afirmar(count(portal_usuarios_todos('Clínica A')) === 3, 'portal: busca do painel por clínica');

// ---------- Etapa 2: casos, arquivos e novidades ----------
$aId = fn($n) => (int)db()->query("SELECT id FROM atendimentos WHERE numero = '$n'")->fetchColumn();
[$lista, $tot] = portal_casos((int)$cA, null, []);
afirmar($tot === 3 && count($lista) === 3, 'casos: clínica vê todos os casos dela');
[, $tot] = portal_casos((int)$cA, (int)$dA, []);
afirmar($tot === 2, 'casos: dentista vê só os dele');
[, $tot] = portal_casos((int)$cA, null, ['filtro' => 'arquivos']);
afirmar($tot === 1, 'casos: filtro arquivos prontos');
[, $tot] = portal_casos((int)$cA, null, ['busca' => 'A-2']);
afirmar($tot === 1, 'casos: busca pelo número');
[, $tot] = portal_casos((int)$cA, null, ['dentista' => $dA]);
afirmar($tot === 2, 'casos: filtro por dentista');
afirmar(portal_caso($aId('B-1'), (int)$cA, null) === null, 'caso: de outra clínica não abre');
afirmar(portal_caso($aId('A-2'), (int)$cA, (int)$dA) === null && portal_caso($aId('A-2'), (int)$cA, null) !== null, 'caso: dentista não abre caso de outro dentista');
// arquivo
@mkdir(pasta_arquivos() . '/t', 0700, true);
file_put_contents(pasta_arquivos() . '/t/sup.stl', 'solid x');
db()->prepare('INSERT INTO arquivos (atendimento_id, nome, caminho, tamanho, sha256, criado_em, apagar_em) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute([$aId('A-3'), 'sup.stl', 't/sup.stl', 7, 'x', agora(), data_mais_dias(90)]);
$arq = (int)db()->lastInsertId();
afirmar(portal_arquivo($arq, (int)$cA, (int)$dA) !== null && portal_arquivo($arq, (int)$cB, null) === null, 'baixar: arquivo só para a clínica (e o dentista) do caso');
$caso = portal_caso($aId('A-3'), (int)$cA, null);
[$msg] = portal_link_laboratorio($caso, portal_usuario_por_id((int)$r));
preg_match('~/arquivos/\?t=([A-Za-z0-9_-]{43})~', (string)$msg, $m);
afirmar(!empty($m[1]) && link_validar($m[1])[0] !== null, 'laboratório: link de download válido na mensagem', $msg);
[$x, $e] = portal_link_laboratorio(portal_caso($aId('A-1'), (int)$cA, null), portal_usuario_por_id((int)$r));
afirmar($x === null && str_contains($e, 'não tem arquivos'), 'laboratório: caso sem arquivos avisa');
// novidades
atendimento_mudar_status($aId('A-1'), 'confirmado', 1);
$uResp = portal_usuario_por_id((int)$r); $uDent = portal_usuario_por_id((int)$dent);
$nv = portal_novidades($uResp);
afirmar($nv && str_contains($nv[0]['texto'], 'A-1 confirmado') && $nv[0]['link'] === 'caso.php?id=' . $aId('A-1'), 'novidades: confirmar o caso avisa a clínica');
afirmar(portal_novidades($uDent) && portal_novidades($uDent)[0]['texto'] === $nv[0]['texto'], 'novidades: o dentista do caso também vê');
portal_novidade((int)$cA, 'financeiro', 'Nova cobrança de teste');
afirmar(portal_novidades($uResp)[0]['texto'] === 'Nova cobrança de teste' && portal_novidades($uDent)[0]['texto'] !== 'Nova cobrança de teste', 'novidades: dentista não vê as financeiras');
afirmar(portal_novidades_novas($uResp) === 2, 'sininho: conta as novas');
portal_novidades_vistas($uResp); sleep(1);
afirmar(portal_novidades_novas(portal_usuario_por_id((int)$r)) === 0, 'sininho: zera depois de abrir');
atendimento_mudar_status($aId('B-1'), 'confirmado', 1);
afirmar(portal_novidades_novas(portal_usuario_por_id((int)$r)) === 0, 'novidades: caso de outra clínica não aparece');
