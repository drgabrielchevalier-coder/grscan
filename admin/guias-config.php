<?php
/* Sistema → Guias (só o master): dados da GR Scan no cabeçalho e no rodapé das guias e os textos fixos.
   Campo vazio volta ao texto-padrão. A prévia mostra o cabeçalho como sai no PDF. */
require __DIR__ . '/../app/painel.php';
require_once __DIR__ . '/../app/guias.php';
$admin = exigir_master();
$ok = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    guias_config_salvar($_POST, (int)$admin['id']);
    header('Location: guias-config.php?ok=1', true, 303); exit;
}
if (isset($_GET['previa'])) {
    $p = new GuiaPDF(guias_config());
    $p->rodapeTxt = 'Prévia do cabeçalho e do rodapé · ' . date('d/m/Y H:i');
    $y = $p->cabecalho('Comprovante de agendamento', 'Prévia', 1, 'GR23456789AB');
    $p->aviso(guias_config()['aviso_agendamento'], $y + 4);
    $p->assinatura(guias_config()['texto_recebimento'], 15, $y + 40, 110);
    header('Content-Type: application/pdf'); header('Content-Disposition: inline; filename="previa-guia.pdf"');
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
    echo $p->Output('S'); exit;
}
$c = guias_config();
$P = GUIA_EMPRESA_PADRAO;
painel_inicio('Guias · dados da GR Scan', $admin);
?>
<h1>Guias · dados da GR Scan</h1>
<?= isset($_GET['ok']) ? aviso('Dados das guias salvos. As próximas guias já saem assim.', 'ok') : '' ?>
<section class="cartao">
  <p class="sub">Aparecem no cabeçalho e no rodapé de todas as guias e comprovantes. Campo vazio volta ao texto-padrão.</p>
  <form method="post" class="form form--grade" id="form-guias-config"><?= csrf_campo() ?>
    <label>Nome no cabeçalho<input name="empresa" id="gc-empresa" maxlength="60" placeholder="<?= h($P['empresa']) ?>" value="<?= h($c['empresa']) ?>"></label>
    <label>Telefone / WhatsApp<input name="telefone" id="gc-telefone" maxlength="40" placeholder="<?= h($P['telefone']) ?>" value="<?= h($c['telefone']) ?>"></label>
    <label class="largo">Descrição (linha embaixo do nome)<input name="descricao" id="gc-descricao" maxlength="120" placeholder="<?= h($P['descricao']) ?>" value="<?= h($c['descricao']) ?>"></label>
    <label>Site<input name="site" id="gc-site" maxlength="80" placeholder="<?= h($P['site']) ?>" value="<?= h($c['site']) ?>"></label>
    <label>CNPJ (opcional)<input name="documento" id="gc-documento" maxlength="30" placeholder="00.000.000/0000-00" value="<?= h($c['documento']) ?>"></label>
    <label class="largo">Endereço (opcional)<input name="endereco" id="gc-endereco" maxlength="200" value="<?= h($c['endereco']) ?>"></label>
    <label class="largo">Aviso do comprovante de agendamento<textarea name="aviso_agendamento" id="gc-aviso" rows="3" maxlength="600"><?= h($c['aviso_agendamento']) ?></textarea></label>
    <label class="largo">Texto da linha de assinatura do comprovante de escaneamento<input name="texto_recebimento" id="gc-recebimento" maxlength="120" placeholder="<?= h($P['texto_recebimento']) ?>" value="<?= h($c['texto_recebimento']) ?>"></label>
    <div class="acoes largo"><button type="submit" class="btn btn--gold" id="gc-salvar">Salvar</button> <a class="btn btn--line" id="gc-previa" href="guias-config.php?previa=1" target="_blank" rel="noopener">Ver prévia em PDF</a></div>
  </form>
</section>
<?php painel_fim();
