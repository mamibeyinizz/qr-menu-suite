/**
 * Yapışkan kategori çubuğu yapışkan header'ın altında kalmaz (gerçek Chromium).
 *
 * Çalıştırma: node tests/yapiskan-cubuk.mjs
 */
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const js = readFileSync( new URL( '../modules/restoran-menu/assets/js/rma-frontend.js', import.meta.url ), 'utf8' );

const kategoriler = [ 'a', 'b', 'c', 'd' ];
const sayfa = ( header ) => `<!doctype html><html><head><meta charset="utf-8"><style>
body{margin:0}.hfb-header{height:70px;background:#000}.hfb-header--fixed{position:fixed;top:0;left:0;right:0;z-index:999}
.hfb-header.is-hidden{transform:translateY(-100%)}.rma-nav{height:50px;overflow:hidden;background:#333}
.rma-nav.is-sticky{position:fixed!important;top:0!important;left:0;right:0;z-index:90}
.rma-section{height:700px;scroll-margin-top:66px}h2{margin:0;height:30px}</style></head><body>
${ header ? `<div class="hfb-header-wrap" style="min-height:70px"><header class="hfb-header ${ header }"></header></div>` : '' }
<div style="height:200px"></div>
<div class="rma-wrap"><div class="rma-nav-wrapper"><nav class="rma-nav" id="rma-nav">${ kategoriler.map( ( k ) => `<button class="rma-nav-btn" data-slug="${ k }">${ k }</button>` ).join( '' ) }</nav></div>
<div id="rma-loader"></div><div id="rma-content" data-ozet="x">${ kategoriler.map( ( k ) => `<div class="rma-section" data-cat-slug="${ k }"><h2>${ k }</h2></div>` ).join( '' ) }</div></div>
<div style="height:900px"></div>
<script>var AJAX_URL='/ajax',NONCE='n',SUGGEST_CFG={},STICKY_ON=true,RMA_I18N={};</script><script>${ js }</script></body></html>`;

let hata = 0;
const ok = ( kosul, mesaj ) => {
	console.log( ( kosul ? '  ✓ ' : '  ✗ ' ) + mesaj );
	if ( ! kosul ) hata++;
};

const tarayici = await chromium.launch();
async function ac( header ) {
	const p = await tarayici.newPage( { viewport: { width: 390, height: 700 } } );
	p.on( 'pageerror', ( e ) => ok( false, 'sayfa hatası: ' + e.message ) );
	await p.route( 'http://cubuk.test/**', ( r ) => r.request().url().endsWith( '/ajax' )
		? r.fulfill( { contentType: 'application/json', body: '{"success":true,"data":{"ayni":true}}' } )
		: r.fulfill( { contentType: 'text/html; charset=utf-8', body: sayfa( header ) } ) );
	await p.goto( 'http://cubuk.test/' );
	await p.waitForTimeout( 300 );
	return p;
}
const git = async ( p, y ) => {
	await p.evaluate( ( v ) => window.scrollTo( 0, v ), y );
	await p.waitForTimeout( 450 );
};
const navUst = ( p ) => p.evaluate( () => Math.round( document.querySelector( '.rma-nav' ).getBoundingClientRect().top ) );
const tikla = async ( p, slug ) => {
	await p.evaluate( ( s ) => document.querySelector( `.rma-nav-btn[data-slug="${ s }"]` ).click(), slug );
	await p.waitForTimeout( 1500 );
	return p.evaluate( ( s ) => ( {
		baslik: Math.round( document.querySelector( `[data-cat-slug="${ s }"] h2` ).getBoundingClientRect().top ),
		etkin: document.querySelector( '.rma-nav-btn.active' )?.dataset.slug,
	} ), slug );
};

console.log( '\nYapışkan kategori çubuğu (Chromium)' );

let p = await ac( 'hfb-header--sticky hfb-header--fixed' );
await git( p, 900 );
ok( 70 === await navUst( p ), 'çubuk header alt kenarında' );
let t = await tikla( p, 'c' );
ok( t.baslik >= 120 && 'c' === t.etkin, `başlık header+çubuk altında kalmaz, etkin doğru (${ t.baslik }, ${ t.etkin })` );
t = await tikla( p, 'b' );
ok( t.baslik >= 120 && 'b' === t.etkin, `yukarı atlama (${ t.baslik }, ${ t.etkin })` );
await p.evaluate( () => document.querySelector( '.hfb-header' ).classList.add( 'is-hidden' ) );
await p.waitForTimeout( 450 );
ok( 0 === await navUst( p ), 'header gizlenince çubuk en üstte' );
await p.evaluate( () => document.querySelector( '.hfb-header' ).classList.remove( 'is-hidden' ) );
await p.waitForTimeout( 450 );
ok( 70 === await navUst( p ), 'header görününce çubuk altına döner' );
await p.evaluate( () => {
	document.querySelector( '.hfb-header' ).style.height = '96px';
} );
await p.waitForTimeout( 500 );
ok( 96 === await navUst( p ), 'header boyu değişince yeniden ölçülür' );

for ( const [ ad, header ] of [ [ 'yapışkan header kapalı', 'duz' ], [ 'header modülü kapalı', null ] ] ) {
	p = await ac( header );
	await git( p, 900 );
	ok( 0 === await navUst( p ), `${ ad }: çubuk en üstte` );
	t = await tikla( p, 'c' );
	ok( t.baslik >= 50 && t.baslik < 110 && 'c' === t.etkin, `${ ad }: başlık çubuğun hemen altında (${ t.baslik })` );
}

await tarayici.close();
console.log( hata ? `\n${ hata } doğrulama başarısız` : '\nTüm doğrulamalar geçti' );
process.exit( hata ? 1 : 0 );
