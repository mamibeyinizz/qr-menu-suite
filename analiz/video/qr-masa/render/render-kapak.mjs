import { createRequire } from 'node:module'; const R = createRequire(import.meta.url); const { chromium } = R(process.env.PW_PATH || 'playwright');
import { serve } from './serve.mjs'; import fs from 'node:fs';
const out = process.argv[2]; fs.mkdirSync(out, { recursive: true }); const { server, base } = await serve();
const b = await chromium.launch({ args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'] }); const info = {};
for (const v of ['A', 'B']) { const p = await b.newPage({ viewport: { width: 1080, height: 1920 } }); p.on('pageerror', (e) => console.log('ERR', e.message));
  await p.goto(base + '/analiz/video/qr-masa/render/kapak.html?v=' + v); await p.waitForFunction('window.__ready', null, { timeout: 30000 });
  info[v] = await p.evaluate(() => window.__info); await p.screenshot({ path: `${out}/ham-${v}.png` }); await p.close(); }
fs.writeFileSync(`${out}/info.json`, JSON.stringify(info, null, 1)); console.log(JSON.stringify(info)); await b.close(); server.close();
