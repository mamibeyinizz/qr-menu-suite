/**
 * OKH-1 okunabilirlik ve hiyerarşi denetimi (bkz. docs/okunabilirlik-ve-hiyerarsi-kurali.md).
 *
 * Kullanım:
 *   BASE_URL=https://site.example STORAGE_STATE=state.json \
 *     node scripts/okunabilirlik-denetimi.js 390 1366 [sayfa1,sayfa2,...]
 *
 * Gereksinim: playwright; STORAGE_STATE yönetici oturumunu içeren Playwright durum dosyası.
 * Sayfa listesi verilmezse panelin ana sayfalarından başlayıp menüyü gezerek bulunur.
 */
const { chromium } = require( 'playwright' );

const BASE = ( process.env.BASE_URL || '' ).replace( /\/$/, '' );
const STATE = process.env.STORAGE_STATE;
const SCALE = [ 12, 13, 14, 15, 16, 17, 18, 20, 22, 24, 26 ];
const GAP = { H2: 14, H3: 10, H4: 8 };

if ( ! BASE || ! STATE ) {
	console.error( 'BASE_URL ve STORAGE_STATE gerekli.' );
	process.exit( 2 );
}

( async () => {
	const widths = process.argv.slice( 2 ).filter( ( a ) => /^\d+$/.test( a ) ).map( Number );
	const list = ( process.argv.find( ( a ) => a.includes( 'qrms-' ) ) || '' ).split( ',' ).filter( Boolean );
	const browser = await chromium.launch();
	let kusur = 0;

	for ( const W of widths.length ? widths : [ 390, 1366 ] ) {
		const ctx = await browser.newContext( { viewport: { width: W, height: W < 500 ? 844 : 900 }, storageState: STATE } );
		let pages = list;
		if ( ! pages.length ) {
			const p = await ctx.newPage();
			await p.goto( BASE + '/wp-admin/admin.php?page=qrms-overview', { waitUntil: 'load' } );
			pages = await p.$$eval( 'a[href*="page=qrms-"]', ( a ) => [ ...new Set( a.map( ( x ) => ( x.getAttribute( 'href' ).match( /page=([a-z0-9_-]+)/i ) || [] )[ 1 ] ).filter( Boolean ) ) ] );
			await p.close();
		}
		for ( const pg of pages ) {
			const p = await ctx.newPage();
			await p.goto( BASE + '/wp-admin/admin.php?page=' + pg, { waitUntil: 'load' } );
			await p.waitForTimeout( 1200 );
			const r = await p.evaluate( ( { SCALE, GAP } ) => {
				const vis = ( e ) => { const r = e.getBoundingClientRect(); const c = getComputedStyle( e ); return r.width > 1 && r.height > 1 && c.visibility !== 'hidden' && c.display !== 'none'; };
				const skip = ( e ) => e.closest( '[class*="preview"],[class*="onizleme"],.screen-reader-text,.qrms-shell__sr-only,.splash-pay' );
				const o = { h1: 0, atlama: 0, olcekDisi: [], kucuk: [], uzunSatir: 0, baslikBosluk: [] };
				const hs = [ ...document.querySelectorAll( '.qrms-shell__title, #qrms-shell-content h1, #qrms-shell-content h2, #qrms-shell-content h3, #qrms-shell-content h4' ) ].filter( ( e ) => vis( e ) && ! skip( e ) );
				let prev = 0;
				hs.forEach( ( e ) => {
					const l = e.classList.contains( 'qrms-shell__title' ) ? 1 : +e.tagName[ 1 ];
					if ( l === 1 ) o.h1++;
					if ( prev && l > prev + 1 ) o.atlama++;
					prev = l;
					const n = e.nextElementSibling;
					if ( n && GAP[ e.tagName ] && ! e.classList.contains( 'qrms-shell__title' ) ) {
						const g = Math.round( n.getBoundingClientRect().top - e.getBoundingClientRect().bottom );
						if ( g >= 0 && g < GAP[ e.tagName ] - 2 && getComputedStyle( n ).display !== 'inline' ) o.baslikBosluk.push( e.tagName + ' ' + g + 'px "' + e.textContent.trim().slice( 0, 18 ) + '"' );
					}
				} );
				document.querySelectorAll( '#qrms-shell-content *' ).forEach( ( e ) => {
					if ( ! vis( e ) || skip( e ) ) return;
					const own = [ ...e.childNodes ].filter( ( n ) => n.nodeType === 3 && n.textContent.trim().length > 1 );
					if ( ! own.length ) return;
					const cs = getComputedStyle( e ); const fs = parseFloat( cs.fontSize );
					if ( fs < 12 ) o.kucuk.push( fs + 'px "' + e.textContent.trim().slice( 0, 14 ) + '"' );
					else if ( ! SCALE.includes( Math.round( fs ) ) || Math.abs( fs - Math.round( fs ) ) > 0.4 ) o.olcekDisi.push( fs + 'px "' + e.textContent.trim().slice( 0, 14 ) + '"' );
					if ( ( e.tagName === 'P' || e.classList.contains( 'description' ) ) && e.textContent.trim().length > 80 ) {
						if ( e.getBoundingClientRect().width / ( fs * 0.52 ) > 100 ) o.uzunSatir++;
					}
				} );
				return o;
			}, { SCALE, GAP } );
			const sorun = ( r.h1 !== 1 ? 1 : 0 ) + r.atlama + r.olcekDisi.length + r.kucuk.length + r.uzunSatir + r.baslikBosluk.length;
			kusur += sorun;
			if ( sorun ) console.log( W + 'px ' + pg + ' ' + JSON.stringify( { ...r, olcekDisi: r.olcekDisi.slice( 0, 3 ), kucuk: r.kucuk.slice( 0, 3 ), baslikBosluk: r.baslikBosluk.slice( 0, 3 ) } ) );
			await p.close();
		}
		await ctx.close();
	}
	await browser.close();
	console.log( kusur === 0 ? 'OKH-1: kusur yok' : 'OKH-1: toplam ' + kusur + ' kusur' );
	process.exit( kusur === 0 ? 0 : 1 );
} )();
