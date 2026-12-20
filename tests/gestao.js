/* Testes de navegador da gestão (etapa B1): clínicas, atendimentos, agenda, conversão de orçamento e barra lateral.
   Sobe o próprio servidor PHP numa porta livre, com banco temporário.
   Uso: node tests/gestao.js [pasta-temporaria]  (Playwright instalado) */
const { chromium } = require("playwright");
const { spawn } = require("child_process");
const crypto = require("crypto"), fs = require("fs"), os = require("os"), path = require("path");

const RAIZ = path.join(__dirname, "..");
const DADOS = path.join(process.argv[2] || os.tmpdir(), "grscan-gestao-" + process.pid);
const PORTA = 8192, BASE = "http://127.0.0.1:" + PORTA;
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

(async () => {
  fs.rmSync(DADOS, { recursive: true, force: true }); fs.mkdirSync(DADOS, { recursive: true });
  const srv = spawn("php", ["-S", "127.0.0.1:" + PORTA, "-t", RAIZ], { env: { ...process.env, GRSCAN_DADOS: DADOS, GRSCAN_SEM_EMAIL: "1", GRSCAN_SEM_LIMITE: "1" }, stdio: "ignore" });
  await new Promise((r) => setTimeout(r, 800));
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1280, height: 900 } });
  const p = await ctx.newPage();
  const erros = [];
  p.on("pageerror", (e) => erros.push(e.message));
  p.on("console", (m) => { if (m.type() === "error") erros.push(m.text()); });
  const foto = async (nome) => { if (SHOTS) await p.screenshot({ path: path.join(SHOTS, nome + ".png"), fullPage: true }); };
  try {
    // ---------- Sem login ----------
    for (const pg of ["agenda.php", "atendimentos.php", "clinicas.php", "laboratorios.php"]) {
      const r = await p.request.get(BASE + "/admin/" + pg, { maxRedirects: 0 });
      ok("sem login: " + pg + " redireciona para entrar", r.status() === 302 && /entrar\.php/.test(r.headers()["location"] || ""), r.status());
    }

    // ---------- Instalação e login (master) ----------
    await p.goto(BASE + "/admin/instalar.php");
    const chave = fs.readFileSync(path.join(DADOS, "grscan-config.php"), "utf8").match(/'chave_instalacao'\s*=>\s*'([^']+)'/)[1];
    await p.fill("[name=chave]", chave); await p.fill("[name=nome]", "Gabriel Teste");
    await p.fill("[name=senha]", SENHA); await p.fill("[name=senha2]", SENHA); await p.click("button[type=submit]");
    await p.waitForSelector("#totp-segredo");
    const segredo = (await p.textContent("#totp-segredo")).replace(/\s/g, "");
    await p.fill("[name=codigo]", totp(segredo)); await p.click("button[type=submit]");
    await p.waitForURL(/admin\/(index\.php)?$/);
    ok("login master: entra no painel", (await p.textContent(".profile")).includes("master"));

    // ---------- Barra lateral ----------
    ok("barra lateral: visível no computador", await p.isVisible(".sidebar"));
    ok("barra lateral: itens de gestão", (await p.locator('.sidebar a[href="agenda.php"], .sidebar a[href="atendimentos.php"], .sidebar a[href="clinicas.php"]').count()) === 3);
    ok("barra lateral: integrações futuras marcadas como em breve", (await p.locator(".nav-subitem--breve").count()) >= 2);

    // ---------- Clínica ----------
    await p.goto(BASE + "/admin/clinicas.php");
    await p.click("text=Nova clínica");
    await p.fill("[name=nome]", "Clínica Sorriso"); await p.fill("[name=documento]", "69.304.216/0001-48");
    await p.click("button >> text=Salvar");
    ok("clínica: CNPJ inválido mostra erro e mantém o digitado", (await p.textContent(".aviso--erro")).includes("CNPJ inválido") && (await p.inputValue("[name=nome]")) === "Clínica Sorriso");
    await p.fill("[name=documento]", "69.304.216/0001-47"); await p.fill("[name=telefone]", "(21) 99999-0000");
    await p.check("[name=whatsapp_consentimento]"); await p.check("[name=parceira]");
    await p.click("button >> text=Salvar");
    await p.waitForURL(/clinicas\.php\?id=\d+/);
    ok("clínica: salva com CNPJ válido", (await p.textContent(".aviso--ok")).includes("salvo"));
    ok("clínica: consentimento do WhatsApp gravado com data", (await p.textContent("h1")).includes("WhatsApp autorizado") && (await p.textContent("form.form--grade")).includes("desde"));
    await p.fill("#dentistas [name=nome]", "Dra. Ana"); await p.fill("#dentistas [name=cro]", "RJ-123");
    await p.click("button >> text=Adicionar dentista");
    ok("clínica: dentista adicionado", (await p.textContent("#dentistas")).includes("Dra. Ana"));
    await p.click('#dentistas [data-editar-dentista]'); await p.waitForSelector("#dentista-salvar");
    await foto("gestao-dentista-editar");
    ok("dentista: editar carrega os dados no formulário", (await p.inputValue("#form-dentista [name=nome]")) === "Dra. Ana" && (await p.inputValue("#form-dentista [name=cro]")) === "RJ-123");
    await p.fill("#form-dentista [name=email]", "email-errado"); await p.evaluate(() => document.querySelector("#form-dentista [name=email]").type = "text");
    await p.fill("#form-dentista [name=cro]", "RJ-456"); await p.click("#dentista-salvar"); await p.waitForLoadState();
    ok("dentista: erro mantém o que foi digitado e continua editando", (await p.isVisible(".aviso--erro")) && (await p.inputValue("#form-dentista [name=cro]")) === "RJ-456" && await p.isVisible("#dentista-salvar"));
    await p.fill("#form-dentista [name=email]", "ana@clinica.test"); await p.click("#dentista-salvar"); await p.waitForURL(/ok=dentista_editado/);
    const linhaAna = await p.textContent('#dentistas tr:has-text("Dra. Ana")');
    ok("dentista: alterações salvas, sem criar outro", linhaAna.includes("RJ-456") && linhaAna.includes("ana@clinica.test") && (await p.locator('#dentistas tbody tr:has-text("Dra. Ana")').count()) === 1 && await p.isVisible("button >> text=Adicionar dentista"));
    const clinicaUrl = p.url().replace(/[&#].*$/, "");
    await foto("gestao-clinica");

    // ---------- Laboratório ----------
    await p.goto(BASE + "/admin/laboratorios.php");
    await p.fill("[name=nome]", "Lab Prótese RJ"); await p.click("button >> text=Cadastrar laboratório");
    ok("laboratório: cadastrado", (await p.textContent("table")).includes("Lab Prótese RJ"));
    // endereço em partes, com a busca do CEP (resposta do servidor simulada aqui)
    await p.route("**/consulta.php?cep=*", (r) => r.fulfill({ json: { ok: true, endereco: "Avenida das Américas", bairro: "Barra da Tijuca", cidade: "Rio de Janeiro", uf: "RJ", fonte: "teste" } }));
    await p.click("text=Lab Prótese RJ");
    await p.fill("#lab-contato", "Ana (recepção)"); await p.fill("#lab-cep", "22640102");
    await p.waitForFunction(() => document.getElementById("lab-bairro").value === "Barra da Tijuca");
    ok("laboratório: CEP preenche rua, bairro, cidade e UF", (await p.inputValue("#lab-endereco")) === "Avenida das Américas" && (await p.inputValue("#lab-uf")) === "RJ" && (await p.inputValue("#lab-cep")) === "22640-102");
    await p.fill("#lab-numero", "3500"); await p.fill("#lab-complemento", "Sala 310");
    await p.click("button >> text=Salvar");
    ok("laboratório: endereço completo na lista", (await p.textContent("table")).includes("Avenida das Américas, 3500, Sala 310 · Barra da Tijuca · Rio de Janeiro/RJ · CEP 22640-102"));
    await p.unroute("**/consulta.php?cep=*");

    // ---------- Atendimento ----------
    const amanha = diaMais(1);
    await p.goto(clinicaUrl); await p.click("text=Novo atendimento");
    ok("atendimento: clínica já vem escolhida pela ficha", (await p.$eval("#sel-clinica option:checked", (o) => o.textContent)) === "Clínica Sorriso");
    await p.selectOption("#sel-dentista", { label: "Dra. Ana" });
    await p.selectOption("[name=laboratorio_id]", { label: "Lab Prótese RJ" });
    await p.fill("[name=data_hora]", amanha + "T10:30"); await p.fill("[name=paciente_ref]", "Maria da Silva"); await p.fill("[name=valor]", "385,00");
    await p.fill("[name='itens[0][dente]']", "36"); await p.fill("[name='itens[0][marca_implante]']", "Neodent");
    await p.fill("[name='itens[0][scan_body]']", "Neodent GM"); await p.fill("[name='itens[0][tibase]']", "Neodent GM TiBase");
    await p.click("#mais-implante");
    await p.fill("[name='itens[1][dente]']", "46"); await p.fill("[name='itens[1][marca_implante]']", "Neodent");
    await p.fill("[name='itens[1][scan_body]']", "Singular Gold HE 4.1");
    await p.click("button >> text=Agendar atendimento");
    ok("atendimento: nome completo do paciente é recusado (LGPD)", (await p.textContent(".aviso--erro")).includes("LGPD"));
    ok("atendimento: implantes digitados continuam no formulário", (await p.inputValue("[name='itens[1][scan_body]']")) === "Singular Gold HE 4.1");
    await p.fill("[name=paciente_ref]", "M.S.");
    await p.click("button >> text=Agendar atendimento");
    await p.waitForURL(/atendimentos\.php\?id=\d+/);
    const atdUrl = p.url().replace(/&.*$/, "");
    ok("atendimento: criado com número ATD-", /ATD-\d{4}-00001/.test(await p.textContent("h1")));
    ok("atendimento: aviso de componente de outra marca", (await p.textContent(".aviso--marca")).includes("1 implante(s)") && (await p.locator("section.cartao tr.outra-marca").count()) === 1);
    ok("status: agendado só oferece Confirmar e Cancelar", JSON.stringify(await p.$$eval("[data-status]", (x) => x.map((e) => e.dataset.status))) === '["confirmado","cancelado"]');
    // ---------- Guias: comprovante de agendamento ----------
    ok("guias: agendado oferece o comprovante de agendamento, não o de escaneamento", (await p.locator("#guia-agendamento").count()) === 1 && (await p.locator("#guia-realizado").count()) === 0);
    await p.click("#guia-agendamento");
    ok("guias: formulário já vem com os dados do caso", (await p.inputValue("#ga-paciente")) === "M.S." && (await p.inputValue("#ga-valor")) === "385,00" && (await p.inputValue("#ga-valor-desc")) === "Escaneamento (2 elementos)" && (await p.inputValue("#ga-tel-de")) === "clinica"); // a Dra. Ana não tem telefone: vai o da clínica
    await p.fill("#ga-obs", "Portaria: avisar a recepção."); await p.fill("#ga-data", "");
    await p.click("#ga-gerar");
    ok("guias: o navegador exige a data", /atendimentos\.php\?id=\d+$/.test(p.url()) || !(await p.url()).includes("ok=guia"));
    await p.fill("#ga-data", amanha + "T10:30"); await p.click("#ga-gerar"); await p.waitForURL(/ok=guia/);
    ok("guias: gerada e destacada na lista", (await p.locator("#guias-lista tr.destaque").count()) === 1 && (await p.textContent("#guias-lista")).includes("Comprovante de agendamento"));
    const gId = await p.getAttribute("#guias-lista tr.destaque", "data-guia");
    const r0 = await p.request.get(BASE + "/admin/atendimentos.php?guia_pdf=" + gId);
    ok("guias: abrir entrega o PDF", r0.status() === 200 && (await r0.body()).subarray(0, 5).toString() === "%PDF-" && /inline; filename="comprovante-agendamento-\d{6}-gr-scan\.pdf"/.test(r0.headers()["content-disposition"]));
    await p.click("#guia-agendamento"); await p.click("#ga-gerar"); await p.waitForURL(/ok=guia/);
    ok("guias: gerar de novo substitui a anterior", (await p.textContent("#guias-lista")).includes("Substituída pela"));
    await p.click("[data-status=confirmado]"); await p.waitForURL(/ok=status/);
    await p.click("[data-status=realizado]"); await p.waitForURL(/ok=status/);
    await p.click("#guia-realizado");
    ok("guias: realizado traz laboratório e situação da cobrança", (await p.inputValue("#gr-lab")) === "Lab Prótese RJ" && (await p.inputValue("#gr-cobranca")) === "Ainda não cobrado");
    await p.click("#gr-gerar"); await p.waitForURL(/ok=guia/);
    ok("guias: comprovante de escaneamento gerado", (await p.textContent("#guias-lista")).includes("Comprovante de escaneamento"));
    p.once("dialog", (d) => d.accept());
    await p.click("#guias-lista tr.destaque [data-guia-cancelar]"); await p.waitForURL(/ok=guia_cancelada/);
    ok("guias: cancelar", (await p.locator("#guias-lista tbody tr").first().textContent()).includes("Cancelada"));
    // ---------- Guias: motoboy ----------
    await p.click("#guia-motoboy");
    ok("motoboy: começa na clínica do caso, hoje", (await p.inputValue("#gm-destino")) === "clinica" && (await p.inputValue("#gm-nome")).includes("Dra. Ana") && (await p.inputValue("#gm-data")) === diaMais(0));
    await p.selectOption("#gm-destino", "laboratorio");
    ok("motoboy: escolher o laboratório preenche nome e endereço do cadastro", (await p.inputValue("#gm-nome")).startsWith("Lab Prótese RJ") && (await p.inputValue("#gm-endereco")) === "Avenida das Américas" && (await p.inputValue("#gm-numero")) === "3500" && (await p.inputValue("#gm-cep")) === "22640-102");
    await p.selectOption("#gm-destino", "outro");
    ok("motoboy: \"outro\" limpa para digitar", (await p.inputValue("#gm-nome")) === "" && (await p.inputValue("#gm-endereco")) === "");
    await p.route("**/consulta.php?cep=*", (r) => r.fulfill({ json: { ok: true, endereco: "Rua da Assembleia", bairro: "Centro", cidade: "Rio de Janeiro", uf: "RJ", fonte: "teste" } }));
    await p.fill("#gm-cep", "20011000");
    await p.waitForFunction(() => document.getElementById("gm-bairro").value === "Centro");
    await p.unroute("**/consulta.php?cep=*");
    ok("motoboy: CEP preenche o endereço", (await p.inputValue("#gm-endereco")) === "Rua da Assembleia" && (await p.inputValue("#gm-uf")) === "RJ");
    await p.fill("#gm-nome", "Protético Paulo"); await p.fill("#gm-numero", "10");
    await p.click("[data-atalho='Moldagem']"); await p.click("[data-atalho='Scan bodies']");
    ok("motoboy: atalhos entram no texto", (await p.inputValue("#gm-oque")) === "Moldagem; Scan bodies");
    await p.check("#gm-entrega"); await p.selectOption("#gm-periodo", "T");
    if (SHOTS) await p.locator("#guia-form-motoboy").screenshot({ path: path.join(SHOTS, "gestao-guia-motoboy.png") });
    await p.click("#gm-gerar"); await p.waitForURL(/ok=guia/);
    ok("motoboy: guia gerada com Entrega e período", (await p.textContent("#guias-lista tr.destaque")).includes("Guia do motoboy") && (await p.textContent("#guias-lista tr.destaque")).includes("Entrega ·") && (await p.textContent("#guias-lista tr.destaque")).includes("T (tarde)"));
    const gmId = await p.getAttribute("#guias-lista tr.destaque", "data-guia");
    await p.click("#guias-lista tr.destaque [data-guia-enviar]"); await p.waitForLoadState();
    ok("guias: sem WhatsApp conectado, enviar avisa para usar o PDF", (await p.textContent("#guias")).includes("não conectado"));

    const rm = await p.request.get(BASE + "/admin/atendimentos.php?guia_pdf=" + gmId);
    ok("motoboy: PDF abre", rm.status() === 200 && /guia-motoboy-\d{6}-gr-scan\.pdf/.test(rm.headers()["content-disposition"]));
    ok("status: confirmado → realizado", (await p.textContent("h1")).includes("Realizado"));
    ok("status: realizado não oferece cancelar (transição inválida sem botão)", (await p.locator("[data-status=cancelado]").count()) === 0);
    ok("linha do tempo: 3 eventos", (await p.locator(".linha-tempo li").count()) === 3);
    // Transição inválida forçada pelo POST (sem botão) é recusada pelo servidor
    const csrf = await p.getAttribute("form.form-status [name=csrf]", "value");
    let r = await p.request.post(atdUrl, { form: { csrf, acao: "status", para: "pago", nota: "x" } });
    ok("status: transição inválida enviada à mão é recusada", (await r.text()).includes("Não é possível passar"));
    r = await p.request.post(atdUrl, { form: { acao: "status", para: "arquivos_enviados" } });
    ok("CSRF: POST sem token é recusado (403)", r.status() === 403, r.status());
    await foto("gestao-atendimento");

    // ---------- Rastreio: página pública /guia/ e "Rastrear guia" no painel ----------
    await p.goto(atdUrl + "#guias");
    const codigos = await p.$$eval("#guias-lista tbody tr", (rs) => rs.map((r) => ({ id: r.dataset.guia, codigo: r.querySelector("td small").textContent.trim(), txt: r.textContent })));
    const gAg = codigos.find((c) => c.txt.includes("Comprovante de agendamento") && c.txt.includes("Válida"));
    const gSub = codigos.find((c) => c.txt.includes("Substituída"));
    const gMot = codigos.find((c) => c.txt.includes("Guia do motoboy"));
    const pubG = await (await b.newContext({ viewport: { width: 390, height: 760 } })).newPage();
    const rg = await pubG.goto(BASE + "/guia/?c=" + gAg.codigo.toLowerCase());
    const htmlG = await pubG.content();
    ok("rastreio: página abre sem login e mostra tipo, código, caso e clínica", rg.status() === 200 && htmlG.includes("Comprovante de agendamento") && htmlG.includes(gAg.codigo) && /ATD-\d{4}-00001/.test(htmlG) && htmlG.includes("Clínica Sorriso") && (await pubG.textContent("#situacao")).startsWith("Válida"));
    ok("rastreio: sem paciente, valores, telefone, endereço nem observação", !htmlG.includes("M.S.") && !htmlG.includes("R$") && !htmlG.includes("385") && !htmlG.includes("Portaria") && !htmlG.includes("99999-0000") && !htmlG.includes("Américas"), htmlG.slice(0, 200));
    if (SHOTS) await pubG.screenshot({ path: path.join(SHOTS, "guia-rastreio.png"), fullPage: true });
    ok("rastreio: sem rolagem lateral no celular", await pubG.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    ok("rastreio: cabeçalhos rígidos", /script-src 'none'/.test(rg.headers()["content-security-policy"]) && rg.headers()["x-robots-tag"].includes("noindex") && rg.headers()["referrer-policy"] === "no-referrer");
    ok("rastreio: botões pedem login", (await pubG.getAttribute("#abrir-painel", "href")).includes("/admin/atendimentos.php?id=") && (await pubG.getAttribute("#abrir-portal", "href")).includes("/clinica/caso.php?id="));
    await pubG.click("#abrir-painel"); await pubG.waitForLoadState();
    ok("rastreio: Abrir no painel sem login vai para a entrada", /admin\/(entrar|login)/.test(pubG.url()) || (await pubG.content()).includes("senha"), pubG.url());
    await pubG.goto(BASE + "/guia/?c=" + gSub.codigo);
    ok("rastreio: guia substituída mostra a nova", (await pubG.textContent("#situacao")).includes("Substituída pela nº"));
    await pubG.goto(BASE + "/guia/?c=" + gMot.codigo);
    ok("rastreio: motoboy mostra Entrega e período, sem portal", (await pubG.textContent("#dados")).includes("Entrega · ") && (await pubG.textContent("#dados")).includes("T (tarde)") && (await pubG.locator("#abrir-portal").count()) === 0 && !(await pubG.content()).includes("Protético Paulo") && !(await pubG.content()).includes("Assembleia"));
    const r404g = await pubG.goto(BASE + "/guia/?c=GR2222222222");
    ok("rastreio: código inexistente dá 404", r404g.status() === 404 && (await pubG.textContent("h1")).includes("Guia não encontrada"));
    await pubG.context().close();
    await p.goto(BASE + "/admin/index.php");
    await p.fill("#rastrear-codigo", BASE + "/guia/?c=" + gMot.codigo.toLowerCase()); await p.click("#rastrear button");
    await p.waitForURL(/atendimentos\.php\?id=\d+&guia=\d+/);
    ok("rastrear no painel: link colado leva ao caso com a guia destacada", (await p.getAttribute("#guias-lista tr.destaque", "data-guia")) === gMot.id);
    await p.goto(BASE + "/admin/atendimentos.php"); await p.fill("#rastrear-codigo", "GR2222222222"); await p.click("#rastrear button");
    ok("rastrear no painel: código desconhecido avisa", (await p.textContent("main")).includes("Guia não encontrada"));

    // ---------- Extrato do período (ficha da clínica) ----------
    await p.goto(clinicaUrl + "#extrato");
    ok("extrato: período padrão é o mês atual", (await p.inputValue("#ex-de")) === diaMais(0).slice(0, 8) + "01" && (await p.isChecked("#ex-cobrancas")));
    const deOk = await p.inputValue("#ex-de"), ateOk = await p.inputValue("#ex-ate");
    await p.fill("#ex-de", ateOk); await p.fill("#ex-ate", deOk); await p.click("#ex-gerar");
    ok("extrato: período invertido volta com erro e com o que foi digitado", (await p.textContent("#extrato")).includes("depois do fim") && (await p.inputValue("#ex-de")) === ateOk);
    await p.fill("#ex-de", deOk); await p.fill("#ex-ate", ateOk); await p.selectOption("#ex-dentista", { label: "Dra. Ana" });
    await p.click("#ex-gerar"); await p.waitForURL(/ok=extrato/);
    ok("extrato: gerado e destacado na lista", (await p.locator("#extratos-lista tr.destaque").count()) === 1 && (await p.textContent("#extratos-lista tr.destaque")).includes("Dra. Ana"));
    const exId = await p.getAttribute("#extratos-lista tr.destaque", "data-guia");
    const rx = await p.request.get(BASE + "/admin/atendimentos.php?guia_pdf=" + exId);
    ok("extrato: PDF abre", rx.status() === 200 && /extrato-\d{6}-gr-scan\.pdf/.test(rx.headers()["content-disposition"]));
    p.once("dialog", (d) => d.accept());
    await p.click("#extratos-lista tr.destaque [data-guia-cancelar]"); await p.waitForURL(/ok=extrato_cancelado/);
    ok("extrato: cancelar", (await p.locator("#extratos-lista tbody tr").first().textContent()).includes("Cancelada"));
    await foto("gestao-extrato");

    // ---------- Arquivos do escaneamento e link ----------
    p.on("dialog", (d) => d.accept());
    await p.goto(atdUrl);
    ok("arquivos: botão de gerar link desativado sem arquivos", await p.isDisabled("#gerar-link"));
    const conteudo = crypto.randomBytes(5 * 1024 * 1024 + 123);
    conteudo.write("solid caso\n", 0); // STL começa com texto (o servidor recusa conteúdo que pareça programa)
    const partes = [];
    p.on("request", (q) => { if (/acao=parte/.test(q.url())) partes.push(q.url()); });
    await p.setInputFiles("#arq-input", [
      { name: "Arcada superior.stl", mimeType: "model/stl", buffer: conteudo },
      { name: "virus.exe", mimeType: "application/octet-stream", buffer: Buffer.from("x") },
    ]);
    await p.waitForSelector(".tabela--arquivos >> text=Arcada superior.stl", { timeout: 30000 });
    ok("arquivos: 5 MB enviados em 3 partes", partes.length === 3, partes.length);
    ok("arquivos: .exe é recusado e não aparece", (await p.locator(".tabela--arquivos >> text=virus.exe").count()) === 0);
    ok("arquivos: tamanho mostrado", (await p.textContent(".tabela--arquivos")).includes("5,0 MB"));
    const baixAdmin = await p.request.get(BASE + "/admin/" + await p.getAttribute(".tabela--arquivos a", "href"));
    ok("arquivos: download pelo painel igual ao original", Buffer.compare(await baixAdmin.body(), conteudo) === 0);
    await p.click("#gerar-link"); await p.waitForURL(/ok=link/);
    ok("link: atendimento passa a Arquivos enviados", (await p.textContent("h1")).includes("Arquivos enviados"));
    const urlLink = await p.inputValue("#arq-url");
    ok("link: endereço com código de 43 caracteres", /\/arquivos\/\?t=[A-Za-z0-9_-]{43}$/.test(urlLink), urlLink);
    const wa = await p.getAttribute("#wa-clinica", "href");
    ok("link: WhatsApp da clínica com a mensagem pronta", wa.startsWith("https://wa.me/5521999990000?text=") && decodeURIComponent(wa).includes(urlLink) && decodeURIComponent(wa).includes("M.S."), decodeURIComponent(wa));
    // Editar o paciente depois de gerar o link (atendimento em "Arquivos enviados")
    await p.click("#editar summary");
    await p.fill("#form-atendimento [name=paciente_ref]", "José Carlos Horta");
    await p.click("#form-atendimento button[type=submit]");
    await p.waitForLoadState();
    ok("editar: nome completo recusado com aviso dentro do formulário", /#editar$/.test(p.url()) && (await p.textContent("#editar .aviso--erro")).includes("Não foi salvo") && (await p.locator(".aviso--ok").count()) === 0, p.url());
    await p.fill("#form-atendimento [name=paciente_ref]", "J.C.H.");
    await p.click("#form-atendimento button[type=submit]"); await p.waitForURL(/ok=salvo/);
    ok("editar: salvo em Arquivos enviados (mesma data)", (await p.textContent("section.cartao dl")).includes("J.C.H."));
    ok("editar: mensagem do WhatsApp usa o dado novo", decodeURIComponent(await p.getAttribute("#wa-clinica", "href")).includes("J.C.H."));
    await foto("gestao-arquivos");
    // Sem login, em outro navegador
    const pub = await (await b.newContext()).newPage();
    pub.on("pageerror", (e) => erros.push(e.message));
    let rp = await pub.goto(urlLink);
    ok("público: abre sem login e lista o arquivo", rp.status() === 200 && (await pub.textContent("main")).includes("J.C.H.") && (await pub.textContent("main")).includes("Arcada superior.stl") && (await pub.textContent("main")).includes("Clínica Sorriso"));
    ok("público: noindex e no-referrer", (rp.headers()["x-robots-tag"] || "").includes("noindex") && rp.headers()["referrer-policy"] === "no-referrer");
    if (SHOTS) await pub.screenshot({ path: path.join(SHOTS, "arquivos-publico.png"), fullPage: true });
    const dl = await pub.request.get(new URL(await pub.getAttribute(".lista a.btn", "href"), urlLink).href);
    ok("público: download igual ao original, com o nome original", Buffer.compare(await dl.body(), conteudo) === 0 && (dl.headers()["content-disposition"] || "").includes("Arcada%20superior.stl"));
    await p.reload();
    ok("painel: download registrado", (await p.textContent(".arq-downloads summary")).includes("(1)"));
    await p.click(".tabela--links button >> text=Cancelar link"); await p.waitForURL(/ok=link_cancelado/);
    rp = await pub.goto(urlLink);
    ok("público: link cancelado mostra indisponível", rp.status() === 410 && (await pub.isVisible("#indisponivel")));
    ok("público: download pelo link cancelado é recusado", (await pub.request.get(new URL("baixar.php?t=" + urlLink.split("t=")[1] + "&f=1", urlLink).href)).status() === 404);
    rp = await pub.goto(BASE + "/arquivos/");
    ok("público: sem código mostra indisponível", rp.status() === 404 && (await pub.isVisible("#indisponivel")));
    rp = await pub.goto(BASE + "/arquivos/?t=" + "A".repeat(43));
    ok("público: código errado mostra indisponível", rp.status() === 404 && (await pub.isVisible("#indisponivel")));
    ok("painel: sem link ativo volta o botão Gerar", !(await p.isVisible("#arq-url")) && (await p.textContent("#gerar-link")).includes("Gerar link"));

    // ---------- Agenda ----------
    await p.goto(BASE + "/admin/agenda.php?semana=" + amanha);
    ok("agenda: atendimento aparece no dia certo", (await p.textContent(`.ag-col[data-dia="${amanha}"]`)).includes("Clínica Sorriso"));
    ok("agenda: mostra só as iniciais do paciente", (await p.textContent(`.ag-col[data-dia="${amanha}"]`)).includes("J.C.H."));
    ok("agenda: legenda com os status", (await p.locator(".ag-legenda .ag-status").count()) === 8);
    await p.click(".ag-vistas >> text=Dia"); ok("agenda: visão Dia com horários", (await p.locator(".ag-slot").count()) === 14);
    await p.click(".ag-vistas >> text=Mês"); ok("agenda: visão Mês com o atendimento", (await p.textContent(`.ag-mes-cel[data-dia="${amanha}"]`)).includes("Clínica Sorriso"));
    await Promise.all([p.waitForNavigation(), p.selectOption("select[name=status]", "cancelado")]);
    ok("agenda: filtro por status se aplica ao escolher", /status=cancelado/.test(p.url()) && (await p.locator(".ag-pilula").count()) === 0);
    await foto("gestao-agenda");
    await p.goto(BASE + "/admin/");
    ok("início: cartão Hoje e amanhã lista o atendimento", (await p.textContent("#hoje-amanha")).includes("Clínica Sorriso"));

    // ---------- Orçamento pelo site → atendimento ----------
    r = await p.request.post(BASE + "/orcamento.php", { data: {
      regiao: "niteroi", pacientes: [{ procedimento: "implante", implantes: 1, transfers: 1, tibases: 1 }], dentes: "21", elementos: "1",
      data_desejada: "", obs: "", nome: "Dra. Carla Nova", clinica: "Clínica Gama", cro: "RJ-9", telefone: "(21) 97777-0000",
      email: "carla@gama.test", preferencia: "WhatsApp", aceite_privacidade: true, website: "" } });
    const orc = await r.json();
    ok("orçamento: enviado pelo site", orc.ok, JSON.stringify(orc));
    await p.goto(BASE + "/admin/orcamentos.php");
    await p.click(`a >> text=${orc.numero}`);
    await p.click("text=Converter em atendimento");
    ok("conversão: avisa que a clínica será criada", (await p.textContent(".chave")).includes("nova clínica será criada"));
    await p.fill("[name=data_hora]", diaMais(2) + "T09:00"); await p.fill("[name=paciente_ref]", "R.");
    await p.click("button >> text=Criar atendimento");
    await p.waitForURL(/ok=convertido/);
    ok("conversão: atendimento criado com a clínica do orçamento", (await p.textContent(".chave")).includes("Clínica Gama"));
    await p.goto(BASE + "/admin/orcamentos.php");
    ok("conversão: orçamento aparece como convertido", (await p.textContent("table")).includes("convertido"));
    await p.click(`a >> text=${orc.numero}`);
    ok("conversão: botão vira link para o atendimento", (await p.locator("text=Converter em atendimento").count()) === 0 && (await p.locator("a >> text=/Atendimento ATD-/").count()) === 1);
    await p.goto(BASE + "/admin/" + "atendimentos.php?orcamento=" + (await p.url()).match(/id=(\d+)/)[1]);
    ok("conversão: tentar de novo abre o atendimento existente", /ok=ja/.test(p.url()));

    // ---------- Excluir e lixeira ----------
    await p.goto(BASE + "/admin/orcamentos.php");
    await p.click(`a >> text=${orc.numero}`);
    await p.click("[data-excluir=orcamento]"); await p.waitForURL(/orcamentos\.php\?excluido=/);
    ok("excluir: orçamento some da lista e mostra Desfazer", !(await p.textContent("main")).includes(orc.numero + "<") && (await p.locator(`table >> text=${orc.numero}`).count()) === 0 && await p.isVisible("#desfazer"));
    await p.click("#desfazer"); await p.waitForURL(/restaurado=1/);
    ok("desfazer: orçamento volta", (await p.textContent("h1")).includes(orc.numero));
    await p.goto(BASE + "/admin/clinicas.php");
    await p.click("a >> text=Clínica Sorriso");
    const cliUrl = p.url();
    await p.click("[data-excluir=clinica]"); await p.waitForURL(/clinicas\.php\?excluido=/);
    ok("excluir: aviso diz o que foi junto", /Foram junto: .*atendimento/.test(await p.textContent(".aviso--lixeira")), await p.textContent(".aviso--lixeira"));
    ok("excluir: clínica some da lista", (await p.locator("table >> text=Clínica Sorriso").count()) === 0);
    await p.goto(BASE + "/admin/agenda.php?semana=" + amanha);
    ok("excluir: atendimentos da clínica somem da agenda", !(await p.textContent("main")).includes("Clínica Sorriso"));
    await p.goto(atdUrl);
    ok("excluir: ficha do atendimento mostra 'na lixeira'", await p.isVisible("#na-lixeira"));
    await p.goto(BASE + "/admin/lixeira.php");
    ok("lixeira: no menu Sistema", (await p.locator(".sidebar a[href='lixeira.php']").count()) === 1);
    ok("lixeira: lista a clínica com 30 dias", (await p.textContent(".tabela--lixeira")).includes("Clínica Sorriso") && (await p.textContent(".tabela--lixeira")).includes("30 dias"));
    await foto("gestao-lixeira");
    await p.click(".tabela--lixeira tr:has-text('Clínica Sorriso') >> text=Restaurar"); await p.waitForURL(/restaurado=1/);
    await p.goto(BASE + "/admin/agenda.php?semana=" + amanha);
    ok("restaurar: clínica volta com os atendimentos", (await p.textContent(`.ag-col[data-dia="${amanha}"]`)).includes("Clínica Sorriso"));
    await p.goto(BASE + "/admin/laboratorios.php");
    await p.click("tr:has-text('Lab Prótese RJ') [data-excluir=laboratorio]"); await p.waitForURL(/excluido=/);
    ok("excluir: laboratório some da lista", (await p.locator("table >> text=Lab Prótese RJ").count()) === 0);
    await p.goto(BASE + "/admin/lixeira.php");
    await p.click(".tabela--lixeira tr:has-text('Lab Prótese RJ') >> text=Apagar agora"); await p.waitForURL(/ok=apagado/);
    ok("apagar agora: lixeira vazia", (await p.textContent("main")).includes("A lixeira está vazia"));
    await p.goto(atdUrl);
    ok("apagar agora: atendimento guarda o nome do laboratório", (await p.textContent("main")).includes("Laboratório: Lab Prótese RJ (cadastro apagado)"));

    // ---------- Celular ----------
    await p.setViewportSize({ width: 390, height: 844 });
    await p.goto(BASE + "/admin/atendimentos.php");
    ok("celular: barra lateral escondida", !(await p.isVisible(".sidebar .brand")) || (await p.$eval(".sidebar", (e) => e.getBoundingClientRect().right)) <= 0);
    await p.click(".mobile-menu"); await p.waitForTimeout(400);
    ok("celular: botão de menu abre a barra lateral", (await p.$eval(".sidebar", (e) => e.getBoundingClientRect().left)) >= 0);
    ok("celular: página sem rolagem horizontal", (await p.evaluate(() => document.documentElement.scrollWidth)) <= 391);
    await foto("gestao-celular");
    ok("gestão: sem erros de JS nem de CSP", erros.length === 0, erros.join(" | "));
  } catch (e) {
    ok("execução sem exceções", false, e.stack);
  }
  await b.close(); srv.kill();
  fs.rmSync(DADOS, { recursive: true, force: true });
  const f = results.filter((x) => !x.pass).length;
  console.log(`\n${results.length - f}/${results.length} passaram`);
  process.exit(f ? 1 : 0);
})();
