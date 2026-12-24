/* GR Scan: movimentos do visual claro. Não mexe em formulário, preço nem envio. */
(function () {
  // Cartão de começo: abre o agendamento já com o trabalho marcado
  const abrir = document.querySelector("[data-open-booking]");
  const comeco = document.querySelector(".comeco");
  if (abrir && comeco) comeco.addEventListener("click", (e) => {
    const b = e.target.closest("button");
    if (!b) return;
    abrir.click();
    const op = [...document.querySelectorAll('#bk input[name="trabalho"]')].find((i) => i.value === b.dataset.trabalho);
    if (op) { op.checked = true; op.dispatchEvent(new Event("change", { bubbles: true })); }
  });

  // O botão flutuante do WhatsApp só entra depois da abertura
  const topo = () => document.body.classList.toggle("no-topo", scrollY < 260);
  topo(); addEventListener("scroll", topo, { passive: true });

  // Palavra que troca
  const troca = document.querySelector(".troca");
  if (troca && !matchMedia("(prefers-reduced-motion: reduce)").matches) {
    const p = [...troca.children];
    let i = 0, naTela = false;
    const largura = () => { const e = getComputedStyle(troca); troca.style.width = p[i].offsetWidth + parseFloat(e.paddingLeft) + parseFloat(e.paddingRight) + "px"; };
    document.fonts.ready.then(largura); addEventListener("resize", largura);
    new IntersectionObserver(([e]) => (naTela = e.isIntersecting)).observe(troca);
    setInterval(() => {
      if (!naTela || document.hidden) return;
      p.forEach((s) => s.classList.remove("foi"));
      p[i].classList.replace("on", "foi");
      i = (i + 1) % p.length;
      p[i].classList.add("on"); largura();
    }, 2300);
  }
})();
