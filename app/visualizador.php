<?php
/* Ver em 3D: tela usada pelo link público (/arquivos/ver.php) e pelo portal (/clinica/ver.php).
   Quem chama confere o acesso antes. O arquivo é montado no aparelho de quem abre. */
declare(strict_types=1);
require_once __DIR__ . '/arquivos.php';

const VER_VERSAO = '2';
const VER_EXTENSOES = ['stl', 'ply', 'obj', 'zip'];

function ver_arquivos_3d(array $arquivos): array {
    return array_values(array_filter($arquivos, fn($f) => in_array(arquivo_extensao((string)$f['nome']), VER_EXTENSOES, true)));
}

/* Manda um arquivo pra tela 3D. Não conta como download: a pessoa só está olhando. */
function ver_enviar(array $arquivos, int $id): void {
    foreach (ver_arquivos_3d($arquivos) as $f) {
        if ((int)$f['id'] === $id) { header('X-Robots-Tag: noindex, nofollow'); arquivo_enviar($f); exit; }
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Arquivo indisponível.');
}

/* $url recebe o id do arquivo e devolve o endereço dele */
function ver_pagina(array $arquivos, callable $url, string $titulo, string $sub, string $voltar): void {
    $lista = array_map(fn($f) => ['nome' => (string)$f['nome'], 'tam' => (int)$f['tamanho'], 'url' => $url((int)$f['id'])], ver_arquivos_3d($arquivos));
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store, max-age=0');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' blob:; connect-src 'self'; font-src 'self'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'");
    ?><!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="referrer" content="no-referrer">
  <meta name="theme-color" content="#ffffff">
  <title>Ver em 3D · GR Scan</title>
  <link rel="icon" href="../assets/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="../visualizador/ver.css?v=<?= VER_VERSAO ?>">
</head>
<body>
<div id="ver" data-config="<?= h(json_encode(['arquivos' => $lista], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)) ?>">
  <header class="topo">
    <img src="../assets/simbolo-fundo-branco.png" alt="GR Scan" width="32">
    <div><h1><?= h($titulo) ?></h1><p><?= h($sub) ?></p></div>
    <a class="voltar" href="<?= h($voltar) ?>">Voltar</a>
  </header>
<?php ver_miolo(); ?>
</div>
<script src="../visualizador/ver.js?v=<?= VER_VERSAO ?>"></script>
</body>
</html>
<?php
}

function ver_miolo(): void { ?>
  <main id="palco">
    <canvas id="tela" aria-label="Modelo 3D do escaneamento. Arraste pra girar."></canvas>
    <canvas id="regua" aria-hidden="true"></canvas>
    <div id="medida" role="status" hidden><span id="medida-dica"></span><button type="button" id="medida-limpar" hidden>Apagar</button></div>
    <div id="recado" role="status" hidden></div>
    <nav id="vistas" aria-label="Vistas"></nav>
    <section id="painel" aria-labelledby="painel-titulo" hidden>
      <div class="painel-topo"><h2 id="painel-titulo">Peças</h2><button type="button" class="x" id="painel-fechar" aria-label="Fechar">×</button></div>
      <ul id="lista"></ul>
      <p class="dica">Arraste a barra pra deixar a peça transparente.</p>
    </section>
    <div id="espera" role="status">
      <strong id="espera-titulo">Abrindo o 3D</strong><span id="espera-detalhe"></span>
      <progress id="espera-barra" max="1" value="0" aria-label="Carregando" hidden></progress>
      <button type="button" id="espera-abrir" hidden>Abrir em 3D</button>
    </div>
  </main>
  <div class="barra" role="toolbar" aria-label="Ferramentas">
    <button type="button" id="btn-pecas" aria-expanded="false" aria-controls="painel"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Z M3 12.500l9 5 9-5 M3 17l9 5 9-5"/></svg>Peças</button>
    <button type="button" id="btn-medir" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 16 13-13 5 5L8 21l-5-5Z M7 12l2 2 M10 9l3 3 M13 6l2 2"/></svg>Medir</button>
    <button type="button" id="btn-centro"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9V4h5 M15 4h5v5 M20 15v5h-5 M9 20H4v-5 M12 10.500a1.500 1.500 0 1 0 0 3 1.500 1.500 0 0 0 0-3Z"/></svg>Centralizar</button>
    <button type="button" id="btn-foto"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4V8Z M12 10a3.500 3.500 0 1 0 0 7 3.500 3.500 0 0 0 0-7Z"/></svg>Foto</button>
  </div>
<?php }
