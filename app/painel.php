<?php
/* Layout das páginas do painel administrativo */
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

/* Ícones da barra lateral (traço simples, herdam a cor do texto) */
function icone(string $n): string {
    $d = [
        'inicio' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/>',
        'agenda' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'atendimentos' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12h6M9 16h4"/>',
        'clinicas' => '<path d="M4 21V7l8-4 8 4v14"/><path d="M10 21v-5h4v5M12 8v4M10 10h4"/>',
        'laboratorios' => '<path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3"/>',
        'orcamentos' => '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h5"/>',
        'precos' => '<path d="M3 12l9-9h8v8l-9 9z"/><circle cx="15.5" cy="8.5" r="1.5"/>',
        'historico' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'admins' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6 6 0 0 1 3.5 6"/>',
        'operacao' => '<path d="M4 6h16M4 12h16M4 18h10"/>',
        'comercial' => '<path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/>',
        'sistema' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
        'integracoes' => '<path d="M8 12h8M9 7H6a5 5 0 0 0 0 10h3M15 7h3a5 5 0 0 1 0 10h-3"/>',
        'site' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'sair' => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/>',
        'upload' => '<path d="M12 16V4M7 9l5-5 5 5M4 16v4h16v-4"/>',
    ][$n] ?? '';
    return '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>';
}

function painel_inicio(string $titulo, ?array $admin = null): void {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<meta name="robots" content="noindex, nofollow">'
       . '<title>' . h($titulo) . ' · Painel GR Scan</title>'
       . '<link rel="icon" href="../assets/favicon.svg" type="image/svg+xml">'
       . '<link rel="stylesheet" href="painel.css?v=19">'
       . '</head><body' . ($admin ? ' class="com-menu"' : '') . '>';
    if (!$admin) {
        // Login e instalação: sem menu
        echo '<header class="topo"><a class="marca" href="index.php"><img src="../assets/logo.svg" alt="" width="34" height="31"><span>GR Scan <small>painel</small></span></a></header><main class="conteudo">';
        return;
    }
    $GLOBALS['__com_menu'] = true;
    // WhatsApp: não lidas no menu e rotina (fila/lembretes) se o cron não rodou nos últimos 10 min
    $naoLidas = 0;
    try {
        require_once __DIR__ . '/whatsapp.php';
        $naoLidas = wa_nao_lidas_total();
        if (wa_configurado() && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'whatsapp-config.php') wa_rotina();
    } catch (Throwable $e) { error_log('GR Scan rotina WhatsApp: ' . $e->getMessage()); }
    // Asaas: confere cobranças em aberto se o cron não rodou nos últimos 30 min
    try {
        require_once __DIR__ . '/asaas.php';
        if (asaas_configurado() && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'asaas-config.php') asaas_rotina();
    } catch (Throwable $e) { error_log('GR Scan rotina Asaas: ' . $e->getMessage()); }
    $atual = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $master = !empty($admin['master']);
    $link = function (string $arq, string $nome, string $ico, bool $sub = true) use ($atual): string {
        $ativo = $arq === $atual;
        return '<a class="' . ($sub ? 'nav-subitem' : 'nav-item') . ($ativo ? ' ativo' : '') . '" href="' . $arq . '"' . ($ativo ? ' aria-current="page"' : '') . '>'
            . ($sub ? '<span class="nav-subdot"></span>' : icone($ico)) . '<span>' . $nome . '</span></a>';
    };
    $breve = fn(string $nome, string $etapa) => '<span class="nav-subitem nav-subitem--breve" title="Chega na etapa ' . $etapa . '"><span class="nav-subdot"></span><span>' . $nome . '</span><span class="breve">em breve</span></span>';
    $grupo = function (string $nome, string $ico, array $arqs, string $conteudo) use ($atual): string {
        $temAtivo = in_array($atual, $arqs, true);
        return '<details class="nav-group' . ($temAtivo ? ' tem-ativo' : '') . '"' . ($temAtivo || $nome === 'Operação' ? ' open' : '') . '>'
            . '<summary class="nav-item">' . icone($ico) . '<span>' . $nome . '</span><span class="nav-chevron" aria-hidden="true">⌄</span></summary>'
            . '<div class="nav-submenu">' . $conteudo . '</div></details>';
    };
    $nav = $link('index.php', 'Visão geral', 'inicio', false)
        . $grupo('Operação', 'operacao', ['agenda.php', 'atendimentos.php', 'clinicas.php', 'laboratorios.php', 'acessos.php'],
            $link('agenda.php', 'Agenda', '') . $link('atendimentos.php', 'Atendimentos', '') . $link('clinicas.php', 'Clínicas', '') . $link('laboratorios.php', 'Laboratórios', '') . $link('acessos.php', 'Acessos do portal', ''))
        . $grupo('Comercial', 'comercial', ['orcamentos.php', 'precos.php', 'historico.php', 'cobrancas.php'],
            $link('orcamentos.php', 'Orçamentos', '') . ($master ? $link('precos.php', 'Tabela de preços', '') : '') . $link('historico.php', 'Histórico de preços', '')
            . $link('cobrancas.php', 'Cobranças e NF', '') . $breve('Financeiro', 'B5'))
        . $grupo('Integrações', 'integracoes', ['whatsapp.php'], str_replace('<span>WhatsApp</span>', '<span>WhatsApp</span><span class="wa-badge" id="wa-nav-badge"' . ($naoLidas ? '' : ' hidden') . '>' . $naoLidas . '</span>', $link('whatsapp.php', 'WhatsApp', ''))
            . $breve('Estoque de componentes', 'B5'))
        . $grupo('Sistema', 'sistema', ['administradores.php', 'lixeira.php', 'whatsapp-config.php', 'asaas-config.php', 'banco.php', 'agenda-diagnostico.php', 'guias-config.php'], ($master ? $link('administradores.php', 'Administradores', '') . $link('whatsapp-config.php', 'WhatsApp · conexão', '') . $link('asaas-config.php', 'Asaas', '') . $link('banco.php', 'Banco de dados', '') . $link('guias-config.php', 'Guias', '') . $link('agenda-diagnostico.php', 'Diagnóstico da agenda', '') : '') . $link('lixeira.php', 'Lixeira', ''));
    $partes = preg_split('/\s+/', trim($admin['nome'])) ?: ['?'];
    $iniciais = mb_strtoupper(mb_substr($partes[0], 0, 1) . (count($partes) > 1 ? mb_substr(end($partes), 0, 1) : ''));
    $DIAS = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
    echo '<input type="checkbox" id="menu-aberto" class="menu-aberto" aria-hidden="true" tabindex="-1">'
       . '<aside class="sidebar" id="sidebar" aria-label="Menu do painel">'
       . '<a class="brand" href="index.php"><img src="../assets/logo.svg" alt="" width="36" height="33"><span>GR Scan<small>gestão</small></span></a>'
       . '<div class="workspace"><span class="workspace-icon">' . icone('agenda') . '</span><div><strong>GR Scan · iTero</strong><small>Rio de Janeiro e região</small></div><span class="status-dot" title="Sistema no ar"></span></div>'
       . '<div class="nav-caption">NAVEGAÇÃO</div><nav aria-label="Painel">' . $nav . '</nav>'
       . '<div class="sidebar-bottom"><div class="sidebar-links">'
       . '<a class="sidebar-link" href="../" target="_blank" rel="noopener">' . icone('site') . 'Ver o site</a>'
       . '<form method="post" action="sair.php" class="sair-form">' . csrf_campo() . '<button type="submit" class="sidebar-link sair">' . icone('sair') . 'Sair</button></form></div>'
       . '<div class="profile"><span class="avatar">' . h($iniciais) . '</span><div><strong class="quem">' . h($admin['nome']) . '</strong><small>' . ($master ? '<span class="selo-master">master</span>' : 'equipe') . '</small></div></div>'
       . '</div></aside>'
       . '<label for="menu-aberto" class="menu-fundo" aria-hidden="true"></label>'
       . '<div class="app-shell"><header class="topbar"><div class="breadcrumb">'
       . '<label for="menu-aberto" class="icon-button mobile-menu" aria-label="Abrir menu">' . icone('menu') . '</label>'
       . '<span>Painel</span><span class="sep">/</span><strong>' . h($titulo) . '</strong></div>'
       . '<div class="topbar-right"><span class="hoje">' . $DIAS[(int)date('w')] . ', ' . date('d/m/Y') . '</span><span class="top-avatar" title="' . h($admin['nome']) . '">' . h($iniciais) . '</span></div></header>'
       . '<main class="conteudo" id="main">';
    if (isset($_GET['excluido'])) { require_once __DIR__ . '/lixeira.php'; echo lixeira_aviso_desfazer((int)$_GET['excluido']); }
    if (isset($_GET['restaurado'])) echo aviso('Restaurado da lixeira.', 'ok');
}

function painel_fim(): void {
    echo '</main>';
    if (!empty($GLOBALS['__com_menu'])) echo '<footer class="rodape">GR Scan <span>•</span> escaneamento intraoral iTero</footer></div>';
    echo '<script src="painel.js?v=10"></script></body></html>';
}

function aviso(string $txt, string $tipo = 'erro'): string {
    return '<p class="aviso aviso--' . $tipo . '" role="' . ($tipo === 'erro' ? 'alert' : 'status') . '">' . h($txt) . '</p>';
}

function brl_painel(?int $c): string {
    return $c === null ? 'sob consulta' : 'R$ ' . number_format($c / 100, 2, ',', '.');
}
