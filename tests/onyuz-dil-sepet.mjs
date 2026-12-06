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

const DILLER_KISA = [ [ 'tr', '🇹🇷', 'Türkçe' ], [ 'en', '🇬🇧', 'English' ], [ 'de', '🇩🇪', 'Deutsch' ], [ 'fr', '🇫🇷', 'Français' ], [ 'es', '🇪🇸', 'Español' ], [ 'it', '🇮🇹', 'Italiano' ], [ 'ru', '🇷🇺', 'Русский' ], [ 'ar', '🇸🇦', 'العربية' ], [ 'fi', '🇫🇮', 'Suomi' ], [ 'no', '🇳🇴', 'Norsk' ] ];

const DILLER = Array.from( { length: 29 }, ( _, i ) => DILLER_KISA[ i ] || [ 'x' + i, '🏳️', 'Dil ' + i ] );

const FIKSTUR = `<!doctype html><html lang="tr"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/modules/qr-ceviri/assets/css/ceviri.css">
<link rel="stylesheet" href="/modules/qr-chatbot/assets/css/sepet.css">
<link rel="stylesheet" href="/modules/_qmo-ortak/assets/css/floating-layer-states.css">
<link rel="stylesheet" href="/modules/yorum-feedback/assets/css/bill-panel.css">
<style>html{scroll-behavior:smooth}body{margin:0;font-family:sans-serif;background:#111;color:#eee}
header{height:70px;display:flex;align-items:center;padding:0 8px}
#alttaki{position:absolute;left:10px;top:120px;width:220px;height:60px}
#uzun{height:2400px;position:relative}#iz{position:absolute;top:1000px;left:10px;width:50px;height:20px;background:#0a0}
#cagri{position:fixed;left:0;right:0;bottom:0;height:64px;background:#222;z-index:2147482600}
#chatbot{position:fixed;right:16px;bottom:78px;width:56px;height:56px;border-radius:50%;background:#555;z-index:2147482600}
.gemini-chat-overlay{display:none}</style>
</head><body>
<header><div class="qrmenu-lang-dropdown qrmenu-flags-only-mod" data-rma-lang="tr">
<button class="qrmenu-current-btn" type="button" aria-haspopup="listbox" aria-label="Dil seç"><div class="qrmenu-current-left"><span class="qrmenu-current-flag">🇹🇷</span><span class="qrmenu-current-text">Türkçe</span></div><span class="qrmenu-arrow" aria-hidden="true">▼</span></button>
<div class="qrmenu-options-panel" role="listbox">${ DILLER.map( ( [ k, f, n ] ) => `<button type="button" role="option" aria-selected="${ k === 'tr' }" onclick="qrmenuTranslate('${ k }','${ f }','${ n }')"><span class="qrmenu-opt-flag">${ f }</span><span class="qrmenu-opt-text">${ n }</span></button>` ).join( '' ) }</div>
</div></header>
<div id="uzun"><div id="iz"></div></div><div id="cagri" class="qmo-cagri-bar"></div><div class="gemini-shortcode-container"><div class="gemini-chat-toggle-btn" id="chatbot" role="button" tabindex="0"></div>
<div class="gemini-chat-overlay"><div class="gemini-chat-log"></div><div class="gemini-chat-input-area"><textarea class="gemini-chat-input"></textarea><button type="button" class="gemini-chat-send"></button></div></div></div>
<div class="rma-modal-overlay" id="modal" style="position:fixed;inset:0;z-index:999990;background:rgba(0,0,0,.6);display:none"><div class="rma-modal-box" style="position:absolute;left:0;right:0;bottom:0;height:60vh;background:#1b1b1b"><textarea class="qmo-not" id="mnot" style="position:absolute;left:12px;right:12px;bottom:90px;height:90px"></textarea><div id="mqty" style="position:absolute;left:12px;bottom:40px;width:200px;height:44px;background:#333"></div></div></div>
<button id="alttaki" type="button" onclick="window.__alttaki=(window.__alttaki||0)+1">Alttaki düğme</button>
<div class="qmo-sepet-root" id="qmo-sepet-root">
<div class="qmo-bar" id="qmo-bar" role="button" tabindex="0" aria-label="Sepeti aç"><svg class="qmo-bar-ikon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M2 3h3l3 12h10l2-8H6" fill="none" stroke="currentColor" stroke-width="2"/></svg><span class="qmo-bar-badge" id="qmo-badge">0</span><span class="qmo-bar-r" id="qmo-bar-tot">0 ₺</span></div>
<div class="qmo-ov" id="qmo-ov"></div>
<div class="qmo-dr" id="qmo-dr" role="dialog" aria-label="Sepet"><div class="qmo-dr-h"><div class="qmo-dr-bas"><h3 id="qmo-dr-title">Sepetiniz</h3><span class="qmo-dr-sub" id="qmo-dr-sub"></span></div><button type="button" class="qmo-x" id="qmo-x" aria-label="Kapat">×</button></div>
<div class="qmo-list" id="qmo-list"></div>
<div class="qmo-ft"><div class="qmo-tot"><b id="qmo-t-top">Toplam</b><span id="qmo-tot">0 ₺</span></div><div class="qmo-yak" id="qmo-yak"></div><div class="qmo-tl" id="qmo-tl-not"></div><button type="button" class="qmo-send" id="qmo-send">Siparişi Gönder</button></div></div>
<div class="qmo-toast" id="qmo-toast"></div></div>
<script>window.qmoSepet={endpoint:'',restNonce:'',kur:{},ajaxUrl:'/ajax',nonce:'n',analitik:false,masa:'bahce-6',i18n:{},para:{fiyat:{tr:'{n} ₺'}}};</script>
<script src="/modules/qr-ceviri/assets/js/ceviri.js"></script>
<script src="/modules/qr-chatbot/assets/js/sepet.js"></script>
<script>window.qmoChatShared={istek:function(){return Promise.resolve({success:true,data:{}});},metin:function(k,y){return y;}};window.qmoData={ajaxUrl:'/ajax',nonce:'n',masa:'bahce-6',oturumAnahtari:'t1'};</script>
<script src="/modules/qr-chatbot/assets/js/chatbot.js"></script>
</body></html>`;

const TIP = { '.js': 'text/javascript', '.css': 'text/css' };
const sunucu = http.createServer( ( q, r ) => {
	const u = new URL( q.url, 'http://x' );
	if ( u.pathname === '/ajax' ) {
		let govde = '';
		q.on( 'data', ( c ) => { govde += c; } );
		q.on( 'end', () => {
			r.writeHead( 200, { 'Content-Type': 'application/json' } );
			if ( /action=gemini_chat_req/.test( govde ) ) {   // asistan yanıtı: ürün kartlı
				return r.end( JSON.stringify( { success: true, data: { mesaj: 'Size şunu öneririm', urunler: [ { id: '81', ad: 'Sebzeli Güveç', fiyat: '210 ₺', fiyatSayi: 210 } ] } } ) );
			}
			r.end( JSON.stringify( { success: true, data: { oneriler: [ { pid: 90, ad: 'Ayran', fiyat: 35, img: '' }, { pid: 91, ad: 'Künefe', fiyat: 120, img: '' } ] } } ) );
		} );
		return;
	}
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

// WCAG kontrast: 'rgb(r, g, b)' / 'rgba(...)' → oran. Yarı saydam üst renk, verilen zemin üstüne bileşilir.
const rgbAl = ( c ) => c.match( /[\d.]+/g ).map( Number );
const lum = ( [ r, g, b ] ) => { const f = ( v ) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 ); }; return 0.2126 * f( r ) + 0.7152 * f( g ) + 0.0722 * f( b ); };
const kontrast = ( on, zemin ) => {
	const o = rgbAl( on ); const z = rgbAl( zemin ); const a = o.length > 3 ? o[ 3 ] : 1;
	const k = [ 0, 1, 2 ].map( ( i ) => o[ i ] * a + z[ i ] * ( 1 - a ) );
	const l1 = lum( k ); const l2 = lum( z );
	return ( Math.max( l1, l2 ) + 0.05 ) / ( Math.min( l1, l2 ) + 0.05 );
};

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

	console.log( '2) Sepet çubuğu (hap) + toplam' );
	await sayfa.goto( ADRES, { waitUntil: 'load' } );
	const SEPET = [ { id: 'Kayseri Mantısı', pid: 78, ad: 'Kayseri Mantısı', fiyat: 220, adet: 1, not: '', img: '' } ];
	await sayfa.evaluate( ( s ) => { sessionStorage.removeItem( 'rma_dil' ); sessionStorage.setItem( 'qmo_sepet:bahce-6', JSON.stringify( s ) ); }, SEPET );
	await sayfa.reload( { waitUntil: 'load' } );
	const hapDurum = () => sayfa.evaluate( () => {
		const r = ( e ) => { const b = e.getBoundingClientRect(); return { l: b.left, t: b.top, r: b.right, b: b.bottom, w: b.width, h: b.height }; };
		const bar = document.getElementById( 'qmo-bar' );
		return { bar: r( bar ), cagri: r( document.getElementById( 'cagri' ) ), bot: r( document.getElementById( 'chatbot' ) ),
			metin: bar.textContent.replace( /\s+/g, ' ' ).trim(), gorunur: getComputedStyle( bar ).display !== 'none', sinif: bar.className,
			rozet: document.getElementById( 'qmo-badge' ).textContent, toplam: document.getElementById( 'qmo-bar-tot' ).textContent.trim() };
	} );
	let h = await hapDurum();
	dogrula( h.gorunur && h.bar.h >= 44 && h.bar.h <= 48, 'hap yüksekliği 44–48 px (' + h.bar.h + ')' );
	dogrula( h.bar.w < 200, 'hap içeriğe göre dar (' + Math.round( h.bar.w ) + ' px)' );
	dogrula( ! /Sepet/.test( h.metin ) && /^1\s*220/.test( h.metin ), '"Sepet" yazısı yok; yalnız adet + toplam: "' + h.metin + '"' );
	const kesisir = ( x, y ) => x.l < y.r && x.r > y.l && x.t < y.b && x.b > y.t;
	dogrula( h.bar.b <= h.cagri.t && h.bar.b > h.cagri.t - 24, 'çağrı çubuğunun hemen üstünde (boşluk ' + Math.round( h.cagri.t - h.bar.b ) + ' px)' );
	dogrula( ! kesisir( h.bar, h.cagri ) && ! kesisir( h.bar, h.bot ), 'çağrı çubuğu ve chatbot düğmesiyle çakışmaz' );
	dogrula( h.bar.l <= 16 && h.bar.l >= 8, 'sol altta (sol boşluk ' + h.bar.l + ' px)' );
	dogrula( ! /qmo-buyu/.test( h.sinif ), 'sayfa yüklenince büyüme animasyonu çalışmaz' );

	// Chatbot SAĞDA (varsayılan): hap solda, çakışma yok. Chatbot SOLDA: PHP hapı sağa alır (qmo-bar--sag).
	// Chatbot ile hap AYNI kenarda: sepet.js hapı chatbot düğmesinin üstüne istifler.
	const taraf = async ( botSol, hapSag ) => {
		await sayfa.evaluate( ( [ bs, hs ] ) => {
			const c = document.getElementById( 'chatbot' );
			c.style.left = bs ? '16px' : 'auto'; c.style.right = bs ? 'auto' : '16px';
			document.getElementById( 'qmo-bar' ).classList.toggle( 'qmo-bar--sag', hs );
			window.dispatchEvent( new Event( 'resize' ) );
		}, [ botSol, hapSag ] );
		return hapDurum();
	};
	h = await taraf( false, false );
	dogrula( h.bar.r < h.bot.l && ! kesisir( h.bar, h.bot ), 'chatbot sağda: hap solda, çakışma yok' );
	h = await taraf( true, true );
	dogrula( h.bar.l > h.bot.r && h.bar.r >= 370 && ! kesisir( h.bar, h.bot ) && ! kesisir( h.bar, h.cagri ), 'chatbot solda: hap sağda (karşı kenar), çakışma yok' );
	h = await taraf( true, false );
	dogrula( ! kesisir( h.bar, h.bot ) && ! kesisir( h.bar, h.cagri ) && h.bar.b <= h.bot.t && h.bot.t - h.bar.b < 16 && h.bar.l < h.bot.r, 'aynı kenarda: hap chatbot düğmesinin hemen üstüne istiflenir (boşluk ' + Math.round( h.bot.t - h.bar.b ) + ' px)' );
	h = await taraf( false, false );
	dogrula( ! await sayfa.evaluate( () => document.getElementById( 'qmo-bar' ).style.bottom ), 'çakışma kalkınca istif geri alınır' );

	// chatbot.js sepeteEkle(): depoyu yazar + 'qmo:sepet-degisti' yollar; çubuğu sepet.js çizer.
	await sayfa.evaluate( () => {
		const k = 'qmo_sepet:bahce-6'; const s = JSON.parse( sessionStorage.getItem( k ) || '[]' );
		s.push( { id: 'Sebzeli Güveç', pid: 81, ad: 'Sebzeli Güveç', fiyat: 210, adet: 1, not: '', img: '' } );
		sessionStorage.setItem( k, JSON.stringify( s ) );
		window.dispatchEvent( new CustomEvent( 'qmo:sepet-degisti' ) );
	} );
	h = await hapDurum();
	dogrula( '2' === h.rozet && /430/.test( h.toplam ), 'çekmece açılmadan çubuk "2 · 430 ₺" (rozet ' + h.rozet + ', toplam ' + h.toplam + ')' );
	dogrula( /qmo-buyu/.test( h.sinif ), 'ürün eklenince tek seferlik büyüme sınıfı' );
	const anim = await sayfa.evaluate( () => { const a = document.getElementById( 'qmo-bar' ).getAnimations().find( ( x ) => x.animationName === 'qmo-bar-buyu' ); return a ? a.effect.getTiming().duration : 0; } );
	dogrula( 250 === anim, 'büyüme animasyonu 250 ms (' + anim + ')' );
	const sepetPhp = fs.readFileSync( path.join( KOK, 'modules/qr-chatbot/includes/shortcode-sepet.php' ), 'utf8' );
	dogrula( /'left' === qmo_chatbot_ayar\( 'qmo_chatbot_position' \)/.test( sepetPhp ) && /qmo-bar--sag/.test( sepetPhp ), 'PHP: chatbot soldaysa hap sağ kenara alınır' );
	const chatbotKaynak = fs.readFileSync( path.join( KOK, 'modules/qr-chatbot/assets/js/chatbot.js' ), 'utf8' );
	dogrula( /dispatchEvent\(\s*new CustomEvent\(\s*'qmo:sepet-degisti'/.test( chatbotKaynak ) && ! /qmo-bar-tot/.test( chatbotKaynak ), 'chatbot.js olay yollar, fiyat biçimlemez' );

	const azaltilmis = await tarayici.newContext( { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, reducedMotion: 'reduce' } );
	const sa = await azaltilmis.newPage();
	await sa.goto( ADRES, { waitUntil: 'load' } );
	await sa.evaluate( ( s ) => { sessionStorage.setItem( 'qmo_sepet:bahce-6', JSON.stringify( s ) ); window.dispatchEvent( new CustomEvent( 'qmo:sepet-degisti' ) ); }, SEPET );
	await sa.evaluate( ( s ) => { const k = 'qmo_sepet:bahce-6'; const a = JSON.parse( sessionStorage.getItem( k ) ); a[ 0 ].adet = 2; sessionStorage.setItem( k, JSON.stringify( a ) ); window.dispatchEvent( new CustomEvent( 'qmo:sepet-degisti' ) ); } );
	dogrula( 'none' === await sa.evaluate( () => getComputedStyle( document.getElementById( 'qmo-bar' ) ).animationName ), 'prefers-reduced-motion: animasyon kapalı' );
	await azaltilmis.close();

	console.log( '2b) GERÇEK chatbot.js: Sepete Ekle → olay → çubuk toplamı' );
	await sayfa.goto( ADRES, { waitUntil: 'load' } );
	await sayfa.evaluate( ( s ) => { sessionStorage.removeItem( 'rma_dil' ); sessionStorage.setItem( 'qmo_sepet:bahce-6', JSON.stringify( s ) ); }, SEPET );
	await sayfa.reload( { waitUntil: 'load' } );
	await sayfa.evaluate( () => { window.__olay = 0; window.addEventListener( 'qmo:sepet-degisti', () => { window.__olay++; } ); } );
	dogrula( /220/.test( await sayfa.locator( '#qmo-bar-tot' ).innerText() ), 'başlangıç çubuğu 220 ₺' );
	await sayfa.evaluate( () => {
		document.querySelector( '.gemini-chat-input' ).value = 'güveç önerir misin';
		document.querySelector( '.gemini-chat-send' ).click();
	} );
	await sayfa.waitForSelector( '.gemini-urun-sepete', { state: 'attached', timeout: 4000 } );
	await sayfa.evaluate( () => document.querySelector( '.gemini-urun-sepete' ).click() );
	await sayfa.waitForTimeout( 100 );
	const gc = await sayfa.evaluate( () => ( { olay: window.__olay, rozet: document.getElementById( 'qmo-badge' ).textContent, toplam: document.getElementById( 'qmo-bar-tot' ).textContent.trim(),
		cekmece: document.getElementById( 'qmo-dr' ).classList.contains( 'qmo-on' ), buyu: document.getElementById( 'qmo-bar' ).classList.contains( 'qmo-buyu' ) } ) );
	dogrula( gc.olay >= 1, 'gerçek chatbot.js "qmo:sepet-degisti" olayını yolladı' );
	dogrula( '2' === gc.rozet && /430/.test( gc.toplam ) && ! gc.cekmece, 'çekmece açılmadan çubuk "2 · 430 ₺" (' + gc.rozet + ' · ' + gc.toplam + ')' );
	dogrula( gc.buyu, 'asistandan eklemede hap büyüme animasyonu aldı' );

	console.log( '2c) Hap katman çakışmaları (ürün modalı, dil paneli, çağrı paneli, çekmece)' );
	await sayfa.goto( ADRES, { waitUntil: 'load' } );
	await sayfa.evaluate( ( s ) => { sessionStorage.removeItem( 'rma_dil' ); sessionStorage.setItem( 'qmo_sepet:bahce-6', JSON.stringify( s ) ); }, SEPET );
	await sayfa.reload( { waitUntil: 'load' } );
	const barGoruntu = () => sayfa.evaluate( () => {
		const bar = document.getElementById( 'qmo-bar' ); const b = bar.getBoundingClientRect();
		const x = b.left + b.width / 2; const y = b.top + b.height / 2;
		const e = document.elementFromPoint( x, y );
		return { gorunur: getComputedStyle( bar ).visibility !== 'hidden' && getComputedStyle( bar ).display !== 'none', ustte: !! e && !! e.closest( '#qmo-bar' ), ust: e ? ( e.id || e.className ) : '' };
	} );
	let g = await barGoruntu();
	dogrula( g.gorunur && g.ustte, 'modal kapalıyken hap görünür ve en üstte' );

	// Ürün detay modalı (menü): not alanı ve miktar satırı hapla çakışan bölgede.
	const hapKutu = await sayfa.evaluate( () => { const b = document.getElementById( 'qmo-bar' ).getBoundingClientRect(); return { l: b.left, r: b.right, t: b.top, b: b.bottom }; } );
	for ( const sinif of [ 'rma-modal-overlay', 'qrms-detail-overlay' ] ) {
		await sayfa.evaluate( ( c ) => { const m = document.getElementById( 'modal' ); m.className = c + ' open'; m.style.display = 'block'; }, sinif );
		await sayfa.waitForTimeout( 450 );   // sepet.js yoklama aralığı (400 ms) da çalışsın
		g = await barGoruntu();
		const kapali = await sayfa.evaluate( ( hr ) => {
			// Probe: öğenin hapla (kapalıyken ölçülen) kesişim bölgesinin ortası — hap görünürse orayı o yakalar.
			const nokta = ( id ) => {
				const r = document.getElementById( id ).getBoundingClientRect();
				const l = Math.max( r.left, hr.l ); const rr = Math.min( r.right, hr.r ); const t = Math.max( r.top, hr.t ); const b = Math.min( r.bottom, hr.b );
				if ( l >= rr || t >= b ) { return { id: 'kesisim-yok' }; }
				return document.elementFromPoint( ( l + rr ) / 2, ( t + b ) / 2 );
			};
			return { not: nokta( 'mnot' ).id, qty: nokta( 'mqty' ).id };
		}, hapKutu );
		dogrula( ! g.gorunur, 'modal açıkken (' + sinif + ') hap görünür değil' );
		dogrula( 'mnot' === kapali.not && 'mqty' === kapali.qty, 'modal açıkken "Ürün notu" ve miktar satırı hapla kapanmıyor (' + kapali.not + ', ' + kapali.qty + ')' );
		await sayfa.evaluate( () => { const m = document.getElementById( 'modal' ); m.className = ''; m.style.display = 'none'; } );
		await sayfa.waitForTimeout( 450 );
		g = await barGoruntu();
		dogrula( g.gorunur && g.ustte, 'modal kapanınca (' + sinif + ') hap geri gelir' );
	}

	// Dil paneli açıkken hap görünmez (999999 katman).
	await sayfa.locator( 'button.qrmenu-current-btn' ).tap();
	g = await barGoruntu();
	dogrula( ! g.gorunur, 'dil paneli açıkken hap görünür değil' );
	await sayfa.locator( 'button.qrmenu-current-btn' ).tap();
	g = await barGoruntu();
	dogrula( g.gorunur, 'dil paneli kapanınca hap geri gelir' );

	// Hesap/garson sonrası puanlama paneli (.qrm-bp, z-index 9999).
	await sayfa.evaluate( () => document.body.insertAdjacentHTML( 'beforeend', '<div class="qrm-bp" id="bp" style="position:fixed;left:0;right:0;bottom:64px;height:300px;z-index:9999;background:#fff"></div>' ) );
	g = await barGoruntu();
	dogrula( ! g.gorunur, 'çağrı/puanlama paneli açıkken hap görünür değil' );
	await sayfa.evaluate( () => document.getElementById( 'bp' ).remove() );
	g = await barGoruntu();
	dogrula( g.gorunur, 'panel kapanınca hap geri gelir' );

	// Sepet çekmecesi: hap çekmecenin ALTINDA kalır (üstüne binmez).
	await sayfa.locator( '#qmo-bar' ).tap();
	await sayfa.waitForTimeout( 400 );
	g = await barGoruntu();
	dogrula( ! g.ustte, 'çekmece açıkken hap çekmecenin üstüne binmez (üstteki: ' + g.ust + ')' );
	await sayfa.locator( '#qmo-x' ).tap();

	console.log( '3) Çekmece: kaydırma kilidi + başlık + Yanına ekleyin' );
	await sayfa.evaluate( () => {
		const k = 'qmo_sepet:bahce-6';
		const s = JSON.parse( sessionStorage.getItem( k ) );
		for ( let i = 0; i < 8; i++ ) { s.push( { id: 'Ürün ' + i, pid: 200 + i, ad: 'Ürün ' + i, fiyat: 50, adet: 1, not: '', img: '' } ); }
		sessionStorage.setItem( k, JSON.stringify( s ) );
	} );
	await sayfa.reload( { waitUntil: 'load' } );
	// Gerçek sayfa kaydırması (tekerlek); html'de scroll-behavior:smooth var — yerleşmesini bekle.
	await sayfa.mouse.move( 200, 300 );
	await sayfa.mouse.wheel( 0, 937 );
	await sayfa.waitForTimeout( 1200 );
	await sayfa.evaluate( () => window.__y0 = window.scrollY );
	dogrula( await sayfa.evaluate( () => window.scrollY > 0 ), 'gerçek sayfa kaydırması var (scrollY ' + await sayfa.evaluate( () => window.scrollY ) + ')' );
	const izTop = () => sayfa.evaluate( () => Math.round( document.getElementById( 'iz' ).getBoundingClientRect().top ) );
	const onceY = await sayfa.evaluate( () => window.scrollY );
	const onceIz = await izTop();
	await sayfa.locator( '#qmo-bar' ).tap();
	await sayfa.waitForTimeout( 400 );
	dogrula( await sayfa.evaluate( () => document.getElementById( 'qmo-dr' ).classList.contains( 'qmo-on' ) ), 'çekmece açıldı' );
	dogrula( await sayfa.evaluate( () => getComputedStyle( document.body ).position === 'fixed' ), 'açıkken body kilitli (position: fixed)' );
	dogrula( onceIz === await izTop(), 'açılışta sayfa görsel olarak yerinden oynamadı (iz ' + onceIz + ' px)' );
	const liste0 = await sayfa.evaluate( () => document.getElementById( 'qmo-list' ).scrollTop );
	const lb = await sayfa.locator( '#qmo-list' ).boundingBox();
	await sayfa.mouse.move( lb.x + lb.width / 2, lb.y + lb.height / 2 );
	for ( let i = 0; i < 12; i++ ) { await sayfa.mouse.wheel( 0, 300 ); await sayfa.waitForTimeout( 30 ); }
	await sayfa.mouse.wheel( 0, -5000 );
	await sayfa.mouse.wheel( 0, 5000 );   // listenin ucunda fazladan kaydırma: zincirlenmemeli
	await sayfa.waitForTimeout( 200 );
	const liste1 = await sayfa.evaluate( () => document.getElementById( 'qmo-list' ).scrollTop );
	dogrula( liste1 > liste0, 'çekmece içi kaydırma çalışır (scrollTop ' + liste0 + ' → ' + liste1 + ')' );
	dogrula( onceIz === await izTop(), 'çekmecede kaydırınca arka sayfa kaymadı (iz ' + await izTop() + ' px)' );
	dogrula( 'contain' === await sayfa.evaluate( () => getComputedStyle( document.getElementById( 'qmo-list' ) ).overscrollBehaviorY ), 'overscroll-behavior: contain' );

	const bas = await sayfa.evaluate( () => {
		const t = document.getElementById( 'qmo-dr-title' ); const cs = getComputedStyle( t );
		return { px: cs.fontSize, w: cs.fontWeight, f: cs.fontFamily, renk: cs.color, sub: document.getElementById( 'qmo-dr-sub' ).textContent.trim() };
	} );
	dogrula( '20px' === bas.px && '700' === bas.w && /Manrope/.test( bas.f ) && ! /Playfair|serif$/.test( bas.f.split( ',' )[ 0 ] ), 'başlık 20px Manrope 700 (' + bas.px + ' ' + bas.w + ')' );
	dogrula( kontrast( bas.renk, 'rgb(10,10,12)' ) >= 12, 'başlık beyaza yakın (' + bas.renk + ')' );
	dogrula( /^9\s+ürün$/.test( bas.sub ), 'alt satır "N ürün": "' + bas.sub + '"' );

	await sayfa.waitForSelector( '.qmo-ups-c', { timeout: 3000 } );
	await sayfa.locator( '.qmo-ups' ).scrollIntoViewIfNeeded();
	const ups = await sayfa.evaluate( () => {
		const cs = ( q, p ) => getComputedStyle( document.querySelector( q ) )[ p ];
		return { ad: cs( '.qmo-ups-n', 'color' ), fy: cs( '.qmo-ups-p', 'color' ), bas: cs( '.qmo-ups-t', 'color' ), zemin: cs( '.qmo-ups-c', 'backgroundColor' ),
			adOp: cs( '.qmo-ups-n', 'opacity' ), fyOp: cs( '.qmo-ups-p', 'opacity' ), basOp: cs( '.qmo-ups-t', 'opacity' ),
			cerceve: cs( '.qmo-ups-b', 'borderTopColor' ), cerceveW: parseFloat( cs( '.qmo-ups-b', 'borderTopWidth' ) ), btnRenk: cs( '.qmo-ups-b', 'color' ),
			btn: document.querySelector( '.qmo-ups-b' ).getBoundingClientRect().height, listeZemin: cs( '.qmo-dr', 'backgroundColor' ) };
	} );
	const kn = kontrast( ups.ad, ups.zemin ); const kf = kontrast( ups.fy, ups.zemin ); const kb = kontrast( ups.bas, ups.listeZemin );
	dogrula( kn >= 4.5, 'ürün adı kontrastı ' + kn.toFixed( 2 ) + ':1 (' + ups.ad + ' / ' + ups.zemin + ')' );
	dogrula( kf >= 4.5, 'fiyat kontrastı ' + kf.toFixed( 2 ) + ':1 (' + ups.fy + ')' );
	dogrula( kb >= 4.5, '"Yanına ekleyin" başlığı kontrastı ' + kb.toFixed( 2 ) + ':1 (' + ups.bas + ')' );
	dogrula( '1' === ups.adOp && '1' === ups.fyOp && '1' === ups.basOp, 'opacity ile solgunlaştırma yok' );
	dogrula( ups.cerceveW >= 1 && kontrast( ups.cerceve, ups.zemin ) >= 3, '"+" düğmesi sınırlı: ' + ups.cerceveW + 'px, çerçeve kontrastı ' + kontrast( ups.cerceve, ups.zemin ).toFixed( 2 ) + ':1' );
	dogrula( kontrast( ups.btnRenk, ups.zemin ) >= 4.5 && ups.btn >= 44, '"+" işareti okunur, hedef ≥ 44 px (' + ups.btn + ')' );

	await sayfa.locator( '#qmo-x' ).tap();
	await sayfa.waitForTimeout( 100 );
	dogrula( ! ( await sayfa.evaluate( () => document.getElementById( 'qmo-dr' ).classList.contains( 'qmo-on' ) ) ), 'kapat düğmesi çekmeceyi kapatır' );
	await sayfa.waitForTimeout( 800 );
	dogrula( onceY === await sayfa.evaluate( () => window.scrollY ), 'kapanınca scrollY aynen geri (' + onceY + ' → ' + await sayfa.evaluate( () => window.scrollY ) + ')' );
	dogrula( await sayfa.evaluate( () => getComputedStyle( document.body ).position !== 'fixed' && ! document.body.style.top ), 'kilit tamamen kalktı' );

	console.log( '4) Dil listesi içinde kaydırma' );
	await sayfa.evaluate( () => window.scrollTo( 0, 0 ) );
	await sayfa.locator( 'button.qrmenu-current-btn' ).tap();
	const kutu = await sayfa.locator( '.qrmenu-options-panel' ).boundingBox();
	const kaydirilabilir = await sayfa.evaluate( () => { const p = document.querySelector( '.qrmenu-options-panel' ); return p.scrollHeight > p.clientHeight; } );
	dogrula( kaydirilabilir, 'panel kaydırılabilir (29 dil)' );
	await sayfa.mouse.move( kutu.x + kutu.width / 2, kutu.y + kutu.height / 2 );
	await sayfa.mouse.wheel( 0, 150 );
	await sayfa.waitForTimeout( 250 );
	d = await panelDurum();
	const pst = await sayfa.evaluate( () => document.querySelector( '.qrmenu-options-panel' ).scrollTop );
	dogrula( pst > 0 && d.acik && d.display !== 'none', 'liste içinde kaydırınca panel açık kalır (scrollTop ' + pst + ')' );
	await sayfa.evaluate( () => window.scrollBy( 0, 80 ) );
	await sayfa.waitForTimeout( 150 );
	d = await panelDurum();
	dogrula( ! d.acik, 'sayfa kaydırması paneli yine kapatır (mevcut davranış)' );
} finally {
	await tarayici.close();
	sunucu.close();
}

console.log( hata ? `✗ ${ hata } doğrulama başarısız (${ say })` : `Tüm testler geçti (${ say } doğrulama)` );
process.exit( hata ? 1 : 0 );
