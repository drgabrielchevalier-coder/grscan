/* Gera a apresentação comercial da GR Scan para enviar às clínicas pelo WhatsApp
   (12 páginas) e a versão de 1 página, no mesmo estilo do portfólio (tests/gerar-portfolio.js):
   preto e dourado, Montserrat fina, páginas no formato da tela do iPhone 17 Pro Max.
   Imagens: escaneamentos reais renderizados e foto do iTero Lumina em entregas/imagens-portfolio (fora do Git).
   Uso: NODE_PATH=<node_modules com playwright e qrcode> node tests/gerar-apresentacao.js <pasta-de-saida>
   LEVE=1 → imagens reduzidas (versão WhatsApp); PNGS=<pasta> → também salva cada página em PNG. */
const { chromium } = require("playwright");
const QR = require("qrcode");
const fs = require("fs"), path = require("path");

const RAIZ = path.join(__dirname, "..");
const SAIDA = path.resolve(process.argv[2] || path.join(RAIZ, "entregas"));
const FOTOS = path.join(RAIZ, "entregas/imagens-portfolio");
const SITE = "https://grscan.implantstore.com.br";
const C = { whatsapp: "(21) 99211-4630", wa: "https://wa.me/5521992114630", email: "grscan@implantstore.com.br", site: "grscan.implantstore.com.br", cnpj: "69.304.216/0001-47" };
const ANO = new Date().getFullYear();
// Mesma página do portfólio: proporção da tela do iPhone 17 Pro Max (1320×2868) na largura de 1080 px
const W = 1080, H = Math.round(W * 2868 / 1320);

const b64 = (f, tipo = "png") => `data:image/${tipo};base64,` + fs.readFileSync(f).toString("base64");
const LOGO = b64(path.join(RAIZ, "assets/logo-completa.png"));
const MONO = "data:image/svg+xml;base64," + fs.readFileSync(path.join(RAIZ, "assets/logo.svg")).toString("base64");
const LEVE = !!process.env.LEVE;
const foto = (n) => {
  if (!LEVE) return b64(path.join(FOTOS, n));
  const jpg = path.join(FOTOS, "leve", n.replace(/\.png$/, ".jpg"));
  return fs.existsSync(jpg) ? b64(jpg, "jpeg") : b64(path.join(FOTOS, "leve", n));
};
const R = '<sup class="reg">®</sup>', TM = '<sup class="reg">™</sup>';
const ITERO = `iTero${R} Lumina${TM}`;

const cab = (n) => `<header class="cab"><img src="${MONO}" alt=""><span>GR Scan</span><span class="num">${String(n).padStart(2, "0")}</span></header>`;
const rod = `<footer class="rod"><span>Apresentação ${ANO} · CNPJ ${C.cnpj}</span><a href="${C.wa}">WhatsApp ${C.whatsapp}</a></footer>`;
const rotulo = (t) => `<p class="rotulo">${t}</p>`;
// Lista numerada no padrão do portfólio (01, 02…)
const numerada = (itens, cls = "") => `<div class="numerada ${cls}">${itens.map(([t, d], i) => `<div><span class="b__n">${String(i + 1).padStart(2, "0")}</span><h3>${t}</h3><p>${d}</p></div>`).join("")}</div>`;
const checks = (itens) => `<div class="checks">${itens.map((t) => `<p><i>—</i><span>${t}</span></p>`).join("")}</div>`;

function paginas(qr) {
  return [
  // 1 · Capa
  `<section class="pg capa">
    <img class="capa__mono" src="${MONO}" alt="">
    <div class="capa__topo"><img class="capa__logo" src="${LOGO}" alt="GR Scan — Digital Scan"></div>
    <img class="capa__foto" src="${foto("lumina-mao.png")}" alt="Scanner intraoral iTero Lumina">
    <div class="capa__meio">
      ${rotulo("Proposta de parceria comercial")}
      <h1>Odontologia digital,<br>onde você estiver.</h1>
      <p class="capa__sub">Escaneamento intraoral com tecnologia ${ITERO}, realizado no seu consultório.</p>
    </div>
    <div class="capa__base"><span>Apresentação ${ANO}</span><span>Rio de Janeiro e Região Metropolitana</span></div>
    <p class="capa__cnpj">GR Scan · CNPJ ${C.cnpj}</p>
  </section>`,

  // 2 · Quem somos
  `<section class="pg">${cab(2)}
    ${rotulo("Quem somos")}
    <h2>Digitalização<br>odontológica<br>sob demanda.</h2>
    <p class="lead">A GR Scan leva o escaneamento intraoral até a sua clínica. Vamos ao consultório com o scanner ${ITERO} e um operador capacitado, fazemos a captura na sua cadeira e entregamos os arquivos digitais para você ou para o laboratório indicado.</p>
    <img class="img-meio pequena" src="${foto("scan-arcadas-frente.png")}" alt="Escaneamento real de arcadas completas">
    ${numerada([["Tecnologia", "Scanner de última geração, sem compra de equipamento."], ["Operação", "Operador capacitado conduz cada captura."], ["Integração", "Arquivos prontos para o seu fluxo e o do laboratório."]], "compacta")}
    <p class="destaque">Nosso propósito: tornar o fluxo digital acessível a qualquer clínica, sem imobilizar capital em equipamento.</p>
    ${rod}</section>`,

  // 3 · O desafio
  `<section class="pg">${cab(3)}
    ${rotulo("O desafio das clínicas")}
    <h2>O fluxo digital<br>ainda tem barreiras.</h2>
    <p class="lead">Para muitas clínicas, digitalizar o atendimento esbarra em custos e na rotina, não na vontade de evoluir.</p>
    ${numerada([["Investimento inicial", "Aquisição de scanner, computador e software."], ["Custos de manutenção", "Planos de serviço, atualizações e reposição de ponteiras."], ["Treinamento da equipe", "Tempo de aprendizado até a captura ficar consistente."], ["Ociosidade tecnológica", "Equipamento parado nos dias sem casos indicados."], ["Processos analógicos", "Moldeira, gesso e transporte físico até o laboratório."]])}
    ${rod}</section>`,

  // 4 · Nossa solução
  `<section class="pg">${cab(4)}
    ${rotulo("Nossa solução")}
    <h2>O scanner e<br>o operador vão<br>até você.</h2>
    <p class="lead">Escaneamento intraoral itinerante, feito dentro da própria clínica contratante, no horário agendado.</p>
    <img class="img-meio grande" src="${foto("scan-arcada-inferior-oclusal.png")}" alt="Escaneamento real da arcada inferior">
    ${checks([`<b>No seu consultório:</b> o paciente não precisa se deslocar.`, `<b>Alta tecnologia:</b> ${ITERO}, da Align Technology.`, `<b>Operador capacitado:</b> captura conduzida do início ao fim.`, `<b>Arquivos validados:</b> conferidos antes do envio.`])}
    ${rod}</section>`,

  // 5 · Nossa tecnologia
  `<section class="pg">${cab(5)}
    ${rotulo("Nossa tecnologia")}
    <h2>iTero${R} Lumina${TM}</h2>
    <p class="lead">O scanner intraoral mais recente da Align Technology, com a nova tecnologia iTero Multi-Direct Capture${TM}.</p>
    <figure class="scanner"><img src="${foto("lumina-mao.png")}" alt="Scanner iTero Lumina"></figure>
    <div class="fxs tres">
      <div class="fx"><span class="fx__q">3×</span><span class="fx__l">campo de captura maior<sup>1</sup></span></div>
      <div class="fx"><span class="fx__q">50%</span><span class="fx__l">ponteira menor<sup>1</sup></span></div>
      <div class="fx"><span class="fx__q">2×</span><span class="fx__l">escaneamentos mais rápidos<sup>1</sup></span></div>
    </div>
    ${checks(["Captura de coroas unitárias a preparos de arcada completa em uma única passada.<sup>2</sup>", "Imagens fotorrealistas que facilitam explicar o tratamento ao paciente.<sup>2</sup>", "Ponteira menor e mais leve, pensada para o conforto do paciente.<sup>2</sup>"])}
    <p class="fonte"><sup>1</sup> Dados do fabricante em comparação com o iTero Element 5D (dados internos da Align Technology). <sup>2</sup> Conforme descrição oficial do fabricante. Fontes: itero.com e aligntech.com, consultadas em dezembro de ${ANO}. iTero${R}, iTero Lumina${TM}, Multi-Direct Capture${TM} e Align${R} são marcas da Align Technology, Inc.</p>
    ${rod}</section>`,

  // 6 · Portfólio de serviços
  `<section class="pg">${cab(6)}
    ${rotulo("Portfólio de serviços")}
    <h2>Aplicações<br>clínicas.</h2>
    <p class="lead">Cada escaneamento inclui as duas arcadas e o registro oclusal, quando clinicamente viáveis.</p>
    <p class="subt">Disponíveis</p>
    <div class="servicos">${["Arcadas completas", "Coroas unitárias", "Inlays, onlays e facetas", "Prótese fixa", "Próteses sobre implantes", "Escaneamento com scanbody", "Ortodontia digital", "Alinhadores transparentes", "Placas e contenções", "Modelos digitais", "Molde ou modelo de gesso", "Integração com laboratórios"].map((s) => `<span>${s}</span>`).join("")}</div>
    <p class="subt sob">Sob consulta</p>
    <div class="servicos sob"><span>Planejamento de reabilitações orais</span><span>Protocolos sobre implantes</span><span>Documentação digital</span></div>
    <p class="nota">Arquivos em STL ou PLY por link seguro, para você ou direto ao laboratório indicado.</p>
    ${rod}</section>`,

  // 7 · Portfólio clínico
  `<section class="pg">${cab(7)}
    ${rotulo("Portfólio clínico")}
    <h2>Casos<br>digitalizados.</h2>
    <p class="lead">Escaneamentos reais realizados com iTero${R}, sem identificação de pacientes.</p>
    <div class="galeria">
      <figure class="g-grande"><img src="${foto("scan-arcada-hero.png")}" alt=""><figcaption>Arcada digital · modelo para planejamento</figcaption></figure>
      <figure><img src="${foto("scan-arcadas-lateral.png")}" alt=""><figcaption>Arcadas em oclusão · vista lateral</figcaption></figure>
      <figure><img src="${foto("scan-arcada-inferior-oclusal.png")}" alt=""><figcaption>Arcada inferior · vista oclusal</figcaption></figure>
    </div>
    <div class="reservas">${["Fotografias clínicas", "Preparos protéticos", "Sobre implantes", "Registros oclusais"].map((t) => `<div><span>${t}</span><small>em breve</small></div>`).join("")}</div>
    <p class="nota">Novos casos são publicados somente com autorização dos pacientes (LGPD).</p>
    ${rod}</section>`,

  // 8 · Como funciona
  `<section class="pg">${cab(8)}
    ${rotulo("Como funciona")}
    <h2>Do agendamento<br>ao arquivo.</h2>
    ${numerada([["Agendamento", "A clínica escolhe data e horário pelo WhatsApp ou pelo orçamento online."], ["Deslocamento", "A equipe GR Scan vai até o consultório com o equipamento."], ["Escaneamento", "Captura intraoral das arcadas e do registro oclusal, na sua cadeira."], ["Validação", "Conferência dos registros digitais antes de liberar os arquivos."], ["Entrega dos arquivos", "STL ou PLY por link seguro, para você ou para o laboratório."], ["Continuidade", "O tratamento segue com o profissional responsável."]], "fluxo")}
    ${rod}</section>`,

  // 9 · Benefícios
  `<section class="pg">${cab(9)}
    ${rotulo("Benefícios para a clínica")}
    <h2>Tecnologia sem<br>imobilizar capital.</h2>
    ${numerada([["Sem investimento inicial", "Acesso ao escaneamento intraoral sem comprar o scanner."], ["Menos custos fixos", "Você paga pelo escaneamento realizado, não pelo equipamento parado."], ["Atendimento sob demanda", "Agende quando houver indicação clínica."], ["Portfólio ampliado", "Ofereça tratamentos que dependem do fluxo digital."], ["Integração com o laboratório", "Os arquivos digitais seguem direto para o laboratório."], ["Experiência do paciente", "Captura no próprio consultório, sem massa de moldagem."], ["Posicionamento moderno", "Sua clínica associada à odontologia digital."]], "compacta")}
    ${rod}</section>`,

  // 10 · Modalidades
  `<section class="pg">${cab(10)}
    ${rotulo("Modalidades de parceria")}
    <h2>Três formas de<br>trabalhar juntos.</h2>
    <div class="modalidades">
      <article class="fx"><span class="b__n">01</span><h3>Avulso sob demanda</h3><p>Para casos pontuais. A clínica solicita quando houver indicação e paga por escaneamento realizado.</p><small>Sem compromisso de volume · agendamento conforme disponibilidade</small></article>
      <article class="fx"><span class="b__n">02</span><h3>Agenda programada</h3><p>Datas reservadas no mês para atender vários pacientes na mesma visita.</p><small>Previsibilidade para a equipe · condições por volume</small></article>
      <article class="fx destaque-fx"><span class="b__n">03</span><h3>Parceria recorrente personalizada</h3><p>Frequência, volume e condições comerciais definidos em conjunto com a clínica.</p><small>Planejamento sob medida · acompanhamento próximo</small></article>
    </div>
    ${rod}</section>`,

  // 11 · Proposta comercial
  `<section class="pg">${cab(11)}
    ${rotulo("Proposta comercial")}
    <h2>Proposta para<br>a sua clínica.</h2>
    <div class="lista">${[["Clínica", ""], ["Valor por escaneamento", "Conforme tabela GR Scan vigente"], ["Condições por volume", "A partir de 2 pacientes na mesma visita"], ["Taxa de deslocamento", "Conforme a região"], ["Disponibilidade", ""], ["Condições de pagamento", ""], ["Validade da proposta", ""]]
      .map(([k, v]) => `<div class="item"><div class="item__linha"><span class="n">${k}</span><i></i>${v ? `<span class="v txt">${v}</span>` : ""}</div></div>`).join("")}</div>
    <p class="nota">Orçamento detalhado para a sua clínica em <a href="${SITE}/convite/">${C.site}/convite</a></p>
    ${rod}</section>`,

  // 12 · Encerramento
  `<section class="pg contato">
    <img class="contato__logo" src="${LOGO}" alt="GR Scan">
    <h2>Sua clínica.<br>Nossa tecnologia.<br><em>Novas possibilidades.</em></h2>
    <p class="contato__sub">GR Scan · Soluções em Odontologia Digital</p>
    <a href="${SITE}/convite/"><img class="qr" src="${qr}" alt="QR Code do orçamento online"></a>
    <p class="qr__link"><a href="${SITE}/convite/">${C.site}/convite</a></p>
    <div class="contato__lista">
      <p><span>WhatsApp</span><a href="${C.wa}">${C.whatsapp}</a></p>
      <p><span>E-mail</span><a href="mailto:${C.email}">${C.email}</a></p>
      <p><span>Site</span><a href="${SITE}/">${C.site}</a></p>
      <p><span>CNPJ</span>${C.cnpj}</p>
    </div>
  </section>`];
}

function umaPagina(qr) {
  return `<section class="pg um">
    <div class="capa__topo um__topo"><img class="capa__logo" src="${LOGO}" alt="GR Scan"></div>
    <div class="um__corpo">
      ${rotulo("Escaneamento intraoral itinerante")}
      <h2>Odontologia digital,<br>onde você estiver.</h2>
      <p class="lead">Levamos o scanner ${ITERO} e um operador capacitado até o seu consultório. Você atende; os arquivos digitais seguem para você ou para o laboratório.</p>
      <img class="img-meio" src="${foto("scan-arcadas-frente.png")}" alt="">
      ${checks(["<b>Sem comprar o scanner:</b> pague pelo escaneamento realizado.", "<b>Na sua cadeira</b>, no horário agendado.", "<b>Arquivos STL ou PLY</b> validados, direto ao laboratório.", "<b>Coroas, prótese fixa, implantes, ortodontia e alinhadores</b>, entre outros."])}
      <div class="um__cta"><a href="${SITE}/convite/"><img class="qr" src="${qr}" alt=""></a><div><b>Solicite seu orçamento</b><a href="${C.wa}">WhatsApp ${C.whatsapp}</a><a href="${SITE}/convite/">${C.site}/convite</a></div></div>
    </div>
    <footer class="rod"><span>GR Scan · CNPJ ${C.cnpj}</span><span>iTero${R} e Align${R} são marcas da Align Technology, Inc.</span></footer>
  </section>`;
}

const CSS = `
@page { size: ${W}px ${H}px; margin: 0; }
* { box-sizing: border-box; margin: 0; padding: 0; }
:root { --bg: #0b0a08; --tx: #f3ede3; --soft: #a59b8c; --dim: #6f675b; --gold: #d6a548; --gold-l: #f0d494; --hair: rgba(214,165,72,.32); --line: rgba(255,255,255,.08); }
body { font-family: Montserrat, system-ui, sans-serif; font-weight: 300; color: var(--tx); background: var(--bg); -webkit-print-color-adjust: exact; print-color-adjust: exact; }
a { color: inherit; text-decoration: none; }
b { font-weight: 500; color: var(--tx); }
sup { font-size: .5em; line-height: 0; vertical-align: .75em; }
sup.reg { font-size: .5em; line-height: 0; vertical-align: .75em; margin-left: .04em; font-weight: 500; }
.pg { position: relative; width: ${W}px; height: ${H}px; overflow: hidden; page-break-after: always; background: var(--bg); padding: 200px 110px 230px; }
.pg:last-child { page-break-after: auto; }
.cab { display: flex; align-items: center; gap: 16px; padding-bottom: 28px; border-bottom: 1px solid var(--hair); margin-bottom: 110px; }
.cab img { width: 40px; }
.cab span { font-size: 24px; letter-spacing: 6px; font-weight: 400; color: var(--soft); }
.cab .num { margin-left: auto; color: var(--gold); letter-spacing: 2px; }
.rod { position: absolute; left: 110px; right: 110px; bottom: 120px; display: flex; justify-content: space-between; font-size: 19px; letter-spacing: 2px; color: var(--dim); border-top: 1px solid rgba(255,255,255,.07); padding-top: 26px; }
.rotulo { font-size: 24px; letter-spacing: 7px; font-weight: 500; color: var(--gold); margin-bottom: 40px; text-transform: uppercase; }
h1, h2 { font-weight: 200; line-height: 1.08; letter-spacing: -1px; }
h2 { font-size: 100px; margin-bottom: 44px; }
h2 em { font-style: normal; color: var(--gold-l); }
.lead { font-size: 34px; line-height: 1.6; color: var(--soft); max-width: 860px; margin-bottom: 64px; }
.nota { font-size: 24px; color: var(--dim); margin-top: 40px; line-height: 1.5; letter-spacing: .3px; }
.nota a { color: var(--gold); }
.destaque { font-size: 30px; line-height: 1.5; color: var(--tx); font-weight: 300; border-left: 3px solid var(--gold); padding-left: 30px; margin-top: 50px; }
.img-meio { display: block; margin: 0 auto 70px; max-width: 760px; max-height: 420px; filter: drop-shadow(0 40px 50px rgba(0,0,0,.6)); }
.img-meio.pequena { max-height: 250px; margin-bottom: 40px; }
.img-meio.grande { max-width: 800px; max-height: 620px; }

/* listas numeradas (mesmo padrão dos benefícios do portfólio) */
.numerada { display: flex; flex-direction: column; }
.numerada div { display: grid; grid-template-columns: 90px 1fr; column-gap: 10px; padding: 34px 0; border-top: 1px solid var(--line); }
.numerada div:last-child { border-bottom: 1px solid var(--line); }
.b__n { grid-row: span 2; font-size: 27px; color: var(--gold); letter-spacing: 2px; padding-top: 6px; }
.numerada h3 { font-size: 38px; font-weight: 400; margin-bottom: 10px; }
.numerada p { font-size: 28px; color: var(--soft); line-height: 1.5; }
.numerada.fluxo div { padding: 44px 0; }
.numerada.compacta div { padding: 30px 0; } .numerada.compacta h3 { font-size: 35px; }
.checks { display: flex; flex-direction: column; gap: 26px; }
.checks p { display: grid; grid-template-columns: 50px 1fr; font-size: 29px; line-height: 1.5; color: var(--soft); }
.checks i { color: var(--gold); font-style: normal; }

/* tecnologia */
.scanner { margin: 0 -110px 60px 60px; height: 460px; }
.scanner img { width: 100%; height: 460px; object-fit: contain; object-position: right center; -webkit-mask-image: radial-gradient(ellipse 60% 62% at 60% 50%, #000 55%, transparent 100%); mask-image: radial-gradient(ellipse 60% 62% at 60% 50%, #000 55%, transparent 100%); }
.fxs { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 56px; }
.fxs.tres { grid-template-columns: repeat(3, 1fr); gap: 18px; }
.fx { border: 1px solid var(--hair); border-radius: 4px 40px 4px 40px; padding: 40px 30px 36px; display: flex; flex-direction: column; gap: 14px; }
.fx__q { font-size: 84px; font-weight: 200; color: var(--gold-l); line-height: 1; }
.fx__l { font-size: 23px; color: var(--soft); line-height: 1.4; }
.fonte { position: absolute; left: 110px; right: 110px; bottom: 210px; font-size: 18px; line-height: 1.6; color: var(--dim); }

/* serviços */
.subt { font-size: 22px; letter-spacing: 6px; font-weight: 500; color: var(--gold); text-transform: uppercase; margin-bottom: 18px; }
.subt.sob { margin-top: 64px; color: var(--soft); }
.servicos { display: grid; grid-template-columns: 1fr 1fr; column-gap: 40px; }
.servicos span { font-size: 30px; font-weight: 400; padding: 26px 0 26px 28px; border-top: 1px solid var(--line); position: relative; }
.servicos span:before { content: ""; position: absolute; left: 0; top: 50%; width: 9px; height: 9px; background: var(--gold); transform: translateY(-50%) rotate(45deg); }
.servicos.sob span { color: var(--soft); } .servicos.sob span:before { background: transparent; border: 1px solid var(--soft); }

/* portfólio clínico */
.galeria { display: grid; grid-template-columns: 1fr 1fr; gap: 24px 30px; margin-bottom: 40px; }
.galeria figure { display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: 18px; padding-bottom: 22px; border-bottom: 1px solid var(--line); }
.galeria .g-grande { grid-column: 1 / -1; }
.galeria img { max-width: 100%; max-height: 300px; filter: drop-shadow(0 30px 40px rgba(0,0,0,.6)); }
.galeria .g-grande img { max-height: 480px; }
.galeria figcaption { align-self: flex-start; font-size: 22px; color: var(--dim); letter-spacing: .5px; }
.reservas { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
.reservas div { border: 1px dashed var(--hair); border-radius: 4px 26px 4px 26px; padding: 26px 12px; display: flex; flex-direction: column; align-items: center; gap: 8px; text-align: center; }
.reservas span { font-size: 21px; font-weight: 400; color: var(--soft); line-height: 1.3; }
.reservas small { font-size: 15px; letter-spacing: 4px; text-transform: uppercase; color: var(--gold); }

/* modalidades */
.modalidades { display: flex; flex-direction: column; gap: 26px; margin-top: 20px; }
.modalidades .fx { padding: 46px 44px 42px; gap: 12px; }
.modalidades h3 { font-size: 46px; font-weight: 300; }
.modalidades p { font-size: 28px; color: var(--soft); line-height: 1.5; }
.modalidades small { font-size: 22px; color: var(--gold); letter-spacing: .5px; margin-top: 6px; }
.destaque-fx { background: rgba(214,165,72,.07); border-color: var(--gold); }

/* proposta (estilo cardápio do portfólio) */
.lista { display: flex; flex-direction: column; margin-top: 30px; }
.item { padding: 40px 0; border-top: 1px solid var(--line); }
.item:last-child { border-bottom: 1px solid var(--line); }
.item__linha { display: flex; align-items: baseline; gap: 18px; }
.n { font-size: 32px; font-weight: 400; white-space: nowrap; }
.item__linha i { flex: 1; border-bottom: 2px dotted rgba(214,165,72,.35); transform: translateY(-8px); min-width: 30px; }
.v.txt { font-size: 24px; color: var(--gold-l); text-align: right; max-width: 430px; line-height: 1.35; }

/* capa */
.capa { padding: 0; background: radial-gradient(ellipse 70% 45% at 50% 30%, rgba(214,165,72,.10), transparent 70%), var(--bg); }
.capa__mono { position: absolute; right: -330px; top: 330px; width: 820px; opacity: .06; }
.capa__topo { position: absolute; top: 250px; left: 0; right: 0; text-align: center; }
.capa__logo { width: 470px; }
.capa__foto { position: absolute; left: 40px; top: 690px; width: 1000px; height: 660px; object-fit: contain; -webkit-mask-image: radial-gradient(ellipse 62% 60% at 55% 50%, #000 55%, transparent 100%); mask-image: radial-gradient(ellipse 62% 60% at 55% 50%, #000 55%, transparent 100%); }
.capa__meio { position: absolute; left: 110px; right: 110px; top: 1390px; }
.capa h1 { font-size: 84px; margin-bottom: 46px; }
.capa__sub { font-size: 34px; color: var(--soft); line-height: 1.5; max-width: 820px; }
.capa__base { position: absolute; left: 110px; right: 110px; bottom: 170px; display: flex; justify-content: space-between; padding-top: 30px; border-top: 1px solid var(--hair); font-size: 21px; letter-spacing: 3px; color: var(--soft); }
.capa__base span:first-child { color: var(--gold); }
.capa__cnpj { position: absolute; left: 110px; right: 110px; bottom: 110px; font-size: 20px; letter-spacing: 3px; color: var(--dim); }

/* encerramento (como a página de contato do portfólio) */
.contato { text-align: center; padding-top: 230px; background: radial-gradient(ellipse 70% 40% at 50% 62%, rgba(214,165,72,.08), transparent 70%), var(--bg); }
.contato__logo { width: 340px; margin-bottom: 150px; }
.contato h2 { font-size: 80px; margin-bottom: 40px; }
.contato__sub { font-size: 26px; letter-spacing: 4px; color: var(--soft); margin-bottom: 90px; }
.qr { width: 380px; height: 380px; border-radius: 6px; }
.qr__link { font-size: 25px; letter-spacing: 2px; color: var(--gold); margin: 30px 0 110px; }
.contato__lista { display: inline-flex; flex-direction: column; gap: 30px; text-align: left; border-top: 1px solid var(--hair); padding-top: 60px; min-width: 760px; }
.contato__lista p { font-size: 32px; font-weight: 400; }
.contato__lista span { display: inline-block; width: 210px; font-size: 22px; letter-spacing: 5px; color: var(--gold); font-weight: 500; text-transform: uppercase; }

/* uma página */
.um { padding: 0; background: radial-gradient(ellipse 70% 30% at 50% 12%, rgba(214,165,72,.10), transparent 70%), var(--bg); }
.um__topo { top: 170px; } .um__topo .capa__logo { width: 360px; }
.um__corpo { position: absolute; left: 110px; right: 110px; top: 560px; }
.um h2 { font-size: 76px; }
.um .lead { font-size: 31px; margin-bottom: 44px; }
.um .checks p { font-size: 27px; } .um .checks { gap: 18px; }
.um .img-meio { max-height: 250px; margin-bottom: 44px; }
.um__cta { display: flex; gap: 36px; align-items: center; margin-top: 50px; border: 1px solid var(--hair); border-radius: 4px 40px 4px 40px; padding: 34px; }
.um__cta .qr { width: 220px; height: 220px; }
.um__cta b { display: block; font-size: 36px; font-weight: 400; margin-bottom: 16px; }
.um__cta a { display: block; font-size: 27px; color: var(--gold); margin-top: 8px; }
.um .rod { flex-direction: column; gap: 8px; font-size: 17px; }
`;

const html = (corpo) => `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@200;300;400;500;600&display=swap" rel="stylesheet">
<style>${CSS}</style></head><body>${corpo}</body></html>`;

async function gerar(b, corpo, nome, pngs) {
  const p = await b.newPage({ viewport: { width: W, height: H } });
  await p.setContent(html(corpo), { waitUntil: "networkidle" });
  await p.evaluate(() => document.fonts.ready);
  const fontes = await p.evaluate(() => document.fonts.check("200 60px Montserrat"));
  // Nada pode encostar no rodapé (ou na nota de fontes) nem sair da página
  const ruins = await p.evaluate(() => [...document.querySelectorAll(".pg")].map((pg, i) => {
    const lim = (pg.querySelector(".fonte") || pg.querySelector(".rod") || pg.querySelector(".capa__base"))?.getBoundingClientRect().top ?? pg.getBoundingClientRect().bottom;
    const filhos = [...pg.querySelectorAll(":scope > *, .um__corpo > *")].filter((c) => !c.matches(".rod, .fonte, .capa__foto, .capa__base, .capa__cnpj, .capa__mono, .um__corpo"));
    const fundo = Math.max(...filhos.map((c) => c.getBoundingClientRect().bottom));
    return { pagina: i + 1, folga: Math.round(lim - fundo) };
  }).filter((x) => x.folga < 24));
  await p.pdf({ path: path.join(SAIDA, nome + ".pdf"), width: W + "px", height: H + "px", printBackground: true, preferCSSPageSize: true });
  if (pngs) {
    const n = await p.evaluate(() => document.querySelectorAll(".pg").length);
    await p.setViewportSize({ width: W, height: H * n });
    for (let i = 0; i < n; i++) await p.screenshot({ path: path.join(pngs, `${nome}-${String(i + 1).padStart(2, "0")}.png`), clip: { x: 0, y: i * H, width: W, height: H } });
  }
  await p.close();
  console.log(nome, fontes ? "· Montserrat" : "· AVISO fonte", ruins.length ? "· AVISO layout " + JSON.stringify(ruins) : "· layout ok");
}

(async () => {
  fs.mkdirSync(SAIDA, { recursive: true });
  const qr = await QR.toDataURL(SITE + "/convite/", { margin: 1, width: 600, color: { dark: "#0a0907", light: "#f3ede3" } });
  const pngs = process.env.PNGS || null;
  if (pngs) fs.mkdirSync(pngs, { recursive: true });
  const b = await chromium.launch();
  const suf = LEVE ? "-WhatsApp" : "";
  await gerar(b, paginas(qr).join(""), "GR-Scan-Apresentacao-Comercial" + suf, LEVE ? null : pngs);
  await gerar(b, umaPagina(qr), "GR-Scan-Resumo-1-pagina" + suf, LEVE ? null : pngs);
  await b.close();
})();
