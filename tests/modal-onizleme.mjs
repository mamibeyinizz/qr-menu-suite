/**
 * Menü modalı sunucuyu beklemeden karttaki bilgiyle dolar (gerçek Chromium).
 *
 * Çalıştırma: node tests/modal-onizleme.mjs
 */
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const js = readFileSync( new URL( '../modules/restoran-menu/assets/js/rma-frontend.js', import.meta.url ), 'utf8' );

const kart = ( i ) => `<div class="rma-card" data-id="${ i }" role="button" tabindex="0"><h3 class="rma-card-title">Ürün ${ i }</h3><p class="rma-card-desc">Açıklama ${ i }</p><span class="rma-card-price">${ i }0 ₺</span></div>`;
const sayfa = `<!doctype html><html><head><meta charset="utf-8"><style>.rma-modal-overlay{display:none}.rma-modal-overlay.open{display:block}</style></head><body>
<div class="rma-wrap"><div class="rma-nav-wrapper"><nav class="rma-nav" id="rma-nav"></nav></div><div id="rma-loader"></div>
<div id="rma-content" data-ozet="x">${ [ 1, 2, 3 ].map( kart ).join( '' ) }</div></div>
<div class="rma-modal-overlay" id="rma-modal"><div class="rma-modal-box"><button class="rma-modal-close">x</button><div class="rma-modal-inner"></div></div></div>
<script>var AJAX_URL='/ajax',NONCE='n',SUGGEST_CFG={},STICKY_ON=false,RMA_I18N={};</script><script>${ js }</script></body></html>`;

let hata = 0;
const ok = ( kosul, mesaj ) => {
	console.log( ( kosul ? '  ✓ ' : '  ✗ ' ) + mesaj );
	if ( ! kosul ) hata++;
};

const tarayici = await chromium.launch();
const p = await tarayici.newPage();
p.on( 'pageerror', ( e ) => ok( false, 'sayfa hatası: ' + e.message ) );
await p.route( 'http://modal.test/**', async ( r ) => {
	const veri = r.request().postData() || '';
	if ( ! r.request().url().endsWith( '/ajax' ) ) {
		return r.fulfill( { contentType: 'text/html; charset=utf-8', body: sayfa } );
	}
	if ( ! veri.includes( 'rma_get_product_details' ) ) {
		return r.fulfill( { contentType: 'application/json', body: '{"success":true,"data":{"ayni":true}}' } );
	}
	const id = new URLSearchParams( veri ).get( 'id' );
	// İlk ürünün yanıtı geç döner: sonradan açılanın üstüne yazmamalı.
	await new Promise( ( c ) => setTimeout( c, '1' === id ? 1500 : 400 ) );
	return r.fulfill( { contentType: 'application/json', body: JSON.stringify( { success: true, data: `<div class="rma-modal-body"><h2 class="rma-modal-title">Sunucu ${ id }</h2></div>` } ) } );
} );
await p.goto( 'http://modal.test/' );
await p.waitForTimeout( 300 );
const baslik = () => p.textContent( '.rma-modal-title' );

console.log( '\nMenü modalı — anında önizleme (Chromium)' );
await p.click( '.rma-card[data-id="1"]' );
ok( 'Ürün 1' === await baslik(), 'ad yanıt beklemeden görünür' );
ok( null === await p.$( '.rma-modal-body' ), 'önizlemede sepet eklerinin bağlandığı sınıf yok' );
ok( null !== await p.$( '.rma-modal-box.rma-tam-boy' ), 'yükseklik bilinmiyorken kutu baştan tam boy açılır' );
await p.click( '.rma-modal-close' );
await p.waitForTimeout( 500 );
await p.click( '.rma-card[data-id="3"]' );
await p.waitForTimeout( 1800 );
ok( 'Sunucu 3' === await baslik(), 'geç gelen eski yanıt yeni ürünün üstüne yazmaz' );

// Toplu ön yükleme yanıtı hiç gelmezse dokunulan kart yine dolar.
const q = await tarayici.newPage();
await q.route( 'http://modal.test/**', async ( r ) => {
	const veri = r.request().postData() || '';
	if ( ! r.request().url().endsWith( '/ajax' ) ) {
		return r.fulfill( { contentType: 'text/html; charset=utf-8', body: sayfa } );
	}
	if ( veri.includes( 'rma_get_product_details_batch' ) ) {
		return; // yanıtsız
	}
	if ( ! veri.includes( 'rma_get_product_details' ) ) {
		return r.fulfill( { contentType: 'application/json', body: '{"success":true,"data":{"ayni":true}}' } );
	}
	return r.fulfill( { contentType: 'application/json', body: JSON.stringify( { success: true, data: '<div class="rma-modal-body"><h2 class="rma-modal-title">Tekli</h2></div>' } ) } );
} );
await q.goto( 'http://modal.test/' );
await q.waitForTimeout( 1200 );
await q.click( '.rma-card[data-id="2"]' );
await q.waitForTimeout( 2500 );
ok( 'Tekli' === await q.textContent( '.rma-modal-title' ), 'toplu yanıt kaybolursa kart kendi isteğiyle dolar' );

await tarayici.close();
console.log( hata ? `\n${ hata } doğrulama başarısız` : '\nTüm doğrulamalar geçti' );
process.exit( hata ? 1 : 0 );
