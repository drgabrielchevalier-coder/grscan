<?php
/* Banco de dados: tradução SQLite → MySQL, formulário da conexão e (com GRSCAN_MYSQL_COPIA) a cópia completa */
require_once __DIR__ . '/../../app/base.php';
require_once __DIR__ . '/../../app/banco.php';

// Tradução das consultas
afirmar(sql_mysql('INSERT OR IGNORE INTO t (a) VALUES (1)') === 'INSERT IGNORE INTO t (a) VALUES (1)', 'banco: INSERT OR IGNORE vira INSERT IGNORE');
afirmar(str_contains(sql_mysql('INSERT INTO m (g, l) VALUES (?, ?) ON CONFLICT(g) DO UPDATE SET l = excluded.l'), 'ON DUPLICATE KEY UPDATE l = VALUES(l)'), 'banco: ON CONFLICT DO UPDATE vira ON DUPLICATE KEY');
afirmar(sql_mysql('BEGIN IMMEDIATE') === 'START TRANSACTION', 'banco: BEGIN IMMEDIATE vira START TRANSACTION');
afirmar(sql_mysql('SELECT * FROM c ORDER BY nome COLLATE NOCASE') === 'SELECT * FROM c ORDER BY nome', 'banco: COLLATE NOCASE é tirado (o MySQL já ignora maiúsculas)');
afirmar(sql_mysql('PRAGMA foreign_keys = ON') === 'SELECT 1', 'banco: PRAGMA não vai ao MySQL');

// Esquema
$t = ddl_tabela_mysql('x', "id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL UNIQUE COLLATE NOCASE, obs TEXT NOT NULL DEFAULT '', cli INTEGER REFERENCES clinicas(id) ON DELETE CASCADE", []);
afirmar(str_contains($t, '`id` BIGINT AUTO_INCREMENT PRIMARY KEY'), 'banco: id autoincremento', $t);
afirmar(str_contains($t, '`email` VARCHAR(191) NOT NULL UNIQUE'), 'banco: coluna única vira VARCHAR', $t);
afirmar(str_contains($t, "`obs` MEDIUMTEXT NOT NULL DEFAULT ('')"), 'banco: texto com padrão entre parênteses', $t);
afirmar(str_contains($t, 'FOREIGN KEY (`cli`) REFERENCES `clinicas` (`id`) ON DELETE CASCADE'), 'banco: chave estrangeira mantida', $t);
afirmar(in_array('clinicas', db_tabelas(db()), true) && in_array('nome', db_colunas(db(), 'clinicas'), true), 'banco: lista tabelas e colunas no banco em uso');

// Formulário
putenv('GRSCAN_MYSQL'); // o formulário lê o arquivo, não o ambiente
[$c, $e] = banco_form(['host' => '', 'porta' => '', 'banco' => 'u1_grscan', 'usuario' => 'u1_grscan', 'senha' => 'x']);
afirmar($c && $c['host'] === 'localhost' && $c['porta'] === 3306 && !$c['ativo'], 'banco: padrões localhost:3306 e desligado', $e);
[, $e] = banco_form(['banco' => 'u1 grscan; DROP', 'usuario' => 'u', 'senha' => 'x']);
afirmar($e !== null, 'banco: nome do banco inválido é recusado');
[, $e] = banco_form(['banco' => 'b', 'usuario' => 'u', 'senha' => '']);
afirmar($e !== null, 'banco: sem senha é recusado');
afirmar(banco_erro_amigavel(new RuntimeException("SQLSTATE[HY000] [1045] Access denied for user 'u'@'localhost' (using password: YES)")) === 'usuário ou senha do MySQL recusados.', 'banco: erro de senha sem detalhes internos');
[$v, $e] = banco_testar(['host' => '127.0.0.1', 'porta' => 1, 'banco' => 'b', 'usuario' => 'u', 'senha' => 'x']);
afirmar($v === null && $e !== null, 'banco: servidor fora do ar dá erro amigável', $e);

// Cópia completa (só com um MySQL de teste: GRSCAN_MYSQL_COPIA = JSON da conexão)
$cfgCopia = getenv('GRSCAN_MYSQL_COPIA') ? json_decode(getenv('GRSCAN_MYSQL_COPIA'), true) : null;
if ($cfgCopia && !banco_mysql_ativo()) {
    banco_zerar_mysql(banco_conectar_mysql($cfgCopia));
    db()->exec("INSERT INTO clinicas (nome, obs, criado_em, atualizado_em) VALUES ('Clínica Ação ''Teste'' \\ barra', 'linha1\nlinha2 ✓', '2026-01-01', '2026-01-01')");
    db()->exec("INSERT INTO dentistas (clinica_id, nome) VALUES (1, 'Dra. Ana')");
    [$e, $rel] = banco_copiar_para_mysql($cfgCopia);
    afirmar($e === null && $rel['origem'] === $rel['destino'], 'banco: cópia confere as contagens', $e);
    [$e2] = banco_copiar_para_mysql($cfgCopia);
    afirmar($e2 !== null && str_contains($e2, 'já tem dados'), 'banco: não copia por cima sem "substituir"');
    [$e3] = banco_copiar_para_mysql($cfgCopia, true);
    afirmar($e3 === null, 'banco: copia de novo com "substituir"', $e3);
    $my = banco_conectar_mysql($cfgCopia);
    $cli = $my->query('SELECT nome, obs FROM clinicas WHERE id = 1')->fetch();
    afirmar($cli['nome'] === "Clínica Ação 'Teste' \\ barra" && $cli['obs'] === "linha1\nlinha2 ✓", 'banco: acentos, aspas, barra e quebra de linha intactos', $cli);
    // Ligar: grava o arquivo, troca o banco e o sistema continua funcionando
    banco_config_gravar($cfgCopia + ['ativo' => false]);
    afirmar(banco_comparar($cfgCopia)['iguais'], 'banco: comparação mostra tudo igual');
    afirmar(banco_ligar(0) === null && banco_mysql_ativo() && db_e_mysql(db()), 'banco: liga o MySQL');
    afirmar((int)db()->query('SELECT COUNT(*) FROM dentistas')->fetchColumn() === 1, 'banco: sistema lê do MySQL depois de ligar');
    afirmar(substr(sprintf('%o', fileperms(pasta_dados() . '/banco.php')), -3) === '600', 'banco: arquivo da conexão só para o dono (600)');
    banco_desligar(0);
    afirmar(!banco_mysql_ativo() && !db_e_mysql(db()), 'banco: volta ao SQLite');
    // Mudou o SQLite depois do ensaio: ligar copia de novo e leva a mudança junto
    db()->exec("INSERT INTO dentistas (clinica_id, nome) VALUES (1, 'Dr. Novo')");
    afirmar(banco_ligar(0) === null && banco_mysql_ativo(), 'banco: liga de novo mesmo com mudança depois do ensaio');
    afirmar((int)db()->query("SELECT COUNT(*) FROM dentistas WHERE nome = 'Dr. Novo'")->fetchColumn() === 1, 'banco: a mudança feita depois do ensaio foi junto');
    banco_desligar(0);
    // MySQL fora do ar na hora de ligar: não troca
    banco_config_gravar(['senha' => 'errada'] + $cfgCopia + ['ativo' => false]);
    afirmar(banco_ligar(0) !== null && !banco_mysql_ativo(), 'banco: sem conexão não liga');
    @unlink(pasta_dados() . '/banco.php');
    db_resetar();
}
