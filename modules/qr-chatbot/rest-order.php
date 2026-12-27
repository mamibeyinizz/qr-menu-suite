<?php
/**
 * REST: POST /wp-json/qrservis/v1/order — müşteri siparişi.
 *
 * Girdi (JSON): { items:[{urunAdi, adet, not, itemId, ekstralar?}], dil }
 * Masa CLIENT'TAN ALINMAZ; doğrulanmış HMAC oturum cookie'sinden okunur.
 * İstemci birim fiyatı yok sayılır; extra adları katalogdan yeniden fiyatlanır.
 *
 * @package QR_Menu_Official
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', 'qmo_rest_order_kaydet' );

/**
 * Rotayı kaydet.
 */
if ( ! function_exists( 'qmo_rest_order_kaydet' ) ) {
	function qmo_rest_order_kaydet() {
		register_rest_route(
			'qrservis/v1',
			'/order',
			array(
				'methods'             => 'POST',
				'callback'            => 'qmo_rest_order',
				// Yetki içeride: HMAC masa oturumu + nonce.
				'permission_callback' => '__return_true',
			)
		);
	}
}

/**
 * Tek bir notu Gemini ile Türkçeye çevir.
 * Hata/timeout → orijinal metin + hata bayrağı.
 *
 * $api_key ve $model bilinçli olarak dışarıdan alınabilir: bu fonksiyon,
 * veritabanı bağlantısı BIRAKILMIŞ hâlde bir döngü içinde çağrılır
 * (bkz. qmo_order_ceviri_tamamla). O sırada get_option() bir sorgu açmak
 * zorunda kalırsa sessizce false döner ve çeviri sebepsiz yere hataya
 * düşerdi; çağıran ikisini de bağlantı açıkken çözüp buraya geçirir.
 *
 * @param string      $not     Müşteri notu.
 * @param string      $dil     Notun dili (bilgi amaçlı).
 * @param string|null $api_key Önceden çözülmüş Gemini anahtarı.
 * @param string|null $model   Önceden çözülmüş model adı.
 * @param float       $timeout Zaman aşımı (sn); varsayılan 20.
 * @return array{notTr:string,hata:bool}
 */
if ( ! function_exists( 'qmo_not_cevir' ) ) {
	function qmo_not_cevir( $not, $dil, $api_key = null, $model = null, $timeout = 20 ) {
		unset( $dil ); // Dil algılamasına güvenilmez; not boş değilse daima çevrilir.

		$not = trim( (string) $not );
		if ( '' === $not ) {
			return array(
				'notTr' => $not,
				'hata'  => false,
			);
		}

		if ( null === $api_key ) {
			$api_key = get_option( 'gemini_api_key' );
		}
		if ( ! $api_key ) {
			return array(
				'notTr' => $not,
				'hata'  => true,
			);
		}

		if ( null === $model || '' === $model ) {
			$model = qmo_gemini_model();
		}

		$url  = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . rawurlencode( $api_key );
		$body = array(
			'contents'          => array( array( 'parts' => array( array( 'text' => $not ) ) ) ),
			'systemInstruction' => array(
				'parts' => array(
					array(
						'text' => 'Sen bir restoran sipariş notu çevirmenisin. Sana verilen müşteri notunu Türkçeye çevir. SADECE çeviriyi döndür; açıklama, tırnak, ek metin yazma. Not zaten Türkçeyse aynen döndür.',
					),
				),
			),
		);

		$resp = wp_remote_post(
			$url,
			array(
				'timeout' => (float) $timeout,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return array(
				'notTr' => $not,
				'hata'  => true,
			);
		}

		$data = json_decode( wp_remote_retrieve_body( $resp ), true );
		$txt  = trim( $data['candidates'][0]['content']['parts'][0]['text'] ?? '' );
		if ( '' === $txt ) {
			return array(
				'notTr' => $not,
				'hata'  => true,
			);
		}

		return array(
			'notTr' => $txt,
			'hata'  => false,
		);
	}
}

/**
 * Servis hesabısız yol: notları createQrOrder'dan ÖNCE çevirir (notTr olarak gider).
 *
 * Bütün notlar için TEK süre bütçesi vardır (varsayılan 3 sn, `qmo_siparis_ceviri_butce`
 * filtresi, en çok 20 sn = eski not başı zaman aşımı); her istek kalan bütçeyle sınırlanır.
 * Bütçe biterse ya da çeviri hata/zaman aşımı verirse o not için notTr gönderilmez
 * (sunucu notOrijinal'i yazar); sipariş bekletilmez. Aynı not bir kez çevrilir.
 *
 * @param array  $temiz Temiz kalemler.
 * @param string $dil   Not dili.
 * @return array<int,string> Kalem sırası → Türkçe not (yalnız başarılılar).
 */
if ( ! function_exists( 'qmo_siparis_notlari_cevir' ) ) {
	function qmo_siparis_notlari_cevir( array $temiz, $dil ) {
		$notlar = array();
		foreach ( array_values( $temiz ) as $i => $it ) {
			$n = isset( $it['not'] ) ? trim( (string) $it['not'] ) : '';
			if ( '' !== $n ) {
				$notlar[ $i ] = $n;
			}
		}
		// Varsayılan 3 sn; filtre ne verirse versin toplam istek bütçesini aşamaz.
		$butce = max( 0.0, min( 20.0, (float) apply_filters( 'qmo_siparis_ceviri_butce', 3 ) ) );
		$butce = min( $butce, RMA_Siparis_Akisi::kalan() - 1.0 );
		if ( empty( $notlar ) || $butce <= 0 ) {
			return array();
		}
		$api_key = get_option( 'gemini_api_key' );
		if ( ! $api_key ) {
			return array(); // Anahtar yok: istek atılmaz, notOrijinal gider.
		}
		$model = qmo_gemini_model();

		$db_kapali = qmo_db_serbest_birak();
		$bitis     = microtime( true ) + $butce;
		$bellek    = array();
		$cikti     = array();
		foreach ( $notlar as $i => $n ) {
			if ( ! array_key_exists( $n, $bellek ) ) {
				$kalan = $bitis - microtime( true );
				if ( $kalan < 0.5 ) {
					break; // Bütçe bitti: kalan notlar çevrilmeden gider.
				}
				$c          = qmo_not_cevir( $n, $dil, $api_key, $model, min( 20.0, $kalan ) );
				$bellek[ $n ] = $c['hata'] ? null : (string) $c['notTr'];
			}
			if ( null !== $bellek[ $n ] && '' !== $bellek[ $n ] ) {
				$cikti[ $i ] = $bellek[ $n ];
			}
		}
		qmo_db_geri_baglan( $db_kapali );

		return $cikti;
	}
}

/**
 * Servis hesabısız sipariş ('anahtar' modu + sipariş akışı açık).
 *
 * `calls`'a servis hesabıyla yazım YOK: çeviri → createQrOrder (callId'siz, eşzamanlı) →
 * dönen callId saklanır → analitik. Başarısızlıkta masaya garson çağrısı (createCall)
 * yedeklenir, müşteriye mevcut genel hata döner.
 *
 * @param string $masa       Masa.
 * @param array  $temiz      Temiz kalemler.
 * @param string $dil        Not dili.
 * @param string $order_id   WP sipariş kimliği.
 * @param string $session_id Analitik oturum.
 * @return array{success:bool,msg:string,http:int}
 */
if ( ! function_exists( 'qmo_siparis_sunucu_yolu' ) ) {
	function qmo_siparis_sunucu_yolu( $masa, array $temiz, $dil, $order_id, $session_id ) {
		// Müşteri sayfayı kapatsa da sipariş ve yedek tamamlansın; PHP süre sınırı mümkünse
		// genişletilir (paylaşımlı hostingte başarısız olabilir: sessiz). Asıl koruma son tarihtir.
		if ( function_exists( 'ignore_user_abort' ) ) {
			ignore_user_abort( true );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 40 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		RMA_Siparis_Akisi::sure_baslat();

		$t0        = microtime( true );
		$not_trler = qmo_siparis_notlari_cevir( $temiz, $dil );
		$t1        = microtime( true );
		$r         = RMA_Siparis_Akisi::sunucu_siparisi( $order_id, $masa, $temiz, $not_trler, $dil );

		if ( ! $r['ok'] && 401 !== $r['kod'] ) {
			RMA_Siparis_Akisi::garson_yedegi( $masa, $order_id ); // 401: aynı QR anahtarı createCall'da da reddedilir.
		}
		/**
		 * Süre ölçümü (ms): çeviri ve createQrOrder (+ kurtarma, yedek dahil, tümü sonunda).
		 *
		 * @param int   $ceviri_ms Çeviri.
		 * @param int   $istek_ms  createQrOrder + kurtarma + garson yedeği.
		 * @param array $r         ok, kod, kalan_ms (kalan bütçe), atlanan (bütçe yüzünden atlanan adımlar: siparis|kurtarma|yedek). Sır yok.
		 */
		do_action(
			'qmo_siparis_sure',
			(int) round( ( $t1 - $t0 ) * 1000 ),
			(int) round( ( microtime( true ) - $t1 ) * 1000 ),
			array(
				'ok'       => $r['ok'],
				'kod'      => $r['kod'],
				'kalan_ms' => (int) round( RMA_Siparis_Akisi::kalan() * 1000 ),
				'atlanan'  => RMA_Siparis_Akisi::atlananlar(),
			)
		);

		$neden = '';
		if ( ! $r['ok'] ) {
			$neden = 'akis-kapali' === $r['sunucu_kod'] ? 'akis_kapali' : ( 0 === $r['kod'] ? 'unconfirmed' : 'not_created' );
		}
		qmo_analitik_siparis_yaz(
			$r['ok'] ? 'order_sent' : 'order_failed',
			$masa,
			$temiz,
			array(
				'order_id'        => $order_id,
				'session_id'      => $session_id,
				'reason'          => $neden,
				'firestore_items' => qmo_siparis_firestore_items_from_temiz( $temiz ),
			)
		);

		if ( ! $r['ok'] ) {
			qmo_log_critical(
				'QR order (createQrOrder) failed',
				array(
					'order_id'   => $order_id,
					'session_id' => $session_id,
					'masa'       => $masa,
					'code'       => (string) $r['kod'],
					'error'      => $r['sunucu_kod'],
				)
			);
			return array(
				'success' => false,
				'msg'     => qmo_ceviri_chat( __( 'Sipariş iletilemedi, lütfen garsona bildirin.', 'qrms' ) ),
				'http'    => 500,
			);
		}

		return array(
			'success' => true,
			'msg'     => '',
			'http'    => 200,
		);
	}
}

/**
 * Sipariş ucu.
 *
 * @param WP_REST_Request $req İstek.
 * @return WP_REST_Response
 */
if ( ! function_exists( 'qmo_rest_order' ) ) {
	function qmo_rest_order( WP_REST_Request $req ) {

		// 0) Nonce — cookie tarayıcı tarafından otomatik gönderildiği için
		//    tek başına oturum kontrolü CSRF'e açık kalırdı.
		$nonce = $req->get_header( 'x_wp_nonce' );
		if ( ! $nonce ) {
			$nonce = (string) $req->get_param( '_wpnonce' );
		}
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'kod'     => 'nonce',
					'msg'     => qmo_ceviri_chat( __( 'Güvenlik doğrulaması başarısız. Lütfen sayfayı yenileyin.', 'qrms' ) ),
				),
				403
			);
		}

		// 1) HMAC masa oturumu.
		$sess = qmo_oturum();
		if ( ! $sess ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'kod'     => 'oturum_bitti',
					'msg'     => qmo_ceviri_chat( __( 'Oturum süreniz doldu. Devam etmek için masadaki QR kodu tekrar okutun.', 'qrms' ) ),
				),
				403
			);
		}
		$masa = (string) $sess['masa'];

		// Oturumu tazele (idle sayacı sıfırlansın).
		qmo_cookie_yaz( QMO_Oturum::token_uret( $sess['masa'], $sess['issued'] ) );

		// 2) Girdi + Firestore yazımı (chatbot ucu da aynı işlevi kullanır).
		$session_id = function_exists( 'qmo_masa_session_id' ) ? qmo_masa_session_id( $sess ) : '';
		$idem_key   = $req->get_header( 'idempotency_key' );
		if ( ! is_string( $idem_key ) || '' === trim( $idem_key ) ) {
			$idem_key = $req->get_header( 'Idempotency-Key' );
		}
		$sonuc      = qmo_siparis_isle(
			$masa,
			$req->get_param( 'items' ),
			$req->get_param( 'dil' ),
			$session_id,
			is_string( $idem_key ) ? $idem_key : ''
		);

		return new WP_REST_Response(
			array(
				'success' => $sonuc['success'],
				'msg'     => $sonuc['msg'],
			),
			$sonuc['http']
		);
	}
}

/**
 * Sipariş kalemini menüdeki gerçek ürüne çözer.
 *
 * GÜVENLİK: `urunAdi` istemciden gelir ve sipariş uçlarına doğrudan POST
 * atılabilir (modelin akışta olması gerekmez). Ad doğrulanmadan mutfak
 * fişine basılırsa menüde hiç bulunmayan, personeli yanıltacak serbest bir
 * metin ("İKRAM — ödemesi alındı") sipariş olarak düşer. Bu yüzden her kalem
 * YAYINLANMIŞ bir `rma_menu_item` kaydına çözülür ve fişe yazılacak ad
 * istemciden değil `get_the_title()`'dan okunur.
 *
 * Porsiyon eki ürün adının parçasıdır ("Lahmacun (Büyük)"); ek, yalnızca o
 * ürünün gerçek porsiyon listesinde varsa korunur, uydurulmuş ek düşürülür.
 *
 * @param array $kalem Ham kalem (itemId/item_id ve/veya urunAdi).
 * @return array{id:int,ad:string}|null Çözülemezse null.
 */
if ( ! function_exists( 'qmo_siparis_kalem_coz' ) ) {
	function qmo_siparis_kalem_coz( $kalem ) {
		if ( ! is_array( $kalem ) || ! post_type_exists( 'rma_menu_item' ) ) {
			return null;
		}

		$ad = isset( $kalem['urunAdi'] ) ? sanitize_text_field( (string) $kalem['urunAdi'] ) : '';

		// Porsiyon ekini ayır: "Lahmacun (Büyük)" → taban + "Büyük".
		$taban    = $ad;
		$porsiyon = '';
		if ( preg_match( '/^(.*?)\s*\(([^()]*)\)\s*$/u', $ad, $eslesme ) ) {
			$taban    = trim( $eslesme[1] );
			$porsiyon = trim( $eslesme[2] );
		}

		$id = isset( $kalem['itemId'] ) ? absint( $kalem['itemId'] ) : 0;
		if ( $id < 1 && isset( $kalem['item_id'] ) ) {
			$id = absint( $kalem['item_id'] );
		}

		if ( $id > 0 && ( 'rma_menu_item' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) ) {
			$id = 0;
		}

		// ID yoksa/geçersizse ada göre çöz. Önce tam ad, sonra porsiyonsuz
		// taban denenir; ikisi de yayınlanmış ürün değilse kalem reddedilir.
		if ( $id < 1 ) {
			foreach ( array_unique( array_filter( array( $ad, $taban ) ) ) as $aday ) {
				$sorgu = new WP_Query(
					array(
						'post_type'              => 'rma_menu_item',
						'post_status'            => 'publish',
						'title'                  => $aday,
						'posts_per_page'         => 1,
						'fields'                 => 'ids',
						'no_found_rows'          => true,
						'ignore_sticky_posts'    => true,
						'update_post_meta_cache' => false,
						'update_post_term_cache' => false,
					)
				);

				if ( ! empty( $sorgu->posts ) ) {
					$id = (int) $sorgu->posts[0];
					if ( $aday === $ad && $ad !== $taban ) {
						// Ürünün kendi adı parantez içeriyormuş; ek porsiyon değil.
						$porsiyon = '';
					}
					break;
				}
			}
		}

		if ( $id < 1 ) {
			return null;
		}

		$baslik = (string) get_the_title( $id );

		// Porsiyon ekini ürünün GERÇEK porsiyon listesine karşı doğrula.
		if ( '' !== $porsiyon ) {
			$gecerli = false;

			if ( class_exists( 'RMA_Porsiyon' ) ) {
				foreach ( (array) RMA_Porsiyon::gosterim_listesi( $id ) as $satir ) {
					$satir_ad = isset( $satir['ad'] ) ? (string) $satir['ad'] : '';
					if ( '' !== $satir_ad && 0 === strcasecmp( $satir_ad, $porsiyon ) ) {
						$porsiyon = $satir_ad;
						$gecerli  = true;
						break;
					}
				}
			}

			if ( ! $gecerli ) {
				$porsiyon = '';
			}
		}

		return array(
			'id' => $id,
			'ad' => '' !== $porsiyon ? $baslik . ' (' . $porsiyon . ')' : $baslik,
		);
	}
}

/**
 * Sipariş anındaki sunucu birim fiyatı (kampanya + kombin taban + porsiyon farkı + katalog ekstraları).
 *
 * İstemci birim fiyatına güvenilmez. Extra adları ürün kataloğuna karşı
 * doğrulanır; uydurma extra ve istemcinin gönderdiği extra tutarı yok sayılır.
 *
 * @param int    $item_id        Ürün ID.
 * @param string $urun_adi       Kalem adı (porsiyon eki parantez içinde olabilir).
 * @param mixed  $ekstra_adlari  Extra ad listesi (isteğe bağlı).
 * @return float|null
 */
if ( ! function_exists( 'qmo_siparis_kalem_unit_price' ) ) {
	function qmo_siparis_kalem_unit_price( $item_id, $urun_adi, $ekstra_adlari = array() ) {
		$item_id = absint( $item_id );
		if ( $item_id < 1 || ! class_exists( 'RMA_Kampanya' ) ) {
			return null;
		}

		$bilgi = RMA_Kampanya::fiyat_bilgisi( $item_id );
		if ( $bilgi['aktif'] && null !== $bilgi['yeni'] ) {
			$birim = (float) $bilgi['yeni'];
		} elseif ( null !== $bilgi['orijinal'] ) {
			$birim = (float) $bilgi['orijinal'];
		} elseif ( is_numeric( $bilgi['ham'] ) ) {
			$birim = (float) $bilgi['ham'];
		} else {
			return null;
		}

		$porsiyon = '';
		$ad       = (string) $urun_adi;
		if ( preg_match( '/^(.*?)\s*\(([^()]*)\)\s*$/u', $ad, $eslesme ) ) {
			$porsiyon = trim( $eslesme[2] );
		}

		if ( '' !== $porsiyon && class_exists( 'RMA_Porsiyon' ) ) {
			foreach ( (array) RMA_Porsiyon::gosterim_listesi( $item_id ) as $satir ) {
				$satir_ad = isset( $satir['ad'] ) ? (string) $satir['ad'] : '';
				if ( '' !== $satir_ad && 0 === strcasecmp( $satir_ad, $porsiyon ) ) {
					$birim += (float) ( $satir['fark'] ?? 0 );
					break;
				}
			}
		}

		if ( class_exists( 'RMA_Ekstra' ) ) {
			$birim += RMA_Ekstra::secim_toplami( $item_id, $ekstra_adlari );
		}

		return max( 0.0, $birim );
	}
}

/**
 * Sipariş kaleminden extra adlarını toplar (JSON alan + not öneki).
 *
 * @param array $kalem Ham kalem.
 * @return string[]
 */
if ( ! function_exists( 'qmo_siparis_ekstra_adlari' ) ) {
	function qmo_siparis_ekstra_adlari( $kalem ) {
		$adlar = array();

		if ( ! is_array( $kalem ) ) {
			return $adlar;
		}

		if ( isset( $kalem['ekstralar'] ) && is_array( $kalem['ekstralar'] ) ) {
			foreach ( $kalem['ekstralar'] as $satir ) {
				if ( is_array( $satir ) ) {
					$ad = isset( $satir['ad'] ) ? (string) $satir['ad'] : '';
				} else {
					$ad = (string) $satir;
				}
				$ad = trim( sanitize_text_field( $ad ) );
				if ( '' !== $ad ) {
					$adlar[] = $ad;
				}
			}
		}

		if ( class_exists( 'RMA_Ekstra' ) ) {
			$adlar = array_merge( $adlar, RMA_Ekstra::nottan_adlar( $kalem['not'] ?? '' ) );
		}

		return $adlar;
	}
}

/**
 * Siparişi doğrula ve Firestore'a yaz.
 *
 * Hem REST ucu hem chatbot AJAX ucu buraya düşer — böylece sipariş mantığı
 * tek yerde durur ve chatbot'un kendi sitesine HTTP isteği atması gerekmez.
 *
 * ÖNEMLİ: $masa daima doğrulanmış oturumdan gelir, istemciden değil.
 *
 * @param string $masa       Masa slug'ı (doğrulanmış).
 * @param mixed  $items      Ürün listesi.
 * @param mixed  $dil        Not dili.
 * @param string $session_id       Analitik QMO oturumu (s_…); boş olabilir.
 * @param string $idempotency_key  İsteğe bağlı UUID v4 (web/chatbot); yoksa legacy UUID order_id.
 * @return array{success:bool,msg:string,http:int}
 */
if ( ! function_exists( 'qmo_siparis_isle' ) ) {
	function qmo_siparis_isle( $masa, $items, $dil, $session_id = '', $idempotency_key = '' ) {

		$idem_ham = trim( (string) $idempotency_key );

		$calistir = function () use ( $masa, $items, $dil, $session_id, $idem_ham ) {
			return qmo_siparis_isle_govde( $masa, $items, $dil, $session_id, $idem_ham );
		};

		$idem_key = function_exists( 'qmo_idempotency_key_dogrula' )
			? qmo_idempotency_key_dogrula( $idem_ham )
			: '';

		if ( '' !== $idem_key ) {
			return qmo_kilitli_calistir( 'qmo_idem_lock_' . md5( $idem_key ), $calistir, 'idem' );
		}

		return $calistir();
	}
}

/**
 * Sipariş işleme gövdesi (idempotency kilidi içinde veya legacy).
 *
 * @param string $masa       Masa slug'ı.
 * @param mixed  $items      Ürün listesi.
 * @param mixed  $dil        Not dili.
 * @param string $session_id Analitik oturum.
 * @param string $idem_ham   Ham idempotency anahtarı.
 * @return array{success:bool,msg:string,http:int}
 */
if ( ! function_exists( 'qmo_siparis_isle_govde' ) ) {
	function qmo_siparis_isle_govde( $masa, $items, $dil, $session_id, $idem_ham = '' ) {

		// Bağlantı: 'anahtar' modu + sipariş akışı açık → servis hesabısız yol (createQrOrder
		// çağrıyı kendisi yazar). Aksi hâlde sipariş `calls`'a servis hesabıyla yazılır.
		$sunucu_yolu = class_exists( 'RMA_Siparis_Akisi' ) && RMA_Siparis_Akisi::sunucu_yolu();

		// Firebase yapılandırması.
		if ( ! $sunucu_yolu && ! QMO_Firestore::hazir_mi() ) {
			return array(
				'success' => false,
				'msg'     => 'Sipariş sistemi yapılandırılmamış.',
				'http'    => 500,
			);
		}

		// Girdi doğrulama.
		$dil = substr( sanitize_text_field( (string) $dil ), 0, 5 );
		if ( '' === $dil ) {
			$dil = 'tr';
		}

		if ( ! is_array( $items ) || count( $items ) < 1 || count( $items ) > 20 ) {
			return array(
				'success' => false,
				'msg'     => qmo_ceviri_chat( __( 'Geçersiz sipariş', 'qrms' ) ),
				'http'    => 400,
			);
		}

		// Menü modülü etkinse her kalem sunucuda gerçek ürüne çözülür; ad
		// istemciden DEĞİL menüden okunur. Modül kapalıysa çözülecek bir
		// katalog yoktur, temizlenmiş ad korunur (eski davranış).
		$menu_var = post_type_exists( 'rma_menu_item' );

		$temiz     = array();
		$cozulmedi = false;
		foreach ( $items as $it ) {
			if ( ! is_array( $it ) ) {
				continue;
			}
			$ad      = sanitize_text_field( (string) ( $it['urunAdi'] ?? '' ) );
			$adet    = max( 1, min( 20, (int) ( $it['adet'] ?? 1 ) ) );
			$not     = mb_substr( sanitize_textarea_field( (string) ( $it['not'] ?? '' ) ), 0, 200 );
			$item_id = isset( $it['itemId'] ) ? absint( $it['itemId'] ) : ( isset( $it['item_id'] ) ? absint( $it['item_id'] ) : 0 );
			if ( '' === $ad ) {
				continue;
			}

			if ( $menu_var ) {
				$urun = qmo_siparis_kalem_coz( $it );

				if ( null === $urun ) {
					// Menüde karşılığı olmayan kalem: siparişin tamamı reddedilir.
					// Sessizce düşürmek müşteriye eksik sipariş verilmesine yol açar.
					$cozulmedi = true;
					break;
				}

				$ad      = $urun['ad'];
				$item_id = $urun['id'];
			}

			$ekstra_adlari = function_exists( 'qmo_siparis_ekstra_adlari' )
				? qmo_siparis_ekstra_adlari( $it )
				: array();
			if ( $item_id > 0 && class_exists( 'RMA_Ekstra' ) ) {
				$ekstra_adlari = array_map(
					static function ( $s ) {
						return $s['ad'];
					},
					RMA_Ekstra::dogrula_secim( $item_id, $ekstra_adlari )
				);
			}

			$temiz[] = array(
				'urunAdi'    => $ad,
				'adet'       => $adet,
				'not'        => $not,
				'item_id'    => $item_id,
				'ekstralar'  => $ekstra_adlari,
			);
		}
		if ( $cozulmedi ) {
			return array(
				'success' => false,
				'msg'     => qmo_ceviri_chat( __( 'Menüde bulunmayan bir ürün var; lütfen sepeti yenileyip tekrar deneyin.', 'qrms' ) ),
				'http'    => 400,
			);
		}
		if ( empty( $temiz ) ) {
			return array(
				'success' => false,
				'msg'     => qmo_ceviri_chat( __( 'Geçersiz sipariş', 'qrms' ) ),
				'http'    => 400,
			);
		}

		// GÜVENLİK: kalem başına adet 20'ye kadar kelepçeleniyordu ama toplam
		// hiç sınırlanmıyordu — 20 kalem × 20 adet = 400 birim, hız sınırının
		// (masa+IP başına 10 sn'de 1 istek) izin verdiği her pencerede mutfak
		// kuyruğuna ve Firestore yazımlarına düşebiliyordu. Gerçek bir masanın
		// tek siparişte makul üst sınırı bu tavanın çok altındadır.
		$toplam_adet = array_sum( wp_list_pluck( $temiz, 'adet' ) );
		if ( $toplam_adet > 60 ) {
			return array(
				'success' => false,
				'msg'     => qmo_ceviri_chat( __( 'Tek seferde bu kadar ürün sipariş edilemez; lütfen siparişi bölerek gönderin.', 'qrms' ) ),
				'http'    => 400,
			);
		}

		$idem_key = function_exists( 'qmo_idempotency_key_dogrula' )
			? qmo_idempotency_key_dogrula( $idem_ham )
			: '';

		if ( '' !== $idem_ham && '' === $idem_key ) {
			return array(
				'success' => false,
				'msg'     => qmo_ceviri_chat( __( 'Geçersiz sipariş', 'qrms' ) ),
				'http'    => 400,
			);
		}

		$session_id = is_string( $session_id ) ? $session_id : '';
		$order_id = wp_generate_uuid4();

		if ( '' !== $idem_key ) {
			$body_hash = qmo_siparis_idempotency_hash( $masa, $dil, $temiz );
			$durum     = qmo_siparis_idempotent_durum( $idem_key, $masa, $body_hash );

			if ( 'firestore_invalid' === $durum['type'] ) {
				return array(
					'success' => false,
					'msg'     => qmo_ceviri_chat( __( 'Geçersiz sipariş', 'qrms' ) ),
					'http'    => 409,
				);
			}
			if ( 'masa_mismatch' === $durum['type'] ) {
				return array(
					'success' => false,
					'msg'     => qmo_ceviri_chat( __( 'Geçersiz sipariş', 'qrms' ) ),
					'http'    => 409,
				);
			}
			if ( 'body_mismatch' === $durum['type'] ) {
				return array(
					'success' => false,
					'msg'     => qmo_ceviri_chat( __( 'Geçersiz sipariş', 'qrms' ) ),
					'http'    => 409,
				);
			}
			if ( 'replay' === $durum['type'] && isset( $durum['response'] ) && is_array( $durum['response'] ) ) {
				return $durum['response'];
			}

			$order_id = isset( $durum['order_id'] ) ? (string) $durum['order_id'] : qmo_idempotency_order_id( $idem_key );

			if ( 'new' === $durum['type'] && ! qmo_hiz_siniri( 'order', $masa, 10 ) ) {
				return array(
					'success' => false,
					'msg'     => qmo_ceviri_chat( __( 'Lütfen birkaç saniye bekleyip tekrar deneyin.', 'qrms' ) ),
					'http'    => 429,
				);
			}
		} elseif ( ! qmo_hiz_siniri( 'order', $masa, 10 ) ) {
			return array(
				'success' => false,
				'msg'     => qmo_ceviri_chat( __( 'Lütfen birkaç saniye bekleyip tekrar deneyin.', 'qrms' ) ),
				'http'    => 429,
			);
		}

		// Restoran menü "Tükendi" durumu siparişi burada keser (varsa).
		$engel = apply_filters( 'qmo_siparis_onay_oncesi', null, $temiz );
		$mesaj = '';
		$engel_id = 0;
		$engel_ad = '';
		$engel_reason = 'unknown';
		if ( is_array( $engel ) ) {
			$mesaj    = isset( $engel['mesaj'] ) ? (string) $engel['mesaj'] : '';
			$engel_id = isset( $engel['item_id'] ) ? absint( $engel['item_id'] ) : 0;
			$engel_ad = isset( $engel['item_name'] ) ? sanitize_text_field( (string) $engel['item_name'] ) : '';
			if ( ! empty( $engel['reason'] ) ) {
				$engel_reason = sanitize_key( (string) $engel['reason'] );
			}
		} elseif ( is_string( $engel ) && '' !== $engel ) {
			$mesaj = $engel;
		}
		if ( '' !== $mesaj ) {
			qmo_analitik_siparis_engeli_yaz(
				$masa,
				$engel_id,
				$engel_ad,
				array(
					'order_id'   => $order_id,
					'session_id' => $session_id,
					'reason'     => $engel_reason,
				)
			);
			return array(
				'success' => false,
				'msg'     => $mesaj,
				'http'    => 409,
			);
		}

		if ( $sunucu_yolu ) {
			return qmo_siparis_sunucu_yolu( $masa, $temiz, $dil, $order_id, $session_id );
		}

		// ÖNCE ham notlarla yaz (çeviri yok) — müşteri beklemesin, garson
		// siparişi anında görsün. Çeviri arka planda tamamlanır.
		$fs_items = array();
		foreach ( $temiz as $it ) {
			$alanlar = array(
				'urunAdi'     => array( 'stringValue' => $it['urunAdi'] ),
				'adet'        => array( 'integerValue' => (string) $it['adet'] ),
				'notOrijinal' => array( 'stringValue' => $it['not'] ),
				'notTr'       => array( 'stringValue' => $it['not'] ),
				'ceviri_hata' => array( 'booleanValue' => false ),
			);

			// Sunucu birim fiyatı (kampanya + porsiyon + ekstra): Servis
			// Paneli kalem ve sipariş toplamını gösterebilsin. İstemci
			// fiyatı kullanılmaz; çözülemezse alan hiç yazılmaz.
			$birim = qmo_siparis_kalem_unit_price(
				isset( $it['item_id'] ) ? $it['item_id'] : 0,
				$it['urunAdi'],
				isset( $it['ekstralar'] ) ? $it['ekstralar'] : array()
			);
			if ( null !== $birim ) {
				$alanlar['birimFiyat'] = array( 'doubleValue' => round( (float) $birim, 2 ) );
			}

			$fs_items[] = array(
				'mapValue' => array(
					'fields' => $alanlar,
				),
			);
		}

		// Firestore yazımı 15 saniyeye kadar sürebilir; bağlantı o süre
		// boyunca kullanılmayacağı için bırakılır.
		$db_kapali = qmo_db_serbest_birak();

		$res = QMO_Firestore::call_yaz(
			array(
				'branchId'     => array( 'stringValue' => QMO_Firestore::branch_id() ),
				'masaNo'       => array( 'stringValue' => (string) $masa ),
				'tip'          => array( 'stringValue' => 'siparis' ),
				'durum'        => array( 'stringValue' => 'bekliyor' ),
				'onaylayanUid' => array( 'stringValue' => '' ),
				'onaylayanAd'  => array( 'stringValue' => '' ),
				'notDili'      => array( 'stringValue' => $dil ),
				'items'        => array( 'arrayValue' => array( 'values' => $fs_items ) ),
				'createdAt'    => array( 'timestampValue' => gmdate( 'Y-m-d\TH:i:s\Z' ) ),
			),
			$order_id
		);

		qmo_db_geri_baglan( $db_kapali );

		// Analitik, Firestore sonucuna göre order_sent / order_failed yazar.
		// Insert, bağlantı geri açıldıktan SONRA yapılır: serbest pencerede
		// $wpdb->insert sessizce false dönerdi. Ürün çözümlemesi de buradadır
		// (get_post). Firestore beklenmeden analitik atlanmaz — her deneme
		// bir tipe düşer.
		$olay_tip    = 'order_sent';
		$fail_reason = '';
		$doc_name    = '';
		$fs_hata     = is_wp_error( $res );

		if ( $fs_hata ) {
			$kod = $res->get_error_code();
			if ( 'firestore_conflict' === $kod ) {
				$oku = QMO_Firestore::call_oku( $order_id );
				if ( ! is_wp_error( $oku ) ) {
					$olay_tip = 'order_sent';
					$fs_hata  = false;
					$doc_name = QMO_Firestore::call_doc_yolu( $order_id );
				} else {
					$olay_tip    = 'order_failed';
					$fail_reason = 'unconfirmed';
				}
			} elseif ( 'firestore_transport' === $kod ) {
				$oku = QMO_Firestore::call_oku( $order_id );
				if ( ! is_wp_error( $oku ) ) {
					$olay_tip = 'order_sent';
					$fs_hata  = false;
					$doc_name = QMO_Firestore::call_doc_yolu( $order_id );
				} elseif ( is_wp_error( $oku ) && 'bulunamadi' === $oku->get_error_code() ) {
					$olay_tip    = 'order_failed';
					$fail_reason = 'firestore_not_created';
				} else {
					$olay_tip    = 'order_failed';
					$fail_reason = 'unconfirmed';
				}
			} else {
				$olay_tip    = 'order_failed';
				$fail_reason = 'unconfirmed';
			}
		} else {
			$doc_name = $res['name'];
		}

		$firestore_items = null;
		if ( class_exists( 'QMO_Firestore' ) && QMO_Firestore::hazir_mi() ) {
			$oku_fs = QMO_Firestore::call_oku( $order_id, 5 );
			if ( ! is_wp_error( $oku_fs ) && isset( $oku_fs['items'] ) && is_array( $oku_fs['items'] ) && ! empty( $oku_fs['items'] ) ) {
				$firestore_items = $oku_fs['items'];
			}
		}
		if ( null === $firestore_items && function_exists( 'qmo_siparis_firestore_items_from_temiz' ) ) {
			// Firestore items[] sırası ile analytics line identity aynı kaynaktan üretilir
			// (yazım döngüsündeki $fs_items ile paralel temiz kalemler).
			$firestore_items = qmo_siparis_firestore_items_from_temiz( $temiz );
		}

		qmo_analitik_siparis_yaz(
			$olay_tip,
			$masa,
			$temiz,
			array(
				'order_id'        => $order_id,
				'session_id'      => $session_id,
				'reason'          => $fail_reason,
				'firestore_items' => $firestore_items,
			)
		);

		if ( $fs_hata ) {
			qmo_log_critical(
				'Firestore order write failed',
				array(
					'order_id'   => $order_id,
					'session_id' => $session_id,
					'masa'       => $masa,
					'code'       => is_wp_error( $res ) ? $res->get_error_code() : '',
					'error'      => is_wp_error( $res ) ? $res->get_error_message() : '',
				)
			);
			return array(
				'success' => false,
				'msg'     => qmo_ceviri_chat( __( 'Sipariş iletilemedi, lütfen garsona bildirin.', 'qrms' ) ),
				'http'    => 500,
			);
		}

		// QR Servis sipariş akışı (F5b): çağrı yazıldı, callId = $order_id.
		// Ayar kapalıyken sınıf hiçbir şey yapmaz; istek shutdown'da gider,
		// müşteri beklemez.
		if ( class_exists( 'RMA_Siparis_Akisi' ) ) {
			RMA_Siparis_Akisi::siparis_bildir( $order_id, $masa, $temiz );
		}

		// Çevrilecek not var mı?
		$ceviri_gerekli = false;
		foreach ( $temiz as $it ) {
			if ( '' !== $it['not'] ) {
				$ceviri_gerekli = true;
				break;
			}
		}

		// Müşteriye anında yanıt ver; çeviriyi bağlantı kapandıktan sonra yap.
		if ( $ceviri_gerekli && $doc_name ) {
			add_action(
				'shutdown',
				function () use ( $temiz, $dil, $doc_name, $fs_items ) {
					qmo_order_ceviri_tamamla( $temiz, $dil, $doc_name, $fs_items );
				},
				1
			);
		}

		return array(
			'success' => true,
			'msg'     => '',
			'http'    => 200,
		);
	}
}

/**
 * Sipariş kalemlerini analitik satırlarına yazar.
 *
 * Adet kadar satır YAZILMAZ: şemada adet sütunu yoktur ve satırı çoğaltmak
 * "kaç siparişte bu ürün vardı" ile "kaç porsiyon gitti"yi karıştırır.
 * cart_add da tıklama başına bir satırdır; huninin cart_add → order_sent
 * dönüşümü aynı birimde kalır. Her kalem (satır) için bir olay.
 *
 * @param string $tip   order_sent | order_failed.
 * @param string $masa  Masa slug'ı.
 * @param array  $temiz Temizlenmiş kalemler.
 * @param array  $meta  order_id, session_id, reason (isteğe bağlı).
 * @return bool Tüm kalemler yazıldıysa true.
 */
if ( ! function_exists( 'qmo_analitik_siparis_yaz' ) ) {
	function qmo_analitik_siparis_yaz( $tip, $masa, $temiz, $meta = array() ) {
		if ( ! class_exists( 'QRMS_Analitik' ) ) {
			return false;
		}

		$tip = sanitize_key( (string) $tip );

		if ( ! in_array( $tip, array( 'order_sent', 'order_failed' ), true ) ) {
			return false;
		}

		$meta = is_array( $meta ) ? $meta : array();
		$order_id   = isset( $meta['order_id'] ) ? (string) $meta['order_id'] : '';
		$session_id = isset( $meta['session_id'] ) ? (string) $meta['session_id'] : '';
		$reason     = isset( $meta['reason'] ) ? (string) $meta['reason'] : '';

		$tamam       = true;
		$failed_keys = array();

		$fs_items = array();
		if ( ! empty( $meta['firestore_items'] ) && is_array( $meta['firestore_items'] ) ) {
			$fs_items = $meta['firestore_items'];
		} elseif ( '' !== $order_id && class_exists( 'QMO_Firestore' ) && QMO_Firestore::hazir_mi()
			&& ! ( class_exists( 'RMA_Siparis_Akisi' ) && RMA_Siparis_Akisi::sunucu_yolu() ) ) {
			// Servis hesabısız yolda calls/{order_id} yoktur (çağrı qr_…_c); servis hesabıyla okunmaz.
			$oku = QMO_Firestore::call_oku( $order_id, 5 );
			if ( ! is_wp_error( $oku ) && isset( $oku['items'] ) && is_array( $oku['items'] ) ) {
				$fs_items = $oku['items'];
			}
		}
		if ( empty( $fs_items ) && function_exists( 'qmo_siparis_firestore_items_from_temiz' ) ) {
			$fs_items = qmo_siparis_firestore_items_from_temiz( (array) $temiz );
		}

		$line_satirlari = function_exists( 'qmo_siparis_line_keys_from_items' )
			? qmo_siparis_line_keys_from_items( $fs_items )
			: array();

		$temiz_list = array_values( array_filter( (array) $temiz, 'is_array' ) );

		$item_ids = function_exists( 'qmo_siparis_temiz_item_ids_for_fs_items' )
			? qmo_siparis_temiz_item_ids_for_fs_items( $fs_items, $temiz_list )
			: array();

		foreach ( $line_satirlari as $idx => $line ) {
			$ad = isset( $line['urunAdi'] ) ? (string) $line['urunAdi'] : '';

			$id = isset( $item_ids[ $idx ] ) ? absint( $item_ids[ $idx ] ) : 0;

			$alan = $id ? qmo_analitik_urun_alani( $id ) : array();
			if ( empty( $alan ) && function_exists( 'qmo_analitik_urun_ada_gore_belirsiz_guvenli' ) ) {
				$alan = qmo_analitik_urun_ada_gore_belirsiz_guvenli( $ad );
			} elseif ( empty( $alan ) ) {
				$alan = qmo_analitik_urun_ada_gore( $ad );
			}

			$adet = isset( $line['adet'] ) ? max( 1, min( 999, absint( $line['adet'] ) ) ) : 1;

			$item_id_kalem = $id > 0 ? $id : ( isset( $alan['item_id'] ) ? (int) $alan['item_id'] : 0 );
			$ekstra_adlari = array();
			if ( isset( $temiz_list[ $idx ]['ekstralar'] ) && is_array( $temiz_list[ $idx ]['ekstralar'] ) ) {
				$ekstra_adlari = $temiz_list[ $idx ]['ekstralar'];
			} elseif ( class_exists( 'RMA_Ekstra' ) ) {
				$not_ham = '';
				if ( isset( $line['notOrijinal'] ) ) {
					$not_ham = (string) $line['notOrijinal'];
				} elseif ( isset( $line['not'] ) ) {
					$not_ham = (string) $line['not'];
				}
				$ekstra_adlari = RMA_Ekstra::nottan_adlar( $not_ham );
			}
			$unit_price    = function_exists( 'qmo_siparis_kalem_unit_price' )
				? qmo_siparis_kalem_unit_price( $item_id_kalem, $ad, $ekstra_adlari )
				: null;

			$kayit = array(
				'event_type'    => $tip,
				'item_id'       => isset( $alan['item_id'] ) ? (int) $alan['item_id'] : $item_id_kalem,
				'item_name'     => isset( $alan['item_name'] ) && '' !== $alan['item_name'] ? $alan['item_name'] : $ad,
				'category_name' => isset( $alan['category_name'] ) ? $alan['category_name'] : '',
				'qty'           => $adet,
				'price'         => isset( $alan['price'] ) ? (float) $alan['price'] : 0.0,
				'masa_no'       => $masa,
				'line_key'      => isset( $line['line_key'] ) ? (string) $line['line_key'] : '',
			);

			if ( '' !== $order_id ) {
				$kayit['order_id'] = $order_id;
			}
			if ( '' !== $session_id ) {
				$kayit['session_id'] = $session_id;
			}
			if ( '' !== $reason && 'order_failed' === $tip ) {
				$kayit['reason'] = $reason;
			}
			if ( null !== $unit_price ) {
				$kayit['unit_price'] = $unit_price;
			}

			if ( ! qmo_analitik_yaz( $kayit ) ) {
				$tamam = false;
				$lk = isset( $kayit['line_key'] ) ? (string) $kayit['line_key'] : '';
				if ( '' !== $lk ) {
					$failed_keys[ $lk ] = true;
				}
			}
		}

		if ( ! $tamam && function_exists( 'qmo_log_critical' ) ) {
			$log_ctx = array(
				'event_type' => $tip,
				'order_id'   => $order_id,
				'session_id' => $session_id,
				'masa'       => $masa,
			);
			if ( ! empty( $failed_keys ) ) {
				$log_ctx['failed_line_keys'] = implode( ',', array_keys( $failed_keys ) );
			}
			qmo_log_critical(
				empty( $failed_keys ) ? 'Order analytics write failure' : 'Order analytics partial failure',
				$log_ctx
			);
		}

		return $tamam;
	}
}

/**
 * Tükendi filtresinin kestiği siparişi kaydeder.
 *
 * @param string $masa     Masa slug'ı.
 * @param int    $item_id  Engelleyen ürün.
 * @param string $item_ad  Engelleyen ürün adı.
 * @param array  $meta     order_id, session_id, reason (isteğe bağlı).
 * @return void
 */
if ( ! function_exists( 'qmo_analitik_siparis_engeli_yaz' ) ) {
	function qmo_analitik_siparis_engeli_yaz( $masa, $item_id, $item_ad, $meta = array() ) {
		if ( ! class_exists( 'QRMS_Analitik' ) ) {
			return;
		}

		$item_id = absint( $item_id );
		$alan    = $item_id ? qmo_analitik_urun_alani( $item_id ) : array();

		if ( empty( $alan ) && '' !== (string) $item_ad ) {
			$alan = qmo_analitik_urun_ada_gore( $item_ad );
		}

		$meta = is_array( $meta ) ? $meta : array();

		$kayit = array(
			'event_type'    => 'order_blocked',
			'item_id'       => isset( $alan['item_id'] ) ? (int) $alan['item_id'] : $item_id,
			'item_name'     => isset( $alan['item_name'] ) && '' !== $alan['item_name'] ? $alan['item_name'] : sanitize_text_field( (string) $item_ad ),
			'category_name' => isset( $alan['category_name'] ) ? $alan['category_name'] : '',
			'price'         => isset( $alan['price'] ) ? (float) $alan['price'] : 0.0,
			'masa_no'       => $masa,
		);

		if ( ! empty( $meta['order_id'] ) ) {
			$kayit['order_id'] = (string) $meta['order_id'];
		}
		if ( ! empty( $meta['session_id'] ) ) {
			$kayit['session_id'] = (string) $meta['session_id'];
		}
		if ( ! empty( $meta['reason'] ) ) {
			$kayit['reason'] = sanitize_key( (string) $meta['reason'] );
		}

		qmo_analitik_yaz( $kayit );
	}
}

/**
 * Arka plan çevirisi — siparişin items alanını PATCH ile günceller.
 *
 * @param array  $temiz    Temizlenmiş ürün listesi.
 * @param string $dil      Not dili.
 * @param string $doc_name Firestore doküman yolu.
 * @param array  $fs_items İlk yazılan Firestore item dizisi.
 */
if ( ! function_exists( 'qmo_order_ceviri_tamamla' ) ) {
	function qmo_order_ceviri_tamamla( $temiz, $dil, $doc_name, $fs_items ) {
		// HTTP bağlantısını kapat ki müşteri beklemesin (destekleyen sunucularda).
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}

		// Access token transient'ten okunur (gerekirse yazılır), yani BU adım
		// hâlâ veritabanına ihtiyaç duyar — bu yüzden bırakmadan önce yapılır.
		$token = QMO_Firestore::access_token( QMO_Firestore::SCOPE_DATASTORE );
		if ( is_wp_error( $token ) ) {
			return;
		}

		/*
		 * Buradan sonrası tamamen dış istek: her not için 20 saniyeye kadar bir
		 * Gemini çevirisi (yirmi üründe dakikalar) ve ardından 30 saniyelik
		 * Firestore PATCH'i. Müşteri çoktan yanıtını almış, sayfa kapanmış olsa
		 * bile PHP süreci — ve tuttuğu MySQL bağlantısı — bütün bu süre boyunca
		 * ayakta kalıyordu. Tek bir sorgu bile çalıştırmadan.
		 *
		 * Bağlantı bu yüzden bırakılır; önce döngünün ihtiyaç duyduğu ayarlar
		 * (anahtar ve model) bağlantı AÇIKKEN çözülür, iş bitince de bağlantı
		 * geri açılır — shutdown zincirinin kalanı veritabanına dokunabilir.
		 */
		$api_key = get_option( 'gemini_api_key' );
		$model   = qmo_gemini_model();

		$db_kapali = qmo_db_serbest_birak();

		$yeni = array();
		foreach ( $temiz as $idx => $it ) {
			$cev = qmo_not_cevir( $it['not'], $dil, $api_key, $model );
			$m   = $fs_items[ $idx ]['mapValue']['fields'];

			$m['notTr']       = array( 'stringValue' => $cev['notTr'] );
			$m['ceviri_hata'] = array( 'booleanValue' => (bool) $cev['hata'] );

			$yeni[] = array( 'mapValue' => array( 'fields' => $m ) );
		}

		$patch_url = 'https://firestore.googleapis.com/v1/' . $doc_name . '?updateMask.fieldPaths=items';
		wp_remote_request(
			$patch_url,
			array(
				'method'  => 'PATCH',
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'fields' => array(
							'items' => array( 'arrayValue' => array( 'values' => $yeni ) ),
						),
					)
				),
			)
		);

		// shutdown zincirinin geri kalanı (obje önbelleği kapanışı, cron
		// tetikleme vb.) veritabanına dokunabilir; bağlantı geri açılır.
		qmo_db_geri_baglan( $db_kapali );
	}
}
