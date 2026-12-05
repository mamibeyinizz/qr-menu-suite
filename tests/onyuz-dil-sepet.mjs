/**
 * Gerçek Chromium (Playwright) önyüz testi — iki müşteri tarafı regresyonu:
 *
 *  1) Dil seçici paneli (qr-ceviri/ceviri.js): bayrağa ikinci dokunuş, panel dışına
 *     dokunuş ve bir dil seçimi paneli GÖRSEL olarak kapatmalı; kapalı panel
 *     altındaki düğmeye gelen dokunuşu yakalamamalı. (positionOpenPanel satır içi
 *     display:flex yazıyordu, resetPanelPosition temizlemiyordu.)
 *  2) Sepet çekmecesi (qr-chatbot/sepet.js): sepet başka bir betik tarafından
 *     (chatbot "Sepete Ekle" ile aynı depolama anahtarı ve biçimi) yazıldığında
 *     çekmece açılışta listeyi ve toplamı güncel durumdan çizmeli.
 *
 * Fikstür sayfası, kısa kodların ürettiği işaretlemeyi (shortcodes.php
 * rma_ceviri_dropdown_html, shortcode-sepet.php qmo_sepet_shortcode) taklit eder;
 * JS/CSS dosyaları depodaki gerçek dosyalardır. Ağa çıkılmaz.
 *
 * Çalıştırma: node tests/onyuz-dil-sepet.mjs   (çıkış kodu 0 = geçti)
 */
import { createRequire } from 'module';
import http from 'http';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const KOK = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );

const DILLER = [ [ 'tr', '🇹🇷', 'Türkçe' ], [ 'en', '🇬🇧', 'English' ], [ 'de', '🇩🇪', 'Deutsch' ], [ 'fr', '🇫🇷', 'Français' ], [ 'es', '🇪🇸', 'Español' ], [ 'it', '🇮🇹', 'Italiano' ], [ 'ru', '🇷🇺', 'Русский' ], [ 'ar', '🇸🇦', 'العربية' ], [ 'fi', '🇫🇮', 'Suomi' ], [ 'no', '🇳🇴', 'Norsk' ] ];

const FIKSTUR = `<!doctype html><html lang="tr"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/modules/qr-ceviri/assets/css/ceviri.css">
<link rel="stylesheet" href="/modules/qr-chatbot/assets/css/sepet.css">
<style>body{margin:0;font-family:sans-serif;background:#111;color:#eee}
header{height:70px;display:flex;align-items:center;padding:0 8px}
#alttaki{position:absolute;left:10px;top:120px;width:220px;height:60px}</style>
</head><body>
<header><div class="qrmenu-lang-dropdown qrmenu-flags-only-mod" data-rma-lang="tr">
<button class="qrmenu-current-btn" type="button" aria-haspopup="listbox" aria-label="Dil seç"><div class="qrmenu-current-left"><span class="qrmenu-current-flag">🇹🇷</span><span class="qrmenu-current-text">Türkçe</span></div><span class="qrmenu-arrow" aria-hidden="true">▼</span></button>
<div class="qrmenu-options-panel" role="listbox">${ DILLER.map( ( [ k, f, n ] ) => `<button type="button" role="option" aria-selected="${ k === 'tr' }" onclick="qrmenuTranslate('${ k }','${ f }','${ n }')"><span class="qrmenu-opt-flag">${ f }</span><span class="qrmenu-opt-text">${ n }</span></button>` ).join( '' ) }</div>
</div></header>
<button id="alttaki" type="button" onclick="window.__alttaki=(window.__alttaki||0)+1">Alttaki düğme</button>
<div class="qmo-sepet-root" id="qmo-sepet-root">
<div class="qmo-bar" id="qmo-bar" role="button" tabindex="0" aria-label="Sepeti aç"><div class="qmo-bar-l"><span class="qmo-bar-badge" id="qmo-badge">0</span><span id="qmo-bar-txt">Sepet</span></div><div class="qmo-bar-r" id="qmo-bar-tot">0 ₺</div></div>
<div class="qmo-ov" id="qmo-ov"></div>
<div class="qmo-dr" id="qmo-dr" role="dialog" aria-label="Sepet"><div class="qmo-dr-h"><h3 id="qmo-dr-title">Sepetiniz</h3><button type="button" class="qmo-x" id="qmo-x" aria-label="Kapat">×</button></div>
<div class="qmo-list" id="qmo-list"></div>
<div class="qmo-ft"><div class="qmo-tot"><b id="qmo-t-top">Toplam</b><span id="qmo-tot">0 ₺</span></div><div class="qmo-yak" id="qmo-yak"></div><div class="qmo-tl" id="qmo-tl-not"></div><button type="button" class="qmo-send" id="qmo-send">Siparişi Gönder</button></div></div>
<div class="qmo-toast" id="qmo-toast"></div></div>
<script>window.qmoSepet={endpoint:'',restNonce:'',kur:{},ajaxUrl:'',nonce:'',analitik:false,masa:'bahce-6',i18n:{},para:{fiyat:{tr:'{n} ₺'}}};</script>
<script src="/modules/qr-ceviri/assets/js/ceviri.js"></script>
<script src="/modules/qr-chatbot/assets/js/sepet.js"></script>
</body></html>`;

const TIP = { '.js': 'text/javascript', '.css': 'text/css' };
const sunucu = http.createServer( ( q, r ) => {
	const u = new URL( q.url, 'http://x' );
	if ( u.pathname === '/' ) {
		r.writeHead( 200, { 'Content-Type': 'text/html; charset=utf-8' } ); return r.end( FIKSTUR );
	}
	const dosya = path.join( KOK, path.normalize( u.pathname ) );
	if ( ! dosya.startsWith( KOK + path.sep ) || ! /^\/modules\/.+\.(js|css)$/.test( u.pathname ) || ! fs.existsSync( dosya ) ) {
		r.writeHead( 404 ); return r.end();
	}
	r.writeHead( 200, { 'Content-Type': TIP[ path.extname( dosya ) ] } ); fs.createReadStream( dosya ).pipe( r );
} );
await new Promise( ( c ) => sunucu.listen( 0, '127.0.0.1', c ) );
const ADRES = 'http://127.0.0.1:' + sunucu.address().port + '/';

let hata = 0;
let say = 0;
function dogrula( kosul, mesaj ) {
	say++;
	if ( kosul ) {
		console.log( '  ✓ ' + mesaj );
	} else {
		hata++; console.log( '  ✗ ' + mesaj );
	}
}

const tarayici = await chromium.launch();
const baglam = await tarayici.newContext( { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'tr-TR' } );
const sayfa = await baglam.newPage();
sayfa.on( 'pageerror', ( e ) => { hata++; console.log( '  ✗ sayfa hatası: ' + e.message ); } );
// Dil seçimi sayfayı ?lang= ile yeniden yükler; test sayfası kalsın diye yönlendirme kesilir.
await sayfa.route( /[?&]lang=/, ( r ) => r.fulfill( { status: 204, body: '' } ) );   // 204: tarayıcı sayfada kalır

const panelDurum = () => sayfa.evaluate( () => {
	const p = document.querySelector( '.qrmenu-options-panel' );
	return { acik: p.classList.contains( 'open' ), display: getComputedStyle( p ).display, satirIci: p.getAttribute( 'style' ) || '' };
} );
const alttakiUstte = () => sayfa.evaluate( () => {
	const b = document.getElementById( 'alttaki' ).getBoundingClientRect();
	const e = document.elementFromPoint( b.left + 30, b.top + b.height / 2 );
	return !! e && !! e.closest( '#alttaki' );
} );

try {
	await sayfa.goto( ADRES, { waitUntil: 'load' } );

	console.log( '1) Dil seçici paneli' );
	dogrula( await alttakiUstte(), 'başlangıçta alttaki düğme dokunulabilir' );
	await sayfa.locator( 'button.qrmenu-current-btn' ).tap();
	let d = await panelDurum();
	dogrula( d.acik && d.display !== 'none', 'bayrağa dokununca liste açılır' );
	dogrula( ! ( await alttakiUstte() ), 'açık liste alttaki düğmenin üstünde (senaryo gerçekten çakışıyor)' );

	await sayfa.locator( 'button.qrmenu-current-btn' ).tap();
	d = await panelDurum();
	dogrula( ! d.acik && d.display === 'none', 'bayrağa ikinci dokunuş paneli kapatır (display: ' + d.display + ')' );
	dogrula( ! /display/.test( d.satirIci ), 'kapanışta satır içi display kalmaz' );
	dogrula( await alttakiUstte(), 'kapanınca alttaki düğme en üstte' );
	await sayfa.locator( '#alttaki' ).tap( { timeout: 2000 } ).catch( () => {} );
	dogrula( 1 === await sayfa.evaluate( () => window.__alttaki || 0 ), 'alttaki düğmeye dokunuş ona ulaşır' );
	dogrula( 'tr' === await sayfa.evaluate( () => document.querySelector( '.qrmenu-lang-dropdown' ).getAttribute( 'data-rma-lang' ) ) &&
		'Türkçe' === await sayfa.locator( '.qrmenu-current-text' ).innerText(), 'hiçbir dil seçilmedi, Türkçe kaldı' );

	await sayfa.locator( 'button.qrmenu-current-btn' ).tap();
	await sayfa.evaluate( () => { const p = document.querySelector( '.qrmenu-options-panel' ); p.scrollTop = 200; } );
	await sayfa.touchscreen.tap( 330, 500 );
	d = await panelDurum();
	dogrula( ! d.acik && d.display === 'none', 'liste kaydırılıp panel dışına dokunulunca kapanır' );

	await sayfa.locator( 'button.qrmenu-current-btn' ).tap();
	await sayfa.locator( '.qrmenu-options-panel button', { hasText: 'English' } ).tap();
	await sayfa.waitForTimeout( 150 );
	d = await panelDurum();
	dogrula( ! d.acik && d.display === 'none', 'dil seçilince panel kapanır' );
	dogrula( 'English' === await sayfa.locator( '.qrmenu-current-text' ).innerText(), 'seçim düğmeye yansır (mevcut çeviri davranışı)' );

	console.log( '2) Sepet çekmecesi' );
	await sayfa.goto( ADRES, { waitUntil: 'load' } );
	// Önyüzde sepete bir ürün eklenmiş olsun (sepet.js yazmış gibi), sonra chatbot.js sepeteEkle() ile
	// aynı anahtar ('qmo_sepet:' + masa) ve kayıt biçimiyle ikinci ürünü ekle.
	await sayfa.evaluate( () => {
		const k = 'qmo_sepet:bahce-6';
		sessionStorage.setItem( k, JSON.stringify( [ { id: 'Kayseri Mantısı', pid: 78, ad: 'Kayseri Mantısı', fiyat: 220, adet: 1, not: '', img: '' } ] ) );
	} );
	await sayfa.reload( { waitUntil: 'load' } );
	await sayfa.evaluate( () => {
		const k = 'qmo_sepet:bahce-6'; const s = JSON.parse( sessionStorage.getItem( k ) || '[]' );
		s.push( { id: 'Sebzeli Güveç', pid: 81, ad: 'Sebzeli Güveç', fiyat: 210, adet: 1, not: '', img: '' } );
		sessionStorage.setItem( k, JSON.stringify( s ) );
		// chatbot.js sepetCubuguGuncelle(): yalnız rozeti ve çubuğu günceller.
		document.getElementById( 'qmo-badge' ).textContent = 2; document.getElementById( 'qmo-bar' ).classList.add( 'qmo-on' );
	} );
	await sayfa.locator( '#qmo-bar' ).tap();
	await sayfa.waitForTimeout( 150 );
	const sepet = await sayfa.evaluate( () => ( {
		acik: document.getElementById( 'qmo-dr' ).classList.contains( 'qmo-on' ),
		urunler: [ ...document.querySelectorAll( '#qmo-list .qmo-it-ad' ) ].map( ( e ) => e.textContent.trim() ),
		toplam: document.getElementById( 'qmo-tot' ).textContent.trim(),
		cubuk: document.getElementById( 'qmo-bar-tot' ).textContent.trim(),
	} ) );
	dogrula( sepet.acik, 'çekmece açıldı' );
	dogrula( sepet.urunler.includes( 'Sebzeli Güveç' ) && sepet.urunler.includes( 'Kayseri Mantısı' ) && 2 === sepet.urunler.length, 'asistandan eklenen ürün listede (' + sepet.urunler.join( ', ' ) + ')' );
	dogrula( /430/.test( sepet.toplam ) && /430/.test( sepet.cubuk ), 'toplam doğru: ' + sepet.toplam );

	await sayfa.locator( '#qmo-x' ).tap();
	dogrula( ! ( await sayfa.evaluate( () => document.getElementById( 'qmo-dr' ).classList.contains( 'qmo-on' ) ) ), 'kapat düğmesi çekmeceyi kapatır' );
} finally {
	await tarayici.close();
	sunucu.close();
}

console.log( hata ? `✗ ${ hata } doğrulama başarısız (${ say })` : `Tüm testler geçti (${ say } doğrulama)` );
process.exit( hata ? 1 : 0 );
