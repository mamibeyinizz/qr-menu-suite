<?php
/**
 * AJAX: garson_cagir / hesap_iste / qrservis_call — garson ve hesap çağrısı.
 *
 * GÜVENLİK:
 *   - Masa numarası ARTIK $_POST['masa_no'] değerinden alınmıyor. Eskiden
 *     istemci istediği masa numarasını gönderebiliyor, başka masaya çağrı
 *     düşürebiliyordu. Şimdi doğrulanmış oturum cookie'sinden okunuyor.
 *   - Her istek nonce + geçerli oturum ister.
 *   - IP + masa bazlı hız sınırı: garson çağrısı 60 saniyede bir, hesap
 *     isteği 180 saniyede bir (qmo_cagri_bekleme filtresiyle değiştirilebilir
 *     — bkz. qmo_cagri_gonder()).
 *
 * TEKİLLEŞTİRME: Aynı şube + masa + tip için durumu "bekliyor" olan çağrı
 * varken yenisi OLUŞTURULMAZ (garson telefonunda yinelenen kayıt ve yeniden
 * ses olmasın). Yanıt { mevcut: true, cagriId, olusturma } döner. Mevcut çağrı
 * okunamazsa (Firestore hatası/zaman aşımı) eski davranışa düşülür: müşteri
 * çağrısı kaybolmaz, en kötü ihtimalle yinelenen çağrı oluşur.
 *
 * DURUM UCU: cagri_durum — ön yüz bekleyen çağrısının durumunu (bekliyor |
 * onaylandi | iptal | yok) yoklar. Yalnız KENDİ masasının çağrısı sorgulanabilir.
 *
 * BAĞLANTI MODU (QMO_Baglanti::mod()):
 *   - 'anahtar'       : çağrı imzalı createCall ucuyla, durum callStatus ile gider.
 *                       Tekilleştirme sunucudadır (istemci tarafı sorgu atlanır).
 *                       callStatus masa döndürmediği için çağrı kimliği masaya
 *                       transient ile bağlanır; başka masanın kimliği sorulmaz.
 *   - 'servis_hesabi' : bugünkü Firestore (servis hesabı) yolu, birebir aynı.
 *
 * @package QR_Menu_Official
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_garson_cagir', 'qmo_ajax_garson_cagir' );
add_action( 'wp_ajax_nopriv_garson_cagir', 'qmo_ajax_garson_cagir' );

add_action( 'wp_ajax_hesap_iste', 'qmo_ajax_hesap_iste' );
add_action( 'wp_ajax_nopriv_hesap_iste', 'qmo_ajax_hesap_iste' );

// [qr_garson_hesap] kısa kodunun kullandığı birleşik uç.
add_action( 'wp_ajax_qrservis_call', 'qmo_ajax_cagri' );
add_action( 'wp_ajax_nopriv_qrservis_call', 'qmo_ajax_cagri' );

// Bekleyen çağrının durumu (buttons.js yoklar).
add_action( 'wp_ajax_cagri_durum', 'qmo_ajax_cagri_durum' );
add_action( 'wp_ajax_nopriv_cagri_durum', 'qmo_ajax_cagri_durum' );

/**
 * Tekilleştirmede bir "bekliyor" çağrının geçerli sayılacağı en uzun yaş (sn).
 * Daha eskisi unutulmuş sayılır; yeni çağrı oluşturulur (aksi hâlde müşteri
 * sonsuza kadar eski bir kayda bağlanırdı). qmo_cagri_tekil_azami_sn ile değişir.
 */
if ( ! defined( 'QMO_CAGRI_TEKIL_AZAMI_SN' ) ) {
	define( 'QMO_CAGRI_TEKIL_AZAMI_SN', 7200 );
}

/**
 * Durum ucu hız sınırı: pencere (sn) ve pencere başına azami istek.
 * Ön yüz 20 sn'de bir sorar (dakikada 3); iki buton + yenileme payı bırakılır.
 */
if ( ! defined( 'QMO_CAGRI_DURUM_PENCERE_SN' ) ) {
	define( 'QMO_CAGRI_DURUM_PENCERE_SN', 60 );
}
if ( ! defined( 'QMO_CAGRI_DURUM_AZAMI' ) ) {
	define( 'QMO_CAGRI_DURUM_AZAMI', 12 );
}

/**
 * SAF: Firestore'dan gelen bekleyen çağrı sonucu tekilleştirme kararına çevrilir.
 *
 * @param array|null|WP_Error $bulunan Firestore sorgu sonucu (QMO_Firestore::bekleyen_cagri_bul).
 * @param int                 $simdi   Şimdiki zaman (unix).
 * @param int                 $azami   Geçerli sayılacak en uzun yaş (sn).
 * @return array{id:string,olusturma:string}|null Mevcut çağrı varsa kimliği; yoksa/okunamadıysa/eskiyse null.
 */
if ( ! function_exists( 'qmo_cagri_tekil_karar' ) ) {
	function qmo_cagri_tekil_karar( $bulunan, $simdi, $azami = QMO_CAGRI_TEKIL_AZAMI_SN ) {
		if ( ! is_array( $bulunan ) || empty( $bulunan['id'] ) ) {
			return null; // yok VEYA okunamadı → çağrı oluşturulur.
		}
		$id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $bulunan['id'] );
		if ( '' === $id ) {
			return null;
		}
		$olusturma = isset( $bulunan['createdAt'] ) ? (string) $bulunan['createdAt'] : '';
		$ts        = '' !== $olusturma ? strtotime( $olusturma ) : false;
		if ( false === $ts ) {
			return null; // zamanı bilinmeyen kayıt güvenilmez: yenisini oluştur.
		}
		if ( ( (int) $simdi - (int) $ts ) > (int) $azami ) {
			return null; // unutulmuş eski kayıt.
		}
		return array(
			'id'        => $id,
			'olusturma' => $olusturma,
		);
	}
}

/**
 * SAF: çağrı belgesini ön yüzün anladığı duruma çevirir.
 *
 * Başka masanın / başka şubenin / garson-hesap dışı tipin çağrısı "yok" döner
 * (varlığı sızdırılmaz).
 *
 * @param array|null $belge Normalize Firestore belgesi.
 * @param string     $masa  Oturumdaki masa.
 * @param string     $sube  Bu sitenin şube kimliği.
 * @return string 'bekliyor' | 'onaylandi' | 'iptal' | 'yok'
 */
if ( ! function_exists( 'qmo_cagri_durum_coz' ) ) {
	function qmo_cagri_durum_coz( $belge, $masa, $sube ) {
		if ( ! is_array( $belge ) ) {
			return 'yok';
		}
		if ( (string) $masa === '' || ( isset( $belge['masaNo'] ) ? (string) $belge['masaNo'] : '' ) !== (string) $masa ) {
			return 'yok';
		}
		if ( ( isset( $belge['branchId'] ) ? (string) $belge['branchId'] : '' ) !== (string) $sube ) {
			return 'yok';
		}
		if ( ! in_array( isset( $belge['tip'] ) ? $belge['tip'] : '', array( 'garson', 'hesap' ), true ) ) {
			return 'yok';
		}
		$durum = isset( $belge['durum'] ) ? (string) $belge['durum'] : '';
		if ( 'bekliyor' === $durum ) {
			return 'bekliyor';
		}
		if ( 'iptal' === $durum ) {
			return 'iptal';
		}
		// Garson uygulaması onayladıktan sonraki durumlar (WordPress/uygulama yazar).
		if ( in_array( $durum, array( 'onaylandi', 'hazirlaniyor', 'serviste', 'tamamlandi' ), true ) ) {
			return 'onaylandi';
		}
		return 'yok';
	}
}

/**
 * Çağrılar imzalı site uçlarından mı gidiyor? ('anahtar' modu.)
 *
 * @return bool
 */
if ( ! function_exists( 'qmo_cagri_anahtar_modu' ) ) {
	function qmo_cagri_anahtar_modu() {
		return class_exists( 'QMO_Baglanti' ) && 'anahtar' === QMO_Baglanti::mod();
	}
}

/**
 * Garson çağır.
 */
if ( ! function_exists( 'qmo_ajax_garson_cagir' ) ) {
	function qmo_ajax_garson_cagir() {
		qmo_cagri_gonder( 'garson' );
	}
}

/**
 * Hesap iste.
 */
if ( ! function_exists( 'qmo_ajax_hesap_iste' ) ) {
	function qmo_ajax_hesap_iste() {
		qmo_cagri_gonder( 'hesap' );
	}
}

/**
 * Tip parametresi alan birleşik uç.
 */
if ( ! function_exists( 'qmo_ajax_cagri' ) ) {
	function qmo_ajax_cagri() {
		// Nonce her koşulda önce doğrulanır.
		qmo_nonce_dogrula();

		$tip = isset( $_POST['tip'] ) ? sanitize_key( wp_unslash( $_POST['tip'] ) ) : '';
		if ( ! in_array( $tip, array( 'garson', 'hesap' ), true ) ) {
			wp_send_json_error( array( 'msg' => qmo_ceviri_chat( __( 'Geçersiz istek', 'qrms' ) ) ), 400 );
		}
		qmo_cagri_gonder( $tip );
	}
}

/**
 * Çağrıyı doğrula, sınırla ve Firestore'a yaz.
 *
 * @param string $tip 'garson' | 'hesap'.
 */
if ( ! function_exists( 'qmo_cagri_gonder' ) ) {
	function qmo_cagri_gonder( $tip ) {
		// Nonce + geçerli masa oturumu. Başarısızsa burada sonlanır.
		$sess = qmo_oturum_zorla();

		// Masa DAİMA oturumdan; istemcinin gönderdiği masa_no yok sayılır.
		$masa = $sess['masa'];

		$anahtar_modu = qmo_cagri_anahtar_modu();
		if ( ! $anahtar_modu && ! QMO_Firestore::hazir_mi() ) {
			wp_send_json_error( array( 'msg' => qmo_ceviri_chat( __( 'Çağrı sistemi şu anda kullanılamıyor.', 'qrms' ) ) ), 503 );
		}

		// Hız sınırı: aynı masa + aynı IP.
		//
		// Garson: 60sn — spam koruması, backend davranışı DEĞİŞMEDİ.
		// Hesap: 180sn — 60sn'lik eski pencere hem hız sınırı hem de
		// frontend'in "✓ İstendi" görünürlük süresi olarak kullanılıyordu
		// (bkz. buttons.js cooldownBaslat, yanıttaki 'cooldown' alanını okur);
		// ama hesabın gerçekten getirilmesi genelde 60sn'den uzun sürer, bu
		// yüzden buton 60. saniyede sessizce "Hesap İste"ye dönüp istek hiç
		// yapılmamış gibi yanlış bir sinyal veriyordu. Bu, rate-limit'i
		// gevşetmek İÇİN değil, rate-limit'in zaten temsil ettiği "bu istek
		// hâlâ işleniyor" penceresini gerçeğe daha yakın kılmak içindir — aynı
		// $saniye hem hız sınırına hem yanıttaki cooldown'a gider, iki ayrı
		// sistem icat edilmedi. Aynı filtreyle (tip parametresiyle) her
		// zamanki gibi override edilebilir.
		$saniye = (int) apply_filters( 'qmo_cagri_bekleme', ( 'hesap' === $tip ? 180 : 60 ), $tip );
		if ( ! qmo_hiz_siniri( 'cagri_' . $tip, $masa, $saniye ) ) {
			wp_send_json_error( array( 'msg' => qmo_ceviri_chat( __( 'Çağrınız iletildi, lütfen bekleyin.', 'qrms' ) ) ), 429 );
		}

		// Analitik, Firestore'dan BAĞIMSIZ ve bağlantı bırakılmadan ÖNCE.
		// Hız sınırına takılan çağrılar buraya gelmez — spam sayacı şişmez.
		// Tekilleştirilen basış ("Tekrar hatırlat" dahil) de bir müşteri isteği
		// olduğundan burada sayılır; yalnızca Firestore'a ikinci belge yazılmaz.
		qmo_analitik_yaz(
			array(
				'event_type' => ( 'hesap' === $tip ) ? 'bill_request' : 'waiter_call',
				'masa_no'    => $masa,
			)
		);

		if ( $anahtar_modu ) {
			qmo_cagri_gonder_anahtar( $sess, $tip, $saniye );
			return;
		}

		// Firestore istekleri (sorgu + yazım) en çok 4 + 15 saniye sürebilir;
		// bağlantı o süre boyunca kullanılmayacağı için bırakılır.
		$db_kapali = qmo_db_serbest_birak();

		// Tekilleştirme: aynı masadan aynı tipte BEKLEYEN çağrı varsa yenisini
		// oluşturma. Tek sorgu, limit 1 (bkz. QMO_Firestore::bekleyen_cagri_bul).
		// Sorgu başarısızsa $mevcut null olur ve çağrı eskisi gibi oluşturulur.
		$bulunan = QMO_Firestore::bekleyen_cagri_bul( $masa, $tip );
		if ( is_wp_error( $bulunan ) ) {
			qmo_log( 'Bekleyen çağrı sorgulanamadı, çağrı yine de oluşturulacak: ' . $bulunan->get_error_message() );
		}
		$mevcut = qmo_cagri_tekil_karar(
			$bulunan,
			time(),
			(int) apply_filters( 'qmo_cagri_tekil_azami_sn', QMO_CAGRI_TEKIL_AZAMI_SN, $tip )
		);

		// Yeni çağrı yalnızca bekleyen yoksa yazılır (garsona ikinci bildirim gitmez).
		$sonuc = $mevcut ? null : QMO_Firestore::cagri_olustur_kayit( $masa, $tip );

		// Yanıtı basmadan önce geri bağlan: wp_send_json_* → wp_die zinciri
		// (ve shutdown kancaları) veritabanına dokunabilir.
		qmo_db_geri_baglan( $db_kapali );

		if ( $mevcut ) {
			wp_send_json_success(
				array(
					'msg'       => qmo_ceviri_chat( __( 'İletildi', 'qrms' ) ),
					'mesaj'     => qmo_ceviri_chat( __( 'Talep alındı.', 'qrms' ) ),
					'cooldown'  => $saniye,
					'mevcut'    => true,
					'cagriId'   => $mevcut['id'],
					'olusturma' => $mevcut['olusturma'],
					'masa'      => $masa,
				)
			);
			return;
		}

		if ( is_wp_error( $sonuc ) ) {
			qmo_log( 'Çağrı yazılamadı: ' . $sonuc->get_error_message() );
			wp_send_json_error( array( 'msg' => qmo_ceviri_chat( __( 'Çağrı iletilemedi, lütfen tekrar deneyin.', 'qrms' ) ) ), 500 );
			return;
		}

		// 'cooldown': frontend'in başarı sonrası kilit süresini backend'deki
		// gerçek hız sınırıyla senkronlaması için eklenir (additive — eski
		// istemciler bu alanı okumaz, kırılmaz).
		wp_send_json_success(
			array(
				'msg'      => qmo_ceviri_chat( __( 'İletildi', 'qrms' ) ),
				'mesaj'    => qmo_ceviri_chat( __( 'Talep alındı.', 'qrms' ) ),
				'cooldown' => $saniye,
				// additive: ön yüz bu kimlikle durumu yoklar. Eski önbellekli JS okumaz.
				'mevcut'    => false,
				'cagriId'   => $sonuc['id'],
				'olusturma' => $sonuc['olusturma'],
				'masa'      => $masa,
			)
		);
	}
}

/**
 * 'anahtar' modu: imzalı createCall. Tekilleştirme sunucuda (aynı şube + masa + tip
 * için bekleyen çağrı varsa aynı kimlik, yeni:false). Yanıt şekli Firestore yoluyla aynı.
 *
 * istemciKimligi kovası varsayılan olarak hız sınırı penceresidir (garson 60 sn,
 * hesap 180 sn): sınırı geçen her basış yeni kovaya düşer, böylece onaylanmış bir
 * çağrının ardından gelen yeni çağrı eski kimliğe bağlanıp yutulmaz.
 * qmo_cagri_istemci_kova_sn filtresiyle değişir.
 *
 * @param array  $sess   Oturum (masa, issued).
 * @param string $tip    garson | hesap.
 * @param int    $saniye Hız sınırı penceresi (yanıttaki cooldown).
 * @return void
 */
if ( ! function_exists( 'qmo_cagri_gonder_anahtar' ) ) {
	function qmo_cagri_gonder_anahtar( $sess, $tip, $saniye ) {
		$masa    = (string) $sess['masa'];
		$kova    = (int) apply_filters( 'qmo_cagri_istemci_kova_sn', $saniye, $tip );
		$istemci = QMO_Baglanti::istemci_kimligi( $masa, isset( $sess['issued'] ) ? (int) $sess['issued'] : 0, $tip, $kova, time() );

		$db_kapali = qmo_db_serbest_birak();
		$sonuc     = QMO_Baglanti::cagri_olustur( $masa, $tip, $istemci );
		qmo_db_geri_baglan( $db_kapali );

		if ( is_wp_error( $sonuc ) ) {
			qmo_log( 'Çağrı (createCall) iletilemedi: ' . $sonuc->get_error_code() );
			wp_send_json_error( array( 'msg' => qmo_ceviri_chat( __( 'Çağrı iletilemedi, lütfen tekrar deneyin.', 'qrms' ) ) ), 500 );
			return;
		}

		QMO_Baglanti::cagri_sahibi_yaz( $sonuc['id'], $masa );

		wp_send_json_success(
			array(
				'msg'       => qmo_ceviri_chat( __( 'İletildi', 'qrms' ) ),
				'mesaj'     => qmo_ceviri_chat( __( 'Talep alındı.', 'qrms' ) ),
				'cooldown'  => $saniye,
				'mevcut'    => ! $sonuc['yeni'],
				'cagriId'   => $sonuc['id'],
				// Sunucu oluşturma zamanını döndürmez; yeni çağrıda şimdi, mevcutta boş
				// (ön yüz boş/eski zamanı "şimdi" sayar).
				'olusturma' => $sonuc['yeni'] ? gmdate( 'Y-m-d\TH:i:s\Z' ) : '',
				'masa'      => $masa,
			)
		);
	}
}

/**
 * Bekleyen çağrının durumu: { durum: bekliyor|onaylandi|iptal|yok, cagriId }.
 *
 * Nonce + masa oturumu zorunlu; oturum çerezi YENİLENMEZ (yoklama, müşteri
 * etkinliği sayılıp boşta kalma süresini uzatmamalı). Hız sınırı: masa + IP
 * başına pencerede azami QMO_CAGRI_DURUM_AZAMI istek. Çağrı oturumdaki masaya
 * ait değilse "yok" döner. Firestore okunamazsa 503 (ön yüz durumu korur).
 * Maliyet: istek başına 1 belge okuması.
 */
if ( ! function_exists( 'qmo_ajax_cagri_durum' ) ) {
	function qmo_ajax_cagri_durum() {
		qmo_nonce_dogrula();

		$sess = qmo_oturum();
		if ( ! $sess ) {
			wp_send_json_error(
				array(
					'kod'   => 'oturum_bitti',
					'mesaj' => qmo_ceviri_chat( __( 'Oturum süreniz doldu. Devam etmek için masadaki QR kodu tekrar okutun.', 'qrms' ) ),
				),
				403
			);
			return;
		}
		$masa = $sess['masa'];

		$id = isset( $_POST['cagriId'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', sanitize_text_field( wp_unslash( $_POST['cagriId'] ) ) ) : '';
		if ( '' === $id || strlen( $id ) > 64 ) {
			wp_send_json_error( array( 'msg' => qmo_ceviri_chat( __( 'Geçersiz istek', 'qrms' ) ) ), 400 );
			return;
		}

		$anahtar_modu = qmo_cagri_anahtar_modu();
		if ( ! $anahtar_modu && ! QMO_Firestore::hazir_mi() ) {
			wp_send_json_error( array( 'kod' => 'gecici', 'msg' => qmo_ceviri_chat( __( 'Çağrı sistemi şu anda kullanılamıyor.', 'qrms' ) ) ), 503 );
			return;
		}

		$sayac = qmo_sayac_arttir( 'qmo_cd_' . md5( $masa . '|' . qmo_ip_hash() ), QMO_CAGRI_DURUM_PENCERE_SN );
		if ( $sayac > QMO_CAGRI_DURUM_AZAMI ) {
			wp_send_json_error( array( 'kod' => 'limit', 'msg' => qmo_ceviri_chat( __( 'Çağrınız iletildi, lütfen bekleyin.', 'qrms' ) ) ), 429 );
			return;
		}

		if ( $anahtar_modu ) {
			// callStatus masa döndürmez: kimlik bu masaya bağlı değilse sunucuya sorulmaz.
			if ( QMO_Baglanti::cagri_sahibi( $id ) !== (string) $masa ) {
				wp_send_json_success( array( 'durum' => 'yok', 'cagriId' => $id ) );
				return;
			}
			$db_kapali = qmo_db_serbest_birak();
			$d         = QMO_Baglanti::cagri_durumu( $id, 5 );
			qmo_db_geri_baglan( $db_kapali );

			if ( is_wp_error( $d ) ) {
				wp_send_json_error( array( 'kod' => 'gecici', 'msg' => qmo_ceviri_chat( __( 'Bağlantı hatası oluştu.', 'qrms' ) ) ), 503 );
				return;
			}
			$belge = 'yok' === $d['durum'] ? null : array(
				'masaNo'   => (string) $masa,
				'branchId' => QMO_Firestore::branch_id(),
				'tip'      => $d['tip'],
				'durum'    => $d['durum'],
			);
			wp_send_json_success(
				array(
					'durum'   => qmo_cagri_durum_coz( $belge, $masa, QMO_Firestore::branch_id() ),
					'cagriId' => $id,
				)
			);
			return;
		}

		$db_kapali = qmo_db_serbest_birak();
		$belge     = QMO_Firestore::call_oku( $id, 5 );
		qmo_db_geri_baglan( $db_kapali );

		if ( is_wp_error( $belge ) ) {
			if ( 'bulunamadi' === $belge->get_error_code() ) {
				$belge = null; // silinmiş/yok → "yok".
			} else {
				wp_send_json_error( array( 'kod' => 'gecici', 'msg' => qmo_ceviri_chat( __( 'Bağlantı hatası oluştu.', 'qrms' ) ) ), 503 );
				return;
			}
		}

		wp_send_json_success(
			array(
				'durum'   => qmo_cagri_durum_coz( $belge, $masa, QMO_Firestore::branch_id() ),
				'cagriId' => $id,
			)
		);
	}
}
