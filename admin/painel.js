/* Painel GR Scan: confirmação antes de ações sensíveis (formulários com data-pergunta) */
document.querySelectorAll("form.confirmar").forEach(function (f) {
  f.addEventListener("submit", function (e) {
    var q = f.getAttribute("data-pergunta");
    if (q && !window.confirm(q)) e.preventDefault();
  });
});

/* Atendimento: "+ implante" acrescenta uma linha vazia na tabela de componentes */
(function () {
  var botao = document.getElementById("mais-implante"), corpo = document.getElementById("itens");
  if (!botao || !corpo) return;
  botao.addEventListener("click", function () {
    var n = parseInt(botao.getAttribute("data-proximo"), 10) || corpo.rows.length;
    var modelo = corpo.rows[corpo.rows.length - 1], nova = modelo.cloneNode(true);
    nova.classList.remove("outra-marca");
    nova.querySelectorAll(".alerta-marca").forEach(function (x) { x.remove(); });
    nova.querySelectorAll("input").forEach(function (i) {
      i.value = "";
      i.name = i.name.replace(/itens\[\d+\]/, "itens[" + n + "]");
    });
    corpo.appendChild(nova);
    botao.setAttribute("data-proximo", String(n + 1));
    nova.querySelector("input").focus();
  });
})();

/* Atendimento: a lista de dentistas mostra só os da clínica escolhida */
(function () {
  var cli = document.getElementById("sel-clinica"), den = document.getElementById("sel-dentista");
  if (!cli || !den) return;
  function filtrar() {
    den.querySelectorAll("option[data-clinica]").forEach(function (o) {
      var ok = o.getAttribute("data-clinica") === cli.value;
      o.hidden = !ok; o.disabled = !ok;
      if (!ok && o.selected) den.value = "";
    });
  }
  cli.addEventListener("change", filtrar);
  filtrar();
})();

/* Filtros que se aplicam ao escolher (agenda) */
document.querySelectorAll("select.auto-enviar").forEach(function (s) {
  s.addEventListener("change", function () { if (s.form) s.form.submit(); });
});
/* Com JavaScript os filtros se aplicam sozinhos: o botão "Filtrar" sai */
document.querySelectorAll(".ag-filtrar").forEach(function (b) { b.hidden = true; });

/* Arquivos do escaneamento: arrastar ou escolher, envio em partes de 2 MB com barra de progresso */
(function () {
  var zona = document.getElementById("arq-soltar");
  if (!zona) return;
  var input = document.getElementById("arq-input");
  var fila = document.getElementById("arq-fila");
  var csrf = zona.getAttribute("data-csrf");
  var atd = zona.getAttribute("data-atendimento");
  var max = Number(zona.getAttribute("data-max"));
  var exts = zona.getAttribute("data-ext").split(",");
  var ocupado = false;

  function mb(b) { return (b / 1048576).toFixed(1).replace(".", ",") + " MB"; }
  function post(url, corpo, tipo) {
    var h = { "X-CSRF-Token": csrf, "Accept": "application/json" };
    if (tipo) h["Content-Type"] = tipo;
    return fetch(url, { method: "POST", headers: h, body: corpo, credentials: "same-origin" })
      .then(function (r) { return r.json().catch(function () { return { ok: false, erro: "Resposta inválida do servidor (" + r.status + ")." }; }); });
  }
  function form(dados) { var f = new FormData(); for (var k in dados) f.append(k, dados[k]); return f; }

  function linha(file) {
    var li = document.createElement("li");
    li.innerHTML = '<span class="arq-nome"></span><span class="arq-info"></span><progress max="100" value="0"></progress>';
    li.querySelector(".arq-nome").textContent = file.name;
    li.querySelector(".arq-info").textContent = mb(file.size);
    fila.appendChild(li);
    return li;
  }
  function estado(li, txt, classe) { li.querySelector(".arq-info").textContent = txt; if (classe) li.className = classe; }

  function enviar(file, li) {
    var ext = file.name.split(".").pop().toLowerCase();
    if (exts.indexOf(ext) < 0) { estado(li, "tipo não aceito", "erro"); return Promise.resolve(false); }
    if (file.size > max) { estado(li, "maior que 500 MB", "erro"); return Promise.resolve(false); }
    var barra = li.querySelector("progress");
    return post("arquivos.php?acao=iniciar", form({ atendimento: atd, nome: file.name, tamanho: file.size })).then(function (r) {
      if (!r.ok) throw new Error(r.erro);
      var id = r.id, parte = r.parte, total = Math.max(1, Math.ceil(file.size / parte)), i = 0;
      function proxima(tentativa) {
        if (i >= total) return post("arquivos.php?acao=concluir", form({ id: id }));
        var pedaco = file.slice(i * parte, Math.min(file.size, (i + 1) * parte));
        return post("arquivos.php?acao=parte&id=" + id + "&i=" + i, pedaco, "application/octet-stream").then(function (p) {
          if (!p.ok) throw new Error(p.erro);
          i++;
          barra.value = Math.round(i / total * 100);
          estado(li, mb(Math.min(file.size, i * parte)) + " de " + mb(file.size));
          return proxima(0);
        }, function (err) {
          if (tentativa < 3) return new Promise(function (ok) { setTimeout(ok, 1500 * (tentativa + 1)); }).then(function () { return proxima(tentativa + 1); });
          throw err;
        });
      }
      return proxima(0).then(function (c) {
        if (!c.ok) throw new Error(c.erro);
        barra.value = 100; estado(li, "enviado", "ok"); return true;
      }, function (err) { post("arquivos.php?acao=cancelar_envio", form({ id: id })); throw err; });
    }).catch(function (err) { estado(li, (err && err.message) || "falha no envio", "erro"); return false; });
  }

  function receber(lista) {
    if (ocupado || !lista.length) return;
    ocupado = true; zona.classList.add("enviando");
    var arqs = Array.prototype.slice.call(lista), algum = false, n = 0;
    var linhas = arqs.map(linha);
    (function seguinte() {
      if (n >= arqs.length) {
        ocupado = false; zona.classList.remove("enviando");
        if (algum) setTimeout(function () { location.hash = "arquivos"; location.reload(); }, 600);
        return;
      }
      enviar(arqs[n], linhas[n]).then(function (ok) { algum = algum || ok; n++; seguinte(); });
    })();
  }

  input.addEventListener("change", function () { receber(input.files); input.value = ""; });
  ["dragenter", "dragover"].forEach(function (ev) { zona.addEventListener(ev, function (e) { e.preventDefault(); zona.classList.add("sobre"); }); });
  ["dragleave", "drop"].forEach(function (ev) { zona.addEventListener(ev, function (e) { e.preventDefault(); zona.classList.remove("sobre"); }); });
  zona.addEventListener("drop", function (e) { if (e.dataTransfer) receber(e.dataTransfer.files); });
  window.addEventListener("beforeunload", function (e) { if (ocupado) { e.preventDefault(); e.returnValue = ""; } });
})();

/* Botão Copiar (link de download) */
document.querySelectorAll("[data-copiar]").forEach(function (b) {
  b.addEventListener("click", function () {
    var campo = document.getElementById(b.getAttribute("data-copiar"));
    var feito = function () { var t = b.textContent; b.textContent = "Copiado ✓"; setTimeout(function () { b.textContent = t; }, 1800); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(campo.value).then(feito, function () { campo.select(); document.execCommand("copy"); feito(); });
    else { campo.select(); document.execCommand("copy"); feito(); }
  });
});

/* WhatsApp · conexão: enquanto espera o QR ser lido, confere a situação a cada 3 s */
(function () {
  var st = document.getElementById("wa-status");
  if (!st || st.getAttribute("data-status") !== "conectando") return;
  var timer = setInterval(function () {
    fetch("whatsapp-config.php?status=1", { headers: { Accept: "application/json" }, credentials: "same-origin" }).then(function (r) { return r.json(); }).then(function (d) {
      if (d.status === "conectado") { clearInterval(timer); location.href = "whatsapp-config.php?ok=atualizado#conexao"; return; }
      var img = document.querySelector("#wa-qr img");
      if (img && d.qr && img.getAttribute("src") !== d.qr) img.setAttribute("src", d.qr);
    }).catch(function () {});
  }, 3000);
})();

/* WhatsApp · conversas: novas mensagens a cada 5 s, situação da entrega, não lidas, Enter envia, inserir modelo */
(function () {
  var app = document.getElementById("wa-app");
  if (!app) return;
  var conv = app.getAttribute("data-conversa");
  var caixa = document.getElementById("wa-msgs");
  var desce = function () { if (caixa) caixa.scrollTop = caixa.scrollHeight; };
  desce();
  function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
  function bolha(m) {
    var b = el("div", "wa-bolha wa-bolha--" + m.direcao); b.setAttribute("data-id", m.id);
    if (m.tipo !== "texto") {
      var a = el("div", "wa-anexo", "[" + m.tipo_rotulo + (m.arquivo ? ": " + m.arquivo : "") + "]");
      if (m.midia) { var l = el("a", "", "Abrir"); l.href = "whatsapp.php?midia=" + m.id; a.appendChild(document.createTextNode(" ")); a.appendChild(l); }
      b.appendChild(a);
    }
    if (m.texto) b.appendChild(el("div", "wa-texto", m.texto));
    var meta = el("div", "wa-meta", (m.quem ? m.quem + " · " : (m.direcao === "saida" && m.gatilho !== "manual" ? (m.gatilho === "celular" ? "pelo celular · " : "automática · ") : "")) + m.hora);
    if (m.direcao === "saida") { var c = el("span", "wa-check wa-check--" + m.status); c.title = m.status; meta.appendChild(c); }
    b.appendChild(meta);
    return b;
  }
  function atualizar() {
    var desde = caixa ? caixa.getAttribute("data-ultimo") : 0;
    fetch("whatsapp.php?json=1&c=" + conv + "&desde=" + desde, { headers: { Accept: "application/json" }, credentials: "same-origin" })
      .then(function (r) { return r.json(); }).then(function (d) {
        if (caixa && d.mensagens.length) {
          var sem = caixa.querySelector(".wa-sem"); if (sem) sem.remove();
          d.mensagens.forEach(function (m) { if (!caixa.querySelector('[data-id="' + m.id + '"]')) caixa.appendChild(bolha(m)); caixa.setAttribute("data-ultimo", m.id); });
          desce();
        }
        if (d.situacao) Object.keys(d.situacao).forEach(function (id) {
          var c = caixa && caixa.querySelector('[data-id="' + id + '"] .wa-check');
          if (c) { c.className = "wa-check wa-check--" + d.situacao[id]; c.title = d.situacao[id]; }
        });
        var lista = document.getElementById("wa-conversas");
        d.conversas.forEach(function (v) {
          var a = lista && lista.querySelector('.wa-item[data-id="' + v.id + '"]');
          if (!a) return;
          var bd = a.querySelector(".wa-badge"); bd.textContent = v.nao_lidas; bd.hidden = !v.nao_lidas || String(v.id) === conv;
          a.querySelector(".wa-item-txt small").textContent = v.ultima || a.querySelector(".wa-item-txt small").textContent;
          a.querySelector(".wa-item-lado small").textContent = v.hora;
        });
        if (lista && d.conversas.some(function (v) { return !lista.querySelector('.wa-item[data-id="' + v.id + '"]'); })) location.reload();
        var nav = document.getElementById("wa-nav-badge");
        if (nav) { nav.textContent = d.nao_lidas; nav.hidden = !d.nao_lidas; }
      }).catch(function () {});
  }
  setInterval(atualizar, 5000);
  var txt = document.getElementById("wa-texto"), form = document.getElementById("wa-compor");
  if (txt && form) txt.addEventListener("keydown", function (e) {
    if (e.key === "Enter" && !e.shiftKey && !e.isComposing) { e.preventDefault(); if (txt.value.trim() || document.getElementById("wa-arquivo").files.length) form.requestSubmit ? form.requestSubmit() : form.submit(); }
  });
  if (form) form.addEventListener("submit", function () { var b = document.getElementById("wa-enviar"); b.disabled = true; b.textContent = "Enviando…"; });
  var arq = document.getElementById("wa-arquivo");
  if (arq) arq.addEventListener("change", function () { document.getElementById("wa-arquivo-nome").textContent = arq.files.length ? arq.files[0].name + " (a mensagem vira a legenda)" : ""; });
  var ins = document.getElementById("wa-inserir");
  if (ins) ins.addEventListener("click", function () {
    var g = document.getElementById("wa-modelo-gatilho").value, a = document.getElementById("wa-modelo-atd").value;
    fetch("whatsapp.php?modelo=" + encodeURIComponent(g) + "&atendimento=" + encodeURIComponent(a), { credentials: "same-origin" }).then(function (r) { return r.json(); }).then(function (d) {
      if (d.ok) { txt.value = d.texto; txt.focus(); }
    });
  });
})();

/* Clique duplo: depois de enviar um formulário (POST), o botão fica travado por 10 s e um segundo envio é ignorado.
   O servidor também recusa a mesma cobrança ou mensagem repetida em 30 s. */
(function () {
  var TRAVA = 10000;
  document.addEventListener("submit", function (e) {
    var f = e.target;
    if (e.defaultPrevented || !f || (f.getAttribute("method") || "").toLowerCase() !== "post" || f.target === "_blank") return;
    var agora = Date.now(), ultimo = +(f.getAttribute("data-enviado-em") || 0);
    if (agora - ultimo < TRAVA) { e.preventDefault(); return; }
    f.setAttribute("data-enviado-em", String(agora));
    var b = e.submitter || f.querySelector("button:not([type=button]), input[type=submit]");
    if (!b) return;
    var rotulo = b.textContent;
    setTimeout(function () { b.disabled = true; b.setAttribute("aria-busy", "true"); if (b.tagName === "BUTTON") b.textContent = "Enviando…"; }, 0);
    setTimeout(function () { b.disabled = false; b.removeAttribute("aria-busy"); if (b.tagName === "BUTTON") b.textContent = rotulo; f.removeAttribute("data-enviado-em"); }, TRAVA);
  });
  // Voltar pelo navegador (página restaurada do cache): destrava tudo
  window.addEventListener("pageshow", function (ev) {
    if (!ev.persisted) return;
    document.querySelectorAll("form[data-enviado-em]").forEach(function (f) { f.removeAttribute("data-enviado-em"); });
    document.querySelectorAll("button[aria-busy]").forEach(function (b) { b.disabled = false; b.removeAttribute("aria-busy"); });
  });
})();

/* Cadastro da clínica: pessoa jurídica/física (CNPJ ou CPF), CEP que busca o endereço sozinho e CNPJ que traz a
   razão social e o endereço da Receita Federal. A consulta é feita pelo servidor (consulta.php). */
(function () {
  var cep = document.getElementById("cli-cep"), doc = document.getElementById("cli-documento");
  if (!cep || !doc) return;
  var $ = function (id) { return document.getElementById(id); };
  var digitos = function (v) { return String(v || "").replace(/\D/g, ""); };
  var status = function (el, txt, tipo) { el.textContent = txt; el.className = "dica consulta-status" + (tipo ? " consulta-status--" + tipo : ""); };
  var pessoa = function () { var r = document.querySelector('#cli-pessoa input[name=pessoa]:checked'); return r ? r.value : "PJ"; };
  var buscar = function (q) { return fetch("consulta.php?" + q, { headers: { Accept: "application/json" }, credentials: "same-origin" }).then(function (r) { return r.json(); }); };
  var preencher = function (d, soVazios) {
    [["endereco", "cli-endereco"], ["numero", "cli-numero"], ["complemento", "cli-complemento"], ["bairro", "cli-bairro"], ["cidade", "cli-cidade"]].forEach(function (p) {
      var el = $(p[1]); if (el && d[p[0]] !== undefined && (!soVazios || !el.value.trim())) el.value = d[p[0]];
    });
    if (d.uf && (!soVazios || !$("cli-uf").value)) $("cli-uf").value = d.uf;
  };

  // CEP: máscara 00000-000 e busca ao completar
  var cepFeito = digitos(cep.value), stCep = $("cli-cep-status");
  var mascaraCep = function () { var d = digitos(cep.value).slice(0, 8); cep.value = d.length > 5 ? d.slice(0, 5) + "-" + d.slice(5) : d; return d; };
  var consultarCep = function () {
    var d = mascaraCep();
    if (d.length !== 8 || d === cepFeito) return;
    cepFeito = d; status(stCep, "Buscando o endereço…");
    buscar("cep=" + d).then(function (r) {
      if (digitos(cep.value) !== d) return;
      if (!r.ok) { status(stCep, r.erro || "CEP não encontrado.", "erro"); return; }
      preencher({ endereco: r.endereco, bairro: r.bairro, cidade: r.cidade, uf: r.uf });
      status(stCep, "Endereço encontrado (" + r.fonte + "). Confira e informe o número.", "ok");
      ($("cli-endereco").value ? $("cli-numero") : $("cli-endereco")).focus();
    }).catch(function () { cepFeito = ""; status(stCep, "Não foi possível consultar o CEP agora. Preencha o endereço à mão.", "erro"); });
  };
  cep.addEventListener("input", consultarCep);
  cep.addEventListener("blur", function () { var d = mascaraCep(); if (d && d.length !== 8) status(stCep, "CEP inválido: são 8 dígitos.", "erro"); });

  // Pessoa jurídica / física: rótulos, máscara e busca do CNPJ
  var stDoc = $("cli-documento-status"), docFeito = digitos(doc.value);
  var mascaraDoc = function () {
    var d = digitos(doc.value), pj = pessoa() === "PJ";
    d = d.slice(0, pj ? 14 : 11);
    doc.value = pj ? d.replace(/^(\d{2})(\d)/, "$1.$2").replace(/^(\d{2})\.(\d{3})(\d)/, "$1.$2.$3").replace(/\.(\d{3})(\d)/, ".$1/$2").replace(/(\d{4})(\d)/, "$1-$2")
      : d.replace(/^(\d{3})(\d)/, "$1.$2").replace(/^(\d{3})\.(\d{3})(\d)/, "$1.$2.$3").replace(/\.(\d{3})(\d{1,2})$/, ".$1-$2");
    return d;
  };
  var trocarPessoa = function () {
    var pj = pessoa() === "PJ";
    document.querySelector('[data-pessoa-rotulo="documento"]').textContent = pj ? "CNPJ" : "CPF";
    document.querySelector('[data-pessoa-rotulo="razao"]').textContent = pj ? "Razão social (na nota)" : "Nome completo (na nota)";
    doc.placeholder = pj ? "00.000.000/0000-00" : "000.000.000-00";
    status(stDoc, pj ? "Digite o CNPJ: razão social e endereço vêm da Receita Federal." : "");
    docFeito = "";
    if (digitos(doc.value).length !== (pj ? 14 : 11)) doc.value = ""; else mascaraDoc();
  };
  document.querySelectorAll('#cli-pessoa input[name=pessoa]').forEach(function (r) { r.addEventListener("change", trocarPessoa); });
  if (pessoa() === "PJ" && !doc.value) status(stDoc, "Digite o CNPJ: razão social e endereço vêm da Receita Federal.");
  doc.addEventListener("input", function () {
    var d = mascaraDoc();
    if (pessoa() !== "PJ" || d.length !== 14 || d === docFeito) return;
    docFeito = d; status(stDoc, "Consultando a Receita Federal…");
    buscar("cnpj=" + d).then(function (r) {
      if (digitos(doc.value) !== d) return;
      if (!r.ok) { status(stDoc, r.erro || "CNPJ não encontrado.", "erro"); return; }
      var razao = $("cli-razao"); if (!razao.value.trim()) razao.value = r.razao_social;
      var email = $("cli-email"); if (email && !email.value.trim() && r.email) email.value = r.email;
      if (!digitos(cep.value) && r.cep) { cep.value = r.cep; mascaraCep(); cepFeito = r.cep; preencher(r, false); status(stCep, "Endereço da Receita Federal. Confira.", "ok"); }
      else preencher(r, true);
      var ativa = /ativa/i.test(r.situacao);
      status(stDoc, (r.nome_fantasia ? r.nome_fantasia + " · " : "") + "situação na Receita: " + (r.situacao || "—") + (ativa ? "" : " (atenção: a nota pode ser recusada)"), ativa ? "ok" : "erro");
    }).catch(function () { docFeito = ""; status(stDoc, "Não foi possível consultar o CNPJ agora. Preencha à mão.", "erro"); });
  });
})();

/* Busca do CEP genérica: <input data-cep="prefixo"> preenche prefixo-endereco, -bairro, -cidade e -uf
   (laboratórios e guia do motoboy). A consulta é feita pelo servidor (consulta.php). */
(function () {
  document.querySelectorAll("input[data-cep]").forEach(function (cep) {
    var pre = cep.getAttribute("data-cep"), $ = function (s) { return document.getElementById(pre + "-" + s); };
    var st = $("cep-status"), feito = String(cep.value).replace(/\D/g, "");
    var aviso = function (t, tipo) { if (st) { st.textContent = t; st.className = "dica consulta-status" + (tipo ? " consulta-status--" + tipo : ""); } };
    cep.addEventListener("input", function () {
      var d = String(cep.value).replace(/\D/g, "").slice(0, 8);
      cep.value = d.length > 5 ? d.slice(0, 5) + "-" + d.slice(5) : d;
      if (d.length !== 8 || d === feito) return;
      feito = d; aviso("Buscando o endereço…");
      fetch((cep.getAttribute("data-cep-url") || "consulta.php") + "?cep=" + d, { headers: { Accept: "application/json" }, credentials: "same-origin" })
        .then(function (r) { return r.json(); }).then(function (r) {
          if (!r.ok) { aviso(r.erro || "CEP não encontrado.", "erro"); return; }
          [["endereco", r.endereco], ["bairro", r.bairro], ["cidade", r.cidade], ["uf", r.uf]].forEach(function (p) { var el = $(p[0]); if (el && p[1]) el.value = p[1]; });
          aviso("Endereço encontrado. Confira e informe o número.", "ok");
          var n = $("numero"); if (n) n.focus();
        }).catch(function () { feito = ""; aviso("Não foi possível consultar o CEP agora. Preencha o endereço à mão.", "erro"); });
    });
  });
})();

/* Guia do motoboy: trocar o destino preenche nome, telefone e endereço do cadastro; atalhos entram no texto */
(function () {
  var f = document.querySelector("form[data-guia-form=motoboy]");
  if (!f) return;
  var destinos = {}; try { destinos = JSON.parse(f.getAttribute("data-destinos") || "{}"); } catch (e) {}
  var sel = document.getElementById("gm-destino");
  if (sel) sel.addEventListener("change", function () {
    var d = destinos[sel.value]; if (!d) return;
    ["nome", "telefone", "cep", "endereco", "numero", "complemento", "bairro", "cidade", "uf"].forEach(function (k) {
      var el = document.getElementById("gm-" + k); if (el) el.value = d[k] || "";
    });
    var st = document.getElementById("gm-cep-status"); if (st) st.textContent = "";
  });
  var txt = document.getElementById("gm-oque");
  f.querySelectorAll("[data-atalho]").forEach(function (b) {
    b.addEventListener("click", function () {
      var v = txt.value.replace(/\s+$/, ""), x = b.getAttribute("data-atalho");
      txt.value = v ? v + (/[.;,]$/.test(v) ? " " : "; ") + x : x;
      txt.focus();
    });
  });
})();
