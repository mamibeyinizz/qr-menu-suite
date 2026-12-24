/**
 * Paket Sipariş ön yüzü — gerçek Chromium testi (Playwright).
 *
 * Çalıştırma: node tests/paket-siparis-onyuz.mjs
 *
 * Doğrular: "+ Sepet" her üründe var; porsiyon ve ekstra farkı sepete doğru
 * yazılır; masa ipucu çerezinde hiçbir şey kurulmaz.
 */
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const js = readFileSync( new URL( '../modules/qr-paket-siparis/assets/js/onyuz.js', import.meta.url ), 'utf8' );

const cfg = {
	uc: '/x', nonce: 'n', min: 0, kapali: '', adetTavan: 20, satirTavan: 30, odemeler: [],
	kvkk: 'k', kvkkUrl: '', teslimat: '', hazirlik: '', buton: 'Paket Sipariş', para: '%s ₺', yerel: 'tr-TR',
	i18n: { ekle: '+ Sepet', eklendi: 'e', adet: 'Adet', azalt: 'Azalt', arttir: 'Arttır', urunNotu: 'Not',
		cubuk: 'Paket sepeti', urunSayisi: '%d ürün', kapat: 'Kapat' },
};
const sayfa = ( cerez ) => `<!doctype html><html><head><meta charset="utf-8"></head><body>
<div class="rma-modal-body" id="duz" data-id="1" data-fiyat="10.00"><h2 class="rma-modal-title">Ayran</h2></div>
<div class="rma-modal-body" id="porsiyon" data-id="2" data-fiyat="100.00"><h2 class="rma-modal-title">Pide</h2>
  <div class="rma-porsiyon" data-rma-porsiyon="1"><input type="radio" name="p" value="Küçük" data-fark="0"><input type="radio" name="p" value="Büyük" data-fark="40" checked></div></div>
<div class="rma-modal-body" id="ekstra" data-id="3" data-fiyat="90.00"><h2 class="rma-modal-title">Burger</h2>
  <details class="rma-ekstra" data-rma-ekstra="1" open><input type="checkbox" value="Peynir" data-fiyat="15" checked><input type="checkbox" value="Sos" data-fiyat="5"></details></div>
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
const ekle = ( id ) => p.evaluate( ( i ) => {
	const d = document.querySelector( '#' + i + ' .qrms-ps-btn-ana' );
	if ( ! d ) return null;
	d.click();
	return JSON.parse( localStorage.getItem( 'qrms_ps_sepet_v1' ) ).pop();
}, id );

console.log( '\nPaket Sipariş — ön yüz (Chromium)' );
const duz = await ekle( 'duz' );
ok( duz && 'Ayran' === duz.ad && 10 === duz.fiyat, 'düz ürün sepete girer' );
const por = await ekle( 'porsiyon' );
ok( por && 'Pide (Büyük)' === por.ad && 140 === por.fiyat && 'Büyük' === por.porsiyon, 'porsiyon farkı eklenir' );
const eks = await ekle( 'ekstra' );
ok( eks && 'Burger + Peynir' === eks.ad && 105 === eks.fiyat && 1 === eks.ekstralar.length, 'yalnız seçili ekstra eklenir' );

const p2 = await tarayici.newPage();
await p2.route( 'http://paket.test/**', ( r ) => r.fulfill( { contentType: 'text/html; charset=utf-8', body: sayfa( true ) } ) );
await p2.goto( 'http://paket.test/masa' );
ok( await p2.evaluate( () => ! document.getElementById( 'qrms-ps-root' ) && ! document.querySelector( '.qrms-ps-modal' ) ), 'masa ipucu çerezinde hiçbir şey kurulmaz' );

await tarayici.close();
console.log( hata ? `\n${ hata } doğrulama başarısız\n` : '\nTüm ön yüz doğrulamaları geçti\n' );
process.exit( hata ? 1 : 0 );
