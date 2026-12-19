<?php
require_once __DIR__ . '/../../app/arquivos.php';
db()->exec("INSERT INTO admins (email, nome, senha_hash, criado_em) VALUES ('t@t.test', 'Teste', 'x', '2026-01-01')");

[$cid] = clinica_salvar(['nome' => 'Clínica Alfa', 'telefone' => '21 98888-1111'], null, 1);
[$did] = dentista_salvar((int)$cid, ['nome' => 'Dr. Bruno', 'telefone' => '21 97777-2222'], null, 1);
[$atd] = atendimento_criar(['clinica_id' => $cid, 'dentista_id' => $did, 'data_hora' => '2026-12-15T10:00', 'paciente_ref' => 'J.P.',
    'itens' => [['dente' => '36', 'marca_implante' => 'Neodent', 'conexao' => 'GM', 'scan_body' => 'Neodent GM Scan Body', 'tibase' => 'Neodent GM TiBase']]], 1);
$atd = (int)$atd;

// Tipo e tamanho
afirmar(upload_iniciar($atd, 'caso.exe', 100, 1)[0] === null, 'envio: tipo não aceito é recusado');
afirmar(upload_iniciar($atd, 'caso.stl', ARQ_MAX_BYTES + 1, 1)[0] === null, 'envio: maior que 500 MB é recusado');
afirmar(upload_iniciar($atd, 'caso.stl', 0, 1)[0] === null, 'envio: arquivo vazio é recusado');
afirmar(upload_iniciar(999, 'caso.stl', 10, 1)[0] === null, 'envio: atendimento inexistente é recusado');
afirmar(arquivo_nome_limpo('../../etc/pa"ss<wd>.STL') === 'passwd.STL' && arquivo_extensao('X.STL') === 'stl', 'envio: nome limpo, sem pastas nem caracteres proibidos');

// Conteúdo real: assinatura conferida, não só a extensão
$tmp = tempnam(sys_get_temp_dir(), 'arq');
file_put_contents($tmp, '%PDF-1.7 teste'); afirmar(arquivo_conteudo_valido($tmp, 'pdf'), 'conteúdo: PDF verdadeiro é aceito');
file_put_contents($tmp, "MZ\x90\x00 programa"); afirmar(!arquivo_conteudo_valido($tmp, 'pdf') && !arquivo_conteudo_valido($tmp, 'stl'), 'conteúdo: programa .exe renomeado é recusado');
file_put_contents($tmp, "PK\x03\x04resto"); afirmar(arquivo_conteudo_valido($tmp, 'zip') && !arquivo_conteudo_valido($tmp, 'png'), 'conteúdo: zip verdadeiro aceito; zip com nome .png recusado');
file_put_contents($tmp, "\xFF\xD8\xFF\xE0jpg"); afirmar(arquivo_conteudo_valido($tmp, 'jpeg'), 'conteúdo: JPEG aceito');
file_put_contents($tmp, '<?php system($_GET["c"]);'); afirmar(!arquivo_conteudo_valido($tmp, 'obj'), 'conteúdo: script PHP com nome .obj recusado');
file_put_contents($tmp, "ply\nformat binary_little_endian 1.0\n"); afirmar(arquivo_conteudo_valido($tmp, 'ply'), 'conteúdo: PLY aceito');
unlink($tmp);
[$uidx] = upload_iniciar($atd, 'falso.pdf', 12, 1);
upload_parte($uidx, 0, 'nao e um pdf');
afirmar(upload_concluir($uidx, 1)[0] === null, 'envio: PDF falso é recusado ao concluir');

// Envio em 3 partes (2 MB + 2 MB + 1 MB)
$orig = substr_replace(random_bytes(5 * 1024 * 1024), "solid caso\n", 0, 11);
[$uid, $e] = upload_iniciar($atd, 'Arcada superior.stl', strlen($orig), 1);
afirmar($uid && !$e, 'envio: iniciado', $e);
$partes = str_split($orig, ARQ_PARTE_BYTES);
afirmar(upload_parte($uid, 1, $partes[1])[0] === false, 'envio: parte fora de ordem é recusada');
afirmar(upload_parte($uid, 0, $partes[0])[0] === true, 'envio: parte 0 aceita');
afirmar(upload_parte($uid, 0, $partes[0])[0] === true && upload_meta($uid)['recebido'] === ARQ_PARTE_BYTES, 'envio: reenviar a mesma parte não duplica');
afirmar(upload_parte($uid, 1, $partes[1])[0] === true, 'envio: parte 1 aceita');
afirmar(upload_concluir($uid, 1)[0] === null, 'envio: concluir incompleto é recusado');
afirmar(upload_parte($uid, 2, $partes[2] . 'x')[0] === false, 'envio: parte que passa do tamanho é recusada');
afirmar(upload_parte($uid, 2, $partes[2])[0] === true, 'envio: última parte aceita');
afirmar(upload_parte('../../x', 0, 'a')[0] === false, 'envio: id de envio inválido é recusado');
[$fid, $e] = upload_concluir($uid, 1);
$f = arquivo_por_id((int)$fid);
afirmar($fid && !$e && $f['nome'] === 'Arcada superior.stl' && (int)$f['tamanho'] === strlen($orig), 'envio: arquivo registrado', $e);
afirmar(file_get_contents(arquivo_caminho_completo($f)) === $orig && $f['sha256'] === hash('sha256', $orig), 'envio: arquivo montado igual ao original (sha256)');
afirmar(strpos($f['caminho'], 'Arcada') === false && preg_match('#^\d+/[a-f0-9]{24}\.stl$#', $f['caminho']), 'envio: no disco o nome é aleatório');
afirmar(substr($f['apagar_em'], 0, 10) === date('Y-m-d', time() + 90 * 86400), 'envio: apagado em 90 dias');
afirmar(!is_file(pasta_arquivos() . "/_partes/$uid.part") && !is_file(pasta_arquivos() . "/_partes/$uid.json"), 'envio: partes temporárias removidas');

// Link
atendimento_mudar_status($atd, 'confirmado', 1);
atendimento_mudar_status($atd, 'realizado', 1);
[$atd2] = atendimento_criar(['clinica_id' => $cid, 'data_hora' => '2026-12-16T10:00'], 1);
afirmar(link_gerar((int)$atd2, 1)[0] === null, 'link: sem arquivos não é gerado');
[$cod, $e] = link_gerar($atd, 1);
afirmar(is_string($cod) && preg_match('/^[A-Za-z0-9_-]{43}$/', $cod), 'link: código com 43 caracteres', $e);
afirmar(atendimento_por_id($atd)['status'] === 'arquivos_enviados', 'link: atendimento realizado passa a arquivos enviados');
$row = db()->query('SELECT * FROM links_download ORDER BY id DESC LIMIT 1')->fetch();
$dump = json_encode(db()->query('SELECT * FROM links_download')->fetchAll());
afirmar($row['codigo_hash'] === hash('sha256', $cod) && strpos($dump, $cod) === false, 'link: banco guarda só o hash, não o código');
[$l, $mot] = link_validar($cod);
afirmar($l && !$mot && (int)$l['atendimento_id'] === $atd && $l['clinica_nome'] === 'Clínica Alfa', 'link: código certo é aceito');
afirmar(link_validar(substr($cod, 0, 42) . ($cod[42] === 'A' ? 'B' : 'A'))[1] === 'invalido' && link_validar('')[1] === 'invalido' && link_validar("x' OR 1=1 --")[1] === 'invalido', 'link: código errado é recusado');
db()->prepare('UPDATE links_download SET vence_em = ? WHERE id = ?')->execute(['2020-01-01 00:00:00', $row['id']]);
afirmar(link_validar($cod)[1] === 'vencido', 'link: vencido é recusado');
[$cod2] = link_gerar($atd, 1);
$id2 = (int)db()->query('SELECT MAX(id) FROM links_download')->fetchColumn();
afirmar(link_cancelar($id2, 1) && link_validar($cod2)[1] === 'cancelado', 'link: cancelado é recusado');
afirmar(count(links_do_atendimento($atd)) === 2, 'link: lista do atendimento');

// Downloads
download_registrar((int)$fid, (int)$row['id'], '200.1.2.3');
afirmar((int)arquivos_do_atendimento($atd)[0]['n_downloads'] === 1 && downloads_do_atendimento($atd)[0]['ip'] === '200.1.2.3', 'download: registrado com IP');

// Mensagem
$msg = mensagem_whatsapp_arquivos(atendimento_por_id($atd), atendimento_itens($atd), 'https://grscan.implantstore.com.br/arquivos/?t=' . $cod, '2027-01-12 10:00:00');
afirmar(strpos($msg, 'J.P.') !== false && strpos($msg, 'Neodent GM Scan Body') !== false && strpos($msg, '?t=' . $cod) !== false && strpos($msg, '12/01/2027') !== false, 'mensagem: iniciais, scan bodies, link e validade');
afirmar(!preg_match('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', $msg) && strpos($msg, 'Olá, Dr(a). Dr. Bruno') === false && strpos($msg, 'Olá, Dr. Bruno.') === 0 && strpos($msg, 'Dente 36: Neodent GM Scan Body | TiBase Neodent GM TiBase') !== false && strpos($msg, 'Atenciosamente') !== false, 'mensagem: formal, sem emojis (não vira �), saudação ao dentista');
$wa = whatsapp_link('5521977772222', $msg);
afirmar(strpos($wa, 'https://wa.me/5521977772222?text=') === 0 && strpos($wa, ' ') === false, 'mensagem: link do WhatsApp codificado');

// Limpeza
$caminho = arquivo_caminho_completo($f);
db()->prepare('UPDATE arquivos SET apagar_em = ? WHERE id = ?')->execute(['2020-01-01 00:00:00', $fid]);
[$uidVelho] = upload_iniciar($atd, 'velho.zip', 10, 1);
touch(pasta_arquivos() . "/_partes/$uidVelho.part", time() - 2 * 86400);
afirmar(arquivos_limpar_vencidos() === 1 && !is_file($caminho) && arquivo_por_id((int)$fid) === null && !arquivos_do_atendimento($atd), 'limpeza: arquivo vencido apagado');
afirmar(!is_file(pasta_arquivos() . "/_partes/$uidVelho.part"), 'limpeza: envio abandonado apagado');

// Exclusão manual
[$u3] = upload_iniciar($atd, 'foto.jpg', 4, 1); upload_parte($u3, 0, "\xFF\xD8\xFFa"); [$f3] = upload_concluir($u3, 1);
$c3 = arquivo_caminho_completo(arquivo_por_id((int)$f3));
afirmar(arquivo_excluir((int)$f3, 1) && !is_file($c3) && !arquivo_excluir((int)$f3, 1), 'exclusão: arquivo apagado do disco e do registro');
