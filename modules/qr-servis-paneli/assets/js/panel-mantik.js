/**
 * Servis Paneli — saf mantık (DOM'suz, node ile test edilir).
 *
 *   node tests/servis-paneli-sayac-test.js
 */
( function ( kok ) {
	'use strict';

	var KAPALI = { tamamlandi: true, iptal: true };

	function kapaliMi( durum ) {
		return !! KAPALI[ durum ];
	}

	function cagriMi( tip ) {
		return 'garson' === tip || 'hesap' === tip;
	}

	/**
	 * Kartın gösterdiği süre (saniye).
	 * Açık kart: şimdi - oluşma (canlı). Kapalı kart: bitiş - oluşma (SABİT);
	 * bitiş bilinmiyorsa null (sayaç hiç çalıştırılmaz, süre gösterilmez).
	 */
	function gecenSaniye( kayit, simdiSn ) {
		if ( ! kayit.olusmaTs ) {
			return 0;
		}

		if ( kapaliMi( kayit.durum ) ) {
			if ( ! kayit.bitisTs ) {
				return null;
			}

			return Math.max( 0, kayit.bitisTs - kayit.olusmaTs );
		}

		return Math.max( 0, simdiSn - kayit.olusmaTs );
	}

	/** Kırmızı/sarı aciliyet yalnızca açık kartta. */
	function aciliyet( saniye, durum, esikSari, esikKirmizi ) {
		if ( kapaliMi( durum ) || null === saniye ) {
			return '';
		}
		if ( saniye >= esikKirmizi ) {
			return 'kirmizi';
		}
		if ( saniye >= esikSari ) {
			return 'sari';
		}

		return 'yesil';
	}

	function sureMetni( saniye ) {
		var dk = Math.floor( saniye / 60 );
		var sn = saniye % 60;

		return dk + ':' + ( sn < 10 ? '0' : '' ) + sn;
	}

	/** "2 dk 10 sn" */
	function sureYazi( saniye ) {
		var dk = Math.floor( saniye / 60 );
		var sn = saniye % 60;

		return ( dk > 0 ? dk + ' dk ' : '' ) + sn + ' sn';
	}

	/** Tip filtresi garson/hesap iken Hazırlanıyor ve Serviste sütunları gizlenir. */
	function gizliSutunlar( tipFiltresi ) {
		return cagriMi( tipFiltresi ) ? [ 'hazirlaniyor', 'serviste' ] : [];
	}

	/** Kart tipine göre geçiş hedefleri; birincil düğme ilk hedeftir. */
	function hedefler( akisTip, tip, durum ) {
		var akis = ( akisTip && akisTip[ tip ] ) || {};

		return akis[ durum ] || [];
	}

	/** Kapalı sütunlarda son N kart (en yeni bitiş üstte); hepsi isteniyorsa tümü. */
	function sutunKartlari( kayitlar, durum, sinir, hepsi ) {
		var liste = kayitlar.slice();

		if ( kapaliMi( durum ) ) {
			liste.sort( function ( a, b ) {
				return ( ( b.bitisTs || b.olusmaTs || 0 ) - ( a.bitisTs || a.olusmaTs || 0 ) );
			} );

			if ( ! hepsi && liste.length > sinir ) {
				return { kartlar: liste.slice( 0, sinir ), toplam: liste.length, kesik: true };
			}
		}

		return { kartlar: liste, toplam: liste.length, kesik: false };
	}

	var api = {
		kapaliMi: kapaliMi,
		cagriMi: cagriMi,
		gecenSaniye: gecenSaniye,
		aciliyet: aciliyet,
		sureMetni: sureMetni,
		sureYazi: sureYazi,
		gizliSutunlar: gizliSutunlar,
		hedefler: hedefler,
		sutunKartlari: sutunKartlari
	};

	if ( 'object' === typeof module && module.exports ) {
		module.exports = api;
	} else {
		kok.QRMS_SP_Mantik = api;
	}
}( this ) );
