<?php
/* Ver em 3D pelo link público: /arquivos/ver.php?t=<código>. Mesmo código e mesma validade do link de download. */
require __DIR__ . '/../app/visualizador.php';
$codigo = (string)($_GET['t'] ?? '');
[$l] = link_validar($codigo);
if (!$l) { header('Location: ./?t=' . rawurlencode($codigo), true, 303); exit; } // a página do link explica se venceu
$arquivos = arquivos_do_atendimento((int)$l['atendimento_id']);
if (isset($_GET['f'])) ver_enviar($arquivos, (int)$_GET['f']);
$t = rawurlencode($codigo);
ver_pagina($arquivos, fn(int $id) => "ver.php?t=$t&f=$id", 'Escaneamento em 3D', 'Atendimento ' . $l['numero'] . ' · ' . data_br($l['data_hora']), "./?t=$t");
