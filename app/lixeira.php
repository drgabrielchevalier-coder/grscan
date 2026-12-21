<?php
/* Lixeira: excluir manda para a lixeira (some das listas), restaurar volta tudo que saiu junto,
   e depois de 30 dias é apagado de vez (linhas e arquivos do disco). */
declare(strict_types=1);
require_once __DIR__ . '/arquivos.php';

const LIXEIRA_DIAS = 30;
const LIXEIRA_TIPOS = [
    'orcamento' => ['tabela' => 'orcamentos', 'nome' => 'Orçamento'],
    'atendimento' => ['tabela' => 'atendimentos', 'nome' => 'Atendimento'],
    'clinica' => ['tabela' => 'clinicas', 'nome' => 'Clínica'],
    'dentista' => ['tabela' => 'dentistas', 'nome' => 'Dentista'],
    'laboratorio' => ['tabela' => 'laboratorios', 'nome' => 'Laboratório'],
];

function lixeira_item(string $tipo, int $id): ?array {
    if (!isset(LIXEIRA_TIPOS[$tipo])) return null;
    $st = db()->prepare('SELECT * FROM ' . LIXEIRA_TIPOS[$tipo]['tabela'] . ' WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/* Exclusão em que o item está (ou null se não está na lixeira) */
function lixeira_exclusao_do_item(string $tipo, int $id): ?array {
    $it = lixeira_item($tipo, $id);
    if (!$it || $it['excluido_em'] === null) return null;
    $st = db()->prepare('SELECT * FROM exclusoes WHERE id = ?');
    $st->execute([$it['exclusao_id']]);
    return $st->fetch() ?: null;
}

function lixeira_descricao(string $tipo, array $it): string {
    $nome = $tipo === 'orcamento' || $tipo === 'atendimento' ? $it['numero'] : $it['nome'];
    $rot = LIXEIRA_TIPOS[$tipo]['nome'];
    // "Clínica Sorriso" já diz o tipo: não repete ("Clínica Clínica Sorriso")
    return mb_stripos($nome, mb_substr($rot, 0, 4)) === 0 ? $nome : $rot . ' ' . $nome;
}

function plural(int $n, string $um, string $varios): string { return $n . ' ' . ($n === 1 ? $um : $varios); }

/* O que vai junto: [descrição, texto "Vão junto: …" (ou ''), contagens]. null se não existe ou já está na lixeira. */
function lixeira_previa(string $tipo, int $id): ?array {
    $it = lixeira_item($tipo, $id);
    if (!$it || $it['excluido_em'] !== null) return null;
    $q = function (string $sql, array $p) { $st = db()->prepare($sql); $st->execute($p); return (int)$st->fetchColumn(); };
    $c = [];
    if ($tipo === 'clinica') {
        $c['dentistas'] = $q('SELECT COUNT(*) FROM dentistas WHERE clinica_id = ? AND excluido_em IS NULL', [$id]);
        $c['atendimentos'] = $q('SELECT COUNT(*) FROM atendimentos WHERE clinica_id = ? AND excluido_em IS NULL', [$id]);
        $c['arquivos'] = $q('SELECT COUNT(*) FROM arquivos f JOIN atendimentos t ON t.id = f.atendimento_id WHERE t.clinica_id = ? AND t.excluido_em IS NULL AND f.apagado_em IS NULL', [$id]);
    } elseif ($tipo === 'atendimento') {
        $c['arquivos'] = $q('SELECT COUNT(*) FROM arquivos WHERE atendimento_id = ? AND apagado_em IS NULL', [$id]);
        $c['links'] = $q('SELECT COUNT(*) FROM links_download WHERE atendimento_id = ? AND cancelado_em IS NULL AND vence_em > ?', [$id, agora()]);
    }
    $partes = [];
    if (!empty($c['dentistas'])) $partes[] = plural($c['dentistas'], 'dentista', 'dentistas');
    if (!empty($c['atendimentos'])) $partes[] = plural($c['atendimentos'], 'atendimento', 'atendimentos');
    if (!empty($c['arquivos'])) $partes[] = plural($c['arquivos'], 'arquivo', 'arquivos');
    if (!empty($c['links'])) $partes[] = plural($c['links'], 'link ativo', 'links ativos') . ' (param de abrir)';
    return ['descricao' => lixeira_descricao($tipo, $it), 'junto' => $partes ? 'Vão junto: ' . implode(', ', $partes) . '.' : '', 'contagens' => $c];
}

/* Manda para a lixeira. Devolve [id da exclusão, erro] */
function lixeira_excluir(string $tipo, int $id, int $adminId): array {
    $pre = lixeira_previa($tipo, $id);
    if (!$pre) return [null, 'Item não encontrado ou já está na lixeira.'];
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $agora = agora();
        $pdo->prepare('INSERT INTO exclusoes (tipo, item_id, descricao, detalhe, admin_id, criado_em) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$tipo, $id, $pre['descricao'], $pre['junto'], $adminId, $agora]);
        $ex = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE ' . LIXEIRA_TIPOS[$tipo]['tabela'] . ' SET excluido_em = ?, exclusao_id = ? WHERE id = ?')->execute([$agora, $ex, $id]);
        if ($tipo === 'clinica') {
            foreach (['dentistas', 'atendimentos'] as $t) {
                $pdo->prepare("UPDATE $t SET excluido_em = ?, exclusao_id = ? WHERE clinica_id = ? AND excluido_em IS NULL")->execute([$agora, $ex, $id]);
            }
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
    auditar($adminId, 'lixeira_excluir', ['tipo' => $tipo, 'id' => $id, 'descricao' => $pre['descricao'], 'junto' => $pre['junto']]);
    return [$ex, null];
}

function lixeira_exclusao(int $exclusaoId): ?array {
    $st = db()->prepare('SELECT * FROM exclusoes WHERE id = ?');
    $st->execute([$exclusaoId]);
    return $st->fetch() ?: null;
}

/* Restaura tudo que saiu junto. Devolve [ok, erro] */
function lixeira_restaurar(int $exclusaoId, int $adminId): array {
    $ex = lixeira_exclusao($exclusaoId);
    if (!$ex) return [false, 'Este item não está mais na lixeira.'];
    if (in_array($ex['tipo'], ['atendimento', 'dentista'], true)) {
        $it = lixeira_item($ex['tipo'], (int)$ex['item_id']);
        $cli = $it ? clinica_por_id((int)$it['clinica_id']) : null;
        if ($cli && $cli['excluido_em'] !== null) return [false, 'A clínica ' . $cli['nome'] . ' está na lixeira: restaure a clínica primeiro.'];
    }
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    foreach (LIXEIRA_TIPOS as $t) $pdo->prepare("UPDATE {$t['tabela']} SET excluido_em = NULL, exclusao_id = NULL WHERE exclusao_id = ?")->execute([$exclusaoId]);
    $pdo->prepare('DELETE FROM exclusoes WHERE id = ?')->execute([$exclusaoId]);
    $pdo->exec('COMMIT');
    auditar($adminId, 'lixeira_restaurar', ['tipo' => $ex['tipo'], 'id' => (int)$ex['item_id'], 'descricao' => $ex['descricao']]);
    return [true, null];
}

/* Apaga de vez uma exclusão (linhas e arquivos). $adminId null = limpeza automática. */
function lixeira_apagar(int $exclusaoId, ?int $adminId): bool {
    $ex = lixeira_exclusao($exclusaoId);
    if (!$ex) return false;
    $pdo = db();
    $ids = function (string $sql, array $p) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($p); return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)); };
    $clinicas = $ids('SELECT id FROM clinicas WHERE exclusao_id = ?', [$exclusaoId]);
    $in = fn(array $a) => $a ? implode(',', $a) : '0';
    // Atendimentos desta exclusão e, se uma clínica sai de vez, todos os atendimentos e dentistas dela
    $atds = $ids('SELECT id FROM atendimentos WHERE exclusao_id = ? OR clinica_id IN (' . $in($clinicas) . ')', [$exclusaoId]);
    $dents = $ids('SELECT id FROM dentistas WHERE exclusao_id = ? OR clinica_id IN (' . $in($clinicas) . ')', [$exclusaoId]);
    $orcs = $ids('SELECT id FROM orcamentos WHERE exclusao_id = ?', [$exclusaoId]);
    $labs = $ids('SELECT id FROM laboratorios WHERE exclusao_id = ?', [$exclusaoId]);
    $arquivosDisco = [];
    $guiasDisco = []; // PDFs das guias que saem junto (caso ou clínica apagados de vez)
    $pegarGuias = function (string $where) use ($pdo, &$guiasDisco) {
        foreach ($pdo->query("SELECT arquivo FROM guias WHERE $where")->fetchAll(PDO::FETCH_COLUMN) as $a) if ($a !== '' && !str_contains($a, '..')) $guiasDisco[] = $a;
        $pdo->exec("DELETE FROM guias WHERE $where");
    };
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        if ($atds) {
            $L = $in($atds);
            foreach ($pdo->query("SELECT * FROM arquivos WHERE atendimento_id IN ($L)")->fetchAll() as $f) if ($f['apagado_em'] === null) $arquivosDisco[] = $f;
            $pdo->exec("DELETE FROM downloads WHERE arquivo_id IN (SELECT id FROM arquivos WHERE atendimento_id IN ($L)) OR link_id IN (SELECT id FROM links_download WHERE atendimento_id IN ($L))");
            $pdo->exec("DELETE FROM links_download WHERE atendimento_id IN ($L)");
            $pdo->exec("DELETE FROM portal_novidades WHERE atendimento_id IN ($L)");
            $pegarGuias("atendimento_id IN ($L)");
            $pdo->exec("DELETE FROM arquivos WHERE atendimento_id IN ($L)");
            $pdo->exec("INSERT OR IGNORE INTO numeros_apagados (numero) SELECT numero FROM atendimentos WHERE id IN ($L)");
            $pdo->exec("DELETE FROM atendimentos WHERE id IN ($L)");
        }
        if ($orcs) {
            $L = $in($orcs);
            $pdo->exec("UPDATE atendimentos SET orcamento_id = NULL WHERE orcamento_id IN ($L)");
            $pdo->exec("INSERT OR IGNORE INTO numeros_apagados (numero) SELECT numero FROM orcamentos WHERE id IN ($L)");
            $pdo->exec("DELETE FROM orcamentos WHERE id IN ($L)");
        }
        // Dentista/laboratório apagado: o atendimento que continua guarda o nome nas observações
        foreach ([['dentistas', 'dentista_id', 'Dentista', $dents], ['laboratorios', 'laboratorio_id', 'Laboratório', $labs]] as [$tab, $col, $rot, $lista]) {
            if (!$lista) continue;
            $L = $in($lista);
            if ($tab === 'dentistas') { // portal: o acesso do dentista apagado fica bloqueado
                $pdo->exec("UPDATE portal_novidades SET dentista_id = NULL WHERE dentista_id IN ($L)");
                $pdo->exec("UPDATE portal_usuarios SET dentista_id = NULL, ativo = 0 WHERE dentista_id IN ($L)");
                $pdo->exec("UPDATE guias SET dentista_id = NULL WHERE dentista_id IN ($L)");
            }
            $pdo->exec("UPDATE atendimentos SET obs = trim(obs || char(10) || '$rot: ' || (SELECT nome FROM $tab x WHERE x.id = atendimentos.$col) || ' (cadastro apagado)'), $col = NULL WHERE $col IN ($L)");
            $pdo->exec("DELETE FROM $tab WHERE id IN ($L)");
        }
        if ($clinicas) {
            $L = $in($clinicas);
            $pdo->exec("DELETE FROM portal_novidades WHERE clinica_id IN ($L)");
            $pdo->exec("DELETE FROM portal_links WHERE usuario_id IN (SELECT id FROM portal_usuarios WHERE clinica_id IN ($L))");
            $pdo->exec("DELETE FROM portal_codigos WHERE usuario_id IN (SELECT id FROM portal_usuarios WHERE clinica_id IN ($L))");
            $pdo->exec("DELETE FROM portal_usuarios WHERE clinica_id IN ($L)");
            $pegarGuias("clinica_id IN ($L)");
            $pdo->exec("DELETE FROM clinicas WHERE id IN ($L)");
        }
        $pdo->prepare('DELETE FROM exclusoes WHERE id = ?')->execute([$exclusaoId]);
        // Exclusões que ficaram vazias (itens apagados junto com a clínica)
        $pdo->exec('DELETE FROM exclusoes WHERE NOT EXISTS (SELECT 1 FROM orcamentos WHERE exclusao_id = exclusoes.id)
            AND NOT EXISTS (SELECT 1 FROM atendimentos WHERE exclusao_id = exclusoes.id) AND NOT EXISTS (SELECT 1 FROM clinicas WHERE exclusao_id = exclusoes.id)
            AND NOT EXISTS (SELECT 1 FROM dentistas WHERE exclusao_id = exclusoes.id) AND NOT EXISTS (SELECT 1 FROM laboratorios WHERE exclusao_id = exclusoes.id)');
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
    foreach ($arquivosDisco as $f) @unlink(arquivo_caminho_completo($f));
    foreach ($guiasDisco as $a) @unlink(pasta_dados() . '/guias/' . $a);
    foreach ($atds as $a) @rmdir(pasta_arquivos() . '/' . $a);
    auditar($adminId, 'lixeira_apagar', ['tipo' => $ex['tipo'], 'id' => (int)$ex['item_id'], 'descricao' => $ex['descricao'], 'automatico' => $adminId === null]);
    return true;
}

/* Apaga de vez o que está na lixeira há mais de 30 dias. Devolve quantas exclusões apagou. */
function lixeira_limpar_vencidos(): int {
    $st = db()->prepare('SELECT id FROM exclusoes WHERE criado_em < ? ORDER BY id');
    $st->execute([date('Y-m-d H:i:s', time() - LIXEIRA_DIAS * 86400)]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) if (lixeira_apagar((int)$id, null)) $n++;
    return $n;
}

function lixeira_listar(): array {
    $l = db()->query('SELECT e.*, a.nome AS admin_nome FROM exclusoes e LEFT JOIN admins a ON a.id = e.admin_id ORDER BY e.id DESC')->fetchAll();
    foreach ($l as &$e) $e['dias_restantes'] = max(0, LIXEIRA_DIAS - (int)floor((time() - strtotime($e['criado_em'])) / 86400));
    return $l;
}

/* ---------- Telas ---------- */

/* Botão "Excluir" que manda para a lixeira, com a pergunta do que vai junto */
function botao_excluir(string $tipo, int $id, string $classe = 'btn btn--perigo', string $rotulo = 'Excluir'): string {
    $pre = lixeira_previa($tipo, $id);
    if (!$pre) return '';
    $pergunta = 'Excluir ' . $pre['descricao'] . '?' . ($pre['junto'] !== '' ? ' ' . $pre['junto'] : '') . ' Fica na lixeira por ' . LIXEIRA_DIAS . ' dias e pode ser restaurado.';
    return '<form method="post" action="lixeira.php" class="confirmar form-excluir" data-pergunta="' . h($pergunta) . '">' . csrf_campo()
        . '<input type="hidden" name="acao" value="excluir"><input type="hidden" name="tipo" value="' . h($tipo) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button type="submit" class="' . h($classe) . '" data-excluir="' . h($tipo) . '">' . h($rotulo) . '</button></form>';
}

/* Aviso "Enviado para a lixeira" com o botão Desfazer (mostrado depois de excluir) */
function lixeira_aviso_desfazer(int $exclusaoId): string {
    $ex = lixeira_exclusao($exclusaoId);
    if (!$ex) return '';
    return '<div class="aviso aviso--ok aviso--lixeira" role="status"><span>' . h($ex['descricao']) . ' foi para a lixeira.'
        . ($ex['detalhe'] !== '' ? ' ' . h(str_replace('Vão junto', 'Foram junto', $ex['detalhe'])) : '') . '</span>'
        . '<form method="post" action="lixeira.php">' . csrf_campo() . '<input type="hidden" name="acao" value="restaurar"><input type="hidden" name="exclusao" value="' . (int)$ex['id'] . '">'
        . '<button type="submit" class="btn btn--line btn--sm" id="desfazer">Desfazer</button></form></div>';
}

/* Se o item está na lixeira, mostra a página "Este item está na lixeira" e encerra */
function lixeira_bloquear_ficha(string $tipo, int $id, array $admin, string $voltar): void {
    $ex = lixeira_exclusao_do_item($tipo, $id);
    if (!$ex) return;
    $it = lixeira_item($tipo, $id);
    painel_inicio('Na lixeira', $admin); ?>
<p><a href="<?= h($voltar) ?>">← Voltar</a></p>
<h1><?= h(lixeira_descricao($tipo, $it)) ?> <span class="status status--cancelado">na lixeira</span></h1>
<section class="cartao" id="na-lixeira">
  <p>Este item está na lixeira desde <?= h(date('d/m/Y H:i', strtotime($it['excluido_em']))) ?><?= $ex['tipo'] !== $tipo || (int)$ex['item_id'] !== $id ? ' (saiu junto com ' . h($ex['descricao']) . ')' : '' ?>
    e será apagado de vez em <?= max(0, LIXEIRA_DIAS - (int)floor((time() - strtotime($ex['criado_em'])) / 86400)) ?> dia(s).</p>
  <div class="acoes"><form method="post" action="lixeira.php"><?= csrf_campo() ?><input type="hidden" name="acao" value="restaurar"><input type="hidden" name="exclusao" value="<?= (int)$ex['id'] ?>">
    <button type="submit" class="btn btn--gold">Restaurar <?= h($ex['descricao']) ?></button></form> <a class="btn btn--line" href="lixeira.php">Abrir a lixeira</a></div>
</section>
<?php painel_fim(); exit;
}
