/* Testes de navegador do portal das clínicas (B4, etapa 1): entrada (senha e código), convite, equipe, papéis,
   isolamento entre clínicas, Acessos do portal no painel e celular. Sobe o próprio servidor PHP (porta 8194).
   Uso: node tests/portal.js [pasta-temporaria]  (Playwright instalado) */
const { chromium } = require("playwright");
const { spawn, execFileSync } = require("child_process");
const crypto = require("crypto"), fs = require("fs"), os = require("os"), path = require("path");

const RAIZ = path.join(__dirname, "..");
const DADOS = path.join(process.argv[2] || os.tmpdir(), "grscan-portal-" + process.pid);
const PORTA = 8194, BASE = "http://127.0.0.1:" + PORTA;
const SENHA = "senha-forte-do-teste-123";
const SHOTS = process.env.GRSCAN_CAPTURAS || "";
const ENV = { ...process.env, GRSCAN_DADOS: DADOS, GRSCAN_SEM_EMAIL: "1", GRSCAN_SEM_LIMITE: "1" };
const results = [];
const ok = (name, cond, info = "") => { results.push({ name, pass: !!cond }); console.log((cond ? "PASS " : "FAIL ") + name + (cond ? "" : "  -> " + String(info).slice(0, 300))); };

function base32dec(s) {
  const A = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567"; let bits = "";
  for (const c of s.replace(/[\s=]/g, "").toUpperCase()) bits += A.indexOf(c).toString(2).padStart(5, "0");
  const bytes = []; for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(bytes);
}
function totp(segredo, t = Date.now() / 1000) {
  const cont = Buffer.alloc(8); cont.writeBigUInt64BE(BigInt(Math.floor(t / 30)));
  const h = crypto.createHmac("sha1", base32dec(segredo)).update(cont).digest();
  const o = h[19] & 15, n = ((h[o] & 127) << 24) | (h[o + 1] << 16) | (h[o + 2] << 8) | h[o + 3];
  return String(n % 1e6).padStart(6, "0");
}
const php = (codigo) => execFileSync("php", ["-r", "require '" + RAIZ + "/app/clinicas.php'; require_once '" + RAIZ + "/app/portal.php'; " + codigo], { env: ENV }).toString();
const mensagens = () => { const f = path.join(DADOS, "portal-mensagens-teste.txt"); return fs.existsSync(f) ? fs.readFileSync(f, "utf8").trim().split("\n").map((l) => JSON.parse(l)) : []; };
const ultima = () => mensagens().slice(-1)[0] || {};

(async () => {
  fs.rmSync(DADOS, { recursive: true, force: true }); fs.mkdirSync(DADOS, { recursive: true });
  const srv = spawn("php", ["-S", "127.0.0.1:" + PORTA, "-t", RAIZ], { env: ENV, stdio: "ignore" });
  await new Promise((r) => setTimeout(r, 800));
  const b = await chromium.launch();
  const erros = [];
  const novaPagina = async (opc = { viewport: { width: 1280, height: 900 } }) => {
    const ctx = await b.newContext(opc); const p = await ctx.newPage();
    p.on("pageerror", (e) => erros.push(e.message));
    p.on("console", (m) => { if (m.type() === "error") erros.push(m.text()); });
    return p;
  };
  const p = await novaPagina();
  const foto = async (pg, nome) => { if (SHOTS) { await pg.waitForTimeout(1200); await pg.screenshot({ path: path.join(SHOTS, nome + ".png"), fullPage: true }); } };
  try {
    // ---------- Sem login ----------
    for (const pg of ["index.php", "equipe.php"]) {
      const r = await p.request.get(BASE + "/clinica/" + pg, { maxRedirects: 0 });
      ok("sem login: " + pg + " vai para entrar", r.status() === 302 && /entrar\.php/.test(r.headers()["location"] || ""), r.status());
    }
    const r = await p.request.get(BASE + "/admin/acessos.php", { maxRedirects: 0 });
    ok("sem login: Acessos do portal (painel) vai para entrar", r.status() === 302, r.status());

    // ---------- Tela de entrada ----------
    await p.goto(BASE + "/clinica/entrar.php");
    ok("entrar: fundo escuro com movimento", await p.evaluate(() => document.body.classList.contains("login-escuro")));
    ok("entrar: título neutro 'Acesse o portal'", (await p.textContent("h1")).replace(/\s+/g, " ").trim() === "Acesse o portal");
    ok("entrar: sem 'bem-vinda/bem-vindo'", !/bem-vind/i.test(await p.textContent("body")));
    ok("entrar: abas senha e código", (await p.locator("#aba-senha.ativo").count()) === 1 && (await p.locator("#aba-codigo").count()) === 1);
    await p.fill("#login", "ninguem@x.test"); await p.fill("#senha", "qualquer1"); await p.click("#entrar");
    ok("entrar: senha errada mostra erro genérico", (await p.textContent(".aviso--erro")).includes("não conferem"));
    await foto(p, "portal-entrar");
    await p.goto(BASE + "/entrar/");
    ok("área restrita: cartão das clínicas leva ao portal", (await p.getAttribute("#entrar-clinica", "href")) === "../clinica/entrar.php");

    // ---------- Painel: instalação, login e dados ----------
    await p.goto(BASE + "/admin/instalar.php");
    const chave = fs.readFileSync(path.join(DADOS, "grscan-config.php"), "utf8").match(/'chave_instalacao'\s*=>\s*'([^']+)'/)[1];
    await p.fill("[name=chave]", chave); await p.fill("[name=nome]", "Gabriel Teste");
    await p.fill("[name=senha]", SENHA); await p.fill("[name=senha2]", SENHA); await p.click("button[type=submit]");
    await p.waitForSelector("#totp-segredo");
    const segredo = (await p.textContent("#totp-segredo")).replace(/\s/g, "");
    await p.fill("[name=codigo]", totp(segredo)); await p.click("button[type=submit]");
    await p.waitForURL(/admin\/(index\.php)?$/);
    const ids = JSON.parse(php(`
      [$a] = clinica_salvar(['nome' => 'Clínica Sorriso Barra', 'regiao' => 'niteroi', 'cidade' => 'Rio de Janeiro'], null, 1);
      [$b] = clinica_salvar(['nome' => 'Odonto Recreio', 'regiao' => 'niteroi'], null, 1);
      [$da] = dentista_salvar((int)$a, ['nome' => 'Dra. Ana Costa'], null, 1);
      [$db] = dentista_salvar((int)$b, ['nome' => 'Dr. Beto'], null, 1);
      $ag = function ($c, $d, $n, $s, $dias) { db()->prepare('INSERT INTO atendimentos (numero, clinica_id, dentista_id, paciente_ref, data_hora, status, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$n, $c, $d, 'J.P.', date('Y-m-d H:i:s', strtotime("$dias days")), $s, agora(), agora()]); };
      $ag($a, $da, 'SB-0142', 'confirmado', 3); $ag($a, null, 'SB-0139', 'arquivos_enviados', -2); $ag($b, $db, 'OR-0007', 'agendado', 1);
      $id = fn($n) => (int)db()->query("SELECT id FROM atendimentos WHERE numero = '$n'")->fetchColumn();
      atendimento_itens_salvar($id('SB-0139'), [['dente' => '36', 'marca_implante' => 'Neodent', 'scan_body' => 'Neodent GM', 'tibase' => '1,5']]);
      @mkdir(pasta_arquivos() . '/t', 0700, true); file_put_contents(pasta_arquivos() . '/t/arcada.stl', 'solid arcada');
      db()->prepare('INSERT INTO arquivos (atendimento_id, nome, caminho, tamanho, sha256, criado_em, apagar_em) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$id('SB-0139'), '0139-arcada.stl', 't/arcada.stl', 12, 'x', agora(), data_mais_dias(90)]);
      $arq = (int)db()->lastInsertId();
      echo json_encode(['a' => $a, 'b' => $b, 'da' => $da, 'db' => $db, 'c142' => $id('SB-0142'), 'c139' => $id('SB-0139'), 'arq' => $arq]);`));

    ok("painel: menu Operação tem 'Acessos do portal'", (await p.locator('.sidebar a[href="acessos.php"]').count()) === 1);
    await p.goto(BASE + "/admin/acessos.php");
    ok("acessos: começa vazio, com instrução", (await p.textContent("main")).includes("Ninguém com acesso ainda"));
    await p.selectOption("#a-clinica", String(ids.a)); await p.fill("#a-nome", "Mariana Souza");
    await p.fill("#a-email", "mariana@sorriso.test"); await p.fill("#a-celular", "(21) 99999-1234");
    await p.selectOption("#a-papel", "responsavel"); await p.click("#a-convidar");
    ok("acessos: convite enviado por WhatsApp e e-mail", (await p.textContent(".aviso--ok")).includes("WhatsApp e e-mail"));
    ok("acessos: pessoa na lista como convite enviado", (await p.textContent("#acessos")).includes("Mariana Souza") && (await p.textContent("#acessos")).includes("Convite enviado"));
    ok("acessos: indicadores contam o convite", (await p.textContent("#acessos-kpis")).replace(/\s+/g, " ").match(/Convites pendentes ?1\b/));
    await p.selectOption("#a-clinica", String(ids.b)); await p.fill("#a-nome", "Repetida"); await p.fill("#a-email", "mariana@sorriso.test"); await p.click("#a-convidar");
    ok("acessos: e-mail repetido é recusado e o formulário fica preenchido", (await p.textContent(".aviso--erro")).includes("já tem acesso") && (await p.inputValue("#a-nome")) === "Repetida");
    await foto(p, "portal-acessos");
    const convite = ultima().texto.match(/clinica\/convite\.php\?t=([0-9a-f]{64})/);
    ok("convite: mensagem com o link do portal", !!convite && ultima().texto.includes("Clínica Sorriso Barra"));

    // ---------- Responsável: convite → senha → início ----------
    const resp = await novaPagina();
    await resp.goto(BASE + "/clinica/convite.php?t=" + convite[1]);
    ok("convite: mostra a clínica e o papel", (await resp.textContent("#convite-quem")).includes("Clínica Sorriso Barra") && (await resp.textContent("#convite-quem")).includes("Responsável"));
    await resp.fill("#senha", "sosoletras"); await resp.fill("#senha2", "sosoletras"); await resp.click("#convite-salvar");
    ok("convite: senha fraca é recusada", (await resp.textContent(".aviso--erro")).includes("letras e números"));
    await resp.fill("#senha", "sorriso2026"); await resp.fill("#senha2", "sorriso2026"); await resp.click("#convite-salvar");
    await resp.waitForURL(/clinica\/index\.php/);
    ok("início: olá com o primeiro nome", (await resp.textContent("h1")).includes("Mariana"));
    ok("início: nome da clínica na barra lateral", (await resp.textContent("#portal-clinica")).includes("Clínica Sorriso Barra"));
    ok("início: 4 cartões (com Em aberto)", (await resp.locator("#cards .card").count()) === 4 && (await resp.locator("#card-aberto").count()) === 1);
    ok("início: casos recentes da clínica", (await resp.textContent("#recentes")).includes("SB-0142") && !(await resp.textContent("#recentes")).includes("OR-0007"));
    ok("início: Equipe no menu do Responsável", (await resp.locator('.sidebar a[href="equipe.php"]').count()) === 1);
    ok("início: itens futuros marcados em breve", (await resp.locator(".sidebar .nav-item--breve").count()) === 2);
    await foto(resp, "portal-inicio");
    await resp.goto(BASE + "/clinica/convite.php?t=" + convite[1]);
    ok("convite: link usado não vale de novo", (await resp.textContent("h1")).includes("vencido"));

    // ---------- Equipe ----------
    await resp.goto(BASE + "/clinica/equipe.php");
    ok("equipe: responsável aparece como você, sem bloquear a si mesma", (await resp.textContent("#equipe")).includes("(você)") && (await resp.locator("#equipe tr", { hasText: "Mariana" }).locator("button", { hasText: "Bloquear" }).count()) === 0);
    await resp.fill("#p-nome", "Dra. Ana Costa"); await resp.fill("#p-celular", "(21) 98888-7777");
    await resp.selectOption("#p-papel", "dentista"); await resp.click("#p-salvar");
    ok("equipe: dentista sem escolher qual é recusado", (await resp.textContent(".aviso--erro")).includes("qual dentista"));
    await resp.selectOption("#p-dentista", String(ids.da)); await resp.click("#p-salvar");
    ok("equipe: dentista convidada", (await resp.textContent(".aviso--ok")).includes("Convite enviado para Dra. Ana Costa"));
    ok("equipe: convite saiu pelo WhatsApp", ultima().canal === "whatsapp" && ultima().para === "5521988887777" && ultima().texto.includes("Mariana Souza convidou"));
    await resp.fill("#p-nome", "Júlia Prado"); await resp.fill("#p-email", "julia@sorriso.test"); await resp.selectOption("#p-papel", "secretaria"); await resp.click("#p-salvar");
    const linhaJulia = resp.locator("#equipe tr", { hasText: "Júlia Prado" });
    ok("equipe: secretaria na lista", (await linhaJulia.count()) === 1 && (await linhaJulia.textContent()).includes("Secretaria"));
    await linhaJulia.locator("button", { hasText: "Bloquear" }).click();
    ok("equipe: bloquear", (await resp.locator("#equipe tr", { hasText: "Júlia Prado" }).textContent()).includes("Bloqueada"));
    await resp.locator("#equipe tr", { hasText: "Júlia Prado" }).locator("button", { hasText: "Remover" }).click();
    ok("equipe: remover", (await resp.locator("#equipe tr", { hasText: "Júlia Prado" }).count()) === 0);
    await resp.locator("#equipe tr", { hasText: "Mariana" }).locator("a", { hasText: "Editar" }).click();
    await resp.selectOption("#p-papel", "secretaria"); await resp.click("#p-salvar");
    ok("equipe: a clínica não fica sem Responsável", (await resp.textContent(".aviso--erro")).includes("pelo menos um Responsável"));
    await foto(resp, "portal-equipe");

    // ---------- Sair ----------
    await resp.click("#portal-sair");
    await resp.waitForURL(/entrar\.php\?saiu=1/);
    ok("sair: volta para entrar", (await resp.textContent(".aviso--ok")).includes("saiu"));
    const r2 = await resp.request.get(BASE + "/clinica/index.php", { maxRedirects: 0 });
    ok("sair: sessão encerrada", r2.status() === 302);
    await resp.fill("#login", "mariana@sorriso.test"); await resp.fill("#senha", "sorriso2026"); await resp.click("#entrar");
    await resp.waitForURL(/clinica\/index\.php/);
    ok("entrar com senha: funciona", (await resp.textContent("h1")).includes("Mariana"));

    // ---------- Casos e arquivos (etapa 2) ----------
    await resp.click('.sidebar a[href="casos.php"]');
    ok("casos: lista os casos da clínica", (await resp.locator("#casos tbody tr").count()) === 2 && !(await resp.textContent("#casos")).includes("OR-0007"));
    await resp.click("#filtros >> text=Arquivos prontos");
    ok("casos: filtro arquivos prontos", (await resp.locator("#casos tbody tr").count()) === 1 && (await resp.textContent("#casos")).includes("SB-0139"));
    await resp.goto(BASE + "/clinica/casos.php?busca=zzz");
    ok("casos: busca sem resultado avisa", await resp.isVisible("#casos-vazio"));
    await resp.goto(BASE + "/clinica/casos.php");
    await resp.click("#casos >> text=#SB-0139");
    ok("caso: abre com arquivos, componentes e andamento", (await resp.textContent("#tabela-arquivos")).includes("0139-arcada.stl") && (await resp.textContent("#itens")).includes("Neodent GM") && (await resp.locator("#linha-do-tempo li").count()) >= 2);
    const dl = await resp.request.get(BASE + "/clinica/baixar.php?id=" + ids.arq);
    ok("baixar: arquivo do caso", dl.status() === 200 && (await dl.text()) === "solid arcada", dl.status());
    const csrf = await resp.getAttribute("form.acoes-caso input[name=csrf]", "value");
    const lab = await resp.request.post(BASE + "/clinica/caso.php?id=" + ids.c139, { form: { csrf, id: String(ids.c139), acao: "laboratorio" }, maxRedirects: 0 });
    const destino = decodeURIComponent(lab.headers()["location"] || "");
    ok("enviar ao laboratório: abre o WhatsApp com link de download", lab.status() === 303 && destino.startsWith("https://wa.me/") && /\/arquivos\/\?t=[A-Za-z0-9_-]{43}/.test(destino) && destino.includes("TiBase 1,5"), destino.slice(0, 200));
    ok("caso: falar sobre o caso leva o número", decodeURIComponent(await resp.getAttribute("#falar-caso", "href")).includes("SB-0139"));
    await foto(resp, "portal-caso");
    const r404 = await resp.request.get(BASE + "/clinica/caso.php?id=999999");
    ok("caso: inexistente dá 404", r404.status() === 404);

    // ---------- Novidades (etapa 2) ----------
    php(`atendimento_mudar_status(${ids.c142}, 'realizado', 1);`);
    await resp.goto(BASE + "/clinica/index.php");
    ok("sininho: mostra novidade nova", (await resp.textContent("#portal-sino")).trim() === "1");
    ok("início: novidade do caso", (await resp.textContent("#inicio-novidades")).includes("SB-0142 realizado"));
    await resp.click("#portal-sino");
    ok("novidades: lista e marca como vista", (await resp.textContent("#novidades")).includes("SB-0142") && (await resp.locator("#portal-sino b").count()) === 0);
    await resp.goto(BASE + "/clinica/index.php");
    ok("sininho: zera depois de ver", (await resp.locator("#portal-sino b").count()) === 0);

    // ---------- Dentista: entra com código, vê só os dele ----------
    const dent = await novaPagina({ ...require("playwright").devices["iPhone 13"] });
    await dent.goto(BASE + "/clinica/entrar.php?modo=codigo");
    await dent.fill("#login", "(21) 98888-7777"); await dent.click("#pedir-codigo");
    ok("código: avisa o canal", (await dent.textContent(".aviso--ok")).includes("WhatsApp"));
    const codigo = ultima().texto.match(/(\d{6})/)[1];
    await dent.fill("#codigo", codigo === "000000" ? "111111" : "000000"); await dent.click("#entrar-codigo");
    ok("código: errado é recusado", (await dent.textContent(".aviso--erro")).includes("Código inválido"));
    await dent.fill("#codigo", codigo); await dent.click("#entrar-codigo");
    await dent.waitForURL(/clinica\/index\.php/);
    ok("código: entra no portal", (await dent.textContent("h1")).includes("Ana"));
    ok("dentista: sem cartão de valores em aberto", (await dent.locator("#card-aberto").count()) === 0);
    ok("dentista: só os casos dela", (await dent.textContent("#recentes")).includes("SB-0142") && !(await dent.textContent("#recentes")).includes("SB-0139"));
    await dent.goto(BASE + "/clinica/casos.php");
    ok("dentista: casos só os dela", (await dent.locator("#casos tbody tr").count()) === 1 && (await dent.textContent("#casos")).includes("SB-0142"));
    ok("dentista: caso de outro dá 404", (await dent.request.get(BASE + "/clinica/caso.php?id=" + ids.c139)).status() === 404);
    ok("dentista: arquivo de caso de outro dá 404", (await dent.request.get(BASE + "/clinica/baixar.php?id=" + ids.arq)).status() === 404);
    ok("celular: casos sem rolagem lateral", await dent.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    await dent.goto(BASE + "/clinica/index.php");
    const r3 = await dent.request.get(BASE + "/clinica/equipe.php", { maxRedirects: 0 });
    ok("dentista: Equipe dá 404", r3.status() === 404);
    ok("dentista: sem Financeiro nem Equipe no menu", !(await dent.textContent(".sidebar")).includes("Financeiro") && !(await dent.textContent(".sidebar")).includes("Equipe"));
    ok("celular: sem rolagem lateral", await dent.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    ok("celular: barra de atalhos embaixo", await dent.isVisible(".atalhos"));
    ok("celular: campos com 16px (sem zoom)", await dent.evaluate(() => [...document.querySelectorAll("input,select")].filter((i) => i.offsetParent).every((i) => parseFloat(getComputedStyle(i).fontSize) >= 16)));
    await foto(dent, "portal-celular");

    // ---------- Outra clínica: não vê os casos da primeira ----------
    php(`[$id] = portal_usuario_salvar(${ids.b}, ['nome' => 'Paulo Mendes', 'email' => 'paulo@recreio.test', 'papel' => 'responsavel']);
         $t = portal_link_criar((int)$id, 'convite'); portal_link_concluir($t, 'recreio2026', 'recreio2026');`);
    const outra = await novaPagina();
    await outra.goto(BASE + "/clinica/entrar.php");
    await outra.fill("#login", "paulo@recreio.test"); await outra.fill("#senha", "recreio2026"); await outra.click("#entrar");
    await outra.waitForURL(/clinica\/index\.php/);
    const rec = await outra.textContent("#recentes");
    ok("isolamento: clínica B vê só os casos dela", rec.includes("OR-0007") && !rec.includes("SB-0142"));
    ok("isolamento: clínica B não abre caso nem arquivo da A", (await outra.request.get(BASE + "/clinica/caso.php?id=" + ids.c139)).status() === 404 && (await outra.request.get(BASE + "/clinica/baixar.php?id=" + ids.arq)).status() === 404);
    await outra.goto(BASE + "/clinica/equipe.php?editar=1");
    ok("isolamento: não edita pessoa de outra clínica", !(await outra.textContent("#equipe")).includes("Mariana") && (await outra.textContent("#convidar h2")).includes("Convidar"));

    // ---------- Painel: bloquear e ficha da clínica ----------
    await p.goto(BASE + "/admin/acessos.php");
    await p.locator("#acessos tr", { hasText: "Paulo Mendes" }).locator("button", { hasText: "Bloquear" }).click();
    ok("acessos: bloquear pelo painel", (await p.locator("#acessos tr", { hasText: "Paulo Mendes" }).textContent()).includes("Bloqueada"));
    await outra.goto(BASE + "/clinica/index.php");
    ok("acessos: bloqueado sai do portal na hora", /entrar\.php/.test(outra.url()));
    await p.goto(BASE + "/admin/clinicas.php?id=" + ids.a);
    ok("ficha da clínica: seção Acesso ao portal", (await p.textContent("#portal-pessoas")).includes("Mariana Souza") && (await p.getAttribute("#portal-convidar", "href")).includes("clinica=" + ids.a));

    ok("sem erros de JavaScript nem de CSP", erros.length === 0, erros.join(" | "));
  } catch (e) {
    ok("execução sem exceções", false, e.stack || e.message);
  } finally {
    await b.close(); srv.kill();
    fs.rmSync(DADOS, { recursive: true, force: true });
    const f = results.filter((x) => !x.pass).length;
    console.log(`\n${results.length - f}/${results.length} passaram`);
    process.exit(f ? 1 : 0);
  }
})();
