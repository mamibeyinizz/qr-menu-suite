/**
 * QR Menu Official — Chatbot davranışı.
 *
 * Güvenlik notları:
 *  - Her istek qmoData.nonce ile imzalanır.
 *  - Masa numarası istemciden GÖNDERİLMEZ; sunucu oturum cookie'sinden okur.
 *  - Asistan yanıtı DOM'a HTML olarak değil, kaçırılmış metin olarak yazılır.
 */
( function () {
	'use strict';

	var kok = document.querySelector( '.gemini-shortcode-container' );
	if ( ! kok || kok.dataset.qmoInit ) {
		return;
	}
	kok.dataset.qmoInit = '1';

	var overlay = kok.querySelector( '.gemini-chat-overlay' );
	var acButon = kok.querySelector( '.gemini-chat-toggle-btn' );
	if ( ! overlay || ! acButon ) {
		return;
	}

	document.body.appendChild( overlay );

	var log      = overlay.querySelector( '.gemini-chat-log' );
	var input    = overlay.querySelector( '.gemini-chat-input' );
	var gonder   = overlay.querySelector( '.gemini-chat-send' );
	var kapatEl  = overlay.querySelector( '.gemini-chat-close' );
	var welcome  = overlay.querySelector( '.gemini-welcome-screen' );
	var basla    = overlay.querySelector( '.gemini-welcome-start' );
	var teaser   = kok.querySelector( '.gemini-teaser' );
	var teaserX  = kok.querySelector( '.gemini-teaser-kapat' );
	var rozet    = kok.querySelector( '.gemini-unread-badge' );
	var hazirlar = overlay.querySelectorAll( '.gemini-quick-reply' );
	var hazirKutu = overlay.querySelector( '.gemini-quick-replies' );
	var inputBar = overlay.querySelector( '.gemini-chat-input-area' );
	var baslangic = overlay.querySelector( '.gemini-baslangic' );
	var dilBtn   = overlay.querySelector( '.gemini-dil-btn' );
	var dilPanel = overlay.querySelector( '.gemini-dil-panel' );
	var YENIDEN_AC_ANAHTAR = 'qmo_cb_yeniden_ac';
	var artiBtn   = overlay.querySelector( '.gemini-composer-plus' );
	var cagriMenu = overlay.querySelector( '.gemini-cagri-menu' );
	var cagriOgeleri = cagriMenu ? cagriMenu.querySelectorAll( '.gemini-cagri-oge' ) : [];
	var CAGRI_ANAHTAR = 'qmo_cb_cagri_';
	var CAGRI_YEDEK_SN = { garson: 60, hesap: 180 };
	var cagriZamanlayici = {};

	var gecmis = [];
	var ekranKaydi = [];
	var gonderKilitli = false;
	var OTURUM_ANAHTAR = ( typeof qmoData !== 'undefined' && qmoData.oturumAnahtari ) ? String( qmoData.oturumAnahtari ) : '';
	var GECMIS_STORAGE_KEY = OTURUM_ANAHTAR ? ( 'qmo_cb_gecmis_' + OTURUM_ANAHTAR ) : '';
	var rozetAcik = '1' === kok.dataset.badge;
	var kapaliMi  = '1' === kok.dataset.closed;
	var kapaliMsg = kok.dataset.closedMsg || 'Şu an kapalıyız, yakında görüşmek üzere.';
	var teaserAcik = '1' === kok.dataset.teaser;
	var teaserGecikme = Math.max( 1, parseInt( kok.dataset.teaserDelay || '4', 10 ) ) * 1000;
	var kayitliY = 0;
	var GARSON_COOLDOWN_MS = 90000;
	var GARSON_STORAGE_KEY = 'qmo_cb_garson_cagri';

	function garsonCooldownAktifMi() {
		try {
			var ts = parseInt( sessionStorage.getItem( GARSON_STORAGE_KEY ), 10 );
			return ts > 0 && ( Date.now() - ts ) < GARSON_COOLDOWN_MS;
		} catch ( e ) {
			return false;
		}
	}

	function garsonCooldownKaydet() {
		try {
			sessionStorage.setItem( GARSON_STORAGE_KEY, String( Date.now() ) );
		} catch ( e ) {}
	}

	function metinParcala( el, metin ) {
		var parcalar = String( metin ).split( '\n' );
		parcalar.forEach( function ( p, i ) {
			if ( i > 0 ) {
				el.appendChild( document.createElement( 'br' ) );
			}
			el.appendChild( document.createTextNode( p ) );
		} );
	}

	function teaserAnahtar() {
		return 'qmo_cb_teaser_kapat';
	}

	function rozetGoster() {
		if ( rozet && rozetAcik ) {
			rozet.hidden = false;
		}
	}

	function rozetGizle() {
		if ( rozet ) {
			rozet.hidden = true;
		}
	}

	function teaserGizle() {
		if ( teaser ) {
			teaser.hidden = true;
		}
	}

	/* Dokunmatik cihazda otomatik odak klavyeyi açıp içeriği örter; yalnızca fare/klavye cihazlarında odaklan. */
	function odakVer() {
		if ( ! input ) {
			return;
		}
		var dokunmatik = window.matchMedia && window.matchMedia( '(pointer: coarse)' ).matches;
		if ( ! dokunmatik ) {
			input.focus();
		}
	}

	function fadeGuncelle() {
		if ( ! hazirKutu ) {
			return;
		}
		var tasma = hazirKutu.scrollWidth > hazirKutu.clientWidth + 2;
		var sonda = hazirKutu.scrollLeft + hazirKutu.clientWidth >= hazirKutu.scrollWidth - 4;
		hazirKutu.classList.toggle( 'gm-fade-sag', tasma && ! sonda );
	}

	/* İlk mesajdan sonra başlangıç kartları kalkar, hazır soru butonları gelir. */
	function baslangicKapat() {
		if ( baslangic ) {
			if ( baslangic.parentNode ) {
				baslangic.parentNode.removeChild( baslangic );
			}
			baslangic = null;
		}
		if ( hazirKutu && ( ! welcome || welcome.hidden ) ) {
			hazirKutu.hidden = false;
			window.requestAnimationFrame( fadeGuncelle );
		}
	}

	function sohbetHazir() {
		if ( welcome ) {
			welcome.hidden = true;
		}
		if ( log ) {
			log.hidden = false;
		}
		if ( hazirKutu ) {
			// Başlangıç kartları görünürken alttaki hazır soru butonları gizli kalır.
			hazirKutu.hidden = !! ( baslangic && baslangic.isConnected );
		}
		if ( inputBar ) {
			inputBar.hidden = false;
		}
		window.requestAnimationFrame( fadeGuncelle );
	}

	var istek = window.qmoChatShared.istek;
	var metin = window.qmoChatShared.metin;

	/* ------------------------------------------------------------------ */

	function kilitle() {
		if ( document.documentElement.classList.contains( 'gm-scroll-kilit' ) ) {
			return;
		}
		kayitliY = window.scrollY;
		document.documentElement.classList.add( 'gm-scroll-kilit' );
		document.body.classList.add( 'gm-scroll-kilit' );
		if ( overlay.classList.contains( 'gm-width-full' ) ) {
			document.documentElement.classList.add( 'gm-scroll-kilit-tam' );
			document.body.classList.add( 'gm-scroll-kilit-tam' );
		}
		document.body.style.top = '-' + kayitliY + 'px';
	}

	function ac() {
		kilitle();
		if ( kapaliMi ) {
			teaserGizle();
			if ( log ) {
				var varMi = overlay.querySelector( '.gemini-msg-sys' );
				if ( ! varMi ) {
					balon( kapaliMsg, 'bot' );
				}
			}
			overlay.classList.add( 'gemini-acik' );
			kok.classList.add( 'gm-open' );
			rozetGizle();
			if ( inputBar ) {
				inputBar.hidden = true;
			}
			if ( hazirKutu ) {
				hazirKutu.hidden = true;
			}
			if ( welcome ) {
				welcome.hidden = true;
			}
			if ( log ) {
				log.hidden = false;
				log.scrollTop = log.scrollHeight;
			}
			return;
		}

		overlay.classList.add( 'gemini-acik' );
		kok.classList.add( 'gm-open' );
		teaserGizle();
		rozetGizle();
		if ( welcome && ! welcome.hidden ) {
			if ( log ) {
				log.hidden = true;
			}
			if ( hazirKutu ) {
				hazirKutu.hidden = true;
			}
			if ( inputBar ) {
				inputBar.hidden = true;
			}
		} else {
			sohbetHazir();
			if ( log ) {
				log.scrollTop = log.scrollHeight;
			}
			odakVer();
		}
	}

	function dilPaneliKapat() {
		if ( dilPanel && ! dilPanel.hidden ) {
			dilPanel.hidden = true;
			if ( dilBtn ) {
				dilBtn.setAttribute( 'aria-expanded', 'false' );
			}
		}
	}

	/* ---- Yazma alanındaki "+" menüsü: garson çağır / hesap iste ----
	   Aynı sunucu uçları (garson_cagir, hesap_iste); bekleme süresini sunucu
	   yanıtındaki 'cooldown' belirler (garson 60 sn, hesap 180 sn). */

	function cagriMenuKapat() {
		if ( cagriMenu && ! cagriMenu.hidden ) {
			cagriMenu.hidden = true;
			if ( artiBtn ) {
				artiBtn.setAttribute( 'aria-expanded', 'false' );
				artiBtn.classList.remove( 'is-acik' );
			}
		}
	}

	function cagriKalanMs( tip ) {
		try {
			var ham = sessionStorage.getItem( CAGRI_ANAHTAR + tip );
			if ( ! ham ) {
				return 0;
			}
			var v = JSON.parse( ham );
			return Math.max( 0, ( v.ts + v.sn * 1000 ) - Date.now() );
		} catch ( e ) {
			return 0;
		}
	}

	function cagriBeklemeKaydet( tip, sn ) {
		try {
			sessionStorage.setItem( CAGRI_ANAHTAR + tip, JSON.stringify( { ts: Date.now(), sn: sn } ) );
		} catch ( e ) {}
	}

	function cagriOgeDurum( oge ) {
		var tip = oge.getAttribute( 'data-cagri' );
		var etiket = oge.querySelector( '.gemini-cagri-etiket' );
		var kalan = cagriKalanMs( tip );
		clearTimeout( cagriZamanlayici[ tip ] );
		if ( kalan > 0 ) {
			oge.disabled = true;
			oge.classList.add( 'is-tamam' );
			etiket.textContent = oge.getAttribute( 'data-tamam' );
			cagriZamanlayici[ tip ] = window.setTimeout( function () {
				cagriOgeDurum( oge );
			}, kalan + 50 );
		} else {
			oge.disabled = false;
			oge.classList.remove( 'is-tamam', 'is-yukleniyor' );
			etiket.textContent = oge.getAttribute( 'data-etiket' );
		}
	}

	function cagriHataMesaji( yanit ) {
		var hata = ( yanit && yanit.data ) ? yanit.data : null;
		if ( hata && 'string' !== typeof hata ) {
			hata = hata.msg || hata.mesaj || null;
		}
		return hata || metin( 'istekIletilemedi', 'İstek iletilemedi, lütfen tekrar deneyin.' );
	}

	function cagriOgeTikla( oge ) {
		if ( oge.disabled ) {
			return;
		}
		var tip = oge.getAttribute( 'data-cagri' );
		var etiket = oge.querySelector( '.gemini-cagri-etiket' );
		oge.disabled = true;
		oge.classList.add( 'is-yukleniyor' );
		etiket.textContent = oge.getAttribute( 'data-yukleniyor' );
		cagriMenuKapat();

		istek( { action: oge.getAttribute( 'data-action' ) } ).then( function ( yanit ) {
			if ( yanit && yanit.success ) {
				var sn = ( yanit.data && parseInt( yanit.data.cooldown, 10 ) ) || CAGRI_YEDEK_SN[ tip ];
				cagriBeklemeKaydet( tip, sn );
				if ( 'garson' === tip ) {
					garsonCooldownKaydet();
				}
				balon( oge.getAttribute( 'data-ok' ), 'bot' );
				cagriOgeDurum( oge );
				return;
			}
			// 429: sunucu "hâlâ işleniyor" diyor — butonu bekleme durumunda tut.
			if ( yanit && yanit.data && yanit.data.msg && cagriKalanMs( tip ) === 0 && /bekleyin|wait/i.test( String( yanit.data.msg ) ) ) {
				cagriBeklemeKaydet( tip, CAGRI_YEDEK_SN[ tip ] );
			}
			balon( cagriHataMesaji( yanit ), 'bot', true );
			cagriOgeDurum( oge );
		} ).catch( function () {
			balon( metin( 'baglantiHatasi', 'Bağlantı hatası oluştu.' ), 'bot', true );
			cagriOgeDurum( oge );
		} );
	}

	function kapat() {
		dilPaneliKapat();
		cagriMenuKapat();
		overlay.classList.remove( 'gemini-acik' );
		kok.classList.remove( 'gm-open' );
		document.documentElement.classList.remove( 'gm-scroll-kilit', 'gm-scroll-kilit-tam' );
		document.body.classList.remove( 'gm-scroll-kilit', 'gm-scroll-kilit-tam' );
		document.body.style.top = '';
		window.scrollTo( 0, kayitliY );
	}

	function balon( mesajMetni, tip, hataMi ) {
		var el = document.createElement( 'div' );
		el.className = 'gemini-msg-bubble ' + ( 'user' === tip ? 'gemini-msg-user' : 'gemini-msg-bot' );
		if ( hataMi ) {
			el.classList.add( 'gemini-msg-hata' );
		}
		if ( 'sys' === tip ) {
			el.classList.add( 'gemini-msg-sys' );
		}

		metinParcala( el, mesajMetni );

		if ( log ) {
			log.appendChild( el );
			log.scrollTop = log.scrollHeight;
		}
		return el;
	}

	function urunEtiketleriTemizle( metin ) {
		return String( metin || '' )
			.replace( /\[URUN:\d+\]/g, '' )
			.replace( /[ \t]{2,}/g, ' ' )
			.replace( /\n{3,}/g, '\n\n' )
			.trim();
	}

	function sepetMasa() {
		var masa = '';
		if ( typeof qmoSepet !== 'undefined' && qmoSepet.masa ) {
			masa = String( qmoSepet.masa );
		} else if ( typeof qmoData !== 'undefined' && qmoData.masa ) {
			masa = String( qmoData.masa );
		}
		masa = masa.replace( /^\s+|\s+$/g, '' ).slice( 0, 64 );
		if ( ! masa || masa.indexOf( ':' ) !== -1 ) {
			return '';
		}
		return masa;
	}

	function sepetAnahtari() {
		var masa = sepetMasa();
		return masa ? ( 'qmo_sepet:' + masa ) : 'qmo_sepet';
	}

	function sepetOku() {
		try {
			var v = JSON.parse( sessionStorage.getItem( sepetAnahtari() ) || '[]' );
			return Array.isArray( v ) ? v : [];
		} catch ( e ) {
			return [];
		}
	}

	function sepetKaydet( s ) {
		try {
			sessionStorage.setItem( sepetAnahtari(), JSON.stringify( s ) );
		} catch ( e ) {}
	}

	function sepetAnalitik( pid, refId ) {
		pid = parseInt( pid, 10 ) || 0;
		if ( ! pid || typeof qmoSepet === 'undefined' || ! qmoSepet.analitik || ! qmoSepet.ajaxUrl || ! qmoSepet.nonce ) {
			return;
		}
		var olay = { tip: 'cart_add', item_id: pid };
		if ( refId ) {
			olay.ref_id = String( refId );
		}
		var govde = new URLSearchParams();
		govde.append( 'action', 'qmo_sepet_olay' );
		govde.append( 'nonce', qmoSepet.nonce );
		govde.append( 'olaylar', JSON.stringify( [ olay ] ) );
		fetch( qmoSepet.ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			credentials: 'same-origin',
			body: govde.toString()
		} ).catch( function () {} );
	}

	function sepetCubuguGuncelle() {
		var bar = document.getElementById( 'qmo-bar' );
		if ( ! bar ) {
			return;
		}
		var s = sepetOku();
		var adet = 0;
		s.forEach( function ( x ) {
			adet += x.adet || 0;
		} );
		var badge = document.getElementById( 'qmo-badge' );
		if ( badge ) {
			badge.textContent = adet;
		}
		bar.classList.toggle( 'qmo-on', adet > 0 );
	}

	function sepeteEkle( urun ) {
		if ( ! urun || ! urun.id ) {
			return false;
		}
		var pid = parseInt( urun.id, 10 );
		var ad = String( urun.ad || '' );
		var fy = parseFloat( urun.fiyatSayi );
		if ( isNaN( fy ) ) {
			fy = 0;
		}
		var s = sepetOku();
		var mevcut = s.filter( function ( x ) {
			return ( pid && x.pid === pid ) || ( ad && x.id === ad );
		} )[ 0 ];

		if ( mevcut ) {
			mevcut.adet = Math.min( 20, ( mevcut.adet || 0 ) + 1 );
			if ( urun.gorsel ) {
				mevcut.img = urun.gorsel;
			}
			if ( pid && ! mevcut.pid ) {
				mevcut.pid = pid;
			}
		} else {
			s.push( {
				id: ad,
				pid: pid,
				ad: ad,
				fiyat: fy,
				adet: 1,
				not: '',
				img: urun.gorsel || ''
			} );
		}

		sepetKaydet( s );
		sepetAnalitik( pid, urun.ref_id || '' );
		sepetCubuguGuncelle();
		return true;
	}

	function urunKartiBas( urun ) {
		var kart = document.createElement( 'div' );
		kart.className = 'gemini-urun-kart';

		if ( urun.gorsel ) {
			var img = document.createElement( 'img' );
			img.className = 'gemini-urun-gorsel';
			img.src = urun.gorsel;
			img.alt = '';
			img.loading = 'lazy';
			kart.appendChild( img );
		}

		var govde = document.createElement( 'div' );
		govde.className = 'gemini-urun-govde';

		var adEl = document.createElement( 'div' );
		adEl.className = 'gemini-urun-ad';
		adEl.textContent = urun.ad || '';

		var fyEl = document.createElement( 'div' );
		fyEl.className = 'gemini-urun-fiyat';
		fyEl.textContent = urun.fiyat || '';

		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'gemini-urun-sepete';
		btn.textContent = metin( 'sepeteEkle', 'Sepete Ekle' );

		btn.addEventListener( 'click', function () {
			if ( btn.disabled ) {
				return;
			}
			if ( sepeteEkle( urun ) ) {
				btn.disabled = true;
				btn.classList.add( 'is-eklendi' );
				btn.textContent = metin( 'sepette', 'Sepette ✓' );

				// AI'nin bağlamına (gecmis) düşer ki "siparişimi ilet" gibi bir
				// takip mesajında hangi ürünün eklendiğini bilsin — sohbet
				// ekranına (ekranKaydi) yazılmaz, kullanıcıya görünmez.
				gecmis.push( { role: 'user', parts: [ { text: ( urun.ad || '' ) + ' ürününü sepete ekledim.' } ] } );
				gecmis.push( { role: 'model', parts: [ { text: 'Tamam, sepetinize eklendi.' } ] } );
				if ( gecmis.length > 20 ) {
					gecmis = gecmis.slice( -20 );
				}
				gecmisKaydet();
			}
		} );

		govde.appendChild( adEl );
		govde.appendChild( fyEl );
		govde.appendChild( btn );
		kart.appendChild( govde );
		return kart;
	}

	function botBalonu( mesajMetni, urunler, hataMi ) {
		var grup = document.createElement( 'div' );
		grup.className = 'gemini-msg-grup';

		var el = document.createElement( 'div' );
		el.className = 'gemini-msg-bubble gemini-msg-bot';
		if ( hataMi ) {
			el.classList.add( 'gemini-msg-hata' );
		}

		var parcalar = String( mesajMetni ).split( '\n' );
		parcalar.forEach( function ( p, i ) {
			if ( i > 0 ) {
				el.appendChild( document.createElement( 'br' ) );
			}
			el.appendChild( document.createTextNode( p ) );
		} );
		grup.appendChild( el );

		if ( urunler && urunler.length ) {
			var liste = document.createElement( 'div' );
			liste.className = 'gemini-urun-kartlari';
			urunler.forEach( function ( u ) {
				if ( u && u.id ) {
					liste.appendChild( urunKartiBas( u ) );
				}
			} );
			if ( liste.childNodes.length ) {
				grup.appendChild( liste );
			}
		}

		if ( log ) {
			log.appendChild( grup );
			log.scrollTop = log.scrollHeight;
		}
		return grup;
	}

	/* Hesap niyeti: model [CALL_BILL] etiketini üretmeyi atlarsa müşteri
	   "hesabınız geliyor" yanıtı alıp boşuna bekliyordu (çağrı hiç
	   gitmiyordu). Kullanıcı mesajı açıkça hesap istiyorsa ve yanıtta etiket
	   yoksa tek dokunuşluk bir onay butonu gösterilir; otomatik çağrı
	   yapılmaz (yanlış pozitif riski). Fiyat soruları ("hesap ne kadar")
	   eşleşmez. */
	var HESAP_NIYETI = /(hesab[ıi]\s*(iste|getir|al|öde|ode|ver|rica|lütfen|lutfen)|hesap\s*(iste|lütfen|lutfen|rica|getir)|^\s*hesap(ı|i|ımız|imiz)?\s*[.!?]*\s*$|\bthe bill\b|\bbill,?\s*please\b|\bcheck,?\s*please\b|\brechnung\b|\bl'addition\b|\bla cuenta\b|\bil conto\b|сч[её]т|الحساب)/i;

	function hesapBalonu( mesajMetni ) {
		var grup = document.createElement( 'div' );
		grup.className = 'gemini-msg-grup';

		if ( mesajMetni ) {
			var el = document.createElement( 'div' );
			el.className = 'gemini-msg-bubble gemini-msg-bot';
			metinParcala( el, mesajMetni );
			grup.appendChild( el );
		}

		var kutu = document.createElement( 'div' );
		kutu.className = 'gemini-eskalasyon';

		var soru = document.createElement( 'p' );
		soru.className = 'gemini-eskalasyon-metin';
		soru.textContent = metin( 'hesapSorusu', 'Hesap talebinizi iletmek için dokunun:' );
		kutu.appendChild( soru );

		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'gemini-eskalasyon-btn';
		btn.textContent = metin( 'hesapIste', 'Hesap İste' );

		btn.addEventListener( 'click', function () {
			if ( btn.disabled ) {
				return;
			}
			btn.disabled = true;
			istek( { action: 'hesap_iste' } ).then( function ( yanit ) {
				if ( yanit && yanit.success ) {
					btn.textContent = metin( 'hesapIstendi', 'Hesap istendi ✓' );
					return;
				}
				btn.disabled = false;
				var hata = ( yanit && yanit.data ) ? yanit.data : metin( 'istekIletilemedi', 'İstek iletilemedi, lütfen tekrar deneyin.' );
				balon( 'string' === typeof hata ? hata : ( hata.mesaj || hata.msg || metin( 'istekIletilemedi', 'İstek iletilemedi, lütfen tekrar deneyin.' ) ), 'bot', true );
			} ).catch( function () {
				btn.disabled = false;
				balon( metin( 'baglantiHatasi', 'Bağlantı hatası oluştu.' ), 'bot', true );
			} );
		} );

		kutu.appendChild( btn );
		grup.appendChild( kutu );

		if ( log ) {
			log.appendChild( grup );
			log.scrollTop = log.scrollHeight;
		}
		return grup;
	}

	/* Mükerrer bot siparişi koruması: model aynı [SIPARIS] bloğunu ardışık
	   yanıtlarda tekrar üretebiliyor ("Evet" → "Evet onaylıyorum"); her
	   yanıtta yeni idempotency anahtarı üretildiği için sunucu ikisini ayrı
	   sipariş sayıyordu. Aynı içerik kısa pencere içinde yeniden gönderilmez. */
	var MUKERRER_PENCERE_MS = 2 * 60 * 1000;

	function siparisImzasi( urunler ) {
		return JSON.stringify( urunler.map( function ( u ) {
			u = u || {};
			return [
				String( u.urunAdi || u.ad || '' ).toLocaleLowerCase( 'tr' ).trim(),
				parseInt( u.adet, 10 ) || 1,
				String( u.not || '' ).trim()
			];
		} ).sort() );
	}

	function sonBotSiparisOku() {
		try {
			return JSON.parse( sessionStorage.getItem( 'qmoBotSonSiparis' ) || 'null' );
		} catch ( e ) {
			return null;
		}
	}

	function sonBotSiparisYaz( kayit ) {
		try {
			if ( kayit ) {
				sessionStorage.setItem( 'qmoBotSonSiparis', JSON.stringify( kayit ) );
			} else {
				sessionStorage.removeItem( 'qmoBotSonSiparis' );
			}
		} catch ( e ) {}
	}

	function eskalasyonBalonu( mesajMetni ) {
		var grup = document.createElement( 'div' );
		grup.className = 'gemini-msg-grup';

		if ( mesajMetni ) {
			var el = document.createElement( 'div' );
			el.className = 'gemini-msg-bubble gemini-msg-bot';
			metinParcala( el, mesajMetni );
			grup.appendChild( el );
		}

		var kutu = document.createElement( 'div' );
		kutu.className = 'gemini-eskalasyon';

		var mesajEl = document.createElement( 'p' );
		mesajEl.className = 'gemini-eskalasyon-metin';
		mesajEl.textContent = metin( 'eskalasyonMsg', 'Bu konuda emin olamadım. Garson çağırmamı ister misiniz?' );
		kutu.appendChild( mesajEl );

		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'gemini-eskalasyon-btn';
		var cagrildi = garsonCooldownAktifMi();
		btn.textContent = cagrildi
			? metin( 'garsonCagrildi', 'Garson çağrıldı ✓' )
			: metin( 'garsonCagir', 'Garson Çağır' );
		btn.disabled = cagrildi;

		btn.addEventListener( 'click', function () {
			if ( btn.disabled ) {
				return;
			}
			btn.disabled = true;
			istek( { action: 'garson_cagir' } ).then( function ( yanit ) {
				if ( yanit && yanit.success ) {
					garsonCooldownKaydet();
					btn.textContent = metin( 'garsonCagrildi', 'Garson çağrıldı ✓' );
					return;
				}
				btn.disabled = false;
				var hata = ( yanit && yanit.data ) ? yanit.data : metin( 'istekIletilemedi', 'İstek iletilemedi, lütfen tekrar deneyin.' );
				balon( 'string' === typeof hata ? hata : ( hata.mesaj || hata.msg || metin( 'istekIletilemedi', 'İstek iletilemedi, lütfen tekrar deneyin.' ) ), 'bot', true );
			} ).catch( function () {
				btn.disabled = false;
				balon( metin( 'baglantiHatasi', 'Bağlantı hatası oluştu.' ), 'bot', true );
			} );
		} );

		kutu.appendChild( btn );
		grup.appendChild( kutu );

		if ( log ) {
			log.appendChild( grup );
			log.scrollTop = log.scrollHeight;
		}
		return grup;
	}

	/* ---- personel devralma: eskalasyon sonrası mesaj yoklaması ----
	   Bir sohbet eskalasyon aldığında (admin "Canlı Sohbetler" panelinde
	   görünür) personel müşteriye doğrudan yazabilir. Bu, o yanıtları
	   müşteri tarafında görünür kılan yoklama döngüsüdür. Yalnızca bu
	   sekmede en az bir eskalasyon yaşandıktan SONRA başlar — her ziyaretçi
	   sohbeti için sürekli AJAX yükü oluşturmamak için. */

	var personelSonId = 0;
	var personelYoklamaTimer = null;

	function personelBalonu( mesajMetni ) {
		var el = balon( mesajMetni, 'bot' );
		if ( el ) {
			el.classList.add( 'gemini-msg-personel' );
		}
		return el;
	}

	function personelYokla() {
		if ( 'hidden' === document.visibilityState ) {
			return;
		}
		istek( {
			action: 'qmo_chatbot_personel_yokla',
			sonrasi_id: personelSonId
		} ).then( function ( yanit ) {
			if ( ! yanit || ! yanit.success || ! yanit.data || ! Array.isArray( yanit.data.mesajlar ) ) {
				return;
			}
			yanit.data.mesajlar.forEach( function ( m ) {
				if ( ! m || ! m.mesaj ) {
					return;
				}
				personelBalonu( m.mesaj );
				ekranaKaydet( 'bot', m.mesaj );
				personelSonId = Math.max( personelSonId, parseInt( m.id, 10 ) || 0 );
			} );
			if ( yanit.data.mesajlar.length ) {
				gecmisKaydet();
				if ( ! overlay.classList.contains( 'gemini-acik' ) ) {
					rozetGoster();
				}
			}
		} ).catch( function () {} );
	}

	function personelYoklamaBaslat() {
		if ( personelYoklamaTimer ) {
			return;
		}
		personelYoklamaTimer = window.setInterval( personelYokla, 5000 );
	}

	function yaziyorGoster() {
		var el = document.createElement( 'div' );
		el.className = 'gemini-typing';
		el.textContent = metin( 'yaziyor', 'Yazıyor...' );
		if ( log ) {
			log.appendChild( el );
			log.scrollTop = log.scrollHeight;
		}
		return el;
	}

	function oturumBittiMi( yanit ) {
		return !! ( yanit && ! yanit.success && yanit.data &&
			( 'oturum_bitti' === yanit.data.kod || 'nonce' === yanit.data.kod ) );
	}

	/* ---- konuşma kalıcılığı (sayfa yenilemeye dayanıklı) ----
	   gecmis (AI bağlamı) ve ekranKaydi (görünür balonlar) oturuma özel bir
	   sessionStorage anahtarında saklanır. Anahtar sunucuda türetilen,
	   hassas olmayan bir oturum kimliğini (qmoData.oturumAnahtari) içerir;
	   masa oturumu değişirse (yeni QR okutma → yeni issued zamanı) anahtar
	   da değişir ve eski kayıt asla okunmaz. */

	function gecmisKaydet() {
		if ( ! GECMIS_STORAGE_KEY ) {
			return;
		}
		try {
			sessionStorage.setItem( GECMIS_STORAGE_KEY, JSON.stringify( {
				gecmis: gecmis,
				ekran: ekranKaydi,
				eskalasyon: !! personelYoklamaTimer
			} ) );
		} catch ( e ) {}
	}

	function gecmisYukle() {
		if ( ! GECMIS_STORAGE_KEY ) {
			return;
		}
		try {
			var ham = sessionStorage.getItem( GECMIS_STORAGE_KEY );
			if ( ! ham ) {
				return;
			}
			var v = JSON.parse( ham );
			if ( v && Array.isArray( v.gecmis ) ) {
				gecmis = v.gecmis.slice( -20 );
			}
			if ( v && Array.isArray( v.ekran ) && v.ekran.length ) {
				ekranKaydi = v.ekran.slice( -20 );
				baslangicKapat();
				sohbetHazir();
				ekranKaydi.forEach( function ( satir ) {
					if ( satir && satir.metin ) {
						balon( satir.metin, 'bot' === satir.rol ? 'bot' : 'user' );
					}
				} );
			}
			if ( v && v.eskalasyon ) {
				personelYoklamaBaslat();
			}
		} catch ( e ) {}
	}

	function ekranaKaydet( rol, metinDegeri ) {
		ekranKaydi.push( { rol: rol, metin: metinDegeri } );
		if ( ekranKaydi.length > 20 ) {
			ekranKaydi = ekranKaydi.slice( -20 );
		}
	}

	/* ---- gönderim kilidi ----
	   İstek sürerken input/gönder butonu kilitlenmezse Enter'a basılı
	   tutmak veya art arda tıklamak paralel Gemini istekleri tetikler;
	   yanıtlar ağ gecikmesine göre sırasız dönebilir ve oturum mesaj
	   limiti gereksiz yere tüketilir. */

	function kilitKapa() {
		gonderKilitli = true;
		if ( input ) {
			input.disabled = true;
		}
		if ( gonder ) {
			gonder.disabled = true;
		}
	}

	function kilitAc() {
		gonderKilitli = false;
		if ( input ) {
			input.disabled = false;
		}
		if ( gonder ) {
			gonder.disabled = false;
		}
	}

	function hataBalonuTekrarDeneli( mesajMetni, orijinalMesaj ) {
		var grup = document.createElement( 'div' );
		grup.className = 'gemini-msg-grup';

		var el = document.createElement( 'div' );
		el.className = 'gemini-msg-bubble gemini-msg-bot gemini-msg-hata';
		metinParcala( el, mesajMetni );
		grup.appendChild( el );

		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'gemini-retry-btn';
		btn.textContent = metin( 'tekrarDene', 'Tekrar Dene' );
		btn.addEventListener( 'click', function () {
			if ( btn.disabled || gonderKilitli ) {
				return;
			}
			btn.disabled = true;
			grup.remove();
			gonderIstek( orijinalMesaj, false );
		} );
		grup.appendChild( btn );

		if ( log ) {
			log.appendChild( grup );
			log.scrollTop = log.scrollHeight;
		}
		return grup;
	}

	/* ---- streaming sırasında kontrol etiketlerini gizleme ----
	   Model çıktısı ham hâliyle akar; [CALL_WAITER]/[CALL_BILL]/[BILEMEDI]/
	   [ESCALATE]/[SIPARIS]...[/SIPARIS]/[URUN:id] gibi kontrol etiketleri
	   müşteriye HİÇ görünmemeli — ne tam ne de parça parça oluşurken (ör.
	   bir siparişin ham JSON gövdesi akarken görünmemeli). Bu yüzden her
	   yeni parçada, o ana kadar birikmiş HAM metin baştan temizlenip
	   balonun içeriği onunla değiştirilir; done olayında yanitIsle() zaten
	   bu balonu silip nihai/temiz metni ayrı basar, burada yalnızca akış
	   SIRASINDAKİ ön izleme temizlenir. */

	var ETIKET_GIZLE_ONEKLERI = [ '[CALL_WAITER]', '[CALL_BILL]', '[BILEMEDI]', '[ESCALATE]', '[SIPARIS]' ];

	function asiliOnekUzunlugu( metin ) {
		var enUzun = 0;
		ETIKET_GIZLE_ONEKLERI.forEach( function ( etiket ) {
			var sinir = Math.min( etiket.length - 1, metin.length );
			for ( var u = sinir; u > 0; u-- ) {
				if ( metin.slice( metin.length - u ) === etiket.slice( 0, u ) ) {
					enUzun = Math.max( enUzun, u );
					break;
				}
			}
		} );
		var urunEslesme = metin.match( /\[URUN:\d*$/ );
		if ( urunEslesme ) {
			enUzun = Math.max( enUzun, urunEslesme[ 0 ].length );
		}
		return enUzun;
	}

	function gorunurMetinHazirla( ham ) {
		var t = String( ham || '' );
		t = t.split( '[CALL_WAITER]' ).join( '' );
		t = t.split( '[CALL_BILL]' ).join( '' );
		t = t.replace( /\[BILEMEDI\]/g, '' );
		t = t.replace( /\[ESCALATE\]/g, '' );

		var acilis = t.indexOf( '[SIPARIS]' );
		if ( acilis !== -1 ) {
			var kapanis = t.indexOf( '[/SIPARIS]', acilis );
			t = ( kapanis !== -1 )
				? t.slice( 0, acilis ) + t.slice( kapanis + '[/SIPARIS]'.length )
				: t.slice( 0, acilis );
		}

		var asili = asiliOnekUzunlugu( t );
		if ( asili > 0 ) {
			t = t.slice( 0, t.length - asili );
		}

		return urunEtiketleriTemizle( t );
	}

	function deltaGoster( bot, parca ) {
		bot.ham += String( parca );
		bot.el.textContent = '';
		metinParcala( bot.el, gorunurMetinHazirla( bot.ham ) );
		if ( log ) {
			log.scrollTop = log.scrollHeight;
		}
	}

	function streamBotGrupBaslat() {
		var grup = document.createElement( 'div' );
		grup.className = 'gemini-msg-grup';

		var el = document.createElement( 'div' );
		el.className = 'gemini-msg-bubble gemini-msg-bot';
		grup.appendChild( el );

		if ( log ) {
			log.appendChild( grup );
			log.scrollTop = log.scrollHeight;
		}

		return { grup: grup, el: el, ham: '' };
	}

	function sseSatirIsle( satir, akim, yaziyorEl ) {
		satir = satir.trim();
		if ( ! satir || 0 !== satir.indexOf( 'data: ' ) ) {
			return null;
		}

		var olay;
		try {
			olay = JSON.parse( satir.slice( 6 ) );
		} catch ( e ) {
			return null;
		}

		if ( olay.error ) {
			throw { tip: 'sse_hata', mesaj: olay.error };
		}

		if ( olay.delta ) {
			if ( ! akim.bot ) {
				yaziyorEl.remove();
				akim.bot = streamBotGrupBaslat();
			}
			deltaGoster( akim.bot, olay.delta );
		}

		if ( olay.done ) {
			return olay;
		}

		return null;
	}

	/* [CALL_WAITER]/[CALL_BILL] modelin metin yanıtıyla birlikte tetiklediği
	   gerçek dünya çağrısıdır; istek sessizce başarısız olursa (Firestore
	   kapalı, hız sınırı vb.) müşteri garson geldiğini sanıp bekler. Bu yüzden
	   fire-and-forget değil, hata durumunda görünür bir balonla bildirilir. */
	function cagriGonder( action ) {
		istek( { action: action } ).then( function ( yanit ) {
			if ( yanit && yanit.success ) {
				return;
			}
			var hata = ( yanit && yanit.data ) ? yanit.data : metin( 'istekIletilemedi', 'İstek iletilemedi, lütfen tekrar deneyin.' );
			balon( 'string' === typeof hata ? hata : ( hata.mesaj || hata.msg || metin( 'istekIletilemedi', 'İstek iletilemedi, lütfen tekrar deneyin.' ) ), 'bot', true );
		} ).catch( function () {
			balon( metin( 'baglantiHatasi', 'Bağlantı hatası oluştu.' ), 'bot', true );
		} );
	}

	function yanitIsle( mesaj, payload, streamBot ) {
		var cevap   = payload.mesaj || '';
		var urunler = payload.urunler && Array.isArray( payload.urunler ) ? payload.urunler : [];

		if ( streamBot && streamBot.grup && streamBot.grup.parentNode ) {
			streamBot.grup.remove();
		}

		if ( cevap.indexOf( '[CALL_WAITER]' ) !== -1 ) {
			cevap = cevap.replace( '[CALL_WAITER]', '' ).trim();
			cagriGonder( 'garson_cagir' );
		}

		var hesapCagrildi = false;
		if ( cevap.indexOf( '[CALL_BILL]' ) !== -1 ) {
			cevap = cevap.replace( '[CALL_BILL]', '' ).trim();
			cagriGonder( 'hesap_iste' );
			hesapCagrildi = true;
		}
		var hesapButonu = ! hesapCagrildi && HESAP_NIYETI.test( String( mesaj || '' ) );

		if ( cevap.indexOf( '[BILEMEDI]' ) !== -1 ) {
			cevap = cevap.replace( /\[BILEMEDI\]/g, '' ).trim();
		}

		var eskalasyon = cevap.indexOf( '[ESCALATE]' ) !== -1;
		if ( eskalasyon ) {
			cevap = cevap.replace( /\[ESCALATE\]/g, '' ).trim();
		}

		var eslesme = cevap.match( /\[SIPARIS\]([\s\S]*?)\[\/SIPARIS\]/i );
		if ( eslesme ) {
			cevap = cevap.replace( eslesme[ 0 ], '' ).trim();
			try {
				var siparisUrunler = JSON.parse( eslesme[ 1 ].trim() );
				var imza  = Array.isArray( siparisUrunler ) ? siparisImzasi( siparisUrunler ) : '';
				var onceki = sonBotSiparisOku();
				if ( imza && onceki && onceki.imza === imza && ( Date.now() - onceki.zaman ) < MUKERRER_PENCERE_MS ) {
					balon( metin( 'siparisZatenIletildi', 'Bu sipariş az önce iletildi; tekrar gönderilmedi.' ), 'bot', true );
					siparisUrunler = [];
				}
				if ( Array.isArray( siparisUrunler ) && siparisUrunler.length ) {
					sonBotSiparisYaz( { imza: imza, zaman: Date.now() } );
					var siparisIdempotencyKey = ( typeof crypto !== 'undefined' && crypto.randomUUID )
						? crypto.randomUUID()
						: ( 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c ) {
							var r = Math.random() * 16 | 0;
							var v = c === 'x' ? r : ( r & 0x3 | 0x8 );
							return v.toString( 16 );
						} ) );
					istek( {
						action: 'gemini_bot_siparis',
						items: JSON.stringify( siparisUrunler ),
						idempotency_key: siparisIdempotencyKey
					} ).then( function ( sy ) {
						if ( ! sy || ! sy.success ) {
							sonBotSiparisYaz( null );
							var msg = metin( 'siparisIletilemedi', 'Siparişiniz iletilemedi, lütfen garsona bildirin.' );
							if ( sy && sy.data ) {
								if ( 'string' === typeof sy.data ) {
									msg = sy.data;
								} else if ( sy.data.mesaj ) {
									msg = sy.data.mesaj;
								}
							}
							balon( msg, 'bot', true );
						}
					} ).catch( function () {
						sonBotSiparisYaz( null );
						balon( metin( 'siparisIletilemedi', 'Siparişiniz iletilemedi, lütfen garsona bildirin.' ), 'bot', true );
					} );
				}
			} catch ( e ) {
				// Bozuk JSON — sipariş gönderilmez.
			}
		}

		cevap = urunEtiketleriTemizle( cevap );

		gecmis.push( { role: 'user', parts: [ { text: mesaj } ] } );
		gecmis.push( { role: 'model', parts: [ { text: cevap } ] } );
		if ( gecmis.length > 20 ) {
			gecmis = gecmis.slice( -20 );
		}
		ekranaKaydet( 'bot', cevap );
		gecmisKaydet();

		if ( eskalasyon ) {
			eskalasyonBalonu( cevap );
			personelYoklamaBaslat();
		} else if ( hesapButonu ) {
			hesapBalonu( cevap );
		} else if ( urunler.length ) {
			botBalonu( cevap, urunler );
		} else {
			balon( cevap, 'bot' );
		}
		if ( ! overlay.classList.contains( 'gemini-acik' ) ) {
			rozetGoster();
		}
	}

	function jsonYanitIsle( mesaj, yanit, yaziyorEl ) {
		yaziyorEl.remove();
		kilitAc();

		if ( ! yanit || ! yanit.success ) {
			if ( oturumBittiMi( yanit ) ) {
				balon( yanit.data.mesaj, 'bot', true );
				return;
			}
			var hata = ( yanit && yanit.data ) ? yanit.data : metin( 'birHata', 'Bir hata oluştu, lütfen tekrar deneyin.' );
			balon( 'string' === typeof hata ? hata : ( hata.mesaj || metin( 'birHataKisa', 'Bir hata oluştu.' ) ), 'bot', true );
			return;
		}

		var payload = yanit.data;
		if ( 'string' === typeof payload ) {
			payload = { mesaj: payload, urunler: [] };
		} else if ( ! payload || 'string' !== typeof payload.mesaj ) {
			payload = { mesaj: '', urunler: [] };
		}
		yanitIsle( mesaj, payload, null );
	}

	function gonderIstekStream( mesaj, yaziyorEl, akim ) {
		if ( typeof qmoData === 'undefined' ) {
			return Promise.reject();
		}

		return ( window.qmoTazeHazir || Promise.resolve() ).then( function () {
			return gonderIstekStreamAg( mesaj, yaziyorEl, akim );
		} );
	}

	function gonderIstekStreamAg( mesaj, yaziyorEl, akim ) {
		var govde = new URLSearchParams();
		govde.append( 'nonce', qmoData.nonce );
		govde.append( 'action', 'gemini_chat_req' );
		govde.append( 'message', mesaj );
		govde.append( 'history', JSON.stringify( gecmis ) );

		return fetch( qmoData.ajaxUrl, {
			method: 'POST',
			body: govde,
			credentials: 'same-origin'
		} ).then( function ( response ) {
			var ct = response.headers.get( 'Content-Type' ) || '';
			if ( ct.indexOf( 'text/event-stream' ) === -1 ) {
				return response.json().catch( function () {
					return { success: false };
				} ).then( function ( yanit ) {
					return { tur: 'json', yanit: yanit };
				} );
			}

			if ( ! response.body || ! response.body.getReader ) {
				return Promise.reject();
			}

			var reader = response.body.getReader();
			var decoder = new TextDecoder();
			var satirTampon = '';

			function oku() {
				return reader.read().then( function ( result ) {
					if ( result.done ) {
						if ( satirTampon ) {
							try {
								var son = sseSatirIsle( satirTampon, akim, yaziyorEl );
								if ( son ) {
									return { tur: 'sse', olay: son, akim: akim };
								}
							} catch ( err ) {
								return Promise.reject( err );
							}
						}
						return null;
					}

					satirTampon += decoder.decode( result.value, { stream: true } );
					var satirlar = satirTampon.split( '\n' );
					satirTampon = satirlar.pop() || '';

					var doneOlay = null;
					for ( var i = 0; i < satirlar.length; i++ ) {
						try {
							var olay = sseSatirIsle( satirlar[ i ], akim, yaziyorEl );
							if ( olay ) {
								doneOlay = olay;
							}
						} catch ( err ) {
							return Promise.reject( err );
						}
					}

					if ( doneOlay ) {
						return { tur: 'sse', olay: doneOlay, akim: akim };
					}

					return oku();
				} );
			}

			return oku().then( function ( sonuc ) {
				if ( sonuc && 'sse' === sonuc.tur ) {
					return sonuc;
				}
				throw {
					tip: 'sse_hata',
					mesaj: metin( 'birHata', 'Bir hata oluştu, lütfen tekrar deneyin.' )
				};
			} );
		} );
	}

	function gonderIstek( mesaj, otomatikTekrarDenensin ) {
		if ( gonderKilitli ) {
			return;
		}
		kilitKapa();
		var yaziyor = yaziyorGoster();
		var akim = { bot: null };

		gonderIstekStream( mesaj, yaziyor, akim ).then( function ( sonuc ) {
			if ( 'json' === sonuc.tur ) {
				jsonYanitIsle( mesaj, sonuc.yanit, yaziyor );
				return;
			}

			if ( yaziyor.parentNode ) {
				yaziyor.remove();
			}
			kilitAc();

			yanitIsle(
				mesaj,
				{
					mesaj: sonuc.olay.mesaj || '',
					urunler: sonuc.olay.urunler || []
				},
				sonuc.akim.bot
			);
		} ).catch( function ( err ) {
			// Akış bir kısım metin gösterdikten SONRA koparsa (mobil ağ,
			// sunucu kesintisi, [error] olayı vb.) yarım kalan balon DOM'da
			// asılı kalmasın — otomatik/manuel tekrar deneme yeni, temiz bir
			// balonla başlasın.
			if ( akim.bot && akim.bot.grup && akim.bot.grup.parentNode ) {
				akim.bot.grup.remove();
			}
			if ( yaziyor.parentNode ) {
				yaziyor.remove();
			}
			kilitAc();

			if ( err && 'sse_hata' === err.tip ) {
				balon( err.mesaj, 'bot', true );
				return;
			}

			if ( otomatikTekrarDenensin ) {
				window.setTimeout( function () {
					gonderIstek( mesaj, false );
				}, 800 );
				return;
			}

			hataBalonuTekrarDeneli( metin( 'baglantiHatasi', 'Bağlantı hatası oluştu.' ), mesaj );
		} );
	}

	function mesajGonder( hazirMetin ) {
		if ( kapaliMi || gonderKilitli ) {
			return;
		}

		var mesaj = ( hazirMetin || ( input ? input.value : '' ) ).trim();
		if ( ! mesaj ) {
			return;
		}

		cagriMenuKapat();
		baslangicKapat();
		sohbetHazir();
		balon( mesaj, 'user' );
		ekranaKaydet( 'user', mesaj );
		gecmisKaydet();
		if ( input ) {
			input.value = '';
		}

		gonderIstek( mesaj, true );
	}

	/* Kaydırırken açma butonu hafifçe geri çekilir; durunca geri gelir. */
	( function () {
		var zaman = 0;
		window.addEventListener( 'scroll', function () {
			if ( overlay.classList.contains( 'gemini-acik' ) ) {
				return;
			}
			acButon.classList.add( 'gm-kaydiriyor' );
			window.clearTimeout( zaman );
			zaman = window.setTimeout( function () {
				acButon.classList.remove( 'gm-kaydiriyor' );
			}, 650 );
		}, { passive: true } );
	}() );

	/* Pencere açıkken (masaüstü yüzen pencere) butona tekrar basmak pencereyi kapatır. */
	function acKapat() {
		if ( overlay.classList.contains( 'gemini-acik' ) ) {
			kapat();
		} else {
			ac();
		}
	}
	acButon.addEventListener( 'click', acKapat );
	acButon.addEventListener( 'keydown', function ( e ) {
		if ( 'Enter' === e.key || ' ' === e.key ) {
			e.preventDefault();
			acKapat();
		}
	} );
	if ( kapatEl ) {
		kapatEl.addEventListener( 'click', kapat );
	}
	if ( gonder ) {
		gonder.addEventListener( 'click', function () {
			mesajGonder();
		} );
	}
	if ( input ) {
		input.addEventListener( 'keypress', function ( e ) {
			if ( 13 === e.which || 'Enter' === e.key ) {
				e.preventDefault();
				mesajGonder();
			}
		} );
	}
	if ( basla ) {
		basla.addEventListener( 'click', function () {
			sohbetHazir();
			odakVer();
		} );
	}

	if ( hazirKutu ) {
		hazirKutu.addEventListener( 'scroll', fadeGuncelle, { passive: true } );
		window.addEventListener( 'resize', fadeGuncelle );
	}

	if ( artiBtn && cagriMenu ) {
		artiBtn.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			var acilacak = cagriMenu.hidden;
			if ( acilacak ) {
				dilPaneliKapat();
				cagriOgeleri.forEach( cagriOgeDurum );
			}
			cagriMenu.hidden = ! acilacak;
			artiBtn.setAttribute( 'aria-expanded', acilacak ? 'true' : 'false' );
			artiBtn.classList.toggle( 'is-acik', acilacak );
		} );
		cagriOgeleri.forEach( function ( oge ) {
			cagriOgeDurum( oge );
			oge.addEventListener( 'click', function () {
				cagriOgeTikla( oge );
			} );
		} );
		overlay.addEventListener( 'click', function ( e ) {
			if ( ! e.target.closest || ! e.target.closest( '.gemini-composer' ) ) {
				cagriMenuKapat();
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				cagriMenuKapat();
			}
		} );
	}

	overlay.querySelectorAll( '.gemini-baslangic-kart' ).forEach( function ( kart ) {
		kart.addEventListener( 'click', function () {
			mesajGonder( kart.getAttribute( 'data-question' ) || kart.textContent );
		} );
	} );

	/* Dil seçici: bayrak → liste → mevcut çeviri altyapısı (?lang + çerez, sayfa yeniden yüklenir).
	   Yeniden yüklemeden sonra sohbet kendiliğinden açılır; geçmiş sessionStorage'dan gelir. */
	function dilDegistir( kod, bayrak, ad ) {
		try {
			window.sessionStorage.setItem( YENIDEN_AC_ANAHTAR, '1' );
		} catch ( err ) {
			// depolama yok
		}
		if ( 'function' === typeof window.qrmenuTranslate ) {
			window.qrmenuTranslate( kod, bayrak, ad );
			return;
		}
		var cerez = ( window.rmaCeviri && window.rmaCeviri.cookie ) || 'rma_lang';
		document.cookie = cerez + '=' + encodeURIComponent( kod ) + ';path=/;max-age=31536000;samesite=lax';
		var url = new URL( window.location.href );
		url.searchParams.set( 'lang', kod );
		window.location.href = url.toString();
	}

	if ( dilBtn && dilPanel ) {
		dilBtn.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			var acik = dilPanel.hidden;
			if ( acik ) {
				cagriMenuKapat();
			}
			dilPanel.hidden = ! acik;
			dilBtn.setAttribute( 'aria-expanded', acik ? 'true' : 'false' );
		} );
		dilPanel.querySelectorAll( '.gemini-dil-secenek' ).forEach( function ( sec ) {
			sec.addEventListener( 'click', function () {
				dilPaneliKapat();
				if ( 'true' === sec.getAttribute( 'aria-selected' ) ) {
					return;
				}
				dilDegistir( sec.getAttribute( 'data-lang' ), sec.getAttribute( 'data-flag' ), sec.getAttribute( 'data-name' ) );
			} );
		} );
		overlay.addEventListener( 'click', function ( e ) {
			if ( ! e.target.closest || ! e.target.closest( '.gemini-dil' ) ) {
				dilPaneliKapat();
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				dilPaneliKapat();
			}
		} );
	}

	hazirlar.forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var soru = btn.getAttribute( 'data-question' ) || btn.textContent;
			mesajGonder( soru );
		} );
	} );

	if ( teaserX ) {
		teaserX.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			teaserGizle();
			try {
				window.sessionStorage.setItem( teaserAnahtar(), '1' );
			} catch ( err ) {
				// depolama yok
			}
		} );
	}

	if ( teaserAcik && teaser ) {
		var kapatildi = false;
		try {
			kapatildi = '1' === window.sessionStorage.getItem( teaserAnahtar() );
		} catch ( err ) {
			kapatildi = false;
		}
		if ( ! kapatildi ) {
			window.setTimeout( function () {
				if ( overlay.classList.contains( 'gemini-acik' ) ) {
					return;
				}
				teaser.hidden = false;
				rozetGoster();
			}, teaserGecikme );
		}
	}

	if ( welcome ) {
		if ( log ) {
			log.hidden = true;
		}
		if ( hazirKutu ) {
			hazirKutu.hidden = true;
		}
		if ( inputBar ) {
			inputBar.hidden = true;
		}
	}

	// Karşılama ekranı gizleme kararından SONRA çalışır: restore edilecek
	// bir geçmiş varsa sohbetHazir() burada log/input'u tekrar açar.
	gecmisYukle();

	// Dil değişimi sonrası sohbeti kaldığı yerden aç.
	try {
		if ( '1' === window.sessionStorage.getItem( YENIDEN_AC_ANAHTAR ) ) {
			window.sessionStorage.removeItem( YENIDEN_AC_ANAHTAR );
			ac();
		}
	} catch ( err ) {
		// depolama yok
	}
}() );
