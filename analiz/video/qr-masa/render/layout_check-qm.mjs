// QR Masa düzen denetimi: her kare (750) için DOM ölçümü. Çıkış kodu 1 = ihlal var.
import { createRequire } from 'node:module'; const R = createRequire(import.meta.url); const { chromium } = R(process.env.PW_PATH || 'playwright');
import { serve } from './serve.mjs'; import fs from 'node:fs';
const TL = R('../timeline-qm.js'); const { server, base } = await serve();
const b = await chromium.launch({ args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'] });
const p = await b.newPage({ viewport: { width: 1080, height: 1920 } });
await p.goto(base + '/analiz/video/qr-masa/render/qm.html'); await p.waitForFunction('window.__ready');
const N = Math.round(TL.DUR * TL.FPS), viol = [], notes = new Set(); let minFont = 999, minPlate = 999, holeMin = 9, minContrast = 99, minPlateContrast = 99;
const lum = (c) => { const v = c.match(/\d+(\.\d+)?/g).slice(0, 3).map((x) => { x /= 255; return x <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4; }); return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2]; };
const cr = (a, b) => { const A = lum(a), B = lum(b); return (Math.max(A, B) + 0.05) / (Math.min(A, B) + 0.05); };
for (let f = 0; f < N; f++) {
  const t = f / TL.FPS; const m = await p.evaluate((t) => {
    window.setT(t); const out = [];
    const effOp = (e) => { let o = 1; for (; e && e !== document.documentElement; e = e.parentElement) o *= parseFloat(getComputedStyle(e).opacity); return o; };
    const bgOf = (e) => { for (; e; e = e.parentElement) { const c = getComputedStyle(e).backgroundColor; if (!/rgba\(.*, 0\)|transparent/.test(c)) return c; } return 'rgb(244,241,232)'; };
    document.querySelectorAll('[data-role]').forEach((e) => {
      const o = effOp(e); if (o < 0.05) return; const r = e.getBoundingClientRect(), cs = getComputedStyle(e);
      let lines = 1; if (e.dataset.role === 'plate') lines = [...e.children].reduce((s, c) => s + Math.round(c.getBoundingClientRect().height / (parseFloat(cs.fontSize) * 1.15)), 0);
      if (e.dataset.role === 'bubble') lines = Math.round(e.lastElementChild.getBoundingClientRect().height / (parseFloat(cs.fontSize) * 1.15));
      out.push({ role: e.dataset.role, o, x0: r.left, y0: r.top, x1: r.right, y1: r.bottom, fs: parseFloat(cs.fontSize), col: cs.color, bg: bgOf(e), text: e.textContent.slice(0, 40), lines });
    });
    const q = (id) => parseFloat(getComputedStyle(document.getElementById(id)).opacity) || 0;
    const cards = [...document.querySelectorAll('.card')].reduce((m, c) => Math.max(m, parseFloat(c.style.opacity) || 0), 0);
    const holeSum = q('krokiWrap') + q('phs') + q('logoph') + cards + q('hookL');
    return { out, holeSum, bodyBg: getComputedStyle(document.body).backgroundColor };
  }, t);
  holeMin = Math.min(holeMin, m.holeSum); if (m.holeSum < 0.85) viol.push(`t=${t.toFixed(3)} boş çukur (B içerik toplamı ${m.holeSum.toFixed(2)})`);
  const vis = m.out.filter((e) => e.o > 0.05);
  for (const e of vis) {
    const tag = `t=${t.toFixed(3)} [${e.role}] "${e.text}"`;
    if (e.x0 < 65 - 0.5 || e.x1 > 1015 + 0.5) viol.push(`${tag} güvenli bölge dışı x ${e.x0.toFixed(0)}–${e.x1.toFixed(0)}`);
    if (e.y1 > 1248 + 0.5 && e.o > 0.05) viol.push(`${tag} D bölgesine taşıyor y1=${e.y1.toFixed(0)}`);
    if (e.role === 'label') { if (e.y0 < 270 - 1 || e.y1 > 330 + 1) viol.push(`${tag} A bölgesi dışı`); if (e.fs < 36) viol.push(`${tag} etiket <36px`); }
    else if (e.role === 'card') { notes.add('kart etiketi 30 px (≥40 kuralından muaf tutuldu: çizim içi "Masa n" etiketi)'); }
    else { minFont = Math.min(minFont, e.fs); if (e.fs < 40) viol.push(`${tag} yazı ${e.fs}px <40`); }
    if (e.role === 'hook') { if (e.fs < 96) viol.push(`${tag} kanca <96px`); if (e.y0 < 270 || e.y1 > 1020) viol.push(`${tag} B dışı`); }
    if (e.role === 'plate') { minPlate = Math.min(minPlate, e.fs); if (e.fs < 64) viol.push(`${tag} plaka <64px`); if (e.lines > 2) viol.push(`${tag} plaka ${e.lines} satır`); if (e.y0 < 1040 - 1 || e.y1 > 1236 + 1) viol.push(`${tag} C bölgesi dışı`); }
    if (['bubble', 'ph', 'badge'].includes(e.role) && (e.y0 < 330 - 1 || e.y1 > 1020 + 1)) viol.push(`${tag} B bölgesi dışı y ${e.y0.toFixed(0)}–${e.y1.toFixed(0)}`);
    if (e.role === 'bubble' && e.lines > 2) viol.push(`${tag} balon ${e.lines} satır`);
    if (e.o >= 0.9 && e.role !== 'card') { const bg = e.role === 'plate' || e.role === 'bubble' || e.role === 'badge' ? e.bg : m.bodyBg; const c = cr(e.col, bg); if (e.role === 'plate') minPlateContrast = Math.min(minPlateContrast, c); else minContrast = Math.min(minContrast, c);
      if (c < (e.role === 'plate' ? 7 : 4.5)) viol.push(`${tag} kontrast ${c.toFixed(2)}`); }
  }
  for (let i = 0; i < vis.length; i++) for (let j = i + 1; j < vis.length; j++) { const A = vis[i], B = vis[j]; if (A.role === 'card' && B.role === 'card') continue;
    if (['bubble', 'badge'].includes(A.role) && ['bubble', 'badge'].includes(B.role) && A.role === B.role && false) continue;
    const ix = Math.min(A.x1, B.x1) - Math.max(A.x0, B.x0), iy = Math.min(A.y1, B.y1) - Math.max(A.y0, B.y0);
    if (ix > 2 && iy > 2) viol.push(`t=${t.toFixed(3)} çakışma [${A.role}] "${A.text}" × [${B.role}] "${B.text}"`); }
  if (f === 0) { const h = vis.find((e) => e.role === 'hook'); if (!h || h.o < 0.99) viol.push('ilk karede kanca metni tam görünür değil'); }
}
// yasak kelime taraması (ekran metni)
const all = await p.evaluate(() => document.body.innerText + ' ' + [...document.querySelectorAll('.cblk,.bub,#hook,.ph')].map((e) => e.textContent).join(' '));
for (const w of ['sınırsız', 'ücretsiz', 'anında', 'devrim']) if (all.toLowerCase().includes(w)) viol.push('yasak kelime: ' + w); if (/\bAI\b/.test(all)) viol.push('yasak kelime: AI');
const dedup = [...new Set(viol)];
const rep = { kare: N, ihlal: dedup.length, enKucukEkranYazisi: minFont, enKucukPlaka: minPlate, enDusukKontrast: +minContrast.toFixed(2), enDusukPlakaKontrasti: +minPlateContrast.toFixed(2), bosCukurEnDusukToplam: +holeMin.toFixed(2), notlar: [...notes], ihlaller: dedup.slice(0, 60) };
fs.writeFileSync(new URL('../sheets/layout_check-qm.json', import.meta.url), JSON.stringify(rep, null, 1)); console.log(JSON.stringify(rep, null, 1));
await b.close(); server.close(); process.exit(dedup.length ? 1 : 0);
