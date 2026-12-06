/**
 * Gerçek Chromium (Playwright) testi — Genel Bakış → Hızlı Ayarlar.
 *
 * Sayfa, PHP'nin ürettiği GERÇEK panel işaretlemesidir (tests/hizli-ayarlar-fixture.php);
 * CSS/JS depodaki gerçek dosyalardır. AJAX ucu sahte bir sunucudur: nonce'u, kayıt
 * dışı anahtarı, riskli onayı ve hata/ağ kesintisini taklit eder, durumu bellekte tutar
 * ve sayfa her yenilendiğinde PHP'ye geri verir (kalıcılık testi).
 *
 * Çalıştırma: node tests/hizli-ayarlar.mjs   (ekran görüntüleri için QRMS_FOTO=/dizin)
 */
import { createRequire } from 'module';
import http from 'http';
import fs from 'fs';
import path from 'path';
import { execFileSync } from 'child_process';
import { fileURLToPath } from 'url';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const KOK = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );
const FOTO = process.env.QRMS_FOTO || '';

let sorunlar = 0;
let dogrulama = 0;
function dogru( kosul, mesaj ) {
	dogrulama++;
	if ( kosul ) {
		console.log( '  \x1b[32m✓\x1b[0m ' + mesaj );
	} else {
		sorunlar++;
		console.log( '  \x1b[31m✗\x1b[0m ' + mesaj );
	}
}

/* ------------------------- Sahte sunucu ------------------------- */
const KILITLI = 'qr-galeri';
const durum = {}; // anahtar → 0|1 (yalnızca değişenler; geri kalanı PHP varsayılanı)
const istekler = [];
let hataModu = ''; // '' | 'sunucu' | 'ag'
let nonce = '';
let satirlar = {}; // anahtar → { riskli: '', kilitli: bool }

function sayfa() {
	const html = execFileSync( 'php', [ path.join( KOK, 'tests/hizli-ayarlar-fixture.php' ), KILITLI ], {
		env: { ...process.env, HZ_STATE: JSON.stringify( durum ) },
		encoding: 'utf8',
	} );
	nonce = ( html.match( /"nonce":"([^"]+)"/ ) || [] )[ 1 ];
	satirlar = {};
	for ( const m of html.matchAll( /<button[^>]*data-anahtar="([^"]+)"\s+data-riskli="([^"]*)"[^>]*?(disabled)?[^>]*><span>/g ) ) {
		satirlar[ m[ 1 ] ] = { riskli: m[ 2 ], kilitli: /disabled/.test( m[ 0 ] ) };
	}
	return html;
}

const sunucu = http.createServer( ( req, res ) => {
	const url = req.url.split( '?' )[ 0 ];
	if ( '/' === url ) {
		res.writeHead( 200, { 'Content-Type': 'text/html; charset=utf-8' } );
		res.end( sayfa() );
		return;
	}
	if ( url.startsWith( '/assets/' ) ) {
		const dosya = path.join( KOK, url );
		if ( fs.existsSync( dosya ) ) {
			res.writeHead( 200, { 'Content-Type': url.endsWith( '.css' ) ? 'text/css' : 'application/javascript' } );
			res.end( fs.readFileSync( dosya ) );
			return;
		}
	}
	if ( '/wp-admin/admin-ajax.php' === url && 'POST' === req.method ) {
		let govde = '';
		req.on( 'data', ( c ) => ( govde += c ) );
		req.on( 'end', () => {
			const p = {};
			for ( const [ , ad, deger ] of govde.matchAll( /name="([^"]+)"\r\n\r\n([\s\S]*?)\r\n--/g ) ) {
				p[ ad ] = deger;
			}
			istekler.push( p );
			const yanit = ( kod, json ) => {
				res.writeHead( kod, { 'Content-Type': 'application/json' } );
				res.end( JSON.stringify( json ) );
			};
			if ( 'ag' === hataModu ) {
				req.socket.destroy();
				return;
			}
			if ( 'sunucu' === hataModu ) {
				yanit( 500, { success: false, data: { mesaj: 'Sunucu hatası: test' } } );
				return;
			}
			const s = satirlar[ p.anahtar ];
			if ( p.nonce !== nonce ) {
				yanit( 403, { success: false, data: { mesaj: 'Oturumunuz zaman aşımına uğradı.' } } );
			} else if ( ! s ) {
				yanit( 400, { success: false, data: { mesaj: 'Bilinmeyen ayar.' } } );
			} else if ( ! [ '0', '1' ].includes( p.deger ) ) {
				yanit( 400, { success: false, data: { mesaj: 'Geçersiz değer.' } } );
			} else if ( s.kilitli ) {
				yanit( 403, { success: false, data: { mesaj: 'Bu ayar lisansınızda yok.' } } );
			} else if ( ( ( 'kapat' === s.riskli && '0' === p.deger ) || ( 'ac' === s.riskli && '1' === p.deger ) ) && '1' !== p.onay ) {
				yanit( 400, { success: false, data: { mesaj: 'Bu değişiklik için onay gerekli.' } } );
			} else {
				durum[ p.anahtar ] = Number( p.deger );
				yanit( 200, { success: true, data: { anahtar: p.anahtar, acik: '1' === p.deger, mesaj: `${ p.anahtar }: ${ '1' === p.deger ? 'Açık' : 'Kapalı' }` } } );
			}
		} );
		return;
	}
	res.writeHead( 404 );
	res.end();
} );

await new Promise( ( r ) => sunucu.listen( 0, r ) );
const BASE = `http://127.0.0.1:${ sunucu.address().port }`;

const tarayici = await chromium.launch();

const GRUPLAR = [ 'menu-yonetimi', 'analiz', 'musteri-deneyimi', 'gorunum' ];

async function ac( genislik, yukseklik = 900, hepsiAcik = true ) {
	const ctx = await tarayici.newContext( { viewport: { width: genislik, height: yukseklik }, deviceScaleFactor: 1, hasTouch: genislik < 700 } );
	if ( hepsiAcik ) {
		// Gruplar varsayılan KAPALI; satır testleri için kullanıcı tercihi "açık" önceden yazılır.
		await ctx.addInitScript( ( g ) => { try { window.localStorage.setItem( 'qrmsHizliGruplar', JSON.stringify( Object.fromEntries( g.map( ( k ) => [ k, true ] ) ) ) ); } catch ( e ) {} }, GRUPLAR );
	}
	const sf = await ctx.newPage();
	const hatalar = [];
	sf.on( 'pageerror', ( e ) => hatalar.push( String( e ) ) );
	await sf.goto( BASE + '/' );
	return { ctx, sf, hatalar };
}

const aria = ( sf, k ) => sf.locator( `[data-anahtar="${ k }"]` ).getAttribute( 'aria-checked' );

/* ------------------------- 0) Gruplar: varsayılan kapalı, özet, arama, kalıcılık ------------------------- */
console.log( '\nHızlı Ayarlar — gruplar (varsayılan kapalı, localStorage)' );
{
	const { ctx, sf } = await ac( 1250, 900, false );
	const acikSayisi = () => sf.locator( '[data-qhz-grup][open]' ).count();

	dogru( 4 === await sf.locator( '[data-qhz-grup]' ).count() && 0 === await acikSayisi(), 'ilk açılışta tüm gruplar KAPALI' );
	const ozet = await sf.locator( '[data-qhz-grup="menu-yonetimi"] [data-qhz-sayi]' ).innerText();
	dogru( /^\d+ açık \/ \d+ kapalı$/.test( ozet ), 'grup başlığında "N açık / M kapalı" özeti: ' + ozet );
	dogru( await sf.locator( '[data-anahtar="rm-sepet"]' ).isHidden(), 'kapalı grubun satırları görünmez' );

	await sf.locator( '[data-qhz-grup="menu-yonetimi"] summary' ).click();
	dogru( 1 === await acikSayisi(), 'başlığa tıklayınca grup açılır' );
	await sf.reload();
	dogru( await sf.locator( '[data-qhz-grup="menu-yonetimi"]' ).evaluate( ( g ) => g.open ) && 1 === await acikSayisi(), 'yenileme sonrası açık grup açık, diğerleri kapalı (localStorage)' );

	// Özet sayacı anahtar değişince güncellenir.
	const once = await sf.locator( '[data-qhz-grup="menu-yonetimi"] [data-qhz-sayi]' ).innerText();
	await sf.locator( '[data-anahtar="rm-banner-ok"]' ).click();
	await sf.waitForFunction( ( o ) => document.querySelector( '[data-qhz-grup="menu-yonetimi"] [data-qhz-sayi]' ).textContent !== o && ! document.querySelector( '[data-anahtar="rm-banner-ok"]' ).hasAttribute( 'aria-busy' ), once );
	dogru( once !== await sf.locator( '[data-qhz-grup="menu-yonetimi"] [data-qhz-sayi]' ).innerText(), 'özet sayaç anahtarla birlikte güncellendi' );

	// Arama eşleşen grupları otomatik açar; kullanıcı tercihini bozmaz.
	await sf.fill( '#qhz-ara', 'whatsapp' );
	dogru( await sf.locator( '[data-qhz-grup="musteri-deneyimi"]' ).evaluate( ( g ) => g.open && ! g.hidden ), 'arama eşleşen grubu otomatik açtı' );
	dogru( await sf.locator( '#qhz-cb-whatsapp' ).isVisible(), 'eşleşen satır görünür' );
	await sf.fill( '#qhz-ara', '' );
	await sf.waitForTimeout( 150 );
	dogru( await sf.locator( '[data-qhz-grup="musteri-deneyimi"]' ).evaluate( ( g ) => ! g.open ) && await sf.locator( '[data-qhz-grup="menu-yonetimi"]' ).evaluate( ( g ) => g.open ), 'arama temizlenince kullanıcının kayıtlı durumu geri gelir' );
	await sf.reload();
	dogru( 1 === await acikSayisi(), 'arama sırasında açılan grup kalıcı kaydedilmedi' );

	// Üst arama çapası kapalı grubu açar ve odaklar.
	await sf.goto( BASE + '/#qhz-hf-sticky' );
	dogru( await sf.evaluate( () => document.activeElement.getAttribute( 'data-anahtar' ) === 'hf-sticky' ), 'çapa kapalı grubu açıp anahtara odaklanır' );
	await ctx.close();
}

/* ------------------------- 1) Çizim + kalıcılık ------------------------- */
console.log( '\nHızlı Ayarlar — masaüstü (1250 px)' );
{
	// Önceki bölümün sunucu durumu ve istek günlüğü sıfırlanır.
	for ( const k of Object.keys( durum ) ) { delete durum[ k ]; }
	istekler.length = 0;

	const { ctx, sf, hatalar } = await ac( 1250 );

	dogru( await sf.locator( '[data-qhz-grup]' ).count() >= 4, 'gruplar çizildi (' + await sf.locator( '[data-qhz-grup]' ).count() + ')' );
	dogru( await sf.locator( '[data-qhz-satir]' ).count() >= 40, 'tüm anahtarlar çizildi (' + await sf.locator( '[data-qhz-satir]' ).count() + ')' );
	dogru( 'true' === await aria( sf, 'rm-sepet' ), 'sepet başlangıçta açık (modül option\'ı 1)' );
	dogru( 'true' === await aria( sf, 'cb-aktif' ), 'asistan açık (yes)' );

	const gal = sf.locator( '[data-anahtar="gl-lightbox"]' );
	dogru( await gal.isDisabled(), 'lisanssız (galeri) anahtar devre dışı' );
	dogru( ( await sf.locator( '#qhz-gl-lightbox' ).innerText() ).includes( 'Lisansınızda yok' ), 'lisanssız satır "Lisansınızda yok" yazıyor' );
	await sf.locator( '#qhz-gl-lightbox [data-qhz-sw]' ).click( { force: true } );
	dogru( 0 === istekler.length, 'kilitli anahtara tıklamak istek göndermez' );

	// Normal anahtar: tek tık
	await sf.locator( '[data-anahtar="rm-banner-ok"]' ).click();
	await sf.waitForFunction( () => document.querySelector( '[data-anahtar="rm-banner-ok"]' ).getAttribute( 'aria-checked' ) === 'false' && ! document.querySelector( '[data-anahtar="rm-banner-ok"]' ).hasAttribute( 'aria-busy' ) );
	dogru( 'false' === await aria( sf, 'rm-banner-ok' ), 'tek tık kapattı' );
	dogru( 1 === istekler.length && '0' === istekler[ 0 ].deger && 'rm-banner-ok' === istekler[ 0 ].anahtar, 'istek yalnız anahtar + 0/1 taşıyor' );
	dogru( ! ( 'onay' in istekler[ 0 ] ), 'normal anahtar onay göndermez' );
	await sf.waitForFunction( () => document.getElementById( 'qhz-bildirim' ).textContent.includes( 'Kapalı' ) );
	dogru( ( await sf.locator( '#qhz-bildirim' ).innerText() ).includes( 'Kapalı' ), 'kısa bildirim gösterildi' );
	dogru( 'polite' === await sf.locator( '#qhz-bildirim' ).getAttribute( 'aria-live' ), 'bildirim aria-live=polite' );
	dogru( ( await sf.locator( '#qhz-rm-banner-ok [data-qhz-durum]' ).innerText() ) === 'Kapalı', 'satır durumu "Kapalı" yazıyor' );

	await sf.reload();
	dogru( 'false' === await aria( sf, 'rm-banner-ok' ), 'yenileme sonrası kapalı durum korunuyor (sunucudan)' );
	dogru( 0 === hatalar.length, 'sayfa JS hatası yok ' + hatalar.join( ';' ) );

	if ( FOTO ) {
		await sf.screenshot( { path: path.join( FOTO, 'hizli-ayarlar-masaustu-1250.png' ), fullPage: true } );
	}
	await ctx.close();
}

/* ------------------------- 2) Riskli anahtar onayı ------------------------- */
console.log( '\nHızlı Ayarlar — riskli anahtar onayı' );
{
	istekler.length = 0;
	const { ctx, sf } = await ac( 1250 );

	await sf.locator( '[data-anahtar="rm-sepet"]' ).click();
	await sf.locator( '#qhz-onay[open]' ).waitFor();
	dogru( ( await sf.locator( '#qhz-onay-metin' ).innerText() ).includes( 'Emin misiniz?' ), 'onay metni gösterildi' );
	dogru( 0 === istekler.length, 'onay verilmeden istek gitmedi' );
	dogru( await sf.evaluate( () => document.activeElement.value === 'vazgec' ), 'odak güvenli seçenekte (Vazgeç)' );

	await sf.keyboard.press( 'Escape' );
	await sf.locator( '#qhz-onay[open]' ).waitFor( { state: 'detached' } ).catch( () => {} );
	dogru( 'true' === await aria( sf, 'rm-sepet' ), 'Esc: değişmedi' );
	dogru( 0 === istekler.length, 'Esc: istek yok' );

	await sf.locator( '[data-anahtar="rm-sepet"]' ).click();
	await sf.locator( '#qhz-onay button[value="vazgec"]' ).click();
	dogru( 'true' === await aria( sf, 'rm-sepet' ) && 0 === istekler.length, 'Vazgeç: değişmedi, istek yok' );

	await sf.locator( '[data-anahtar="rm-sepet"]' ).click();
	await sf.locator( '#qhz-onay button[value="onay"]' ).click();
	await sf.waitForFunction( () => document.querySelector( '[data-anahtar="rm-sepet"]' ).getAttribute( 'aria-checked' ) === 'false' );
	dogru( 1 === istekler.length && '1' === istekler[ 0 ].onay && '0' === istekler[ 0 ].deger, 'onaylanınca onay=1 ile kaydedildi' );

	// Güvenli yön (açma) onaysız.
	istekler.length = 0;
	await sf.locator( '[data-anahtar="rm-sepet"]' ).click();
	await sf.waitForFunction( () => document.querySelector( '[data-anahtar="rm-sepet"]' ).getAttribute( 'aria-checked' ) === 'true' );
	dogru( ! ( await sf.locator( '#qhz-onay[open]' ).count() ), 'güvenli yön (açma) onay istemez' );

	// Riskli yönü AÇMA olan anahtar (sipariş engeli).
	await sf.locator( '[data-anahtar="cs-siparis-engeli"]' ).click();
	dogru( await sf.locator( '#qhz-onay[open]' ).count() === 1, 'sipariş engelini AÇMAK onay ister' );
	await sf.locator( '#qhz-onay button[value="vazgec"]' ).click();
	dogru( 'false' === await aria( sf, 'cs-siparis-engeli' ), 'vazgeçilince kapalı kaldı' );

	await sf.reload();
	dogru( 'true' === await aria( sf, 'rm-sepet' ), 'yenileme: sepet son durumda (açık)' );
	await ctx.close();
}

/* ------------------------- 3) Hata → geri alma ------------------------- */
console.log( '\nHızlı Ayarlar — hata olursa anahtar geri döner' );
{
	const { ctx, sf } = await ac( 1250 );

	hataModu = 'sunucu';
	const once = await aria( sf, 'yf-herkese-acik' );
	await sf.locator( '[data-anahtar="yf-herkese-acik"]' ).click();
	await sf.waitForFunction( () => ! document.querySelector( '[data-anahtar="yf-herkese-acik"]' ).hasAttribute( 'aria-busy' ) );
	dogru( once === await aria( sf, 'yf-herkese-acik' ), 'sunucu hatası: anahtar eski haline döndü' );
	await sf.waitForFunction( () => document.getElementById( 'qhz-bildirim' ).textContent !== '' );
	const metin = await sf.locator( '#qhz-bildirim' ).innerText();
	dogru( metin.includes( 'Sunucu hatası: test' ), 'hata nedeni gösterildi: ' + metin );
	dogru( await sf.locator( '#qhz-bildirim.is-hata' ).count() === 1, 'hata bildirimi ayrı biçimde' );
	dogru( ( await sf.locator( '#qhz-yf-herkese-acik [data-qhz-durum]' ).innerText() ) === ( 'true' === once ? 'Açık' : 'Kapalı' ), 'satır durum metni de geri döndü' );

	hataModu = 'ag';
	await sf.locator( '[data-anahtar="yf-herkese-acik"]' ).click();
	await sf.waitForFunction( () => ! document.querySelector( '[data-anahtar="yf-herkese-acik"]' ).hasAttribute( 'aria-busy' ) );
	dogru( once === await aria( sf, 'yf-herkese-acik' ), 'ağ kesintisi: anahtar eski haline döndü' );
	await sf.waitForFunction( () => document.getElementById( 'qhz-bildirim' ).textContent.includes( 'Sunucuya' ) );
	dogru( ( await sf.locator( '#qhz-bildirim' ).innerText() ).includes( 'Sunucuya ulaşılamadı' ), 'ağ hatası nedeni gösterildi' );
	hataModu = '';

	// Süresi dolmuş nonce → sunucu reddeder → geri alınır.
	await sf.evaluate( () => { window.qrmsHizli.nonce = 'eski'; } );
	await sf.locator( '[data-anahtar="yf-herkese-acik"]' ).click();
	await sf.waitForFunction( () => ! document.querySelector( '[data-anahtar="yf-herkese-acik"]' ).hasAttribute( 'aria-busy' ) );
	dogru( once === await aria( sf, 'yf-herkese-acik' ), 'geçersiz nonce: geri alındı' );
	await sf.waitForFunction( () => document.getElementById( 'qhz-bildirim' ).textContent.includes( 'zaman' ) );
	dogru( ( await sf.locator( '#qhz-bildirim' ).innerText() ).includes( 'zaman aşımı' ), 'nonce nedeni gösterildi' );
	await ctx.close();
}

/* ------------------------- 4) Arama + klavye ------------------------- */
console.log( '\nHızlı Ayarlar — arama ve klavye' );
{
	const { ctx, sf } = await ac( 1250 );
	const gorunen = () => sf.locator( '[data-qhz-satir]:not([hidden])' ).count();
	const tum = await gorunen();

	await sf.fill( '#qhz-ara', 'whatsapp' );
	const n = await gorunen();
	dogru( n >= 1 && n < 5, '"whatsapp" aramasında yalnız ilgili satırlar (' + n + ')' );
	dogru( await sf.locator( '#qhz-cb-whatsapp:not([hidden])' ).count() === 1, 'WhatsApp satırı görünür' );
	dogru( await sf.locator( '[data-qhz-grup]:not([hidden])' ).count() === 1, 'eşleşmeyen gruplar gizlendi' );

	await sf.fill( '#qhz-ara', 'KAPALIYKEN' );
	dogru( await sf.locator( '#qhz-cs-siparis-engeli:not([hidden])' ).count() === 1, 'Türkçe büyük/küçük harf ve ı/i farkı aramayı bozmaz' );

	await sf.fill( '#qhz-ara', 'zzzyok' );
	dogru( ! ( await sf.locator( '#qhz-bos' ).isHidden() ) && ( await sf.locator( '#qhz-bos' ).innerText() ).includes( 'eşleşen ayar yok' ), 'sonuç yoksa boş durum mesajı' );

	await sf.fill( '#qhz-ara', '' );
	dogru( tum === await gorunen(), 'arama temizlenince hepsi geri geldi' );

	// Klavye: odakla + Boşluk
	await sf.locator( '[data-anahtar="yf-ozet"]' ).focus();
	const once = await aria( sf, 'yf-ozet' );
	await sf.keyboard.press( 'Space' );
	await sf.waitForFunction( ( o ) => document.querySelector( '[data-anahtar="yf-ozet"]' ).getAttribute( 'aria-checked' ) !== o, once );
	dogru( once !== await aria( sf, 'yf-ozet' ), 'Boşluk tuşu anahtarı değiştirir' );
	await sf.waitForFunction( () => ! document.querySelector( '[data-anahtar="yf-ozet"]' ).hasAttribute( 'aria-busy' ) );
	dogru( await sf.evaluate( () => document.activeElement.getAttribute( 'data-anahtar' ) === 'yf-ozet' ), 'kayıt sonrası odak anahtarda kalır (klavye kullanıcısı kaybolmaz)' );
	await sf.keyboard.press( 'Enter' );
	await sf.waitForFunction( ( o ) => document.querySelector( '[data-anahtar="yf-ozet"]' ).getAttribute( 'aria-checked' ) === o, once );
	dogru( once === await aria( sf, 'yf-ozet' ), 'Enter tuşu anahtarı değiştirir' );

	// Grup daralt/aç klavye ile
	const ozet = sf.locator( '[data-qhz-grup] summary' ).first();
	await ozet.focus();
	await sf.keyboard.press( 'Enter' );
	dogru( await sf.locator( '[data-qhz-grup]' ).first().evaluate( ( g ) => ! g.open ), 'grup klavye ile daralır' );
	await sf.keyboard.press( 'Enter' );

	// Üst arama çapası
	await sf.goto( BASE + '/#qhz-cb-whatsapp' );
	dogru( await sf.evaluate( () => document.activeElement && document.activeElement.getAttribute( 'data-anahtar' ) === 'cb-whatsapp' ), '#qhz-çapası satırın anahtarına odaklanır' );
	await ctx.close();
}

/* ------------------------- 5) Düzen / erişilebilirlik ölçümleri ------------------------- */
async function olc( sf ) {
	return sf.evaluate( () => {
		const kok = document.getElementById( 'qhz-panel' );
		const lum = ( [ r, g, b ] ) => {
			const f = ( v ) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 ); };
			return 0.2126 * f( r ) + 0.7152 * f( g ) + 0.0722 * f( b );
		};
		const rgba = ( s ) => ( s.match( /[\d.]+/g ) || [ 0, 0, 0, 0 ] ).map( Number );
		const zemin = ( el ) => {
			for ( let e = el; e; e = e.parentElement ) {
				const c = rgba( getComputedStyle( e ).backgroundColor );
				if ( ( c[ 3 ] === undefined ? 1 : c[ 3 ] ) > 0.99 ) { return c; }
			}
			return [ 255, 255, 255 ];
		};
		const oran = ( el ) => {
			const f = rgba( getComputedStyle( el ).color );
			const b = zemin( el );
			const a = [ lum( f ), lum( b ) ].sort( ( x, y ) => y - x );
			return ( a[ 0 ] + 0.05 ) / ( a[ 1 ] + 0.05 );
		};
		const sonuc = { tasma: document.documentElement.scrollWidth > document.documentElement.clientWidth, kucukHedef: [], altCizgi: [], kontrast: [], kucukYazi: [], soluk: [], yazi: {} };

		for ( const el of kok.querySelectorAll( '[data-qhz-sw], a.qhz-link, #qhz-ara, summary' ) ) {
			const r = el.getBoundingClientRect();
			if ( r.width === 0 ) { continue; }
			if ( r.height < 44 || r.width < 44 ) { sonuc.kucukHedef.push( ( el.getAttribute( 'data-anahtar' ) || el.className || el.tagName ) + ' ' + Math.round( r.width ) + 'x' + Math.round( r.height ) ); }
		}
		for ( const el of kok.querySelectorAll( '*' ) ) {
			const cs = getComputedStyle( el );
			if ( cs.textDecorationLine.includes( 'underline' ) ) { sonuc.altCizgi.push( el.className || el.tagName ); }
			if ( el.childNodes.length && [ ...el.childNodes ].some( ( n ) => 3 === n.nodeType && n.textContent.trim() ) ) {
				if ( parseFloat( cs.fontSize ) < 12 ) { sonuc.kucukYazi.push( el.className + ' ' + cs.fontSize ); }
				const k = oran( el );
				const buyuk = parseFloat( cs.fontSize ) >= 24 || ( parseFloat( cs.fontSize ) >= 18.66 && parseInt( cs.fontWeight, 10 ) >= 700 );
				if ( k < ( buyuk ? 3 : 4.5 ) ) { sonuc.kontrast.push( ( el.className || el.tagName ) + ' ' + k.toFixed( 2 ) ); }
			}
		}
		for ( const el of kok.querySelectorAll( '.is-kilitli, .is-kilitli *, .is-kapali, .is-kapali *' ) ) {
			if ( parseFloat( getComputedStyle( el ).opacity ) < 1 ) { sonuc.soluk.push( el.className ); }
		}
		const b = ( s ) => kok.querySelector( s );
		sonuc.yazi = { baslik: getComputedStyle( b( '.qhz-baslik' ) ).fontSize, grup: getComputedStyle( b( '.qhz-grup-baslik' ) ).fontSize, etiket: getComputedStyle( b( '.qhz-etiket' ) ).fontSize, aciklama: getComputedStyle( b( '.qhz-aciklama' ) ).fontSize };
		sonuc.aciklamaGenislik = Math.round( b( '.qhz-aciklama' ).getBoundingClientRect().width );
		sonuc.panelGenislik = Math.round( kok.getBoundingClientRect().width );
		return sonuc;
	} );
}

for ( const [ ad, g ] of [ [ 'tablet 782 px', 782 ], [ 'telefon 390 px', 390 ], [ 'masaüstü 1250 px', 1250 ] ] ) {
	console.log( `\nHızlı Ayarlar — düzen ve erişilebilirlik (${ ad })` );
	const { ctx, sf } = await ac( g, 844 );
	const o = await olc( sf );

	dogru( ! o.tasma, 'yatay taşma yok' );
	dogru( 0 === o.kucukHedef.length, 'dokunma hedefleri ≥ 44×44' + ( o.kucukHedef.length ? ' → ' + o.kucukHedef.slice( 0, 4 ).join( ', ' ) : '' ) );
	dogru( 0 === o.altCizgi.length, 'altı çizili metin yok' + ( o.altCizgi.length ? ' → ' + o.altCizgi.slice( 0, 4 ).join( ', ' ) : '' ) );
	dogru( 0 === o.kucukYazi.length, '12 px altı yazı yok' );
	dogru( 0 === o.kontrast.length, 'metin kontrastı ≥ 4.5:1' + ( o.kontrast.length ? ' → ' + o.kontrast.slice( 0, 4 ).join( ', ' ) : '' ) );
	dogru( 0 === o.soluk.length, 'kapalı/kilitli satır soluklaştırılmamış (opacity 1)' );
	dogru( parseFloat( o.yazi.grup ) - parseFloat( o.yazi.etiket ) >= 2, 'H3 gövdeden ≥ 2 px büyük (' + o.yazi.grup + ' / ' + o.yazi.etiket + ')' );
	dogru( parseFloat( o.yazi.baslik ) > parseFloat( o.yazi.grup ), 'H2 > H3 (' + o.yazi.baslik + ' > ' + o.yazi.grup + ')' );
	dogru( o.aciklamaGenislik <= 75 * 13 * 0.62 + 40 || o.aciklamaGenislik <= 700, 'açıklama okuma ölçüsünde (' + o.aciklamaGenislik + ' px)' );

	if ( FOTO ) {
		await sf.screenshot( { path: path.join( FOTO, `hizli-ayarlar-${ g }.png` ), fullPage: true } );
	}
	await ctx.close();
}

await tarayici.close();
sunucu.close();

console.log( `\n${ sorunlar ? '\x1b[31m' + sorunlar + ' doğrulama başarısız\x1b[0m' : '\x1b[32mTüm doğrulamalar geçti\x1b[0m' } (${ dogrulama } doğrulama)` );
process.exit( sorunlar ? 1 : 0 );
