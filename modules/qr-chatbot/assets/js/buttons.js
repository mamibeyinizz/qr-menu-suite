/**
 * QR Menu Official — garson / hesap buton davranışı.
 *
 * Action adları (garson_cagir, hesap_iste) eski eklentiyle aynıdır.
 * Sunucu uçları Firestore yazdığı için bu göçte yok; uç gelince
 * aynı POST gövdesi çalışır.
 */
( function () {
	'use strict';

	// chatbot.js ve sepet.js kendi kök elemanlarında aynı deseni kullanır;
	// bu dosyanın tek bir kökü yok (sayfada birden fazla [data-qmo-cagri]
	// çubuğu olabilir), bu yüzden bayrak <html> üzerinde tutulur. Script
	// birden fazla kez enjekte edilirse (enqueue katmanındaki tekilleştirme
	// atlanırsa) document click dinleyicisi iki kez bağlanıp tek tıkta iki
	// AJAX isteği gitmesin diye.
	if ( document.documentElement.dataset.qmoButtonsInit ) {
		return;
	}
	document.documentElement.dataset.qmoButtonsInit = '1';

	var istek = window.qmoChatShared.istek;
	var metin = window.qmoChatShared.metin;

	// Sunucu başarı yanıtında 'cooldown' göndermezse (ör. eski önbelleklenmiş
	// JS ile eşleşen bir yanıt) düşülecek yedek — ajax-waiter-bill.php'deki
	// qmo_cagri_bekleme filtresinin öntanımlı değeriyle aynıdır.
	var COOLDOWN_YEDEK_SN = 60;

	// Buton başına aktif cooldown zamanlayıcısı. Modül kapsamında (global
	// değil) tutulur; bir sonraki tıklamadan önceki zamanlayıcı temizlenir.
	var cooldownZamanlayicilari = new WeakMap();

	// Sabit, güvenilir SVG sabitleri (kullanıcı verisi içermez).
	var IKON_TIK = '<svg class="qmo-cagri-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
	var IKON_UNLEM = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 7v6M12 17h.01"/></svg>';
	var IKON_SPINNER = '<svg class="qmo-cagri-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9" /></svg>';
	// Hata mesajı okunabilsin diye başarıdan uzun kalır.
	var TOAST_SURE_MS = 2400;
	var TOAST_HATA_SURE_MS = 4200;

	/**
	 * Sabit SVG sabitinden DOM düğümü üretir (HTML ayrıştırması / innerHTML yok).
	 *
	 * @param {string} svg Sabit SVG metni.
	 * @return {Node}
	 */
	function svgDugumu( svg ) {
		// image/svg+xml ayrıştırması SVG ad alanı ister; sabitlerde xmlns yok.
		if ( -1 === svg.indexOf( 'xmlns=' ) ) {
			svg = svg.replace( '<svg ', '<svg xmlns="http://www.w3.org/2000/svg" ' );
		}
		var doc = new DOMParser().parseFromString( svg, 'image/svg+xml' );
		return document.importNode( doc.documentElement, true );
	}

	var toastKok = null;
	var toastZamanlayici = null;

	/**
	 * Butonun hemen üstünde 2.4 sn'lik bildirim kutusu gösterir. Eskiden alt
	 * çubukta kalıcı duran düz yazı yerine kullanılır; ekran okuyucu için
	 * yazı yine .qmo-cagri-durum içinde (görsel olarak gizli) güncellenir.
	 */
	function toastGoster( bar, mesaj, hataMi ) {
		if ( ! toastKok ) {
			toastKok = document.createElement( 'div' );
			toastKok.className = 'qmo-cagri-toast';
			toastKok.setAttribute( 'aria-hidden', 'true' );
			var kutu = document.createElement( 'div' );
			kutu.className = 'qmo-cagri-toast__kutu';
			var ikonEl = document.createElement( 'span' );
			ikonEl.className = 'qmo-cagri-toast__ikon';
			var metinEl = document.createElement( 'span' );
			metinEl.className = 'qmo-cagri-toast__metin';
			kutu.appendChild( ikonEl );
			kutu.appendChild( metinEl );
			toastKok.appendChild( kutu );
			document.body.appendChild( toastKok );
		}

		// Sabit alt çubuğun (veya satır içi çubuğun) tam üstüne hizala.
		var ref = bar.closest( '.hfb-footer__call-wrap' ) || bar;
		var r = ref.getBoundingClientRect();
		toastKok.style.bottom = Math.max( 0, window.innerHeight - r.top ) + 12 + 'px';

		toastKok.classList.toggle( 'is-hata', !! hataMi );
		var toastIkon = toastKok.querySelector( '.qmo-cagri-toast__ikon' );
		toastIkon.textContent = '';
		toastIkon.appendChild( svgDugumu( hataMi ? IKON_UNLEM : IKON_TIK ) );
		toastKok.querySelector( '.qmo-cagri-toast__metin' ).textContent = mesaj;

		// Animasyonu baştan başlat (art arda gösterimde de oynasın).
		toastKok.classList.remove( 'is-acik' );
		void toastKok.offsetWidth;
		toastKok.classList.add( 'is-acik' );

		clearTimeout( toastZamanlayici );
		toastZamanlayici = setTimeout( function () {
			toastKok.classList.remove( 'is-acik' );
		}, hataMi ? TOAST_HATA_SURE_MS : TOAST_SURE_MS );
	}

	function yaz( bar, metin, hataMi ) {
		var el = bar.querySelector( '.qmo-cagri-durum' );
		if ( el ) {
			el.hidden = false;
			el.textContent = metin;
			el.classList.toggle( 'is-hata', !! hataMi );
		}
		toastGoster( bar, metin, hataMi );
	}

	function tikTemizle( btn ) {
		var eski = btn.querySelectorAll( '.qmo-cagri-check, .qmo-cagri-spin' );
		for ( var i = 0; i < eski.length; i++ ) {
			eski[ i ].remove();
		}
	}

	/**
	 * Buton durumunu TEK merkezden uygular: metin, disabled, aria-busy,
	 * aria-label ve is-success/is-disabled sınıfları birlikte değişir —
	 * aralarında tutarsız bir ara hal oluşmaz.
	 *
	 * @param {HTMLButtonElement} btn
	 * @param {'idle'|'loading'|'success'} durum
	 * @param {string} [durumMetni] loading/success için görünen metin.
	 */
	function durumUygula( btn, durum, durumMetni ) {
		// '.qmo-cagri-etiket': shortcode-buttons.php'de ikon da bir <span>
		// olduğu için (qmo-cagri-ikon) isimsiz 'span' seçici ikonu ezip
		// state metnini yanlış yere yazıyordu. HFB footer (trait-frontend.php)
		// tek span'ine de aynı class eklendi; ikisi de bu seçiciyle çalışır.
		var span = btn.querySelector( '.qmo-cagri-etiket' );

		if ( 'idle' === durum ) {
			var zamanlayici = cooldownZamanlayicilari.get( btn );
			if ( zamanlayici ) {
				clearTimeout( zamanlayici );
				cooldownZamanlayicilari.delete( btn );
			}
			btn.disabled = false;
			btn.removeAttribute( 'aria-busy' );
			btn.removeAttribute( 'aria-label' );
			btn.classList.remove( 'is-success', 'is-disabled', 'is-loading' );
			btn.style.removeProperty( '--qmo-cd' );
			tikTemizle( btn );
			if ( span && btn.dataset.qmoIdleLabel ) {
				span.textContent = btn.dataset.qmoIdleLabel;
			}
			return;
		}

		// İlk geçişte idle etiketi sakla (sunucudan gelen/çeviri edilmiş metin) —
		// cooldown sonunda veya hatada buna geri dönülür.
		if ( span && ! btn.dataset.qmoIdleLabel ) {
			btn.dataset.qmoIdleLabel = span.textContent;
		}

		if ( 'loading' === durum ) {
			btn.disabled = true;
			btn.setAttribute( 'aria-busy', 'true' );
			btn.classList.add( 'is-disabled', 'is-loading' );
			btn.classList.remove( 'is-success' );
			tikTemizle( btn );
			btn.insertAdjacentHTML( 'afterbegin', IKON_SPINNER );
		} else if ( 'success' === durum ) {
			btn.disabled = true;
			btn.removeAttribute( 'aria-busy' );
			btn.classList.remove( 'is-disabled', 'is-loading' );
			btn.classList.add( 'is-success' );
			tikTemizle( btn );
			if ( navigator.vibrate ) {
				navigator.vibrate( 25 );
			}
			// İkonun yerine çizilerek beliren tik; etiketteki "✓" karakteri
			// çift tik olmasın diye kırpılır.
			durumMetni = String( durumMetni ).replace( /^\s*✓\s*/, '' );
			btn.insertAdjacentHTML( 'afterbegin', IKON_TIK );
		}

		if ( span ) {
			span.textContent = durumMetni;
		}
		btn.setAttribute( 'aria-label', durumMetni );
	}

	/**
	 * Başarı sonrası butonu kilitli tutar (tekrar gönderim engeli) ve süre
	 * dolunca idle'a döner. Süre, mümkünse sunucunun bildirdiği gerçek hız
	 * sınırı penceresidir (bkz. ajax-waiter-bill.php 'cooldown').
	 *
	 * @param {HTMLButtonElement} btn
	 * @param {*} saniye
	 */
	function cooldownBaslat( btn, saniye ) {
		var sn = parseInt( saniye, 10 );
		if ( ! sn || sn < 1 ) {
			sn = COOLDOWN_YEDEK_SN;
		}

		var mevcut = cooldownZamanlayicilari.get( btn );
		if ( mevcut ) {
			clearTimeout( mevcut );
		}

		// Butonun altındaki ince çubuk bu süre boyunca boşalır: kullanıcı
		// butonun neden kilitli olduğunu ve ne zaman açılacağını görür.
		btn.style.setProperty( '--qmo-cd', sn + 's' );

		cooldownZamanlayicilari.set( btn, setTimeout( function () {
			cooldownZamanlayicilari.delete( btn );
			durumUygula( btn, 'idle' );
		}, sn * 1000 ) );
	}

	// ── Hesap sonrası puanlama paneli ─────────────────────────────────────
	// Yapılandırma (qmoData.hesapPuan) yalnızca Yorum & Feedback modülü açık ve
	// ayar etkinken gelir; yoksa hiçbir şey yapılmaz. Panel JS/CSS'i ancak
	// hesap isteği başarılı olunca yüklenir. Her hata yutulur: hesap isteği
	// akışı (buton durumu, bildirim) bu bloktan etkilenmez.
	var puanBekliyor = false;

	function varlikYukle( cfg ) {
		return new Promise( function ( coz, red ) {
			if ( window.qrmBillPanel ) {
				coz();
				return;
			}
			var v = cfg.ver ? '?ver=' + encodeURIComponent( cfg.ver ) : '';
			var vCss = cfg.cssVer ? '?ver=' + encodeURIComponent( cfg.cssVer ) : v;
			if ( cfg.css ) {
				var link = document.createElement( 'link' );
				link.rel = 'stylesheet';
				link.href = cfg.css + vCss;
				document.head.appendChild( link );
			}
			var js = document.createElement( 'script' );
			js.src = cfg.js + v;
			js.async = true;
			js.onload = function () { coz(); };
			js.onerror = function () { red( new Error( 'bill-panel.js yüklenemedi' ) ); };
			document.head.appendChild( js );
		} );
	}

	function puanPaneliniPlanla() {
		var cfg = ( typeof qmoData !== 'undefined' ) ? qmoData.hesapPuan : null;
		if ( ! cfg || ! cfg.js || puanBekliyor ) {
			return;
		}

		var anahtar = 'qrmHesapPuan:' + ( cfg.masa || '' );
		try {
			if ( window.sessionStorage.getItem( anahtar ) ) {
				return;
			}
		} catch ( err ) {
			// sessionStorage kapalıysa (gizli mod) yine de bir kez denenir.
		}

		puanBekliyor = true;
		var bekle = new Promise( function ( coz ) {
			setTimeout( coz, parseInt( cfg.gecikme, 10 ) || 1500 );
		} );

		Promise.all( [ varlikYukle( cfg ), bekle ] ).then( function () {
			return window.qrmBillPanel.ac( cfg, istek );
		} ).then( function ( acildi ) {
			if ( acildi ) {
				try {
					window.sessionStorage.setItem( anahtar, '1' );
				} catch ( err ) {
					// yok say
				}
			}
		} ).catch( function () {
			// Yükleme hatası ağ sekmesinde görünür; panel hataları bill-panel.js'te
			// konsola uyarı olarak yazılır (bu dosyada konsol çıktısı yazılmaz).
		} ).then( function () {
			puanBekliyor = false;
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-qmo-cagri]' );
		// disabled kontrolü: yerel <button disabled> zaten click üretmez ama
		// hızlı ardışık tıklamalarda (double-click) durum güncellemesi ile
		// olay sırası arasında yarış olmasın diye açıkça de kontrol edilir.
		if ( ! btn || btn.disabled ) {
			return;
		}

		var bar = btn.closest( '.qmo-cagri-bar' );
		var tip = btn.getAttribute( 'data-qmo-cagri' );
		var action = ( 'hesap' === tip ) ? 'hesap_iste' : 'garson_cagir';

		durumUygula( btn, 'loading', 'hesap' === tip
			? metin( 'hesapIsteniyor', 'İsteniyor...' )
			: metin( 'garsonCagriliyor', 'Çağrılıyor...' ) );

		istek( { action: action } ).then( function ( yanit ) {
			if ( yanit && yanit.success ) {
				durumUygula( btn, 'success', 'hesap' === tip
					? metin( 'hesapIstendiBtn', '✓ İstendi' )
					: metin( 'garsonCagrildiBtn', '✓ Çağrıldı' ) );
				yaz( bar, 'hesap' === tip
					? metin( 'hesapIletildi', 'Hesap talebiniz iletildi.' )
					: metin( 'garsonIletildi', 'Garson çağrınız iletildi.' ), false );
				cooldownBaslat( btn, yanit.data && yanit.data.cooldown );
				if ( 'hesap' === tip ) {
					try {
						puanPaneliniPlanla();
					} catch ( err ) {
						// Puanlama paneli ikincil bir özelliktir; hesap akışını bozmaz.
					}
				}
				return;
			}
			var mesaj = metin( 'istekIletilemedi', 'İstek iletilemedi, lütfen tekrar deneyin.' );
			if ( yanit && yanit.data ) {
				if ( typeof yanit.data === 'string' ) {
					mesaj = yanit.data;
				} else if ( yanit.data.mesaj ) {
					mesaj = yanit.data.mesaj;
				} else if ( yanit.data.msg ) {
					mesaj = yanit.data.msg;
				}
			}
			durumUygula( btn, 'idle' );
			yaz( bar, mesaj, true );
		} ).catch( function () {
			durumUygula( btn, 'idle' );
			yaz( bar, metin( 'baglantiHatasi', 'Bağlantı hatası oluştu.' ), true );
		} );
	} );
}() );
