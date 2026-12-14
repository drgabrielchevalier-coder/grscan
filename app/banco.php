<?php
/* Banco de dados: SQLite (arquivo em grscan-dados, padrão) ou MySQL/MariaDB da Hostinger.
   O esquema e as consultas são escritos uma vez (no jeito do SQLite); no MySQL, GrPDO traduz o pouco que muda.
   A conexão do MySQL fica em grscan-dados/banco.php (fora do Git e do public_html), gravada pela página
   Sistema → Banco de dados depois de copiar os dados. Nos testes: GRSCAN_MYSQL com um JSON da conexão. */
declare(strict_types=1);

/* Configuração do MySQL: ['host','porta','banco','usuario','senha','ativo'] ou [] */
function banco_config(): array {
    $env = getenv('GRSCAN_MYSQL');
    if ($env) { $c = json_decode($env, true); return is_array($c) ? $c + ['ativo' => true] : []; }
    $arq = pasta_dados() . '/banco.php';
    return is_file($arq) ? (array)require $arq : [];
}

function banco_mysql_ativo(): bool { $c = banco_config(); return !empty($c['ativo']) && !empty($c['banco']); }

function banco_config_gravar(array $c): void {
    $arq = pasta_dados() . '/banco.php';
    $campos = ['host' => (string)$c['host'], 'porta' => (int)$c['porta'], 'banco' => (string)$c['banco'], 'usuario' => (string)$c['usuario'],
        'senha' => (string)$c['senha'], 'ativo' => !empty($c['ativo']), 'desde' => (string)($c['desde'] ?? '')];
    $tmp = $arq . '.tmp';
    file_put_contents($tmp, "<?php\n// Conexão do MySQL da GR Scan (gravada pelo painel). Não versionar.\nreturn " . var_export($campos, true) . ";\n", LOCK_EX);
    @chmod($tmp, 0600);
    rename($tmp, $arq);
    if (function_exists('opcache_invalidate')) @opcache_invalidate($arq, true);
}

/* PDO que traduz o dialeto do SQLite para o MySQL */
class GrPDO extends PDO {
    public bool $mysql = false;
    public function prepare(string $query, array $options = []): PDOStatement|false { return parent::prepare($this->mysql ? sql_mysql($query) : $query, $options); }
    public function exec(string $statement): int|false { return parent::exec($this->mysql ? sql_mysql($statement) : $statement); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $q = $this->mysql ? sql_mysql($query) : $query;
        return $fetchMode === null ? parent::query($q) : parent::query($q, $fetchMode, ...$fetchModeArgs);
    }
}

function banco_conectar_mysql(array $c): GrPDO {
    $dsn = 'mysql:host=' . ($c['host'] ?: 'localhost') . ';port=' . ((int)($c['porta'] ?? 0) ?: 3306) . ';dbname=' . $c['banco'] . ';charset=utf8mb4';
    $pdo = new GrPDO($dsn, (string)$c['usuario'], (string)$c['senha'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
        PDO::MYSQL_ATTR_FOUND_ROWS => true,
        PDO::ATTR_TIMEOUT => 10,
    ]);
    $pdo->mysql = true;
    // || concatena (como no SQLite) e sem modo estrito (o SQLite também aceita e ajusta); fuso de São Paulo
    $pdo->exec("SET SESSION sql_mode = 'PIPES_AS_CONCAT,NO_ENGINE_SUBSTITUTION,NO_BACKSLASH_ESCAPES', time_zone = '-03:00', NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    return $pdo;
}

function banco_conectar_sqlite(): GrPDO {
    $pdo = new GrPDO('sqlite:' . pasta_dados() . '/grscan.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000;');
    return $pdo;
}

function db_e_mysql(PDO $pdo): bool { return $pdo instanceof GrPDO && $pdo->mysql; }

/* ---------- Tradução das consultas ---------- */

function sql_mysql(string $sql): string {
    if (stripos($sql, 'PRAGMA') === 0) return 'SELECT 1';
    if (preg_match('/^\s*BEGIN(\s+(IMMEDIATE|EXCLUSIVE|DEFERRED))?\s*(TRANSACTION)?\s*$/i', $sql)) return 'START TRANSACTION';
    $sql = preg_replace('/\bINSERT\s+OR\s+IGNORE\b/i', 'INSERT IGNORE', $sql);
    $sql = preg_replace('/\bINSERT\s+OR\s+REPLACE\b/i', 'REPLACE', $sql);
    $sql = preg_replace('/\s+COLLATE\s+NOCASE\b/i', '', $sql);
    if (preg_match('/\bON\s+CONFLICT\s*(\([^)]*\))?\s*DO\s+NOTHING/i', $sql)) {
        $sql = preg_replace('/\bON\s+CONFLICT\s*(\([^)]*\))?\s*DO\s+NOTHING/i', '', $sql);
        $sql = preg_replace('/^\s*INSERT\b/i', 'INSERT IGNORE', $sql);
    }
    $sql = preg_replace('/\bON\s+CONFLICT\s*\([^)]*\)\s*DO\s+UPDATE\s+SET\b/i', 'ON DUPLICATE KEY UPDATE', $sql);
    $sql = preg_replace('/\bexcluded\.(\w+)/i', 'VALUES($1)', $sql);
    return $sql;
}

/* ---------- Esquema (DDL) ---------- */

/* Tabelas do banco (SQLite ou MySQL) */
function db_tabelas(PDO $pdo): array {
    if (db_e_mysql($pdo)) return array_map('strval', $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name')->fetchAll(PDO::FETCH_COLUMN));
    return $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
}

/* Colunas de uma tabela */
function db_colunas(PDO $pdo, string $tabela): array {
    if (db_e_mysql($pdo)) {
        $st = $pdo->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?');
        $st->execute([$tabela]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    return array_column($pdo->query("PRAGMA table_info($tabela)")->fetchAll(PDO::FETCH_ASSOC), 'name');
}

/* Acrescenta a coluna se ainda não existe (definição no jeito do SQLite) */
function db_coluna_garantir(PDO $pdo, string $tabela, string $coluna, string $def): void {
    if (in_array($coluna, db_colunas($pdo, $tabela), true)) return;
    if (db_e_mysql($pdo)) { $pdo->exec("ALTER TABLE `$tabela` ADD COLUMN " . ddl_coluna_mysql("$coluna $def", [], $fk)); return; }
    $pdo->exec("ALTER TABLE $tabela ADD COLUMN $coluna $def");
}

/* Executa um bloco de CREATE TABLE / CREATE INDEX (escrito para o SQLite) no banco atual */
function db_ddl(PDO $pdo, string $sql): void {
    if (!db_e_mysql($pdo)) { $pdo->exec($sql); return; }
    // Colunas usadas em índices: no MySQL precisam ser VARCHAR (TEXT não pode ser chave)
    $indexadas = [];
    preg_match_all('/CREATE\s+(?:UNIQUE\s+)?INDEX\s+IF\s+NOT\s+EXISTS\s+\w+\s+ON\s+(\w+)\s*\(([^)]*)\)/i', $sql, $mm, PREG_SET_ORDER);
    foreach ($mm as $m) foreach (explode(',', $m[2]) as $col) $indexadas[$m[1]][] = trim($col);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        if (preg_match('/^CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+(\w+)\s*\((.*)\)$/is', $stmt, $m)) {
            $pdo->exec(ddl_tabela_mysql($m[1], $m[2], $indexadas[$m[1]] ?? []));
        } elseif (preg_match('/^CREATE\s+(UNIQUE\s+)?INDEX\s+IF\s+NOT\s+EXISTS\s+(\w+)\s+ON\s+(\w+)\s*\(([^)]*)\)/is', $stmt, $m)) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?');
            $st->execute([$m[3], $m[2]]);
            if (!(int)$st->fetchColumn()) $pdo->exec('CREATE ' . ($m[1] ? 'UNIQUE ' : '') . "INDEX `$m[2]` ON `$m[3]` (" . implode(', ', array_map(fn($c) => '`' . trim($c) . '`', explode(',', $m[4]))) . ')');
        } else {
            $pdo->exec($stmt);
        }
    }
}

/* Divide pelas vírgulas de primeiro nível (fora de parênteses e aspas) */
function ddl_partes(string $corpo): array {
    $partes = []; $nivel = 0; $atual = ''; $aspas = false;
    for ($i = 0, $n = strlen($corpo); $i < $n; $i++) {
        $ch = $corpo[$i];
        if ($ch === "'") $aspas = !$aspas;
        if (!$aspas && $ch === '(') $nivel++;
        if (!$aspas && $ch === ')') $nivel--;
        if (!$aspas && $nivel === 0 && $ch === ',') { $partes[] = trim($atual); $atual = ''; continue; }
        $atual .= $ch;
    }
    if (trim($atual) !== '') $partes[] = trim($atual);
    return $partes;
}

function ddl_tabela_mysql(string $tabela, string $corpo, array $indexadas): string {
    $cols = []; $extras = []; $fks = [];
    foreach (ddl_partes($corpo) as $p) {
        if (preg_match('/^(PRIMARY\s+KEY|UNIQUE)\s*\(([^)]*)\)/i', $p, $m)) {
            foreach (explode(',', $m[2]) as $c) $indexadas[] = trim($c);
            $extras[] = strtoupper($m[1]) . ' (' . implode(', ', array_map(fn($c) => '`' . trim($c) . '`', explode(',', $m[2]))) . ')';
            continue;
        }
        if (preg_match('/^(FOREIGN\s+KEY|CHECK|CONSTRAINT)\b/i', $p)) continue;
        $fk = null;
        $cols[] = ddl_coluna_mysql($p, $indexadas, $fk);
        if ($fk) $fks[] = $fk;
    }
    return "CREATE TABLE IF NOT EXISTS `$tabela` (\n  " . implode(",\n  ", array_merge($cols, $extras, $fks)) . "\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
}

/* Uma coluna do SQLite → MySQL. Devolve a definição; $fk recebe a chave estrangeira (se houver). */
function ddl_coluna_mysql(string $def, array $indexadas, ?string &$fk = null): string {
    $fk = null;
    if (!preg_match('/^(\w+)\s+(INTEGER|TEXT|REAL|BLOB|NUMERIC)\b(.*)$/is', trim($def), $m)) return trim($def);
    [$nome, $tipo, $resto] = [$m[1], strtoupper($m[2]), $m[3]];
    $resto = preg_replace('/\s+COLLATE\s+NOCASE/i', '', $resto);
    $resto = preg_replace('/\s+CHECK\s*\((?:[^()]|\([^()]*\))*\)/i', '', $resto);
    if (preg_match('/\s+REFERENCES\s+(\w+)\s*\((\w+)\)((?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:CASCADE|SET\s+NULL|RESTRICT|NO\s+ACTION|SET\s+DEFAULT))*)/i', $resto, $r)) {
        $fk = "FOREIGN KEY (`$nome`) REFERENCES `$r[1]` (`$r[2]`)" . strtoupper((string)$r[3]);
        $resto = str_replace($r[0], '', $resto);
    }
    $chave = preg_match('/PRIMARY\s+KEY|UNIQUE/i', $resto) || in_array($nome, $indexadas, true);
    $resto = preg_replace('/PRIMARY\s+KEY\s+AUTOINCREMENT/i', 'AUTO_INCREMENT PRIMARY KEY', $resto);
    $tipoMy = match ($tipo) {
        'INTEGER' => 'BIGINT',
        'REAL', 'NUMERIC' => 'DOUBLE',
        'BLOB' => 'LONGBLOB',
        default => $chave ? 'VARCHAR(191)' : 'MEDIUMTEXT',
    };
    if ($tipoMy === 'MEDIUMTEXT') $resto = preg_replace("/DEFAULT\s+('(?:[^']|'')*')/i", 'DEFAULT ($1)', $resto); // TEXT só aceita padrão entre parênteses
    return "`$nome` $tipoMy" . rtrim($resto);
}

/* ---------- Cópia do SQLite para o MySQL ---------- */

function banco_tabelas_sqlite(PDO $src): array {
    return $src->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
}

function banco_contagens(PDO $pdo, array $tabelas): array {
    $r = [];
    foreach ($tabelas as $t) $r[$t] = (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    return $r;
}

/* Copia todas as tabelas do SQLite atual para o MySQL e confere as contagens. Devolve [erro|null, relatório]. */
/* $aoTerminar roda ainda com o SQLite travado, só se a cópia conferiu (usado para ligar o MySQL sem perder nada no intervalo) */
function banco_copiar_para_mysql(array $cfg, bool $substituir = false, ?callable $aoTerminar = null): array {
    @set_time_limit(600);
    try { $dst = banco_conectar_mysql($cfg); } catch (Throwable $e) { return ['Não conectou no MySQL: ' . banco_erro_amigavel($e), []]; }
    $src = banco_conectar_sqlite();
    db_migrar($src);
    $GLOBALS['__sem_sementes'] = true;
    try { db_migrar($dst); } finally { unset($GLOBALS['__sem_sementes']); }
    $tabelas = banco_tabelas_sqlite($src);
    // Linhas criadas pela própria migração (configuração padrão) não contam como "dados"
    $jaTem = array_sum(array_diff_key(banco_contagens($dst, $tabelas), array_flip(['ia_config', 'sementes'])));
    if ($jaTem > 0 && !$substituir) return ['O banco MySQL já tem dados (' . $jaTem . ' linhas). Marque "substituir" para apagar e copiar de novo.', []];
    $src->exec('BEGIN IMMEDIATE'); // ninguém grava no SQLite durante a cópia
    try {
        $dst->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tabelas as $t) {
            $dst->exec("DELETE FROM `$t`"); // vazio (ou "substituir" marcado): começa limpo
            $cols = array_values(array_intersect(db_colunas($src, $t), db_colunas($dst, $t)));
            if (!$cols) continue;
            $lista = implode(', ', array_map(fn($c) => "`$c`", $cols));
            $off = 0;
            do {
                $linhas = $src->query("SELECT " . implode(', ', array_map(fn($c) => "\"$c\"", $cols)) . " FROM $t ORDER BY rowid LIMIT 300 OFFSET $off")->fetchAll(PDO::FETCH_NUM);
                if ($linhas) {
                    $ph = '(' . implode(', ', array_fill(0, count($cols), '?')) . ')';
                    $st = $dst->prepare("INSERT INTO `$t` ($lista) VALUES " . implode(', ', array_fill(0, count($linhas), $ph)));
                    $st->execute(array_merge(...$linhas));
                }
                $off += 300;
            } while (count($linhas) === 300);
        }
        $dst->exec('SET FOREIGN_KEY_CHECKS = 1');
        $a = banco_contagens($src, $tabelas); $b = banco_contagens($dst, $tabelas);
        $dif = array_keys(array_filter($a, fn($n, $t) => $n !== $b[$t], ARRAY_FILTER_USE_BOTH));
        if ($dif) return ['As contagens não bateram em: ' . implode(', ', $dif) . '. Nada foi trocado: o painel continua no SQLite.', ['origem' => $a, 'destino' => $b]];
        if ($aoTerminar) $aoTerminar();
        return [null, ['origem' => $a, 'destino' => $b]];
    } catch (Throwable $e) {
        return ['A cópia parou: ' . banco_erro_amigavel($e) . ' Nada foi trocado: o painel continua no SQLite.', []];
    } finally {
        $src->exec('ROLLBACK');
    }
}

/* Mensagem sem a senha e sem detalhes internos */
function banco_erro_amigavel(Throwable $e): string {
    $m = $e->getMessage();
    if (str_contains($m, '1045') || stripos($m, 'Access denied') !== false) return 'usuário ou senha do MySQL recusados.';
    if (str_contains($m, '1049') || stripos($m, 'Unknown database') !== false) return 'banco não encontrado (confira o nome).';
    if (str_contains($m, '2002') || stripos($m, 'Connection refused') !== false || stripos($m, 'getaddrinfo') !== false) return 'servidor do MySQL não respondeu (na Hostinger, use "localhost").';
    return preg_replace('/\(SQL:.*$/s', '', mb_substr($m, 0, 300));
}

/* Testes: apaga todas as tabelas do MySQL de teste */
function banco_zerar_mysql(PDO $pdo): void {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec("DROP TABLE IF EXISTS `$t`");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

/* ---------- Página Sistema → Banco de dados ---------- */

function banco_auditar(int $adminId, string $acao, array $d): void {
    if (function_exists('auditar')) auditar($adminId ?: null, $acao, $d);
}

/* Valida o formulário; senha vazia mantém a gravada. Devolve [config|null, erro|null] */
function banco_form(array $p): array {
    $atual = banco_config();
    $c = ['host' => trim((string)($p['host'] ?? '')) ?: 'localhost', 'porta' => (int)($p['porta'] ?? 3306) ?: 3306,
        'banco' => trim((string)($p['banco'] ?? '')), 'usuario' => trim((string)($p['usuario'] ?? '')),
        'senha' => (string)($p['senha'] ?? '') !== '' ? (string)$p['senha'] : (string)($atual['senha'] ?? ''), 'ativo' => false];
    if (!preg_match('/^[\w.\-]{1,120}$/', $c['host'])) return [null, 'Servidor inválido (na Hostinger é "localhost").'];
    if ($c['porta'] < 1 || $c['porta'] > 65535) return [null, 'Porta inválida (normalmente 3306).'];
    if (!preg_match('/^\w{1,64}$/', $c['banco'])) return [null, 'Informe o nome do banco (ex.: u123456789_grscan).'];
    if (!preg_match('/^[\w.\-]{1,80}$/', $c['usuario'])) return [null, 'Informe o usuário do banco (ex.: u123456789_grscan).'];
    if ($c['senha'] === '') return [null, 'Informe a senha do banco.'];
    return [$c, null];
}

/* Conecta e devolve [versão|null, erro|null] */
function banco_testar(array $c): array {
    try { $pdo = banco_conectar_mysql($c); return [(string)$pdo->query('SELECT VERSION()')->fetchColumn(), null]; }
    catch (Throwable $e) { return [null, banco_erro_amigavel($e)]; }
}

/* Contagens do SQLite e do MySQL, lado a lado */
function banco_comparar(array $c): array {
    $src = banco_conectar_sqlite();
    $tabelas = banco_tabelas_sqlite($src);
    $a = banco_contagens($src, $tabelas);
    try { $dst = banco_conectar_mysql($c); $existem = db_tabelas($dst); }
    catch (Throwable $e) { return ['erro' => banco_erro_amigavel($e), 'linhas' => []]; }
    $linhas = [];
    foreach ($tabelas as $t) {
        $n = in_array($t, $existem, true) ? (int)$dst->query("SELECT COUNT(*) FROM `$t`")->fetchColumn() : null;
        $linhas[$t] = ['origem' => $a[$t], 'destino' => $n, 'ok' => $n === $a[$t]];
    }
    return ['erro' => null, 'linhas' => $linhas, 'iguais' => !array_filter($linhas, fn($l) => !$l['ok'])];
}

/* Liga o MySQL: copia de novo na hora (com o SQLite travado, para não perder o que mudou depois do ensaio),
   confere tabela por tabela e só então troca. Devolve erro ou null. */
function banco_ligar(int $adminId): ?string {
    $c = banco_config();
    if (empty($c['banco'])) return 'Salve a conexão primeiro.';
    banco_auditar($adminId, 'banco_ligado', ['banco' => $c['banco']]);
    [$erro] = banco_copiar_para_mysql($c, true, fn() => banco_config_gravar(['ativo' => true, 'desde' => date('Y-m-d H:i:s')] + $c));
    db_resetar();
    return $erro;
}

function banco_desligar(int $adminId): void {
    $c = banco_config();
    banco_auditar($adminId, 'banco_desligado', ['banco' => $c['banco'] ?? '']);
    banco_config_gravar(['ativo' => false] + $c);
    db_resetar();
}
