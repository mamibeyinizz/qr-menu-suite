<?php
/**
 * REST: POST /wp-json/qrservis/v1/analytics — şube analitiği.
 *
 * Uygulama, müdürün/adminin Firebase ID token'ı ile buraya POST atar;
 * endpoint token'ı doğrular, rolü kontrol eder (admin/müdür), sonra
 * {prefix}rma_analytics tablosundan seçilen tarih aralığı için özet döner.
 *
 * @package QR_Menu_Official
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', 'qmo_rest_analytics_kaydet' );

/**
 * Rotayı kaydet.
 */
if ( ! function_exists( 'qmo_rest_analytics_kaydet' ) ) {
	function qmo_rest_analytics_kaydet() {
		register_rest_route(
			'qrservis/v1',
			'/analytics',
			array(
				'methods'             => 'POST',
				'callback'            => 'qmo_rest_analytics',
				// Yetki içeride: Firebase ID token + rol kontrolü.
				'permission_callback' => '__return_true',
			)
		);
	}
}

/**
 * Analitik ucu.
 *
 * @param WP_REST_Request $req İstek.
 * @return WP_REST_Response
 */
if ( ! function_exists( 'qmo_rest_analytics' ) ) {
	function qmo_rest_analytics( WP_REST_Request $req ) {
		global $wpdb;

		// GÜVENLİK: uç herkese açık ve kimlik doğrulaması dış çağrı (token
		// doğrulama + Firestore) gerektirir; /create-user ile aynı IP başına
		// saatlik tavan, geçersiz token'larla yapılacak yük denemesini keser.
		if ( function_exists( 'qmo_ip_hash' ) && function_exists( 'qmo_sayac_arttir' ) ) {
			if ( qmo_sayac_arttir( 'qmo_an_' . qmo_ip_hash(), HOUR_IN_SECONDS ) > 600 ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'msg'     => 'Çok fazla istek. Lütfen daha sonra tekrar deneyin.',
					),
					429
				);
			}
		}

		if ( ! QMO_Firestore::hazir_mi() ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'msg'     => 'Analitik sistemi yapılandırılmamış.',
				),
				500
			);
		}
		$project = QMO_Firestore::project_id();

		// 1) Çağıranın kimliği.
		$id_token = $req->get_param( 'idToken' );
		if ( ! $id_token ) {
			$auth = $req->get_header( 'authorization' );
			if ( $auth && 0 === stripos( $auth, 'Bearer ' ) ) {
				$id_token = trim( substr( $auth, 7 ) );
			}
		}
		if ( ! $id_token ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'msg'     => 'Kimlik gerekli',
				),
				401
			);
		}

		$uid = QMO_Firestore::id_token_dogrula( $id_token, $project );
		if ( is_wp_error( $uid ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'msg'     => $uid->get_error_message(),
				),
				401
			);
		}

		// 2) Rol kontrolü (sadece admin/müdür).
		// Token + kullanıcı dokümanı dış istek; bağlantı bu süre boyunca
		// kullanılmaz, tek bırak/geri-al ile sarılır. Sonraki $wpdb
		// sorgularından ÖNCE geri açılır.
		$db_kapali = qmo_db_serbest_birak();

		$token = QMO_Firestore::access_token( QMO_Firestore::SCOPE_DATASTORE );
		if ( is_wp_error( $token ) ) {
			qmo_db_geri_baglan( $db_kapali );
			return new WP_REST_Response(
				array(
					'success' => false,
					'msg'     => $token->get_error_message(),
				),
				500
			);
		}

		$u = QMO_Firestore::kullanici_doc( $token, $project, $uid );
		if ( is_wp_error( $u ) ) {
			qmo_db_geri_baglan( $db_kapali );
			return new WP_REST_Response(
				array(
					'success' => false,
					'msg'     => 'Yetki yok',
				),
				403
			);
		}

		qmo_db_geri_baglan( $db_kapali );

		if ( ! in_array( $u['rol'], array( 'admin', 'mudur' ), true ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'msg'     => 'Bu veriye erişim yetkiniz yok',
				),
				403
			);
		}
		// Müdür sadece kendi şubesinin sitesine erişebilir. Şube ID'si boşsa
		// (Firestore dokümanında hiç yoksa ya da bu site qmo_branch_id
		// ayarlamamışsa) her iki taraf da '' olur ve karşılaştırma yanlışlıkla
		// geçerdi — branchId'siz bir müdür, şubesi tanımsız her siteye girerdi.
		if ( 'mudur' === $u['rol'] && ( '' === $u['branchId'] || '' === QMO_Firestore::branch_id() || $u['branchId'] !== QMO_Firestore::branch_id() ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'msg'     => 'Bu şubeye erişim yok',
				),
				403
			);
		}

		// 3) Tarih aralığı (ISO 'YYYY-MM-DD'); yoksa son 30 gün.
		//
		// Uygulama panelinin de yönetim ekranlarıyla aynı üç boyutu
		// seçebilmesi için aralık KEYFİDİR: baslangic/bitis serbesttir ve
		// 'donem' kısayolu (bugun|hafta|ay) verildiğinde uçlar sunucuda
		// hesaplanır — istemcinin tarih aritmetiği yapması gerekmez.
		$baslangic = sanitize_text_field( (string) $req->get_param( 'baslangic' ) );
		$bitis     = sanitize_text_field( (string) $req->get_param( 'bitis' ) );
		$donem     = sanitize_key( (string) $req->get_param( 'donem' ) );

		if ( in_array( $donem, array( 'bugun', 'hafta', 'ay' ), true ) ) {
			// Kayıtlar site saatiyle (current_time) yazılır; "bugün" UTC'den
			// hesaplanırsa Türkiye'de 00:00–03:00 arası dünün verisi gelirdi.
			$bitis = current_time( 'Y-m-d' );

			if ( 'bugun' === $donem ) {
				$baslangic = $bitis;
			} elseif ( 'hafta' === $donem ) {
				$baslangic = gmdate( 'Y-m-d', strtotime( $bitis . ' -6 days' ) );
			} else {
				$baslangic = substr( $bitis, 0, 8 ) . '01';
			}
		}

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $baslangic ) ) {
			$baslangic = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -30 days' ) );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $bitis ) ) {
			$bitis = current_time( 'Y-m-d' );
		}

		// Ters aralık sessizce boş sonuç döndürürdü; uçları takas et.
		if ( $baslangic > $bitis ) {
			$takas     = $baslangic;
			$baslangic = $bitis;
			$bitis     = $takas;
		}

		$start = $baslangic . ' 00:00:00';
		$end   = $bitis . ' 23:59:59';

		// 3b) Masa filtresi (opsiyonel). Yönetim ekranlarındaki filtrenin
		// karşılığıdır: boş bırakılırsa bütün masalar sayılır.
		$masa    = sanitize_title( (string) $req->get_param( 'masa' ) );
		// GÜVENLİK: parça artık esc_sql ile birleştirilmiş bir SQL LİTERALİ
		// değil, %s yer tutucusu taşıyan bir METİN; gerçek değer diğer
		// parametrelerle birlikte prepare()'e verilir. sanitize_title zaten
		// yalnızca [a-z0-9-] bırakıyordu (bu yüzden pratikte sömürülebilir
		// değildi), ama tek bir yer tutucu deseni her yerde prepare()
		// garantisine bağlı kalmak, ileride sanitize_title filtrelenirse ya
		// da desen başka bir yere kopyalanırsa kırılmayı önler.
		$masa_ek   = '' !== $masa ? ' AND masa_no = %s' : '';
		$masa_args = '' !== $masa ? array( $masa ) : array();

		$t = $wpdb->prefix . 'rma_analytics';

		// Tablo başka bir eklenti/tema tarafından oluşturulur; yoksa boş dön.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'msg'     => 'Analitik tablosu bulunamadı.',
				),
				404
			);
		}

		// 4) Metrikler.
		$total_views = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t} WHERE event_type='menu_view' AND created_at BETWEEN %s AND %s{$masa_ek}",
				array_merge( array( $start, $end ), $masa_args )
			)
		);
		$unique_visitors = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT ip_hash) FROM {$t} WHERE event_type='menu_view' AND created_at BETWEEN %s AND %s{$masa_ek}",
				array_merge( array( $start, $end ), $masa_args )
			)
		);
		$total_clicks = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t} WHERE event_type='product_click' AND created_at BETWEEN %s AND %s{$masa_ek}",
				array_merge( array( $start, $end ), $masa_args )
			)
		);

		// En çok tıklanan ürünler (top 10) — item_id'ye göre grupla.
		$top = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT MAX(item_name) AS item_name, MAX(category_name) AS category_name, COUNT(*) AS adet
				 FROM {$t}
				 WHERE event_type='product_click' AND item_id>0 AND created_at BETWEEN %s AND %s{$masa_ek}
				 GROUP BY item_id
				 HAVING MAX(item_name)<>''
				 ORDER BY adet DESC LIMIT 10",
				array_merge( array( $start, $end ), $masa_args )
			),
			ARRAY_A
		);

		// En az tıklanan ürünler (top 10, en düşükten).
		$bottom = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT MAX(item_name) AS item_name, MAX(category_name) AS category_name, COUNT(*) AS adet
				 FROM {$t}
				 WHERE event_type='product_click' AND item_id>0 AND created_at BETWEEN %s AND %s{$masa_ek}
				 GROUP BY item_id
				 HAVING MAX(item_name)<>''
				 ORDER BY adet ASC LIMIT 10",
				array_merge( array( $start, $end ), $masa_args )
			),
			ARRAY_A
		);

		// Masa bazlı trafik (menü açılışı sayısı, masaya göre).
		//
		// Sütun adı `masa_no`'dur — `table_slug` şemada HİÇ olmadı (bkz.
		// QRMS_Analitik::tablo_kur), o yüzden bu sorgu sessizce hata verip
		// masa kırılımını her zaman boş döndürüyordu. Yanıttaki alan adı
		// (`table_slug`) uygulamanın beklediği biçim olduğu için takma adla
		// korunur.
		$tables = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT masa_no AS table_slug, COUNT(*) AS adet
				 FROM {$t}
				 WHERE event_type='menu_view' AND masa_no<>'' AND created_at BETWEEN %s AND %s{$masa_ek}
				 GROUP BY masa_no ORDER BY adet DESC",
				array_merge( array( $start, $end ), $masa_args )
			),
			ARRAY_A
		);

		// Kategori dağılımı — yönetim ekranındaki "Kategori Dağılımı"
		// bölümünün karşılığı. Ad, tıklama anında kaydedilen addır (bkz.
		// QRMS_Analitik::kategori_dagilimi); boş adlar hayali bir
		// "Kategorisiz" satırı üretmesin diye ayrı sayılır.
		$kategoriler = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT category_name, COUNT(*) AS adet, COUNT(DISTINCT item_id) AS urun
				 FROM {$t}
				 WHERE event_type='product_click' AND category_name<>'' AND created_at BETWEEN %s AND %s{$masa_ek}
				 GROUP BY category_name ORDER BY adet DESC",
				array_merge( array( $start, $end ), $masa_args )
			),
			ARRAY_A
		);

		$kategorisiz = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t}
				 WHERE event_type='product_click' AND category_name='' AND created_at BETWEEN %s AND %s{$masa_ek}",
				array_merge( array( $start, $end ), $masa_args )
			)
		);

		// Kayıtlı masalar listeye 0 ile katılır ve gruplar toplulaştırılır:
		// hiç okutulmamış bir masanın analitik tablosunda satırı yoktur, oysa
		// uygulamanın görmesi gereken satır tam da odur. Masa modülü kurulu
		// değilse liste yalnızca veriden gelir.
		$okutma = array();

		foreach ( (array) $tables as $satir ) {
			$okutma[ (string) $satir['table_slug'] ] = (int) $satir['adet'];
		}

		$masa_gruplari = array();

		if ( class_exists( 'QMO_Masalar' ) && QMO_Masalar::tablo_var_mi() ) {
			$tam = array();

			foreach ( (array) QMO_Masalar::hepsi() as $kayit ) {
				$slug  = (string) $kayit->table_slug;
				$adet  = isset( $okutma[ $slug ] ) ? $okutma[ $slug ] : 0;
				$grup  = QMO_Masalar::grup_adi( $slug );

				$tam[] = array(
					'table_slug' => $slug,
					'table_name' => (string) $kayit->table_name,
					'adet'       => $adet,
				);

				unset( $okutma[ $slug ] );

				if ( ! isset( $masa_gruplari[ $grup ] ) ) {
					$masa_gruplari[ $grup ] = array(
						'grup' => $grup,
						'masa' => 0,
						'adet' => 0,
					);
				}

				++$masa_gruplari[ $grup ]['masa'];
				$masa_gruplari[ $grup ]['adet'] += $adet;
			}

			// Kayıtlı masalarla eşleşmeyenler (silinmiş masalar) listeden
			// düşürülmez; geçmişleri görünür kalır.
			foreach ( $okutma as $slug => $adet ) {
				$tam[] = array(
					'table_slug' => (string) $slug,
					'table_name' => '',
					'adet'       => $adet,
				);
			}

			usort(
				$tam,
				function ( $a, $b ) {
					return $b['adet'] - $a['adet'];
				}
			);

			$tables        = $tam;
			$masa_gruplari = array_values( $masa_gruplari );

			usort(
				$masa_gruplari,
				function ( $a, $b ) {
					return $b['adet'] - $a['adet'];
				}
			);
		}

		$int_adet = function ( $rows ) {
			foreach ( $rows as &$r ) {
				$r['adet'] = (int) $r['adet'];
			}
			return $rows;
		};

		return new WP_REST_Response(
			array(
				'success'            => true,
				'baslangic'          => $baslangic,
				'bitis'              => $bitis,
				'masa'               => $masa,
				'toplamGoruntulenme' => $total_views,
				'tekilZiyaretci'     => $unique_visitors,
				'toplamTiklama'      => $total_clicks,
				'enCok'              => $int_adet( $top ? $top : array() ),
				'enAz'               => $int_adet( $bottom ? $bottom : array() ),
				'masalar'            => $int_adet( $tables ? $tables : array() ),
				'masaGruplari'       => $masa_gruplari,
				'kategoriler'        => $int_adet( $kategoriler ? $kategoriler : array() ),
				'kategorisiz'        => $kategorisiz,
			),
			200
		);
	}
}
