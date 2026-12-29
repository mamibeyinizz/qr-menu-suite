/**
 * [qmo_sepet] — menüden direkt sipariş.
 *
 * Ne yapar:
 *  - Ürün detay modalına not + adet + "Sepete Ekle" bloğu enjekte eder.
 *  - Alt sabit sepet çubuğu + açılır çekmece: adet düzenleme, ürün notu,
 *    silme, "Siparişi Gönder".
 *  - Sepet sessionStorage'da tutulur; anahtar HMAC oturumundaki masa
 *    slug'ına bağlıdır (qmoSepet.masa). Masa değişince eski sepet
 *    yeni masaya taşınmaz. Ham qr_masa_token httponly'dir, JS okumaz.
 *  - Fiyat TL sabittir; seçili dile göre yaklaşık karşılık ikinci satırda
 *    gösterilir (ar/en/ru → USD, de/fr → EUR, tr → gizli).
 *  - Siparişi REST ucuna gönderir; masa oturum cookie'si tarayıcıca
 *    otomatik eklenir, nonce başlıkta gider.
 */
( function () {
	'use strict';

	var KOK = document.getElementById( 'qmo-sepet-root' );
	if ( ! KOK || KOK.dataset.qmoInit ) {
		return;
	}
	KOK.dataset.qmoInit = '1';

	var KUR = qmoSepet.kur; // { USD: x, EUR: y } — 1 TL karşılığı

	function sepetMasa() {
		var masa = ( typeof qmoSepet !== 'undefined' && qmoSepet.masa ) ? String( qmoSepet.masa ) : '';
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

	var KEY = sepetAnahtari();
	// Kapsamsız eski anahtar masa değişince yanlış masaya yapışmasın.
	if ( sepetMasa() ) {
		try {
			sessionStorage.removeItem( 'qmo_sepet' );
		} catch ( e ) {}
	}

	/* ---- analitik: cart_add / cart_remove ----
	   HACİM: her tıklamada AJAX, wp_rma_analytics'i şişirir. Bu yüzden
	   (a) istemci debounce + toplu gönderim seçildi: 3 sn'lik pencerede
	   biriken olaylar tek istekte gider. (b) — oturum boyu biriktirip
	   sipariş/terk anında yazmak — terk edilen sepeti (en değerli huninin
	   kırılma noktası) kaybettirirdi; pagehide/sendBeacon de mobilde
	   güvenilmez. Debounce huniyi korur, +/- spam'ini tek pakette toplar. */

	var ANALITIK_PENCERE = 3000;
	var analitikKuyruk = [];
	var analitikTimer = null;
	var sonKartId = 0;
	var siparisIdempotencyKey = '';

	function yeniIdempotencyKey() {
		if ( typeof crypto !== 'undefined' && crypto.randomUUID ) {
			return crypto.randomUUID();
		}
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c ) {
			var r = Math.random() * 16 | 0;
			var v = c === 'x' ? r : ( r & 0x3 | 0x8 );
			return v.toString( 16 );
		} );
	}

	function analitikAcik() {
		return !!( qmoSepet && qmoSepet.analitik && qmoSepet.ajaxUrl && qmoSepet.nonce );
	}

	function analitikKuyrukla( tip, pid ) {
		pid = parseInt( pid, 10 ) || 0;
		if ( ! pid || ! analitikAcik() ) {
			return;
		}
		if ( 'cart_add' !== tip && 'cart_remove' !== tip ) {
			return;
		}
		analitikKuyruk.push( { tip: tip, item_id: pid } );
		if ( analitikTimer ) {
			return;
		}
		analitikTimer = setTimeout( analitikGonder, ANALITIK_PENCERE );
	}

	function analitikGonder() {
		if ( analitikTimer ) {
			clearTimeout( analitikTimer );
			analitikTimer = null;
		}
		if ( ! analitikKuyruk.length || ! analitikAcik() ) {
			analitikKuyruk = [];
			return;
		}
		var paket = analitikKuyruk.splice( 0, 40 );
		var govde = new URLSearchParams();
		govde.append( 'action', 'qmo_sepet_olay' );
		govde.append( 'nonce', qmoSepet.nonce );
		govde.append( 'olaylar', JSON.stringify( paket ) );
		try {
			fetch( qmoSepet.ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				credentials: 'same-origin',
				keepalive: true,
				body: govde.toString()
			} ).catch( function () {} );
		} catch ( e ) {}
	}

	/* ---- dil & para birimi ---- */

	function dil() {
		try {
			return ( window.rmaCeviriDil || sessionStorage.getItem( 'rma_dil' ) ||
				document.documentElement.lang || 'tr' ).slice( 0, 2 ).toLowerCase();
		} catch ( e ) {
			return 'tr';
		}
	}

	var CUR = {
		ar: [ 'USD', '$' ],
		en: [ 'USD', '$' ],
		ru: [ 'USD', '$' ],
		de: [ 'EUR', '€' ],
		fr: [ 'EUR', '€' ]
	};

	var TXT = {
		tr: { sepet: 'Sepet', sepetiniz: 'Sepetiniz', toplam: 'Toplam', gonder: 'Siparişi Gönder', bos: 'Sepetiniz boş',
			notPh: 'Ürün notu (isteğe bağlı)…', eklendi: 'Sepete eklendi', gonderildi: 'Siparişiniz mutfağa iletildi ✓',
			hata: 'Gönderilemedi, tekrar deneyin', tl: 'Ödeme TL üzerinden alınır.',
			ac: 'Sepeti aç', sil: 'Sil', kapat: 'Kapat', ekstra: 'Ekstra', yanina: 'Yanına ekleyin', ekleBtn: 'Ekle', urun: 'ürün',
			alindi: 'Siparişiniz alındı', alindiAlt: 'Garson onayladığında mutfakta hazırlanmaya başlar.',
			menuye: 'Menüye dön', siparislerim: 'Siparişlerim' },
		en: { sepet: 'Cart', sepetiniz: 'Your Cart', toplam: 'Total', gonder: 'Send Order', bos: 'Your cart is empty',
			notPh: 'Note for this item (optional)…', eklendi: 'Added to cart', gonderildi: 'Your order was sent ✓',
			hata: 'Failed, please try again', tl: 'Payment is charged in Turkish Lira (TL).',
			ac: 'Open cart', sil: 'Delete', kapat: 'Close', ekstra: 'Extras', yanina: 'Goes well with', ekleBtn: 'Add', urun: 'items',
			alindi: 'Order received', alindiAlt: 'The kitchen starts as soon as your waiter confirms it.',
			menuye: 'Back to menu', siparislerim: 'My orders' },
		ar: { sepet: 'السلة', sepetiniz: 'سلتك', toplam: 'المجموع', gonder: 'إرسال الطلب', bos: 'سلتك فارغة',
			notPh: 'ملاحظة على هذا الطبق (اختياري)…', eklendi: 'أُضيف إلى السلة', gonderildi: 'تم إرسال طلبك ✓',
			hata: 'فشل الإرسال، حاول مجدداً', tl: 'يتم الدفع بالليرة التركية.',
			ac: 'افتح السلة', sil: 'حذف', kapat: 'إغلاق', ekstra: 'إضافات', yanina: 'يناسبه أيضاً', ekleBtn: 'أضف', urun: 'منتج',
			alindi: 'تم استلام طلبك', alindiAlt: 'يبدأ المطبخ بالتحضير فور تأكيد النادل.',
			menuye: 'العودة إلى القائمة', siparislerim: 'طلباتي' },
		de: { sepet: 'Warenkorb', sepetiniz: 'Ihr Warenkorb', toplam: 'Summe', gonder: 'Bestellung senden', bos: 'Warenkorb ist leer',
			notPh: 'Hinweis zu diesem Gericht (optional)…', eklendi: 'Hinzugefügt', gonderildi: 'Bestellung gesendet ✓',
			hata: 'Fehlgeschlagen, erneut versuchen', tl: 'Die Zahlung erfolgt in TL.',
			ac: 'Warenkorb öffnen', sil: 'Löschen', kapat: 'Schließen', ekstra: 'Extras', yanina: 'Passt dazu', ekleBtn: 'Hinzufügen', urun: 'Artikel',
			alindi: 'Bestellung eingegangen', alindiAlt: 'Die Küche beginnt, sobald der Kellner bestätigt.',
			menuye: 'Zurück zur Speisekarte', siparislerim: 'Meine Bestellungen' },
		fr: { sepet: 'Panier', sepetiniz: 'Votre panier', toplam: 'Total', gonder: 'Envoyer', bos: 'Panier vide',
			notPh: 'Note pour ce plat (optionnel)…', eklendi: 'Ajouté au panier', gonderildi: 'Commande envoyée ✓',
			hata: 'Échec, réessayez', tl: 'Le paiement se fait en TL.',
			ac: 'Ouvrir le panier', sil: 'Supprimer', kapat: 'Fermer', ekstra: 'Suppléments', yanina: 'À ajouter', ekleBtn: 'Ajouter', urun: 'articles',
			alindi: 'Commande reçue', alindiAlt: 'La cuisine commence dès que le serveur la confirme.',
			menuye: 'Retour au menu', siparislerim: 'Mes commandes' },
		ru: { sepet: 'Корзина', sepetiniz: 'Ваша корзина', toplam: 'Итого', gonder: 'Отправить заказ', bos: 'Корзина пуста',
			notPh: 'Пометка к блюду (необязательно)…', eklendi: 'Добавлено', gonderildi: 'Заказ отправлен ✓',
			hata: 'Ошибка, попробуйте снова', tl: 'Оплата производится в TL.',
			ac: 'Открыть корзину', sil: 'Удалить', kapat: 'Закрыть', ekstra: 'Дополнения', yanina: 'Хорошо дополнит', ekleBtn: 'Добавить', urun: 'поз.',
			alindi: 'Заказ принят', alindiAlt: 'Кухня начнёт готовить, как только официант подтвердит.',
			menuye: 'Вернуться в меню', siparislerim: 'Мои заказы' }
	};

	// 1) qmoSepet.i18n (tablo, tüm diller — cache-güvenli)
	// 2) TXT iç tablosu (mevcut 6 dil)
	// 3) Türkçe / çağıranın yedeği
	function metin( anahtar, yedek ) {
		var d = dil();
		var loc;
		if ( typeof qmoSepet !== 'undefined' && qmoSepet.i18n && qmoSepet.i18n[ anahtar ] ) {
			loc = qmoSepet.i18n[ anahtar ];
			if ( 'string' === typeof loc && '' !== loc ) {
				return loc;
			}
			if ( loc && 'string' === typeof loc[ d ] && '' !== loc[ d ] ) {
				return loc[ d ];
			}
		}
		if ( TXT[ d ] && TXT[ d ][ anahtar ] ) {
			return TXT[ d ][ anahtar ];
		}
		if ( TXT.tr && TXT.tr[ anahtar ] ) {
			return TXT.tr[ anahtar ];
		}
		return yedek;
	}

	function T( k ) {
		return metin( k, ( TXT.tr && TXT.tr[ k ] ) ? TXT.tr[ k ] : '' );
	}

	/* ---- sepet durumu ---- */

	function oku() {
		try {
			var v = JSON.parse( sessionStorage.getItem( KEY ) || '[]' );
			return Array.isArray( v ) ? v : [];
		} catch ( e ) {
			return [];
		}
	}

	function kaydet( s ) {
		try {
			sessionStorage.setItem( KEY, JSON.stringify( s ) );
		} catch ( e ) {}
	}

	function yaz( s ) {
		kaydet( s );
		ciz();
	}

	/* ---- gönderilmiş siparişler ----
	   Yalnız bu sekmede ve bu masada tutulur; 6 saatten eskisi düşer.
	   Amaç: müşteri siparişinin gittiğini sonradan da görebilsin, aynı
	   siparişi ikinci kez göndermesin. */

	var GECMIS_KEY = KEY + ':gecmis';
	var GECMIS_OMUR = 6 * 60 * 60 * 1000;
	var gorunum = 'sepet'; // sepet | onay | gecmis

	function gecmisOku() {
		try {
			var v = JSON.parse( sessionStorage.getItem( GECMIS_KEY ) || '[]' );
			var sinir = Date.now() - GECMIS_OMUR;
			return Array.isArray( v ) ? v.filter( function ( x ) { return x && x.z > sinir && Array.isArray( x.u ); } ) : [];
		} catch ( e ) {
			return [];
		}
	}

	function gecmiseYaz( s ) {
		var g = gecmisOku();
		g.unshift( {
			z: Date.now(),
			u: s.map( function ( x ) {
				return { ad: x.porsiyon ? x.ad + ' (' + x.porsiyon + ')' : x.ad, adet: x.adet, t: x.adet * x.fiyat };
			} )
		} );
		try {
			sessionStorage.setItem( GECMIS_KEY, JSON.stringify( g.slice( 0, 12 ) ) );
		} catch ( e ) {}
	}

	/* ---- fiyat çözümleme ----
	   Modal fiyat kapsayıcısı (.rma-modal-price) kampanyalı/kombin üründe
	   üstü çizili eski fiyat ile güncel fiyatı yan yana basar. textContent
	   ikisini birleştirip "240276" üretir; önce güncel span'i oku. */

	function fiyatMetni( kapsayici ) {
		if ( ! kapsayici ) {
			return '';
		}
		// Kampanya: .rma-price-new; kombin: .qmo-kombin-new-price.
		// Üstü çizili eski fiyat (.rma-price-old / .qmo-kombin-old-price) hariç.
		var guncel = kapsayici.querySelector( '.rma-price-new, .qmo-kombin-new-price' );
		if ( guncel ) {
			return guncel.textContent;
		}
		return kapsayici.textContent;
	}

	function fiyatSayi( t ) {
		var a = fiyatAyraclar();
		t = String( t || '' );
		if ( a.binlik ) {
			t = t.split( a.binlik ).join( '' );
		}
		if ( a.ondalik !== '.' ) {
			t = t.split( a.ondalik ).join( '.' );
		}
		t = t.replace( /[^\d.-]/g, '' );
		var f = parseFloat( t );
		return isNaN( f ) ? 0 : f;
	}

	/* rma_ceviri_fiyat_ayraclar() ile aynı tablo — yerleşik Intl API kullanılmaz. */
	function fiyatAyraclar( kod ) {
		kod = String( kod || dil() || 'tr' ).toLowerCase().slice( 0, 2 );
		if ( [ 'tr', 'de', 'es', 'it', 'pt', 'nl' ].indexOf( kod ) !== -1 ) {
			return { binlik: '.', ondalik: ',' };
		}
		if ( 'fr' === kod ) {
			return { binlik: ' ', ondalik: ',' };
		}
		return { binlik: ',', ondalik: '.' };
	}

	/* rma_ceviri_fiyat_sayi() ile aynı: kuruş varsa iki hane, tam sayıda yok. */
	function fiyatYazi( n ) {
		var f = parseFloat( n );
		if ( isNaN( f ) ) {
			f = 0;
		}
		var a     = fiyatAyraclar();
		var parca = Math.abs( f ).toFixed( 2 ).split( '.' );
		var tam   = parca[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, a.binlik );
		var metin = ( f < 0 ? '-' : '' ) + tam + a.ondalik + parca[ 1 ];
		var sifir = a.ondalik + '00';
		return metin.slice( -3 ) === sifir ? metin.slice( 0, -3 ) : metin;
	}

	function fiyatKalip() {
		var d = dil();
		if ( typeof qmoSepet !== 'undefined' && qmoSepet.para && qmoSepet.para.fiyat ) {
			var loc = qmoSepet.para.fiyat;
			if ( 'string' === typeof loc && loc.indexOf( '{n}' ) !== -1 ) {
				return loc;
			}
			if ( loc && 'string' === typeof loc[ d ] && loc[ d ].indexOf( '{n}' ) !== -1 ) {
				return loc[ d ];
			}
			if ( loc && 'string' === typeof loc.tr && loc.tr.indexOf( '{n}' ) !== -1 ) {
				return loc.tr;
			}
		}
		return '{n} ₺';
	}

	/* rma_ceviri_fiyat() — yaklasik()/KUR dokunulmaz. */
	function fiyatGoster( n ) {
		var kalip = fiyatKalip();
		if ( kalip.indexOf( '{n}' ) === -1 ) {
			kalip = '{n} ₺';
		}
		return kalip.replace( '{n}', fiyatYazi( n ) );
	}

	/* ---- UI referansları ---- */

	var bar     = document.getElementById( 'qmo-bar' );
	var badge   = document.getElementById( 'qmo-badge' );
	var barTot  = document.getElementById( 'qmo-bar-tot' );
	var ov      = document.getElementById( 'qmo-ov' );
	var dr      = document.getElementById( 'qmo-dr' );
	var list    = document.getElementById( 'qmo-list' );
	var tot     = document.getElementById( 'qmo-tot' );
	var yakEl   = document.getElementById( 'qmo-yak' );
	var toastEl = document.getElementById( 'qmo-toast' );
	var send    = document.getElementById( 'qmo-send' );

	function toast( m ) {
		toastEl.textContent = m;
		toastEl.classList.add( 'qmo-on' );
		clearTimeout( toastEl._t );
		toastEl._t = setTimeout( function () {
			toastEl.classList.remove( 'qmo-on' );
		}, 2200 );
	}

	/* ---- sayfa kaydırma kilidi ----
	   iOS Safari overflow:hidden'ı yok sayar: body position:fixed + top:-scrollY
	   ile sabitlenir, kapanışta konum aynen geri verilir. Çift çağrıya karşı
	   korumalı (ciz() boş sepette kapat() çağırır). */
	var kilitY = null;

	function kaydirmaKilitle() {
		if ( null !== kilitY ) {
			return;
		}
		kilitY = window.pageYOffset || document.documentElement.scrollTop || 0;
		var b = document.body.style;
		b.position = 'fixed';
		b.top = ( -kilitY ) + 'px';
		b.left = '0';
		b.right = '0';
		b.width = '100%';
	}

	function kaydirmaAc() {
		if ( null === kilitY ) {
			return;
		}
		var y = kilitY;
		kilitY = null;
		var b = document.body.style;
		b.position = '';
		b.top = '';
		b.left = '';
		b.right = '';
		b.width = '';
		var html = document.documentElement;
		var eski = html.style.scrollBehavior;
		html.style.scrollBehavior = 'auto';
		window.scrollTo( 0, y );
		html.style.scrollBehavior = eski;
	}

	function ac() {
		// Sepet başka betikten de yazılabilir (chatbot "Sepete Ekle");
		// çekmece her açılışta güncel durumdan çizilir.
		gorunum = oku().length ? 'sepet' : ( gecmisOku().length ? 'gecmis' : 'sepet' );
		ciz();
		kaydirmaKilitle();
		ov.classList.add( 'qmo-on' );
		dr.classList.add( 'qmo-on' );
	}

	function kapat() {
		ov.classList.remove( 'qmo-on' );
		dr.classList.remove( 'qmo-on' );
		kaydirmaAc();
	}

	function yaklasik( tl ) {
		var d = dil();
		var c = CUR[ d ];
		if ( ! c || ! KUR[ c[ 0 ] ] ) {
			return '';
		}
		return '~' + c[ 1 ] + ( tl * KUR[ c[ 0 ] ] ).toFixed( 2 );
	}

	/* ---- ürün detay MODALINA not + adet + sepete ekle bloğu ----
	   Kartlara dokunulmaz: kart içine buton enjekte etmek grid yerleşimini
	   bozup görselleri bulanıklaştırıyordu. Kart tıklanınca modal açılır,
	   ekleme orada yapılır. */

	/* ---- porsiyon & ekstra ----
	   Seçim arayüzü restoran-menu modülünde üretilir (RMA_Porsiyon::html /
	   RMA_Ekstra::html). Fiyatlar metinden ayrıştırılmaz: porsiyon farkı
	   data-fark, ekstra fiyatı data-fiyat niteliğinde SAYI olarak durur. */

	function porsiyonSecimi( body ) {
		var sec = body.querySelector( '[data-rma-porsiyon] input:checked' );
		if ( ! sec ) {
			return { ad: '', fark: 0 };
		}
		return {
			ad: sec.value || '',
			fark: parseFloat( sec.getAttribute( 'data-fark' ) ) || 0
		};
	}

	function ekstraSecimi( body ) {
		var secili = body.querySelectorAll( '[data-rma-ekstra] input:checked' );
		var out = [];
		Array.prototype.forEach.call( secili, function ( el ) {
			if ( out.length >= 10 ) {
				return;
			}
			out.push( {
				ad: el.value || '',
				fiyat: parseFloat( el.getAttribute( 'data-fiyat' ) ) || 0
			} );
		} );
		return out;
	}

	/* Aynı ürünün farklı porsiyon/ekstra kombinasyonu AYRI sepet satırıdır:
	   birleştirme anahtarı budur. */
	function imzaUret( pid, ad, porsiyon, ekstralar ) {
		var e = ekstralar.map( function ( x ) {
			return x.ad;
		} ).sort().join( '|' );
		return ( pid || ad ) + '::' + ( porsiyon || '' ) + '::' + e;
	}

	function satirImzasi( x ) {
		return imzaUret( x.pid, x.id, x.porsiyon || '', x.ekstralar || [] );
	}

	function ekstraToplami( ekstralar ) {
		return ( ekstralar || [] ).reduce( function ( t, x ) {
			return t + ( parseFloat( x.fiyat ) || 0 );
		}, 0 );
	}

	function modalEkle() {
		var eklendi = false;

		document.querySelectorAll( '.rma-modal-body:not([data-qmo])' ).forEach( function ( body ) {
			body.dataset.qmo = '1';

			// Tükendi veya servis saati dışındaki ürüne sepet bloğu basılmaz;
			// sunucu tarafı zaten keserdi, müşteriye hiç ekletmemek daha net.
			if ( body.getAttribute( 'data-siparis-kapali' ) === '1' ) {
				return;
			}

			var box = document.createElement( 'div' );
			box.className = 'qmo-md';

			var not = document.createElement( 'textarea' );
			not.className = 'qmo-not';
			not.maxLength = 200;
			not.placeholder = T( 'notPh' );

			var row = document.createElement( 'div' );
			row.className = 'qmo-md-row';

			var st = document.createElement( 'div' );
			st.className = 'qmo-st';
			var eksi = document.createElement( 'button' );
			eksi.type = 'button';
			eksi.textContent = '−';
			var adetEl = document.createElement( 'span' );
			adetEl.textContent = '1';
			var arti = document.createElement( 'button' );
			arti.type = 'button';
			arti.textContent = '+';
			st.appendChild( eksi );
			st.appendChild( adetEl );
			st.appendChild( arti );

			var ekle = document.createElement( 'button' );
			ekle.type = 'button';
			ekle.className = 'qmo-add';
			ekle.textContent = '+ ' + T( 'sepet' );

			row.appendChild( st );
			row.appendChild( ekle );
			box.appendChild( not );
			box.appendChild( row );

			/* Canlı tutar: porsiyon/ekstra/adet değişince modaldaki taban
			   fiyat (.rma-modal-price) sabit kalıyordu; müşteri ödeyeceği
			   tutarı ancak sepette görüyordu. Hesap, ekleme anındakiyle
			   aynı formüldür (taban + porsiyon farkı + ekstralar) × adet. */
			var ekleEtiket = ekle.textContent;
			function tutarGuncelle() {
				var tabanA = parseFloat( body.getAttribute( 'data-fiyat' ) );
				var tabanT = isNaN( tabanA ) ? fiyatSayi( fiyatMetni( body.querySelector( '.rma-modal-price' ) ) ) : tabanA;
				var p      = porsiyonSecimi( body );
				var e      = ekstraSecimi( body );
				var adetN  = parseInt( adetEl.textContent, 10 ) || 1;
				if ( ! tabanT || ( ! p.fark && ! e.length && adetN < 2 ) ) {
					ekle.textContent = ekleEtiket;
					return;
				}
				ekle.textContent = ekleEtiket + ' · ' + fiyatGoster( ( tabanT + p.fark + ekstraToplami( e ) ) * adetN );
			}
			body.addEventListener( 'change', function ( ev ) {
				if ( ev.target && ev.target.closest && ev.target.closest( '[data-rma-porsiyon], [data-rma-ekstra]' ) ) {
					tutarGuncelle();
				}
			} );

			eksi.addEventListener( 'click', function () {
				var v = parseInt( adetEl.textContent, 10 );
				if ( v > 1 ) {
					adetEl.textContent = v - 1;
					tutarGuncelle();
				}
			} );

			arti.addEventListener( 'click', function () {
				var v = parseInt( adetEl.textContent, 10 );
				if ( v < 20 ) {
					adetEl.textContent = v + 1;
					tutarGuncelle();
				}
			} );

			ekle.addEventListener( 'click', function ( ev ) {
				ev.preventDefault();
				ev.stopPropagation();

				var baslik = body.querySelector( '.rma-modal-title' );
				var ad     = baslik ? baslik.textContent.trim() : '';
				if ( ! ad ) {
					return;
				}

				// Taban fiyat önce data-fiyat'tan okunur (kampanya uygulanmış
				// SAYI); yoksa eski davranış: fiyat metnini ayrıştır.
				var tabanAttr = parseFloat( body.getAttribute( 'data-fiyat' ) );
				var fiyatEl   = body.querySelector( '.rma-modal-price' );
				var taban     = isNaN( tabanAttr ) ? fiyatSayi( fiyatMetni( fiyatEl ) ) : tabanAttr;

				var porsiyon  = porsiyonSecimi( body );
				var ekstralar = ekstraSecimi( body );
				var fy        = taban + porsiyon.fark + ekstraToplami( ekstralar );

				// Dış kapsayıcı: slider modalı .qrms-detail-box üretir;
				// ana menü modalı hâlâ .rma-modal-box. Görsel class'ı
				// (.rma-modal-img) AJAX içeriğinde değişmedi.
				var kutu    = body.closest( '.qrms-detail-box, .rma-modal-box' ) || document;
				var imgEl   = kutu.querySelector( '.rma-modal-img' );
				var im      = imgEl ? imgEl.src : '';

				var adet = parseInt( adetEl.textContent, 10 ) || 1;
				var pid  = parseInt( body.getAttribute( 'data-id' ), 10 ) || sonKartId || 0;
				var s    = oku();
				var imza = imzaUret( pid, ad, porsiyon.ad, ekstralar );
				var m    = s.filter( function ( x ) {
					return satirImzasi( x ) === imza;
				} )[ 0 ];

				if ( m ) {
					m.adet = Math.min( 20, m.adet + adet );
					if ( not.value ) {
						m.not = not.value;
					}
					if ( im ) {
						m.img = im;
					}
					if ( pid && ! m.pid ) {
						m.pid = pid;
					}
				} else {
					s.push( {
						id: ad,
						pid: pid,
						ad: ad,
						fiyat: fy,
						adet: adet,
						not: not.value || '',
						img: im,
						porsiyon: porsiyon.ad,
						ekstralar: ekstralar
					} );
				}

				yaz( s );
				analitikKuyrukla( 'cart_add', pid );

				ekle.classList.add( 'qmo-added' );
				ekle.textContent = '✓';
				setTimeout( function () {
					ekle.classList.remove( 'qmo-added' );
					ekle.textContent = '+ ' + T( 'sepet' );
				}, 1200 );

				toast( T( 'eklendi' ) );
			} );

			body.appendChild( box );
			eklendi = true;
		} );

		return eklendi;
	}

	function modalAcikMi() {
		// Dış kapsayıcı qrms-detail-* (slider); iç içerik hâlâ
		// .rma-modal-body. Ana menü modalının eski overlay/box adları da
		// durur — o şablon değişmedi.
		var m = document.querySelector( '.qrms-detail-overlay, .qrms-detail-box, .rma-modal-overlay, .rma-modal-box, .rma-modal-body' );
		if ( ! m ) {
			return false;
		}
		var r = m.getBoundingClientRect();
		return r.width > 0 && r.height > 0;
	}

	function barGizle( v ) {
		if ( ! bar ) {
			return;
		}
		// Sepette ürün varken çubuğu gizleme: modal açıkken de toplam
		// okunur ve çubuğa tıklanınca çekmece açılır. Boş sepet + modal
		// hâlâ gizler (alt sayfa modalı ile çakışmasın).
		if ( v && oku().length > 0 ) {
			v = false;
		}
		bar.classList.toggle( 'qmo-gizle', !! v );
	}

	/* Performans: sürekli DOM dinlemek yerine, ürün kartına dokununca modal
	   AJAX ile gelene kadar KISA süreli (max ~3 sn) yokla; gelince enjekte
	   et ve dur. Menü geçişleri etkilenmez.

	   Kullanıcı art arda farklı kartlara hızlıca tıklarsa önceki yoklama
	   ASLA temizlenmeden yenisi başlardı; aynı anda birden fazla interval
	   eşzamanlı çalışabiliyordu. Tek bir referans tutulup her çağrıda
	   öncekini temizlemek bu birikmeyi önler. */
	var modalYakalamaIv = null;

	function modaliYakala() {
		if ( modalYakalamaIv ) {
			clearInterval( modalYakalamaIv );
			modalYakalamaIv = null;
		}
		barGizle( true ); // Not yazarken sepet çubuğu rahatsız etmesin.
		var kalan = 30;
		modalYakalamaIv = setInterval( function () {
			if ( modalEkle() || --kalan <= 0 ) {
				clearInterval( modalYakalamaIv );
				modalYakalamaIv = null;
			}
		}, 100 );
	}

	// Menü modalı detayı basar basmaz (yoklamayı beklemeden) blok eklenir; yükseklik sabit kalır.
	document.addEventListener( 'rma:detay-basildi', modalEkle );

	/* ---- çekmece içeriğini çiz ---- */

	/**
	 * "Büyük · Ekstra: Sos, Ayran" — seçim yoksa boş string.
	 */
	function satirDetayi( x ) {
		var parca = [];

		if ( x.porsiyon ) {
			parca.push( x.porsiyon );
		}
		if ( x.ekstralar && x.ekstralar.length ) {
			parca.push( T( 'ekstra' ) + ': ' + x.ekstralar.map( function ( e ) {
				return e.ad;
			} ).join( ', ' ) );
		}

		return parca.join( ' · ' );
	}

	function satirCiz( x, i ) {
		var el = document.createElement( 'div' );
		el.className = 'qmo-it';

		var top = document.createElement( 'div' );
		top.className = 'qmo-it-top';

		if ( x.img ) {
			var img = document.createElement( 'img' );
			img.className = 'qmo-it-img';
			img.src = x.img;
			img.alt = '';
			img.loading = 'lazy';
			top.appendChild( img );
		}

		var ad = document.createElement( 'div' );
		ad.className = 'qmo-it-ad';
		ad.textContent = x.ad;

		// Porsiyon ve ekstralar ürün adının altında ikinci satırda görünür;
		// sepette hangi seçimle eklendiği kaybolmasın.
		var detay = satirDetayi( x );
		if ( detay ) {
			var kucuk = document.createElement( 'small' );
			kucuk.className = 'qmo-it-secim';
			kucuk.textContent = detay;
			ad.appendChild( document.createElement( 'br' ) );
			ad.appendChild( kucuk );
		}

		top.appendChild( ad );

		var st = document.createElement( 'div' );
		st.className = 'qmo-st';
		var eksi = document.createElement( 'button' );
		eksi.type = 'button';
		eksi.textContent = '−';
		var adetEl = document.createElement( 'span' );
		adetEl.textContent = x.adet;
		var arti = document.createElement( 'button' );
		arti.type = 'button';
		arti.textContent = '+';
		st.appendChild( eksi );
		st.appendChild( adetEl );
		st.appendChild( arti );
		top.appendChild( st );

		var fy = document.createElement( 'div' );
		fy.className = 'qmo-it-fy';
		fy.appendChild( document.createTextNode( fiyatGoster( x.fiyat * x.adet ) ) );
		var y2 = yaklasik( x.fiyat * x.adet );
		if ( y2 ) {
			fy.appendChild( document.createElement( 'br' ) );
			var small = document.createElement( 'small' );
			small.className = 'qmo-it-yak';
			small.textContent = y2;
			fy.appendChild( small );
		}
		top.appendChild( fy );

		var sil = document.createElement( 'button' );
		sil.type = 'button';
		sil.className = 'qmo-del';
		sil.setAttribute( 'aria-label', T( 'sil' ) );
		sil.textContent = '🗑';
		top.appendChild( sil );

		var not = document.createElement( 'textarea' );
		not.className = 'qmo-not';
		not.maxLength = 200;
		not.placeholder = T( 'notPh' );
		not.value = x.not || '';

		el.appendChild( top );
		el.appendChild( not );

		eksi.addEventListener( 'click', function () {
			var v = oku();
			if ( ! v[ i ] ) {
				return;
			}
			analitikKuyrukla( 'cart_remove', v[ i ].pid );
			if ( v[ i ].adet > 1 ) {
				v[ i ].adet--;
			} else {
				v.splice( i, 1 );
			}
			yaz( v );
		} );

		arti.addEventListener( 'click', function () {
			var v = oku();
			if ( ! v[ i ] ) {
				return;
			}
			v[ i ].adet = Math.min( 20, v[ i ].adet + 1 );
			yaz( v );
			analitikKuyrukla( 'cart_add', v[ i ].pid );
		} );

		sil.addEventListener( 'click', function () {
			var v = oku();
			if ( v[ i ] ) {
				analitikKuyrukla( 'cart_remove', v[ i ].pid );
			}
			v.splice( i, 1 );
			yaz( v );
		} );

		not.addEventListener( 'input', function ( ev ) {
			var v = oku();
			if ( ! v[ i ] ) {
				return;
			}
			v[ i ].not = ev.target.value;
			// Yeniden çizmeden kaydet: yazarken imleç kaybolmasın.
			kaydet( v );
		} );

		return el;
	}

	/* Sepet çubuğu (hap): adet rozeti + toplam. Tek çizim yeri; ciz() ve
	   chatbot'un "qmo:sepet-degisti" olayı bunu kullanır. Adet artınca tek
	   seferlik büyüme animasyonu (CSS prefers-reduced-motion'da kapatır). */
	var sonAdet = -1; // -1: ilk çizimde (sayfa yükü) animasyon yok

	function barCiz( n, t ) {
		var gecmis = n > 0 ? 0 : gecmisOku().length;
		badge.textContent = n > 0 ? n : gecmis;
		barTot.textContent = n > 0 ? fiyatGoster( t ) : T( 'siparislerim' );
		bar.setAttribute( 'aria-label', n > 0 ? T( 'ac' ) : T( 'siparislerim' ) );
		var sub = document.getElementById( 'qmo-dr-sub' );
		if ( sub ) {
			sub.textContent = n + ' ' + T( 'urun' );
		}
		bar.classList.toggle( 'qmo-on', n > 0 || gecmis > 0 );
		if ( n > 0 || gecmis > 0 ) {
			barGizle( false );
			if ( n > sonAdet && sonAdet >= 0 ) {
				bar.classList.remove( 'qmo-buyu' );
				void bar.offsetWidth;
				bar.classList.add( 'qmo-buyu' );
			}
		}
		sonAdet = n;
		barKonumla();
	}

	/* Hap chatbot düğmesinin üstüne binmesin: aynı köşeye düşerse düğmenin
	   hemen üstüne istiflenir, çakışma yoksa CSS konumu geçerlidir. */
	function barKonumla() {
		if ( ! bar.classList.contains( 'qmo-on' ) ) {
			return;
		}
		bar.style.bottom = '';
		var hedef = document.querySelector( '.gemini-chat-toggle-btn' );
		if ( ! hedef ) {
			return;
		}
		var h = hedef.getBoundingClientRect();
		if ( ! h.width || ! h.height ) {
			return;
		}
		var b = bar.getBoundingClientRect();
		if ( b.left < h.right && b.right > h.left && b.top < h.bottom && b.bottom > h.top ) {
			bar.style.bottom = Math.ceil( window.innerHeight - h.top + 8 ) + 'px';
		}
	}

	window.addEventListener( 'resize', barKonumla );

	function barYenile() {
		var n = 0;
		var t = 0;
		oku().forEach( function ( x ) {
			n += x.adet;
			t += x.adet * x.fiyat;
		} );
		barCiz( n, t );
		if ( 0 === n && 'sepet' === gorunum ) {
			kapat();
		}
	}

	window.addEventListener( 'qmo:sepet-degisti', barYenile );

	/* Sipariş onayı ("onay": yalnız az önce giden) ve "Siparişlerim" ("gecmis": tümü). */
	function siparislerCiz() {
		var g = gecmisOku();
		if ( 'onay' === gorunum ) {
			g = g.slice( 0, 1 );
		}
		document.getElementById( 'qmo-dr-title' ).textContent = T( 'onay' === gorunum ? 'alindi' : 'siparislerim' );
		var alt = document.getElementById( 'qmo-dr-sub' );
		if ( alt ) {
			alt.textContent = T( 'alindiAlt' );
		}

		list.textContent = '';
		g.forEach( function ( sip ) {
			var kutu = document.createElement( 'div' );
			kutu.className = 'qmo-sip';
			var saat = new Date( sip.z );
			var bas  = document.createElement( 'div' );
			bas.className = 'qmo-sip-b';
			bas.textContent = ( '0' + saat.getHours() ).slice( -2 ) + ':' + ( '0' + saat.getMinutes() ).slice( -2 );
			kutu.appendChild( bas );

			var toplam = 0;
			sip.u.forEach( function ( x ) {
				toplam += x.t;
				kutu.appendChild( sipSatir( x.adet + ' × ' + x.ad, fiyatGoster( x.t ), 'qmo-sip-s' ) );
			} );
			kutu.appendChild( sipSatir( T( 'toplam' ), fiyatGoster( toplam ), 'qmo-sip-s qmo-sip-t' ) );
			list.appendChild( kutu );
		} );

		var don = document.createElement( 'button' );
		don.type = 'button';
		don.className = 'qmo-send';
		don.textContent = T( 'menuye' );
		don.addEventListener( 'click', kapat );
		list.appendChild( don );
	}

	function sipSatir( sol, sag, sinif ) {
		var d = document.createElement( 'div' );
		d.className = sinif;
		var a = document.createElement( 'span' );
		var b = document.createElement( 'span' );
		a.textContent = sol;
		b.textContent = sag;
		d.appendChild( a );
		d.appendChild( b );
		return d;
	}

	function ciz() {
		var s = oku();
		var n = 0;
		var t = 0;

		s.forEach( function ( x ) {
			n += x.adet;
			t += x.adet * x.fiyat;
		} );

		barCiz( n, t );
		document.getElementById( 'qmo-dr-title' ).textContent = T( 'sepetiniz' );
		document.getElementById( 'qmo-t-top' ).textContent = T( 'toplam' );
		document.getElementById( 'qmo-tl-not' ).textContent = T( 'tl' );
		send.textContent = T( 'gonder' );
		var cekmece = document.getElementById( 'qmo-dr' );
		if ( cekmece ) {
			cekmece.setAttribute( 'aria-label', T( 'sepet' ) );
		}
		var kapatBtn = document.getElementById( 'qmo-x' );
		if ( kapatBtn ) {
			kapatBtn.setAttribute( 'aria-label', T( 'kapat' ) );
		}

		if ( 0 === n && 'sepet' === gorunum ) {
			kapat();
		}
		dr.classList.toggle( 'qmo-dr--onay', 'sepet' !== gorunum );
		if ( 'sepet' !== gorunum ) {
			siparislerCiz();
			return;
		}

		tot.textContent = fiyatGoster( t );
		yakEl.textContent = yaklasik( t );

		list.textContent = '';
		if ( ! s.length ) {
			var bos = document.createElement( 'div' );
			bos.className = 'qmo-empty';
			bos.textContent = T( 'bos' );
			list.appendChild( bos );
			return;
		}

		s.forEach( function ( x, i ) {
			list.appendChild( satirCiz( x, i ) );
		} );

		upsellCiz( s );
	}

	/* ---- akıllı upsell: "Yanına ekleyin" ----
	   Öneriler sunucudan (yönetici kuralları + ağırlık) gelir; sepet içeriği
	   değişmedikçe yeniden istenmez. Ağ hatasında kart sessizce gizlenir. */

	var upsCache = {};
	var upsIstek = '';

	function upsellCiz( s ) {
		if ( ! qmoSepet || ! qmoSepet.ajaxUrl || ! qmoSepet.nonce ) {
			return;
		}
		var idler = s.map( function ( x ) {
			return x.pid;
		} ).filter( Boolean ).sort( function ( a, b ) {
			return a - b;
		} );
		if ( ! idler.length ) {
			return;
		}
		var anahtar = idler.join( ',' );

		if ( upsCache[ anahtar ] ) {
			upsellKartiBas( upsCache[ anahtar ] );
			return;
		}
		if ( upsIstek === anahtar ) {
			return;
		}
		upsIstek = anahtar;

		var fd = new FormData();
		fd.append( 'action', 'qmo_sepet_upsell' );
		fd.append( 'nonce', qmoSepet.nonce );
		fd.append( 'pids', anahtar );
		fetch( qmoSepet.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( j ) {
				upsIstek = '';
				var o = ( j && j.success && j.data && Array.isArray( j.data.oneriler ) ) ? j.data.oneriler : [];
				upsCache[ anahtar ] = o;
				upsellKartiBas( o );
			} )
			.catch( function () {
				upsIstek = '';
			} );
	}

	function upsellKartiBas( oneriler ) {
		var eski = list.querySelector( '.qmo-ups' );
		if ( eski ) {
			eski.remove();
		}
		var sepettekiler = {};
		oku().forEach( function ( x ) {
			if ( x.pid ) {
				sepettekiler[ x.pid ] = true;
			}
		} );
		var gosterilecek = oneriler.filter( function ( o ) {
			return ! sepettekiler[ o.pid ];
		} );
		if ( ! gosterilecek.length || ! list.children.length ) {
			return;
		}

		var kutu = document.createElement( 'section' );
		kutu.className = 'qmo-ups';
		kutu.setAttribute( 'aria-label', T( 'yanina' ) );
		var bas = document.createElement( 'h4' );
		bas.className = 'qmo-ups-t';
		bas.textContent = T( 'yanina' );
		kutu.appendChild( bas );

		gosterilecek.forEach( function ( o ) {
			var kart = document.createElement( 'div' );
			kart.className = 'qmo-ups-c';
			if ( o.img ) {
				var im = document.createElement( 'img' );
				im.src = o.img;
				im.alt = '';
				im.loading = 'lazy';
				kart.appendChild( im );
			}
			var ad = document.createElement( 'span' );
			ad.className = 'qmo-ups-n';
			ad.textContent = o.ad;
			var fy = document.createElement( 'span' );
			fy.className = 'qmo-ups-p';
			fy.textContent = fiyatGoster( o.fiyat );
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'qmo-ups-b';
			btn.textContent = '+';
			btn.setAttribute( 'aria-label', T( 'ekleBtn' ) + ': ' + o.ad );
			btn.addEventListener( 'click', function () {
				var s = oku();
				s.push( { id: o.ad, pid: o.pid, ad: o.ad, fiyat: o.fiyat, adet: 1, not: '', img: o.img || '', porsiyon: '', ekstralar: [] } );
				yaz( s );
				analitikKuyrukla( 'cart_add', o.pid );
				toast( T( 'eklendi' ) );
			} );
			var metinKutu = document.createElement( 'div' );
			metinKutu.className = 'qmo-ups-m';
			metinKutu.appendChild( ad );
			metinKutu.appendChild( fy );
			kart.appendChild( metinKutu );
			kart.appendChild( btn );
			kutu.appendChild( kart );
		} );
		list.appendChild( kutu );
	}

	/* ---- siparişi gönder ---- */

	function gonder() {
		var s = oku();
		if ( ! s.length ) {
			return;
		}

		if ( ! siparisIdempotencyKey ) {
			siparisIdempotencyKey = yeniIdempotencyKey();
		}

		analitikGonder();
		send.disabled = true;

		// Önbellekli sayfada nonce/oturum tazelenene kadar bekle (taze-anahtar.js).
		( window.qmoTazeHazir || Promise.resolve() ).then( function () {
			return fetch( qmoSepet.endpoint, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': qmoSepet.restNonce,
					'Idempotency-Key': siparisIdempotencyKey
				},
				credentials: 'same-origin',
				body: JSON.stringify( {
					dil: dil(),
					// Porsiyon ürün adının parçasıdır. Extra adları mutfak
					// notunun başına yazılır ve ayrıca isim listesi olarak
					// gider; sipariş ucu katalog fiyatını yeniden hesaplar,
					// istemci extra tutarına güvenmez.
					items: s.map( function ( x ) {
						var ad  = x.porsiyon ? x.ad + ' (' + x.porsiyon + ')' : x.ad;
						var not = x.not || '';
						var extraAdlar = ( x.ekstralar || [] ).map( function ( e ) {
							return e && e.ad ? String( e.ad ) : '';
						} ).filter( Boolean );

						if ( extraAdlar.length ) {
							var ek = T( 'ekstra' ) + ': ' + extraAdlar.join( ', ' );
							not = not ? ek + ' — ' + not : ek;
						}

						return {
							urunAdi: ad,
							adet: x.adet,
							not: not.slice( 0, 200 ),
							itemId: x.pid || 0,
							ekstralar: extraAdlar
						};
					} )
				} )
			} );
		} ).then( function ( r ) {
			return r.json().catch( function () {
				return { success: false };
			} );
		} ).then( function ( res ) {
			send.disabled = false;
			if ( res && res.success ) {
				siparisIdempotencyKey = '';
				// 2 sn'lik balon yerine kalıcı onay: müşteri siparişin gittiğini
				// kaçırıp ikinci kez göndermesin.
				gecmiseYaz( s );
				gorunum = 'onay';
				yaz( [] );
				toast( T( 'gonderildi' ) );
				return;
			}
			toast( ( res && res.msg ) ? res.msg : T( 'hata' ) );
		} ).catch( function () {
			send.disabled = false;
			toast( T( 'hata' ) );
		} );
	}

	/* ---- bağla ---- */

	bar.addEventListener( 'click', ac );
	bar.addEventListener( 'keydown', function ( e ) {
		if ( 'Enter' === e.key || ' ' === e.key ) {
			e.preventDefault();
			ac();
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && dr.classList.contains( 'qmo-on' ) ) {
			kapat();
		}
	} );
	ov.addEventListener( 'click', kapat );
	document.getElementById( 'qmo-x' ).addEventListener( 'click', kapat );
	send.addEventListener( 'click', gonder );

	document.addEventListener( 'click', function ( e ) {
		// Ana menü .rma-card; slider .qmo-slider-product.
		var kart = e.target.closest ? e.target.closest( '.rma-card, .qmo-slider-product' ) : null;
		if ( kart ) {
			sonKartId = parseInt( kart.getAttribute( 'data-id' ), 10 ) || 0;
			modaliYakala();
		}
	}, true );

	window.addEventListener( 'pagehide', analitikGonder );
	document.addEventListener( 'visibilitychange', function () {
		if ( document.visibilityState === 'hidden' ) {
			analitikGonder();
		}
	} );

	// Modal kapandığında çubuğu geri getir (yalnızca gizliyken çalışır).
	// Açıkken de yokla: slider AJAX'ı .qrms-detail-inner'a .rma-modal-body
	// basınca modalEkle o elemanı bulsun.
	// Sekme arka plandayken (visibilitychange 'hidden') yoklama atlanır —
	// müşteri sekmeyi uzun süre açık bıraktığında gereksiz CPU/pil tüketimi
	// olmasın; sekme öne gelince kaldığı yerden devam eder.
	setInterval( function () {
		if ( 'hidden' === document.visibilityState ) {
			return;
		}
		if ( modalAcikMi() ) {
			modalEkle();
		}
		if ( bar && bar.classList.contains( 'qmo-gizle' ) && ! modalAcikMi() ) {
			barGizle( false );
		}
	}, 400 );

	modalEkle();
	ciz();
}() );
