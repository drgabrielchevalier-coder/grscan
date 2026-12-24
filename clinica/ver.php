<?php
/* Portal: ver o caso em 3D. Só abre caso da própria clínica (mesma conferência de caso.php). */
require __DIR__ . '/../app/portal-layout.php';
require_once __DIR__ . '/../app/visualizador.php';
$u = portal_exigir();
$a = portal_caso((int)($_GET['id'] ?? 0), portal_clinica_id(), portal_dentista_id());
if (!$a) portal_404($u);
$id = (int)$a['id'];
$arquivos = arquivos_do_atendimento($id);
if (isset($_GET['f'])) ver_enviar($arquivos, (int)$_GET['f']);
ver_pagina($arquivos, fn(int $f) => "ver.php?id=$id&f=$f", 'Escaneamento em 3D', 'Caso ' . $a['numero'] . ' · ' . data_br($a['data_hora']), "caso.php?id=$id");
