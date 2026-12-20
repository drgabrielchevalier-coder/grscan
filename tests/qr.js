// Confere que o QR gerado no PHP (app/vendor/qrcode) é idêntico ao da biblioteca JS do mesmo autor (usada no Prótea).
// Uso: node tests/qr.js
const { execFileSync } = require("child_process");
const path = require("path");
const qrcode = require("./vendor/qrcode-generator-1.4.4.js");
const RAIZ = path.join(__dirname, "..");
const textos = ["https://grscan.implantstore.com.br/guia/?c=GR7KQ2M9XHT4", "https://grscan.implantstore.com.br/guia/?c=GRP4T7HN2KVB", "GR23456789AB", "https://grscan.implantstore.com.br/guia/?c=GRZZZZZZZZZZ&x=1"];
let falhas = 0;
for (const t of textos) {
  const php = execFileSync("php", ["-r", "require '" + RAIZ + "/app/guias-pdf.php'; echo implode(\"\\n\", guia_qr_matriz($argv[1]));", t]).toString().trim().split("\n");
  // mesmo critério do PHP: modo pelo conteúdo (número, alfanumérico ou byte), menor versão que cabe, correção M
  const modo = /^[0-9]+$/.test(t) ? "Numeric" : /^[0-9A-Z $%*+\-./:]+$/.test(t) ? "Alphanumeric" : "Byte";
  let js = null;
  for (let v = 1; v <= 40 && !js; v++) { try { const q = qrcode(v, "M"); q.addData(t, modo); q.make(); js = q; } catch (e) { /* não coube */ } }
  const n = js.getModuleCount(); const m = [];
  for (let r = 0; r < n; r++) { let l = ""; for (let c = 0; c < n; c++) l += js.isDark(r, c) ? "1" : "0"; m.push(l); }
  const ok = m.join("\n") === php.join("\n");
  console.log((ok ? "PASS" : "FAIL") + " qr idêntico ao do Prótea: " + t.slice(-24) + " (" + n + "x" + n + ")");
  if (!ok) falhas++;
}
console.log(`\n${textos.length - falhas}/${textos.length} passaram`);
process.exit(falhas ? 1 : 0);
