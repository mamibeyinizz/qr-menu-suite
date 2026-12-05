/**
 * Paket Sipariş ön yüzü — gerçek Chromium testi (Playwright).
 *
 * Çalıştırma: node tests/paket-siparis-onyuz.mjs
 *
 * Doğrular: düz üründe "+ Sepet" var; porsiyonlu ve ekstralı üründe düğme
 * yok, sabit not var; masa ipucu çerezinde hiçbir şey kurulmaz.
 */
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const js = readFileSync( new URL( '../modules/qr-paket-siparis/assets/js/onyuz.js', import.meta.url ), 'utf8' );

const NOT = 'Bu ürün için seçenekler var, lütfen WhatsApp\'tan yazın.';
const cfg = {
	uc: '/x', nonce: 'n', min: 0, kapali: '', adetTavan: 20, satirTavan: 30, odemeler: [],
	kvkk: 'k', kvkkUrl: '', teslimat: '', hazirlik: '', buton: 'Paket Sipariş', para: '%s ₺', yerel: 'tr-TR',
	i18n: { ekle: '+ Sepet', secenekli: NOT, eklendi: 'e', adet: 'Adet', azalt: 'Azalt', arttir: 'Arttır', urunNotu: 'Not',
		cubuk: 'Paket sepeti', urunSayisi: '%d ürün', kapat: 'Kapat' },
};
const sayfa = ( cerez ) => `<!doctype html><html><head><meta charset="utf-8"></head><body>
<div class="rma-modal-body" id="duz" data-id="1" data-fiyat="10.00"><h2 class="rma-modal-title">Ayran</h2></div>
<div class="rma-modal-body" id="porsiyon" data-id="2" data-fiyat="100.00"><h2 class="rma-modal-title">Pide</h2>
  <div class="rma-porsiyon" data-rma-porsiyon="1"></div></div>
<div class="rma-modal-body" id="ekstra" data-id="3" data-fiyat="90.00"><h2 class="rma-modal-title">Burger</h2>
  <details class="rma-ekstra" data-rma-ekstra="1"></details></div>
<div id="qrms-ps-root" hidden></div>
<script>${ cerez ? "Object.defineProperty(Document.prototype,'cookie',{get(){return 'qmo_o=1'},set(){}});" : '' }
window.QRMS_PS_ON=${ JSON.stringify( cfg ) };</script><script>${ js }</script></body></html>`;

let hata = 0;
const ok = ( kosul, mesaj ) => {
	console.log( ( kosul ? '  ✓ ' : '  ✗ ' ) + mesaj );
	if ( ! kosul ) hata++;
};

const tarayici = await chromium.launch();
const p = await tarayici.newPage();
p.on( 'pageerror', ( e ) => console.log( '  sayfa hatası: ' + e.message ) );
await p.route( 'http://paket.test/**', ( r ) => r.fulfill( { contentType: 'text/html; charset=utf-8', body: sayfa( r.request().url().endsWith( 'masa' ) ) } ) );
await p.goto( 'http://paket.test/' );
const durum = ( id ) => p.evaluate( ( i ) => {
	const g = document.getElementById( i );
	return { dugme: !! g.querySelector( '.qrms-ps-btn-ana' ), not: ( g.querySelector( '.qrms-ps-secenekli' ) || {} ).textContent || '' };
}, id );

console.log( '\nPaket Sipariş — ön yüz (Chromium)' );
const duz = await durum( 'duz' );
ok( duz.dugme && '' === duz.not, 'düz üründe + Sepet var' );
const por = await durum( 'porsiyon' );
ok( ! por.dugme && NOT === por.not, 'porsiyonlu üründe düğme yok, sabit not var' );
const eks = await durum( 'ekstra' );
ok( ! eks.dugme && NOT === eks.not, 'ekstralı üründe düğme yok, sabit not var' );

const p2 = await tarayici.newPage();
await p2.route( 'http://paket.test/**', ( r ) => r.fulfill( { contentType: 'text/html; charset=utf-8', body: sayfa( true ) } ) );
await p2.goto( 'http://paket.test/masa' );
ok( await p2.evaluate( () => ! document.getElementById( 'qrms-ps-root' ) && ! document.querySelector( '.qrms-ps-modal' ) ), 'masa ipucu çerezinde hiçbir şey kurulmaz' );

await tarayici.close();
console.log( hata ? `\n${ hata } doğrulama başarısız\n` : '\nTüm ön yüz doğrulamaları geçti\n' );
process.exit( hata ? 1 : 0 );
