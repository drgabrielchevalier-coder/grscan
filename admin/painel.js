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
