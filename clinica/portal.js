/* Portal das clínicas: trava de duplo clique nos formulários e fecha o menu do celular ao escolher um item */
(function () {
  "use strict";
  document.addEventListener("submit", function (ev) {
    var f = ev.target;
    if (!(f instanceof HTMLFormElement) || (f.method || "").toLowerCase() !== "post") return;
    var alvo = (ev.submitter && ev.submitter.getAttribute("formtarget")) || f.target;
    if (alvo === "_blank") return; // abre em outra aba (ex.: WhatsApp): esta página continua usável
    var agora = Date.now(), antes = +(f.getAttribute("data-enviado-em") || 0);
    if (agora - antes < 10000) { ev.preventDefault(); return; }
    f.setAttribute("data-enviado-em", String(agora));
    var b = ev.submitter || f.querySelector("button[type=submit], button:not([type])");
    // desabilita depois do envio: desabilitar já no evento tiraria o name/value do botão (ex.: acao=bloquear) do formulário
    if (b) setTimeout(function () { b.disabled = true; b.setAttribute("data-rotulo", b.textContent); b.textContent = "Enviando…"; }, 0);
  });
  window.addEventListener("pageshow", function () {
    document.querySelectorAll("form[data-enviado-em]").forEach(function (f) { f.removeAttribute("data-enviado-em"); });
    document.querySelectorAll("button[data-rotulo]").forEach(function (b) { b.disabled = false; b.textContent = b.getAttribute("data-rotulo"); });
  });
  document.querySelectorAll(".sidebar a").forEach(function (a) {
    a.addEventListener("click", function () { var m = document.getElementById("menu-aberto"); if (m) m.checked = false; });
  });
  // Copiar (Pix copia e cola)
  document.querySelectorAll("[data-copiar]").forEach(function (b) {
    b.addEventListener("click", function () {
      var alvo = document.getElementById(b.getAttribute("data-copiar")); if (!alvo) return;
      var feito = function () { var t = b.textContent; b.textContent = "Copiado ✓"; setTimeout(function () { b.textContent = t; }, 2000); };
      if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(alvo.value).then(feito, function () { alvo.select(); document.execCommand("copy"); feito(); });
      else { alvo.select(); document.execCommand("copy"); feito(); }
    });
  });
  // Código de 6 dígitos: só números
  var c = document.getElementById("codigo");
  if (c) c.addEventListener("input", function () { c.value = c.value.replace(/\D/g, "").slice(0, 6); });
})();
