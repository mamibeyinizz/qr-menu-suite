/**
 * Genel Bakış → Hızlı Ayarlar.
 *
 * Her anahtar tek tıkla AJAX ile kaydedilir; panel değer saklamaz, sunucu modülün
 * kendi seçeneğini yazar. Hata olursa anahtar eski haline döner.
 */
( function () {
	'use strict';

	var cfg = window.qrmsHizli;
	var kok = document.getElementById( 'qhz-panel' );

	if ( ! cfg || ! kok ) {
		return;
	}

	var bildirim = document.getElementById( 'qhz-bildirim' );
	var onay = document.getElementById( 'qhz-onay' );
	var bos = document.getElementById( 'qhz-bos' );
	var ara = document.getElementById( 'qhz-ara' );
	var zamanlayici = 0;
	var ANAHTAR = 'qrmsHizliGruplar';
	var sessiz = false;

	/* Grup açık/kapalı durumu (varsayılan: kapalı) tarayıcıda saklanır. */
	function oku() {
		try {
			return JSON.parse( window.localStorage.getItem( ANAHTAR ) ) || {};
		} catch ( e ) {
			return {};
		}
	}

	function yaz( durum ) {
		try {
			window.localStorage.setItem( ANAHTAR, JSON.stringify( durum ) );
		} catch ( e ) {
			// Depolama kapalı: durum yalnız bu oturumda kalır.
		}
	}

	function gruplar() {
		return kok.querySelectorAll( '[data-qhz-grup]' );
	}

	// Program tarafından açılıp kapanmalar (arama, çapa) kullanıcı tercihi sayılmaz.
	function programatik( g, ac ) {
		sessiz = true;
		g.open = ac;
		window.setTimeout( function () {
			sessiz = false;
		}, 60 );
	}

	function saklaniyiUygula() {
		var d = oku();
		Array.prototype.forEach.call( gruplar(), function ( g ) {
			programatik( g, true === d[ g.getAttribute( 'data-qhz-grup' ) ] );
		} );
	}

	Array.prototype.forEach.call( gruplar(), function ( g ) {
		g.addEventListener( 'toggle', function () {
			if ( sessiz || ( ara && ara.value.trim() ) ) {
				return;
			}
			var d = oku();
			d[ g.getAttribute( 'data-qhz-grup' ) ] = g.open;
			yaz( d );
		} );
	} );

	saklaniyiUygula();

	function duyur( metin, hata ) {
		if ( ! bildirim ) {
			return;
		}
		window.clearTimeout( zamanlayici );
		bildirim.classList.toggle( 'is-hata', !! hata );
		// Aynı metin üst üste gelirse ekran okuyucu yeniden okusun.
		bildirim.textContent = '';
		window.requestAnimationFrame( function () {
			bildirim.textContent = metin;
		} );
		if ( ! hata ) {
			zamanlayici = window.setTimeout( function () {
				bildirim.textContent = '';
			}, 4000 );
		}
	}

	function satirDurum( sw, acik ) {
		var satir = sw.closest( '[data-qhz-satir]' );
		var durum = satir ? satir.querySelector( '[data-qhz-durum]' ) : null;

		sw.classList.toggle( 'on', acik );
		sw.setAttribute( 'aria-checked', acik ? 'true' : 'false' );

		if ( satir ) {
			satir.classList.toggle( 'is-acik', acik );
			satir.classList.toggle( 'is-kapali', ! acik );
		}
		if ( durum ) {
			durum.textContent = acik ? cfg.acik : cfg.kapali;
		}
	}

	function sayilariGuncelle() {
		var gruplar = kok.querySelectorAll( '[data-qhz-grup]' );

		Array.prototype.forEach.call( gruplar, function ( g ) {
			var tum = g.querySelectorAll( '[data-qhz-sw]:not([disabled])' );
			var acik = g.querySelectorAll( '[data-qhz-sw].on:not([disabled])' );
			var yer = g.querySelector( '[data-qhz-sayi]' );

			if ( yer ) {
				yer.textContent = cfg.acikSay.replace( '%1$d', acik.length ).replace( '%2$d', tum.length - acik.length );
			}
		} );
	}

	function onayIste( metin ) {
		return new Promise( function ( coz ) {
			if ( ! onay || typeof onay.showModal !== 'function' ) {
				coz( window.confirm( metin ) );
				return;
			}

			var yer = document.getElementById( 'qhz-onay-metin' );
			if ( yer ) {
				yer.textContent = metin;
			}

			function kapandi() {
				onay.removeEventListener( 'close', kapandi );
				coz( onay.returnValue === 'onay' );
			}

			onay.returnValue = 'vazgec';
			onay.addEventListener( 'close', kapandi );
			onay.showModal();

			// Güvenli varsayılan: odak "Vazgeç"te.
			var vazgec = onay.querySelector( 'button[value="vazgec"]' );
			if ( vazgec ) {
				vazgec.focus();
			}
		} );
	}

	function kaydet( sw, sonraki, onayli ) {
		var onceki = ! sonraki;
		var etiketEl = document.getElementById( 'qhz-e-' + sw.getAttribute( 'data-anahtar' ) );
		var etiket = etiketEl ? etiketEl.textContent : '';
		var govde = new FormData();
		var iptal = typeof AbortController === 'function' ? new AbortController() : null;
		var sure = window.setTimeout( function () {
			if ( iptal ) {
				iptal.abort();
			}
		}, 15000 );

		govde.append( 'action', cfg.action );
		govde.append( 'nonce', cfg.nonce );
		govde.append( 'anahtar', sw.getAttribute( 'data-anahtar' ) );
		govde.append( 'deger', sonraki ? '1' : '0' );
		if ( onayli ) {
			govde.append( 'onay', '1' );
		}

		// Anında geri bildirim; hata olursa geri alınır. `disabled` KULLANILMAZ:
		// devre dışı düğme odağı kaybeder, klavye kullanıcısı sayfanın başına düşerdi.
		sw.classList.add( 'is-bekliyor' );
		sw.setAttribute( 'aria-busy', 'true' );
		satirDurum( sw, sonraki );

		function geriAl( mesaj ) {
			satirDurum( sw, onceki );
			sayilariGuncelle();
			duyur( ( etiket ? etiket + ': ' : '' ) + mesaj, true );
		}

		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: govde,
			signal: iptal ? iptal.signal : undefined
		} )
			.then( function ( r ) {
				return r.json().catch( function () {
					return null;
				} );
			} )
			.then( function ( j ) {
				if ( j && j.success && j.data ) {
					satirDurum( sw, !! j.data.acik );
					sayilariGuncelle();
					duyur( j.data.mesaj );
					return;
				}
				geriAl( j && j.data && j.data.mesaj ? j.data.mesaj : cfg.hata );
			} )
			.catch( function () {
				geriAl( cfg.ag );
			} )
			.then( function () {
				window.clearTimeout( sure );
				sw.classList.remove( 'is-bekliyor' );
				sw.removeAttribute( 'aria-busy' );
			} );
	}

	kok.addEventListener( 'click', function ( e ) {
		var sw = e.target.closest ? e.target.closest( '[data-qhz-sw]' ) : null;

		if ( ! sw || sw.disabled || sw.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}

		var sonraki = sw.getAttribute( 'aria-checked' ) !== 'true';
		var yon = sw.getAttribute( 'data-riskli' );
		var riskli = ( yon === 'kapat' && ! sonraki ) || ( yon === 'ac' && sonraki );

		if ( ! riskli ) {
			kaydet( sw, sonraki, false );
			return;
		}

		onayIste( sw.getAttribute( 'data-onay' ) ).then( function ( evet ) {
			if ( evet ) {
				kaydet( sw, sonraki, true );
			} else {
				sw.focus();
			}
		} );
	} );

	/* ---------------------------- Arama ---------------------------- */

	function norm( s ) {
		return String( s || '' )
			.normalize( 'NFD' )
			.replace( /[̀-ͯ]/g, '' )
			.toLocaleLowerCase( 'tr' )
			.replace( /ı/g, 'i' );
	}

	function filtrele() {
		var q = norm( ara ? ara.value : '' ).trim();
		var parcalar = q ? q.split( /\s+/ ) : [];
		var toplam = 0;

		Array.prototype.forEach.call( kok.querySelectorAll( '[data-qhz-grup]' ), function ( g ) {
			var gorunen = 0;

			Array.prototype.forEach.call( g.querySelectorAll( '[data-qhz-satir]' ), function ( s ) {
				var hedef = norm( s.getAttribute( 'data-qhz-ara' ) );
				var uyar = parcalar.every( function ( p ) {
					return hedef.indexOf( p ) !== -1;
				} );

				s.hidden = ! uyar;
				gorunen += uyar ? 1 : 0;
			} );

			g.hidden = gorunen === 0;
			if ( q && gorunen > 0 ) {
				programatik( g, true );
			}
			toplam += gorunen;
		} );

		if ( ! q ) {
			saklaniyiUygula();
		}

		if ( bos ) {
			bos.hidden = ! ( q && toplam === 0 );
			bos.textContent = bos.hidden ? '' : cfg.yok;
		}
		if ( q ) {
			duyur( toplam > 0 ? cfg.sonuc.replace( '%d', toplam ) : cfg.yok, false );
		}
	}

	if ( ara ) {
		ara.addEventListener( 'input', filtrele );
	}

	/* ------------- Üst arama / adres çubuğu: #qhz-<anahtar> ------------- */

	function hashaGit() {
		var h = window.location.hash;

		if ( ! h || h.indexOf( '#qhz-' ) !== 0 ) {
			return;
		}

		var satir = document.getElementById( h.slice( 1 ) );
		if ( ! satir || ! kok.contains( satir ) ) {
			return;
		}

		var g = satir.closest( 'details' );
		if ( g ) {
			programatik( g, true );
		}
		satir.scrollIntoView( { block: 'center' } );

		var sw = satir.querySelector( '[data-qhz-sw]' );
		if ( sw ) {
			sw.focus( { preventScroll: true } );
		}
	}

	window.addEventListener( 'hashchange', hashaGit );
	hashaGit();
}() );
