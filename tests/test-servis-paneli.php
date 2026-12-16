<?php
/**
 * Servis Paneli testleri.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * @package QR_Menu_Suite
 */

require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-firestore.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-servis-paneli/includes/class-qrms-sp-veri.php';

echo "\nServis Paneli\n";

qrms_test(
	'Firestore belgesi düz diziye çözülür',
	function () {
		$belge = array(
			'name'   => 'projects/p/databases/(default)/documents/calls/ABC123',
			'fields' => array(
				'branchId'  => array( 'stringValue' => 'sube-1' ),
				'masaNo'    => array( 'stringValue' => 'masa-4' ),
				'tip'       => array( 'stringValue' => 'siparis' ),
				'durum'     => array( 'stringValue' => 'bekliyor' ),
				'createdAt' => array( 'timestampValue' => '2026-09-04T10:00:00Z' ),
				'items'     => array(
					'arrayValue' => array(
						'values' => array(
							array(
								'mapValue' => array(
									'fields' => array(
										'urunAdi' => array( 'stringValue' => 'Lahmacun' ),
										'adet'    => array( 'integerValue' => '3' ),
										'notTr'   => array( 'stringValue' => 'Az acılı' ),
										'ceviri_hata' => array( 'booleanValue' => false ),
									),
								),
							),
						),
					),
				),
			),
		);

		$coz = QMO_Firestore::belge_coz( $belge );

		qrms_assert_same( 'ABC123', $coz['id'], 'kimlik yolun son parçası' );
		qrms_assert_same( 'sube-1', $coz['branchId'], 'stringValue' );
		qrms_assert_same( 3, $coz['items'][0]['adet'], 'integerValue tamsayı olur' );
		qrms_assert_same( 'Lahmacun', $coz['items'][0]['urunAdi'], 'mapValue çözülür' );
		qrms_assert_same( false, $coz['items'][0]['ceviri_hata'], 'booleanValue' );

		// Sarmalayıcısı olmayan/bilinmeyen değer boş metne düşer, hata atmaz.
		qrms_assert_same( '', QMO_Firestore::deger_coz( array( 'uydurmaValue' => 1 ) ), 'bilinmeyen tip' );
		qrms_assert_same( null, QMO_Firestore::deger_coz( array( 'nullValue' => null ) ), 'nullValue' );
	}
);

qrms_test(
	'call_yaz isteğe bağlı documentId ile calls oluşturur',
	function () {
		$proje = 'test-order-doc';
		update_option(
			'qmo_firebase_sa',
			wp_json_encode(
				array(
					'client_email' => 'svc@test.iam.gserviceaccount.com',
					'private_key'  => 'test',
					'project_id'   => $proje,
				)
			)
		);
		set_transient(
			'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ),
			'test-token',
			3500
		);

		$doc_id = 'a1b2c3d4-e5f6-7890-abcd-ef1234567890';
		$GLOBALS['qrms_test']['http'] = function ( $url ) use ( $proje, $doc_id ) {
			qrms_assert_contains( 'documentId=' . rawurlencode( $doc_id ), $url, 'custom belge kimliği' );
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode(
					array( 'name' => "projects/{$proje}/databases/(default)/documents/calls/{$doc_id}" )
				),
			);
		};

		$res = QMO_Firestore::call_yaz(
			array(
				'masaNo' => array( 'stringValue' => 'masa-1' ),
			),
			$doc_id
		);

		qrms_assert_true( ! is_wp_error( $res ), 'yazım başarılı' );
		qrms_assert_contains( $doc_id, $res['name'], 'belge yolu' );
	}
);

qrms_test(
	'call_yaz 409 ALREADY_EXISTS firestore_conflict döner',
	function () {
		$proje = 'test-order-409';
		update_option(
			'qmo_firebase_sa',
			wp_json_encode(
				array(
					'client_email' => 'svc@test.iam.gserviceaccount.com',
					'private_key'  => 'test',
					'project_id'   => $proje,
				)
			)
		);
		set_transient(
			'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ),
			'test-token',
			3500
		);

		$GLOBALS['qrms_test']['http'] = function () {
			return array(
				'response' => array( 'code' => 409 ),
				'body'     => wp_json_encode(
					array(
						'error' => array(
							'status' => 'ALREADY_EXISTS',
						),
					)
				),
			);
		};

		$res = QMO_Firestore::call_yaz( array( 'tip' => array( 'stringValue' => 'siparis' ) ), 'dup-id' );
		qrms_assert_true( is_wp_error( $res ), 'hata' );
		qrms_assert_same( 'firestore_conflict', $res->get_error_code(), '409 ayrımı' );
	}
);

qrms_test(
	'call_yaz transport hatası firestore_transport döner',
	function () {
		$proje = 'test-order-transport';
		update_option(
			'qmo_firebase_sa',
			wp_json_encode(
				array(
					'client_email' => 'svc@test.iam.gserviceaccount.com',
					'private_key'  => 'test',
					'project_id'   => $proje,
				)
			)
		);
		set_transient(
			'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ),
			'test-token',
			3500
		);

		$GLOBALS['qrms_test']['http'] = function () {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Timeout' );
		};

		$res = QMO_Firestore::call_yaz( array( 'tip' => array( 'stringValue' => 'siparis' ) ), 't-id' );
		qrms_assert_true( is_wp_error( $res ), 'hata' );
		qrms_assert_same( 'firestore_transport', $res->get_error_code(), 'transport ayrımı' );
	}
);

qrms_test(
	'panel kaydı normalize edilir, eksik alanlar varsayılana düşer',
	function () {
		$kayit = QRMS_SP_Veri::normalize(
			array(
				'id'     => 'X1',
				'tip'    => 'siparis',
				'masaNo' => 'masa-4',
				'items'  => array(
					array( 'urunAdi' => 'Ayran', 'adet' => 2, 'notOrijinal' => 'no ice', 'notTr' => 'Buzsuz' ),
					array( 'urunAdi' => 'Su' ),
				),
				'createdAt' => '2026-09-04T10:00:00Z',
			),
			array( 'masa-4' => 'Bahçe 4' )
		);

		qrms_assert_same( 'X1', $kayit['id'], 'kimlik' );
		qrms_assert_same( 'Bahçe 4', $kayit['masaAd'], 'masa adı çözülür' );
		qrms_assert_same( 'bekliyor', $kayit['durum'], 'durum yoksa bekliyor' );
		qrms_assert_same( 2, count( $kayit['kalemler'] ), 'kalem sayısı' );
		qrms_assert_same( 1, $kayit['kalemler'][1]['adet'], 'adet yoksa 1' );
		qrms_assert_same( 'Buzsuz', $kayit['kalemler'][0]['notTr'], 'çeviri notu' );
		qrms_assert_true( $kayit['olusmaTs'] > 0, 'zaman damgası çözüldü' );

		// Masa adı bilinmiyorsa slug gösterilir; panel yine çalışır.
		$slugla = QRMS_SP_Veri::normalize(
			array( 'id' => 'X2', 'tip' => 'garson', 'masaNo' => 'masa-9' ),
			array()
		);

		qrms_assert_same( 'masa-9', $slugla['masaAd'], 'ad yoksa slug' );
	}
);

qrms_test(
	'geçersiz belge yok sayılır',
	function () {
		qrms_assert_same( null, QRMS_SP_Veri::normalize( array( 'tip' => 'siparis' ) ), 'kimliksiz' );
		qrms_assert_same( null, QRMS_SP_Veri::normalize( array( 'id' => 'A', 'tip' => 'uydurma' ) ), 'bilinmeyen tip' );

		// Bilinmeyen durum "bekliyor"a düşer: kayıt kaybolmaktansa ilk
		// sütunda görünsün, personel gözden kaçırmasın.
		$kayit = QRMS_SP_Veri::normalize( array( 'id' => 'A', 'tip' => 'hesap', 'durum' => 'uydurma' ) );
		qrms_assert_same( 'bekliyor', $kayit['durum'], 'bilinmeyen durum' );
	}
);

qrms_test(
	'ham durum panel durumuna çevrilir (onaylandi => hazirlaniyor)',
	function () {
		$beklenen = array(
			'bekliyor'     => 'bekliyor',
			'onaylandi'    => 'hazirlaniyor',
			'ONAYLANDI'    => 'hazirlaniyor',
			'hazirlaniyor' => 'hazirlaniyor',
			'serviste'     => 'serviste',
			'tamamlandi'   => 'tamamlandi',
			'iptal'        => 'iptal',
			'uydurma'      => 'bekliyor',
			''             => 'bekliyor',
		);

		foreach ( $beklenen as $ham => $panel ) {
			$kayit = QRMS_SP_Veri::normalize( array( 'id' => 'D', 'tip' => 'garson', 'durum' => $ham ) );
			qrms_assert_same( $panel, $kayit['durum'], 'normalize: "' . $ham . '"' );
		}

		$tanimsiz = QRMS_SP_Veri::normalize( array( 'id' => 'D', 'tip' => 'garson' ) );
		qrms_assert_same( 'bekliyor', $tanimsiz['durum'], 'durum alanı yok' );

		// Çakışma kontrolü aynı yardımcıyı kullanır: ham "onaylandi" ile
		// panelin "hazirlaniyor" görüşü eşleşir, geçiş akışta geçerlidir.
		$yardimci = new ReflectionMethod( 'QRMS_SP_Veri', 'panel_durumu' );
		$yardimci->setAccessible( true );

		qrms_assert_same(
			$yardimci->invoke( null, 'onaylandi' ),
			$yardimci->invoke( null, 'hazirlaniyor' ),
			'çakışma: onaylandi == hazirlaniyor'
		);
		qrms_assert_true( QRMS_SP_Veri::gecis_gecerli( $yardimci->invoke( null, 'onaylandi' ), 'serviste' ), 'onaylandi → serviste' );
		qrms_assert_true( QRMS_SP_Veri::gecis_gecerli( 'serviste', 'hazirlaniyor' ), 'geri dönüş değişmedi' );
		qrms_assert_same( 'bekliyor', $yardimci->invoke( null, null ), 'null' );
		qrms_assert_same( 'bekliyor', $yardimci->invoke( null, array( 'x' ) ), 'dizi' );
	}
);

qrms_test(
	'durum akışı geçersiz sıçramaları reddeder',
	function () {
		qrms_assert_true( QRMS_SP_Veri::gecis_gecerli( 'bekliyor', 'hazirlaniyor' ), 'ileri' );
		qrms_assert_true( QRMS_SP_Veri::gecis_gecerli( 'hazirlaniyor', 'bekliyor' ), 'geri' );
		qrms_assert_true( QRMS_SP_Veri::gecis_gecerli( 'serviste', 'tamamlandi' ), 'tamamla' );
		qrms_assert_true( QRMS_SP_Veri::gecis_gecerli( 'bekliyor', 'iptal' ), 'iptal' );

		// Sıçrama reddedilir: iki panel aynı anda tıklandığında sipariş
		// hazırlanmadan tamamlanmış görünmesin.
		qrms_assert_false( QRMS_SP_Veri::gecis_gecerli( 'bekliyor', 'tamamlandi' ), 'sıçrama' );
		qrms_assert_false( QRMS_SP_Veri::gecis_gecerli( 'tamamlandi', 'bekliyor' ), 'kapalı durumdan çıkış yok' );
		qrms_assert_false( QRMS_SP_Veri::gecis_gecerli( 'iptal', 'bekliyor' ), 'iptalden dönüş yok' );
		qrms_assert_false( QRMS_SP_Veri::gecis_gecerli( 'uydurma', 'bekliyor' ), 'bilinmeyen durum' );
	}
);

qrms_test(
	'ayarlar temizlenir; kırmızı eşik sarının altına düşemez',
	function () {
		$ayar = QRMS_SP_Veri::ayar_temizle(
			array(
				'esik_sari'       => 600,
				'esik_kirmizi'    => 120,   // sarıdan küçük -> düzeltilir
				'yenileme'        => 1,     // alt sınır 3
				'tamam_penceresi' => 99,    // üst sınır 24
				'tipler'          => array( 'siparis', 'uydurma' ),
			)
		);

		// Kırmızı sarının altında kalsaydı kart doğrudan kırmızıya atlar,
		// sarı uyarı hiç görünmezdi.
		qrms_assert_same( 660, $ayar['esik_kirmizi'], 'kırmızı sarının üstüne çekilir' );
		qrms_assert_same( 3, $ayar['yenileme'], 'yenileme alt sınırı' );
		qrms_assert_same( 24, $ayar['tamam_penceresi'], 'pencere üst sınırı' );
		qrms_assert_same( array( 'siparis' ), $ayar['tipler'], 'bilinmeyen tip düşer' );

		// Hiç tip seçilmezse panel boş kalırdı; hepsine dönülür.
		$bos = QRMS_SP_Veri::ayar_temizle( array( 'tipler' => array() ) );
		qrms_assert_same( 3, count( $bos['tipler'] ), 'boş seçim hepsine döner' );
	}
);

qrms_test(
	'Firebase yapılandırılmamışken okuma ve yazma WP_Error döner',
	function () {
		// Service account yok: panel ölümcül hata vermemeli, açıklayıcı bir
		// hata dönmeli ki ekran kullanıcıya ne yapacağını söyleyebilsin.
		qrms_assert_false( QRMS_SP_Veri::hazir_mi(), 'yapılandırma yok' );
		qrms_assert_true( is_wp_error( QRMS_SP_Veri::kayitlar() ), 'okuma hatası' );
		qrms_assert_true(
			is_wp_error( QRMS_SP_Veri::durum_degistir( 'A1', 'bekliyor', 'hazirlaniyor' ) ),
			'yazma hatası'
		);

		// Geçersiz geçiş Firestore'a HİÇ gitmez; önce akış doğrulanır.
		$sonuc = QRMS_SP_Veri::durum_degistir( 'A1', 'bekliyor', 'tamamlandi' );
		qrms_assert_same( 'gecis', $sonuc->get_error_code(), 'akış önce doğrulanır' );
	}
);

qrms_test(
	'durum ve tip listeleri panelin beklediği sırada',
	function () {
		qrms_assert_same(
			array( 'bekliyor', 'hazirlaniyor', 'serviste', 'tamamlandi', 'iptal' ),
			array_keys( QRMS_SP_Veri::durumlar() ),
			'sütun sırası'
		);

		qrms_assert_same(
			array( 'siparis', 'garson', 'hesap' ),
			array_keys( QRMS_SP_Veri::tipler() ),
			'tipler'
		);

		// Akış tablosunda her durumun karşılığı olmalı; olmayan bir durum
		// kartı düğmesiz bırakırdı.
		foreach ( array_keys( QRMS_SP_Veri::durumlar() ) as $durum ) {
			qrms_assert_true( isset( QRMS_SP_Veri::akis()[ $durum ] ), $durum . ' akışta var' );
		}
	}
);

qrms_test(
	'durum değişikliği Firestore ile uyuşmazlıkta reddedilir',
	function () {
		update_option(
			'qmo_firebase_sa',
			wp_json_encode(
				array(
					'project_id'   => 'test-proj',
					'client_email' => 'sa@test.iam.gserviceaccount.com',
					'private_key'  => 'test-key',
				)
			)
		);

		set_transient(
			'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ),
			'test-token',
			3500
		);

		$GLOBALS['qrms_test']['http'] = function ( $url ) {
			if ( false !== strpos( $url, '/documents/calls/K1' ) ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'name'   => 'projects/test-proj/databases/(default)/documents/calls/K1',
							'fields' => array(
								'durum' => array( 'stringValue' => 'hazirlaniyor' ),
								'tip'   => array( 'stringValue' => 'siparis' ),
							),
						)
					),
				);
			}

			return array(
				'response' => array( 'code' => 404 ),
				'body'     => '',
			);
		};

		$sonuc = QRMS_SP_Veri::durum_degistir( 'K1', 'bekliyor', 'hazirlaniyor' );

		qrms_assert_true( is_wp_error( $sonuc ), 'çakışma hatası' );
		qrms_assert_same( 'cakisma', $sonuc->get_error_code(), 'hata kodu' );

		$GLOBALS['qrms_test']['http'] = null;
		delete_option( 'qmo_firebase_sa' );
	}
);

qrms_test(
	'GÜVENLİK: servis personeli rolü panel sayfasına gerçekten girebilir',
	function () {
		require_once QRMS_PLUGIN_DIR . 'modules/qr-servis-paneli/includes/class-qrms-sp-rol.php';

		// Panel sayfası genel modül sayfası mekanizmasıyla (get_module_page_slug)
		// kaydediliyor; o mekanizma HER modül için sabit QRMS_Admin::CAPABILITY
		// (manage_options) istiyordu. Modülün kendi personel rolü ('qrms_servis',
		// yetenek: QRMS_SP_Rol::YETENEK) bu yüzden WordPress menü katmanında hiç
		// geçemiyordu — panel sayfasının kendi içindeki current_user_can()
		// kontrolüne asla ulaşamıyordu.
		qrms_assert_same(
			QRMS_SP_Rol::YETENEK,
			QRMS_Admin::get_module_page_capability( 'qr-servis-paneli' ),
			'servis paneli kendi yetkisini kullanır'
		);

		// Başka HİÇBİR modülün yetkisi düşürülmemeli.
		qrms_assert_same(
			QRMS_Admin::CAPABILITY,
			QRMS_Admin::get_module_page_capability( 'restoran-menu' ),
			'diğer modüller manage_options ile kalır'
		);
		qrms_assert_same(
			QRMS_Admin::CAPABILITY,
			QRMS_Admin::get_module_page_capability( 'qr-chatbot' ),
			'diğer modüller manage_options ile kalır (2)'
		);
	}
);

qrms_test(
	'Fix 10A.3: servis deep URL yönlendirme admin_init\'te kayıtlı, callback içinde yalniz_servis_mi',
	function () {
		$modul = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-servis-paneli/module.php' );
		$rol   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-servis-paneli/includes/class-qrms-sp-rol.php' );

		qrms_assert_contains( "add_action( 'admin_init', array( 'QRMS_SP_Rol', 'yonlendir' ), 0 )", $modul, 'yonlendir init sonrası auth ile kayıtlı' );
		qrms_assert_contains( "add_action( 'admin_menu', array( 'QRMS_SP_Rol', 'menuyu_temizle' ), 999 )", $modul, 'menu temizleme kayıtlı' );
		qrms_assert_contains( "add_action( 'admin_page_access_denied', array( 'QRMS_SP_Rol', 'erisim_reddedildi_yonlendir' ), 0 )", $modul, 'menu.php erişim reddi önce panele yönlendir' );
		qrms_assert_contains( 'if ( ! self::yalniz_servis_mi() )', $rol, 'yonlendir ve menu guard' );
		qrms_assert_false(
			false !== strpos( $rol, "add_action( 'admin_init', array( __CLASS__, 'yonlendir' )" ),
			'paneli_sadelestir artık yonlendir kaydetmez'
		);
	}
);

qrms_test(
	'GÜVENLİK: register_menu ve render_module_page sabit CAPABILITY yerine per-modül yetkiyi kullanır',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'includes/class-admin.php' );

		qrms_assert_contains( 'self::get_module_page_capability( $slug )', $kaynak, 'register_menu per-modül yetki okur' );
		qrms_assert_contains( 'current_user_can( self::get_module_page_capability( $slug ) )', $kaynak, 'render_module_page per-modül yetki okur' );
	}
);

qrms_test(
	'GÜVENLİK: "hesap" tipi kayıt tamamlandığında masa oturumu kapatılır',
	function () {
		require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-oturum.php';

		update_option(
			'qmo_firebase_sa',
			wp_json_encode(
				array(
					'project_id'   => 'test-proj',
					'client_email' => 'sa@test.iam.gserviceaccount.com',
					'private_key'  => 'test-key',
				)
			)
		);
		set_transient(
			'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ),
			'test-token',
			3500
		);

		// Eskiden epoch YALNIZCA masa silindiğinde artıyordu; hesap ödendiğinde
		// masa silinmez, oturum çerezi elinde kalan müşteri hard_cap süresine
		// kadar sipariş/çağrı atmaya devam edebilirdi.
		$epoch_anahtari = 'qr_masa_epoch_' . md5( 'masa-5' );
		delete_option( $epoch_anahtari );

		$GLOBALS['qrms_test']['http'] = function ( $url ) {
			if ( false !== strpos( $url, '/documents/calls/H1' ) ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'name'   => 'projects/test-proj/databases/(default)/documents/calls/H1',
							'fields' => array(
								'durum'  => array( 'stringValue' => 'serviste' ),
								'tip'    => array( 'stringValue' => 'hesap' ),
								'masaNo' => array( 'stringValue' => 'masa-5' ),
							),
						)
					),
				);
			}

			return array(
				'response' => array( 'code' => 404 ),
				'body'     => '',
			);
		};

		$sonuc = QRMS_SP_Veri::durum_degistir( 'H1', 'serviste', 'tamamlandi' );

		qrms_assert_true( true === $sonuc, 'durum değişikliği başarılı' );
		qrms_assert_same( 1, (int) get_option( $epoch_anahtari ), 'masa oturumu kapatıldı (epoch arttı)' );

		delete_option( $epoch_anahtari );
		$GLOBALS['qrms_test']['http'] = null;
		delete_option( 'qmo_firebase_sa' );
	}
);

qrms_test(
	'GÜVENLİK: "sipariş" tipi kayıt tamamlandığında masa oturumu KAPATILMAZ',
	function () {
		require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-oturum.php';

		update_option(
			'qmo_firebase_sa',
			wp_json_encode(
				array(
					'project_id'   => 'test-proj',
					'client_email' => 'sa@test.iam.gserviceaccount.com',
					'private_key'  => 'test-key',
				)
			)
		);
		set_transient(
			'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ),
			'test-token',
			3500
		);

		$epoch_anahtari = 'qr_masa_epoch_' . md5( 'masa-6' );
		delete_option( $epoch_anahtari );

		$GLOBALS['qrms_test']['http'] = function ( $url ) {
			if ( false !== strpos( $url, '/documents/calls/S1' ) ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'name'   => 'projects/test-proj/databases/(default)/documents/calls/S1',
							'fields' => array(
								'durum'  => array( 'stringValue' => 'serviste' ),
								'tip'    => array( 'stringValue' => 'siparis' ),
								'masaNo' => array( 'stringValue' => 'masa-6' ),
							),
						)
					),
				);
			}

			return array(
				'response' => array( 'code' => 404 ),
				'body'     => '',
			);
		};

		$sonuc = QRMS_SP_Veri::durum_degistir( 'S1', 'serviste', 'tamamlandi' );

		qrms_assert_true( true === $sonuc, 'durum değişikliği başarılı' );
		qrms_assert_false( (bool) get_option( $epoch_anahtari ), 'sipariş tamamlanması masa oturumunu kapatmaz' );

		$GLOBALS['qrms_test']['http'] = null;
		delete_option( 'qmo_firebase_sa' );
	}
);
