/* Testes de navegador do Asaas (etapa B3): chave, webhook, cobrança da ficha do atendimento com QR Code Pix,
   pagamento pelo webhook (atendimento pago e nota emitida), assinatura mensal e celular. Usa o Asaas falso.
   Uso: node tests/asaas.js [pasta-temporaria]  (Playwright instalado) */
const { chromium } = require("playwright");
const { spawn } = require("child_process");
const crypto = require("crypto"), fs = require("fs"), os = require("os"), path = require("path");

const RAIZ = path.join(__dirname, "..");
const TMP = path.join(process.argv[2] || os.tmpdir(), "grscan-asaas-" + process.pid);
const DADOS = path.join(TMP, "dados"), FAKE = path.join(TMP, "asaas");
const PORTA = 8200, BASE = "http://127.0.0.1:" + PORTA;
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
const hoje = () => new Date().toLocaleDateString("en-CA", { timeZone: "America/Sao_Paulo" });
const estado = () => JSON.parse(fs.readFileSync(path.join(FAKE, "estado.json"), "utf8"));
const espera = (ms) => new Promise((r) => setTimeout(r, ms));

(async () => {
  fs.rmSync(TMP, { recursive: true, force: true }); fs.mkdirSync(DADOS, { recursive: true }); fs.mkdirSync(FAKE, { recursive: true });
  const env = { ...process.env, GRSCAN_DADOS: DADOS, GRSCAN_SEM_EMAIL: "1", GRSCAN_SEM_LIMITE: "1", GRSCAN_SEM_SEMENTES: "1", GRSCAN_ASAAS_URL: "http://127.0.0.1:8201/v3", GRSCAN_BRASILAPI_URL: "http://127.0.0.1:8202/api", GRSCAN_VIACEP_URL: "http://127.0.0.1:8202/ws", NO_PROXY: "127.0.0.1,localhost", no_proxy: "127.0.0.1,localhost" };
  const srv = spawn("php", ["-S", "127.0.0.1:" + PORTA, "-t", RAIZ], { env, stdio: "ignore" });
  const fake = spawn("php", ["-S", "127.0.0.1:8201", path.join(RAIZ, "tests/asaas-falso.php")], { env: { ...env, FAKE_ASAAS_DIR: FAKE }, stdio: "ignore" });
  const fakeCep = spawn("php", ["-S", "127.0.0.1:8202", path.join(RAIZ, "tests/consulta-falsa.php")], { stdio: "ignore" });
  await espera(900);
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1280, height: 900 } });
  const p = await ctx.newPage();
  const erros = [];
  p.on("pageerror", (e) => erros.push(e.message));
  p.on("console", (m) => { if (m.type() === "error") erros.push(m.text()); });
  const foto = async (nome) => { if (SHOTS) await p.screenshot({ path: path.join(SHOTS, nome + ".png"), fullPage: true }); };
  try {
    for (const pg of ["cobrancas.php", "asaas-config.php"]) {
      const r = await p.request.get(BASE + "/admin/" + pg, { maxRedirects: 0 });
      ok("sem login: " + pg + " redireciona para entrar", r.status() === 302, r.status());
    }
    ok("webhook: sem token é recusado", (await p.request.post(BASE + "/webhooks/asaas.php", { data: { event: "PAYMENT_RECEIVED" } })).status() === 401);
    ok("webhook: GET é recusado", (await p.request.get(BASE + "/webhooks/asaas.php")).status() === 405);

    // Login master
    await p.goto(BASE + "/admin/instalar.php");
    const chave = fs.readFileSync(path.join(DADOS, "grscan-config.php"), "utf8").match(/'chave_instalacao'\s*=>\s*'([^']+)'/)[1];
    await p.fill("[name=chave]", chave); await p.fill("[name=nome]", "Gabriel Teste");
    await p.fill("[name=senha]", SENHA); await p.fill("[name=senha2]", SENHA); await p.click("button[type=submit]");
    await p.waitForSelector("#totp-segredo");
    const segredo = (await p.textContent("#totp-segredo")).replace(/\s/g, "");
    await p.fill("[name=codigo]", totp(segredo)); await p.click("button[type=submit]");
    await p.waitForURL(/admin\/(index\.php)?$/);
    ok("menu: Cobranças e NF", (await p.locator('.sidebar a[href="cobrancas.php"]').count()) === 1);
    ok("menu: Sistema → Asaas (master)", (await p.locator('.sidebar a[href="asaas-config.php"]').count()) === 1);

    // Sem chave
    await p.goto(BASE + "/admin/cobrancas.php");
    ok("cobranças: avisa que o Asaas não está configurado", (await p.textContent("main")).includes("ainda não está configurado"));

    // Chave
    await p.goto(BASE + "/admin/asaas-config.php");
    await p.fill("#as-chave", "$aact_prod_errada"); await p.click("#as-salvar"); await p.waitForLoadState();
    ok("chave: errada é recusada com a mensagem do Asaas", (await p.textContent(".aviso--erro")).includes("recusou"));
    await p.fill("#as-chave", "$aact_prod_teste"); await p.click("#as-salvar"); await p.waitForURL(/ok=chave/);
    ok("chave: conferida e salva (produção)", (await p.textContent("#chave")).includes("produção") && (await p.textContent("#as-status")) === "conectado");
    ok("chave: não aparece na página", !(await p.content()).includes("aact_prod_teste"));
    ok("webhook: cadastrado sozinho", (await p.textContent("#webhook")).includes("cadastrado") && Object.keys(estado().webhooks).length === 1);
    await p.fill("[name=nf_servico_codigo]", "04.03"); await p.fill("[name=nf_servico_nome]", "Escaneamento intraoral digital");
    await p.click("#nf button"); await p.waitForURL(/ok=nf/);
    ok("nota: dados salvos com ISS 6%", (await p.inputValue("[name=nf_iss]")) === "6,00" && (await p.inputValue("[name=nf_servico_codigo]")) === "04.03");
    await foto("asaas-config");

    // Clínica com CNPJ e atendimento
    await p.goto(BASE + "/admin/clinicas.php"); await p.click("text=Nova clínica");
    await p.fill("[name=nome]", "Clínica Sorriso");
    ok("cadastro: pessoa jurídica marcada e campo CNPJ", (await p.isChecked("#cli-pessoa input[value=PJ]")) && (await p.textContent('[data-pessoa-rotulo="documento"]')) === "CNPJ");
    await p.locator("#cli-documento").pressSequentially("69304216000147");
    await p.waitForFunction(() => document.getElementById("cli-razao").value !== "");
    ok("CNPJ: máscara e razão social da Receita", (await p.inputValue("#cli-documento")) === "69.304.216/0001-47" && (await p.inputValue("#cli-razao")) === "ALFA ODONTOLOGIA LTDA" && (await p.textContent("#cli-documento-status")).includes("ATIVA"));
    ok("CNPJ: endereço da Receita com CEP", (await p.inputValue("#cli-cep")) === "20040-002" && (await p.inputValue("#cli-numero")) === "156" && (await p.inputValue("#cli-uf")) === "RJ");
    await p.fill("#cli-cep", ""); await p.locator("#cli-cep").pressSequentially("25065080");
    await p.waitForFunction(() => document.getElementById("cli-cidade").value === "Duque de Caxias");
    ok("CEP: endereço buscado sozinho", (await p.inputValue("#cli-endereco")).startsWith("Rua Vereador") && (await p.inputValue("#cli-bairro")) === "Vila São Luís" && (await p.textContent("#cli-cep-status")).includes("BrasilAPI"));
    await p.fill("#cli-numero", "18");
    await p.fill("#cli-cep", ""); await p.locator("#cli-cep").pressSequentially("99999999");
    await p.waitForFunction(() => /não encontrado/.test(document.getElementById("cli-cep-status").textContent));
    ok("CEP: inexistente avisa", true);
    await p.fill("#cli-cep", ""); await p.locator("#cli-cep").pressSequentially("25065080");
    await p.check("#cli-pessoa input[value=PF]");
    ok("pessoa física: campo vira CPF e o CNPJ sai", (await p.textContent('[data-pessoa-rotulo="documento"]')) === "CPF" && (await p.inputValue("#cli-documento")) === "");
    await p.locator("#cli-documento").pressSequentially("69304216000147");
    ok("pessoa física: máscara de CPF limita a 11 dígitos", (await p.inputValue("#cli-documento")) === "693.042.160-00");
    await p.check("#cli-pessoa input[value=PJ]");
    await p.locator("#cli-documento").pressSequentially("69304216000147");
    await foto("clinica-cep");
    await p.fill("[name=telefone]", "(21) 3333-4444");
    await p.click("button >> text=Salvar"); await p.waitForURL(/clinicas\.php\?id=\d+/);
    ok("cadastro: salvo com CEP e endereço completos (sem pendência de nota)", (await p.inputValue("#cli-cep")) === "25065-080" && (await p.inputValue("#cli-cidade")) === "Duque de Caxias" && !(await p.isVisible("#cli-pendencias")));
    const clinicaUrl = p.url().replace(/[&#].*$/, "");
    await p.click("text=Novo atendimento");
    await p.fill("[name=data_hora]", hoje() + "T09:00"); await p.fill("[name=paciente_ref]", "M.S."); await p.fill("[name=valor]", "385,00");
    await p.click("button >> text=Agendar atendimento"); await p.waitForURL(/atendimentos\.php\?id=\d+/);
    const atdUrl = p.url().replace(/[&#].*$/, "");
    ok("ficha: cartão Cobrança com os botões gerar e já recebi", await p.isVisible("#atd-cobrar") && await p.isVisible("#atd-recebido"));
    await p.click("#atd-cobrar"); await p.waitForURL(/cobrancas\.php\?atendimento=/);
    ok("nova cobrança: valor do atendimento já preenchido", (await p.inputValue("#form-cobranca [name=valor]")) === "385,00");
    await p.dblclick("#form-cobranca button"); await p.waitForURL(/cobrancas\.php\?id=\d+/); await p.waitForLoadState();
    ok("clique duplo em Gerar cobrança: só uma cobrança no Asaas", Object.keys(estado().payments).length === 1, Object.keys(estado().payments).length);
    const cobUrl = p.url().replace(/[&#].*$/, "");
    ok("cobrança: criada com link de pagamento", (await p.textContent("main")).includes("Cobrança criada") && (await p.getAttribute("#cob-link", "href")).startsWith("https://"));
    ok("cobrança: QR Code Pix e copia e cola", (await p.getAttribute("#cob-qr", "src")).startsWith("data:image/png;base64,") && (await p.inputValue("#cob-pix")).startsWith("000201"));
    await p.click("#cob-whatsapp"); await p.waitForLoadState();
    const reserva = await p.getAttribute("#cob-wa-reserva", "href").catch(() => "");
    ok("WhatsApp: link de reserva com a mensagem e o Pix", reserva.startsWith("https://wa.me/552133334444") && decodeURIComponent(reserva).includes("Pix copia e cola") && decodeURIComponent(reserva).includes("R$ 385,00"), reserva.slice(0, 200));
    await foto("asaas-cobranca");
    await p.goto(atdUrl);
    ok("ficha: cobrança listada no cartão e sem botão de gerar outra", (await p.textContent("#cobranca")).includes("R$ 385,00") && !(await p.isVisible("#atd-cobrar")));

    // Pagamento pelo webhook
    const token = (await (async () => { await p.goto(BASE + "/admin/asaas-config.php"); await p.click("#webhook summary"); return (await p.locator("#webhook pre").nth(1).textContent()).trim(); })());
    const pay = Object.values(estado().payments)[0];
    const wh = await p.request.post(BASE + "/webhooks/asaas.php", { headers: { "asaas-access-token": token }, data: { id: "evt_1", event: "PAYMENT_RECEIVED", payment: { ...pay, status: "RECEIVED", billingType: "PIX", paymentDate: hoje() } } });
    ok("webhook: pagamento aceito", wh.status() === 200 && String((await wh.json()).feito).startsWith("cobranca:"), wh.status());
    await p.goto(cobUrl);
    ok("pago: situação Pago e nota emitida", (await p.textContent("h1")).includes("Pago") && (await p.textContent("#cob-nf")).includes("000123"));
    await p.goto(atdUrl);
    ok("pago: atendimento passa a Pago", (await p.textContent("h1")).includes("Pago"));
    await p.goto(BASE + "/admin/cobrancas.php");
    ok("lista: resumo mostra o recebido no mês", (await p.textContent(".cob-resumo")).includes("385,00"));
    await p.goto(BASE + "/admin/");
    ok("início: recebido no mês com a cobrança paga", (await p.textContent("#kpi-recebido b")).includes("385,00"), await p.textContent("#kpi-recebido"));
    ok("início: data da última atualização dos preços", /^\d{2}\/\d{2}\/\d{4}$/.test((await p.textContent("#kpi-precos b")).trim()), await p.textContent("#kpi-precos"));
    await foto("inicio-kpis");
    await p.goto(BASE + "/admin/cobrancas.php");
    ok("lista: cobrança com link da NF", (await p.textContent("#tabela-cobrancas")).includes("NF 000123"));

    // Pagamento recebido fora do Asaas → registrar e emitir a nota
    await p.goto(BASE + "/admin/cobrancas.php?recebido=1#recebido");
    ok("recebido por fora: formulário aberto", await p.isVisible("#form-recebido"));
    await p.selectOption("#form-recebido [name=clinica_id]", { label: "Clínica Sorriso" });
    await p.fill("#form-recebido [name=valor]", "250,00");
    const nPay = Object.keys(estado().payments).length;
    await p.click("#recebido-salvar"); await p.waitForURL(/ok=recebido_nf/);
    ok("recebido por fora: registrado e nota emitida", (await p.textContent("#cob-nf")).includes("000123") && (await p.textContent("main")).includes("Recebido fora do Asaas"), await p.textContent("main"));
    ok("recebido por fora: nada cobrado no Asaas, nota em nome do cliente", Object.keys(estado().payments).length === nPay && Object.values(estado().invoices).some((i) => i.customer && i.value === 250));
    await foto("asaas-recebido");
    // Nota fiscal em PDF (emitida fora do painel): subir, guardar e baixar (WhatsApp não conectado neste teste)
    const pdfTeste = path.join(TMP, "danfse-teste.pdf"); fs.writeFileSync(pdfTeste, "%PDF-1.4\nDANFSe de teste\n%%EOF");
    ok("nota PDF: cartão na ficha da cobrança", await p.isVisible("#nf-pdf-form"));
    await p.setInputFiles("#nf-arquivo", pdfTeste); await p.fill("#nf-numero", "6");
    await p.click("#nf-enviar"); await p.waitForLoadState();
    ok("nota PDF: guardada e avisa que o WhatsApp não está conectado", (await p.textContent(".aviso--erro")).includes("PDF guardado") && await p.isVisible("#nf-baixar"));
    ok("nota PDF: ficha mostra NF nº 6 (PDF)", (await p.textContent("#cob-nf")).includes("NF nº 6 (PDF)"));
    const baixa = await p.request.get(await p.locator("#nf-baixar").evaluate((a) => a.href));
    ok("nota PDF: baixar devolve o PDF", baixa.status() === 200 && baixa.headers()["content-type"] === "application/pdf" && (await baixa.text()).startsWith("%PDF"));
    await foto("asaas-nota-pdf");
    await p.goto(BASE + "/admin/cobrancas.php");

    // Assinatura mensal
    await p.click("#aba-assinaturas"); await p.waitForURL(/ver=assinaturas/);
    await p.selectOption("#form-assinatura [name=clinica_id]", { label: "Clínica Sorriso" });
    await p.fill("#form-assinatura [name=valor]", "1.500,00"); await p.fill("#form-assinatura [name=dia]", "10");
    await p.click("#form-assinatura button"); await p.waitForURL(/ok=assinatura/);
    ok("assinatura: criada e listada", (await p.textContent("#assinaturas")).includes("R$ 1.500,00") && (await p.textContent("#assinaturas")).includes("ativa"));
    const sub = Object.values(estado().subscriptions)[0];
    ok("assinatura: mensal no Asaas com a marcação grscan-ass-", sub.cycle === "MONTHLY" && sub.value === 1500 && /^grscan-ass-\d+$/.test(sub.externalReference));
    await p.fill("#assinaturas [name=valor]", "1.800,00"); await p.click("#assinaturas .cob-valor button"); await p.waitForURL(/ok=assinatura_valor/);
    ok("assinatura: valor alterado", (await p.textContent("#assinaturas")).includes("R$ 1.800,00"));
    await foto("asaas-assinaturas");
    await p.goto(BASE + "/admin/cobrancas.php");
    ok("assinatura: mensalidade aparece nas cobranças", (await p.textContent("#tabela-cobrancas")).includes("Assinatura mensal"));

    // Celular
    await p.setViewportSize({ width: 390, height: 844 });
    for (const u of ["/admin/cobrancas.php", cobUrl.replace(BASE, ""), "/admin/cobrancas.php?ver=assinaturas", "/admin/asaas-config.php"]) {
      await p.goto(BASE + u);
      ok("celular: sem rolagem lateral em " + u.replace(/\?.*/, "").split("/").pop(), await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    }
    await foto("asaas-celular");
    ok("sem erros no console", erros.length === 0, erros.join(" | "));
  } catch (e) {
    ok("execução sem exceção", false, e.stack);
  } finally {
    await b.close(); srv.kill(); fake.kill(); fakeCep.kill();
    fs.rmSync(TMP, { recursive: true, force: true });
    const pass = results.filter((r) => r.pass).length;
    console.log(`\n${pass}/${results.length} passaram`);
    process.exit(pass === results.length ? 0 : 1);
  }
})();
