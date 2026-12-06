/**
 * Gerçek Chromium (Playwright) önyüz testi — müşteri tarafı üç düzeltme:
 *
 *  1) Kampanya banner'ı (restoran-menu/frontend-banner-slider.css): Elementor'un
 *     `.elementor img{height:auto}` kuralı görseli slayttan kısa bırakıp altta boş
 *     şerit (köşeler yuvarlak görünmüyor / görsel kesik) yapıyordu.
 *  2) Kayar kategori şeridi (restoran-menu/rma-nav.css): tema `button{font-size:1rem}`
 *     reset'i yönetimdeki ölçüleri eziyordu (16px yazı); şerit gereksiz yüksekti.
 *  3) Açık temada sepet hapı ve çekmece bileşenlerinin okunurluğu (sepet.css + tema.css).
 *  4) Footer menü akordiyonu (header-footer-builder frontend.css/js).
 *
 * Fikstürler PHP'nin ürettiği işaretlemenin kopyasıdır; CSS/JS dosyaları depodaki
 * gerçek dosyalardır. Ağa çıkılmaz.   Çalıştırma: node tests/onyuz-ux-uc.mjs
 */
import { createRequire } from 'module';
import http from 'http';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const KOK = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );
const M = '/modules/';

const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="1600" height="900" viewBox="0 0 1600 900"><rect width="1600" height="900" fill="#c33"/></svg>';

const sayfalar = {
	'/banner': `<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="${ M }restoran-menu/includes/frontend-banner-slider.css">
<style>body{margin:0;background:#111}.elementor img{height:auto}img{height:auto;max-width:100%}</style></head><body><div class="elementor">
<div class="qmo-banner-root is-peek" style="--qmo-banner-oran:16 / 9;--qmo-banner-oran-mobil:16 / 9"><div class="qmo-banner-viewport"><div class="qmo-banner-track">
${ [ 0, 1, 2 ].map( ( i ) => `<div class="qmo-banner-slide${ 0 === i ? ' is-active' : '' }"><img class="qmo-banner-img" src="/img.svg" width="1600" height="900" alt=""></div>` ).join( '' ) }
</div></div></div></div></body></html>`,

	'/yorum': `<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="${ M }yorum-feedback/assets/css/frontend-form.css">
<style>body{margin:0;background:#000}.qrm-wrap-full{width:100%;max-width:800px;margin:0 auto;box-sizing:border-box}.qrm-form-box{background:#fff;padding:20px;border-radius:14px;height:200px}</style></head><body>
<div class="qrm-wrap-full qrm-wrap-gutter" id="a"><div class="qrm-form-box"></div></div>
<div class="qrm-bp__icerik"><div class="qrm-wrap-full" id="b"><div class="qrm-form-box"></div></div></div></body></html>`,

	'/nav': `<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<style>:root{--rma-nav-btn-ph:16px;--rma-nav-btn-pv:10px;--rma-nav-btn-gap:4px;--rma-nav-font-size:.83rem;--rma-nav-font-weight:600;--rma-nav-pt:12px;--rma-nav-pb:12px;--rma-nav-bg:#0a0a0a;--rma-nav-border:#333;--rma-nav-text:#ddd;--rma-nav-active:#c9a84c;--rma-text:#fff}body{margin:0;background:#111}</style>
<link rel="stylesheet" href="${ M }restoran-menu/assets/css/rma-nav.css">
<style>/* Tema reset'i rma-nav.css'den SONRA yüklenir */button,[type="button"]{font-size:1rem;padding:.5rem 1rem}
.rma-nav-btn.active{background:var(--rma-nav-active);border-radius:20px;padding-left:calc(var(--rma-nav-btn-ph) + 4px);padding-right:calc(var(--rma-nav-btn-ph) + 4px)}</style></head><body>
<div class="rma-wrap"><div class="rma-nav-wrapper"><nav class="rma-nav">
<button type="button" class="rma-nav-btn active">Öneriler</button><button type="button" class="rma-nav-btn">Ana Yemek</button><button type="button" class="rma-nav-btn">Kahvaltılık</button>
</nav></div></div></body></html>`,
};

function sepetSayfasi( tema ) {
	return `<!doctype html><html lang="tr"${ tema ? ` data-qrms-tema="${ tema }"` : '' }><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="${ M }header-footer-builder/assets/css/tema.css"><link rel="stylesheet" href="${ M }qr-chatbot/assets/css/sepet.css">
<style>body{margin:0;background:var(--qrms-t-bg,#111);color:var(--qrms-t-text,#eee)}</style></head><body>
<div class="qmo-sepet-root" id="qmo-sepet-root">
<div class="qmo-bar qmo-on" id="qmo-bar"><svg class="qmo-bar-ikon" viewBox="0 0 24 24" width="20" height="20"><path d="M2 3h3l3 12h10" fill="none" stroke="currentColor" stroke-width="2"/></svg><span class="qmo-bar-badge" id="qmo-badge">2</span><span class="qmo-bar-r" id="qmo-bar-tot">430 ₺</span></div>
<div class="qmo-dr qmo-on" id="qmo-dr"><div class="qmo-list"><div class="qmo-it"><textarea class="qmo-not" id="not" placeholder="Ürün notu (isteğe bağlı)…">Acısız olsun</textarea></div></div></div>
<div class="qmo-toast qmo-on" id="toast">Sepete eklendi</div></div></body></html>`;
}

function footerSayfasi( mod ) {
	const blok = ( id, baslik, ogeler ) => `<nav class="hfb-fb hfb-fb--menu hfb-fb--acc" aria-label="${ baslik }"><h3 class="hfb-footer__heading hfb-acc__heading"><button type="button" class="hfb-acc__btn" aria-expanded="false" aria-controls="hfb-acc-${ id }"><span class="hfb-acc__label">${ baslik }</span><span class="hfb-acc__chev" aria-hidden="true"></span></button></h3><div class="hfb-acc__panel" id="hfb-acc-${ id }"><div class="hfb-acc__inner"><ul class="hfb-footer__menu">${ ogeler.map( ( o ) => `<li><a href="#${ o }">${ o }</a></li>` ).join( '' ) }</ul></div></div></nav>`;
	return `<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="${ M }header-footer-builder/assets/css/frontend.css">
<style>body{margin:0;background:#0a0a0a;color:#eee}button{background:#c36;font-size:1rem;padding:.5rem 1rem}button:hover{background:#c36}</style></head><body>
<div class="hfb-footer-wrap" data-hfb="footer" data-hfb-acc="${ mod }"><footer class="hfb-footer" role="contentinfo"><div class="hfb-footer__cq"><div class="hfb-footer__row" style="--hfb-footer-row-cols:1"><div class="hfb-footer__col">
${ blok( 'a', 'Menü', [ 'Menü', 'Galeri', 'İletişim' ] ) }${ blok( 'b', 'Kurumsal', [ 'K.v.k.k', 'Gizlilik' ] ) }
</div></div></div></footer></div><script src="${ M }header-footer-builder/assets/js/frontend.js"></script></body></html>`;
}


function formSayfasi( kutulu ) {
	const satir = ( ad ) => `<div class="qrm-rating-row"><span>${ ad }</span><div class="qrm-rating-stars">${ [ 5, 4, 3, 2, 1 ].map( ( n ) => `<input type="radio" id="${ ad }${ n }" name="${ ad }" value="${ n }"><label for="${ ad }${ n }"></label>` ).join( '' ) }</div></div>`;
	return `<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="${ M }yorum-feedback/assets/css/frontend-form.css">
<style>body{margin:0;background:#101010;color:#eee;font-family:sans-serif}
/* PHP'nin kapsamlı satır içi stilinin kopyası (forms/render.php + form-render.php) */
.qrm-cf-scope-1{width:100%;color:#eee;box-sizing:border-box}.qrm-cf-scope-1 *{box-sizing:border-box}
.qrm-cf-scope-1 .qrm-cf-form{background:#181818;padding:20px;border-radius:16px;border:1px solid #333}
.qrm-cf-scope-1 .qrm-multi-rating{width:100%;display:flex;flex-direction:column;gap:14px;margin-bottom:8px;padding:18px 16px;background:#202020;border-radius:10px}
.qrm-cf-scope-1 .qrm-rating-row{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px 12px}
.qrm-cf-scope-1 .qrm-rating-row>span{font-weight:600;font-size:15px;line-height:30px}
.qrm-cf-scope-1 .qrm-rating-stars{display:inline-flex;flex-direction:row-reverse;gap:2px}
.qrm-cf-scope-1 .qrm-rating-stars input{position:absolute;opacity:0;width:1px;height:1px}
.qrm-cf-scope-1 .qrm-rating-stars label{cursor:pointer;font-size:30px;color:#cbd5e1;line-height:1;margin:0}
.qrm-cf-scope-1 .qrm-rating-stars label:before{content:'★'}
.qrm-cf-scope-1 .qrm-rating-stars input:checked ~ label{color:#f59e0b}</style></head><body>
<div class="qrm-cf-scope qrm-cf-scope-1${ kutulu ? '' : ' qrm-form-fullbleed' }"><div class="qrm-cf-form"><form class="qrm-cf-form-el"><div class="qrm-multi-rating">${ satir( 'Hizmet' ) }${ satir( 'Lezzet ve sunum' ) }${ satir( 'Temizlik' ) }</div></form></div></div>
</body></html>`;
}

const TIP = { '.js': 'text/javascript', '.css': 'text/css' };
const sunucu = http.createServer( ( q, r ) => {
	const u = new URL( q.url, 'http://x' );
	if ( u.pathname === '/img.svg' ) {
		r.writeHead( 200, { 'Content-Type': 'image/svg+xml' } ); return r.end( SVG );
	}
	let html = sayfalar[ u.pathname ];
	if ( u.pathname.startsWith( '/sepet' ) ) {
		html = sepetSayfasi( u.searchParams.get( 'tema' ) || '' );
	}
	if ( u.pathname === '/form' ) {
		html = formSayfasi( u.searchParams.get( 'kutulu' ) === '1' );
	}
	if ( u.pathname === '/footer' ) {
		html = footerSayfasi( u.searchParams.get( 'mod' ) || 'mobile' );
	}
	if ( html ) {
		r.writeHead( 200, { 'Content-Type': 'text/html; charset=utf-8' } ); return r.end( html );
	}
	const dosya = path.join( KOK, path.normalize( u.pathname ) );
	if ( ! dosya.startsWith( KOK + path.sep ) || ! /^\/modules\/.+\.(js|css)$/.test( u.pathname ) || ! fs.existsSync( dosya ) ) {
		r.writeHead( 404 ); return r.end();
	}
	r.writeHead( 200, { 'Content-Type': TIP[ path.extname( dosya ) ] } ); fs.createReadStream( dosya ).pipe( r );
} );
await new Promise( ( c ) => sunucu.listen( 0, '127.0.0.1', c ) );
const ADRES = 'http://127.0.0.1:' + sunucu.address().port;

let hata = 0; let say = 0;
function dogrula( kosul, mesaj ) {
	say++;
	if ( kosul ) {
		console.log( '  ✓ ' + mesaj );
	} else {
		hata++; console.log( '  ✗ ' + mesaj );
	}
}

const rgbAl = ( c ) => c.match( /[\d.]+/g ).map( Number );
const lum = ( [ r, g, b ] ) => { const f = ( v ) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 ); }; return 0.2126 * f( r ) + 0.7152 * f( g ) + 0.0722 * f( b ); };
const kontrast = ( on, zemin ) => {
	const o = rgbAl( on ); const z = rgbAl( zemin ); const a = o.length > 3 ? o[ 3 ] : 1;
	const k = [ 0, 1, 2 ].map( ( i ) => o[ i ] * a + z[ i ] * ( 1 - a ) );
	const l1 = lum( k ); const l2 = lum( z );
	return ( Math.max( l1, l2 ) + 0.05 ) / ( Math.min( l1, l2 ) + 0.05 );
};

const FOTO = process.env.QRMS_FOTO || '';   // doluysa her senaryonun 390x844 ekran görüntüsünü bu klasöre yazar
const tarayici = await chromium.launch();
const telefon = { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 1 };
try {
	const baglam = await tarayici.newContext( telefon );
	const s = await baglam.newPage();
	const foto = async ( ad ) => { if ( FOTO ) { fs.mkdirSync( FOTO, { recursive: true } ); await s.screenshot( { path: path.join( FOTO, ad + '.png' ) } ); } };
	s.on( 'pageerror', ( e ) => { hata++; console.log( '  ✗ sayfa hatası: ' + e.message ); } );

	console.log( '1) Kampanya banner: görsel slaytı tam doldurur, dört köşe yuvarlak' );
	await s.goto( ADRES + '/banner', { waitUntil: 'load' } );
	await s.waitForTimeout( 200 );
	await foto( 'banner' );
	const b = await s.evaluate( () => {
		const r = ( e ) => { const x = e.getBoundingClientRect(); return { l: x.left, t: x.top, w: x.width, h: x.height, b: x.bottom, r: x.right }; };
		const sl = document.querySelector( '.qmo-banner-slide.is-active' );
		return { slide: r( sl ), img: r( sl.querySelector( 'img' ) ), vp: r( document.querySelector( '.qmo-banner-viewport' ) ), rad: getComputedStyle( sl ).borderBottomLeftRadius, gutter: r( document.querySelector( '.qmo-banner-track' ) ) };
	} );
	dogrula( Math.abs( b.img.h - b.slide.h ) <= 1 && Math.abs( b.img.b - b.slide.b ) <= 1, 'görsel yüksekliği slayta eşit (görsel ' + b.img.h.toFixed( 1 ) + ' / slayt ' + b.slide.h.toFixed( 1 ) + ')' );
	dogrula( Math.abs( b.slide.w / b.slide.h - 16 / 9 ) < 0.02, 'slayt oranı 16:9 (' + ( b.slide.w / b.slide.h ).toFixed( 3 ) + ')' );
	dogrula( Math.abs( b.vp.h - b.slide.h ) <= 1, 'altta boş şerit yok: viewport ' + b.vp.h.toFixed( 1 ) + ' = slayt ' + b.slide.h.toFixed( 1 ) );
	dogrula( '14px' === b.rad, 'alt köşe yuvarlaması 14px' );

	console.log( '2) Kayar kategori şeridi: yönetim ölçüleri uygulanır, şerit sıkı' );
	await s.goto( ADRES + '/nav', { waitUntil: 'load' } );
	await foto( 'nav' );
	const n = await s.evaluate( () => {
		const bt = document.querySelectorAll( '.rma-nav-btn' ); const nav = document.querySelector( '.rma-nav' );
		const cs = ( e ) => getComputedStyle( e );
		return { fs: parseFloat( cs( bt[ 1 ] ).fontSize ), fw: cs( bt[ 1 ] ).fontWeight, pv: cs( bt[ 1 ] ).paddingTop, ph: cs( bt[ 1 ] ).paddingLeft, aph: cs( bt[ 0 ] ).paddingLeft,
			btnH: bt[ 1 ].getBoundingClientRect().height, navH: nav.getBoundingClientRect().height, navPt: cs( nav ).paddingTop };
	} );
	dogrula( n.fs >= 14 && n.fs < 16, 'kategori yazısı 14px taban, 16px değil (' + n.fs + 'px)' );
	dogrula( '600' === n.fw, 'yazı kalınlığı yönetimdeki 600' );
	dogrula( '10px' === n.pv && '16px' === n.ph, 'dolgu yönetimdeki 10px/16px (' + n.pv + ' / ' + n.ph + ')' );
	dogrula( '20px' === n.aph, 'aktif düğme yatay dolgusu +4px korunur (' + n.aph + ')' );
	dogrula( n.btnH >= 44, 'dokunma hedefi ≥ 44px (' + n.btnH + ')' );
	dogrula( '8px' === n.navPt && n.navH <= 62, 'şerit üst/alt boşluğu 8px, yükseklik ' + n.navH + 'px (önce 69px)' );

	console.log( '3) Açık / koyu / varsayılan tema: sepet hapı ve çekmece okunur' );
	for ( const tema of [ 'light', 'dark', '' ] ) {
		await s.goto( ADRES + '/sepet' + ( tema ? '?tema=' + tema : '' ), { waitUntil: 'load' } );
		await foto( 'sepet-' + ( tema || 'varsayilan' ) );
		const t = await s.evaluate( () => {
			const c = ( id, p ) => getComputedStyle( document.getElementById( id ) )[ p ];
			const bar = document.getElementById( 'qmo-bar' );
			return { zemin: c( 'qmo-bar', 'backgroundColor' ), toplam: c( 'qmo-bar-tot', 'color' ), rozet: c( 'qmo-badge', 'color' ), rozetZ: c( 'qmo-badge', 'backgroundColor' ),
				ikon: getComputedStyle( bar.querySelector( '.qmo-bar-ikon' ) ).color, kenar: getComputedStyle( bar ).borderTopColor,
				notC: c( 'not', 'color' ), notZ: c( 'not', 'backgroundColor' ), notPh: getComputedStyle( document.getElementById( 'not' ), '::placeholder' ).color, tostC: c( 'toast', 'color' ), tostZ: c( 'toast', 'backgroundColor' ) };
		} );
		const ad = tema || 'varsayılan';
		dogrula( kontrast( t.toplam, t.zemin ) >= 4.5, ad + ': hap toplamı ' + kontrast( t.toplam, t.zemin ).toFixed( 2 ) + ':1' );
		dogrula( kontrast( t.rozet, t.rozetZ ) >= 4.5, ad + ': adet rozeti ' + kontrast( t.rozet, t.rozetZ ).toFixed( 2 ) + ':1' );
		dogrula( kontrast( t.ikon, t.zemin ) >= 3, ad + ': sepet ikonu ' + kontrast( t.ikon, t.zemin ).toFixed( 2 ) + ':1' );
		dogrula( kontrast( t.kenar, t.zemin ) >= 3, ad + ': hap kenarlığı ' + kontrast( t.kenar, t.zemin ).toFixed( 2 ) + ':1' );
		dogrula( kontrast( t.notC, t.notZ ) >= 4.5, ad + ': ürün notu yazısı ' + kontrast( t.notC, t.notZ ).toFixed( 2 ) + ':1' );
		dogrula( kontrast( t.tostC, t.tostZ ) >= 4.5, ad + ': bildirim yazısı ' + kontrast( t.tostC, t.tostZ ).toFixed( 2 ) + ':1' );
	}

	console.log( '5) Yorum/iletişim formu: yan boşluk + puanlama düzeni (390px)' );
	await s.goto( ADRES + '/form', { waitUntil: 'load' } );
	await s.locator( '.qrm-rating-stars label' ).nth( 1 ).tap();
	await foto( 'form' );
	const f = await s.evaluate( () => {
		const r = ( e ) => e.getBoundingClientRect();
		const kart = r( document.querySelector( '.qrm-cf-form' ) );
		const rows = [ ...document.querySelectorAll( '.qrm-rating-row' ) ].map( ( row ) => {
			const st = r( row.querySelector( '.qrm-rating-stars' ) ); const ad = r( row.querySelector( 'span' ) ); const labs = [ ...row.querySelectorAll( 'label' ) ].map( ( l ) => ( { left: l.offsetLeft, width: l.offsetWidth, height: l.offsetHeight } ) );
			return { adSol: ad.left, adUst: ad.bottom <= st.top + 1, stSol: st.left, stSag: st.right, satirSol: r( row ).left, satirSag: r( row ).right, w: labs.map( ( l ) => l.width ), siralamaSoldanSaga: labs.every( ( l, i ) => i === 0 || l.left <= labs[ i - 1 ].left ), minH: Math.min( ...labs.map( ( l ) => l.height ) ), kutu: getComputedStyle( row ).borderTopWidth };
		} );
		return { kartSol: kart.left, kartSag: kart.right, vw: innerWidth, sw: document.documentElement.scrollWidth, rows };
	} );
	dogrula( f.kartSol >= 16 && f.vw - f.kartSag >= 16, 'kart ekran kenarından ≥16px içeride (' + Math.round( f.kartSol ) + ' / ' + Math.round( f.vw - f.kartSag ) + ')' );
	dogrula( f.sw <= f.vw, 'yatay taşma yok (scrollWidth ' + f.sw + ')' );
	dogrula( f.rows.every( ( x ) => x.kutu === '0px' ), 'satırlar ikinci kez kutulanmaz (iç içe kutu yok)' );
	dogrula( f.rows.every( ( x ) => x.adUst ), 'dar ekranda kriter adı üstte, yıldızlar altta' );
	dogrula( f.rows.every( ( x ) => x.stSol - x.satirSol <= 1 && x.satirSag - x.stSag <= 1 ), 'yıldız satırı tam genişlikte (kayma yok)' );
	dogrula( f.rows.every( ( x ) => x.w.every( ( w ) => Math.abs( w - x.w[ 0 ] ) < 1 ) && x.minH >= 44 ), 'beş yıldız eşit genişlikte, dokunma hedefi ≥44px' );
	dogrula( f.rows.every( ( x ) => x.siralamaSoldanSaga ), 'yıldızlar sağdan sola 5→1 (DOM sırası ters, görsel 1→5)' );

	await s.goto( ADRES + '/yorum', { waitUntil: 'load' } );
	await foto( 'yorum-formu' );
	const y = await s.evaluate( () => { const k = ( id ) => document.querySelector( '#' + id + ' .qrm-form-box' ).getBoundingClientRect(); return { a: k( 'a' ), b: k( 'b' ), vw: innerWidth }; } );
	dogrula( y.a.left >= 16 && y.vw - y.a.right >= 16, 'yorum formu kartı ekran kenarından ≥16px dışarıda boşluklu (' + Math.round( y.a.left ) + ' / ' + Math.round( y.vw - y.a.right ) + ')' );
	dogrula( y.b.left === 0 && y.b.right === y.vw, 'fatura paneli içindeki form daralmaz' );

	await s.goto( ADRES + '/form?kutulu=1', { waitUntil: 'load' } );
	await foto( 'form-kutulu' );
	const kb = await s.evaluate( () => { const r = document.querySelector( '.qrm-cf-form' ).getBoundingClientRect(); return { sol: r.left, sag: innerWidth - r.right, sw: document.documentElement.scrollWidth, vw: innerWidth }; } );
	dogrula( kb.sol >= 16 && kb.sag >= 16 && kb.sw <= kb.vw, 'kutulu özel form (yorum formu) telefonda kenardan ≥16px içeride (' + Math.round( kb.sol ) + ' / ' + Math.round( kb.sag ) + ')' );
	const masaustu = await tarayici.newContext( { viewport: { width: 1200, height: 800 } } );
	const mp = await masaustu.newPage();
	await mp.goto( ADRES + '/form?kutulu=1', { waitUntil: 'load' } );
	dogrula( 0 === await mp.evaluate( () => parseFloat( getComputedStyle( document.querySelector( '.qrm-cf-scope' ) ).paddingLeft ) ), 'masaüstünde kutulu formda ek dolgu yok (tema kendi boşluğunu verir)' );
	await masaustu.close();

	console.log( '4) Footer menü akordiyonu' );
	const btn = ( i ) => s.locator( '.hfb-acc__btn' ).nth( i );
	const durum = ( i ) => s.evaluate( ( k ) => { const b = document.querySelectorAll( '.hfb-fb--acc' )[ k ]; const p = b.querySelector( '.hfb-acc__panel' ); const a = b.querySelector( 'a' ); const r = a.getBoundingClientRect(); return { exp: b.querySelector( '.hfb-acc__btn' ).getAttribute( 'aria-expanded' ), panelH: Math.round( p.getBoundingClientRect().height ), linkGor: getComputedStyle( a ).visibility !== 'hidden' && r.height > 0 && p.getBoundingClientRect().height > 4 }; }, i );

	await s.goto( ADRES + '/footer?mod=mobile', { waitUntil: 'load' } );
	await s.waitForTimeout( 400 );
	dogrula( await s.evaluate( () => document.querySelector( '.hfb-footer-wrap' ).classList.contains( 'is-acc-ready' ) ), 'telefon: akordiyon hazır' );
	let d = await durum( 0 );
	dogrula( 'false' === d.exp && ! d.linkGor && d.panelH <= 4, 'telefon: liste kapalı başlar (aria-expanded=' + d.exp + ', yükseklik ' + d.panelH + ')' );
	await s.keyboard.press( 'Tab' );
	dogrula( await s.evaluate( () => document.activeElement && document.activeElement.classList.contains( 'hfb-acc__btn' ) ), 'klavye: Tab önce başlık düğmesine, gizli linklere değil' );
	await foto( 'footer-kapali' );
	await btn( 0 ).tap();
	await s.waitForTimeout( 400 );
	await foto( 'footer-acik' );
	d = await durum( 0 );
	dogrula( 'true' === d.exp && d.linkGor && d.panelH > 40, 'telefon: başlığa dokununca liste açılır (yükseklik ' + d.panelH + ')' );
	const d2 = await durum( 1 );
	dogrula( 'false' === d2.exp && ! d2.linkGor, 'telefon: diğer menü etkilenmez' );
	const hb = await btn( 0 ).boundingBox();
	dogrula( hb.height >= 44, 'başlık düğmesi dokunma hedefi ≥ 44px (' + Math.round( hb.height ) + ')' );
	const bg = await s.evaluate( () => getComputedStyle( document.querySelector( '.hfb-acc__btn' ) ).backgroundColor );
	dogrula( /rgba\(0, 0, 0, 0\)|transparent/.test( bg ), 'tema buton rengi (pembe) başlığa sızmaz (' + bg + ')' );
	await btn( 0 ).tap();
	await s.waitForTimeout( 400 );
	d = await durum( 0 );
	dogrula( 'false' === d.exp && ! d.linkGor, 'ikinci dokunuş listeyi kapatır' );

	const genis = await tarayici.newContext( { viewport: { width: 1200, height: 800 } } );
	const g = await genis.newPage();
	await g.goto( ADRES + '/footer?mod=mobile', { waitUntil: 'load' } );
	await g.waitForTimeout( 400 );
	const gd = await g.evaluate( () => ( { off: document.querySelector( '.hfb-footer-wrap' ).classList.contains( 'is-acc-off' ), exp: document.querySelector( '.hfb-acc__btn' ).getAttribute( 'aria-expanded' ), h: document.querySelector( '.hfb-acc__panel' ).getBoundingClientRect().height, pe: getComputedStyle( document.querySelector( '.hfb-acc__btn' ) ).pointerEvents, chev: getComputedStyle( document.querySelector( '.hfb-acc__chev' ) ).display } ) );
	dogrula( gd.off && 'true' === gd.exp && gd.h > 40 && 'none' === gd.pe && 'none' === gd.chev, 'masaüstü + "yalnızca mobilde": liste hep açık, ok yok, başlık tıklanmaz' );
	await g.goto( ADRES + '/footer?mod=always', { waitUntil: 'load' } );
	await g.waitForTimeout( 400 );
	const ga = await g.evaluate( () => ( { off: document.querySelector( '.hfb-footer-wrap' ).classList.contains( 'is-acc-off' ), h: document.querySelector( '.hfb-acc__panel' ).getBoundingClientRect().height } ) );
	await g.locator( '.hfb-acc__btn' ).first().click();
	await g.waitForTimeout( 400 );
	const ga2 = await g.evaluate( () => document.querySelector( '.hfb-acc__panel' ).getBoundingClientRect().height );
	dogrula( ! ga.off && ga.h <= 4 && ga2 > 40, 'masaüstü + "her ekranda": kapalı başlar, tıklayınca açılır' );
	await genis.close();

	const jssiz = await tarayici.newContext( { ...telefon, javaScriptEnabled: false } );
	const j = await jssiz.newPage();
	await j.goto( ADRES + '/footer?mod=mobile', { waitUntil: 'load' } );
	const jh = await j.evaluate( () => document.querySelector( '.hfb-acc__panel' ).getBoundingClientRect().height );
	dogrula( jh > 40, 'JS yokken liste açık kalır (içerik gizlenmez, yükseklik ' + Math.round( jh ) + ')' );
	await jssiz.close();
} finally {
	await tarayici.close();
	sunucu.close();
}

console.log( hata ? `✗ ${ hata } doğrulama başarısız (${ say })` : `Tüm testler geçti (${ say } doğrulama)` );
process.exit( hata ? 1 : 0 );
