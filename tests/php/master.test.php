<?php
require_once __DIR__ . '/../../app/auth.php';

$ins = db()->prepare('INSERT INTO admins (email, nome, senha_hash, ativo, criado_em) VALUES (?, ?, ?, 1, ?)');
$ins->execute(['equipe@grscan.test', 'Equipe', 'x', agora()]);
db_migrar(db());
afirmar((int)db()->query("SELECT master FROM admins WHERE email = 'equipe@grscan.test'")->fetchColumn() === 1, 'master: sem o e-mail master, o administrador mais antigo vira master (ninguém fica sem acesso)');

$ins->execute([GRSCAN_MASTER_EMAIL, 'GR Scan', 'x', agora()]);
$ins->execute(['outro@grscan.test', 'Outro', 'x', agora()]);
db_migrar(db());
$m = db()->query('SELECT email, master FROM admins')->fetchAll(PDO::FETCH_KEY_PAIR);
afirmar($m[GRSCAN_MASTER_EMAIL] === 1 && $m['outro@grscan.test'] === 0, 'master: grscan@implantstore.com.br é marcado como master; os demais não', $m);
afirmar(GRSCAN_MASTER_EMAIL === 'grscan@implantstore.com.br', 'master: e-mail configurado');
$a = admin_por_id(3);
afirmar(array_key_exists('master', $a) && (int)$a['master'] === 0, 'master: admin_por_id traz a marca de master');
