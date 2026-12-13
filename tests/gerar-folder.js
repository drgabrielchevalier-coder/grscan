/* Gera a pasta dobrável (dobra em C, 3 painéis A4 retrato por lado) da GR Scan para imprimir e entregar nas clínicas.
   Mesma ordem da pasta iTero/exocad: fora = [aba que dobra para dentro | contracapa | capa]; dentro = 3 painéis.
   Saídas: <saida>/GR-Scan-Pasta-Impressao.pdf (2 páginas, sangria 3 mm, aba 3 mm mais estreita)
           <saida>/GR-Scan-Pasta-Previa.pdf (painéis com linhas de dobra, para ver na tela)
   Imagens: entregas/imagens-portfolio (fora do Git).
   Uso: NODE_PATH=<node_modules com playwright e qrcode> node tests/gerar-folder.js <saida> */
const { chromium } = require("playwright");
const QR = require("qrcode");
const fs = require("fs"), path = require("path");

const RAIZ = path.join(__dirname, "..");
const SAIDA = path.resolve(process.argv[2] || path.join(RAIZ, "entregas"));
const FOTOS = path.join(RAIZ, "entregas/imagens-portfolio");
const b64 = (f) => `data:image/${f.endsWith(".svg") ? "svg+xml" : "png"};base64,` + fs.readFileSync(f).toString("base64");
const LOGO = b64(path.join(RAIZ, "assets/logo-completa.png"));
const MONO = b64(path.join(RAIZ, "assets/logo.svg"));
const F = (n) => b64(path.join(FOTOS, n));
const SITE = "https://grscan.implantstore.com.br";
const R = '<sup class="r">®</sup>', TM = '<sup class="r">™</sup>';

// Medidas (mm): painel 210 × 297, aba 207 × 297, sangria 3
const B = 3, P = 210, A = 207, H = 297, W = P * 2 + A + B * 2, HT = H + B * 2;

const ic = (d) => `<svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
const DENTE = "M17 7c-5 0-8 4-8 9 0 6 3 9 4 14 1 5 2 11 5 11s3-9 6-9 3 9 6 9 4-6 5-11c1-5 4-8 4-14 0-5-3-9-8-9-3 0-5 2-7 2s-4-2-7-2z";
const I = {
  coroa: ic(`<path d="${DENTE}"/><path d="M13 14h22"/>`),
  ponte: ic(`<path d="M4 16c0-4 2-6 5-6s4 2 6 2 3-2 6-2 5 2 5 6c0 4-2 6-3 10"/><path d="M22 16c0-4 2-6 5-6s4 2 6 2 3-2 6-2 5 2 5 6"/><path d="M8 26l1 12M40 26l-1 12M4 20h40"/>`),
  implante: ic(`<path d="M16 6h16l-2 8H18z"/><path d="M19 14h10v4H19z"/><path d="M20 18h8l-1 4h-6zM20 24h8M20 29h8M21 34h6M22 38h4l-2 4"/>`),
  faceta: ic(`<path d="${DENTE}"/><path d="M14 10c4 4 4 14 0 20"/>`),
  inlay: ic(`<path d="${DENTE}"/><path d="M19 12h10v7H19z"/>`),
  orto: ic(`<path d="M6 22c6-8 30-8 36 0"/><path d="M6 22c6 8 30 8 36 0"/><path d="M12 19v6M20 17v8M28 17v8M36 19v6"/>`),
  placa: ic(`<path d="M6 18c8 18 28 18 36 0"/><path d="M10 18c7 13 21 13 28 0"/><path d="M6 18h4M38 18h4"/>`),
  modelo: ic(`<path d="M8 30c0-10 6-18 16-18s16 8 16 18"/><path d="M8 30h32v8H8z"/><path d="M14 24h4M22 20h4M30 24h4"/>`),
  scanner: ic(`<path d="M8 36l22-22 6 6-22 22z"/><path d="M30 14l6-6 6 6-6 6"/><path d="M12 32l4 4"/>`),
  local: ic(`<path d="M24 42s-13-11-13-21a13 13 0 0 1 26 0c0 10-13 21-13 21z"/><circle cx="24" cy="21" r="5"/>`),
  pessoa: ic(`<circle cx="24" cy="15" r="7"/><path d="M10 40c2-8 7-12 14-12s12 4 14 12"/>`),
  validar: ic(`<path d="M24 5l14 6v11c0 9-6 15-14 19-8-4-14-10-14-19V11z"/><path d="M17 23l5 5 9-10"/>`),
  lab: ic(`<path d="M18 6h12M20 6v12L9 37a4 4 0 0 0 3.5 6h23a4 4 0 0 0 3.5-6L28 18V6"/><path d="M14 30h20"/>`),
};

function painel(conteudo, cls = "") { return `<div class="pn ${cls}">${conteudo}</div>`; }

function paginas(qr) {
  // ---------- LADO DE FORA ----------
  const aba = `<div class="in">
    <div class="topo-p"><img src="${MONO}"><span>GR Scan</span><i>|</i><span class="it">iTero${R} Lumina${TM}</span></div>
    <h3 class="tt">Tabela de escaneamentos <b>2026</b></h3>
    <p class="mini">Cada escaneamento inclui as duas arcadas e o registro oclusal, quando clinicamente viáveis.</p>
    <table class="preco">
      ${[["Ortodontia e alinhadores", "180"], ["Placas e contenções", "180"], ["Coroas sobre dentes", "180"], ["Inlay · onlay · overlay", "180"], ["Facetas e lentes de contato", "180"], ["Prótese fixa sobre dentes", "180"], ["Prótese parcial removível", "180"], ["Escaneamento de molde ou modelo", "90"], ["Reescaneamento por alteração clínica", "90"]].map(([n, v]) => `<tr><td>${n}</td><td class="v"><small>R$</small>${v}<sup>,00</sup></td></tr>`).join("")}
    </table>
    <p class="sub">Prótese sobre implante · por paciente</p>
    <table class="preco">
      <tr><td>Implante unitário</td><td class="v"><small>R$</small>190<sup>,00</sup></td></tr>
      <tr><td>Múltiplos implantes (2 a 4)</td><td class="v"><small>R$</small>220<sup>,00</sup></td></tr>
      <tr><td>Protocolo total sobre implantes</td><td class="v sob">sob avaliação</td></tr>
      <tr><td>Scan body · por implante</td><td class="v"><small>R$</small>25<sup>,00</sup></td></tr>
      <tr><td>TiBase · por implante (opcional)</td><td class="v"><small>R$</small>80<sup>,00</sup></td></tr>
    </table>
    <div class="vol"><div><b>2 a 4</b><span>pacientes na mesma visita</span><em><small>R$</small>170<sup>,00</sup></em></div><div><b>5+</b><span>pacientes na mesma visita</span><em><small>R$</small>160<sup>,00</sup></em></div></div>
    <p class="mini">Valor por escaneamento convencional. Com 1 paciente vale o preço da tabela.</p>
    <h4 class="h4">Direto ao laboratório</h4>
    <p class="txt">Arquivos <b>STL ou PLY</b> conferidos e enviados por link seguro para você ou direto ao laboratório indicado, prontos para o desenho no software do laboratório.</p>
    <p class="nota">Valores sujeitos à confirmação da disponibilidade e da viabilidade técnica. Taxa de deslocamento conforme a região, informada no orçamento online.</p>
  </div>`;

  const contracapa = `<div class="in centro">
    <img class="cc-mono" src="${MONO}">
    <h2 class="cc-h">O fluxo digital<br>começa na<br><em>sua cadeira.</em></h2>
    <p class="cc-sub">Agende um escaneamento ou solicite o orçamento da sua clínica.</p>
    <a href="${SITE}/convite/"><img class="qr" src="${qr}"></a>
    <p class="cc-link">${SITE.replace("https://", "")}/convite</p>
    <div class="cc-lista">
      <p><span>WhatsApp</span>(21) 99211-4630</p>
      <p><span>E-mail</span>grscan@implantstore.com.br</p>
      <p><span>Site</span>grscan.implantstore.com.br</p>
    </div>
    <p class="cc-fim">GR Scan · CNPJ 69.304.216/0001-47 · Rio de Janeiro e Região Metropolitana<br>iTero${R}, iTero Lumina${TM} e Align${R} são marcas da Align Technology, Inc. Imagens meramente ilustrativas.</p>
  </div>`;

  const capa = `<div class="in">
    <div class="capa-topo"><img src="${LOGO}" class="capa-logo"><i></i><span>iTero${R} Lumina${TM}</span></div>
    <h1 class="capa-h">Odontologia digital,<br><b>onde você estiver.</b></h1>
    <p class="capa-sub">Escaneamento intraoral com tecnologia iTero${R} Lumina${TM}, realizado no seu consultório, sem precisar investir em um scanner.</p>
    <img class="capa-scan" src="${F("lumina-recorte.png")}">
    <img class="capa-arc" src="${F("scan-arcadas-frente.png")}">
  </div>`;

  // ---------- LADO DE DENTRO ----------
  const esq = `<div class="in">
    <div class="topo-p"><img src="${MONO}"><span>GR Scan</span><i>|</i><span class="it">iTero${R} Lumina${TM}</span></div>
    <h3 class="tt"><b>GR Scan e iTero${R} combinados</b> levam o fluxo digital completo até o seu consultório:</h3>
    <div class="tiles">
      ${[["scanner", "Sem investir em um scanner"], ["local", "Na sua cadeira, no horário agendado"], ["pessoa", "Operador capacitado"], ["validar", "Arquivos conferidos antes do envio"], ["lab", "Integração com o seu laboratório"]].map(([i, t]) => `<div>${I[i]}<span>${t}</span></div>`).join("")}
    </div>
    <h3 class="tt2">Aplicações clínicas</h3>
    <p class="txt">Do dente unitário à reabilitação sobre implantes, com as duas arcadas e o registro oclusal.</p>
    <div class="apps">
      ${[["coroa", "Coroas"], ["ponte", "Pontes"], ["implante", "Implantes e pilares"], ["faceta", "Facetas"], ["inlay", "Inlays e onlays"], ["orto", "Ortodontia e alinhadores"], ["placa", "Placas e contenções"], ["modelo", "Modelos digitais"]].map(([i, t], k) => `<div class="${k > 5 ? "esc" : ""}">${I[i]}<span>${t}</span></div>`).join("")}
    </div>
    <div class="caso"><img src="${F("scan-arcada-hero.png")}"><p><b>Casos digitalizados</b>Escaneamento real realizado com iTero${R}, aparado como modelo de laboratório. Imagem sem identificação do paciente.</p></div>
  </div>`;

  const centro = `<div class="in">
    <div class="topo-p"><img src="${MONO}"><span>GR Scan</span><i>|</i><span class="it">iTero${R} Lumina${TM}</span></div>
    <h3 class="tt2 roxo">Escolha a forma ideal para a sua clínica:</h3>
    ${[["Avulso sob demanda", "Escaneamento solicitado quando houver indicação clínica. Paga por escaneamento realizado.", "Clínicas que estão começando no fluxo digital ou têm casos pontuais."],
       ["Agenda programada", "Datas reservadas no mês para atender vários pacientes na mesma visita, com valor por volume.", "Clínicas com demanda regular de prótese e ortodontia."],
       ["Parceria recorrente", "Frequência, volume e condições definidos em conjunto com a clínica.", "Clínicas que querem o digital como rotina em todos os casos indicados."]]
      .map(([t, c, i]) => `<div class="combo"><div class="ch"><span>Modalidade</span><span>Indicação</span></div><div class="cb"><b>${t}</b><p>${c}</p><p class="ind">${i}</p></div></div>`).join("")}
    <h3 class="tt2">Do agendamento ao arquivo</h3>
    <ol class="passos">
      ${[["Agendamento", "pelo WhatsApp ou pelo orçamento online."], ["Deslocamento", "da equipe GR Scan até o consultório."], ["Escaneamento", "das arcadas e do registro oclusal."], ["Validação", "dos registros antes de liberar os arquivos."], ["Entrega", "em STL ou PLY para você ou para o laboratório."], ["Continuidade", "do tratamento com o profissional responsável."]].map(([t, d], k) => `<li><span>${k + 1}</span><p><b>${t}</b> ${d}</p></li>`).join("")}
    </ol>
    <div class="caso caso2"><img src="${F("scan-arcadas-lateral.png")}"><p><b>Registro oclusal digital</b>Arcadas superior e inferior escaneadas em oclusão, prontas para o laboratório articular o caso.</p></div>
  </div>`;

  const dir = `<div class="in">
    <div class="topo-p"><img src="${MONO}"><span>GR Scan</span><i>|</i><span class="it">iTero${R} Lumina${TM}</span></div>
    <h3 class="tt2 roxo">Escaneamento sobre implantes: compatível com os principais sistemas</h3>
    <p class="txt">Trabalhamos com o scan body <b>original da marca do implante</b> ou com componentes compatíveis Singular Implants e RP Componentes, sempre do mesmo fabricante da TiBase que o laboratório vai usar.</p>
    <div class="fams">
      <div><b>Cone Morse</b><span>Neodent GM e CM · Singular · SIN · Straumann BL, BLX e TL · Nobel CC · Conexão · Implacil · Systhex · Derig · Astra · MIS · Signo Vinces e outros</span></div>
      <div><b>Hexágono externo</b><span>Plataformas 3.3/3.5, 4.1 e 5.0 · Neodent · SIN · Singular · Conexão · Systhex · Implacil · 3i · Nobel Brånemark e outros</span></div>
      <div><b>Hexágono interno</b><span>SIN · Conexão · Neodent · Implacil · 3i Certain · Nobel Replace · MIS · Dentoflex · Pross e outros</span></div>
      <div><b>Sobre pilares</b><span>Mini pilar cônico e multi-unit (protocolos), pilar universal e outros</span></div>
    </div>
    <p class="mini">Ao agendar, informe marca, linha e plataforma de cada implante e o laboratório do caso. Guia completo de compatibilidade disponível com a GR Scan.</p>
    <h3 class="tt2">A tecnologia: iTero${R} Lumina${TM}</h3>
    <div class="lum"><img src="${F("lumina-recorte.png")}">
      <div class="nums"><div><b>3×</b><span>campo de captura maior<sup>1</sup></span></div><div><b>50%</b><span>ponteira menor<sup>1</sup></span></div><div><b>2×</b><span>escaneamentos mais rápidos<sup>1</sup></span></div></div></div>
    <p class="nota"><sup>1</sup> Dados do fabricante em comparação com o iTero Element 5D (dados internos da Align Technology). Fontes: itero.com e aligntech.com.</p>
  </div>`;

  // posições (com sangria): fora = aba | contracapa | capa ; dentro = esq | centro | dir(verso da aba)
  const fora = `<section class="folha">
    <div class="pn clara" style="left:0;width:${B + A}mm">${aba}</div>
    <div class="pn escura" style="left:${B + A}mm;width:${P}mm">${contracapa}</div>
    <div class="pn escura capa" style="left:${B + A + P}mm;width:${P + B}mm">${capa}</div></section>`;
  const dentro = `<section class="folha">
    <div class="pn clara" style="left:0;width:${B + P}mm">${esq}</div>
    <div class="pn clara" style="left:${B + P}mm;width:${P}mm">${centro}</div>
    <div class="pn clara aba-v" style="left:${B + 2 * P}mm;width:${A + B}mm">${dir}</div></section>`;
  return [fora, dentro];
}

const CSS = (previa) => `
@page{size:${W}mm ${HT}mm;margin:0}*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Montserrat,sans-serif;font-weight:400;color:#1d1a16;-webkit-print-color-adjust:exact;print-color-adjust:exact}
a{color:inherit;text-decoration:none}sup.r{font-size:.5em;line-height:0;vertical-align:.75em;margin-left:.03em}
.folha{position:relative;width:${W}mm;height:${HT}mm;overflow:hidden;page-break-after:always}
.pn{position:absolute;top:0;height:${HT}mm}
.clara{background:#f7f4ee}.escura{background:radial-gradient(ellipse 80% 50% at 50% 40%,#1c1810,#0b0a08 70%);color:#f3ede3}
.in{position:absolute;top:${B + 12}mm;bottom:${B + 12}mm;left:14mm;right:14mm}
.pn:first-child .in{left:${B + 14}mm}.pn:last-child .in{right:${B + 14}mm}
.pn::after{content:"";position:absolute;left:0;right:0;bottom:0;height:${B + 6}mm;background:#0b0a08}
.escura::after{background:linear-gradient(90deg,#8a6a2b,#d6a548,#8a6a2b)}
.pn.escura::after{height:${B + 2}mm}
/* cabeçalho dos painéis claros */
.topo-p{display:flex;align-items:center;gap:2.2mm;font-size:9pt;font-weight:600;color:#1d1a16;margin-bottom:8mm}
.topo-p img{width:6mm}.topo-p i{font-style:normal;color:#b89652;font-weight:300;font-size:13pt;margin:0 1mm}.topo-p .it{font-weight:500;color:#6f675b}
.tt{font-size:14pt;font-weight:300;line-height:1.3;margin-bottom:4mm}.tt b{font-weight:600}
.tt2{font-size:12.5pt;font-weight:600;line-height:1.3;margin:6mm 0 2.5mm}.roxo{color:#8a6a2b}
.txt{font-size:9.2pt;line-height:1.55;color:#3f3a33;margin-bottom:3mm}.txt b{font-weight:600}
.mini{font-size:7.4pt;color:#6f675b;line-height:1.45;margin:2mm 0 3mm}
.nota{font-size:6.6pt;color:#857d70;line-height:1.45;position:absolute;bottom:0;left:0;right:0}
/* tabela de preços (aba) */
table.preco{width:100%;border-collapse:collapse;margin-bottom:2mm}
.preco td{font-size:8.4pt;padding:1.9mm 0;border-bottom:1px solid #e3dccd}
.preco td.v{text-align:right;font-size:11pt;font-weight:500;color:#8a6a2b;white-space:nowrap}
.preco td.v small{font-size:6.4pt;margin-right:1mm;color:#b89652}.preco td.v sup{font-size:6.4pt}.preco td.sob{font-size:8pt;font-style:italic}
.sub{font-size:8pt;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:#8a6a2b;margin:5mm 0 1mm}
.vol{display:grid;grid-template-columns:1fr 1fr;gap:3mm;margin-top:4mm}
.vol div{background:#0b0a08;color:#f3ede3;border-radius:1mm 6mm 1mm 6mm;padding:3.5mm 4mm;display:grid;grid-template-columns:auto 1fr;column-gap:2.5mm;align-items:center}
.vol b{font-size:17pt;font-weight:200;color:#f0d494}.vol span{font-size:6.8pt;color:#a59b8c;line-height:1.3}.vol em{grid-column:1/-1;font-style:normal;font-size:13pt;color:#f0d494;margin-top:1.5mm}
.vol em small{font-size:6.4pt;margin-right:1mm}.vol em sup{font-size:6.4pt}
.h4{font-size:11pt;font-weight:600;margin:5mm 0 1.5mm}
/* contracapa */
.centro{text-align:center;display:flex;flex-direction:column;align-items:center}
.cc-mono{width:14mm;margin:14mm 0 16mm}.cc-h{font-weight:200;font-size:27pt;line-height:1.12}.cc-h em{font-style:normal;color:#f0d494;font-weight:300}
.cc-sub{font-size:9.5pt;color:#a59b8c;margin:7mm 0 10mm;max-width:130mm;line-height:1.5}
.qr{width:44mm;height:44mm;border-radius:2mm}.cc-link{font-size:8.5pt;color:#d6a548;letter-spacing:.5px;margin:3mm 0 10mm}
.cc-lista{border-top:1px solid rgba(214,165,72,.35);padding-top:6mm;text-align:left;display:flex;flex-direction:column;gap:2.6mm}
.cc-lista p{font-size:10pt}.cc-lista span{display:inline-block;width:26mm;font-size:7pt;letter-spacing:2.5px;text-transform:uppercase;color:#d6a548;font-weight:600}
.cc-fim{position:absolute;bottom:0;font-size:6.4pt;color:#6f675b;line-height:1.6}
/* capa */
.capa-topo{display:flex;align-items:center;gap:5mm}.capa-logo{width:40mm}.capa-topo i{width:1px;height:16mm;background:rgba(214,165,72,.5)}
.capa-topo span{font-size:14pt;font-weight:500;color:#f3ede3;letter-spacing:.3px}
.capa-h{font-weight:200;font-size:30pt;line-height:1.12;margin-top:26mm}.capa-h b{font-weight:500;color:#f0d494}
.capa-sub{font-size:10pt;color:#a59b8c;line-height:1.55;max-width:120mm;margin-top:6mm}
.capa-scan{position:absolute;right:-${B + 14}mm;bottom:78mm;width:165mm;filter:drop-shadow(0 12mm 14mm rgba(0,0,0,.65))}
.capa-arc{position:absolute;left:-4mm;bottom:8mm;width:112mm;filter:drop-shadow(0 6mm 8mm rgba(0,0,0,.6))}
/* painel interno esquerdo */
.tiles{display:grid;grid-template-columns:repeat(5,1fr);gap:2mm}
.tiles div{background:#0b0a08;color:#f3ede3;border-radius:1mm 5mm 1mm 5mm;padding:3.5mm 2mm;display:flex;flex-direction:column;align-items:center;gap:2mm;text-align:center;min-height:30mm}
.tiles svg{width:10mm;height:10mm;color:#d6a548}.tiles span{font-size:7.2pt;line-height:1.3;font-weight:500}
.apps{display:grid;grid-template-columns:repeat(4,1fr);gap:2mm;margin-top:2mm}
.apps div{background:#e9dfc9;border-radius:1mm;padding:4mm 1.5mm;display:flex;flex-direction:column;align-items:center;gap:1.5mm;text-align:center}
.apps div.esc{background:#0b0a08;color:#f3ede3}.apps svg{width:9mm;height:9mm;color:#8a6a2b}.apps .esc svg{color:#d6a548}
.apps span{font-size:7.6pt;font-weight:600;line-height:1.25}
.caso{display:grid;grid-template-columns:72mm 1fr;gap:5mm;align-items:center;margin-top:7mm;background:#0b0a08;color:#f3ede3;border-radius:1mm 8mm 1mm 8mm;padding:5mm}
.caso img{width:100%}.caso2{grid-template-columns:1fr;margin-top:8mm}.caso2 img{max-height:42mm;object-fit:contain}.caso p{font-size:7.6pt;line-height:1.5;color:#a59b8c}.caso b{display:block;font-size:11pt;font-weight:500;color:#f0d494;margin-bottom:1.5mm}
/* painel central */
.combo{margin-bottom:5mm;border-radius:1mm;overflow:hidden;border:1px solid #e3dccd;background:#fff}
.ch{display:grid;grid-template-columns:1.5fr 1fr;background:#0b0a08;color:#f0d494;font-size:7.4pt;font-weight:600;letter-spacing:1px;text-transform:uppercase;padding:1.8mm 3mm}
.cb{display:grid;grid-template-columns:1.5fr 1fr;grid-template-rows:auto auto;column-gap:3mm;padding:3mm}
.cb b{grid-column:1;font-size:11.5pt;font-weight:600;margin-bottom:1.5mm}.cb p{grid-column:1;font-size:8.6pt;line-height:1.45;color:#3f3a33}
.cb p.ind{grid-column:2;grid-row:1/3;font-size:8.2pt;color:#6f675b;border-left:1px solid #e3dccd;padding-left:3mm}
.passos{list-style:none;display:grid;grid-template-columns:1fr 1fr;gap:4.5mm 5mm}
.passos li{display:flex;gap:2.5mm;align-items:flex-start}.passos span{flex:0 0 7mm;height:7mm;border-radius:50%;background:#0b0a08;color:#f0d494;font-size:8.5pt;font-weight:600;display:flex;align-items:center;justify-content:center}
.passos p{font-size:8.6pt;line-height:1.4;color:#3f3a33}.passos b{font-weight:600;color:#1d1a16}
/* painel direito */
.fams{display:flex;flex-direction:column;gap:3mm;margin:4mm 0}
.fams div{border-left:2.5px solid #d6a548;background:#fff;padding:3.4mm 3.5mm}.fams b{display:block;font-size:10pt;font-weight:600;margin-bottom:1mm}.fams span{font-size:8.2pt;color:#4b453d;line-height:1.4}
.lum{background:#0b0a08;border-radius:1mm 8mm 1mm 8mm;padding:4mm;overflow:hidden}
.lum img{width:100%;height:58mm;object-fit:contain;object-position:right center;margin-bottom:3mm}
.nums{display:grid;grid-template-columns:repeat(3,1fr);gap:2mm}.nums div{border:1px solid rgba(214,165,72,.4);border-radius:1mm 4mm 1mm 4mm;padding:2.5mm}
.nums b{display:block;font-size:17pt;font-weight:200;color:#f0d494}.nums span{font-size:6.6pt;color:#a59b8c;line-height:1.3}
${previa ? `.folha{margin:0}.pn{outline:0}
.dobra{position:absolute;top:0;bottom:0;border-left:0.35mm dashed rgba(200,40,40,.55);z-index:9}
.corte{position:absolute;inset:${B}mm;border:0.3mm solid rgba(40,120,200,.6);z-index:9;pointer-events:none}
.rot{position:absolute;top:${B + 2}mm;z-index:10;font:600 7pt Montserrat;color:#c83030;background:rgba(255,255,255,.85);padding:.6mm 1.5mm;border-radius:1mm}` : ""}
`;

(async () => {
  fs.mkdirSync(SAIDA, { recursive: true });
  const qr = await QR.toDataURL(SITE + "/convite/", { margin: 1, width: 600, color: { dark: "#0a0907", light: "#f3ede3" } });
  const [fora, dentro] = paginas(qr);
  const b = await chromium.launch();
  for (const previa of [false, true]) {
    let corpo = fora + dentro;
    if (previa) {
      const marcas = (xs, rot) => `<div class="corte"></div>${xs.map((x) => `<div class="dobra" style="left:${x}mm"></div>`).join("")}${rot.map(([x, t]) => `<div class="rot" style="left:${x}mm">${t}</div>`).join("")}`;
      corpo = fora.replace("</section>", marcas([B + A, B + A + P], [[B + 3, "ABA · dobra para dentro"], [B + A + 3, "CONTRACAPA"], [B + A + P + 3, "CAPA"]]) + "</section>")
            + dentro.replace("</section>", marcas([B + P, B + 2 * P], [[B + 3, "DENTRO · ESQUERDA"], [B + P + 3, "DENTRO · CENTRO"], [B + 2 * P + 3, "DENTRO · VERSO DA ABA"]]) + "</section>");
    }
    const html = `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@200;300;400;500;600;700&display=swap" rel="stylesheet"><style>${CSS(previa)}</style></head><body>${corpo}</body></html>`;
    const p = await b.newPage();
    await p.setContent(html, { waitUntil: "networkidle" }); await p.evaluate(() => document.fonts.ready);
    // nada pode passar do painel (checagem de transbordo)
    const ruins = await p.evaluate(() => [...document.querySelectorAll(".in")].map((el, i) => { const r = el.getBoundingClientRect(); const fundo = Math.max(...[...el.querySelectorAll("*")].filter((c) => !c.classList.contains("capa-scan")).map((c) => c.getBoundingClientRect().bottom)); return { painel: i + 1, folga: Math.round(r.bottom - fundo) }; }).filter((x) => x.folga < 0));
    const nome = previa ? "GR-Scan-Pasta-Previa.pdf" : "GR-Scan-Pasta-Impressao.pdf";
    await p.pdf({ path: path.join(SAIDA, nome), width: `${W}mm`, height: `${HT}mm`, printBackground: true });
    console.log(nome, ruins.length ? "AVISO transbordo " + JSON.stringify(ruins) : "layout ok");
    await p.close();
  }
  await b.close();
})();
