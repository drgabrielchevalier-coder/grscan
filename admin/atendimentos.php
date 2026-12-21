<?php
/* Atendimentos: lista com filtros, novo (inclusive a partir de orçamento), ficha com implantes, status e linha do tempo. */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/asaas.php';
require_once __DIR__ . '/../app/guias.php';
$admin = exigir_admin();
$aid = (int)$admin['id'];
$erros = [];
$erroGuia = null; // [tipo, erros] quando o formulário de uma guia volta com erro
$erroEnvioGuia = null;

// PDF de uma guia (abre no navegador; só no painel)
if (isset($_GET['guia_pdf'])) {
    $g = guia_por_id((int)$_GET['guia_pdf']);
    $arq = $g ? guia_caminho($g) : null;
    if (!$arq) { http_response_code(404); exit('Guia não encontrada.'); }
    auditar($aid, 'guia_aberta', ['guia' => (int)$g['id']]);
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . guia_nome_arquivo($g) . '"');
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
    header('Content-Length: ' . filesize($arq));
    readfile($arq); exit;
}
// Rastrear guia: código ou link lido do QR leva direto ao caso (ou ao extrato na clínica)
if (isset($_GET['rastrear'])) {
    $gr = guia_por_codigo(guia_codigo_normalizar((string)$_GET['rastrear']));
    if ($gr) { auditar($aid, 'guia_rastreada', ['guia' => (int)$gr['id']]); header('Location: ' . guia_painel_url($gr), true, 303); exit; }
    header('Location: atendimentos.php?rastreio=nao#rastrear', true, 303); exit;
}
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$orcId = isset($_GET['orcamento']) ? (int)$_GET['orcamento'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'criar') {
        [$nid, $erros] = atendimento_criar($_POST, $aid);
        if ($nid) { header('Location: atendimentos.php?id=' . $nid . '&ok=criado' . wa_auto('agendado', (int)$nid, [], $aid), true, 303); exit; }
    } elseif ($acao === 'converter' && $orcId) {
        [$nid, $erros, $ja] = atendimento_de_orcamento($orcId, $_POST, $aid);
        if ($nid) { header('Location: atendimentos.php?id=' . $nid . '&ok=' . ($ja ? 'ja' : 'convertido') . ($ja ? '' : wa_auto('agendado', (int)$nid, [], $aid)), true, 303); exit; }
    } elseif ($acao === 'editar' && $id) {
        $antes = atendimento_por_id($id);
        [$ok, $erros] = atendimento_editar($id, $_POST, $aid);
        $wa = '';
        if ($ok && $antes && atendimento_por_id($id)['data_hora'] !== $antes['data_hora']) {
            $wa = wa_auto('remarcado', $id, ['{data_anterior}' => date('d/m/Y \à\s H:i', strtotime($antes['data_hora']))], $aid);
        }
        if ($ok) { header('Location: atendimentos.php?id=' . $id . '&ok=salvo' . $wa . atd_google_param(), true, 303); exit; }
    } elseif ($acao === 'guia_gerar' && $id) {
        $tipo = (string)($_POST['tipo'] ?? '');
        [$gid, $ge] = guia_gerar_do_caso($tipo, $id, $_POST, $aid);
        if ($gid) { header('Location: atendimentos.php?id=' . $id . '&ok=guia&guia=' . $gid . '#guias', true, 303); exit; }
        $erroGuia = [$tipo, $ge];
    } elseif ($acao === 'guia_enviar' && $id) {
        $g = guia_por_id((int)($_POST['guia'] ?? 0));
        if ($g && (int)$g['atendimento_id'] === $id) {
            [$enviou, $avisoGuia] = guia_enviar((int)$g['id'], (string)($_POST['para'] ?? ''), $aid);
            if ($enviou) { header('Location: ' . 'atendimentos.php?id=' . $id . '&ok=guia_enviada#guias', true, 303); exit; }
            $erroEnvioGuia = $avisoGuia;
        }
    } elseif ($acao === 'guia_cancelar' && $id) {
        $g = guia_por_id((int)($_POST['guia'] ?? 0));
        if ($g && (int)$g['atendimento_id'] === $id) guia_cancelar((int)$g['id'], $aid);
        header('Location: atendimentos.php?id=' . $id . '&ok=guia_cancelada#guias', true, 303); exit;
    } elseif ($acao === 'status' && $id) {
        $deWa = atendimento_por_id($id)['status'] ?? '';
        [$ok, $m] = atendimento_mudar_status($id, (string)($_POST['para'] ?? ''), $aid, (string)($_POST['nota'] ?? ''));
        $paraWa = $_POST['para'] ?? '';
        if ($ok) { header('Location: atendimentos.php?id=' . $id . '&ok=status' . atd_google_param() . ($paraWa === 'cancelado' || ($paraWa === 'agendado' && $deWa === 'pre_agendado') ? wa_auto($paraWa, $id, [], $aid) : ''), true, 303); exit; }
        $erros = [$m];
    }
}

$MSG = ['criado' => 'Atendimento criado.', 'convertido' => 'Orçamento convertido em atendimento.', 'ja' => 'Este orçamento já tinha virado atendimento: abrimos o existente.',
    'salvo' => 'Atendimento salvo.', 'status' => 'Status atualizado.', 'arquivo_excluido' => 'Arquivo excluído.',
    'link' => 'Link de download gerado. Copie ou envie pelo WhatsApp.', 'link_cancelado' => 'Link cancelado: ele não abre mais.',
    'guia' => 'Guia gerada. Abra para imprimir ou envie pelo WhatsApp.', 'guia_cancelada' => 'Guia cancelada: o QR passa a mostrar "cancelada".', 'guia_enviada' => 'Guia enviada pelo WhatsApp.'];
$MARCAS = ['Neodent', 'Straumann', 'Nobel Biocare', 'S.I.N.', 'Singular', 'Conexão', 'Implacil De Bortoli', 'Titaniumfix', 'Dentsply Sirona', 'Zimmer Biomet', 'Bionnovation', 'Intraoss', 'Osstem', 'Megagen', 'Kopp', 'Emfils'];
$CONEXOES = ['HE (hexágono externo)', 'HI (hexágono interno)', 'CM (cone Morse)', 'GM', 'Tri-channel', 'Octógono', 'Mini pilar'];

/* Valor de um campo: o que foi digitado (se houve erro) ou o gravado */
function valor_campo(array $base, string $k, bool $usarPost) { return $usarPost ? ($_POST[$k] ?? '') : ($base[$k] ?? ''); }

function linha_item(int $i, array $it): string {
    $c = fn($k) => h($it[$k] ?? '');
    $outra = isset($it['mesma_marca']) && !(int)$it['mesma_marca'];
    return '<tr class="item' . ($outra ? ' outra-marca' : '') . '">'
        . '<td><input name="itens[' . $i . '][dente]" maxlength="10" class="curto" value="' . $c('dente') . '" aria-label="Dente"></td>'
        . '<td><input name="itens[' . $i . '][marca_implante]" maxlength="60" list="marcas" value="' . $c('marca_implante') . '" aria-label="Marca do implante"></td>'
        . '<td><input name="itens[' . $i . '][conexao]" maxlength="60" list="conexoes" value="' . $c('conexao') . '" aria-label="Conexão"></td>'
        . '<td><input name="itens[' . $i . '][plataforma]" maxlength="30" class="medio" value="' . $c('plataforma') . '" aria-label="Plataforma"></td>'
        . '<td><input name="itens[' . $i . '][scan_body]" maxlength="120" value="' . $c('scan_body') . '" aria-label="Scan body"></td>'
        . '<td><input name="itens[' . $i . '][tibase]" maxlength="120" value="' . $c('tibase') . '" aria-label="TiBase">'
        . ($outra ? '<span class="alerta-marca">componente de outra marca: confirmar com a clínica</span>' : '') . '</td></tr>';
}

/* Formulário completo do atendimento (novo, conversão ou edição) */
function form_atendimento(string $acao, array $a, array $itens, bool $usarPost, array $marcas, array $conexoes, ?array $previa = null): void {
    $clinicas = clinicas_listar('', true);
    $dentistas = db()->query('SELECT d.id, d.nome, d.clinica_id FROM dentistas d JOIN clinicas c ON c.id = d.clinica_id WHERE d.ativo = 1 AND c.ativo = 1 AND d.excluido_em IS NULL AND c.excluido_em IS NULL ORDER BY d.nome COLLATE NOCASE')->fetchAll();
    $labs = laboratorios_listar(true);
    $v = fn($k) => valor_campo($a, $k, $usarPost);
    $dh = $v('data_hora'); $dh = $dh ? str_replace(' ', 'T', substr((string)$dh, 0, 16)) : '';
    $valor = $usarPost ? ($_POST['valor'] ?? '') : (isset($a['valor_centavos']) && $a['valor_centavos'] !== null && $a['valor_centavos'] !== '' ? number_format((int)$a['valor_centavos'] / 100, 2, ',', '.') : '');
    if ($usarPost) { $itens = array_values(array_filter((array)($_POST['itens'] ?? []), 'is_array')); } ?>
  <form method="post" class="form form--grade" id="form-atendimento"<?= $acao === 'editar' ? ' action="atendimentos.php?id=' . (int)$a['id'] . '#editar"' : '' ?>><?= csrf_campo() ?><input type="hidden" name="acao" value="<?= h($acao) ?>">
    <?php if ($previa === null): ?>
    <label>Clínica<select name="clinica_id" required id="sel-clinica"><option value="">Escolha…</option>
      <?php foreach ($clinicas as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (string)$v('clinica_id') === (string)$c['id'] ? ' selected' : '' ?>><?= h($c['nome']) ?></option><?php endforeach; ?></select></label>
    <label>Dentista<select name="dentista_id" id="sel-dentista"><option value="">—</option>
      <?php foreach ($dentistas as $d): ?><option value="<?= (int)$d['id'] ?>" data-clinica="<?= (int)$d['clinica_id'] ?>"<?= (string)$v('dentista_id') === (string)$d['id'] ? ' selected' : '' ?>><?= h($d['nome']) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <label>Data e hora<input type="datetime-local" name="data_hora" required value="<?= h($dh) ?>"></label>
    <label>Paciente (só iniciais ou primeiro nome, LGPD)<input name="paciente_ref" required maxlength="30" placeholder="ex.: J.C.H. ou José C." value="<?= h($v('paciente_ref')) ?>"></label>
    <label>Valor (R$)<input name="valor" inputmode="decimal" maxlength="15" placeholder="385,00" value="<?= h($valor) ?>"></label>
    <label>Descrição do valor (nas guias)<input name="valor_descricao" id="valor-descricao" maxlength="160" placeholder="<?= h(!empty($a['id']) ? atendimento_valor_descricao(['valor_descricao' => ''] + $a, $itens) : 'Escaneamento (N elementos) + deslocamento') ?>" value="<?= h($v('valor_descricao')) ?>">
      <small class="dica">Vazio: o sistema escreve sozinho, como no exemplo.</small></label>
    <label>Laboratório que recebe os arquivos<select name="laboratorio_id"><option value="">—</option>
      <?php foreach ($labs as $l): ?><option value="<?= (int)$l['id'] ?>"<?= (string)$v('laboratorio_id') === (string)$l['id'] ? ' selected' : '' ?>><?= h($l['nome']) ?></option><?php endforeach; ?></select></label>
    <label class="largo">Endereço do atendimento (se diferente do cadastro da clínica)<input name="endereco" maxlength="240" value="<?= h($v('endereco')) ?>"></label>
    <div class="largo">
      <h3>Implantes e componentes</h3>
      <div class="tabela-wrap"><table class="tabela tabela--itens"><thead><tr><th>Dente</th><th>Marca do implante</th><th>Conexão</th><th>Plataforma</th><th>Scan body</th><th>TiBase</th></tr></thead>
        <tbody id="itens"><?php $i = 0; foreach ($itens as $it) echo linha_item($i++, $it); echo linha_item($i, []); ?></tbody></table></div>
      <button type="button" class="btn btn--line btn--sm" id="mais-implante" data-proximo="<?= $i + 1 ?>">+ implante</button>
      <p class="dica">Quando o scan body ou o TiBase não é da marca do implante, a ficha mostra um aviso para confirmar com a clínica.</p>
    </div>
    <label class="largo">Observações<textarea name="obs" rows="3" maxlength="2000"><?= h($v('obs')) ?></textarea></label>
    <div class="acoes largo"><button type="submit" class="btn btn--gold"><?= $acao === 'editar' ? 'Salvar' : ($acao === 'converter' ? 'Criar atendimento' : 'Agendar atendimento') ?></button></div>
    <datalist id="marcas"><?php foreach ($marcas as $m) echo '<option value="' . h($m) . '">'; ?></datalist>
    <datalist id="conexoes"><?php foreach ($conexoes as $m) echo '<option value="' . h($m) . '">'; ?></datalist>
  </form>
<?php }

/* Cartão "Arquivos do escaneamento": envio, lista, link e downloads */
function cartao_arquivos(array $a, array $itens): void {
    arquivos_limpar_vencidos();
    $id = (int)$a['id'];
    $arquivos = arquivos_do_atendimento($id);
    $links = links_do_atendimento($id);
    $downloads = downloads_do_atendimento($id);
    $cod = $_SESSION['links'][$id] ?? null;
    $link = null;
    if ($cod) { [$link] = link_validar($cod); if (!$link) { unset($_SESSION['links'][$id]); $cod = null; } }
    $acoes = 'arquivos.php';
    $form = fn(string $acao, string $extra = '') => '<input type="hidden" name="acao" value="' . $acao . '"><input type="hidden" name="atendimento" value="' . $id . '">' . $extra . csrf_campo(); ?>
<section class="cartao" id="arquivos">
  <h2>Arquivos do escaneamento</h2>
  <div class="arq-soltar" id="arq-soltar" data-atendimento="<?= $id ?>" data-csrf="<?= h(csrf_token()) ?>" data-max="<?= ARQ_MAX_BYTES ?>" data-ext="<?= h(implode(',', ARQ_EXTENSOES)) ?>">
    <input type="file" id="arq-input" multiple accept=".<?= h(implode(',.', ARQ_EXTENSOES)) ?>">
    <label for="arq-input"><?= icone('upload') ?><b>Arraste os arquivos aqui</b> ou <u>escolha no computador</u></label>
    <p class="dica">.zip, .stl, .ply, .obj, .pdf, .jpg ou .png · até 500 MB cada · apagados sozinhos depois de <?= ARQ_DIAS ?> dias</p>
  </div>
  <ul class="arq-fila" id="arq-fila" aria-live="polite"></ul>
  <?php if (!$arquivos): ?><p class="vazio">Nenhum arquivo enviado.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela tabela--arquivos"><thead><tr><th>Arquivo</th><th class="num">Tamanho</th><th>Enviado</th><th>Apagado em</th><th class="num">Downloads</th><th></th></tr></thead><tbody>
  <?php foreach ($arquivos as $f): ?>
    <tr><td><a href="<?= $acoes ?>?baixar=<?= (int)$f['id'] ?>"><?= h($f['nome']) ?></a></td><td class="num"><?= tamanho_legivel((int)$f['tamanho']) ?></td>
      <td><?= h(date('d/m/Y H:i', strtotime($f['criado_em']))) ?></td><td><?= h(data_br($f['apagar_em'])) ?></td><td class="num"><?= (int)$f['n_downloads'] ?></td>
      <td><form method="post" action="<?= $acoes ?>" class="confirmar" data-pergunta="Excluir <?= h($f['nome']) ?>?"><?= $form('excluir', '<input type="hidden" name="arquivo" value="' . (int)$f['id'] . '">') ?>
        <button type="submit" class="btn btn--line btn--sm">Excluir</button></form></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>

  <h3>Link para a clínica</h3>
  <?php if ($link):
    $url = link_url($cod);
    $msg = wa_texto_gatilho('arquivos', $a, ['{link}' => $url, '{validade}' => data_br($link['vence_em'])]);
    $cli = clinica_por_id((int)$a['clinica_id']);
    $telDent = '';
    if ($a['dentista_id']) { $st = db()->prepare('SELECT telefone FROM dentistas WHERE id = ?'); $st->execute([$a['dentista_id']]); $telDent = (string)$st->fetchColumn(); } ?>
  <div class="arq-link" id="arq-link">
    <input type="text" readonly value="<?= h($url) ?>" id="arq-url" aria-label="Link de download">
    <button type="button" class="btn btn--gold" data-copiar="arq-url">Copiar</button>
    <?php
    $dest = [];
    if ($telDent !== '') $dest['dentista'] = ['Dentista', $telDent];
    if (($cli['telefone'] ?? '') !== '' && wa_numero($cli['telefone']) !== wa_numero($telDent)) $dest['clinica'] = ['Clínica', $cli['telefone']];
    if ($dest && wa_configurado()): ?>
    <form method="post" action="whatsapp.php" class="arq-wa" id="arq-wa"><?= csrf_campo() ?><input type="hidden" name="acao" value="gatilho"><input type="hidden" name="gatilho" value="arquivos"><input type="hidden" name="atendimento" value="<?= $id ?>">
      <select name="destino" aria-label="Enviar para"><?php foreach ($dest as $k => [$n, $t]): ?><option value="<?= $k ?>"><?= $n ?> · <?= h(telefone_formatado(wa_numero($t))) ?></option><?php endforeach; ?></select>
      <button class="btn btn--gold btn--wa-api" id="wa-enviar-arquivos">Enviar pelo WhatsApp</button></form>
    <?php elseif ($dest): foreach ($dest as $k => [$n, $t]): ?>
    <a class="btn btn--line btn--wa" target="_blank" rel="noopener" id="wa-<?= $k ?>" href="<?= h(whatsapp_link($t, $msg)) ?>">Abrir no WhatsApp · <?= $n ?></a>
    <?php endforeach; endif; ?>
  </div>
  <p class="dica">Vale até <?= h(data_br($link['vence_em'])) ?>. Por segurança o link só aparece completo nesta sessão; depois, gere um novo.</p>
  <details class="arq-msg"><summary>Ver a mensagem</summary><pre><?= h($msg) ?></pre></details>
  <?php endif; ?>
  <form method="post" action="<?= $acoes ?>" class="acoes"><?= $form('gerar_link') ?>
    <button type="submit" class="btn <?= $link ? 'btn--line' : 'btn--gold' ?>" id="gerar-link"<?= $arquivos ? '' : ' disabled' ?>><?= $link ? 'Gerar novo link' : 'Gerar link de download' ?></button>
    <?php if (!$arquivos): ?><span class="dica">Envie os arquivos primeiro.</span><?php elseif ($a['status'] === 'realizado'): ?><span class="dica">O atendimento passa para "Arquivos enviados".</span><?php endif; ?>
  </form>
  <?php if ($links): ?>
  <div class="tabela-wrap"><table class="tabela tabela--links"><thead><tr><th>Criado</th><th>Por</th><th>Vale até</th><th>Situação</th><th class="num">Downloads</th><th></th></tr></thead><tbody>
  <?php foreach ($links as $l):
    $sit = $l['cancelado_em'] !== null ? 'cancelado' : ($l['vence_em'] < agora() ? 'vencido' : 'ativo'); ?>
    <tr><td><?= h(date('d/m/Y H:i', strtotime($l['criado_em']))) ?></td><td><?= h($l['admin_nome'] ?? '—') ?></td><td><?= h(data_br($l['vence_em'])) ?></td>
      <td><span class="status status--<?= $sit === 'ativo' ? 'ok' : 'cancelado' ?>"><?= $sit ?></span></td><td class="num"><?= (int)$l['n_downloads'] ?></td>
      <td><?php if ($sit === 'ativo'): ?><form method="post" action="<?= $acoes ?>" class="confirmar" data-pergunta="Cancelar este link? Quem tiver o link não conseguirá mais baixar."><?= $form('cancelar_link', '<input type="hidden" name="link" value="' . (int)$l['id'] . '">') ?>
        <button type="submit" class="btn btn--line btn--sm">Cancelar link</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
  <?php if ($downloads): ?>
  <details class="arq-downloads"><summary>Downloads (<?= count($downloads) ?>)</summary><ul>
    <?php foreach ($downloads as $d): ?><li><?= h(date('d/m/Y H:i', strtotime($d['criado_em']))) ?> · <?= h($d['nome']) ?> · IP <?= h($d['ip']) ?></li><?php endforeach; ?>
  </ul></details><?php endif; ?>
</section>
<?php }

/* Cartão "WhatsApp" da ficha: envio direto (manual) dos modelos e histórico */
/* Cobranças do atendimento no Asaas e botão para gerar */
function cartao_cobranca(array $a): void {
    $lista = cobrancas_listar(['atendimento' => (int)$a['id']]);
    $aberta = (bool)array_filter($lista, fn($c) => in_array($c['status'], ASAAS_ABERTOS, true) || in_array($c['status'], ASAAS_PAGOS, true)); ?>
<section class="cartao" id="cobranca">
  <h2>Cobrança</h2>
  <?php if ($lista): ?><div class="tabela-wrap"><table class="tabela">
    <thead><tr><th>Vencimento</th><th>Valor</th><th>Situação</th><th>Nota</th></tr></thead><tbody>
    <?php foreach ($lista as $c): ?><tr><td><a href="cobrancas.php?id=<?= (int)$c['id'] ?>"><?= h(date('d/m/Y', strtotime($c['vencimento']))) ?></a></td>
      <td class="nowrap"><?= h(brl_painel((int)$c['valor_centavos'])) ?></td><td><?= h(ASAAS_STATUS[$c['status']] ?? $c['status']) ?></td>
      <td><?php if ($c['nf_pdf'] !== ''): ?><a href="<?= h($c['nf_pdf']) ?>" target="_blank" rel="noopener">NF <?= h($c['nf_numero']) ?></a>
        <?php elseif (in_array($c['status'], ASAAS_PAGOS, true) && ($c['nf_id'] === '' || in_array($c['nf_status'], ['ERROR', 'CANCELED'], true)) && asaas_configurado()): ?>
        <form method="post" action="cobrancas.php"><?= csrf_campo() ?><input type="hidden" name="acao" value="nf"><input type="hidden" name="cobranca" value="<?= (int)$c['id'] ?>"><button class="btn btn--line btn--sm" data-atd-nf="<?= (int)$c['id'] ?>">Emitir nota</button></form>
        <?php else: ?><?= h(ASAAS_NF_STATUS[$c['nf_status']] ?? '') ?><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
  <?php if ($a['status'] === 'cancelado'): ?><p class="vazio">Atendimento cancelado.</p>
  <?php elseif (!asaas_configurado()): ?><p class="vazio">O Asaas ainda não está configurado (Sistema → Asaas).</p>
  <?php elseif (!$aberta): ?><div class="acoes">
    <a class="btn btn--gold" id="atd-cobrar" href="cobrancas.php?atendimento=<?= (int)$a['id'] ?>#nova">Gerar cobrança (Pix, boleto ou cartão)</a>
    <a class="btn btn--line" id="atd-recebido" href="cobrancas.php?atendimento=<?= (int)$a['id'] ?>&amp;recebido=1#recebido">Já recebi por fora · emitir nota</a></div>
    <p class="dica">Gerar cobrança passa o atendimento a "Faturado"; o pagamento confirmado passa a "Pago" e emite a nota. Se a clínica já pagou por fora (dinheiro, Pix direto, transferência), registre o recebimento e a nota sai na hora.</p><?php endif; ?>
</section>
<?php }

/* Cartão Guias: gerar (formulário já preenchido, tudo editável só para a guia), lista, abrir, cancelar */
function cartao_guias(array $a, ?array $erroGuia): void {
    $lista = guias_do_caso((int)$a['id']);
    $destaque = (int)($_GET['guia'] ?? 0);
    $tipos = array_filter(['agendamento', 'realizado', 'motoboy'], fn($t) => guia_tipo_permitido($t, $a)); ?>
<section class="cartao" id="guias">
  <h2>Guias e comprovantes</h2>
  <?= !empty($GLOBALS['erroEnvioGuia']) ? aviso($GLOBALS['erroEnvioGuia']) : '' ?>
  <?php if ($lista): ?><div class="tabela-wrap"><table class="tabela" id="guias-lista">
    <thead><tr><th>Nº</th><th>Guia</th><th>Gerada</th><th>Situação</th><th>Enviada</th><th></th></tr></thead><tbody>
    <?php foreach ($lista as $g): ?><tr data-guia="<?= (int)$g['id'] ?>"<?= $destaque === (int)$g['id'] ? ' class="destaque"' : '' ?>>
      <td class="nowrap"><?= h(guia_numero_fmt((int)$g['id'])) ?><br><small class="dica"><?= h($g['codigo']) ?></small></td>
      <td><?= h(GUIA_TIPOS[$g['tipo']] ?? $g['tipo']) ?><?php if ($g['tipo'] === 'motoboy'): $dm = json_decode($g['dados_json'], true); ?><br><small class="dica"><?= h(($dm['visita_tipo'] ?? '') . ' · ' . ($dm['visita'] ?? '')) ?></small><?php endif; ?></td>
      <td class="nowrap"><?= h(date('d/m/Y H:i', strtotime($g['criado_em']))) ?><br><small class="dica"><?= h($g['admin_nome'] ?? '') ?></small></td>
      <td><?= h(GUIA_SITUACOES[$g['situacao']] ?? $g['situacao']) ?><?= $g['situacao'] === 'substituida' && $g['substituida_por'] ? ' pela ' . h(guia_numero_fmt((int)$g['substituida_por'])) : '' ?></td>
      <td><?= $g['enviada_em'] ? h(date('d/m H:i', strtotime($g['enviada_em']))) : '—' ?></td>
      <td class="acoes-linha"><a class="btn btn--line btn--sm" data-guia-abrir="<?= (int)$g['id'] ?>" href="atendimentos.php?guia_pdf=<?= (int)$g['id'] ?>" target="_blank" rel="noopener">Abrir / imprimir</a>
        <?= guia_form_enviar_html($g) ?>
        <?php if ($g['situacao'] === 'valida'): ?><form method="post" class="confirmar" data-pergunta="Cancelar esta guia? O QR passa a mostrar &quot;cancelada&quot;."><?= csrf_campo() ?><input type="hidden" name="acao" value="guia_cancelar"><input type="hidden" name="guia" value="<?= (int)$g['id'] ?>"><button class="btn btn--line btn--sm" data-guia-cancelar="<?= (int)$g['id'] ?>">Cancelar</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php else: ?><p class="vazio">Nenhuma guia gerada para este caso.</p><?php endif; ?>
  <?php if (!$tipos): ?><p class="dica">Comprovante de agendamento: com o caso agendado ou confirmado. Comprovante de escaneamento: depois de realizado.</p><?php endif; ?>
  <?php foreach ($tipos as $t): $comErro = $erroGuia && $erroGuia[0] === $t; ?>
  <details class="guia-form" id="guia-form-<?= h($t) ?>"<?= $comErro ? ' open' : '' ?>>
    <summary class="btn btn--line" id="guia-<?= h($t) ?>"><?= h(['agendamento' => 'Gerar comprovante de agendamento', 'realizado' => 'Gerar comprovante de escaneamento', 'motoboy' => 'Gerar guia do motoboy'][$t]) ?></summary>
    <?= $comErro ? aviso('A guia não foi gerada: ' . implode(' ', $erroGuia[1])) : '' ?>
    <?php if ($t === 'motoboy') form_guia_motoboy($a, $comErro); else form_guia_caso($t, $a, $comErro); ?>
  </details>
  <?php endforeach; ?>
</section>
<?php }

/* Formulário dos comprovantes de agendamento e de escaneamento: tudo vem preenchido do caso e pode ser ajustado só para esta guia */
function form_guia_caso(string $t, array $a, bool $usarPost): void {
    $f = guia_form_padrao($t, $a);
    $v = fn(string $k) => $usarPost ? (is_array($_POST[$k] ?? null) ? $_POST[$k] : (string)($_POST[$k] ?? '')) : ($f[$k] ?? '');
    $chk = fn(string $k) => $usarPost ? !empty($_POST[$k]) : !empty($f[$k]);
    $tel = guia_telefones_caso($a); $p = 'g' . $t[0]; ?>
    <form method="post" class="form form--grade" data-guia-form="<?= h($t) ?>"><?= csrf_campo() ?><input type="hidden" name="acao" value="guia_gerar"><input type="hidden" name="tipo" value="<?= h($t) ?>">
      <p class="dica largo">Já vem com os dados do caso. O que mudar aqui vale só para esta guia; para corrigir de vez, use <a href="#editar">Editar atendimento</a>.</p>
      <?php if ($t === 'realizado'): ?>
      <label>Realizado em<input type="datetime-local" name="realizado_em" id="<?= $p ?>-realizado" required value="<?= h($v('realizado_em')) ?>"></label>
      <label>Arquivos enviados em<input type="datetime-local" name="arquivos_em" id="<?= $p ?>-arquivos" value="<?= h($v('arquivos_em')) ?>"></label>
      <label>Laboratório<input name="laboratorio" id="<?= $p ?>-lab" maxlength="120" value="<?= h($v('laboratorio')) ?>"></label>
      <fieldset class="largo opcoes"><legend>Formato dos arquivos</legend><?php $fm = (array)$v('formatos'); foreach (GUIA_FORMATOS as $x): ?>
        <label class="check"><input type="checkbox" name="formatos[]" value="<?= $x ?>"<?= in_array($x, $fm, true) ? ' checked' : '' ?>> <?= $x ?></label><?php endforeach; ?></fieldset>
      <input type="hidden" name="data_hora" value="<?= h($v('data_hora')) ?>">
      <?php else: ?>
      <label>Data e hora<input type="datetime-local" name="data_hora" id="<?= $p ?>-data" required value="<?= h($v('data_hora')) ?>"></label>
      <label class="largo">Endereço do atendimento<input name="endereco" id="<?= $p ?>-endereco" maxlength="240" value="<?= h($v('endereco')) ?>"></label>
      <?php endif; ?>
      <label>Telefone na guia<select name="telefone_de" id="<?= $p ?>-tel-de">
        <?php foreach (['clinica' => 'Da clínica' . ($tel['clinica'] !== '' ? ' · ' . $tel['clinica'] : ' (sem cadastro)'), 'dentista' => 'Do dentista' . ($tel['dentista'] !== '' ? ' · ' . $tel['dentista'] : ' (sem cadastro)'), 'outro' => 'Outro (digitar)', 'nenhum' => 'Não mostrar'] as $k => $r): ?>
        <option value="<?= $k ?>"<?= $v('telefone_de') === $k ? ' selected' : '' ?>><?= h($r) ?></option><?php endforeach; ?></select></label>
      <label>Outro telefone<input name="telefone_outro" id="<?= $p ?>-tel-outro" maxlength="40" inputmode="tel" value="<?= h($v('telefone_outro')) ?>"></label>
      <label class="check"><input type="checkbox" name="mostrar_paciente" value="1" id="<?= $p ?>-mostrar-paciente"<?= $chk('mostrar_paciente') ? ' checked' : '' ?>> Mostrar o paciente</label>
      <label>Paciente (iniciais)<input name="paciente" id="<?= $p ?>-paciente" maxlength="30" value="<?= h($v('paciente')) ?>"></label>
      <label class="largo">Observação desta guia<textarea name="obs" id="<?= $p ?>-obs" rows="2" maxlength="1000"><?= h($v('obs')) ?></textarea></label>
      <label class="check"><input type="checkbox" name="mostrar_valores" value="1" id="<?= $p ?>-mostrar-valores"<?= $chk('mostrar_valores') ? ' checked' : '' ?>> Mostrar valores</label>
      <label>Valor (R$)<input name="valor" id="<?= $p ?>-valor" inputmode="decimal" maxlength="15" value="<?= h($v('valor')) ?>"></label>
      <label class="largo">Descrição do valor<input name="valor_descricao" id="<?= $p ?>-valor-desc" maxlength="160" value="<?= h($v('valor_descricao')) ?>"></label>
      <?php if ($t === 'realizado'): ?><label class="largo">Situação da cobrança<input name="cobranca" id="<?= $p ?>-cobranca" maxlength="80" value="<?= h($v('cobranca')) ?>"></label><?php endif; ?>
      <?php if ($t === 'agendamento'): ?><label class="largo">Aviso no fim da guia<textarea name="aviso" id="<?= $p ?>-aviso" rows="3" maxlength="600"><?= h($v('aviso')) ?></textarea></label><?php endif; ?>
      <div class="acoes largo"><button type="submit" class="btn btn--gold" id="<?= $p ?>-gerar">Gerar PDF</button></div>
    </form>
<?php }

/* Formulário da guia do motoboy: destino (clínica, laboratório ou outro), endereço em partes, data, período e o que levar/coletar */
function form_guia_motoboy(array $a, bool $usarPost): void {
    $f = guia_motoboy_form_padrao($a);
    $destinos = guia_motoboy_destinos($a);
    $v = fn(string $k) => $usarPost ? (string)($_POST[$k] ?? '') : (string)($f[$k] ?? '');
    $json = [];
    foreach ($destinos as $k => $d) { unset($d['rotulo']); $json[$k] = $d; } ?>
    <form method="post" class="form form--grade" data-guia-form="motoboy" data-destinos="<?= h(json_encode($json, JSON_UNESCAPED_UNICODE)) ?>"><?= csrf_campo() ?><input type="hidden" name="acao" value="guia_gerar"><input type="hidden" name="tipo" value="motoboy">
      <p class="dica largo">Folha A4 com 2 vias (GR Scan e cliente). Sem paciente e sem valores.</p>
      <fieldset class="opcoes"><legend>Visita</legend><?php foreach (['coleta' => 'Coleta', 'entrega' => 'Entrega'] as $k => $r): ?>
        <label class="check"><input type="radio" name="visita_tipo" value="<?= $k ?>" id="gm-<?= $k ?>"<?= $v('visita_tipo') === $k ? ' checked' : '' ?> required> <?= $r ?></label><?php endforeach; ?></fieldset>
      <label>Destino<select name="destino" id="gm-destino"><?php foreach ($destinos as $k => $d): ?>
        <option value="<?= $k ?>"<?= $v('destino') === $k ? ' selected' : '' ?>><?= h($d['rotulo']) ?></option><?php endforeach; ?></select></label>
      <label class="largo">Destinatário<input name="nome" id="gm-nome" maxlength="120" required value="<?= h($v('nome')) ?>"></label>
      <label>Telefone<input name="telefone" id="gm-telefone" maxlength="40" inputmode="tel" value="<?= h($v('telefone')) ?>"></label>
      <label>CEP<input name="cep" id="gm-cep" data-cep="gm" maxlength="9" inputmode="numeric" value="<?= h($v('cep')) ?>"><small class="dica" id="gm-cep-status"></small></label>
      <label class="largo">Endereço (rua)<input name="endereco" id="gm-endereco" maxlength="160" required value="<?= h($v('endereco')) ?>"></label>
      <label>Número<input name="numero" id="gm-numero" maxlength="20" value="<?= h($v('numero')) ?>"></label>
      <label>Complemento<input name="complemento" id="gm-complemento" maxlength="80" value="<?= h($v('complemento')) ?>"></label>
      <label>Bairro<input name="bairro" id="gm-bairro" maxlength="80" value="<?= h($v('bairro')) ?>"></label>
      <label>Cidade<input name="cidade" id="gm-cidade" maxlength="80" value="<?= h($v('cidade')) ?>"></label>
      <label>UF<select name="uf" id="gm-uf"><option value="">—</option><?php foreach (UFS as $u): ?><option<?= $v('uf') === $u ? ' selected' : '' ?>><?= $u ?></option><?php endforeach; ?></select></label>
      <label>Data<input type="date" name="data" id="gm-data" required min="<?= date('Y-m-d') ?>" value="<?= h($v('data')) ?>"></label>
      <label>Período<select name="periodo" id="gm-periodo"><?php foreach (GUIA_MOTOBOY_PERIODOS as $k => $r): ?>
        <option value="<?= $k ?>"<?= $v('periodo') === $k ? ' selected' : '' ?>><?= h($k === 'livre' ? 'Horário (digitar)' : $r) ?></option><?php endforeach; ?></select></label>
      <label>Horário<input name="horario" id="gm-horario" maxlength="40" placeholder="ex.: até 16h" value="<?= h($v('horario')) ?>"></label>
      <label class="largo">O que levar ou coletar<textarea name="o_que" id="gm-oque" rows="3" maxlength="500" required><?= h($v('o_que')) ?></textarea></label>
      <p class="largo atalhos" id="gm-atalhos"><?php foreach (GUIA_MOTOBOY_ATALHOS as $x): ?><button type="button" class="btn btn--line btn--sm" data-atalho="<?= h($x) ?>">+ <?= h($x) ?></button> <?php endforeach; ?></p>
      <div class="acoes largo"><button type="submit" class="btn btn--gold" id="gm-gerar">Gerar PDF</button></div>
    </form>
<?php }

function cartao_whatsapp(array $a, array $admin): void {
    $id = (int)$a['id'];
    $hist = wa_mensagens_atendimento($id);
    $cli = clinica_por_id((int)$a['clinica_id']);
    $numD = '';
    if (!empty($a['dentista_id'])) { $st = db()->prepare('SELECT telefone FROM dentistas WHERE id = ?'); $st->execute([$a['dentista_id']]); $numD = wa_numero((string)$st->fetchColumn()); }
    $numC = wa_numero((string)($cli['telefone'] ?? ''));
    $dest = [];
    if ($numD !== '') $dest['dentista'] = 'Dentista · ' . telefone_formatado($numD);
    if ($numC !== '' && $numC !== $numD) $dest['clinica'] = 'Clínica · ' . telefone_formatado($numC);
    $ROT = WA_GATILHOS + ['manual' => 'Mensagem', 'teste' => 'Teste', 'celular' => 'Pelo celular', 'recebida' => 'Recebida']; ?>
<section class="cartao" id="whatsapp">
  <h2>WhatsApp</h2>
  <?php if (!wa_configurado()): ?>
  <p class="vazio">WhatsApp ainda não conectado ao painel<?= !empty($admin['master']) ? ' — <a href="whatsapp-config.php">conectar</a>' : '' ?>. Enquanto isso, use os botões do cartão de arquivos.</p>
  <?php else: ?>
  <p class="dica"><?= !empty($cli['whatsapp_consentimento']) ? 'A clínica autorizou o WhatsApp: confirmação, lembrete da véspera, remarcação e arquivos saem sozinhos.' : 'A clínica não tem o aceite de WhatsApp no cadastro: nada sai sozinho, use os botões abaixo.' ?></p>
  <?php if (!$dest): ?><p class="vazio">A clínica e o dentista não têm WhatsApp cadastrado.</p><?php else: ?>
  <form method="post" action="whatsapp.php" class="wa-gatilhos"><?= csrf_campo() ?><input type="hidden" name="acao" value="gatilho"><input type="hidden" name="atendimento" value="<?= $id ?>">
    <label>Enviar para<select name="destino"><?php foreach ($dest as $k => $n): ?><option value="<?= $k ?>"><?= h($n) ?></option><?php endforeach; ?></select></label>
    <?php foreach (['agendado' => 'Enviar confirmação', 'vespera' => 'Enviar lembrete', 'remarcado' => 'Avisar remarcação', 'cancelado' => 'Avisar cancelamento'] as $g => $rot):
      if ($g === 'cancelado' && $a['status'] !== 'cancelado') continue; if ($g !== 'cancelado' && $a['status'] === 'cancelado') continue; ?>
      <button class="btn btn--line btn--sm" name="gatilho" value="<?= $g ?>" data-wa-gatilho="<?= $g ?>"><?= $rot ?></button>
    <?php endforeach; ?>
  </form>
  <form method="post" action="whatsapp.php" class="wa-abrir"><?= csrf_campo() ?><input type="hidden" name="acao" value="nova"><input type="hidden" name="numero" value="<?= h(isset($dest['dentista']) ? $numD : $numC) ?>">
    <button class="btn btn--line btn--sm">Abrir a conversa</button></form>
  <?php endif; ?>
  <?php if ($hist): ?>
  <div class="tabela-wrap"><table class="tabela tabela--wa"><thead><tr><th>Quando</th><th>Mensagem</th><th>Para</th><th>Situação</th></tr></thead><tbody>
  <?php foreach ($hist as $m): ?>
    <tr><td><?= h(date('d/m/Y H:i', strtotime($m['criado_em']))) ?></td><td><?= h($ROT[$m['gatilho']] ?? $m['gatilho']) ?><?= $m['admin_nome'] ? ' <small class="dica">· ' . h($m['admin_nome']) . '</small>' : ' <small class="dica">· automática</small>' ?></td>
      <td><?= h(telefone_formatado($m['numero'])) ?></td><td><span class="wa-check wa-check--<?= h($m['status']) ?>"></span> <?= h($m['status']) ?><?= $m['erro'] !== '' && $m['status'] !== 'enviada' ? ' <small class="dica">' . h($m['erro']) . '</small>' : '' ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
  <?php endif; ?>
</section>
<?php }

// ---------- Novo / converter orçamento ----------
if (isset($_GET['novo']) || $orcId) {
    $previa = null; $o = null;
    if ($orcId) {
        $ja = atendimento_do_orcamento($orcId);
        if ($ja) { header('Location: atendimentos.php?id=' . (int)$ja['id'] . '&ok=ja', true, 303); exit; }
        $st = db()->prepare('SELECT * FROM orcamentos WHERE id = ?'); $st->execute([$orcId]); $o = $st->fetch();
        if ($o) lixeira_bloquear_ficha('orcamento', $orcId, $admin, 'orcamentos.php');
        if (!$o) { http_response_code(404); painel_inicio('Não encontrado', $admin); echo '<h1>Orçamento não encontrado</h1>'; painel_fim(); exit; }
        $previa = orcamento_previa_conversao($o);
    }
    $base = $previa ? ['valor_centavos' => $previa['valor'], 'obs' => $previa['obs'], 'data_hora' => $previa['data_desejada'] ? $previa['data_desejada'] . ' 09:00' : '']
                    : ['clinica_id' => (int)($_GET['clinica'] ?? 0) ?: '', 'data_hora' => data_hora_normalizar($_GET['data'] ?? '') ?? ''];
    painel_inicio($o ? 'Converter ' . $o['numero'] : 'Novo atendimento', $admin); ?>
<p><a href="<?= $o ? 'orcamentos.php?id=' . (int)$o['id'] : 'atendimentos.php' ?>">← <?= $o ? 'Orçamento ' . h($o['numero']) : 'Atendimentos' ?></a></p>
<h1><?= $o ? 'Converter o orçamento ' . h($o['numero']) . ' em atendimento' : 'Novo atendimento' ?></h1>
<?= $erros ? aviso(implode("\n", $erros)) : '' ?>
<?php if ($previa): ?>
<section class="cartao">
  <h2>Clínica e dentista</h2>
  <dl class="chave">
    <dt>Clínica</dt><dd><?= $previa['clinica'] ? h($previa['clinica']['nome']) . ' <span class="status status--ok">já cadastrada</span>'
        : h($previa['nova_clinica']['nome']) . ' <span class="status status--confirmado">nova clínica será criada</span>' ?></dd>
    <dt>Dentista</dt><dd><?= $previa['dentista'] ? h($previa['dentista']['nome']) . ' <span class="status status--ok">já cadastrado</span>'
        : h($previa['novo_dentista']['nome'] ?: '—') . ($previa['novo_dentista']['nome'] ? ' <span class="status status--confirmado">será cadastrado</span>' : '') ?></dd>
    <?php if (!$previa['clinica']): ?><dt>Contato</dt><dd><?= h(telefone_formatado($previa['nova_clinica']['telefone'])) ?> · <?= h($previa['nova_clinica']['email']) ?></dd><?php endif; ?>
    <?php if ($previa['pendente']): ?><dt>Valor</dt><dd>orçamento com itens sob avaliação: confira o valor abaixo</dd><?php endif; ?>
  </dl>
</section>
<?php endif; ?>
<section class="cartao"><?php form_atendimento($o ? 'converter' : 'criar', $base, [], (bool)$erros, $MARCAS, $CONEXOES, $previa); ?></section>
<?php painel_fim(); exit;
}

// ---------- Ficha ----------
if ($id) {
    $a = atendimento_por_id($id);
    if ($a) lixeira_bloquear_ficha('atendimento', $id, $admin, 'atendimentos.php');
    if (!$a) { http_response_code(404); painel_inicio('Não encontrado', $admin); echo '<h1>Atendimento não encontrado</h1><p><a href="atendimentos.php">Voltar</a></p>'; painel_fim(); exit; }
    $itens = atendimento_itens($id);
    $eventos = atendimento_eventos($id);
    $outra = count(array_filter($itens, fn($x) => !(int)$x['mesma_marca']));
    $orc = null;
    if ($a['orcamento_id']) { $st = db()->prepare('SELECT id, numero FROM orcamentos WHERE id = ?'); $st->execute([$a['orcamento_id']]); $orc = $st->fetch(); }
    $erroEditar = $erros && ($_POST['acao'] ?? '') === 'editar';
    painel_inicio($a['numero'], $admin); ?>
<p><a href="atendimentos.php">← Atendimentos</a> · <a href="agenda.php?semana=<?= h(substr($a['data_hora'], 0, 10)) ?>">ver na agenda</a></p>
<h1>Atendimento <?= h($a['numero']) ?> <span class="status status--<?= h($a['status']) ?>"><?= h(ATD_STATUS[$a['status']] ?? $a['status']) ?></span></h1>
<?= !$erros && isset($MSG[$_GET['ok'] ?? '']) ? aviso($MSG[$_GET['ok']], 'ok') : '' ?>
<?= $erros ? aviso('Não foi salvo: ' . implode(' ', $erros)) : '' ?>
<?= isset(ATD_GOOGLE_AVISOS[$_GET['google'] ?? '']) ? aviso(...ATD_GOOGLE_AVISOS[$_GET['google']]) : '' ?>
<?= ['enviado' => aviso('Mensagem enviada pelo WhatsApp.', 'ok'), 'fila' => aviso('WhatsApp desconectado: a mensagem ficou na fila e sai quando reconectar.'), 'erro' => aviso('A mensagem automática do WhatsApp não foi enviada: veja o cartão WhatsApp.')][$_GET['wa'] ?? ''] ?? '' ?>
<?= isset($_GET['wa_aviso']) ? aviso(mb_substr((string)$_GET['wa_aviso'], 0, 200)) : '' ?>
<?= ($_GET['erro'] ?? '') === 'link' ? aviso('Envie pelo menos um arquivo antes de gerar o link.') : '' ?>
<?= $outra ? '<p class="aviso aviso--marca" role="status">' . $outra . ' implante(s) com componente de outra marca: confirmar com a clínica antes do escaneamento.</p>' : '' ?>
<div class="grade2">
<section class="cartao">
  <h2>Resumo</h2>
  <dl class="chave">
    <dt>Data</dt><dd><?= h(date('d/m/Y \à\s H:i', strtotime($a['data_hora']))) ?></dd>
    <dt>Clínica</dt><dd><a href="clinicas.php?id=<?= (int)$a['clinica_id'] ?>"><?= h($a['clinica_nome']) ?></a></dd>
    <dt>Dentista</dt><dd><?= h($a['dentista_nome'] ?: '—') ?></dd>
    <dt>Paciente</dt><dd><?= h($a['paciente_ref']) ?></dd>
    <dt>Laboratório</dt><dd><?= h($a['laboratorio_nome'] ?: '—') ?></dd>
    <dt>Valor</dt><dd><?= brl_painel($a['valor_centavos'] === null ? null : (int)$a['valor_centavos']) ?></dd>
    <?php if ($a['google_eventos'] !== ''): ?><dt>Google Agenda</dt><dd id="google-agenda">Na agenda (escaneamento e deslocamento)</dd><?php endif; ?>
    <?php if ($a['endereco']): ?><dt>Endereço</dt><dd><?= h($a['endereco']) ?></dd><?php endif; ?>
    <?php if ($orc): ?><dt>Orçamento</dt><dd><a href="orcamentos.php?id=<?= (int)$orc['id'] ?>"><?= h($orc['numero']) ?></a></dd><?php endif; ?>
    <?php if ($a['obs']): ?><dt>Observações</dt><dd><?= nl2br(h($a['obs'])) ?></dd><?php endif; ?>
  </dl>
  <?php $prox = ATD_TRANSICOES[$a['status']] ?? []; if ($prox): ?>
  <h3>Próximo passo</h3>
  <div class="acoes acoes--status">
    <?php foreach ($prox as $p): ?>
    <form method="post" class="form-status<?= $p === 'cancelado' ? ' confirmar' : '' ?>"<?= $p === 'cancelado' ? ' data-pergunta="Cancelar este atendimento?"' : '' ?>><?= csrf_campo() ?>
      <input type="hidden" name="acao" value="status"><input type="hidden" name="para" value="<?= h($p) ?>">
      <?php if ($p === 'pago'): ?><input name="nota" required maxlength="500" placeholder="Como foi pago (ex.: PIX 12/12)" aria-label="Nota do pagamento"><?php endif; ?>
      <button type="submit" class="btn <?= $p === 'cancelado' ? 'btn--perigo' : 'btn--gold' ?>" data-status="<?= h($p) ?>"><?= h($a['status'] === 'pre_agendado' && $p === 'agendado' ? 'Confirmar pedido' : ($a['status'] === 'pre_agendado' && $p === 'cancelado' ? 'Recusar pedido' : (ATD_ACAO_ROTULO[$p] ?? $p))) ?></button>
    </form>
    <?php endforeach; ?>
  </div><?php endif; ?>
</section>
<section class="cartao">
  <h2>Linha do tempo</h2>
  <ol class="linha-tempo">
  <?php foreach ($eventos as $ev): ?>
    <li><b><?= h($ev['para_status'] === 'remarcado' ? 'Remarcado' : (ATD_STATUS[$ev['para_status']] ?? $ev['para_status'])) ?></b>
      <span class="dica"><?= h(date('d/m/Y H:i', strtotime($ev['criado_em']))) ?><?= $ev['admin_nome'] ? ' · ' . h($ev['admin_nome']) : '' ?></span>
      <?= $ev['nota'] !== '' ? '<br><small>' . h($ev['nota']) . '</small>' : '' ?></li>
  <?php endforeach; ?>
  </ol>
</section>
</div>
<section class="cartao">
  <h2>Implantes e componentes</h2>
  <?php if (!$itens): ?><p class="vazio">Nenhum implante informado.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Dente</th><th>Implante</th><th>Conexão</th><th>Plataforma</th><th>Scan body</th><th>TiBase</th></tr></thead><tbody>
  <?php foreach ($itens as $it): ?>
    <tr class="<?= (int)$it['mesma_marca'] ? '' : 'outra-marca' ?>"><td><?= h($it['dente'] ?: '—') ?></td><td><?= h($it['marca_implante'] ?: '—') ?></td><td><?= h($it['conexao'] ?: '—') ?></td>
      <td><?= h($it['plataforma'] ?: '—') ?></td><td><?= h($it['scan_body'] ?: '—') ?></td>
      <td><?= h($it['tibase'] ?: '—') ?><?= (int)$it['mesma_marca'] ? '' : '<br><span class="alerta-marca">outra marca: confirmar com a clínica</span>' ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php cartao_arquivos($a, $itens); cartao_cobranca($a); cartao_guias($a, $erroGuia); cartao_whatsapp($a, $admin); ?>
<details class="cartao" id="editar"<?= $erroEditar ? ' open' : '' ?>>
  <summary><h2>Editar atendimento</h2></summary>
  <?= $erroEditar ? aviso('Não foi salvo. Corrija e salve de novo: ' . implode(' ', $erros)) : '' ?>
  <?php form_atendimento('editar', $a, $itens, $erroEditar, $MARCAS, $CONEXOES); ?>
</details>
<section class="cartao cartao--excluir"><?= botao_excluir('atendimento', $id, 'btn btn--perigo', 'Excluir atendimento') ?>
  <p class="dica">Vai para a lixeira por 30 dias, com os arquivos; o link de download para de abrir.</p></section>
<?php painel_fim(); exit;
}

// ---------- Lista ----------
$re = '/^\d{4}-\d{2}-\d{2}$/';
$de = preg_match($re, $_GET['de'] ?? '') ? $_GET['de'] : date('Y-m-01');
$ate = preg_match($re, $_GET['ate'] ?? '') ? $_GET['ate'] : date('Y-m-t', strtotime('+1 month'));
$status = isset(ATD_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '';
$cli = (int)($_GET['clinica'] ?? 0);
$lista = agenda_listar($de, $ate, $status, $cli);
$total = array_sum(array_map(fn($t) => $t['status'] === 'cancelado' ? 0 : (int)$t['valor_centavos'], $lista));
painel_inicio('Atendimentos', $admin); ?>
<h1>Atendimentos</h1>
<p class="acoes"><a class="btn btn--gold" href="atendimentos.php?novo=1">Novo atendimento</a> <a class="btn btn--line" href="agenda.php">Agenda da semana</a></p>
<?= isset($_GET['rastreio']) ? aviso('Guia não encontrada. Confira o código impresso ao lado do QR Code (GR + 10 caracteres).') : '' ?>
<?= guia_form_rastrear_html() ?>
<form class="filtros" method="get">
  <label>De<input type="date" name="de" value="<?= h($de) ?>"></label>
  <label>Até<input type="date" name="ate" value="<?= h($ate) ?>"></label>
  <label>Status<select name="status"><option value="">Todos</option><?php foreach (ATD_STATUS as $k => $n): ?><option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
  <label>Clínica<select name="clinica"><option value="0">Todas</option><?php foreach (clinicas_listar('', null) as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $cli === (int)$c['id'] ? ' selected' : '' ?>><?= h($c['nome']) ?></option><?php endforeach; ?></select></label>
  <button type="submit" class="btn btn--line">Filtrar</button>
</form>
<section class="cartao">
<?php if (!$lista): ?><p class="vazio">Nenhum atendimento no período.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Número</th><th>Data</th><th>Clínica</th><th>Paciente</th><th>Implantes</th><th class="num">Valor</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($lista as $t): ?>
    <tr><td><a href="atendimentos.php?id=<?= (int)$t['id'] ?>"><?= h($t['numero']) ?></a></td><td><?= h(date('d/m/Y H:i', strtotime($t['data_hora']))) ?></td>
      <td><?= h($t['clinica_nome']) ?><?= $t['dentista_nome'] ? '<br><small class="dica">' . h($t['dentista_nome']) . '</small>' : '' ?></td><td><?= h($t['paciente_ref']) ?></td>
      <td><?= (int)$t['n_itens'] ?><?= $t['n_outra_marca'] ? ' <span class="alerta-marca">' . (int)$t['n_outra_marca'] . ' outra marca</span>' : '' ?></td>
      <td class="num"><?= brl_painel($t['valor_centavos'] === null ? null : (int)$t['valor_centavos']) ?></td>
      <td><span class="status status--<?= h($t['status']) ?>"><?= h(ATD_STATUS[$t['status']] ?? $t['status']) ?></span></td></tr>
  <?php endforeach; ?></tbody>
  <tfoot><tr><th colspan="5"><?= count($lista) ?> atendimento(s) · total sem cancelados</th><th class="num"><?= brl_painel($total) ?></th><th></th></tr></tfoot></table></div><?php endif; ?>
</section>
<?php painel_fim();
