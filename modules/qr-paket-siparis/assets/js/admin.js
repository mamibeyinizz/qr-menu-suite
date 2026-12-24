/**
 * Paket Sipariş — yönetim: anahtar, numara doğrulama, canlı önizleme.
 *
 * Numara kuralı qmo_wa_numara_temizle() ile, mesaj üretimi
 * qrms_paket_siparis_mesaj() ile birebir aynıdır (bkz. tests/test-paket-siparis.php).
 */
( function () {
	'use strict';

	var V = window.QRMS_PS;
	var $ = function ( id ) { return document.getElementById( id ); };
	if ( ! V || ! $( 'qrms-ps-form' ) ) {
		return;
	}

	function numara( ham ) {
		var n = String( ham || '' ).replace( /\D+/g, '' );
		if ( '' === n ) {
			return '';
		}
		if ( 0 === n.indexOf( '00' ) ) {
			n = n.slice( 2 );
		} else if ( 11 === n.length && '0' === n[ 0 ] ) {
			n = '90' + n.slice( 1 );
		} else if ( 10 === n.length && '5' === n[ 0 ] ) {
			n = '90' + n;
		}
		return ( n.length >= 10 && n.length <= 15 ) ? n : '';
	}

	function tutar( t ) {
		var s;
		try {
			s = Number( t ).toLocaleString( V.yerel, { minimumFractionDigits: Math.abs( t - Math.round( t ) ) < 0.005 ? 0 : 2, maximumFractionDigits: 2 } );
		} catch ( e ) {
			s = Number( t ).toFixed( 2 );
		}
		return V.paraBicimi.replace( '%s', s );
	}

	function degistir( metin, harita ) {
		// strtr gibi: tek geçiş, uzun anahtar önce; yerine konan metin tekrar taranmaz.
		var anahtarlar = Object.keys( harita ).sort( function ( a, b ) { return b.length - a.length; } );
		var re = new RegExp( anahtarlar.map( function ( k ) { return k.replace( /[{}]/g, '\\$&' ); } ).join( '|' ), 'g' );
		return metin.replace( re, function ( m ) { return harita[ m ]; } );
	}

	function mesaj() {
		var satirBicim = $( 'qrms-ps-satir' ).value;
		var toplam = 0;
		var satirlar = V.sepet.urunler.map( function ( u ) {
			var t = parseInt( u.adet, 10 ) * parseFloat( u.fiyat );
			toplam += t;
			return degistir( satirBicim, { '{adet}': String( parseInt( u.adet, 10 ) ), '{urun}': u.urun, '{tutar}': tutar( t ) } );
		} );
		return degistir( $( 'qrms-ps-sablon' ).value, {
			'{urunler}': satirlar.join( '\n' ),
			'{toplam}': tutar( toplam ),
			'{odeme}': V.sepet.odeme,
			'{ad}': V.sepet.ad,
			'{telefon}': V.sepet.telefon,
			'{adres}': V.sepet.adres,
			'{not}': V.sepet.not
		} );
	}

	var onizleme = $( 'qrms-ps-onizleme' );
	var sayac = $( 'qrms-ps-sayac' );
	var uyari = $( 'qrms-ps-uyari' );
	var test = $( 'qrms-ps-test' );

	function guncelle() {
		var m = mesaj();
		var uzunluk = Array.from( m ).length;
		onizleme.textContent = m;
		sayac.textContent = V.sayac.replace( '%1$d', uzunluk ).replace( '%2$d', V.esik );
		sayac.classList.toggle( 'is-asim', uzunluk > V.esik );
		uyari.hidden = uzunluk <= V.esik;
		if ( test ) {
			test.href = 'https://wa.me/' + test.getAttribute( 'data-numara' ) + '?text=' + encodeURIComponent( m );
		}
	}

	$( 'qrms-ps-sablon' ).addEventListener( 'input', guncelle );
	$( 'qrms-ps-satir' ).addEventListener( 'input', guncelle );

	// Anahtar.
	var sw = $( 'qrms-ps-sw' );
	var gizli = $( 'qrms-ps-enabled' );
	var neden = $( 'qrms-ps-sw-neden' );
	var alan = $( 'qrms-ps-numara' );

	function anahtar( acik ) {
		sw.classList.toggle( 'on', acik );
		sw.setAttribute( 'aria-checked', acik ? 'true' : 'false' );
		gizli.value = acik ? '1' : '0';
	}

	function numaraKontrol() {
		var ham = alan.value.trim();
		var gecerli = '' !== numara( ham );
		sw.disabled = ! gecerli;
		alan.setAttribute( 'aria-invalid', ( '' !== ham && ! gecerli ) ? 'true' : 'false' );
		if ( ! gecerli ) {
			anahtar( false );
			neden.textContent = '' === ham ? V.numaraYok : V.numaraHata;
		} else {
			neden.textContent = '';
		}
	}

	sw.addEventListener( 'click', function () {
		if ( ! sw.disabled ) {
			anahtar( 'true' !== sw.getAttribute( 'aria-checked' ) );
		}
	} );
	alan.addEventListener( 'input', numaraKontrol );
	numaraKontrol();
}() );
