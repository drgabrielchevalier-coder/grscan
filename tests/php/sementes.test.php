<?php
require_once __DIR__ . '/../../app/lixeira.php';
// Banco novo com as sementes ligadas
putenv('GRSCAN_SEM_SEMENTES');
limpar_dados();
$labs = laboratorios_listar(null);
afirmar(count($labs) === 3, 'sementes: 3 laboratórios do myiTero cadastrados', count($labs));
$dias = array_values(array_filter($labs, fn($l) => $l['email'] === 'diassmiledigital.lab@gmail.com'))[0] ?? null;
afirmar($dias && $dias['telefone'] === '5521964376260' && strpos($dias['endereco'], 'Conde de Porto Alegre, 477') !== false, 'sementes: telefone e endereço gravados');
db()->exec("INSERT INTO admins (email, nome, senha_hash, criado_em) VALUES ('t@t.test', 'Teste', 'x', '2026-01-01')");
[$ex] = lixeira_excluir('laboratorio', (int)$dias['id'], 1);
lixeira_apagar((int)$ex, 1);
db_resetar();
afirmar(count(laboratorios_listar(null)) === 2, 'sementes: aplicadas uma vez só (apagado não volta)');
putenv('GRSCAN_SEM_SEMENTES=1');
