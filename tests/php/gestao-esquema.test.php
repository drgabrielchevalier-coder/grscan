<?php
require_once __DIR__ . '/../../app/base.php';

$tabelas = array_column(db()->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(), 'name');
foreach (['clinicas', 'dentistas', 'laboratorios', 'atendimentos', 'atendimento_itens', 'atendimento_eventos'] as $t) {
    afirmar(in_array($t, $tabelas, true), "esquema: tabela $t criada");
}
// Banco "antigo" com um orçamento: migrar de novo não perde nada e não dá erro
db()->prepare("INSERT INTO orcamentos (numero, criado_em, dados_json, pedido_json, calculo_json, subtotal_centavos, assinatura) VALUES ('GRS-X-1', ?, '{}', '{}', '{}', 100, 'a')")->execute([agora()]);
$erro = '';
try { db_migrar(db()); db_migrar(db()); } catch (Throwable $e) { $erro = $e->getMessage(); }
afirmar($erro === '', 'esquema: migrar duas vezes não dá erro', $erro);
afirmar((int)db()->query('SELECT COUNT(*) FROM orcamentos')->fetchColumn() === 1, 'esquema: orçamentos antigos continuam lá');
// Um orçamento só vira um atendimento
db()->exec("INSERT INTO clinicas (nome, criado_em, atualizado_em) VALUES ('C', '2026-01-01', '2026-01-01')");
db()->exec("INSERT INTO atendimentos (numero, clinica_id, orcamento_id, data_hora, criado_em, atualizado_em) VALUES ('A1', 1, 1, '2026-01-02 10:00:00', '2026-01-01', '2026-01-01')");
$dup = false;
try { db()->exec("INSERT INTO atendimentos (numero, clinica_id, orcamento_id, data_hora, criado_em, atualizado_em) VALUES ('A2', 1, 1, '2026-01-02 10:00:00', '2026-01-01', '2026-01-01')"); } catch (PDOException $e) { $dup = true; }
afirmar($dup, 'esquema: orçamento não vira dois atendimentos');
