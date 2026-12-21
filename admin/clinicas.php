<?php
/* Clínicas (e dentistas/laboratórios clientes): lista, ficha, edição, dentistas e consentimento do WhatsApp. */
require __DIR__ . '/../app/painel.php';
require __DIR__ . '/../app/lixeira.php';
require_once __DIR__ . '/../app/portal.php';
require_once __DIR__ . '/../app/guias.php';
$admin = exigir_admin();
$aid = (int)$admin['id'];
$erros = [];
$ok = (string)($_GET['ok'] ?? '');
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$novo = isset($_GET['novo']);
$erroExtrato = null;
$erroEnvioGuia = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'salvar') {
        [$sid, $erros] = clinica_salvar($_POST, $id, $aid);
        if ($sid) { header('Location: clinicas.php?id=' . $sid . '&ok=salvo', true, 303); exit; }
    } elseif ($acao === 'ativo' && $id) {
        clinica_ativar($id, ($_POST['valor'] ?? '') === '1', $aid);
        header('Location: clinicas.php?id=' . $id . '&ok=situacao', true, 303); exit;
    } elseif ($acao === 'dentista' && $id) {
        [$did, $erros] = dentista_salvar($id, $_POST, inteiro_ou_null($_POST['dentista_id'] ?? '') ?: null, $aid);
        if ($did) { header('Location: clinicas.php?id=' . $id . '&ok=' . (!empty($_POST['dentista_id']) ? 'dentista_editado' : 'dentista') . '#dentistas', true, 303); exit; }
    } elseif ($acao === 'extrato_gerar' && $id) {
        [$gid, $erroExtrato] = guia_gerar_extrato($id, $_POST, $aid);
        if ($gid) { header('Location: clinicas.php?id=' . $id . '&ok=extrato&guia=' . $gid . '#extrato', true, 303); exit; }
    } elseif ($acao === 'guia_enviar' && $id) {
        $g = guia_por_id((int)($_POST['guia'] ?? 0));
        if ($g && (int)$g['clinica_id'] === $id && $g['tipo'] === 'extrato') {
            [$enviou, $avisoGuia] = guia_enviar((int)$g['id'], (string)($_POST['para'] ?? ''), $aid);
            if ($enviou) { header('Location: ' . 'clinicas.php?id=' . $id . '&ok=guia_enviada#extrato', true, 303); exit; }
            $erroEnvioGuia = $avisoGuia;
        }
    } elseif ($acao === 'guia_cancelar' && $id) {
        $g = guia_por_id((int)($_POST['guia'] ?? 0));
        if ($g && (int)$g['clinica_id'] === $id && $g['tipo'] === 'extrato') guia_cancelar((int)$g['id'], $aid);
        header('Location: clinicas.php?id=' . $id . '&ok=extrato_cancelado#extrato', true, 303); exit;
    } elseif ($acao === 'dentista_ativo' && $id) {
        dentista_ativar($id, (int)($_POST['dentista_id'] ?? 0), ($_POST['valor'] ?? '') === '1', $aid);
        header('Location: clinicas.php?id=' . $id . '&ok=dentista#dentistas', true, 303); exit;
    }
}

$MSG = ['salvo' => 'Cadastro salvo.', 'situacao' => 'Situação atualizada.', 'dentista' => 'Dentistas atualizados.', 'dentista_editado' => 'Dados do dentista salvos.', 'extrato' => 'Extrato gerado.', 'extrato_cancelado' => 'Extrato cancelado.', 'guia_enviada' => 'Extrato enviado pelo WhatsApp.'];
$regioes = regioes_ids();

/* Cartão Extrato: período, dentista e opções; lista dos extratos gerados */
function cartao_extrato(array $c, array $dentistas, ?array $erro): void {
    $f = $erro ? $_POST : guia_extrato_form_padrao();
    $v = fn(string $k) => (string)($f[$k] ?? '');
    $lista = guias_da_clinica((int)$c['id'], 'extrato');
    $destaque = (int)($_GET['guia'] ?? 0); ?>
<section class="cartao" id="extrato">
  <h2>Extrato do período</h2>
  <?= $erro ? aviso('O extrato não foi gerado: ' . implode(' ', $erro)) : '' ?>
  <?= !empty($GLOBALS['erroEnvioGuia']) ? aviso($GLOBALS['erroEnvioGuia']) : '' ?>
  <form method="post" class="form form--linha" id="form-extrato"><?= csrf_campo() ?><input type="hidden" name="acao" value="extrato_gerar">
    <label>De<input type="date" name="de" id="ex-de" required value="<?= h($v('de')) ?>"></label>
    <label>Até<input type="date" name="ate" id="ex-ate" required value="<?= h($v('ate')) ?>"></label>
    <label>Dentista<select name="dentista" id="ex-dentista"><option value="">Todos</option>
      <?php foreach ($dentistas as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $v('dentista') === (string)$d['id'] ? ' selected' : '' ?>><?= h($d['nome']) ?></option><?php endforeach; ?></select></label>
    <label class="check"><input type="checkbox" name="mostrar_pacientes" value="1" id="ex-pacientes"<?= $v('mostrar_pacientes') !== '' ? ' checked' : '' ?>> Mostrar pacientes</label>
    <label class="check"><input type="checkbox" name="mostrar_cobrancas" value="1" id="ex-cobrancas"<?= $v('mostrar_cobrancas') !== '' ? ' checked' : '' ?>> Mostrar cobranças e saldo</label>
    <label>Observação<input name="obs" id="ex-obs" maxlength="600" value="<?= h($v('obs')) ?>"></label>
    <button type="submit" class="btn btn--gold" id="ex-gerar">Gerar extrato</button>
  </form>
  <?php if ($lista): ?><div class="tabela-wrap"><table class="tabela" id="extratos-lista">
    <thead><tr><th>Nº</th><th>Período</th><th>Dentista</th><th>Gerado</th><th>Situação</th><th></th></tr></thead><tbody>
    <?php foreach ($lista as $g): $dd = json_decode($g['dados_json'], true) ?: []; ?><tr data-guia="<?= (int)$g['id'] ?>"<?= $destaque === (int)$g['id'] ? ' class="destaque"' : '' ?>>
      <td class="nowrap"><?= h(guia_numero_fmt((int)$g['id'])) ?><br><small class="dica"><?= h($g['codigo']) ?></small></td>
      <td><?= h($dd['periodo'] ?? '') ?></td><td><?= h($dd['dentista'] ?? '') ?></td>
      <td class="nowrap"><?= h(date('d/m/Y H:i', strtotime($g['criado_em']))) ?><br><small class="dica"><?= h($g['admin_nome'] ?? '') ?></small></td>
      <td><?= h(GUIA_SITUACOES[$g['situacao']] ?? $g['situacao']) ?></td>
      <td class="acoes-linha"><a class="btn btn--line btn--sm" data-guia-abrir="<?= (int)$g['id'] ?>" href="atendimentos.php?guia_pdf=<?= (int)$g['id'] ?>" target="_blank" rel="noopener">Abrir / imprimir</a>
        <?= guia_form_enviar_html($g) ?>
        <?php if ($g['situacao'] === 'valida'): ?><form method="post" class="confirmar" data-pergunta="Cancelar este extrato? O QR passa a mostrar &quot;cancelado&quot;."><?= csrf_campo() ?><input type="hidden" name="acao" value="guia_cancelar"><input type="hidden" name="guia" value="<?= (int)$g['id'] ?>"><button class="btn btn--line btn--sm" data-guia-cancelar="<?= (int)$g['id'] ?>">Cancelar</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php else: ?><p class="vazio">Nenhum extrato gerado ainda.</p><?php endif; ?>
</section>
<?php }

/* Formulário da clínica (novo ou edição); com erro, mostra o que foi digitado */
function form_clinica(array $c, array $regioes, bool $comErro): void {
    $v = fn($k, $pad = '') => h($comErro ? ($_POST[$k] ?? $pad) : ($c[$k] ?? $pad));
    $marcado = fn($k) => ($comErro ? !empty($_POST[$k]) : !empty($c[$k])) ? ' checked' : '';
    $tipoAtual = $comErro ? ($_POST['tipo'] ?? 'clinica') : ($c['tipo'] ?? 'clinica');
    $regAtual = $comErro ? ($_POST['regiao'] ?? '') : ($c['regiao'] ?? ''); ?>
  <form method="post" class="form form--grade form--clinica"><?= csrf_campo() ?><input type="hidden" name="acao" value="salvar">
    <label>Nome<input name="nome" required maxlength="120" value="<?= $v('nome') ?>"></label>
    <label>Tipo<select name="tipo"><?php foreach (CLINICA_TIPOS as $k => $n): ?><option value="<?= $k ?>"<?= $tipoAtual === $k ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
    <?php $pessoa = $comErro ? ($_POST['pessoa'] ?? 'PJ') : (($c['pessoa'] ?? '') ?: (strlen($c['documento'] ?? '') === 11 ? 'PF' : 'PJ')); ?>
    <fieldset class="pessoa largo" id="cli-pessoa"><legend>A nota fiscal sai para</legend>
      <label class="check"><input type="radio" name="pessoa" value="PJ"<?= $pessoa !== 'PF' ? ' checked' : '' ?>> Pessoa jurídica (CNPJ)</label>
      <label class="check"><input type="radio" name="pessoa" value="PF"<?= $pessoa === 'PF' ? ' checked' : '' ?>> Pessoa física (CPF)</label>
    </fieldset>
    <label><span data-pessoa-rotulo="documento"><?= $pessoa === 'PF' ? 'CPF' : 'CNPJ' ?></span><input name="documento" id="cli-documento" inputmode="numeric" maxlength="18" placeholder="<?= $pessoa === 'PF' ? '000.000.000-00' : '00.000.000/0000-00' ?>" value="<?= h($comErro ? ($_POST['documento'] ?? '') : documento_formatado($c['documento'] ?? '')) ?>">
      <small class="dica consulta-status" id="cli-documento-status" aria-live="polite"></small></label>
    <label><span data-pessoa-rotulo="razao"><?= $pessoa === 'PF' ? 'Nome completo (na nota)' : 'Razão social (na nota)' ?></span><input name="razao_social" id="cli-razao" maxlength="160" value="<?= $v('razao_social') ?>"></label>
    <label>E-mail<input name="email" id="cli-email" type="email" maxlength="160" value="<?= $v('email') ?>"></label>
    <label>WhatsApp / telefone<input name="telefone" inputmode="tel" maxlength="25" value="<?= h($comErro ? ($_POST['telefone'] ?? '') : telefone_formatado($c['telefone'] ?? '')) ?>"></label>
    <label>CEP<input name="cep" id="cli-cep" inputmode="numeric" maxlength="9" placeholder="00000-000" autocomplete="postal-code" value="<?= h($comErro ? ($_POST['cep'] ?? '') : cep_formatado($c['cep'] ?? '')) ?>">
      <small class="dica consulta-status" id="cli-cep-status" aria-live="polite">Digite o CEP: o endereço vem sozinho.</small></label>
    <label class="cli-rua">Endereço (rua, avenida)<input name="endereco" id="cli-endereco" maxlength="240" autocomplete="address-line1" value="<?= $v('endereco') ?>"></label>
    <label>Número<input name="numero" id="cli-numero" maxlength="20" value="<?= $v('numero') ?>"></label>
    <label>Complemento<input name="complemento" id="cli-complemento" maxlength="80" placeholder="sala, bloco…" value="<?= $v('complemento') ?>"></label>
    <label>Bairro<input name="bairro" id="cli-bairro" maxlength="80" value="<?= $v('bairro') ?>"></label>
    <label>Cidade<input name="cidade" id="cli-cidade" maxlength="80" value="<?= $v('cidade') ?>"></label>
    <label>UF<select name="uf" id="cli-uf"><option value="">—</option><?php $ufAtual = $comErro ? ($_POST['uf'] ?? '') : ($c['uf'] ?? ''); foreach (UFS as $u): ?><option<?= $ufAtual === $u ? ' selected' : '' ?>><?= $u ?></option><?php endforeach; ?></select></label>
    <label>Região (taxa de deslocamento)<select name="regiao"><option value="">—</option><?php foreach ($regioes as $k => $n): ?><option value="<?= h($k) ?>"<?= $regAtual === $k ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
    <label>Dia de vencimento do fechamento<input name="dia_vencimento" type="number" min="1" max="28" value="<?= $v('dia_vencimento', '10') ?>"></label>
    <label class="check"><input type="checkbox" name="parceira" value="1"<?= $marcado('parceira') ?>> Parceira (fechamento mensal)</label>
    <label class="check largo"><input type="checkbox" name="whatsapp_consentimento" value="1"<?= $marcado('whatsapp_consentimento') ?>> Autoriza mensagens automáticas no WhatsApp
      <?php if (!empty($c['whatsapp_consentimento'])): ?><small class="dica">(desde <?= h(date('d/m/Y H:i', strtotime($c['whatsapp_consentimento']))) ?>)</small><?php endif; ?></label>
    <label class="largo">Observações<textarea name="obs" rows="3" maxlength="2000"><?= $v('obs') ?></textarea></label>
    <div class="acoes largo"><button type="submit" class="btn btn--gold">Salvar</button></div>
  </form>
<?php }

// ---------- Nova clínica ----------
if ($novo) {
    painel_inicio('Nova clínica', $admin); ?>
<p><a href="clinicas.php">← Clínicas</a></p>
<h1>Nova clínica</h1>
<?= $erros ? aviso(implode("\n", $erros)) : '' ?>
<section class="cartao"><?php form_clinica([], $regioes, (bool)$erros); ?></section>
<?php painel_fim(); exit;
}

// ---------- Ficha ----------
if ($id) {
    $c = clinica_por_id($id);
    if ($c) lixeira_bloquear_ficha('clinica', $id, $admin, 'clinicas.php');
    if (!$c) { http_response_code(404); painel_inicio('Não encontrada', $admin); echo '<h1>Clínica não encontrada</h1><p><a href="clinicas.php">Voltar</a></p>'; painel_fim(); exit; }
    $dentistas = dentistas_da_clinica($id);
    // Dentista em edição (?dentista=ID ou o que voltou com erro do formulário)
    $erroDentista = $erros && ($_POST['acao'] ?? '') === 'dentista';
    $dEdId = (int)($erroDentista ? ($_POST['dentista_id'] ?? 0) : ($_GET['dentista'] ?? 0));
    $dEd = null;
    foreach ($dentistas as $x) if ((int)$x['id'] === $dEdId) $dEd = $x;
    $st = db()->prepare('SELECT * FROM atendimentos WHERE clinica_id = ? AND excluido_em IS NULL ORDER BY data_hora DESC LIMIT 15'); $st->execute([$id]);
    $atds = $st->fetchAll();
    $acessos = portal_usuarios_da_clinica($id);
    $erroForm = $erros && ($_POST['acao'] ?? '') === 'salvar';
    painel_inicio($c['nome'], $admin); ?>
<p><a href="clinicas.php">← Clínicas</a></p>
<h1><?= h($c['nome']) ?> <span class="status"><?= h(CLINICA_TIPOS[$c['tipo']] ?? $c['tipo']) ?></span>
  <?= $c['parceira'] ? '<span class="status status--convite">parceira</span>' : '' ?>
  <?= !$c['ativo'] ? '<span class="status status--cancelado">inativa</span>' : '' ?>
  <?= $c['whatsapp_consentimento'] ? '<span class="status status--ok">WhatsApp autorizado</span>' : '' ?></h1>
<?= isset($MSG[$ok]) ? aviso($MSG[$ok], 'ok') : '' ?>
<?= $erros ? aviso(implode("\n", $erros)) : '' ?>
<p class="acoes"><a class="btn btn--gold" href="atendimentos.php?novo=1&amp;clinica=<?= $id ?>">Novo atendimento</a>
  <?php if ($c['telefone']): ?><a class="btn btn--line" href="https://wa.me/<?= h($c['telefone']) ?>" target="_blank" rel="noopener">WhatsApp <?= h(telefone_formatado($c['telefone'])) ?></a><?php endif; ?></p>
<section class="cartao">
  <h2>Dados</h2>
  <?php if ($falta = clinica_pendencias_nf($c)): ?><p class="aviso aviso--alerta" id="cli-pendencias">Para emitir nota fiscal, falta no cadastro: <?= h(implode(', ', $falta)) ?>.</p><?php endif; ?>
  <?php form_clinica($c, $regioes, $erroForm); ?>
</section>
<section class="cartao" id="dentistas">
  <h2>Dentistas</h2>
  <?php if (!$dentistas): ?><p class="vazio">Nenhum dentista cadastrado.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Nome</th><th>CRO</th><th>WhatsApp</th><th>E-mail</th><th>Situação</th><th></th></tr></thead><tbody>
  <?php foreach ($dentistas as $d): ?>
    <tr<?= $dEd && (int)$dEd['id'] === (int)$d['id'] ? ' class="linha-editando"' : '' ?>><td><?= h($d['nome']) ?></td><td><?= h($d['cro'] ?: '—') ?></td><td><?= h($d['telefone'] ? telefone_formatado($d['telefone']) : '—') ?></td><td><?= h($d['email'] ?: '—') ?></td>
      <td><span class="status"><?= $d['ativo'] ? 'ativo' : 'inativo' ?></span></td>
      <td><div class="acoes-linha"><a class="btn btn--line btn--sm" data-editar-dentista="<?= (int)$d['id'] ?>" href="clinicas.php?id=<?= $id ?>&amp;dentista=<?= (int)$d['id'] ?>#form-dentista">Editar</a>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="dentista_ativo"><input type="hidden" name="dentista_id" value="<?= (int)$d['id'] ?>"><input type="hidden" name="valor" value="<?= $d['ativo'] ? '0' : '1' ?>">
        <button type="submit" class="btn btn--line btn--sm"><?= $d['ativo'] ? 'Desativar' : 'Reativar' ?></button></form>
        <?= botao_excluir('dentista', (int)$d['id'], 'btn btn--line btn--sm btn--excluir') ?></div></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
  <?php $vd = fn($k) => h($erroDentista ? ($_POST[$k] ?? '') : ($dEd[$k] ?? ''));
  if ($dEd): ?><h3 class="dentista-editar-titulo">Editar dentista: <?= h($dEd['nome']) ?></h3><?php endif; ?>
  <form method="post" class="form form--linha" id="form-dentista"><?= csrf_campo() ?><input type="hidden" name="acao" value="dentista">
    <?php if ($dEd): ?><input type="hidden" name="dentista_id" value="<?= (int)$dEd['id'] ?>"><?php endif; ?>
    <label>Nome<input name="nome" required maxlength="120" value="<?= $vd('nome') ?>"<?= $dEd ? ' autofocus' : '' ?>></label>
    <label>CRO<input name="cro" maxlength="30" value="<?= $vd('cro') ?>"></label>
    <label>WhatsApp<input name="telefone" inputmode="tel" maxlength="25" value="<?= $erroDentista ? h($_POST['telefone'] ?? '') : h(($dEd['telefone'] ?? '') !== '' ? telefone_formatado($dEd['telefone']) : '') ?>"></label>
    <label>E-mail<input name="email" type="email" maxlength="160" value="<?= $vd('email') ?>"></label>
    <?php if ($dEd): ?><button type="submit" class="btn btn--gold" id="dentista-salvar">Salvar alterações</button><a class="btn btn--line" href="clinicas.php?id=<?= $id ?>#dentistas">Cancelar</a>
    <?php else: ?><button type="submit" class="btn btn--line">Adicionar dentista</button><?php endif; ?>
  </form>
</section>
<section class="cartao" id="portal">
  <h2>Acesso ao portal</h2>
  <?php if (!$acessos): ?><p class="vazio">Ninguém desta clínica entra no portal ainda.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela" id="portal-pessoas"><thead><tr><th>Pessoa</th><th>Papel</th><th>Último acesso</th><th>Situação</th></tr></thead><tbody>
  <?php foreach ($acessos as $p): [, $sitNome, $sitCls] = portal_situacao($p); ?>
    <tr><td><?= h($p['nome']) ?><?= $p['dentista_nome'] ? ' <small class="dica">(' . h($p['dentista_nome']) . ')</small>' : '' ?></td>
      <td><span class="papel papel--<?= h($p['papel']) ?>"><?= h(PORTAL_PAPEIS[$p['papel']]) ?></span></td>
      <td><?= $p['ultimo_acesso'] ? h(date('d/m/Y H:i', strtotime($p['ultimo_acesso']))) : '—' ?></td>
      <td><span class="status status--<?= $sitCls ?>"><?= $sitNome ?></span></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
  <p class="acoes"><a class="btn btn--line" id="portal-convidar" href="acessos.php?clinica=<?= $id ?>#convidar">Convidar pessoa para o portal</a></p>
</section>
<section class="cartao">
  <h2>Últimos atendimentos</h2>
  <?php if (!$atds): ?><p class="vazio">Nenhum atendimento ainda.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Número</th><th>Data</th><th>Paciente</th><th class="num">Valor</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($atds as $t): ?>
    <tr><td><a href="atendimentos.php?id=<?= (int)$t['id'] ?>"><?= h($t['numero']) ?></a></td><td><?= h(date('d/m/Y H:i', strtotime($t['data_hora']))) ?></td>
      <td><?= h($t['paciente_ref']) ?></td><td class="num"><?= brl_painel($t['valor_centavos'] === null ? null : (int)$t['valor_centavos']) ?></td>
      <td><span class="status status--<?= h($t['status']) ?>"><?= h(ATD_STATUS[$t['status']] ?? $t['status']) ?></span></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php cartao_extrato($c, $dentistas, $erroExtrato); ?>
<section class="cartao">
  <form method="post" class="confirmar" data-pergunta="<?= $c['ativo'] ? 'Desativar ' . h($c['nome']) . '? Ela some das listas, mas o histórico fica guardado.' : '' ?>"><?= csrf_campo() ?>
    <input type="hidden" name="acao" value="ativo"><input type="hidden" name="valor" value="<?= $c['ativo'] ? '0' : '1' ?>">
    <button type="submit" class="btn <?= $c['ativo'] ? 'btn--line' : 'btn--line' ?>"><?= $c['ativo'] ? 'Desativar cadastro' : 'Reativar cadastro' ?></button>
  </form>
  <?= botao_excluir('clinica', $id, 'btn btn--perigo', 'Excluir clínica') ?>
  <p class="dica">Desativar guarda o histórico. Excluir manda para a lixeira (30 dias), com os dentistas e atendimentos da clínica.</p>
</section>
<?php painel_fim(); exit;
}

// ---------- Lista ----------
$busca = mb_substr(trim((string)($_GET['busca'] ?? '')), 0, 80);
$inativas = isset($_GET['inativas']);
$lista = clinicas_listar($busca, $inativas ? null : true);
painel_inicio('Clínicas', $admin); ?>
<h1>Clínicas</h1>
<p class="acoes"><a class="btn btn--gold" href="clinicas.php?novo=1">Nova clínica</a> <a class="btn btn--line" href="laboratorios.php">Laboratórios</a></p>
<form class="filtros" method="get">
  <label>Busca (nome, CNPJ/CPF, e-mail, telefone)<input name="busca" value="<?= h($busca) ?>" maxlength="80"></label>
  <label class="check"><input type="checkbox" name="inativas" value="1"<?= $inativas ? ' checked' : '' ?>> Mostrar inativas</label>
  <button type="submit" class="btn btn--line">Filtrar</button>
</form>
<section class="cartao">
<?php if (!$lista): ?><p class="vazio">Nenhuma clínica cadastrada<?= $busca !== '' ? ' com essa busca' : '' ?>.</p><?php else: ?>
  <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Nome</th><th>Tipo</th><th>Documento</th><th>WhatsApp</th><th>Cidade</th><th></th></tr></thead><tbody>
  <?php foreach ($lista as $c): ?>
    <tr><td><a href="clinicas.php?id=<?= (int)$c['id'] ?>"><?= h($c['nome']) ?></a></td><td><?= h(CLINICA_TIPOS[$c['tipo']] ?? '') ?></td>
      <td><?= h($c['documento'] ? documento_formatado($c['documento']) : '—') ?></td><td><?= h($c['telefone'] ? telefone_formatado($c['telefone']) : '—') ?></td><td><?= h($c['cidade'] ?: '—') ?></td>
      <td><?= $c['parceira'] ? '<span class="status status--convite">parceira</span> ' : '' ?><?= !$c['ativo'] ? '<span class="status status--cancelado">inativa</span>' : '' ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php painel_fim();
