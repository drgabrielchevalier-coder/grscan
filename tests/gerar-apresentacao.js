/* Gera a apresentação comercial da GR Scan para enviar às clínicas pelo WhatsApp
   (12 páginas verticais 1080×1920, leve para celular) e a versão de 1 página.
   Imagens: escaneamentos reais renderizados e foto do iTero Lumina em entregas/imagens-portfolio (fora do Git).
   Uso: NODE_PATH=<node_modules com playwright e qrcode> node tests/gerar-apresentacao.js <pasta-de-saida> */
const { chromium } = require("playwright");
const QR = require("qrcode");
const fs = require("fs"), path = require("path");

const RAIZ = path.join(__dirname, "..");
const SAIDA = path.resolve(process.argv[2] || path.join(RAIZ, "entregas"));
const FOTOS = path.join(RAIZ, "entregas/imagens-portfolio");
const SITE = "https://grscan.implantstore.com.br";
const C = { whatsapp: "(21) 99211-4630", wa: "https://wa.me/5521992114630", email: "grscan@implantstore.com.br", site: "grscan.implantstore.com.br", cnpj: "69.304.216/0001-47" };
const W = 1080, H = 1920;

const b64 = (f, tipo = "png") => `data:image/${tipo};base64,` + fs.readFileSync(f).toString("base64");
const LOGO = b64(path.join(RAIZ, "assets/logo-completa.png"));
const MONO = "data:image/svg+xml;base64," + fs.readFileSync(path.join(RAIZ, "assets/logo.svg")).toString("base64");
// LEVE=1: imagens reduzidas (entregas/imagens-portfolio/leve) para a versão de WhatsApp
const LEVE = !!process.env.LEVE;
const foto = (n) => {
  if (!LEVE) return b64(path.join(FOTOS, n));
  const jpg = path.join(FOTOS, "leve", n.replace(/\.png$/, ".jpg"));
  return fs.existsSync(jpg) ? b64(jpg, "jpeg") : b64(path.join(FOTOS, "leve", n));
};
const R = "<sup>®</sup>", TM = "<sup>™</sup>";
const ITERO = `iTero${R} Lumina${TM}`;

const ic = (d) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
const I = {
  moeda: ic('<circle cx="12" cy="12" r="9"/><path d="M15 9.5c-.6-1-1.7-1.5-3-1.5-1.7 0-3 .9-3 2.2 0 3 6 1.6 6 4.6 0 1.3-1.3 2.2-3 2.2-1.4 0-2.6-.6-3.1-1.6M12 6v2M12 16v2"/>'),
  chave: ic('<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18v3h3l6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.1-.4-.4-2.1z"/>'),
  aula: ic('<path d="M3 9l9-5 9 5-9 5z"/><path d="M7 11.2V16c0 1.3 2.2 3 5 3s5-1.7 5-3v-4.8"/>'),
  pausa: ic('<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>'),
  papel: ic('<path d="M7 3h7l4 4v14H7z"/><path d="M14 3v4h4M10 12h5M10 16h5"/>'),
  local: ic('<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>'),
  scan: ic('<path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M4 12h16"/>'),
  pessoa: ic('<circle cx="12" cy="8" r="3.5"/><path d="M5 20c1-3.8 3.7-5.5 7-5.5s6 1.7 7 5.5"/>'),
  envio: ic('<path d="M4 12l16-8-6 16-2.5-6.5z"/><path d="M11.5 13.5L20 4"/>'),
  check: ic('<path d="M5 12.5l4.5 4.5L19 7"/>'),
  agenda: ic('<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>'),
  carro: ic('<path d="M5 16V11l2-5h10l2 5v5"/><path d="M3 16h18v2H3z"/><circle cx="7.5" cy="18.5" r="1.5"/><circle cx="16.5" cy="18.5" r="1.5"/>'),
  validar: ic('<path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6z"/><path d="M9 12l2 2 4-4"/>'),
  arquivo: ic('<path d="M7 3h7l4 4v14H7z"/><path d="M14 3v4h4M9.5 14.5l2 2 3.5-4"/>'),
  dente: ic('<path d="M7.5 3.5c-2.5 0-4 2-4 4.5 0 3 1.4 4.6 2 7 .6 2.5.9 5.5 2.6 5.5 1.6 0 1.5-4.5 3.9-4.5s2.3 4.5 3.9 4.5c1.7 0 2-3 2.6-5.5.6-2.4 2-4 2-7 0-2.5-1.5-4.5-4-4.5-1.8 0-2.7 1-4.5 1s-2.7-1-4.5-1z"/>'),
  grafico: ic('<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>'),
  lab: ic('<path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 1.7 3h10.6a2 2 0 0 0 1.7-3l-5-9V3"/><path d="M7.5 15h9"/>'),
  estrela: ic('<path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8L3.5 9.7l5.9-.9z"/>'),
  camera: ic('<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>'),
};

const cab = (n, rot) => `<header class="cab"><img src="${MONO}" alt=""><span class="cab-marca">GR Scan</span><span class="cab-rot">${rot}</span><span class="cab-n">${String(n).padStart(2, "0")}</span></header>`;
const rod = `<footer class="rod"><span>GR Scan · CNPJ ${C.cnpj}</span><a href="${C.wa}">WhatsApp ${C.whatsapp}</a></footer>`;

function paginas(qr) {
  return [
  // 1 · Capa
  `<section class="pg escura capa">
    <img class="capa-logo" src="${LOGO}" alt="GR Scan">
    <img class="capa-foto" src="${foto("lumina-mao.png")}" alt="Scanner intraoral iTero Lumina">
    <div class="capa-texto">
      <p class="rotulo claro">Proposta de parceria comercial</p>
      <h1>Odontologia digital, onde você estiver.</h1>
      <p class="capa-sub">Escaneamento intraoral com tecnologia ${ITERO}, realizado no seu consultório.</p>
    </div>
    <div class="capa-base"><span>Rio de Janeiro e Região Metropolitana</span><span>${C.site}</span></div>
  </section>`,

  // 2 · Quem somos
  `<section class="pg">${cab(2, "Quem somos")}
    <h2>Digitalização odontológica sob demanda.</h2>
    <p class="lead">A GR Scan leva o escaneamento intraoral até a sua clínica. Vamos ao consultório com o scanner ${ITERO} e um operador capacitado, realizamos a captura na sua cadeira e entregamos os arquivos digitais para você ou para o laboratório indicado.</p>
    <img class="img-meio" src="${foto("scan-arcadas-frente.png")}" alt="Escaneamento real de arcadas completas">
    <div class="pilares">
      <div>${I.scan}<b>Tecnologia</b><span>Scanner de última geração, sem compra de equipamento.</span></div>
      <div>${I.pessoa}<b>Operação</b><span>Operador capacitado conduz cada captura.</span></div>
      <div>${I.arquivo}<b>Integração</b><span>Arquivos prontos para o seu fluxo e o do laboratório.</span></div>
    </div>
    <p class="destaque">Nosso propósito: tornar o fluxo digital acessível a qualquer clínica, sem imobilizar capital em equipamento.</p>
    ${rod}</section>`,

  // 3 · O desafio
  `<section class="pg">${cab(3, "O desafio das clínicas")}
    <h2>O fluxo digital ainda tem barreiras.</h2>
    <p class="lead">Para muitas clínicas, digitalizar o atendimento esbarra em custos e na rotina — não na vontade de evoluir.</p>
    <div class="lista-icones">
      <div>${I.moeda}<div><b>Investimento inicial</b><span>Aquisição de scanner, computador e software.</span></div></div>
      <div>${I.chave}<div><b>Custos de manutenção</b><span>Planos de serviço, atualizações e reposição de ponteiras.</span></div></div>
      <div>${I.aula}<div><b>Treinamento da equipe</b><span>Tempo de aprendizado até a captura ficar consistente.</span></div></div>
      <div>${I.pausa}<div><b>Ociosidade tecnológica</b><span>Equipamento parado nos dias sem casos indicados.</span></div></div>
      <div>${I.papel}<div><b>Processos analógicos</b><span>Moldeira, gesso e transporte físico até o laboratório.</span></div></div>
    </div>
    ${rod}</section>`,

  // 4 · Nossa solução
  `<section class="pg">${cab(4, "Nossa solução")}
    <h2>O scanner e o operador vão até você.</h2>
    <p class="lead">Escaneamento intraoral itinerante, feito dentro da própria clínica contratante, no horário agendado.</p>
    <img class="img-meio grande" src="${foto("scan-arcada-inferior-oclusal.png")}" alt="Escaneamento real da arcada inferior">
    <div class="lista-check">
      <p>${I.check}<span><b>No seu consultório</b> — o paciente não precisa se deslocar.</span></p>
      <p>${I.check}<span><b>Equipamento de alta tecnologia</b> — ${ITERO}, da Align Technology.</span></p>
      <p>${I.check}<span><b>Operador capacitado</b> — captura conduzida do início ao fim.</span></p>
      <p>${I.check}<span><b>Arquivos validados</b> — conferidos antes do envio.</span></p>
    </div>
    ${rod}</section>`,

  // 5 · Nossa tecnologia
  `<section class="pg">${cab(5, "Nossa tecnologia")}
    <h2>${ITERO}</h2>
    <p class="lead">O scanner intraoral mais recente da Align Technology, com a nova tecnologia iTero Multi-Direct Capture${TM}.</p>
    <img class="img-tec" src="${foto("lumina-mao.png")}" alt="Scanner iTero Lumina">
    <div class="numeros">
      <div><b>3×</b><span>campo de captura maior<sup>1</sup></span></div>
      <div><b>50%</b><span>ponteira menor<sup>1</sup></span></div>
      <div><b>2×</b><span>escaneamentos mais rápidos<sup>1</sup></span></div>
    </div>
    <div class="lista-check compacta">
      <p>${I.check}<span>Captura de coroas unitárias a preparos de arcada completa em uma única passada.<sup>2</sup></span></p>
      <p>${I.check}<span>Imagens fotorrealistas que facilitam a explicação do tratamento ao paciente.<sup>2</sup></span></p>
      <p>${I.check}<span>Ponteira menor e mais leve, pensada para o conforto do paciente.<sup>2</sup></span></p>
    </div>
    <p class="fonte"><sup>1</sup> Dados do fabricante em comparação com o iTero Element 5D (dados internos da Align Technology). <sup>2</sup> Conforme descrição oficial do fabricante. Fontes: itero.com e aligntech.com, consultadas em dezembro de 2026. iTero${R}, iTero Lumina${TM}, Multi-Direct Capture${TM} e Align${R} são marcas da Align Technology, Inc.</p>
    ${rod}</section>`,

  // 6 · Portfólio de serviços
  `<section class="pg">${cab(6, "Portfólio de serviços")}
    <h2>Aplicações clínicas.</h2>
    <p class="lead">Cada escaneamento inclui as duas arcadas e o registro oclusal, quando clinicamente viáveis.</p>
    <p class="subtitulo">${I.check} Disponíveis</p>
    <div class="grade-servicos">
      ${["Arcadas completas", "Coroas unitárias", "Inlays, onlays e facetas", "Prótese fixa", "Próteses sobre implantes", "Escaneamento com scanbody", "Ortodontia digital", "Alinhadores transparentes", "Placas e contenções", "Modelos digitais", "Molde ou modelo de gesso", "Integração com laboratórios"].map((s) => `<span>${s}</span>`).join("")}
    </div>
    <p class="subtitulo sob">${I.agenda} Sob consulta</p>
    <div class="grade-servicos sob">
      <span>Planejamento de reabilitações orais</span><span>Protocolos sobre implantes</span><span>Documentação digital</span>
    </div>
    <p class="nota">Arquivos entregues em STL ou PLY por link seguro, para você ou direto ao laboratório indicado.</p>
    ${rod}</section>`,

  // 7 · Portfólio clínico
  `<section class="pg">${cab(7, "Portfólio clínico")}
    <h2>Casos digitalizados.</h2>
    <p class="lead">Escaneamentos reais realizados com iTero${R}. Imagens sem identificação de pacientes.</p>
    <div class="galeria">
      <figure class="g-grande"><img src="${foto("scan-arcada-hero.png")}" alt=""><figcaption>Arcada digital · modelo para planejamento</figcaption></figure>
      <figure><img src="${foto("scan-arcadas-lateral.png")}" alt=""><figcaption>Arcadas em oclusão · vista lateral</figcaption></figure>
      <figure><img src="${foto("scan-arcada-inferior-oclusal.png")}" alt=""><figcaption>Arcada inferior · vista oclusal</figcaption></figure>
    </div>
    <div class="reservas">
      ${[["camera", "Fotografias clínicas"], ["dente", "Preparos protéticos"], ["scan", "Sobre implantes"], ["arquivo", "Registros oclusais"]].map(([i, t]) => `<div>${I[i]}<span>${t}</span><small>em breve</small></div>`).join("")}
    </div>
    <p class="nota">Novos casos são publicados somente com autorização dos pacientes (LGPD).</p>
    ${rod}</section>`,

  // 8 · Como funciona
  `<section class="pg">${cab(8, "Como funciona")}
    <h2>Do agendamento ao arquivo.</h2>
    <ol class="fluxo">
      ${[["agenda", "Agendamento", "A clínica escolhe data e horário pelo WhatsApp ou pelo orçamento online."],
         ["carro", "Deslocamento", "A equipe GR Scan vai até o consultório com o equipamento."],
         ["scan", "Escaneamento", "Captura intraoral das arcadas e do registro oclusal, na sua cadeira."],
         ["validar", "Validação", "Conferência dos registros digitais antes de liberar os arquivos."],
         ["envio", "Entrega dos arquivos", "STL ou PLY por link seguro, para você ou para o laboratório."],
         ["dente", "Continuidade", "O tratamento segue com o profissional responsável."]]
        .map(([i, t, d], k) => `<li><span class="fl-n">${k + 1}</span><span class="fl-i">${I[i]}</span><div><b>${t}</b><p>${d}</p></div></li>`).join("")}
    </ol>
    ${rod}</section>`,

  // 9 · Benefícios
  `<section class="pg">${cab(9, "Benefícios para a clínica")}
    <h2>Tecnologia sem imobilizar capital.</h2>
    <div class="beneficios">
      ${[["moeda", "Sem investimento inicial", "Acesso ao escaneamento intraoral sem comprar o scanner."],
         ["grafico", "Menos custos fixos", "Você paga pelo escaneamento realizado, não pelo equipamento parado."],
         ["agenda", "Atendimento sob demanda", "Agende quando houver indicação clínica."],
         ["estrela", "Portfólio ampliado", "Ofereça tratamentos que dependem do fluxo digital."],
         ["lab", "Integração com o laboratório", "Arquivos digitais seguem direto para o laboratório."],
         ["pessoa", "Experiência do paciente", "Captura no próprio consultório, sem massa de moldagem."],
         ["scan", "Posicionamento moderno", "Sua clínica associada à odontologia digital."]]
        .map(([i, t, d]) => `<div>${I[i]}<div><b>${t}</b><span>${d}</span></div></div>`).join("")}
    </div>
    ${rod}</section>`,

  // 10 · Modalidades
  `<section class="pg">${cab(10, "Modalidades de parceria")}
    <h2>Três formas de trabalhar juntos.</h2>
    <div class="modalidades">
      <article><span class="mod-n">01</span><h3>Avulso sob demanda</h3><p>Para casos pontuais. A clínica solicita quando houver indicação e paga por escaneamento realizado.</p><ul><li>Sem compromisso de volume</li><li>Agendamento conforme disponibilidade</li></ul></article>
      <article><span class="mod-n">02</span><h3>Agenda programada</h3><p>Datas reservadas no mês para atender vários pacientes na mesma visita.</p><ul><li>Previsibilidade para a equipe</li><li>Condições por volume</li></ul></article>
      <article class="mod-destaque"><span class="mod-n">03</span><h3>Parceria recorrente personalizada</h3><p>Frequência, volume e condições comerciais definidos em conjunto com a clínica.</p><ul><li>Planejamento sob medida</li><li>Acompanhamento próximo</li></ul></article>
    </div>
    ${rod}</section>`,

  // 11 · Proposta
  `<section class="pg">${cab(11, "Proposta comercial")}
    <h2>Proposta para a sua clínica.</h2>
    <div class="proposta">
      ${[["Clínica", ""], ["Valor por escaneamento", "Conforme tabela GR Scan vigente"], ["Condições por volume", "Valor reduzido a partir de 2 pacientes na mesma visita"], ["Taxa de deslocamento", "Conforme a região, informada no orçamento"], ["Disponibilidade", ""], ["Condições de pagamento", ""], ["Validade da proposta", ""]]
        .map(([k, v]) => `<div><span>${k}</span><b>${v}</b></div>`).join("")}
    </div>
    <p class="nota">Consulte o orçamento detalhado da sua clínica em ${C.site}/convite</p>
    ${rod}</section>`,

  // 12 · Encerramento
  `<section class="pg escura fim">
    <img class="fim-logo" src="${LOGO}" alt="GR Scan">
    <h2>Sua clínica.<br>Nossa tecnologia.<br><em>Novas possibilidades.</em></h2>
    <p class="fim-sub">GR Scan — Soluções em Odontologia Digital</p>
    <a href="${SITE}/convite/"><img class="qr" src="${qr}" alt="QR Code do orçamento online"></a>
    <p class="qr-txt">Aponte a câmera para solicitar seu orçamento</p>
    <div class="contatos">
      <p><span>WhatsApp</span><a href="${C.wa}">${C.whatsapp}</a></p>
      <p><span>Site</span><a href="${SITE}/">${C.site}</a></p>
      <p><span>E-mail</span><a href="mailto:${C.email}">${C.email}</a></p>
      <p><span>CNPJ</span>${C.cnpj}</p>
    </div>
  </section>`];
}

function umaPagina(qr) {
  return `<section class="pg um">
    <div class="um-topo"><img src="${LOGO}" alt="GR Scan"></div>
    <div class="um-corpo">
      <p class="rotulo">Escaneamento intraoral itinerante</p>
      <h2>Odontologia digital, onde você estiver.</h2>
      <p class="lead">Levamos o scanner ${ITERO} e um operador capacitado até o seu consultório. Você atende; os arquivos digitais seguem para você ou para o laboratório.</p>
      <img class="um-foto" src="${foto("scan-arcadas-frente.png")}" alt="">
      <div class="lista-check compacta">
        <p>${I.check}<span><b>Sem comprar o scanner</b> — pague pelo escaneamento realizado.</span></p>
        <p>${I.check}<span><b>Na sua cadeira</b>, no horário agendado.</span></p>
        <p>${I.check}<span><b>Arquivos STL ou PLY</b> validados, direto ao laboratório.</span></p>
        <p>${I.check}<span><b>Coroas, prótese fixa, implantes, ortodontia, alinhadores</b> e mais.</span></p>
      </div>
      <div class="um-cta"><img class="qr" src="${qr}" alt=""><div><b>Solicite seu orçamento</b><a href="${C.wa}">WhatsApp ${C.whatsapp}</a><a href="${SITE}/convite/">${C.site}/convite</a></div></div>
    </div>
    <footer class="rod"><span>GR Scan · CNPJ ${C.cnpj}</span><span>iTero${R} e Align${R} são marcas da Align Technology, Inc.</span></footer>
  </section>`;
}

const CSS = `
@page { size: ${W}px ${H}px; margin: 0; }
* { box-sizing: border-box; margin: 0; padding: 0; }
:root { --off: #f6f5f2; --petroleo: #0e3a43; --petroleo-2: #0a2b32; --grafite: #2a2f33; --cinza: #69737a; --linha: #dfe3e4; --azul: #2b8fb6; --azul-claro: #e6f2f7; }
body { font-family: Inter, system-ui, sans-serif; color: var(--grafite); -webkit-print-color-adjust: exact; print-color-adjust: exact; }
a { color: inherit; text-decoration: none; }
sup { font-size: .5em; line-height: 0; vertical-align: .8em; }
svg { width: 40px; height: 40px; color: var(--azul); flex-shrink: 0; }
.pg { position: relative; width: ${W}px; height: ${H}px; overflow: hidden; page-break-after: always; background: var(--off); padding: 110px 96px 150px; }
.pg:last-child { page-break-after: auto; }
.cab { display: flex; align-items: center; gap: 14px; padding-bottom: 26px; border-bottom: 1px solid var(--linha); margin-bottom: 84px; font-size: 22px; }
.cab img { width: 38px; } .cab-marca { font-weight: 600; letter-spacing: .02em; }
.cab-rot { color: var(--cinza); margin-left: 10px; padding-left: 16px; border-left: 1px solid var(--linha); }
.cab-n { margin-left: auto; color: var(--azul); font-weight: 600; font-variant-numeric: tabular-nums; }
.rod { position: absolute; left: 96px; right: 96px; bottom: 70px; display: flex; justify-content: space-between; font-size: 19px; color: var(--cinza); border-top: 1px solid var(--linha); padding-top: 24px; }
.rotulo { font-size: 22px; font-weight: 600; letter-spacing: .22em; text-transform: uppercase; color: var(--azul); margin-bottom: 30px; }
.rotulo.claro { color: #8fd0e6; }
h1, h2 { font-family: Manrope, Inter, sans-serif; font-weight: 300; letter-spacing: -.02em; line-height: 1.08; color: var(--petroleo); }
h2 { font-size: 78px; margin-bottom: 34px; }
.lead { font-size: 31px; line-height: 1.55; color: #4c565c; margin-bottom: 56px; }
.destaque { font-size: 30px; line-height: 1.5; color: var(--petroleo); font-weight: 500; border-left: 4px solid var(--azul); padding-left: 28px; margin-top: 60px; }
.nota { font-size: 22px; color: var(--cinza); margin-top: 40px; line-height: 1.5; }
.img-meio { display: block; margin: 0 auto 56px; max-width: 760px; max-height: 420px; }
.img-meio.grande { max-width: 820px; max-height: 620px; }
.pilares { display: grid; grid-template-columns: repeat(3, 1fr); gap: 22px; }
.pilares div { background: #fff; border: 1px solid var(--linha); border-radius: 18px; padding: 30px 26px; display: flex; flex-direction: column; gap: 12px; }
.pilares b { font-size: 27px; font-weight: 600; color: var(--petroleo); } .pilares span { font-size: 22px; line-height: 1.45; color: var(--cinza); }
.lista-icones { display: flex; flex-direction: column; }
.lista-icones > div { display: flex; gap: 30px; align-items: flex-start; padding: 36px 0; border-top: 1px solid var(--linha); }
.lista-icones > div:last-child { border-bottom: 1px solid var(--linha); }
.lista-icones svg { width: 52px; height: 52px; padding: 12px; box-sizing: content-box; background: var(--azul-claro); border-radius: 16px; }
.lista-icones b { display: block; font-size: 32px; font-weight: 600; color: var(--petroleo); margin-bottom: 6px; }
.lista-icones span { font-size: 25px; color: var(--cinza); line-height: 1.45; }
.lista-check { display: flex; flex-direction: column; gap: 26px; }
.lista-check p { display: flex; gap: 20px; align-items: flex-start; font-size: 28px; line-height: 1.45; color: #4c565c; }
.lista-check b { color: var(--petroleo); font-weight: 600; }
.lista-check svg { width: 34px; height: 34px; margin-top: 4px; }
.lista-check.compacta p { font-size: 25px; } .lista-check.compacta { gap: 20px; }
.img-tec { display: block; width: 100%; height: 470px; object-fit: cover; object-position: 50% 42%; border-radius: 20px; margin: 0 0 40px; }
.numeros { display: grid; grid-template-columns: repeat(3, 1fr); background: #fff; border: 1px solid var(--linha); border-radius: 18px; margin-bottom: 46px; }
.numeros div { padding: 30px 26px; border-left: 1px solid var(--linha); display: flex; flex-direction: column; gap: 6px; }
.numeros div:first-child { border-left: 0; }
.numeros b { font-family: Manrope, sans-serif; font-size: 66px; font-weight: 300; color: var(--azul); line-height: 1; }
.numeros span { font-size: 22px; color: #4c565c; line-height: 1.35; }
.fonte { position: absolute; left: 96px; right: 96px; bottom: 140px; font-size: 16.5px; line-height: 1.55; color: #8a9296; }
.subtitulo { display: flex; align-items: center; gap: 12px; font-size: 23px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; color: var(--petroleo); margin-bottom: 22px; }
.subtitulo svg { width: 28px; height: 28px; } .subtitulo.sob { margin-top: 50px; color: var(--cinza); } .subtitulo.sob svg { color: var(--cinza); }
.grade-servicos { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.grade-servicos span { background: #fff; border: 1px solid var(--linha); border-left: 4px solid var(--azul); border-radius: 12px; padding: 22px 24px; font-size: 25px; font-weight: 500; color: var(--petroleo); }
.grade-servicos.sob span { border-left-color: #b8c0c4; color: #4c565c; background: transparent; }
.galeria { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin-bottom: 26px; }
.galeria figure { background: #fff; border: 1px solid var(--linha); border-radius: 18px; padding: 24px 22px 18px; display: flex; flex-direction: column; align-items: center; justify-content: space-between; gap: 14px; }
.galeria .g-grande { grid-column: 1 / -1; } .galeria img { max-width: 100%; max-height: 300px; } .galeria .g-grande img { max-height: 420px; }
.galeria figcaption { font-size: 21px; color: var(--cinza); align-self: flex-start; }
.reservas { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
.reservas div { border: 2px dashed #c9d1d4; border-radius: 16px; padding: 24px 14px; display: flex; flex-direction: column; align-items: center; gap: 10px; text-align: center; }
.reservas svg { color: #9aa6ab; width: 38px; height: 38px; } .reservas span { font-size: 20px; font-weight: 600; color: #4c565c; line-height: 1.3; }
.reservas small { font-size: 16px; color: #9aa6ab; letter-spacing: .14em; text-transform: uppercase; }
.fluxo { list-style: none; position: relative; margin-top: 30px; }
.fluxo:before { content: ""; position: absolute; left: 31px; top: 40px; bottom: 60px; width: 2px; background: linear-gradient(var(--azul), #b9dbe8); }
.fluxo li { position: relative; display: grid; grid-template-columns: 64px 70px 1fr; gap: 18px; align-items: start; padding-bottom: 58px; }
.fl-n { width: 64px; height: 64px; border-radius: 50%; background: var(--petroleo); color: #fff; font-size: 26px; font-weight: 600; display: flex; align-items: center; justify-content: center; position: relative; z-index: 1; }
.fl-i svg { width: 46px; height: 46px; margin-top: 8px; }
.fluxo b { display: block; font-size: 32px; font-weight: 600; color: var(--petroleo); margin: 4px 0 6px; }
.fluxo p { font-size: 25px; line-height: 1.45; color: var(--cinza); }
.beneficios { display: flex; flex-direction: column; gap: 18px; margin-top: 20px; }
.beneficios > div { display: flex; gap: 26px; align-items: center; background: #fff; border: 1px solid var(--linha); border-radius: 18px; padding: 28px 30px; }
.beneficios svg { width: 46px; height: 46px; } .beneficios b { display: block; font-size: 29px; font-weight: 600; color: var(--petroleo); margin-bottom: 4px; }
.beneficios span { font-size: 23px; color: var(--cinza); line-height: 1.4; }
.modalidades { display: flex; flex-direction: column; gap: 24px; margin-top: 20px; }
.modalidades article { background: #fff; border: 1px solid var(--linha); border-radius: 20px; padding: 40px 40px 36px; position: relative; }
.mod-n { font-size: 22px; font-weight: 600; color: var(--azul); letter-spacing: .1em; }
.modalidades h3 { font-family: Manrope, sans-serif; font-size: 42px; font-weight: 400; color: var(--petroleo); margin: 8px 0 14px; }
.modalidades p { font-size: 25px; line-height: 1.5; color: #4c565c; margin-bottom: 18px; }
.modalidades ul { list-style: none; display: flex; flex-wrap: wrap; gap: 10px; }
.modalidades li { font-size: 21px; padding: 8px 16px; border-radius: 30px; background: var(--azul-claro); color: #1f6f8f; font-weight: 500; }
.mod-destaque { background: var(--petroleo) !important; border-color: var(--petroleo) !important; }
.mod-destaque h3, .mod-destaque p { color: #fff !important; } .mod-destaque .mod-n { color: #8fd0e6; } .mod-destaque li { background: #ffffff1c; color: #dff3fa; }
.proposta { background: #fff; border: 1px solid var(--linha); border-radius: 20px; padding: 10px 40px; margin-top: 20px; }
.proposta div { display: flex; flex-direction: column; gap: 10px; padding: 30px 0; border-bottom: 1px solid var(--linha); }
.proposta div:last-child { border-bottom: 0; }
.proposta span { font-size: 21px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; color: var(--cinza); }
.proposta b { font-size: 28px; font-weight: 500; color: var(--petroleo); min-height: 42px; border-bottom: 2px dotted #c9d1d4; padding-bottom: 6px; }
.escura { background: radial-gradient(ellipse 80% 50% at 50% 35%, #145160 0%, var(--petroleo) 45%, var(--petroleo-2) 100%); color: #fff; }
.capa { padding: 0; }
.capa-logo { position: absolute; top: 150px; left: 50%; transform: translateX(-50%); width: 430px; }
.capa-foto { position: absolute; top: 560px; left: -40px; width: 1160px; }
.capa-foto { -webkit-mask-image: radial-gradient(ellipse 70% 65% at 55% 45%, #000 55%, transparent 100%); mask-image: radial-gradient(ellipse 70% 65% at 55% 45%, #000 55%, transparent 100%); }
.capa-texto { position: absolute; left: 96px; right: 96px; top: 1290px; }
.capa h1 { font-size: 96px; color: #fff; margin-bottom: 30px; }
.capa-sub { font-size: 30px; line-height: 1.5; color: #b9d3da; max-width: 820px; }
.capa-base { position: absolute; left: 96px; right: 96px; bottom: 90px; display: flex; justify-content: space-between; font-size: 21px; color: #9dbcc4; border-top: 1px solid #ffffff2a; padding-top: 26px; }
.fim { text-align: center; padding-top: 170px; }
.fim-logo { width: 340px; margin-bottom: 120px; }
.fim h2 { font-size: 86px; color: #fff; margin-bottom: 30px; } .fim h2 em { font-style: normal; color: #8fd0e6; }
.fim-sub { font-size: 27px; color: #b9d3da; margin-bottom: 90px; letter-spacing: .02em; }
.qr { width: 300px; height: 300px; border-radius: 16px; background: #fff; padding: 16px; }
.qr-txt { font-size: 21px; color: #9dbcc4; margin: 20px 0 80px; }
.contatos { display: inline-flex; flex-direction: column; gap: 22px; text-align: left; border-top: 1px solid #ffffff2a; padding-top: 50px; min-width: 700px; }
.contatos p { font-size: 29px; } .contatos span { display: inline-block; width: 200px; font-size: 19px; letter-spacing: .18em; text-transform: uppercase; color: #8fd0e6; font-weight: 600; }
.um { padding: 0; background: var(--off); }
.um-topo { background: var(--petroleo); height: 300px; display: flex; align-items: center; justify-content: center; } .um-topo img { width: 330px; }
.um-corpo { padding: 80px 96px 0; } .um h2 { font-size: 72px; }
.um-foto { display: block; max-width: 640px; max-height: 330px; margin: 0 auto 46px; }
.um-cta { display: flex; gap: 34px; align-items: center; margin-top: 56px; background: #fff; border: 1px solid var(--linha); border-radius: 20px; padding: 30px; }
.um-cta .qr { width: 210px; height: 210px; padding: 8px; border: 1px solid var(--linha); }
.um-cta b { display: block; font-size: 34px; font-weight: 600; color: var(--petroleo); margin-bottom: 14px; }
.um-cta a { display: block; font-size: 26px; color: #1f6f8f; margin-top: 8px; }
.um .rod { font-size: 17px; }
`;

const html = (corpo) => `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&family=Manrope:wght@300;400&display=swap" rel="stylesheet">
<style>${CSS}</style></head><body>${corpo}</body></html>`;

async function gerar(b, corpo, nome, pngs) {
  const p = await b.newPage({ viewport: { width: W, height: H } });
  await p.setContent(html(corpo), { waitUntil: "networkidle" });
  await p.evaluate(() => document.fonts.ready);
  const fontes = await p.evaluate(() => document.fonts.check('300 60px Manrope') && document.fonts.check('400 20px Inter'));
  // nada pode encostar no rodapé nem sair da página
  const ruins = await p.evaluate(() => [...document.querySelectorAll(".pg")].map((pg, i) => {
    const lim = (pg.querySelector(".fonte") || pg.querySelector(".rod"))?.getBoundingClientRect().top ?? pg.getBoundingClientRect().bottom;
    const filhos = [...pg.children].filter((c) => !c.matches(".rod, .fonte, .capa-foto, .capa-base"));
    const fundo = Math.max(...filhos.map((c) => c.getBoundingClientRect().bottom));
    return { pagina: i + 1, folga: Math.round(lim - fundo) };
  }).filter((x) => x.folga < 20));
  await p.pdf({ path: path.join(SAIDA, nome + ".pdf"), width: W + "px", height: H + "px", printBackground: true, preferCSSPageSize: true });
  if (pngs) {
    const n = await p.evaluate(() => document.querySelectorAll(".pg").length);
    await p.setViewportSize({ width: W, height: H * n });
    for (let i = 0; i < n; i++) await p.screenshot({ path: path.join(pngs, `${nome}-${String(i + 1).padStart(2, "0")}.png`), clip: { x: 0, y: i * H, width: W, height: H } });
  }
  await p.close();
  console.log(nome, fontes ? "fontes ok" : "AVISO fontes", ruins.length ? "AVISO layout " + JSON.stringify(ruins) : "layout ok");
}

(async () => {
  fs.mkdirSync(SAIDA, { recursive: true });
  const qrEscuro = await QR.toDataURL(SITE + "/convite/", { margin: 0, width: 600, color: { dark: "#0e3a43", light: "#ffffff" } });
  const pngs = process.env.PNGS || null;
  if (pngs) fs.mkdirSync(pngs, { recursive: true });
  const b = await chromium.launch();
  const suf = LEVE ? "-WhatsApp" : "";
  await gerar(b, paginas(qrEscuro).join(""), "GR-Scan-Apresentacao-Comercial" + suf, LEVE ? null : pngs);
  await gerar(b, umaPagina(qrEscuro), "GR-Scan-Resumo-1-pagina" + suf, LEVE ? null : pngs);
  await b.close();
})();
