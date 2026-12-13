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
