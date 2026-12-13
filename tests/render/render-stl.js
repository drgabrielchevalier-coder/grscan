// Renderiza STL aparado em PNG transparente: sirva a pasta com os STL (python3 -m http.server 8093) junto com render-stl.html e rode: node render-stl.js '[["nome","m=sup-ap,inf-ap&d=0,-1,0.05&up=0,0,1&dist=1.25"]]'
const { chromium } = require("playwright");
(async () => {
  const b = await chromium.launch({ args: ["--use-gl=angle", "--use-angle=swiftshader", "--enable-unsafe-swiftshader"] });
  const views = JSON.parse(process.argv[2]);
  for (const [n, qs] of views) {
    const p = await b.newPage({ viewport: { width: 2400, height: 1600 } });
    p.on("console", (x) => x.type() === "error" && console.log(n, x.text()));
    await p.goto(`http://127.0.0.1:8093/r.html?w=2400&h=1600&${qs}`);
    await p.waitForFunction(() => window.pronto, null, { timeout: 300000 });
    console.log(n, JSON.stringify(await p.evaluate(() => window.info)));
    await p.locator("canvas").screenshot({ path: `${n}.png`, omitBackground: true }); await p.close();
  }
  await b.close();
})();
