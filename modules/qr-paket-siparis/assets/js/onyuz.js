/**
 * Paket Sipariş — ön yüz (bağımlılıksız, defer).
 *
 * Masa sepetinden tamamen ayrıdır: kendi çubuğu, kendi paneli, localStorage.
 * Masa sepeti uçlarına (qrservis/v1/order, admin-ajax) HİÇ istek atmaz.
 * Fiyat burada yalnızca GÖSTERİM içindir; geçerli tutarı sunucu hesaplar.
 * Kişisel bilgiler tarayıcıda da saklanmaz (yalnızca sepet saklanır).
 */
( function ( w, d ) {
	'use strict';

	var C = w.QRMS_PS_ON;
	var kok = d.getElementById( 'qrms-ps-root' );
	if ( ! C || ! kok ) {
		return;
	}

	/*
	 * Tam sayfa önbelleği oturumsuz sürümü masa müşterisine sunduysa: masa
	 * ipucu çerezi (qmo_o, HttpOnly değil) varken akış hiç kurulmaz. Asıl
	 * karar sunucudadır; uç masa oturumunda 403 döner.
	 */
	var cerez = '';
	try {
		cerez = d.cookie;
	} catch ( e ) { /* çerezsiz belge */ }
	if ( /(?:^|;\s*)qmo_o=1/.test( cerez ) ) {
		kok.parentNode.removeChild( kok );
		return;
	}

	var T = C.i18n;
	var ANAHTAR = 'qrms_ps_sepet_v1';
	var sepet = oku();
	var sid = sidAl();
	var son = null; // panel açılmadan önce odaktaki öğe.

	/* ---------- yardımcılar ---------- */

	function el( etiket, ozellik, cocuklar ) {
		var e = d.createElement( etiket );
		Object.keys( ozellik || {} ).forEach( function ( k ) {
			if ( 'text' === k ) {
				e.textContent = ozellik[ k ];
			} else if ( 'class' === k ) {
				e.className = ozellik[ k ];
			} else if ( false !== ozellik[ k ] && null !== ozellik[ k ] ) {
				e.setAttribute( k, true === ozellik[ k ] ? '' : ozellik[ k ] );
			}
		} );
		( cocuklar || [] ).forEach( function ( c ) {
			if ( c ) {
				e.appendChild( 'string' === typeof c ? d.createTextNode( c ) : c );
			}
		} );
		return e;
	}

	function tutar( t ) {
		var s;
		try {
			s = Number( t ).toLocaleString( C.yerel, { minimumFractionDigits: Math.abs( t - Math.round( t ) ) < 0.005 ? 0 : 2, maximumFractionDigits: 2 } );
		} catch ( e ) {
			s = Number( t ).toFixed( 2 );
		}
		return C.para.replace( '%s', s );
	}

	function oku() {
		try {
			var v = JSON.parse( w.localStorage.getItem( ANAHTAR ) || '[]' );
			return Array.isArray( v ) ? v.filter( function ( k ) {
				return k && k.id > 0 && k.adet > 0;
			} ).slice( 0, C.satirTavan ) : [];
		} catch ( e ) {
			return [];
		}
	}

	function yaz() {
		try {
			w.localStorage.setItem( ANAHTAR, JSON.stringify( sepet ) );
		} catch ( e ) { /* gizli sekme: yalnızca bellek */ }
		cubukCiz();
	}

	function sidAl() {
		var s = '';
		try {
			s = w.sessionStorage.getItem( 'qrms_ps_sid' ) || '';
			if ( ! s ) {
				s = Math.random().toString( 36 ).slice( 2 ) + Date.now().toString( 36 );
				w.sessionStorage.setItem( 'qrms_ps_sid', s );
			}
		} catch ( e ) {
			s = Math.random().toString( 36 ).slice( 2 );
		}
		return s;
	}

	function toplam() {
		return sepet.reduce( function ( t, k ) {
			return t + k.adet * ( Number( k.fiyat ) || 0 );
		}, 0 );
	}

	function adetToplam() {
		return sepet.reduce( function ( t, k ) {
			return t + k.adet;
		}, 0 );
	}

	/* ---------- canlı bölge (ekran okuyucu) ---------- */

	var duyuru = el( 'p', { class: 'qrms-ps-sr', 'aria-live': 'polite', role: 'status' } );
	kok.appendChild( duyuru );
	function duyur( m ) {
		duyuru.textContent = '';
		w.setTimeout( function () {
			duyuru.textContent = m;
		}, 30 );
	}

	/* ---------- ürün modalı: + Sepet bloğu ---------- */

	function stepper( deger, degisti, etiket ) {
		var sayi = el( 'span', { class: 'qrms-ps-adet-sayi', 'aria-live': 'polite', text: String( deger ) } );
		var eksi = el( 'button', { type: 'button', class: 'qrms-ps-ikon', 'aria-label': T.azalt + ': ' + etiket, text: '−' } );
		var arti = el( 'button', { type: 'button', class: 'qrms-ps-ikon', 'aria-label': T.arttir + ': ' + etiket, text: '+' } );
		eksi.addEventListener( 'click', function () {
			degisti( -1, sayi );
		} );
		arti.addEventListener( 'click', function () {
			degisti( 1, sayi );
		} );
		return el( 'div', { class: 'qrms-ps-adet', role: 'group', 'aria-label': T.adet + ': ' + etiket }, [ eksi, sayi, arti ] );
	}

	/* Modaldaki porsiyon/ekstra seçimi. Tutar yalnızca gösterim: sunucu katalogdan hesaplar. */
	function secim( govde ) {
		var s = { porsiyon: '', ekstralar: [], fark: 0 };
		var p = govde.querySelector( '[data-rma-porsiyon] input:checked' );
		if ( p ) {
			s.porsiyon = p.value || '';
			s.fark += parseFloat( p.getAttribute( 'data-fark' ) ) || 0;
		}
		Array.prototype.slice.call( govde.querySelectorAll( '[data-rma-ekstra] input:checked' ), 0, 10 ).forEach( function ( e ) {
			s.ekstralar.push( e.value || '' );
			s.fark += parseFloat( e.getAttribute( 'data-fiyat' ) ) || 0;
		} );
		return s;
	}

	function modalaEkle( govde ) {
		govde.setAttribute( 'data-qrms-ps', '1' );
		if ( '1' === govde.getAttribute( 'data-siparis-kapali' ) ) {
			return;
		}
		var id = parseInt( govde.getAttribute( 'data-id' ), 10 ) || 0;
		var fiyat = parseFloat( govde.getAttribute( 'data-fiyat' ) );
		var baslikEl = govde.querySelector( '.rma-modal-title' );
		var ad = baslikEl ? baslikEl.textContent.trim() : '';
		if ( id < 1 || isNaN( fiyat ) || ! ad ) {
			return;
		}

		var adet = 1;
		var notId = 'qrms-ps-mnot-' + id;
		var not = el( 'input', { type: 'text', id: notId, class: 'qrms-ps-input', maxlength: '100', autocomplete: 'off' } );
		var ekle = el( 'button', { type: 'button', class: 'qrms-ps-btn qrms-ps-btn-ana', text: T.ekle } );

		var blok = el( 'div', { class: 'qrms-ps-modal' }, [
			el( 'div', { class: 'qrms-ps-modal-satir' }, [
				stepper( adet, function ( fark, sayi ) {
					adet = Math.max( 1, Math.min( C.adetTavan, adet + fark ) );
					sayi.textContent = String( adet );
				}, ad ),
				ekle
			] ),
			el( 'label', { for: notId, class: 'qrms-ps-etiket', text: T.urunNotu } ),
			not
		] );

		ekle.addEventListener( 'click', function () {
			var n = not.value.trim().slice( 0, 100 );
			var s = secim( govde );
			var imza = [ id, s.porsiyon, s.ekstralar.join( '|' ), n ].join( '~' );
			var var_ = null;
			sepet.forEach( function ( k ) {
				if ( [ k.id, k.porsiyon || '', ( k.ekstralar || [] ).join( '|' ), k.not ].join( '~' ) === imza ) {
					var_ = k;
				}
			} );
			if ( var_ ) {
				var_.adet = Math.min( C.adetTavan, var_.adet + adet );
			} else if ( sepet.length < C.satirTavan ) {
				sepet.push( {
					id: id,
					ad: ad.slice( 0, 120 ) + ( s.porsiyon ? ' (' + s.porsiyon + ')' : '' ) + ( s.ekstralar.length ? ' + ' + s.ekstralar.join( ', ' ) : '' ),
					fiyat: Math.max( 0, fiyat + s.fark ),
					adet: adet,
					not: n,
					porsiyon: s.porsiyon,
					ekstralar: s.ekstralar
				} );
			}
			yaz();
			not.value = '';
			duyur( T.eklendi );
		} );

		govde.appendChild( blok );
	}

	var bekleyen = false;
	function tara() {
		bekleyen = false;
		d.querySelectorAll( '.rma-modal-body:not([data-qrms-ps])' ).forEach( modalaEkle );
	}
	new MutationObserver( function () {
		if ( ! bekleyen ) {
			bekleyen = true;
			w.requestAnimationFrame( tara );
		}
	} ).observe( d.body, { childList: true, subtree: true } );
	tara();

	/* ---------- sepet çubuğu ---------- */

	var cubukMetin = el( 'span', { class: 'qrms-ps-cubuk-metin' } );
	var cubukTutar = el( 'span', { class: 'qrms-ps-cubuk-tutar' } );
	var cubuk = el( 'button', { type: 'button', class: 'qrms-ps-cubuk', 'aria-haspopup': 'dialog', hidden: true }, [ cubukMetin, cubukTutar ] );
	cubuk.addEventListener( 'click', function () {
		ac( 'sepet' );
	} );
	kok.appendChild( cubuk );

	function cubukCiz() {
		var n = adetToplam();
		cubuk.hidden = 0 === n;
		cubukMetin.textContent = T.cubuk + ' · ' + T.urunSayisi.replace( '%d', n );
		cubukTutar.textContent = tutar( toplam() );
	}

	/* ---------- panel (dialog) ---------- */

	var baslik = el( 'h2', { class: 'qrms-ps-baslik', id: 'qrms-ps-baslik', tabindex: '-1' } );
	var kapatBtn = el( 'button', { type: 'button', class: 'qrms-ps-ikon qrms-ps-kapat', 'aria-label': T.kapat, text: '✕' } );
	var icerik = el( 'div', { class: 'qrms-ps-icerik' } );
	var kutu = el( 'div', { class: 'qrms-ps-kutu' }, [ el( 'div', { class: 'qrms-ps-ust' }, [ baslik, kapatBtn ] ), icerik ] );
	var panel = el( 'div', { class: 'qrms-ps-panel', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'qrms-ps-baslik', hidden: true }, [ kutu ] );
	kok.appendChild( panel );
	kok.hidden = false;

	kapatBtn.addEventListener( 'click', kapat );
	panel.addEventListener( 'click', function ( e ) {
		if ( e.target === panel ) {
			kapat();
		}
	} );
	panel.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			kapat();
			return;
		}
		if ( 'Tab' !== e.key ) {
			return;
		}
		var odaklar = kutu.querySelectorAll( 'button:not([disabled]), input:not([tabindex="-1"]), textarea, a[href], [tabindex="0"]' );
		if ( ! odaklar.length ) {
			return;
		}
		var ilk = odaklar[ 0 ];
		var sonO = odaklar[ odaklar.length - 1 ];
		if ( e.shiftKey && d.activeElement === ilk ) {
			e.preventDefault();
			sonO.focus();
		} else if ( ! e.shiftKey && d.activeElement === sonO ) {
			e.preventDefault();
			ilk.focus();
		}
	} );

	function ac( gorunum ) {
		if ( panel.hidden ) {
			son = d.activeElement;
		}
		panel.hidden = false;
		d.documentElement.classList.add( 'qrms-ps-kilit' );
		if ( 'form' === gorunum ) {
			formCiz();
		} else {
			sepetCiz();
		}
		baslik.focus();
	}

	function kapat() {
		panel.hidden = true;
		d.documentElement.classList.remove( 'qrms-ps-kilit' );
		if ( son && son.focus && d.contains( son ) && ! son.hidden ) {
			son.focus();
		} else if ( ! cubuk.hidden ) {
			cubuk.focus();
		}
		son = null;
	}

	function bilgiSatirlari() {
		var p = [];
		if ( C.hazirlik ) {
			p.push( el( 'p', { class: 'qrms-ps-bilgi', text: C.hazirlik } ) );
		}
		if ( C.teslimat ) {
			p.push( el( 'p', { class: 'qrms-ps-bilgi', text: C.teslimat } ) );
		}
		return p;
	}

	function sepetCiz() {
		baslik.textContent = T.baslik;
		icerik.textContent = '';

		if ( ! sepet.length ) {
			icerik.appendChild( el( 'p', { class: 'qrms-ps-bilgi', text: T.bos } ) );
			return;
		}

		var liste = el( 'ul', { class: 'qrms-ps-liste' } );
		sepet.forEach( function ( k, i ) {
			var notId = 'qrms-ps-not-' + i;
			var notAlan = el( 'input', { type: 'text', id: notId, class: 'qrms-ps-input', maxlength: '100', value: k.not || '', autocomplete: 'off' } );
			notAlan.addEventListener( 'change', function () {
				k.not = notAlan.value.trim().slice( 0, 100 );
				yaz();
			} );
			var sil = el( 'button', { type: 'button', class: 'qrms-ps-btn qrms-ps-btn-ikinci', 'aria-label': T.sil + ': ' + k.ad, text: T.sil } );
			sil.addEventListener( 'click', function () {
				sepet.splice( i, 1 );
				yaz();
				sepetCiz();
				baslik.focus();
				duyur( T.sil + ': ' + k.ad );
			} );
			var satirTutar = el( 'span', { class: 'qrms-ps-satir-tutar', text: tutar( k.adet * k.fiyat ) } );
			liste.appendChild( el( 'li', { class: 'qrms-ps-satir' }, [
				el( 'div', { class: 'qrms-ps-satir-ust' }, [ el( 'span', { class: 'qrms-ps-satir-ad', text: k.ad } ), satirTutar ] ),
				el( 'div', { class: 'qrms-ps-satir-alt' }, [
					stepper( k.adet, function ( fark, sayi ) {
						var yeni = k.adet + fark;
						if ( yeni > C.adetTavan ) {
							duyur( T.tavan.replace( '%d', C.adetTavan ) );
							return;
						}
						if ( yeni < 1 ) {
							return;
						}
						k.adet = yeni;
						sayi.textContent = String( yeni );
						satirTutar.textContent = tutar( k.adet * k.fiyat );
						yaz();
						ozetCiz();
					}, k.ad ),
					sil
				] ),
				el( 'label', { for: notId, class: 'qrms-ps-etiket', text: T.urunNotu } ),
				notAlan
			] ) );
		} );
		icerik.appendChild( liste );

		var toplamEl = el( 'p', { class: 'qrms-ps-toplam' } );
		var uyari = el( 'p', { class: 'qrms-ps-uyari', id: 'qrms-ps-eksik', 'aria-live': 'polite' } );
		var devam = el( 'button', { type: 'button', class: 'qrms-ps-btn qrms-ps-btn-ana qrms-ps-tam', text: C.buton } );
		devam.addEventListener( 'click', function () {
			if ( ! devam.disabled ) {
				formCiz();
				baslik.focus();
			}
		} );
		icerik.appendChild( toplamEl );
		bilgiSatirlari().forEach( function ( p ) {
			icerik.appendChild( p );
		} );
		icerik.appendChild( uyari );
		icerik.appendChild( devam );

		function ozetCiz() {
			var t = toplam();
			toplamEl.textContent = T.toplam + ': ' + tutar( t );
			var eksik = C.min > 0 ? C.min - t : 0;
			if ( C.kapali ) {
				uyari.textContent = C.kapali;
				devam.disabled = true;
			} else if ( eksik > 0.0001 ) {
				uyari.textContent = T.eksik.replace( '%s', tutar( eksik ) );
				devam.disabled = true;
			} else {
				uyari.textContent = '';
				devam.disabled = false;
			}
			devam.setAttribute( 'aria-describedby', uyari.textContent ? 'qrms-ps-eksik' : '' );
		}
		ozetCiz();
	}

	/* ---------- form ---------- */

	function alan( id, etiket, girdi, zorunlu ) {
		var hata = el( 'p', { class: 'qrms-ps-hata', id: id + '-hata', 'aria-live': 'polite' } );
		girdi.id = id;
		girdi.setAttribute( 'aria-describedby', id + '-hata' );
		if ( zorunlu ) {
			girdi.setAttribute( 'aria-required', 'true' );
		}
		return {
			kap: el( 'div', { class: 'qrms-ps-alan' }, [
				el( 'label', { for: id, class: 'qrms-ps-etiket' }, [ etiket, zorunlu ? el( 'span', { class: 'qrms-ps-zorunlu', text: ' (' + T.zorunlu + ')' } ) : null ] ),
				girdi,
				hata
			] ),
			girdi: girdi,
			hata: hata
		};
	}

	function formCiz() {
		baslik.textContent = T.formBaslik;
		icerik.textContent = '';

		var form = el( 'form', { class: 'qrms-ps-form', novalidate: true } );
		var genel = el( 'p', { class: 'qrms-ps-hata qrms-ps-genel', role: 'alert' } );

		var ad = alan( 'qrms-ps-ad', T.ad, el( 'input', { type: 'text', class: 'qrms-ps-input', maxlength: '80', autocomplete: 'name' } ), true );
		var tel = alan( 'qrms-ps-tel', T.telefon, el( 'input', { type: 'tel', class: 'qrms-ps-input', maxlength: '20', autocomplete: 'tel', inputmode: 'tel' } ), true );
		var adres = alan( 'qrms-ps-adres', T.adres, el( 'textarea', { class: 'qrms-ps-input', rows: '3', maxlength: '300', autocomplete: 'street-address' } ), true );
		var notA = alan( 'qrms-ps-snot', T.not, el( 'textarea', { class: 'qrms-ps-input', rows: '2', maxlength: '300' } ), false );

		var alanlar = { ad: ad, telefon: tel, adres: adres };
		[ ad, tel, adres ].forEach( function ( a ) {
			form.appendChild( a.kap );
		} );

		// Ödeme.
		var odemeHata = el( 'p', { class: 'qrms-ps-hata', id: 'qrms-ps-odeme-hata', 'aria-live': 'polite' } );
		var odemeIlk = null;
		if ( C.odemeler.length ) {
			var fs = el( 'fieldset', { class: 'qrms-ps-alan qrms-ps-fieldset', 'aria-describedby': 'qrms-ps-odeme-not qrms-ps-odeme-hata' }, [
				el( 'legend', { class: 'qrms-ps-etiket' }, [ T.odeme, el( 'span', { class: 'qrms-ps-zorunlu', text: ' (' + T.zorunlu + ')' } ) ] ),
				el( 'p', { class: 'qrms-ps-bilgi', id: 'qrms-ps-odeme-not', text: T.odemeNot } )
			] );
			C.odemeler.forEach( function ( o, i ) {
				var r = el( 'input', { type: 'radio', name: 'qrms_ps_odeme', value: o.k, checked: 1 === C.odemeler.length && 0 === i } );
				if ( ! odemeIlk ) {
					odemeIlk = r;
				}
				fs.appendChild( el( 'label', { class: 'qrms-ps-secim' }, [ r, el( 'span', { text: o.e } ) ] ) );
			} );
			fs.appendChild( odemeHata );
			form.appendChild( fs );
		}

		form.appendChild( notA.kap );

		// KVKK.
		var kvkk = el( 'input', { type: 'checkbox', id: 'qrms-ps-kvkk', 'aria-describedby': 'qrms-ps-kvkk-hata', 'aria-required': 'true' } );
		var kvkkHata = el( 'p', { class: 'qrms-ps-hata', id: 'qrms-ps-kvkk-hata', 'aria-live': 'polite' } );
		var kvkkKap = el( 'div', { class: 'qrms-ps-alan' }, [
			el( 'label', { class: 'qrms-ps-secim qrms-ps-kvkk', for: 'qrms-ps-kvkk' }, [ kvkk, el( 'span', { text: C.kvkk } ) ] ),
			C.kvkkUrl ? el( 'a', { class: 'qrms-ps-link', href: C.kvkkUrl, target: '_blank', rel: 'noopener', text: T.kvkkLink } ) : null,
			kvkkHata
		] );
		form.appendChild( kvkkKap );

		// Honeypot: görünmez, odaklanamaz, otomatik doldurulmaz.
		var tuzak = el( 'input', { type: 'text', name: 'web', tabindex: '-1', autocomplete: 'off', 'aria-hidden': 'true' } );
		form.appendChild( el( 'div', { class: 'qrms-ps-tuzak', 'aria-hidden': 'true' }, [ tuzak ] ) );

		var geri = el( 'button', { type: 'button', class: 'qrms-ps-btn qrms-ps-btn-ikinci', text: T.geri } );
		var gonder = el( 'button', { type: 'submit', class: 'qrms-ps-btn qrms-ps-btn-ana', text: T.gonder } );
		geri.addEventListener( 'click', function () {
			sepetCiz();
			baslik.focus();
		} );
		form.appendChild( genel );
		form.appendChild( el( 'div', { class: 'qrms-ps-eylem' }, [ geri, gonder ] ) );

		function temizle() {
			[ ad, tel, adres ].forEach( function ( a ) {
				a.hata.textContent = '';
				a.girdi.removeAttribute( 'aria-invalid' );
			} );
			odemeHata.textContent = '';
			kvkkHata.textContent = '';
			kvkk.removeAttribute( 'aria-invalid' );
			genel.textContent = '';
		}

		function hataGoster( hatalar ) {
			var ilk = null;
			Object.keys( hatalar ).forEach( function ( k ) {
				if ( alanlar[ k ] ) {
					alanlar[ k ].hata.textContent = hatalar[ k ];
					alanlar[ k ].girdi.setAttribute( 'aria-invalid', 'true' );
					ilk = ilk || alanlar[ k ].girdi;
				} else if ( 'odeme' === k ) {
					odemeHata.textContent = hatalar[ k ];
					ilk = ilk || odemeIlk;
				} else if ( 'kvkk' === k ) {
					kvkkHata.textContent = hatalar[ k ];
					kvkk.setAttribute( 'aria-invalid', 'true' );
					ilk = ilk || kvkk;
				}
			} );
			genel.textContent = T.hataAlan;
			if ( ilk ) {
				ilk.focus();
			}
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			temizle();

			var secili = form.querySelector( 'input[name="qrms_ps_odeme"]:checked' );
			var hatalar = {};
			var rakam = tel.girdi.value.replace( /\D+/g, '' );
			if ( ! ad.girdi.value.trim() ) {
				hatalar.ad = T.adGerek;
			}
			if ( rakam.length < 10 || rakam.length > 15 ) {
				hatalar.telefon = T.telGerek;
			}
			if ( ! adres.girdi.value.trim() ) {
				hatalar.adres = T.adresGerek;
			}
			if ( C.odemeler.length && ! secili ) {
				hatalar.odeme = T.odemeGerek;
			}
			if ( ! kvkk.checked ) {
				hatalar.kvkk = T.kvkkGerek;
			}
			if ( Object.keys( hatalar ).length ) {
				hataGoster( hatalar );
				return;
			}

			gonder.disabled = true;
			gonder.textContent = T.gonderiliyor;

			// Önbellekten gelen sayfada nonce tazelenene kadar bekle (taze-anahtar.js).
			( w.qmoTazeHazir || Promise.resolve() ).then( function () {
				return fetch( C.uc, {
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( {
					nonce: ( w.qmoTazeVeri && w.qmoTazeVeri.paket ) || C.nonce,
					sid: sid,
					web: tuzak.value,
					kalemler: sepet.map( function ( k ) {
						return { id: k.id, adet: k.adet, not: k.not || '', porsiyon: k.porsiyon || '', ekstralar: k.ekstralar || [] };
					} ),
					ad: ad.girdi.value,
					telefon: tel.girdi.value,
					adres: adres.girdi.value,
					odeme: secili ? secili.value : '',
					not: notA.girdi.value,
					kvkk: kvkk.checked ? 1 : 0
				} )
				} );
			} ).then( function ( r ) {
				return r.json().catch( function () {
					return {};
				} ).then( function ( j ) {
					return { ok: r.ok, j: j || {} };
				} );
			} ).then( function ( s ) {
				if ( s.ok && s.j.url && 0 === s.j.url.indexOf( 'https://wa.me/' ) ) {
					// Sepet temizlenmez: müşteri geri dönerse sepeti görür.
					w.location.href = s.j.url;
					return;
				}
				gonder.disabled = false;
				gonder.textContent = T.gonder;
				if ( 'form' === s.j.kod && s.j.alanlar ) {
					hataGoster( s.j.alanlar );
					return;
				}
				genel.textContent = s.j.mesaj || T.hataGenel;
				genel.setAttribute( 'tabindex', '-1' );
				genel.focus();
			} ).catch( function () {
				gonder.disabled = false;
				gonder.textContent = T.gonder;
				genel.textContent = T.hataGenel;
			} );
		} );

		icerik.appendChild( form );
	}

	cubukCiz();
}( window, document ) );
