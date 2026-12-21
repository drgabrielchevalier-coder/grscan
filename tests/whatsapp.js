/* Testes de navegador do WhatsApp (etapa B2): conexão por QR Code, painel de conversas, webhook,
   envio manual e automático e cartão na ficha do atendimento. Usa a Evolution API falsa (tests/evolution-falsa.php).
   Uso: node tests/whatsapp.js [pasta-temporaria]  (Playwright instalado) */
const { chromium } = require("playwright");
const { spawn } = require("child_process");
const crypto = require("crypto"), fs = require("fs"), os = require("os"), path = require("path");

const RAIZ = path.join(__dirname, "..");
const TMP = path.join(process.argv[2] || os.tmpdir(), "grscan-wa-" + process.pid);
const DADOS = path.join(TMP, "dados"), EVO = path.join(TMP, "evo");
const PORTA = 8196, BASE = "http://127.0.0.1:" + PORTA, EVO_URL = "http://127.0.0.1:8197";
const SENHA = "senha-forte-do-teste-123";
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
const envios = () => (fs.existsSync(path.join(EVO, "envios.log")) ? fs.readFileSync(path.join(EVO, "envios.log"), "utf8").trim().split("\n").filter(Boolean).map((l) => JSON.parse(l)) : []);
const espera = (ms) => new Promise((r) => setTimeout(r, ms));

(async () => {
  fs.rmSync(TMP, { recursive: true, force: true }); fs.mkdirSync(DADOS, { recursive: true }); fs.mkdirSync(EVO, { recursive: true });
  const env = { ...process.env, GRSCAN_DADOS: DADOS, GRSCAN_SEM_EMAIL: "1", GRSCAN_SEM_LIMITE: "1", GRSCAN_SEM_SEMENTES: "1", NO_PROXY: "127.0.0.1,localhost", no_proxy: "127.0.0.1,localhost" };
  const srv = spawn("php", ["-S", "127.0.0.1:" + PORTA, "-t", RAIZ], { env, stdio: "ignore" });
  const evo = spawn("php", ["-S", "127.0.0.1:8197", path.join(RAIZ, "tests/evolution-falsa.php")], { env: { ...env, FAKE_EVO_DIR: EVO }, stdio: "ignore" });
  await espera(900);
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1280, height: 900 } });
  const p = await ctx.newPage();
  const erros = [];
  p.on("pageerror", (e) => erros.push(e.message));
  p.on("console", (m) => { if (m.type() === "error") erros.push(m.text()); });
  const foto = async (nome) => { if (SHOTS) await p.screenshot({ path: path.join(SHOTS, nome + ".png"), fullPage: true }); };
  try {
    for (const pg of ["whatsapp.php", "whatsapp-config.php"]) {
      const r = await p.request.get(BASE + "/admin/" + pg, { maxRedirects: 0 });
      ok("sem login: " + pg + " redireciona para entrar", r.status() === 302, r.status());
    }
    const semToken = await p.request.post(BASE + "/whatsapp/webhook.php?t=errado", { data: {} });
    ok("webhook: token errado é recusado", semToken.status() === 403, semToken.status());
    ok("cron: sem token pela web é recusado", (await p.request.get(BASE + "/whatsapp/cron.php")).status() === 403);

    // ---------- Login master ----------
    await p.goto(BASE + "/admin/instalar.php");
    const chave = fs.readFileSync(path.join(DADOS, "grscan-config.php"), "utf8").match(/'chave_instalacao'\s*=>\s*'([^']+)'/)[1];
    await p.fill("[name=chave]", chave); await p.fill("[name=nome]", "Gabriel Teste");
    await p.fill("[name=senha]", SENHA); await p.fill("[name=senha2]", SENHA); await p.click("button[type=submit]");
    await p.waitForSelector("#totp-segredo");
    const segredo = (await p.textContent("#totp-segredo")).replace(/\s/g, "");
    await p.fill("[name=codigo]", totp(segredo)); await p.click("button[type=submit]");
    await p.waitForURL(/admin\/(index\.php)?$/);
    ok("menu: Conversas do WhatsApp", (await p.locator('.sidebar a[href="whatsapp.php"]').count()) === 1);
    ok("menu: WhatsApp · conexão (master)", (await p.locator('.sidebar a[href="whatsapp-config.php"]').count()) === 1);

    // ---------- Conversas antes de configurar ----------
    await p.goto(BASE + "/admin/whatsapp.php");
    ok("conversas: avisa que não está configurado", (await p.textContent("#wa-desconectado")).includes("não configurado"));

    // ---------- Conexão ----------
    await p.goto(BASE + "/admin/whatsapp-config.php");
    ok("conexão: começa não configurado", (await p.getAttribute("#wa-status", "data-status")) === "nao_configurado");
    await p.fill("[name=url]", EVO_URL); await p.fill("[name=chave]", "chave-teste");
    await p.click("form:has([value=servidor]) button");
    await p.waitForLoadState();
    const html = await p.content();
    ok("conexão: chave não aparece na página", !html.includes("chave-teste"));
    // Lê a configuração gravada no banco em uso (SQLite ou MySQL)
    const dbTxt = require("child_process").execFileSync("php", ["-r", `require "${RAIZ}/app/base.php"; echo json_encode(db()->query("SELECT * FROM wa_config")->fetchAll());`], { env: { ...process.env, GRSCAN_DADOS: DADOS } }).toString();
    ok("conexão: chave não fica em texto puro no banco", !dbTxt.includes("chave-teste"));
    ok("conexão: chave fora do Git (arquivo em grscan-dados)", fs.existsSync(path.join(DADOS, "wa-chave.key")));
    await p.click("#wa-conectar");
    await p.waitForSelector("#wa-qr img");
    ok("conexão: QR Code aparece", (await p.getAttribute("#wa-qr img", "src")).startsWith("data:image/png;base64,"));
    ok("conexão: situação Conectando", (await p.getAttribute("#wa-status", "data-status")) === "conectando");
    const chamadas = fs.readFileSync(path.join(EVO, "chamadas.log"), "utf8");
    ok("conexão: instância criada com o webhook do painel", /\/instance\/create .*whatsapp\/webhook\.php\?t=[0-9a-f]{48}/.test(chamadas), chamadas.slice(0, 300));
    await foto("wa-qr");
    fs.writeFileSync(path.join(EVO, "estado"), "open");
    await p.waitForFunction(() => document.querySelector("#wa-status")?.dataset.status === "conectado", null, { timeout: 12000 }).catch(() => {});
    ok("conexão: ao ler o QR, a página passa a Conectado sozinha", (await p.getAttribute("#wa-status", "data-status")) === "conectado");
    ok("conexão: mostra o número conectado", (await p.textContent("#conexao")).includes("99211-4630"));
    await p.fill("form:has([value=teste]) [name=numero]", "(21) 98888-1111"); await p.click("#wa-teste");
    await p.waitForLoadState();
    ok("conexão: mensagem de teste enviada", envios().some((e) => e.number === "5521988881111"), JSON.stringify(envios()));
    await foto("wa-config");

    // ---------- Clínica, dentista e atendimento ----------
    await p.goto(BASE + "/admin/clinicas.php"); await p.click("text=Nova clínica");
    await p.fill("[name=nome]", "Clínica Sorriso"); await p.fill("[name=telefone]", "(21) 3333-4444");
    await p.check("[name=whatsapp_consentimento]");
    await p.click("button >> text=Salvar"); await p.waitForURL(/clinicas\.php\?id=\d+/);
    const clinicaUrl = p.url().replace(/[&#].*$/, "");
    await p.fill("#dentistas [name=nome]", "Dra. Ana"); await p.fill("#dentistas [name=telefone]", "(21) 97777-2222");
    await p.click("button >> text=Adicionar dentista");
    await p.goto(clinicaUrl); await p.click("text=Novo atendimento");
    await p.selectOption("#sel-dentista", { label: "Dra. Ana" });
    await p.fill("[name=data_hora]", diaMais(3) + "T10:30"); await p.fill("[name=paciente_ref]", "M.S.");
    await p.fill("[name='itens[0][dente]']", "36"); await p.fill("[name='itens[0][scan_body]']", "Neodent GM");
    const antes = envios().length;
    await p.click("button >> text=Agendar atendimento");
    await p.waitForURL(/atendimentos\.php\?id=\d+/);
    const atdUrl = p.url().replace(/[&#].*$/, "");
    const auto = envios().slice(antes);
    ok("automático: agendado vai para o dentista", auto.length === 1 && auto[0].number === "5521977772222" && auto[0].text.includes("M.S."), JSON.stringify(auto));
    ok("automático: aviso de enviado na ficha", (await p.textContent("main")).includes("WhatsApp"));
    ok("ficha: cartão WhatsApp com o histórico", (await p.textContent("#whatsapp")).includes("Agendamento") || (await p.textContent("#whatsapp .tabela--wa")).length > 0);
    await foto("wa-ficha");

    // Remarcar
    await p.goto(atdUrl); await p.click("#editar summary");
    const antes2 = envios().length;
    await p.fill("#editar [name=data_hora]", diaMais(4) + "T15:00");
    await p.click("#editar button >> text=Salvar");
    await p.waitForLoadState();
    const rem = envios().slice(antes2);
    ok("automático: remarcado avisa a nova data", rem.length === 1 && rem[0].text.includes(diaMais(4).split("-").reverse().join("/")), JSON.stringify(rem));

    // Manual pela ficha: lembrete para a clínica
    await p.goto(atdUrl);
    await p.selectOption("#whatsapp select[name=destino]", "clinica");
    const antes3 = envios().length;
    await p.click('#whatsapp [data-wa-gatilho="vespera"]');
    await p.waitForURL(/#whatsapp/);
    const man = envios().slice(antes3);
    ok("manual: lembrete enviado para a clínica", man.length === 1 && man[0].number === "552133334444", JSON.stringify(man));
    await p.goto(atdUrl); await p.selectOption("#whatsapp select[name=destino]", "clinica");
    await p.dblclick('#whatsapp [data-wa-gatilho="vespera"]'); await p.waitForURL(/#whatsapp/); await p.waitForLoadState();
    ok("clique duplo: o mesmo lembrete não sai de novo em 30 s", envios().length === antes3 + 1 && (await p.textContent("main")).includes("acabou de ser enviada"), envios().length - antes3);

    // ---------- Guia em PDF pelo WhatsApp ----------
    await p.goto(atdUrl + "#guias"); await p.click("#guia-agendamento"); await p.click("#ga-gerar"); await p.waitForURL(/ok=guia/);
    ok("guia: lista oferece dentista ou clínica", (await p.$$eval("#guias-lista tr.destaque select[name=para] option", (o) => o.map((x) => x.value))).join() === "dentista,clinica");
    const antesG = envios().length;
    await p.selectOption("#guias-lista tr.destaque select[name=para]", "clinica");
    await p.click("#guias-lista tr.destaque [data-guia-enviar]"); await p.waitForURL(/ok=guia_enviada/);
    const evG = envios().slice(antesG);
    ok("guia: PDF enviado para a clínica com o código de rastreio", evG.length === 1 && evG[0].number === "552133334444" && evG[0].mediatype === "document" && /^comprovante-agendamento-\d{6}-gr-scan\.pdf$/.test(evG[0].fileName) && /GR[2-9A-Z]{10}/.test(evG[0].caption), JSON.stringify(evG).slice(0, 300));
    ok("guia: lista mostra enviada e oferece enviar de novo", !(await p.textContent("#guias-lista tbody tr:first-child td:nth-child(5)")).includes("—") && (await p.textContent("#guias-lista [data-guia-enviar]")).includes("Enviar de novo"));
    ok("guia: aparece no histórico do WhatsApp da ficha", (await p.textContent("#whatsapp")).includes("Guia ou comprovante"));

    // ---------- Webhook: mensagem recebida ----------
    const token = (fs.readFileSync(path.join(EVO, "chamadas.log"), "utf8").match(/webhook\.php\?t=([0-9a-f]{48})/) || [])[1];
    const post = (corpo) => p.request.post(BASE + "/whatsapp/webhook.php?t=" + token, { data: corpo });
    const rec = await post({ event: "messages.upsert", instance: "grscan", data: { key: { remoteJid: "5521977772222@s.whatsapp.net", fromMe: false, id: "IN1" }, pushName: "Ana", message: { conversation: "Recebi, obrigada!" }, messageTimestamp: Math.floor(Date.now() / 1000) } });
    ok("webhook: mensagem recebida aceita", rec.status() === 200 && (await rec.json()).ok, rec.status());

    await p.goto(BASE + "/admin/whatsapp.php");
    ok("menu: contador de não lidas", (await p.textContent("#wa-nav-badge")).trim() === "1");
    ok("conversas: dentista aparece pelo nome", (await p.textContent("#wa-conversas")).includes("Dra. Ana"));
    await p.click('#wa-conversas .wa-item >> text=Dra. Ana');
    await p.waitForSelector("#wa-msgs");
    ok("conversa: mostra a recebida e as enviadas", (await p.locator(".wa-bolha--entrada").count()) === 1 && (await p.locator(".wa-bolha--saida").count()) === 2);
    ok("conversa: enviada mostra quem disparou", (await p.textContent(".wa-bolha--saida .wa-meta")).includes("Gabriel Teste"));

    // Responder com Enter
    const antes4 = envios().length;
    await p.fill("#wa-texto", "Perfeito, até lá."); await p.press("#wa-texto", "Enter");
    await p.waitForLoadState(); await p.waitForSelector(".wa-bolha--saida >> text=Perfeito, até lá.");
    ok("conversa: Enter envia a resposta", envios().slice(antes4).some((e) => e.text === "Perfeito, até lá."));

    // Status de leitura e nova mensagem chegam sem recarregar
    const ultimo = envios().at(-1).id;
    await post({ event: "messages.update", data: { keyId: ultimo, status: "READ" } });
    await post({ event: "messages.upsert", data: { key: { remoteJid: "5521977772222@s.whatsapp.net", fromMe: false, id: "IN2" }, message: { conversation: "Combinado." } } });
    await p.waitForSelector(".wa-bolha--entrada >> text=Combinado.", { timeout: 9000 }).catch(() => {});
    ok("conversa: nova mensagem aparece sozinha", await p.isVisible(".wa-bolha--entrada >> text=Combinado."));
    ok("conversa: confirmação de leitura (lida)", (await p.locator(".wa-check--lida").count()) >= 1);

    // Inserir modelo
    await p.click("#wa-inserir");
    await p.waitForFunction(() => document.querySelector("#wa-texto").value.length > 20);
    ok("conversa: inserir modelo preenche o texto", (await p.inputValue("#wa-texto")).includes("M.S."));
    await p.fill("#wa-texto", "");

    // Anexo
    await p.setInputFiles("#wa-arquivo", { name: "guia.pdf", mimeType: "application/pdf", buffer: Buffer.from("%PDF-1.4 guia") });
    ok("conversa: nome do anexo aparece", (await p.textContent("#wa-arquivo-nome")).includes("guia.pdf"));
    const antes5 = envios().length;
    await p.click("#wa-enviar"); await p.waitForLoadState();
    const med = envios().slice(antes5);
    ok("conversa: arquivo enviado como documento", med.length === 1 && med[0].rota.includes("sendMedia") && med[0].fileName === "guia.pdf", JSON.stringify(med));
    await foto("wa-conversa");

    // Mídia recebida
    await post({ event: "messages.upsert", data: { key: { remoteJid: "5521977772222@s.whatsapp.net", fromMe: false, id: "DOC1" }, message: { documentMessage: { fileName: "raio-x.pdf", mimetype: "application/pdf", caption: "" } } } });
    await p.reload();
    const lnk = p.locator(".wa-bolha--entrada .wa-anexo a").last();
    ok("conversa: documento recebido com link para abrir", (await p.textContent(".wa-msgs")).includes("raio-x.pdf") && (await lnk.count()) === 1);
    if (await lnk.count()) { const r = await p.request.get(BASE + "/admin/" + await lnk.getAttribute("href")); ok("conversa: documento recebido baixa", (await r.body()).toString().startsWith("%PDF"), r.status()); }

    // Nova conversa com número avulso
    await p.goto(BASE + "/admin/whatsapp.php");
    await p.click(".wa-nova summary").catch(() => {});
    await p.fill(".wa-nova [name=numero]", "21 96666-5555"); await p.click(".wa-nova button");
    await p.waitForURL(/whatsapp\.php\?c=\d+/);
    ok("nova conversa: abre com o número", (await p.textContent(".wa-topo")).includes("96666-5555"));

    // Falha do servidor: fica na fila e a rotina reenvia
    fs.writeFileSync(path.join(EVO, "falhar"), "1");
    await p.fill("#wa-texto", "Mensagem com falha"); await p.click("#wa-enviar"); await p.waitForLoadState();
    ok("falha: mensagem fica marcada para reenvio", (await p.locator(".wa-check--fila, .wa-check--erro").count()) >= 1);
    fs.rmSync(path.join(EVO, "falhar"));
    const cfgHtml = await (await p.request.get(BASE + "/admin/whatsapp-config.php")).text();
    const cron = (cfgHtml.match(/cron\.php\?t=([0-9a-f]+)/) || [])[1];
    if (cron) { const rc = await p.request.get(BASE + "/whatsapp/cron.php?t=" + cron); ok("cron: pela web com o token roda a rotina", rc.status() === 200, rc.status()); }
    else { const { execFileSync } = require("child_process"); execFileSync("php", [path.join(RAIZ, "whatsapp/cron.php")], { env }); ok("cron: pela linha de comando roda a rotina", true); }
    ok("falha: a rotina reenviou", envios().some((e) => e.text === "Mensagem com falha"));

    // Celular estreito
    await p.setViewportSize({ width: 390, height: 844 });
    await p.goto(BASE + "/admin/whatsapp.php");
    ok("celular: lista visível sem conversa aberta", await p.isVisible("#wa-conversas"));
    await p.click('#wa-conversas .wa-item >> text=Dra. Ana');
    ok("celular: conversa aberta esconde a lista", (await p.isVisible("#wa-msgs")) && !(await p.isVisible("#wa-conversas")));
    ok("celular: sem rolagem lateral", await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    await foto("wa-celular");
    await p.setViewportSize({ width: 1280, height: 900 });

    // Desconectar
    await p.goto(BASE + "/admin/whatsapp-config.php");
    p.once("dialog", (d) => d.accept());
    await p.click("form:has([value=desconectar]) button"); await p.waitForLoadState();
    ok("desconectar: situação Desconectado", ["desconectado", "nao_configurado"].includes(await p.getAttribute("#wa-status", "data-status")));

    ok("sem erros no console", erros.length === 0, erros.join(" | "));
  } catch (e) {
    ok("execução sem exceção", false, e.stack);
  } finally {
    await b.close(); srv.kill(); evo.kill();
    fs.rmSync(TMP, { recursive: true, force: true });
    const pass = results.filter((r) => r.pass).length;
    console.log(`\n${pass}/${results.length} passaram`);
    process.exit(pass === results.length ? 0 : 1);
  }
})();
