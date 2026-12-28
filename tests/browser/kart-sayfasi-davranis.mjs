/**
 * Menü Yönetimi kart/liste sayfaları — gerçek Chromium, çalışan WordPress
 * (tests/docker) üzerinde. Üç kontrol:
 *
 *  1) "Diğer" sayfası: dosya seçmek formu kirli işaretler; kendi dosya formunun
 *     gönderimi uyarıya takılmaz; başka formda kaydedilmemiş değişiklik varsa
 *     yükleme uyarıyla durur (iptalde yükleme yapılmaz, onayda tamamlanır).
 *  2) Slider listesi: 3 gerçek slayt (görselli, görselsiz, uzun başlık) ile
 *     1250 / 768 / 390 px: başlık boyutu, düğme ile çakışma, işlem bağlantıları,
 *     yatay taşma. Ekran görüntüleri os.tmpdir()/qa-kart-shots altına yazılır.
 *  3) Görünüm sayfası kategori çubuğu (.rma-nav), 390 px dokunma: yatay kaydırma
 *     çubuğu kaydırır, sayfa kaymaz; dikey kaydırma sayfayı kaydırır, çubuk kaymaz.
 *
 * Fikstürler (ürün + slayt) wp-cli ile kurulur ve bitişte silinir. Görsel:
 * tests/fixtures/qa-slider-test.png.
 *
 * Çalıştırma (WordPress ayakta olmalı: cd tests/docker && docker compose up -d db wordpress):
 *   node tests/browser/kart-sayfasi-davranis.mjs
 * Çıkış kodu: 0 = hepsi geçti, 1 = en az bir kontrol başarısız.
 */
import { createRequire } from 'module';
import fs from 'fs';
import os from 'os';
import path from 'path';
import { execFileSync } from 'child_process';
import { fileURLToPath } from 'url';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const KOK = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const DOCKER_DIR = path.join(KOK, 'tests', 'docker');
const BASE = process.env.QRMS_BASE || 'http://localhost:8080';
const ADMIN = { user: 'admin', pass: 'admin_test_pw' };
const ISARET = 'QA-KART-TEST';
const SHOTS = path.join(os.tmpdir(), 'qa-kart-shots');
const GENISLIK = [1250, 768, 390];

let basarili = 0;
const hatalar = [];
function kontrol(ad, kosul, ayrinti = '') {
	if (kosul) { basarili++; console.log('  ✓', ad); }
	else { hatalar.push(ad); console.log('  ✗', ad, ayrinti ? '— ' + ayrinti : ''); }
}

function compose(args, opts = {}) {
	return execFileSync('docker', ['compose', 'run', '--rm', ...(opts.user ? ['--user', opts.user] : []), '--entrypoint', opts.entry || 'wp', 'wpcli', ...args],
		{ cwd: DOCKER_DIR, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim().split('\n').pop();
}
const wp = (...args) => compose(['--allow-root', ...args]);
const urunSayisi = (baslik) => Number(wp('post', 'list', '--post_type=rma_menu_item', `--title=${baslik}`, '--format=count'));

function fiksturKur() {
	// Yükleme dizini konteynerde www-data'ya ait olmalı (wpcli kendi yazamaz).
	execFileSync('docker', ['compose', 'exec', '-T', 'wordpress', 'sh', '-c',
		'mkdir -p wp-content/uploads && chown -R www-data:www-data wp-content/uploads'], { cwd: DOCKER_DIR, stdio: 'ignore' });
	const betik = [
		'W="wp --allow-root"',
		`for id in $($W post list --s=${ISARET} --post_type=rma_menu_item,qmo_slide --format=ids --post_status=any); do $W post delete $id --force >/dev/null; done`,
		`IMG=$($W post create --post_type=rma_menu_item --post_status=publish --post_title="${ISARET} Ürün görselli" --porcelain)`,
		`NOIMG=$($W post create --post_type=rma_menu_item --post_status=publish --post_title="${ISARET} Ürün görselsiz" --porcelain)`,
		`$W media import /var/www/html/wp-content/plugins/qr-menu-suite/tests/fixtures/qa-slider-test.png --post_id=$IMG --featured_image --porcelain >/dev/null`,
		`S1=$($W post create --post_type=qmo_slide --post_status=publish --post_title="${ISARET} Görselli slayt" --menu_order=1 --porcelain)`,
		`S2=$($W post create --post_type=qmo_slide --post_status=publish --post_title="${ISARET} Görselsiz slayt" --menu_order=2 --porcelain)`,
		`S3=$($W post create --post_type=qmo_slide --post_status=publish --post_title="${ISARET} Çok uzun başlıklı slayt: Hafta sonuna özel akşam menüsü, şef tarafından hazırlanan mevsim tabakları ve aile paketleri" --menu_order=3 --porcelain)`,
		`$W post meta update $S1 _qmo_slide_urun_1 $IMG >/dev/null`,
		`$W post meta update $S2 _qmo_slide_urun_1 $NOIMG >/dev/null`,
		`$W post meta update $S3 _qmo_slide_urun_1 $IMG >/dev/null`,
		`$W post meta update $S3 _qmo_slide_urun_2 $NOIMG >/dev/null`,
		'echo FIKSTUR_OK',
	].join('\n');
	const cikti = compose([], { user: 'www-data', entry: 'bash' }).length; // ısınma yok; asıl çağrı aşağıda
	void cikti;
	const sonuc = execFileSync('docker', ['compose', 'run', '--rm', '--user', 'www-data', '--entrypoint', 'bash', 'wpcli', '-c', betik],
		{ cwd: DOCKER_DIR, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
	if (!/FIKSTUR_OK/.test(sonuc)) throw new Error('fikstür kurulamadı: ' + sonuc.slice(-300));
}

function kayitlariTemizle() {
	const idler = wp('post', 'list', `--s=${ISARET}`, '--post_type=rma_menu_item,qmo_slide', '--format=ids', '--post_status=any');
	if (idler) wp('post', 'delete', ...idler.split(/\s+/), '--force');
}

async function giris(p) {
	await p.goto(BASE + '/wp-login.php');
	await p.fill('#user_login', ADMIN.user);
	await p.fill('#user_pass', ADMIN.pass);
	await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
}

// ---------------------------------------------------------------- 1) Diğer
async function kontrol1(b) {
	console.log('\n[1] Diğer sayfası — dosya yükleme ve kaydedilmemiş değişiklik uyarısı');
	const ctx = await b.newContext({ viewport: { width: 1250, height: 900 } });
	const p = await ctx.newPage();
	const diyaloglar = [];
	let kabul = false;
	p.on('dialog', (d) => { diyaloglar.push(d.type()); kabul ? d.accept() : d.dismiss(); });
	await giris(p);
	const ac = () => p.goto(BASE + '/wp-admin/admin.php?page=qrms-rm-diger');
	const kirlilik = () => p.evaluate(() => Array.from(document.querySelectorAll('#qrms-shell-content form')).map((f) => f.dataset.qaDirty));
	const csvHazirla = async (baslik) => {
		const satirlar = await p.evaluate(() => JSON.parse(document.getElementById('rma-csv-sample').dataset.csv));
		satirlar[1][0] = baslik;
		const dosya = path.join(os.tmpdir(), baslik.replace(/\s+/g, '_') + '.csv');
		fs.writeFileSync(dosya, satirlar.map((r) => r.join(',')).join('\n'), 'utf8');
		return dosya;
	};
	const GONDER = 'input[name=rma_submit_csv]';

	// 1a: yalnız dosya formu.
	await ac();
	const baslikA = `${ISARET} dosya-A ${Date.now()}`;
	await p.setInputFiles('#rma_csv_file', await csvHazirla(baslikA));
	const kirA = await p.evaluate(() => document.getElementById('rma_csv_file').form.dataset.qaDirty);
	kontrol('dosya seçmek kendi formunu kirli işaretler', kirA === '1', `qaDirty=${kirA}`);
	diyaloglar.length = 0;
	await Promise.all([p.waitForURL(/rma_csv_sonuc/, { timeout: 30000 }), p.click(GONDER)]);
	kontrol('kendi kirli dosya formu gönderimi uyarı açmaz', diyaloglar.length === 0, diyaloglar.join(','));
	kontrol('yükleme tamamlanır: ürün veritabanında', urunSayisi(baslikA) === 1, `sayı=${urunSayisi(baslikA)}`);
	kontrol('yükleme sonucu başarı bildirir', /rma_csv_sonuc=ok/.test(p.url()), p.url());

	// 1b: başka formda (sepet onay kutusu) kaydedilmemiş değişiklik.
	await ac();
	const baslikB = `${ISARET} dosya-B ${Date.now()}`;
	await p.evaluate(() => document.getElementById('qmo-sepet-aktif').click());
	const kirB = await kirlilik();
	kontrol('başka formdaki değişiklik o formu kirli işaretler', kirB[0] === '1', `qaDirty=${kirB[0]}`);
	await p.setInputFiles('#rma_csv_file', await csvHazirla(baslikB));
	diyaloglar.length = 0;
	const url0 = p.url();
	await p.click(GONDER);
	await p.waitForTimeout(1500);
	kontrol('başka kirli form varken yükleme uyarıyla durur (tek beforeunload)',
		diyaloglar.length === 1 && diyaloglar[0] === 'beforeunload', diyaloglar.join(','));
	kontrol('uyarı iptal edilince sayfa kalır', p.url() === url0, p.url());
	kontrol('uyarı iptalinde ürün yazılmaz', urunSayisi(baslikB) === 0, `sayı=${urunSayisi(baslikB)}`);

	kabul = true;
	diyaloglar.length = 0;
	await Promise.all([p.waitForURL(/rma_csv_sonuc/, { timeout: 30000 }).catch(() => {}), p.click(GONDER)]);
	kontrol('uyarı onaylanınca yükleme tamamlanır', urunSayisi(baslikB) === 1, `sayı=${urunSayisi(baslikB)}`);
	await ctx.close();
}

// ---------------------------------------------------------------- 2) Slider
async function kontrol2(b) {
	console.log('\n[2] Slider listesi — 3 slayt (görselli, görselsiz, uzun başlık)');
	fs.mkdirSync(SHOTS, { recursive: true });
	for (const w of GENISLIK) {
		const ctx = await b.newContext({ viewport: { width: w, height: 900 }, hasTouch: w < 800, isMobile: w < 800 });
		const p = await ctx.newPage();
		await giris(p);
		await p.goto(BASE + `/wp-admin/edit.php?post_type=qmo_slide&s=${ISARET}`);
		await p.waitForTimeout(400);
		const o = await p.evaluate(() => {
			const vw = document.documentElement.clientWidth;
			const satirlar = Array.from(document.querySelectorAll('#the-list tr')).map((tr) => {
				const t = tr.querySelector('.row-title');
				const r = t.getBoundingClientRect();
				const tg = tr.querySelector('.toggle-row');
				const tgr = tg ? tg.getBoundingClientRect() : null;
				const overlap = !!tgr && tgr.width > 0 && !(tgr.right <= r.left || tgr.left >= r.right || tgr.bottom <= r.top || tgr.top >= r.bottom);
				const acts = Array.from(tr.querySelectorAll('.row-actions a')).map((a) => {
					const q = a.getBoundingClientRect();
					return { txt: a.textContent.trim(), h: Math.round(q.height), vis: getComputedStyle(a.closest('.row-actions')).opacity !== '0' };
				});
				return { title: t.textContent.trim(), fs: parseFloat(getComputedStyle(t).fontSize), h: Math.round(r.height), right: Math.round(r.right), overlap, acts };
			});
			const h1 = document.querySelector('.qrms-shell__title');
			return { vw, scrollW: document.documentElement.scrollWidth, h1: parseFloat(getComputedStyle(h1).fontSize), satirlar };
		});
		await p.screenshot({ path: path.join(SHOTS, `slider-${w}.png`), fullPage: true });
		console.log(`  — ${w}px: ekran görüntüsü ${path.join(SHOTS, `slider-${w}.png`)}`);
		kontrol(`${w}px: yatay taşma yok`, o.scrollW <= o.vw, `scrollW=${o.scrollW} vw=${o.vw}`);
		kontrol(`${w}px: 3 slayt satırı`, o.satirlar.length === 3, `satır=${o.satirlar.length}`);
		kontrol(`${w}px: başlık 15px (OKH-1 gövde)`, o.satirlar.every((s) => s.fs === 15), o.satirlar.map((s) => s.fs).join(','));
		kontrol(`${w}px: başlık sağ kenarda taşmıyor`, o.satirlar.every((s) => s.right <= o.vw), o.satirlar.map((s) => s.right).join(','));
		kontrol(`${w}px: başlık ile ▼ düğmesi çakışmıyor`, o.satirlar.every((s) => !s.overlap));
		kontrol(`${w}px: her satırda 2 işlem bağlantısı var`, o.satirlar.every((s) => s.acts.length === 2));
		if (w <= 782) {
			kontrol(`${w}px: işlem bağlantıları dokunmayla görünür`, o.satirlar.every((s) => s.acts.every((a) => a.vis)));
		} else {
			let acikMi = 'hover-engellendi';
			try {
				await p.hover('#the-list tr:first-child .row-title', { timeout: 3000 });
				await p.waitForTimeout(300);
				acikMi = await p.evaluate(() => getComputedStyle(document.querySelector('#the-list tr:first-child .row-actions')).opacity);
			} catch (e) { /* başlık üzerine gelinemedi: kontrol başarısız sayılır */ }
			kontrol(`${w}px: işlem bağlantıları satır üzerine gelince açılır`, acikMi === '1', `opacity=${acikMi}`);
			// Satır üstündeyken başlık kutusunun ızgara noktalarını tara: nokta .row-title
			// dışındaki bir öğeye (örn. gizli işlem kutusu) düşüyorsa tıklama başlığa ulaşmaz.
			const kesisim = await p.evaluate(() => {
				const tr = document.querySelector('#the-list tr:first-child');
				const t = tr.querySelector('.row-title').getBoundingClientRect();
				const a = tr.querySelector('.row-actions').getBoundingClientRect();
				let nokta = 0, engel = 0;
				for (let fx = 0.05; fx <= 0.95; fx += 0.1) for (let fy = 0.1; fy <= 0.9; fy += 0.1) {
					const el = document.elementFromPoint(t.left + t.width * fx, t.top + t.height * fy);
					nokta++;
					if (!el || !el.closest('.row-title')) engel++;
				}
				const ortusur = !(a.right <= t.left || a.left >= t.right || a.bottom <= t.top || a.top >= t.bottom);
				return { nokta, engel, ortusur };
			});
			kontrol(`${w}px: satır üstündeyken başlığın hiçbir noktası tıklamayı başka öğeye vermez`, kesisim.engel === 0, `${kesisim.engel}/${kesisim.nokta} nokta engelli`);
			kontrol(`${w}px: işlem kutusu başlıkla üst üste binmez`, !kesisim.ortusur);
		}
		if (w <= 782) {
			kontrol(`${w}px: işlem bağlantıları en az 44px`, o.satirlar.every((s) => s.acts.every((a) => a.h >= 44)),
				o.satirlar.map((s) => s.acts.map((a) => a.h).join('/')).join(' | '));
			kontrol(`${w}px: liste H1 22px`, o.h1 === 22, `h1=${o.h1}`);
		}
		if (w === 390) {
			const uzun = o.satirlar.find((s) => /Çok uzun/.test(s.title));
			kontrol('390px: uzun başlık kırılıp okunur (en az 3 satır)', !!uzun && uzun.h >= 60, uzun ? `yükseklik=${uzun.h}` : 'satır yok');
		}
		await ctx.close();
	}
}

// ---------------------------------------------------------------- 3) Kategori şeridi dokunma
async function kontrol3(b) {
	console.log('\n[3] Görünüm — kategori şeridi (.rma-nav), 390px dokunma');
	const ctx = await b.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });
	const p = await ctx.newPage();
	await giris(p);
	await p.goto(BASE + '/wp-admin/admin.php?page=qrms-rm-gorunum');
	const cdp = await ctx.newCDPSession(p);
	const durum = () => p.evaluate(() => ({ sol: document.querySelector('.rma-nav').scrollLeft, y: Math.round(scrollY) }));
	const merkez = () => p.evaluate(() => {
		const q = document.querySelector('.rma-nav').getBoundingClientRect();
		return { x: q.left + q.width / 2, y: q.top + q.height / 2 };
	});
	// Parmak hareketi: adım adım dokunma olayları (hasTouch ile gerçek dokunma yolu).
	async function surukle(x0, y0, dx, dy, adim = 12) {
		await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: x0, y: y0, id: 1 }] });
		for (let i = 1; i <= adim; i++) {
			await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: x0 + dx * i / adim, y: y0 + dy * i / adim, id: 1 }] });
			await p.waitForTimeout(16);
		}
		await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
		await p.waitForTimeout(700);
	}
	// Nav'ı ekranın ortasına getir; sayfa en alta dayanmasın (dikey testin payı olsun).
	await p.evaluate(() => document.querySelector('.rma-nav').scrollIntoView({ block: 'center' }));
	await p.evaluate(() => scrollBy(0, -300));
	await p.waitForTimeout(300);
	const m = await merkez();
	const s0 = await durum();

	await surukle(m.x + 60, m.y, -180, 0);
	const s1 = await durum();
	kontrol('sola kaydırma kategori çubuğunu kaydırır', s1.sol > 100, `sol=${s0.sol}→${s1.sol}`);
	kontrol('yatay kaydırmada sayfa dikey kaymaz', Math.abs(s1.y - s0.y) <= 2, `y=${s0.y}→${s1.y}`);

	await surukle(m.x + 60, m.y, 180, 0);
	const s2 = await durum();
	kontrol('sağa kaydırma çubuğu başa döndürür', s2.sol < 10, `sol=${s2.sol}`);

	// Dikey: navın üstünden aşağı çekmek sayfayı yukarı kaydırır, çubuk kaymaz.
	const y0 = (await durum()).y;
	await surukle(m.x, m.y, 0, 200);
	const s3 = await durum();
	kontrol('dikey kaydırma sayfayı kaydırır', y0 - s3.y >= 120, `y=${y0}→${s3.y}`);
	kontrol('dikey kaydırmada çubuk yatay kaymaz', s3.sol === s2.sol, `sol=${s2.sol}→${s3.sol}`);
	await ctx.close();
}

(async () => {
	const b = await chromium.launch({ args: ['--no-sandbox'] });
	try {
		fiksturKur();
		for (const [ad, fn] of [['1', kontrol1], ['2', kontrol2], ['3', kontrol3]]) {
			try { await fn(b); } catch (e) { hatalar.push(`bölüm ${ad} çöktü`); console.log(`  ✗ bölüm ${ad} çöktü —`, e.message.split('\n')[0]); }
		}
	} finally {
		try { kayitlariTemizle(); } catch (e) { console.log('temizlik atlandı:', e.message); }
		await b.close();
	}
	console.log(`\nSonuç: ${basarili} geçti, ${hatalar.length} başarısız`);
	process.exit(hatalar.length ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
