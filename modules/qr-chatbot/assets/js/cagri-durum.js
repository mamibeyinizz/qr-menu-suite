/**
 * QR Menu Official — garson / hesap çağrısı durum mantığı (DOM'suz, saf).
 *
 * buttons.js bu dosyaya bağımlıdır (window.qmoCagriDurum). Zaman ve depolama
 * dışarıdan verilir; böylece node ile test edilebilir:
 *
 *   node tests/cagri-durum-test.js
 *
 * Kayıt biçimi (sessionStorage 'qmoCagri:<tip>'):
 *   { masa, tip, cagriId, zaman, durum: 'bekliyor'|'onaylandi', onayZaman }
 *   zaman / onayZaman: ms (Date.now()).
 */
( function ( kok, fabrika ) {
	'use strict';
	var api = fabrika();
	if ( 'object' === typeof module && module.exports ) {
		module.exports = api;
	}
	if ( kok ) {
		kok.qmoCagriDurum = api;
	}
}( 'undefined' !== typeof window ? window : null, function () {
	'use strict';

	var YOKLAMA_MS = 20000;          // bekleyen çağrıyı sorma aralığı
	var BEKLEME_UST_MS = 600000;     // 10 dk: sonra "Tekrar hatırlat"
	var GELIYOR_MS = 60000;          // onaydan sonra "geliyor" yazısının süresi
	var KAYIT_OMRU_MS = 1800000;     // 30 dk: bundan eski kayıt atılır

	function sayi( v ) {
		var n = Number( v );
		return isFinite( n ) ? n : 0;
	}

	/**
	 * Bekleme saatinin başlangıcı: sunucunun bildirdiği oluşturma zamanı geçerli,
	 * gelecekte değil ve 10 dk'dan eski değilse o; değilse şimdi. (Cihaz saati
	 * sunucudan saparsa ya da çağrı eskiyse buton hemen "Tekrar hatırlat"a
	 * düşmesin / saat sonsuza uzamasın.)
	 */
	function beklemeBaslangici( olusturma, simdi ) {
		var ms = olusturma ? Date.parse( olusturma ) : NaN;
		if ( isNaN( ms ) || ms > simdi || ( simdi - ms ) >= BEKLEME_UST_MS ) {
			return simdi;
		}
		return ms;
	}

	/**
	 * Kaydın şimdiki evresi.
	 *
	 * @return {'bekliyor'|'geliyor'|'hatirlat'|'bitti'}
	 */
	function faz( kayit, simdi ) {
		if ( ! kayit ) {
			return 'bitti';
		}
		var zaman = sayi( kayit.zaman );
		if ( 'onaylandi' === kayit.durum ) {
			var onay = sayi( kayit.onayZaman ) || zaman;
			return ( simdi - onay ) < GELIYOR_MS ? 'geliyor' : 'bitti';
		}
		var gecen = simdi - zaman;
		if ( gecen >= KAYIT_OMRU_MS ) {
			return 'bitti';
		}
		return gecen >= BEKLEME_UST_MS ? 'hatirlat' : 'bekliyor';
	}

	/** Evre sonunda butonun kalan süresi (ms) — geri sayım çubuğu için. */
	function kalanMs( kayit, simdi ) {
		var f = faz( kayit, simdi );
		if ( 'bekliyor' === f ) {
			return Math.max( 0, sayi( kayit.zaman ) + BEKLEME_UST_MS - simdi );
		}
		if ( 'geliyor' === f ) {
			return Math.max( 0, ( sayi( kayit.onayZaman ) || sayi( kayit.zaman ) ) + GELIYOR_MS - simdi );
		}
		return 0;
	}

	/** Bir sonraki yoklamaya kadar bekleme (ms); yoklama gerekmiyorsa -1. */
	function sonrakiYoklamaMs( kayit, simdi, gorunur ) {
		if ( ! gorunur || 'bekliyor' !== faz( kayit, simdi ) ) {
			return -1;
		}
		return Math.min( YOKLAMA_MS, Math.max( 1, kalanMs( kayit, simdi ) ) );
	}

	/**
	 * Evre → i18n anahtarı. 'bekliyor'/'geliyor' tipe göre, 'hatirlat' ortak.
	 * buton: butonun yazısı; duyuru: aria-live metni.
	 */
	function metinAnahtari( evre, tip ) {
		var t = 'hesap' === tip ? 'hesap' : 'garson';
		if ( 'bekliyor' === evre ) {
			return { buton: t + 'BekleniyorBtn', duyuru: t + 'Iletildi' };
		}
		if ( 'geliyor' === evre ) {
			return { buton: t + 'GeliyorBtn', duyuru: t + 'GeliyorMsg' };
		}
		if ( 'hatirlat' === evre ) {
			return { buton: 'tekrarHatirlatBtn', duyuru: 'tekrarHatirlatMsg' };
		}
		return { buton: '', duyuru: 'cagriSonlandi' };
	}

	/** Yerleşik TR yedekleri (qmoData.i18n yoksa / eski). */
	var YEDEK = {
		garsonBekleniyorBtn: '✓ Çağrıldı · bekleniyor',
		hesapBekleniyorBtn: '✓ İstendi · bekleniyor',
		garsonGeliyorBtn: '✓ Garson geliyor',
		hesapGeliyorBtn: '✓ Hesap geliyor',
		tekrarHatirlatBtn: 'Tekrar hatırlat',
		garsonIletildi: 'Garson çağrınız iletildi.',
		hesapIletildi: 'Hesap talebiniz iletildi.',
		garsonGeliyorMsg: 'Garson çağrınız onaylandı, garson geliyor.',
		hesapGeliyorMsg: 'Hesap talebiniz onaylandı, hesap geliyor.',
		tekrarHatirlatMsg: 'Çağrınız hâlâ bekliyor. Tekrar hatırlatabilirsiniz.',
		cagriSonlandi: 'Çağrı durumu güncellendi.'
	};

	/**
	 * Saf: sunucudaki durumu kayda uygular.
	 *
	 * @param {Object} kayit Mevcut kayıt.
	 * @param {string} durum 'bekliyor'|'onaylandi'|'iptal'|'yok' (diğer → bekliyor sayılır, kayıt korunur).
	 * @return {{kayit:Object|null,degisti:boolean}} kayit null → butonu normale döndür.
	 */
	function durumUygula( kayit, durum, simdi ) {
		if ( 'iptal' === durum || 'yok' === durum ) {
			return { kayit: null, degisti: true };
		}
		if ( 'onaylandi' === durum ) {
			if ( 'onaylandi' === kayit.durum ) {
				return { kayit: kayit, degisti: false };
			}
			var k = {};
			for ( var a in kayit ) {
				if ( Object.prototype.hasOwnProperty.call( kayit, a ) ) {
					k[ a ] = kayit[ a ];
				}
			}
			k.durum = 'onaylandi';
			k.onayZaman = simdi;
			return { kayit: k, degisti: true };
		}
		return { kayit: kayit, degisti: false };
	}

	/**
	 * sessionStorage ham değerinden güvenilir kayıt çıkarır; geçersiz/başka
	 * masa/başka tip/süresi dolmuş ise null.
	 *
	 * @param {string|null} ham   Saklanan JSON.
	 * @param {string}      tip   'garson'|'hesap'.
	 * @param {string}      masa  Bilinen masa ('' → bilinmiyor; sunucu doğrular).
	 */
	function kayitAyikla( ham, tip, masa, simdi ) {
		var k;
		try {
			k = JSON.parse( ham );
		} catch ( e ) {
			return null;
		}
		if ( ! k || 'object' !== typeof k || k.tip !== tip || ! /^[A-Za-z0-9_-]{1,64}$/.test( String( k.cagriId || '' ) ) ) {
			return null;
		}
		if ( masa && k.masa && String( k.masa ) !== String( masa ) ) {
			return null;
		}
		if ( 'onaylandi' !== k.durum ) {
			k.durum = 'bekliyor';
		}
		k.zaman = sayi( k.zaman );
		if ( k.zaman <= 0 || k.zaman > simdi + 60000 ) {
			return null;
		}
		return 'bitti' === faz( k, simdi ) ? null : k;
	}

	/** Sunucu yanıtından ('success' gövdesi) yeni kayıt; cagriId yoksa null (eski sunucu). */
	function kayitOlustur( veri, tip, simdi ) {
		if ( ! veri || ! /^[A-Za-z0-9_-]{1,64}$/.test( String( veri.cagriId || '' ) ) ) {
			return null;
		}
		return {
			masa: veri.masa ? String( veri.masa ) : '',
			tip: tip,
			cagriId: String( veri.cagriId ),
			zaman: beklemeBaslangici( veri.olusturma, simdi ),
			durum: 'bekliyor',
			onayZaman: 0
		};
	}

	return {
		YOKLAMA_MS: YOKLAMA_MS,
		BEKLEME_UST_MS: BEKLEME_UST_MS,
		GELIYOR_MS: GELIYOR_MS,
		KAYIT_OMRU_MS: KAYIT_OMRU_MS,
		YEDEK: YEDEK,
		beklemeBaslangici: beklemeBaslangici,
		faz: faz,
		kalanMs: kalanMs,
		sonrakiYoklamaMs: sonrakiYoklamaMs,
		metinAnahtari: metinAnahtari,
		durumUygula: durumUygula,
		kayitAyikla: kayitAyikla,
		kayitOlustur: kayitOlustur
	};
} ) );
