<?php
/* ============================================================
   GR Scan — guias e comprovantes em PDF (agendamento, escaneamento realizado, motoboy e extrato)
   Desenho: docs/superpowers/specs/2026-12-19-guias-pdf-design.md
   ============================================================ */
declare(strict_types=1);
require_once __DIR__ . '/atendimentos.php';
require_once __DIR__ . '/guias-pdf.php';

/* ---------- Sistema → Guias: dados da GR Scan e textos fixos ---------- */

const GUIAS_CONFIG_CAMPOS = ['empresa' => 60, 'descricao' => 120, 'telefone' => 40, 'site' => 80, 'documento' => 30, 'endereco' => 200,
    'aviso_agendamento' => 600, 'texto_recebimento' => 120];

function guias_config(): array {
    $r = db()->query('SELECT * FROM guias_config WHERE id = 1')->fetch() ?: [];
    $c = [];
    foreach (GUIAS_CONFIG_CAMPOS as $k => $_) $c[$k] = trim((string)($r[$k] ?? '')) !== '' ? (string)$r[$k] : GUIA_EMPRESA_PADRAO[$k];
    return $c;
}

/* Grava (campo vazio = volta ao padrão). Devolve erros. */
function guias_config_salvar(array $d, int $adminId): array {
    $x = [];
    foreach (GUIAS_CONFIG_CAMPOS as $k => $max) $x[$k] = mb_substr(trim(str_replace("\r\n", "\n", (string)($d[$k] ?? ''))), 0, $max);
    foreach (['empresa', 'descricao', 'telefone', 'site', 'documento', 'endereco', 'texto_recebimento'] as $k) $x[$k] = preg_replace('/\s+/', ' ', $x[$k]);
    if ($x['site'] !== '' && preg_match('#^https?://#i', $x['site'])) $x['site'] = preg_replace('#^https?://#i', '', $x['site']);
    $existe = (bool)db()->query('SELECT COUNT(*) FROM guias_config WHERE id = 1')->fetchColumn();
    $cols = array_keys($x);
    if ($existe) db()->prepare('UPDATE guias_config SET ' . implode(' = ?, ', $cols) . ' = ?, atualizado_em = ? WHERE id = 1')->execute([...array_values($x), agora()]);
    else db()->prepare('INSERT INTO guias_config (id, ' . implode(', ', $cols) . ', atualizado_em) VALUES (1, ' . str_repeat('?, ', count($cols)) . '?)')->execute([...array_values($x), agora()]);
    auditar($adminId, 'guias_config', ['campos' => array_keys(array_filter($x, 'strlen'))]);
    return [];
}
