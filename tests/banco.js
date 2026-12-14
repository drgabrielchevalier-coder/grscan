/* Testes de navegador do Sistema → Banco de dados: conexão, cópia, ligar o MySQL e voltar ao SQLite.
   Precisa de um MySQL de teste: GRSCAN_MYSQL_COPIA = JSON {host, porta, banco, usuario, senha}.
   Sobe o próprio servidor PHP numa porta livre, com banco temporário.
   Uso: GRSCAN_MYSQL_COPIA='{...}' node tests/banco.js [pasta-temporaria]  (Playwright instalado) */
const { chromium } = require("playwright");
const { spawn } = require("child_process");
const crypto = require("crypto"), fs = require("fs"), os = require("os"), path = require("path");

const RAIZ = path.join(__dirname, "..");
const DADOS = path.join(process.argv[2] || os.tmpdir(), "grscan-banco-" + process.pid);
const PORTA = 8193, BASE = "http://127.0.0.1:" + PORTA;
const EMAIL = "grscan@implantstore.com.br", SENHA = "senha-forte-do-teste-123";
const SHOTS = process.env.GRSCAN_CAPTURAS || "";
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
const diaMais = (n) => new Date(Date.now() + n * 864e5).toLocaleDateString("en-CA", { timeZone: "America/Sao_Paulo" });

async function menu(p, arq) {
  await p.$eval(`.sidebar a[href="${arq}"]`, (a) => { const d = a.closest("details"); if (d) d.open = true; });
  await p.click(`.sidebar a[href="${arq}"]`);
}

(async () => {
  const CFG = process.env.GRSCAN_MYSQL_COPIA ? JSON.parse(process.env.GRSCAN_MYSQL_COPIA) : null;
  if (!CFG) { console.log("SKIP sem GRSCAN_MYSQL_COPIA"); process.exit(0); }
  fs.rmSync(DADOS, { recursive: true, force: true }); fs.mkdirSync(DADOS, { recursive: true });
  const srv = spawn("php", ["-S", "127.0.0.1:" + PORTA, "-t", RAIZ], { env: { ...process.env, GRSCAN_MYSQL: "", GRSCAN_DADOS: DADOS, GRSCAN_SEM_EMAIL: "1", GRSCAN_SEM_LIMITE: "1" }, stdio: "ignore" });
  await new Promise((r) => setTimeout(r, 800));
  const b = await chromium.launch();
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  const erros = []; p.on("pageerror", (e) => erros.push(e.message));
  const foto = async (nome) => { if (SHOTS) await p.screenshot({ path: path.join(SHOTS, nome + ".png"), fullPage: true }); };
  const txt = async (s) => (await p.textContent(s)) || "";
  try {
    // Zera o MySQL de teste (pelo PHP, que já sabe conectar)
    require("child_process").execFileSync("php", ["-r", `require "${RAIZ}/app/base.php"; require "${RAIZ}/app/banco.php"; banco_zerar_mysql(banco_conectar_mysql(json_decode(getenv("C"), true)));`], { env: { ...process.env, C: JSON.stringify(CFG), GRSCAN_DADOS: DADOS } });
    const r0 = await p.request.get(BASE + "/admin/banco.php", { maxRedirects: 0 });
    ok("sem login: banco.php redireciona para entrar", r0.status() === 302);

    await p.goto(BASE + "/admin/instalar.php");
    const chave = fs.readFileSync(path.join(DADOS, "grscan-config.php"), "utf8").match(/'chave_instalacao'\s*=>\s*'([^']+)'/)[1];
    await p.fill("[name=chave]", chave); await p.fill("[name=nome]", "Gabriel Teste");
    await p.fill("[name=senha]", SENHA); await p.fill("[name=senha2]", SENHA); await p.click("button[type=submit]");
    await p.waitForSelector("#totp-segredo");
    const segredo = (await p.textContent("#totp-segredo")).replace(/\s/g, "");
    await p.fill("[name=codigo]", totp(segredo)); await p.click("button[type=submit]");
    await p.waitForURL(/admin\/(index\.php)?$/);

    // Uma clínica no SQLite, para ver que vai junto
    await p.goto(BASE + "/admin/clinicas.php"); await p.click("text=Nova clínica");
    await p.fill("[name=nome]", "Clínica D'Ávila Ação"); await p.click("button >> text=Salvar"); await p.waitForURL(/clinicas\.php\?id=\d+/);

    await p.goto(BASE + "/admin/index.php");
    ok("menu: Sistema → Banco de dados", await p.locator('.sidebar a[href="banco.php"]').count() === 1);
    await menu(p, "banco.php");
    ok("página: mostra SQLite em uso", (await txt("#banco-atual")) === "SQLite");
    ok("página: servidor já vem como localhost", (await p.inputValue("#banco-host")) === "localhost");

    // Senha errada
    await p.fill("#banco-host", CFG.host); await p.fill("#banco-porta", String(CFG.porta)); await p.fill("#banco-nome", CFG.banco);
    await p.fill("#banco-usuario", CFG.usuario); await p.fill("#banco-senha", "senha-errada"); await p.click("#banco-salvar");
    ok("conexão: senha errada mostra erro amigável e não salva", (await txt(".aviso--erro")).includes("usuário ou senha") && !fs.existsSync(path.join(DADOS, "banco.php")), await txt(".aviso--erro"));
    ok("conexão: a senha digitada não volta para a tela", !(await p.content()).includes("senha-errada"));
    await p.fill("#banco-senha", CFG.senha); await p.click("#banco-salvar");
    await p.waitForURL(/ok=salvo/);
    ok("conexão: testa e salva", (await txt(".aviso--ok")).includes("salva"));
    const arq = fs.readFileSync(path.join(DADOS, "banco.php"), "utf8");
    ok("conexão: arquivo fora do site, com permissão 600 e desligado", /'ativo' => false/.test(arq) && (fs.statSync(path.join(DADOS, "banco.php")).mode & 0o777) === 0o600);
    ok("conexão: senha não aparece na página", !(await p.content()).includes(CFG.senha));
    ok("ligar: só aparece depois da cópia", await p.locator("#banco-ligar").count() === 0);

    await p.click("#banco-copiar"); await p.waitForURL(/ok=copiado/);
    ok("cópia: avisa que copiou e conferiu", (await txt(".aviso--ok")).includes("copiados"));
    ok("cópia: tabela por tabela toda igual", (await p.locator("#banco-tabelas .status--cancelado").count()) === 0 && (await p.locator("#banco-tabelas .status--ok").count()) > 20);
    await foto("banco-copiado");
    await p.click("#banco-ligar"); await p.waitForURL(/ok=ligado/);
    ok("ligar: mostra MySQL em uso", (await txt("#banco-atual")) === "MySQL");

    // O painel continua funcionando no MySQL
    for (const pg of ["index.php", "agenda.php", "atendimentos.php", "clinicas.php", "laboratorios.php", "orcamentos.php", "cobrancas.php", "whatsapp.php", "historico.php", "lixeira.php", "administradores.php", "precos.php"]) {
      const r = await p.goto(BASE + "/admin/" + pg);
      ok("MySQL: " + pg + " abre", r.status() === 200 && !(await p.content()).includes("Fatal error"), r.status());
    }
    await p.goto(BASE + "/admin/clinicas.php");
    ok("MySQL: a clínica copiada aparece com acento e apóstrofo", (await txt("main")).includes("Clínica D'Ávila Ação"));
    await p.click("text=Nova clínica"); await p.fill("[name=nome]", "Clínica Nova no MySQL"); await p.click("button >> text=Salvar");
    await p.waitForURL(/clinicas\.php\?id=\d+/);
    ok("MySQL: grava clínica nova", (await txt(".aviso--ok")).includes("salvo"));
    await p.goto(BASE + "/admin/clinicas.php?busca=mysql");
    ok("MySQL: busca sem diferenciar maiúsculas", (await txt("main")).includes("Clínica Nova no MySQL"));

    // Voltar ao SQLite
    await p.goto(BASE + "/admin/banco.php");
    await p.click("#banco-desligar");
    ok("voltar: exige confirmação", (await txt(".aviso--erro")).includes("confirmação"));
    await p.check("#banco-confirmo"); await p.click("#banco-desligar"); await p.waitForURL(/ok=desligado/);
    ok("voltar: SQLite em uso de novo", (await txt("#banco-atual")) === "SQLite");
    await p.goto(BASE + "/admin/clinicas.php");
    ok("voltar: o SQLite não tem o que foi gravado no MySQL (como avisado)", !(await txt("main")).includes("Clínica Nova no MySQL"));
    ok("sem erros de JS nem de CSP", erros.length === 0, erros.join(" | "));
  } catch (e) {
    ok("execução sem exceções", false, e.stack);
  }
  await b.close(); srv.kill();
  fs.rmSync(DADOS, { recursive: true, force: true });
  const f = results.filter((x) => !x.pass).length;
  console.log(`\n${results.length - f}/${results.length} passaram`);
  process.exit(f ? 1 : 0);
})();
