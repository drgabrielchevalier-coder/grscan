<?php
/* Layout do portal das clínicas: a mesma barra lateral do painel (classes e comportamento), com o visual premium
   (clinica/portal.css). Telas de entrada (login, convite, nova senha) com fundo escuro em movimento. */
declare(strict_types=1);
require_once __DIR__ . '/painel.php';   // aviso(), brl_painel()
require_once __DIR__ . '/portal.php';

const PORTAL_CSS_V = 6;
const PORTAL_JS_V = 4;
const PORTAL_CLARO_V = 1; // visual claro, por cima do portal.css

function portal_icone(string $n): string {
    $d = [
        'inicio' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/>',
        'casos' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12h6M9 16h4"/>',
        'pedir' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M12 13v5M9.5 15.5h5"/>',
        'financeiro' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h4"/>',
        'clinica' => '<path d="M4 21V7l8-4 8 4v14"/><path d="M10 21v-5h4v5M12 8v4M10 10h4"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'sair' => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/>',
        'sino' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'wa' => '<path d="M4 20l1.3-4A8 8 0 1 1 8 19z"/>',
        'avisos' => '<path d="M4 6h16v12H4z"/><path d="M4 7l8 6 8-6"/>',
        'baixar' => '<path d="M12 4v12M7 11l5 5 5-5M4 20h16"/>',
        'enviar' => '<path d="M21 3L10 14M21 3l-7 18-4-7-7-4z"/>',
    ][$n] ?? '';
    return '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>';
}

/* Itens do menu: [arquivo, nome, ícone, papéis (vazio = todos), pronto?] */
function portal_menu(): array {
    return [
        ['index.php', 'Início', 'inicio', [], true],
        ['casos.php', 'Casos', 'casos', [], true],
        ['pedir.php', 'Pedir escaneamento', 'pedir', [], true],
        ['financeiro.php', 'Financeiro', 'financeiro', ['responsavel', 'secretaria'], true],
        ['equipe.php', 'Clínica e equipe', 'clinica', ['responsavel'], true],
    ];
}

function portal_ambiente(): string {
    return '<div class="ambiente" aria-hidden="true"><div class="grade"></div><span class="orbe orbe-a"></span><span class="orbe orbe-b"></span>'
        . '<span class="orbe orbe-c"></span><span class="orbita orbita-a"></span><span class="orbita orbita-b"></span></div>';
}

function portal_cabeca(string $titulo, string $classe): void {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
       . '<meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="' . '#f5f6f8' . '">'
       . '<title>' . h($titulo) . ' · Portal GR Scan</title>'
       . '<link rel="icon" href="../assets/favicon.svg" type="image/svg+xml">'
       . '<link rel="stylesheet" href="../admin/painel.css?v=18">'
       . '<link rel="stylesheet" href="portal.css?v=' . PORTAL_CSS_V . '">'
       . '<link rel="stylesheet" href="portal-claro.css?v=' . PORTAL_CLARO_V . '">'
       . '</head><body class="' . $classe . '">' . portal_ambiente();
}

/* Página interna, com barra lateral */
function portal_inicio(string $titulo, array $u): void {
    portal_cabeca($titulo, 'com-menu portal');
    $atual = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($atual === 'caso.php') $atual = 'casos.php';
    $novas = portal_novidades_novas($u);
    $nav = ''; $atalhos = [];
    foreach (portal_menu() as [$arq, $nome, $ico, $papeis, $pronto]) {
        if ($papeis && !in_array($u['papel'], $papeis, true)) continue;
        $ativo = $arq === $atual;
        $nav .= $pronto
            ? '<a class="nav-item' . ($ativo ? ' ativo' : '') . '" href="' . $arq . '"' . ($ativo ? ' aria-current="page"' : '') . '>' . portal_icone($ico) . '<span>' . $nome . '</span></a>'
            : '<span class="nav-item nav-item--breve" title="Chega nas próximas versões">' . portal_icone($ico) . '<span>' . $nome . '</span><span class="breve">em breve</span></span>';
        if (in_array($arq, ['index.php', 'casos.php', 'pedir.php', 'financeiro.php'], true))
            $atalhos[] = [$arq, $arq === 'pedir.php' ? 'Pedir' : $nome, $ico, $pronto, $ativo];
    }
    $partes = preg_split('/\s+/', trim($u['nome'])) ?: ['?'];
    $ini = mb_strtoupper(mb_substr($partes[0], 0, 1) . (count($partes) > 1 ? mb_substr(end($partes), 0, 1) : ''));
    $DIAS = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
    $barra = '';
    foreach ($atalhos as [$arq, $nome, $ico, $pronto, $ativo])
        $barra .= $pronto ? '<a class="' . trim(($ativo ? 'ativo ' : '') . ($arq === 'pedir.php' ? 'mais' : '')) . '" href="' . $arq . '">' . portal_icone($ico) . '<span>' . $nome . '</span></a>'
                          : '<span class="atalho-breve' . ($arq === 'pedir.php' ? ' mais' : '') . '" title="em breve">' . portal_icone($ico) . '<span>' . $nome . '</span></span>';
    $barra .= '<label for="menu-aberto">' . portal_icone('menu') . '<span>Mais</span></label>';
    echo '<input type="checkbox" id="menu-aberto" class="menu-aberto" aria-hidden="true" tabindex="-1">'
       . '<aside class="sidebar" id="sidebar" aria-label="Menu do portal">'
       . '<a class="brand" href="index.php"><img src="../assets/logo.svg" alt="" width="36" height="33"><span>GR Scan<small>portal da clínica</small></span></a>'
       . '<div class="workspace"><span class="workspace-icon">' . portal_icone('clinica') . '</span><div><strong id="portal-clinica">' . h($u['clinica_nome']) . '</strong><small>' . h($u['clinica_cidade'] ?: 'Clínica parceira') . '</small></div><span class="status-dot" title="Acesso ativo"></span></div>'
       . '<div class="nav-caption">NAVEGAÇÃO</div><nav aria-label="Portal">' . $nav . '</nav>'
       . '<div class="sidebar-bottom"><div class="sidebar-links">'
       . '<a class="sidebar-link" href="https://wa.me/5521992114630" target="_blank" rel="noopener">' . portal_icone('wa') . 'Falar com a GR Scan</a>'
       . '<form method="post" action="sair.php" class="sair-form">' . portal_csrf_campo() . '<button type="submit" class="sidebar-link sair" id="portal-sair">' . portal_icone('sair') . 'Sair</button></form></div>'
       . '<div class="profile"><span class="avatar">' . h($ini) . '</span><div><strong class="quem" id="portal-quem">' . h($u['nome']) . '</strong><small id="portal-papel">' . h(PORTAL_PAPEIS[$u['papel']]) . '</small></div></div>'
       . '</div></aside>'
       . '<label for="menu-aberto" class="menu-fundo" aria-hidden="true"></label>'
       . '<div class="app-shell"><header class="topbar"><div class="breadcrumb">'
       . '<label for="menu-aberto" class="icon-button mobile-menu" aria-label="Abrir menu">' . portal_icone('menu') . '</label>'
       . '<span>Portal</span><span class="sep">/</span><strong>' . h($titulo) . '</strong></div>'
       . '<div class="topbar-right"><a class="sino" id="portal-sino" href="novidades.php" title="Novidades" aria-label="Novidades' . ($novas ? ' (' . $novas . ' novas)' : '') . '">' . portal_icone('sino') . ($novas ? '<b>' . ($novas > 9 ? '9+' : $novas) . '</b>' : '') . '</a><span class="hoje">' . $DIAS[(int)date('w')] . ', ' . date('d/m/Y') . '</span>'
       . '<span class="top-avatar" title="' . h($u['nome']) . '">' . h($ini) . '</span></div></header>'
       . '<main class="conteudo" id="main">';
    $GLOBALS['__portal_barra'] = '<nav class="atalhos" aria-label="Atalhos">' . $barra . '</nav>';
}

function portal_fim(): void {
    echo '</main>' . ($GLOBALS['__portal_barra'] ?? '')
       . '<footer class="rodape">GR Scan <span>•</span> escaneamento intraoral iTero</footer></div>'
       . '<script src="portal.js?v=' . PORTAL_JS_V . '"></script></body></html>';
}

/* Telas de entrada: fundo escuro, cartão claro */
function portal_inicio_entrada(string $titulo): void {
    portal_cabeca($titulo, 'entrada login-escuro');
    echo '<main class="entrada-centro"><div class="login">'
       . '<a class="brand" href="../"><img src="../assets/logo.svg" width="38" height="35" alt=""><div>GR Scan<small>portal da clínica</small></div></a>';
}

function portal_fim_entrada(): void {
    echo '</div><p class="login-rodape">Ainda não tem acesso? Peça à GR Scan pelo <a href="https://wa.me/5521992114630" rel="noopener">WhatsApp</a>.</p>'
       . '<p class="login-rodape"><a href="../entrar/">← Área restrita</a></p></main>'
       . '<script src="portal.js?v=' . PORTAL_JS_V . '"></script></body></html>';
}

function portal_status(string $s): string {
    return '<span class="ag-status ag-st--' . h($s) . '">' . h(ATD_STATUS[$s] ?? $s) . '</span>';
}
