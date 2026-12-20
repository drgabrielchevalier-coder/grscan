<?php
/* ============================================================
   GR Scan — base do sistema de orçamentos e do painel
   Banco SQLite FORA do public_html (pasta grscan-dados, ao lado dele).
   Nenhum arquivo desta pasta é servido pela web (app/.htaccess).
   ============================================================ */
declare(strict_types=1);
date_default_timezone_set('America/Sao_Paulo');
/* Produção: erro nunca aparece na tela (pode revelar caminhos e SQL); vai só para o log do servidor.
   Vale junto com o .user.ini da raiz, caso a hospedagem ignore aquele arquivo. */
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server') { ini_set('display_errors', '0'); ini_set('log_errors', '1'); }

/* Login master: dono do painel (administradores, preços e configurações). E-mail não é segredo. */
const GRSCAN_MASTER_EMAIL = 'grscan@implantstore.com.br';

function raiz_site(): string { return dirname(__DIR__); }

/* Pasta dos dados: GRSCAN_DADOS (testes) ou ../grscan-dados, criada no primeiro uso */
function pasta_dados(): string {
    $p = getenv('GRSCAN_DADOS') ?: dirname(raiz_site()) . '/grscan-dados';
    if (!is_dir($p) && !@mkdir($p, 0700, true) && !is_dir($p)) {
        throw new RuntimeException('Não foi possível criar a pasta de dados.');
    }
    return $p;
}

/* Configuração local (fora do Git): chave de instalação etc. */
function config_local(): array {
    $arq = pasta_dados() . '/grscan-config.php';
    return is_file($arq) ? (array)require $arq : [];
}

function db(): PDO {
    if (isset($GLOBALS['__grscan_db'])) return $GLOBALS['__grscan_db'];
    require_once __DIR__ . '/banco.php';
    $pdo = banco_mysql_ativo() ? banco_conectar_mysql(banco_config()) : banco_conectar_sqlite();
    db_migrar($pdo);
    return $GLOBALS['__grscan_db'] = $pdo;
}

/* Testes: descarta a conexão para reabrir um banco novo */
function db_resetar(): void { unset($GLOBALS['__grscan_db']); }

function db_migrar(PDO $pdo): void {
    require_once __DIR__ . '/banco.php';
    db_ddl($pdo, "
    CREATE TABLE IF NOT EXISTS admins (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL UNIQUE COLLATE NOCASE,
        nome TEXT NOT NULL,
        senha_hash TEXT NOT NULL,
        totp_segredo TEXT,
        totp_ativo INTEGER NOT NULL DEFAULT 0,
        ativo INTEGER NOT NULL DEFAULT 1,
        criado_em TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS precos_versoes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        json TEXT NOT NULL,
        criado_em TEXT NOT NULL,
        admin_id INTEGER REFERENCES admins(id),
        nota TEXT NOT NULL DEFAULT ''
    );
    CREATE TABLE IF NOT EXISTS auditoria (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        admin_id INTEGER REFERENCES admins(id),
        acao TEXT NOT NULL,
        detalhe_json TEXT NOT NULL DEFAULT '{}',
        ip TEXT NOT NULL DEFAULT '',
        criado_em TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS orcamentos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        numero TEXT NOT NULL UNIQUE,
        criado_em TEXT NOT NULL,
        dados_json TEXT NOT NULL,
        pedido_json TEXT NOT NULL,
        calculo_json TEXT NOT NULL,
        precos_versao_id INTEGER REFERENCES precos_versoes(id),
        total_centavos INTEGER,
        subtotal_centavos INTEGER NOT NULL,
        pendente INTEGER NOT NULL DEFAULT 0,
        status TEXT NOT NULL DEFAULT 'solicitado',
        assinatura TEXT NOT NULL,
        ip TEXT NOT NULL DEFAULT ''
    );
    CREATE INDEX IF NOT EXISTS orcamentos_assinatura ON orcamentos(assinatura, criado_em);
    CREATE TABLE IF NOT EXISTS tentativas_login (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        chave TEXT NOT NULL,
        criado_em INTEGER NOT NULL
    );
    CREATE INDEX IF NOT EXISTS tentativas_chave ON tentativas_login(chave, criado_em);
    ");
    // Colunas acrescentadas depois da primeira versão
    $cols = db_colunas($pdo, 'admins');
    if (!in_array('totp_ultimo', $cols, true)) db_coluna_garantir($pdo, 'admins', 'totp_ultimo', "INTEGER NOT NULL DEFAULT 0");
    if (!in_array('master', $cols, true)) db_coluna_garantir($pdo, 'admins', 'master', 'INTEGER NOT NULL DEFAULT 0');
    // O e-mail master vira master; sem ele, o administrador ativo mais antigo (ninguém fica sem acesso)
    $pdo->prepare('UPDATE admins SET master = 1 WHERE email = ? AND master = 0')->execute([GRSCAN_MASTER_EMAIL]);
    if ((int)$pdo->query('SELECT COUNT(*) FROM admins WHERE master = 1')->fetchColumn() === 0) {
        $pdo->exec('UPDATE admins SET master = 1 WHERE id = (SELECT MIN(id) FROM admins WHERE ativo = 1)');
    }
    db_migrar_gestao($pdo);
}

/* Gestão (etapa B1): clínicas, dentistas, laboratórios, atendimentos e componentes por implante */
function db_migrar_gestao(PDO $pdo): void {
    db_ddl($pdo, "
    CREATE TABLE IF NOT EXISTS clinicas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nome TEXT NOT NULL,
        tipo TEXT NOT NULL DEFAULT 'clinica',
        documento TEXT NOT NULL DEFAULT '',
        razao_social TEXT NOT NULL DEFAULT '',
        email TEXT NOT NULL DEFAULT '',
        telefone TEXT NOT NULL DEFAULT '',
        endereco TEXT NOT NULL DEFAULT '',
        cidade TEXT NOT NULL DEFAULT '',
        regiao TEXT NOT NULL DEFAULT '',
        parceira INTEGER NOT NULL DEFAULT 0,
        dia_vencimento INTEGER NOT NULL DEFAULT 10,
        nf_tomador TEXT NOT NULL DEFAULT '',
        whatsapp_consentimento TEXT,
        obs TEXT NOT NULL DEFAULT '',
        ativo INTEGER NOT NULL DEFAULT 1,
        criado_em TEXT NOT NULL,
        atualizado_em TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS clinicas_documento ON clinicas(documento);
    CREATE TABLE IF NOT EXISTS dentistas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        clinica_id INTEGER NOT NULL REFERENCES clinicas(id),
        nome TEXT NOT NULL,
        cro TEXT NOT NULL DEFAULT '',
        telefone TEXT NOT NULL DEFAULT '',
        email TEXT NOT NULL DEFAULT '',
        ativo INTEGER NOT NULL DEFAULT 1
    );
    CREATE INDEX IF NOT EXISTS dentistas_clinica ON dentistas(clinica_id);
    CREATE TABLE IF NOT EXISTS laboratorios (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nome TEXT NOT NULL,
        telefone TEXT NOT NULL DEFAULT '',
        email TEXT NOT NULL DEFAULT '',
        obs TEXT NOT NULL DEFAULT '',
        ativo INTEGER NOT NULL DEFAULT 1
    );
    CREATE TABLE IF NOT EXISTS atendimentos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        numero TEXT NOT NULL UNIQUE,
        clinica_id INTEGER NOT NULL REFERENCES clinicas(id),
        dentista_id INTEGER REFERENCES dentistas(id),
        laboratorio_id INTEGER REFERENCES laboratorios(id),
        orcamento_id INTEGER REFERENCES orcamentos(id),
        paciente_ref TEXT NOT NULL DEFAULT '',
        data_hora TEXT NOT NULL,
        endereco TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'agendado',
        valor_centavos INTEGER,
        obs TEXT NOT NULL DEFAULT '',
        criado_em TEXT NOT NULL,
        atualizado_em TEXT NOT NULL
    );
    CREATE UNIQUE INDEX IF NOT EXISTS atendimentos_orcamento ON atendimentos(orcamento_id) WHERE orcamento_id IS NOT NULL;
    CREATE INDEX IF NOT EXISTS atendimentos_data ON atendimentos(data_hora);
    CREATE INDEX IF NOT EXISTS atendimentos_clinica ON atendimentos(clinica_id);
    CREATE INDEX IF NOT EXISTS atendimentos_status ON atendimentos(status);
    CREATE TABLE IF NOT EXISTS atendimento_itens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        atendimento_id INTEGER NOT NULL REFERENCES atendimentos(id) ON DELETE CASCADE,
        dente TEXT NOT NULL DEFAULT '',
        marca_implante TEXT NOT NULL DEFAULT '',
        conexao TEXT NOT NULL DEFAULT '',
        plataforma TEXT NOT NULL DEFAULT '',
        scan_body TEXT NOT NULL DEFAULT '',
        tibase TEXT NOT NULL DEFAULT '',
        mesma_marca INTEGER NOT NULL DEFAULT 1,
        obs TEXT NOT NULL DEFAULT ''
    );
    CREATE INDEX IF NOT EXISTS itens_atendimento ON atendimento_itens(atendimento_id);
    CREATE TABLE IF NOT EXISTS atendimento_eventos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        atendimento_id INTEGER NOT NULL REFERENCES atendimentos(id) ON DELETE CASCADE,
        admin_id INTEGER REFERENCES admins(id),
        de_status TEXT,
        para_status TEXT NOT NULL,
        nota TEXT NOT NULL DEFAULT '',
        criado_em TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS eventos_atendimento ON atendimento_eventos(atendimento_id);
    CREATE TABLE IF NOT EXISTS arquivos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        atendimento_id INTEGER NOT NULL REFERENCES atendimentos(id),
        nome TEXT NOT NULL,
        caminho TEXT NOT NULL,
        tamanho INTEGER NOT NULL,
        sha256 TEXT NOT NULL,
        admin_id INTEGER REFERENCES admins(id),
        criado_em TEXT NOT NULL,
        apagar_em TEXT NOT NULL,
        apagado_em TEXT
    );
    CREATE INDEX IF NOT EXISTS arquivos_atendimento ON arquivos(atendimento_id);
    CREATE TABLE IF NOT EXISTS links_download (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        atendimento_id INTEGER NOT NULL REFERENCES atendimentos(id),
        codigo_hash TEXT NOT NULL UNIQUE,
        admin_id INTEGER REFERENCES admins(id),
        criado_em TEXT NOT NULL,
        vence_em TEXT NOT NULL,
        cancelado_em TEXT
    );
    CREATE INDEX IF NOT EXISTS links_atendimento ON links_download(atendimento_id);
    CREATE TABLE IF NOT EXISTS downloads (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        arquivo_id INTEGER NOT NULL REFERENCES arquivos(id),
        link_id INTEGER REFERENCES links_download(id),
        ip TEXT NOT NULL DEFAULT '',
        criado_em TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS downloads_arquivo ON downloads(arquivo_id);
    CREATE TABLE IF NOT EXISTS exclusoes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tipo TEXT NOT NULL,
        item_id INTEGER NOT NULL,
        descricao TEXT NOT NULL,
        detalhe TEXT NOT NULL DEFAULT '',
        admin_id INTEGER REFERENCES admins(id),
        criado_em TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS numeros_apagados (numero TEXT PRIMARY KEY);
    CREATE TABLE IF NOT EXISTS wa_config (
        id INTEGER PRIMARY KEY CHECK (id = 1),
        url TEXT NOT NULL DEFAULT '',
        chave_cifrada TEXT NOT NULL DEFAULT '',
        chave_fim TEXT NOT NULL DEFAULT '',
        instancia TEXT NOT NULL DEFAULT 'grscan',
        webhook_token TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'nao_configurado',
        numero TEXT NOT NULL DEFAULT '',
        perfil TEXT NOT NULL DEFAULT '',
        qr TEXT NOT NULL DEFAULT '',
        erro TEXT NOT NULL DEFAULT '',
        rotina_em TEXT NOT NULL DEFAULT '',
        atualizado_em TEXT NOT NULL DEFAULT ''
    );
    CREATE TABLE IF NOT EXISTS wa_conversas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        numero TEXT NOT NULL UNIQUE,
        nome_whats TEXT NOT NULL DEFAULT '',
        clinica_id INTEGER REFERENCES clinicas(id) ON DELETE SET NULL,
        dentista_id INTEGER REFERENCES dentistas(id) ON DELETE SET NULL,
        ultima_em TEXT NOT NULL DEFAULT '',
        ultima_texto TEXT NOT NULL DEFAULT '',
        nao_lidas INTEGER NOT NULL DEFAULT 0,
        criado_em TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS wa_conversas_ultima ON wa_conversas(ultima_em);
    CREATE TABLE IF NOT EXISTS wa_mensagens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        conversa_id INTEGER NOT NULL REFERENCES wa_conversas(id) ON DELETE CASCADE,
        direcao TEXT NOT NULL,
        tipo TEXT NOT NULL DEFAULT 'texto',
        texto TEXT NOT NULL DEFAULT '',
        arquivo_nome TEXT NOT NULL DEFAULT '',
        provider_id TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'fila',
        erro TEXT NOT NULL DEFAULT '',
        tentativas INTEGER NOT NULL DEFAULT 0,
        gatilho TEXT NOT NULL DEFAULT 'manual',
        atendimento_id INTEGER REFERENCES atendimentos(id) ON DELETE SET NULL,
        admin_id INTEGER REFERENCES admins(id),
        criado_em TEXT NOT NULL,
        atualizado_em TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS wa_mensagens_conversa ON wa_mensagens(conversa_id, id);
    CREATE INDEX IF NOT EXISTS wa_mensagens_provider ON wa_mensagens(provider_id);
    CREATE INDEX IF NOT EXISTS wa_mensagens_atendimento ON wa_mensagens(atendimento_id);
    CREATE INDEX IF NOT EXISTS wa_mensagens_status ON wa_mensagens(status);
    CREATE TABLE IF NOT EXISTS wa_modelos (
        gatilho TEXT PRIMARY KEY,
        ligado INTEGER NOT NULL DEFAULT 1,
        texto TEXT NOT NULL
    );
    ");
    // B3: Asaas (cobranças, assinaturas, nota fiscal)
    db_ddl($pdo, "
    CREATE TABLE IF NOT EXISTS asaas_config (
        id INTEGER PRIMARY KEY CHECK (id = 1),
        chave_cifrada TEXT NOT NULL DEFAULT '',
        chave_fim TEXT NOT NULL DEFAULT '',
        ambiente TEXT NOT NULL DEFAULT 'producao',
        webhook_token TEXT NOT NULL DEFAULT '',
        webhook_id TEXT NOT NULL DEFAULT '',
        webhook_erro TEXT NOT NULL DEFAULT '',
        conta TEXT NOT NULL DEFAULT '',
        nf_auto INTEGER NOT NULL DEFAULT 1,
        nf_servico_id TEXT NOT NULL DEFAULT '',
        nf_servico_codigo TEXT NOT NULL DEFAULT '',
        nf_servico_nome TEXT NOT NULL DEFAULT '',
        nf_descricao TEXT NOT NULL DEFAULT '',
        nf_iss REAL NOT NULL DEFAULT 6,
        rotina_em TEXT NOT NULL DEFAULT '',
        atualizado_em TEXT NOT NULL DEFAULT ''
    );
    CREATE TABLE IF NOT EXISTS asaas_eventos (
        evento_id TEXT PRIMARY KEY,
        evento TEXT NOT NULL,
        recebido_em TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS assinaturas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        clinica_id INTEGER NOT NULL REFERENCES clinicas(id),
        asaas_id TEXT,
        descricao TEXT NOT NULL DEFAULT '',
        valor_centavos INTEGER NOT NULL,
        forma TEXT NOT NULL DEFAULT 'UNDEFINED',
        dia INTEGER NOT NULL DEFAULT 10,
        inicio TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'ativa',
        criado_por INTEGER REFERENCES admins(id),
        criado_em TEXT NOT NULL,
        cancelada_em TEXT
    );
    CREATE UNIQUE INDEX IF NOT EXISTS assinaturas_asaas ON assinaturas(asaas_id) WHERE asaas_id IS NOT NULL;
    CREATE TABLE IF NOT EXISTS cobrancas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        asaas_id TEXT,
        clinica_id INTEGER NOT NULL REFERENCES clinicas(id),
        atendimento_id INTEGER REFERENCES atendimentos(id) ON DELETE SET NULL,
        assinatura_id INTEGER REFERENCES assinaturas(id),
        descricao TEXT NOT NULL DEFAULT '',
        valor_centavos INTEGER NOT NULL,
        forma TEXT NOT NULL DEFAULT 'UNDEFINED',
        vencimento TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'PENDING',
        link TEXT NOT NULL DEFAULT '',
        boleto_url TEXT NOT NULL DEFAULT '',
        pago_em TEXT,
        nf_id TEXT NOT NULL DEFAULT '',
        nf_status TEXT NOT NULL DEFAULT '',
        nf_numero TEXT NOT NULL DEFAULT '',
        nf_pdf TEXT NOT NULL DEFAULT '',
        nf_xml TEXT NOT NULL DEFAULT '',
        nf_erro TEXT NOT NULL DEFAULT '',
        wa_enviado_em TEXT,
        criado_por INTEGER REFERENCES admins(id),
        criado_em TEXT NOT NULL,
        atualizado_em TEXT NOT NULL
    );
    CREATE UNIQUE INDEX IF NOT EXISTS cobrancas_asaas ON cobrancas(asaas_id) WHERE asaas_id IS NOT NULL;
    CREATE INDEX IF NOT EXISTS cobrancas_clinica ON cobrancas(clinica_id);
    CREATE INDEX IF NOT EXISTS cobrancas_atendimento ON cobrancas(atendimento_id);
    CREATE INDEX IF NOT EXISTS cobrancas_status ON cobrancas(status);
    ");
    $cols = db_colunas($pdo, 'clinicas');
    if (!in_array('asaas_cliente_id', $cols, true)) db_coluna_garantir($pdo, 'clinicas', 'asaas_cliente_id', "TEXT NOT NULL DEFAULT ''");
    // Recuperação de senha do painel: link de uso único por e-mail (guarda só o hash do código)
    db_ddl($pdo, "CREATE TABLE IF NOT EXISTS senha_recuperacao (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        admin_id INTEGER NOT NULL REFERENCES admins(id),
        token_hash TEXT NOT NULL UNIQUE,
        expira_em INTEGER NOT NULL,
        usado_em TEXT,
        criado_em TEXT NOT NULL
    )");
    // IA de resposta no WhatsApp (atendente virtual): configuração, uso e estado por conversa
    db_ddl($pdo, "CREATE TABLE IF NOT EXISTS ia_config (
        id INTEGER PRIMARY KEY CHECK (id = 1),
        chave_cifrada TEXT NOT NULL DEFAULT '',
        chave_fim TEXT NOT NULL DEFAULT '',
        modelo TEXT NOT NULL DEFAULT '',
        ligado INTEGER NOT NULL DEFAULT 0,
        nome TEXT NOT NULL DEFAULT 'Ana',
        ritmo TEXT NOT NULL DEFAULT 'natural',
        pausa_horas INTEGER NOT NULL DEFAULT 12,
        so_fora_horario INTEGER NOT NULL DEFAULT 0,
        instrucoes TEXT NOT NULL DEFAULT '',
        atualizado_em TEXT NOT NULL DEFAULT ''
    )");
    $pdo->exec("INSERT OR IGNORE INTO ia_config (id) VALUES (1)");
    db_ddl($pdo, "CREATE TABLE IF NOT EXISTS ia_uso (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        conversa_id INTEGER,
        resultado TEXT NOT NULL,
        detalhe TEXT NOT NULL DEFAULT '',
        tokens_entrada INTEGER NOT NULL DEFAULT 0,
        tokens_saida INTEGER NOT NULL DEFAULT 0,
        ms INTEGER NOT NULL DEFAULT 0,
        criado_em TEXT NOT NULL
    )");
    // Portal das clínicas (B4): pessoas de cada clínica, links de convite/nova senha e códigos de entrada
    db_ddl($pdo, "
    CREATE TABLE IF NOT EXISTS portal_usuarios (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        clinica_id INTEGER NOT NULL REFERENCES clinicas(id),
        nome TEXT NOT NULL,
        email TEXT NOT NULL DEFAULT '',
        celular TEXT NOT NULL DEFAULT '',
        papel TEXT NOT NULL DEFAULT 'secretaria',
        dentista_id INTEGER REFERENCES dentistas(id),
        senha_hash TEXT NOT NULL DEFAULT '',
        ativo INTEGER NOT NULL DEFAULT 1,
        avisos_email TEXT NOT NULL DEFAULT 'nao',
        visto_ate TEXT NOT NULL DEFAULT '',
        ultimo_acesso TEXT NOT NULL DEFAULT '',
        convidado_por TEXT NOT NULL DEFAULT '',
        criado_em TEXT NOT NULL,
        excluido_em TEXT
    );
    CREATE INDEX IF NOT EXISTS portal_usuarios_clinica ON portal_usuarios(clinica_id);
    CREATE INDEX IF NOT EXISTS portal_usuarios_email ON portal_usuarios(email);
    CREATE INDEX IF NOT EXISTS portal_usuarios_celular ON portal_usuarios(celular);
    CREATE TABLE IF NOT EXISTS portal_links (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        usuario_id INTEGER NOT NULL REFERENCES portal_usuarios(id),
        tipo TEXT NOT NULL,
        token_hash TEXT NOT NULL UNIQUE,
        expira_em INTEGER NOT NULL,
        usado_em TEXT,
        criado_em TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS portal_codigos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        usuario_id INTEGER NOT NULL REFERENCES portal_usuarios(id),
        codigo_hash TEXT NOT NULL,
        canal TEXT NOT NULL,
        expira_em INTEGER NOT NULL,
        tentativas INTEGER NOT NULL DEFAULT 0,
        usado_em TEXT,
        criado_em TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS portal_codigos_usuario ON portal_codigos(usuario_id);
    CREATE TABLE IF NOT EXISTS portal_novidades (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        clinica_id INTEGER NOT NULL REFERENCES clinicas(id),
        atendimento_id INTEGER REFERENCES atendimentos(id) ON DELETE SET NULL,
        dentista_id INTEGER REFERENCES dentistas(id),
        tipo TEXT NOT NULL DEFAULT 'caso',
        texto TEXT NOT NULL,
        link TEXT NOT NULL DEFAULT '',
        criado_em TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS portal_novidades_clinica ON portal_novidades(clinica_id, criado_em);
    ");
    $cols = db_colunas($pdo, 'wa_conversas');
    foreach (['ia_estado' => "TEXT NOT NULL DEFAULT 'ativa'", 'ia_motivo' => "TEXT NOT NULL DEFAULT ''", 'ia_pausa_ate' => "TEXT NOT NULL DEFAULT ''",
        'ia_trava_em' => "TEXT NOT NULL DEFAULT ''", 'ia_seguidas' => 'INTEGER NOT NULL DEFAULT 0'] as $col => $tipo)
        if (!in_array($col, $cols, true)) db_coluna_garantir($pdo, 'wa_conversas', $col, $tipo);
    $cols = db_colunas($pdo, 'clinicas');
    // Clínicas: pessoa física/jurídica e endereço completo (CEP) para a nota fiscal
    foreach (['pessoa', 'cep', 'numero', 'complemento', 'bairro', 'uf'] as $col)
        if (!in_array($col, $cols, true)) db_coluna_garantir($pdo, 'clinicas', $col, "TEXT NOT NULL DEFAULT ''");
    if (!in_array('pessoa', $cols, true)) $pdo->exec("UPDATE clinicas SET pessoa = CASE WHEN length(documento) = 11 THEN 'PF' ELSE 'PJ' END");
    // Cobranças: nota fiscal em PDF guardada pelo painel (emitida fora do Asaas) e quando foi enviada
    $cols = db_colunas($pdo, 'cobrancas');
    foreach (['nf_arquivo', 'nf_enviada_em'] as $col)
        if (!in_array($col, $cols, true)) db_coluna_garantir($pdo, 'cobrancas', $col, "TEXT NOT NULL DEFAULT ''");
    // Atendimentos: ids dos eventos criados no Google Agenda (JSON)
    if (!in_array('google_eventos', db_colunas($pdo, 'atendimentos'), true)) db_coluna_garantir($pdo, 'atendimentos', 'google_eventos', "TEXT NOT NULL DEFAULT ''");
    // Laboratórios: endereço
    $cols = db_colunas($pdo, 'laboratorios');
    if (!in_array('endereco', $cols, true)) db_coluna_garantir($pdo, 'laboratorios', 'endereco', "TEXT NOT NULL DEFAULT ''");
    // Laboratórios: endereço em partes (guia do motoboy) e contato
    foreach (['cep', 'numero', 'complemento', 'bairro', 'cidade', 'uf', 'contato'] as $col)
        if (!in_array($col, $cols, true)) db_coluna_garantir($pdo, 'laboratorios', $col, "TEXT NOT NULL DEFAULT ''");
    // Atendimentos: descrição do valor nas guias (vazio = gerada sozinha)
    if (!in_array('valor_descricao', db_colunas($pdo, 'atendimentos'), true)) db_coluna_garantir($pdo, 'atendimentos', 'valor_descricao', "TEXT NOT NULL DEFAULT ''");
    // Guias e comprovantes em PDF: cópia dos dados no momento da geração (dados_json) e código de rastreio do QR
    db_ddl($pdo, "CREATE TABLE IF NOT EXISTS guias (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        codigo TEXT NOT NULL UNIQUE,
        tipo TEXT NOT NULL,
        clinica_id INTEGER NOT NULL REFERENCES clinicas(id),
        atendimento_id INTEGER REFERENCES atendimentos(id) ON DELETE SET NULL,
        dentista_id INTEGER REFERENCES dentistas(id) ON DELETE SET NULL,
        situacao TEXT NOT NULL DEFAULT 'valida',
        substituida_por INTEGER,
        dados_json TEXT NOT NULL,
        arquivo TEXT NOT NULL DEFAULT '',
        criado_por INTEGER REFERENCES admins(id),
        criado_em TEXT NOT NULL,
        enviada_em TEXT,
        enviada_para TEXT NOT NULL DEFAULT ''
    )");
    db_ddl($pdo, 'CREATE INDEX IF NOT EXISTS guias_atendimento ON guias(atendimento_id)');
    db_ddl($pdo, 'CREATE INDEX IF NOT EXISTS guias_clinica ON guias(clinica_id)');
    // Guias: dados da GR Scan e textos fixos (uma linha só; sem linha = valores-padrão)
    db_ddl($pdo, "CREATE TABLE IF NOT EXISTS guias_config (
        id INTEGER PRIMARY KEY,
        empresa TEXT NOT NULL DEFAULT '', descricao TEXT NOT NULL DEFAULT '', telefone TEXT NOT NULL DEFAULT '', site TEXT NOT NULL DEFAULT '',
        documento TEXT NOT NULL DEFAULT '', endereco TEXT NOT NULL DEFAULT '', aviso_agendamento TEXT NOT NULL DEFAULT '', texto_recebimento TEXT NOT NULL DEFAULT '',
        atualizado_em TEXT NOT NULL DEFAULT '')");
    db_sementes($pdo);
    // Lixeira: cada item excluído guarda quando e em qual exclusão (para restaurar tudo que saiu junto)
    foreach (['orcamentos', 'atendimentos', 'clinicas', 'dentistas', 'laboratorios'] as $t) {
        $cols = db_colunas($pdo, $t);
        if (!in_array('excluido_em', $cols, true)) {
            db_coluna_garantir($pdo, $t, 'excluido_em', 'TEXT');
            db_coluna_garantir($pdo, $t, 'exclusao_id', 'INTEGER');
        }
    }
}

/* Dados iniciais aplicados uma única vez por banco (ex.: laboratórios conectados no myiTero) */
function db_sementes(PDO $pdo): void {
    db_ddl($pdo, 'CREATE TABLE IF NOT EXISTS sementes (nome TEXT PRIMARY KEY, aplicado_em TEXT NOT NULL)');
    if (getenv('GRSCAN_SEM_SEMENTES') || !empty($GLOBALS['__sem_sementes'])) return;
    $semente = 'laboratorios-itero-2026-12';
    $st = $pdo->prepare('SELECT 1 FROM sementes WHERE nome = ?'); $st->execute([$semente]);
    if ($st->fetchColumn()) return;
    $labs = [
        ['Indent Lab de Prótese Dentária', '552126718077', 'robson@indentlab.com.br', 'R. Passo da Pátria, 264 — Jardim Vinte e Cinco de Agosto, Duque de Caxias/RJ — CEP 25071-220'],
        ['Mr Laboratorio de Protese Dentaria', '552422310861', 'mrdigital3d@hotmail.com', 'Vl. Macedo, 132 — Centro, Petrópolis/RJ — CEP 25620-130'],
        ['Dias Smile Digital Ltda', '5521964376260', 'diassmiledigital.lab@gmail.com', 'R. Conde de Porto Alegre, 477, sl. 214 (Edif. Tower Medical Center) — Jardim Vinte e Cinco de Agosto, Duque de Caxias/RJ — CEP 25070-350'],
    ];
    $existe = $pdo->prepare('SELECT 1 FROM laboratorios WHERE lower(email) = lower(?) OR lower(nome) = lower(?)');
    $ins = $pdo->prepare("INSERT INTO laboratorios (nome, telefone, email, endereco, obs) VALUES (?, ?, ?, ?, 'Conectado no myiTero.')");
    foreach ($labs as $l) {
        $existe->execute([$l[2], $l[0]]);
        if (!$existe->fetchColumn()) $ins->execute($l);
    }
    $pdo->prepare('INSERT INTO sementes (nome, aplicado_em) VALUES (?, ?)')->execute([$semente, date('Y-m-d H:i:s')]);
}

function agora(): string { return date('Y-m-d H:i:s'); }

function json_enc($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

/* Inteiro estrito: aceita int, ou string só de dígitos (com sinal opcional); senão null */
function inteiro_ou_null($v): ?int {
    if (is_int($v)) return $v;
    if (is_string($v) && preg_match('/^-?\d{1,9}$/', trim($v))) return (int)$v;
    if (is_float($v) && floor($v) === $v && abs($v) < 1e9) return (int)$v;
    return null;
}
