/**
 * Hesap sonrası puanlama paneli.
 *
 * buttons.js (qr-chatbot) yalnızca hesap isteği başarılı olunca bu dosyayı
 * yükler. Panel, sunucudan mevcut puanlama formunun HTML'ini alır ve alt
 * panel / modal içinde gösterir. Her hata yutulur (konsola uyarı yazılır);
 * hesap isteği akışı hiçbir koşulda etkilenmez.
 */
( function ( w, d ) {
	'use strict';

	if ( w.qrmBillPanel ) {
		return;
	}

	var kok = null;
	var oncekiOdak = null;

	function uyar( e ) {
		if ( w.console && w.console.warn ) {
			w.console.warn( '[qrm-bill-panel]', e );
		}
	}

	function tus( e ) {
		if ( 'Escape' === e.key ) {
			kapat();
		}
	}

	/**
	 * Sabit alt çağrı çubuğu varsa panelin onun üstünde durması için
	 * yüksekliğini CSS değişkenine yazar (panelin alt kısmı çubuğun altında kalmasın).
	 */
	function altOlc() {
		if ( ! kok ) {
			return;
		}
		var px = 0;
		var bar = d.querySelector( '.qmo-cagri-bar' );
		var el = bar && ( bar.closest( '.hfb-footer__call-wrap' ) || bar );
		if ( el ) {
			var r = el.getBoundingClientRect();
			// Yalnızca ekranın altına yapışık çubuk sayılır (sayfa içi satır içi çubuk değil).
			if ( r.height > 0 && r.bottom >= w.innerHeight - 2 && r.top < w.innerHeight ) {
				px = Math.round( w.innerHeight - r.top );
			}
		}
		kok.style.setProperty( '--qrm-bp-alt', px + 'px' );
	}

	function kapat() {
		if ( ! kok ) {
			return;
		}
		w.removeEventListener( 'resize', altOlc );
		kok.remove();
		kok = null;
		d.documentElement.classList.remove( 'qrm-bp-kilit' );
		d.removeEventListener( 'keydown', tus );
		if ( oncekiOdak && oncekiOdak.focus ) {
			oncekiOdak.focus();
		}
	}

	/**
	 * @param {Object}   cfg   qmoData.hesapPuan
	 * @param {Function} istek qmoChatShared.istek (nonce + taze anahtar bekleme dahil)
	 * @return {Promise<boolean>} Panel açıldıysa true.
	 */
	function ac( cfg, istek ) {
		if ( kok ) {
			return Promise.resolve( false );
		}

		return istek( { action: cfg.action } ).then( function ( yanit ) {
			if ( ! yanit || ! yanit.success || ! yanit.data || ! yanit.data.html ) {
				var kod = yanit && yanit.data && yanit.data.kod;
				// 'verildi' ve 'kapali' beklenen durumlar; sessiz geç.
				if ( 'verildi' !== kod && 'kapali' !== kod ) {
					uyar( 'Puanlama formu alınamadı' + ( kod ? ' (' + kod + ')' : '' ) );
				}
				return false;
			}

			// <script> etiketleri şablonda çalışmaz; metinleri ayırıp panel
			// yerleştirildikten sonra tek tek çalıştırılır.
			var sablon = d.createElement( 'template' );
			sablon.innerHTML = yanit.data.html;
			var betikler = [];
			sablon.content.querySelectorAll( 'script' ).forEach( function ( s ) {
				betikler.push( s.textContent );
				s.remove();
			} );

			var yeni = d.createElement( 'div' );
			yeni.className = 'qrm-bp';

			var kutu = d.createElement( 'div' );
			kutu.className = 'qrm-bp__kutu';
			kutu.setAttribute( 'role', 'dialog' );
			kutu.setAttribute( 'aria-modal', 'true' );
			kutu.setAttribute( 'aria-label', cfg.baslik || '' );
			kutu.tabIndex = -1;

			var x = d.createElement( 'button' );
			x.type = 'button';
			x.className = 'qrm-bp__kapat';
			x.setAttribute( 'aria-label', cfg.kapat || '' );
			x.textContent = '×';
			x.addEventListener( 'click', kapat );

			var icerik = d.createElement( 'div' );
			icerik.className = 'qrm-bp__icerik';
			icerik.appendChild( sablon.content );

			kutu.appendChild( x );
			kutu.appendChild( icerik );
			yeni.appendChild( kutu );
			// Dışarı (karartma alanı) tıklayınca kapan.
			yeni.addEventListener( 'click', function ( e ) {
				if ( e.target === yeni ) {
					kapat();
				}
			} );

			oncekiOdak = d.activeElement;
			// Sayfada aynı formdan varsa (ör. altta "Bizi Değerlendirin") kimlikler
			// çakışır; panel DOM'un başına konur ki getElementById panelin formunu bulsun.
			d.body.insertBefore( yeni, d.body.firstChild );
			kok = yeni;
			altOlc();
			w.addEventListener( 'resize', altOlc );
			d.documentElement.classList.add( 'qrm-bp-kilit' );
			d.addEventListener( 'keydown', tus );

			try {
				betikler.forEach( function ( metin ) {
					var el = d.createElement( 'script' );
					el.text = metin;
					icerik.appendChild( el );
				} );
			} catch ( e ) {
				uyar( e );
				kapat();
				return false;
			}

			kutu.focus();
			return true;
		} ).catch( function ( e ) {
			uyar( e );
			kapat();
			return false;
		} );
	}

	w.qrmBillPanel = { ac: ac, kapat: kapat };
}( window, document ) );
