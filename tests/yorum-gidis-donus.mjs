/**
 * Gerçek Chromium (Playwright) gidiş-dönüş testi — Yorum & Feedback ayarları ve
 * Ana Yorum Formu düzenleyicisi: kaydet → yeniden yükle → durum aynı.
 *
 * Sayfalar eklentinin gerçek PHP fonksiyonlarıyla (qrm_pro_admin_settings,
 * qrm_cf_admin_form_editor_view, qrm_pro_shortcode) `php -S` altında üretilir;
 * WordPress fonksiyonları tests/stubs-wordpress.php taklitleri, option'lar ve
 * qrm_form_fields tablosu geçici dizinde JSON olarak kalıcıdır
 * (tests/fixtures/yorum-gidis-donus-router.php). Ağa çıkılmaz.
 *
 * Kapsanan hatalar:
 *  - settings-page.php kriter adı value=""<?php …> (input boş görünüyor, kayıtta ad siliniyordu)
 *  - boş kriter adı POST'u eski adı ezmesin
 *  - boş/geçersiz qrm_cf_fields_json düzeni ve alanları ezmesin; adım etiketi
 *    POST'ta yoksa mevcut etiketler korunsun
 *
 * Çalıştırma: node tests/yorum-gidis-donus.mjs   (çıkış kodu 0 = geçti)
 */
import { createRequire } from 'module';
import { spawn } from 'child_process';
import fs from 'fs';
import os from 'os';
import path from 'path';
import { fileURLToPath } from 'url';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const KOK = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );
const PORT = 8000 + Math.floor( Math.random() * 900 ) + 100;
const URL = `http://127.0.0.1:${ PORT }`;
const DURUM = fs.mkdtempSync( path.join( os.tmpdir(), 'qrms-gd-' ) );
const GORUNTU = process.env.QRMS_GD_SHOTS || '';

let hata = 0;
let dogrulama = 0;
function esit( beklenen, gercek, mesaj ) {
	dogrulama++;
	const a = JSON.stringify( beklenen );
	const b = JSON.stringify( gercek );
	if ( a !== b ) {
		hata++;
		console.log( `  ✗ ${ mesaj }\n      beklenen: ${ a }\n      gelen:    ${ b }` );
	} else {
		console.log( `  ✓ ${ mesaj }` );
	}
}

const sunucu = spawn( 'php', [ '-S', `127.0.0.1:${ PORT }`, 'tests/fixtures/yorum-gidis-donus-router.php' ], {
	cwd: KOK,
	env: { ...process.env, QRMS_GD_STATE: DURUM },
	stdio: [ 'ignore', 'ignore', 'pipe' ],
} );
let sunucuLog = '';
sunucu.stderr.on( 'data', ( d ) => { sunucuLog += d; } );

async function bekle() {
	for ( let i = 0; i < 50; i++ ) {
		try {
			const r = await fetch( `${ URL }/durum` );
			if ( r.ok ) return;
		} catch ( e ) { /* henüz açılmadı */ }
		await new Promise( ( r ) => setTimeout( r, 100 ) );
	}
	throw new Error( 'php -S açılmadı' );
}
const durum = async () => ( await fetch( `${ URL }/durum` ) ).json();
const postForm = async ( yol, alanlar ) => {
	const govde = new URLSearchParams( alanlar );
	return ( await fetch( URL + yol, { method: 'POST', body: govde } ) ).text();
};
async function goruntu( page, ad ) {
	if ( ! GORUNTU ) return;
	fs.mkdirSync( GORUNTU, { recursive: true } );
	for ( const [ gen, yuk ] of [ [ 1280, 900 ], [ 390, 844 ] ] ) {
		await page.setViewportSize( { width: gen, height: yuk } );
		await page.screenshot( { path: path.join( GORUNTU, `${ ad }-${ gen }.png` ), fullPage: true } );
	}
	await page.setViewportSize( { width: 1280, height: 900 } );
}

try {
	await bekle();
	const browser = await chromium.launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );

	console.log( '\nAyarlar & Puanlama — kriter adları ve Form Görünümü' );
	await page.goto( `${ URL }/ayarlar` );
	await goruntu( page, 'ayarlar' );
	esit( 'Yemek Lezzeti', await page.inputValue( 'input[name="crit_1_name"]' ), 'ilk açılışta kriter 1 adı input içinde görünür' );

	await page.fill( 'input[name="crit_2_name"]', 'Servis' );
	await page.fill( 'input[name="crit_3_name"]', '' );
	await page.uncheck( 'input[name="crit_5_active"]' );
	await page.fill( 'input[name="form_title"]', 'Bizi değerlendirin' );
	await page.evaluate( () => {
		const c = document.querySelector( 'input[name="btn_color"]' );
		c.value = '#123456';
	} );
	const tema = await page.$eval( 'select[name="theme_style"]', ( s ) => [ ...s.options ].map( ( o ) => o.value ).filter( Boolean ).pop() );
	await page.selectOption( 'select[name="theme_style"]', tema );
	await Promise.all( [ page.waitForNavigation(), page.click( 'input[name="qrm_save_settings"], button[name="qrm_save_settings"]' ) ] );

	await page.goto( `${ URL }/ayarlar` );
	const adlar = [];
	for ( let i = 1; i <= 5; i++ ) adlar.push( await page.inputValue( `input[name="crit_${ i }_name"]` ) );
	esit( [ 'Yemek Lezzeti', 'Servis', 'Temizlik', 'Atmosfer', 'Fiyat / Performans' ], adlar, 'yeniden yüklemede kriter adları aynı (boş ad eski adı korur)' );
	esit( false, await page.isChecked( 'input[name="crit_5_active"]' ), 'kriter 5 pasif kaldı' );
	esit( 'Bizi değerlendirin', await page.inputValue( 'input[name="form_title"]' ), 'form başlığı kaldı' );
	esit( '#123456', await page.inputValue( 'input[name="btn_color"]' ), 'buton rengi kaldı' );
	esit( tema, await page.inputValue( 'select[name="theme_style"]' ), 'tema stili kaldı' );

	// Kriter adı alanları hiç gelmeyen (kesik) POST adları silmez.
	const once = ( await durum() ).settings;
	await page.evaluate( () => document.querySelectorAll( 'input[name$="_name"][name^="crit_"]' ).forEach( ( i ) => i.remove() ) );
	await Promise.all( [ page.waitForNavigation(), page.click( 'input[name="qrm_save_settings"]' ) ] );
	const sonra = ( await durum() ).settings;
	esit( [ 1, 2, 3, 4, 5 ].map( ( i ) => once[ `crit_${ i }_name` ] ), [ 1, 2, 3, 4, 5 ].map( ( i ) => sonra[ `crit_${ i }_name` ] ), 'kriter adı alanları eksik POST adları korur' );

	console.log( '\nEksik POST alanları (aşama 2)' );
	await page.goto( `${ URL }/ayarlar` );
	await page.selectOption( 'select[name="auto_approve_rating"]', '4' );
	await page.selectOption( 'select[name="reviews_per_page"]', '5' );
	// Spam/renk/vardiya/trend kartları "Gelişmiş" olarak katlı gelir; kullanıcı gibi aç.
	for ( const s of await page.$$( 'details.qrm-set-adv > summary' ) ) await s.click();
	await page.fill( 'input[name="qrm_spam_cooldown_minutes"]', '30' );
	await page.evaluate( () => {
		[ '#aa0001', '#aa0002', '#aa0003' ].forEach( ( c, i ) => { document.querySelector( `input[name="auto_color_${ i + 1 }"]` ).value = c; } );
	} );
	await Promise.all( [ page.waitForNavigation(), page.click( 'input[name="qrm_save_settings"]' ) ] );
	const eksikOnce = ( await durum() ).settings;
	const eksikAnahtar = [ 'form_title', 'btn_color', 'btn_text_color', 'theme_style', 'auto_approve_rating', 'reviews_per_page', 'auto_color_1', 'auto_color_2', 'auto_color_3', 'qrm_spam_cooldown_minutes' ];
	esit( [ 'Bizi değerlendirin', '#123456', eksikOnce.btn_text_color, eksikOnce.theme_style, 4, '5', '#aa0001', '#aa0002', '#aa0003', 30 ], eksikAnahtar.map( ( k ) => eksikOnce[ k ] ), 'değerler kaydedildi' );
	await page.goto( `${ URL }/ayarlar` );
	await page.evaluate( ( ad ) => ad.forEach( ( n ) => document.querySelectorAll( `[name="${ n }"]` ).forEach( ( e ) => e.remove() ) ), eksikAnahtar );
	await Promise.all( [ page.waitForNavigation(), page.click( 'input[name="qrm_save_settings"]' ) ] );
	const eksikSonra = ( await durum() ).settings;
	esit( eksikAnahtar.map( ( k ) => eksikOnce[ k ] ), eksikAnahtar.map( ( k ) => eksikSonra[ k ] ), 'alanlar POST\'ta yoksa mevcut değerler korunur' );

	console.log( '\nAna Yorum Formu düzenleyicisi — alanlar, adımlar, adım etiketleri' );
	await page.goto( `${ URL }/form` );
	await goruntu( page, 'form' );
	if ( await page.$( '#qrm-fb-step-label-2' ) === null ) await page.click( '#qrm-fb-add-step' );
	await page.fill( '#qrm-fb-step-label-1', 'Puanınız' );
	await page.fill( '#qrm-fb-step-label-2', 'Düşünceleriniz' );
	// Düzenleyicinin kendi submit dinleyicisi JSON'u yazdıktan sonra bir alan
	// etiketi ve adımı değiştirilir (sürükle-bırak/etiket düzenleme eşdeğeri).
	await page.evaluate( () => {
		const form = document.getElementById( 'qrm-fb-fields-json' ).form;
		form.addEventListener( 'submit', () => {
			const inp = document.getElementById( 'qrm-fb-fields-json' );
			const f = JSON.parse( inp.value );
			for ( const x of f ) {
				if ( x.key === 'customer_name' ) x.label = 'Adınız';
				if ( x.key === 'comment' ) x.step_no = 2;
			}
			inp.value = JSON.stringify( f );
		} );
	} );
	await Promise.all( [ page.waitForNavigation(), page.click( 'button[name="qrm_cf_save_form"]' ) ] );
	const kayit = await durum();
	const duzen = kayit.settings.qrm_review_form_layout;
	esit( [ 'Puanınız', 'Düşünceleriniz' ], [ duzen.step_labels[ 1 ], duzen.step_labels[ 2 ] ], 'adım etiketleri kaydedildi' );
	esit( 2, duzen.field_steps.comment, 'comment 2. adımda' );
	esit( 'Adınız', kayit.fields.find( ( r ) => r.field_key === 'customer_name' ).field_label, 'alan etiketi kaydedildi' );

	await page.goto( `${ URL }/form` );
	esit( 'Puanınız', await page.inputValue( '#qrm-fb-step-label-1' ), 'yeniden yüklemede 1. adım etiketi aynı' );
	esit( 'Düşünceleriniz', await page.inputValue( '#qrm-fb-step-label-2' ), 'yeniden yüklemede 2. adım etiketi aynı' );
	// Değişiklik yapmadan kaydet → durum değişmez.
	await Promise.all( [ page.waitForNavigation(), page.click( 'button[name="qrm_cf_save_form"]' ) ] );
	const ikinci = await durum();
	esit( kayit.settings.qrm_review_form_layout, ikinci.settings.qrm_review_form_layout, 'değişiklik yapmadan kaydet: düzen aynı' );
	esit( kayit.fields, ikinci.fields, 'değişiklik yapmadan kaydet: alanlar aynı' );
	esit( [ 'Yemek Lezzeti', 'Servis', 'Bizi değerlendirin', '#123456', tema ], [ ikinci.settings.crit_1_name, ikinci.settings.crit_2_name, ikinci.settings.form_title, ikinci.settings.btn_color, ikinci.settings.theme_style ], 'form kaydı ayarları (kriter, Form Görünümü) bozmaz' );

	console.log( '\nBoş / geçersiz form verisi' );
	for ( const [ ad, json ] of [ [ 'boş', '' ], [ 'geçersiz', '{bozuk' ], [ 'boş liste', '[]' ] ] ) {
		const html = await postForm( '/form', { qrm_cf_save_form: '1', _wpnonce: 'test-nonce', qrm_cf_system: 'review', qrm_cf_fields_json: json } );
		const d = await durum();
		esit( true, html.includes( 'Form verisi alınamadı, değişiklikler kaydedilmedi' ), `${ ad } JSON: yönetici notu gösterilir` );
		esit( ikinci.settings.qrm_review_form_layout, d.settings.qrm_review_form_layout, `${ ad } JSON: düzen ezilmedi` );
		esit( ikinci.fields, d.fields, `${ ad } JSON: alanlar ezilmedi` );
	}
	// Geçerli alanlar + adım etiketi hiç yok → etiketler korunur.
	await page.goto( `${ URL }/form` );
	await page.evaluate( () => document.querySelectorAll( '.qrm-fb-step-name' ).forEach( ( i ) => i.remove() ) );
	await Promise.all( [ page.waitForNavigation(), page.click( 'button[name="qrm_cf_save_form"]' ) ] );
	esit( ikinci.settings.qrm_review_form_layout.step_labels, ( await durum() ).settings.qrm_review_form_layout.step_labels, 'adım etiketi POST\'ta yoksa mevcut etiketler korunur' );

	console.log( '\nÖn yüz' );
	await page.goto( `${ URL }/onyuz` );
	const onyuzKriter = await page.$$eval( '.qrm-rating-row > span', ( s ) => s.map( ( x ) => x.textContent.trim() ) );
	esit( [ 'Yemek Lezzeti', 'Servis', 'Temizlik', 'Atmosfer' ], onyuzKriter, 'ön yüz kriter adları (pasif kriter yok)' );
	const html = await page.content();
	esit( true, html.includes( 'Puanınız' ) && html.includes( 'Düşünceleriniz' ), 'ön yüz adım etiketleri' );

	await browser.close();
} catch ( e ) {
	hata++;
	console.log( '  ✗ ' + ( e.stack || e ) );
} finally {
	sunucu.kill();
	fs.rmSync( DURUM, { recursive: true, force: true } );
}

const phpHata = sunucuLog.split( '\n' ).filter( ( l ) => /PHP (Fatal|Warning|Parse)/.test( l ) );
if ( phpHata.length ) {
	hata++;
	console.log( '  ✗ PHP hataları:\n' + phpHata.join( '\n' ) );
}
console.log( hata ? `\n${ hata } hata (${ dogrulama } doğrulama)` : `\nTüm testler geçti (${ dogrulama } doğrulama)` );
process.exit( hata ? 1 : 0 );
