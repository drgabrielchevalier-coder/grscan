<?php
/* Segurança: registro de falhas de login, bloqueio por IP e limite de pedidos de envio */
require_once __DIR__ . '/../../app/auth.php';
putenv('GRSCAN_SEM_LIMITE=1');   // sem a espera de 1 s por erro
putenv('GRSCAN_TESTE_LIMITE=1'); // mas com o limite por IP ligado
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

afirmar(!login_bloqueado(), 'bloqueio: IP sem erros entra normalmente');
for ($i = 0; $i < LOGIN_FALHAS_MAX - 1; $i++) login_falhou('painel', 'fulano@clinica.com.br');
afirmar(!login_bloqueado(), 'bloqueio: 9 erros ainda não bloqueiam');
$reg = db()->query("SELECT * FROM auditoria WHERE acao = 'login_falhou' ORDER BY id DESC LIMIT 1")->fetch();
afirmar($reg && $reg['ip'] === '203.0.113.7' && str_contains($reg['detalhe_json'], 'fu***@clinica.com.br') && !str_contains($reg['detalhe_json'], 'fulano'), 'registro: falha guardada com IP e login mascarado', $reg);
login_falhou('portal', '21 98888-1111');
afirmar(login_bloqueado(), 'bloqueio: 10 erros em 15 min bloqueiam o IP');
afirmar(str_contains(db()->query("SELECT detalhe_json FROM auditoria WHERE acao = 'login_falhou' ORDER BY id DESC LIMIT 1")->fetchColumn(), '***1111'), 'registro: celular mascarado (só os 4 últimos dígitos)');
$_SERVER['REMOTE_ADDR'] = '198.51.100.20';
afirmar(!login_bloqueado(), 'bloqueio: outro IP não é afetado');
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
db()->prepare("UPDATE auditoria SET criado_em = ? WHERE acao = 'login_falhou'")->execute([date('Y-m-d H:i:s', time() - 16 * 60)]);
afirmar(!login_bloqueado(), 'bloqueio: libera depois de 15 minutos');
$f = login_falhas_recentes();
afirmar(count($f) === 1 && (int)$f[0]['n'] === 10 && $f[0]['ip'] === '203.0.113.7', 'painel: resumo das falhas das últimas 24 h por IP', $f);

for ($i = 0; $i < 5; $i++) afirmar(pedido_envio_permitido('portal_senha_pedida'), 'pedidos: envio ' . ($i + 1) . ' de 5 permitido');
afirmar(!pedido_envio_permitido('portal_senha_pedida'), 'pedidos: o 6º pedido na mesma hora é recusado');
afirmar(pedido_envio_permitido('recuperacao_pedida'), 'pedidos: limites separados por tipo');

afirmar(RECUPERACAO_MIN === 15, 'recuperação do painel: link vale 15 minutos');
putenv('GRSCAN_TESTE_LIMITE'); putenv('GRSCAN_SEM_LIMITE');
