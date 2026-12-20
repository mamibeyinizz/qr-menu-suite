<?php
/**
 * Servis Paneli veri katmanı.
 *
 * Müşteri siparişleri ve garson/hesap çağrıları Firestore'daki `calls`
 * koleksiyonuna yazılır (bkz. qr-chatbot modülü). Bu sınıf o kayıtları okur,
 * panelin beklediği biçime çevirir ve durum değişikliklerini geri yazar.
 *
 * Firestore anahtarı TARAYICIYA ÇIKMAZ: panel kendi sunucusundaki AJAX ucunu
 * çağırır, Firestore'a yalnızca PHP tarafı service account ile gider.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Panel verisi.
 */
class QRMS_SP_Veri {

	/** Ayarlar option'ı. */
	const OPTION = 'qrms_sp_ayarlar';

	/** Sunucu tarafı kısa önbellek (saniye). */
	const ONBELLEK = 3;

	/** Önbellek anahtarı. */
	const ONBELLEK_ANAHTAR = 'qrms_sp_liste';

	/**
	 * Durum akışı: hangi durumdan hangilerine geçilebilir?
	 *
	 * Geçerli olmayan sıçramalar (ör. "bekliyor" → "tamamlandi") reddedilir;
	 * aksi hâlde eş zamanlı iki panelden gelen tıklamalar siparişi
	 * hazırlanmadan tamamlanmış gösterebilirdi.
	 *
	 * @return array<string,string[]>
	 */
	public static function akis() {
		return array(
			'bekliyor'    => array( 'hazirlaniyor', 'iptal' ),
			'hazirlaniyor' => array( 'serviste', 'bekliyor', 'iptal' ),
			'serviste'    => array( 'tamamlandi', 'hazirlaniyor', 'iptal' ),
			'tamamlandi'  => array(),
			'iptal'       => array(),
		);
	}

	/**
	 * Tipe göre durum akışı.
	 *
	 * Garson ve hesap çağrılarında hazırlık/servis aşaması yoktur: onay
	 * çağrıyı doğrudan kapatır. Sipariş akışı aynen kalır. Firestore'daki
	 * gerçek durum değerleri değişmez; fark yalnızca panelin görüntü
	 * eşlemesi ve geçiş kurallarındadır.
	 *
	 * @param string $tip siparis | garson | hesap.
	 * @return array<string,string[]>
	 */
	public static function akis_tip( $tip ) {
		if ( self::cagri_tipi_mi( $tip ) ) {
			return array(
				'bekliyor'   => array( 'tamamlandi', 'iptal' ),
				'tamamlandi' => array(),
				'iptal'      => array(),
			);
		}

		return self::akis();
	}

	/**
	 * Tip garson/hesap çağrısı mı?
	 *
	 * @param mixed $tip Tip.
	 * @return bool
	 */
	public static function cagri_tipi_mi( $tip ) {
		return is_string( $tip ) && in_array( $tip, array( 'garson', 'hesap' ), true );
	}

	/**
	 * Ham Firestore durumunu tipe göre panel durumuna çevirir.
	 *
	 * Android uygulaması onayda "onaylandi" yazar.
	 *   - garson/hesap: onaylandi, hazirlaniyor, serviste, tamamlandi => tamamlandi.
	 *   - siparis: onaylandi => hazirlaniyor.
	 * Akışta olmayan/boş değer "bekliyor"a düşer (kayıt kaybolmasın).
	 *
	 * @param mixed  $durum Ham durum.
	 * @param string $tip   Kayıt tipi.
	 * @return string durumlar() anahtarlarından biri.
	 */
	public static function panel_durumu( $durum, $tip = 'siparis' ) {
		$durum = is_scalar( $durum ) ? sanitize_key( (string) $durum ) : '';

		if ( self::cagri_tipi_mi( $tip ) ) {
			if ( 'iptal' === $durum || 'bekliyor' === $durum ) {
				return $durum;
			}

			if ( in_array( $durum, array( 'onaylandi', 'hazirlaniyor', 'serviste', 'tamamlandi' ), true ) ) {
				return 'tamamlandi';
			}

			return 'bekliyor';
		}

		if ( 'onaylandi' === $durum ) {
			return 'hazirlaniyor';
		}

		return isset( self::akis()[ $durum ] ) ? $durum : 'bekliyor';
	}

	/**
	 * Panelin istediği durumun Firestore'a yazılacak gerçek değeri.
	 *
	 * Uygulama garson/hesap çağrısında yalnızca "bekliyor", "onaylandi" ve
	 * "iptal" bilir; tanımadığı bir değer (tamamlandi) çağrıyı uygulamada
	 * sonsuza dek bekliyor gibi gösterirdi. Bu yüzden çağrı tiplerinde panelin
	 * "tamamlandi"sı "onaylandi" olarak yazılır. Sipariş değişmez.
	 *
	 * @param string $yeni Panel durumu.
	 * @param string $tip  Kayıt tipi.
	 * @return string
	 */
	public static function yazilacak_durum( $yeni, $tip ) {
		if ( 'tamamlandi' === $yeni && self::cagri_tipi_mi( $tip ) ) {
			return 'onaylandi';
		}

		return $yeni;
	}

	/**
	 * Durum değişiminde Firestore'a yazılacak alan haritası.
	 *
	 * SAF fonksiyondur; testler doğrudan çağırır. Uygulamanın alan adları
	 * (onaylandiAt, iptalAt, iptalEdenAd, onaylayanAd) aiapp deposundaki
	 * Models.kt / AppViewModel.kt ile doğrulandı.
	 *
	 * @param string $yeni   Panel hedef durumu.
	 * @param string $tip    Kayıt tipi.
	 * @param array  $mevcut Firestore'daki güncel belge (çözülmüş).
	 * @param string $uid    Kullanıcı kimliği.
	 * @param string $ad     Kullanıcı görünen adı.
	 * @param int    $simdi  Unix zamanı.
	 * @return array Firestore fields haritası.
	 */
	public static function yazma_alanlari( $yeni, $tip, array $mevcut, $uid, $ad, $simdi ) {
		$zaman = gmdate( 'Y-m-d\TH:i:s\Z', (int) $simdi );

		$alan = array(
			'durum'        => array( 'stringValue' => self::yazilacak_durum( $yeni, $tip ) ),
			'onaylayanUid' => array( 'stringValue' => (string) $uid ),
			'onaylayanAd'  => array( 'stringValue' => (string) $ad ),
			'guncellendi'  => array( 'timestampValue' => $zaman ),
		);

		if ( 'iptal' === $yeni ) {
			$alan['iptalAt']      = array( 'timestampValue' => $zaman );
			$alan['iptalEdenAd']  = array( 'stringValue' => (string) $ad );
		} elseif ( in_array( $yeni, array( 'tamamlandi', 'hazirlaniyor', 'serviste' ), true )
			&& empty( $mevcut['onaylandiAt'] ) ) {
			// Uygulamanın yazdığı onay zamanı ezilmez; yalnızca boşsa yazılır.
			$alan['onaylandiAt'] = array( 'timestampValue' => $zaman );
		}

		return $alan;
	}

	/**
	 * Durumların görünen adları ve sütun sırası.
	 *
	 * @return array<string,string>
	 */
	public static function durumlar() {
		return array(
			'bekliyor'     => __( 'Bekliyor', 'qrms' ),
			'hazirlaniyor' => __( 'Hazırlanıyor', 'qrms' ),
			'serviste'     => __( 'Serviste', 'qrms' ),
			'tamamlandi'   => __( 'Tamamlandı', 'qrms' ),
			'iptal'        => __( 'İptal', 'qrms' ),
		);
	}

	/**
	 * Kayıt tipleri.
	 *
	 * @return array<string,string>
	 */
	public static function tipler() {
		return array(
			'siparis' => __( 'Sipariş', 'qrms' ),
			'garson'  => __( 'Garson', 'qrms' ),
			'hesap'   => __( 'Hesap', 'qrms' ),
		);
	}

	/**
	 * Geçiş geçerli mi?
	 *
	 * @param string $eski Mevcut durum.
	 * @param string $yeni Hedef durum.
	 * @param string $tip  Kayıt tipi (varsayılan: siparis).
	 * @return bool
	 */
	public static function gecis_gecerli( $eski, $yeni, $tip = 'siparis' ) {
		$akis = self::akis_tip( $tip );

		if ( ! isset( $akis[ $eski ] ) ) {
			return false;
		}

		return in_array( $yeni, $akis[ $eski ], true );
	}

	/* -----------------------------------------------------------------
	   AYARLAR
	----------------------------------------------------------------- */

	/**
	 * Varsayılan ayarlar.
	 *
	 * @return array
	 */
	public static function ayar_varsayilan() {
		return array(
			'ses'          => 1,
			'esik_sari'    => 180,
			'esik_kirmizi' => 420,
			'yenileme'     => 5,
			'tamam_penceresi' => 2,
			'tipler'       => array( 'siparis', 'garson', 'hesap' ),
		);
	}

	/**
	 * Kayıtlı ayarlar.
	 *
	 * @return array
	 */
	public static function ayarlar() {
		$kayitli = get_option( self::OPTION, array() );

		if ( ! is_array( $kayitli ) ) {
			$kayitli = array();
		}

		return array_merge( self::ayar_varsayilan(), $kayitli );
	}

	/**
	 * Ayarları temizler.
	 *
	 * @param array $raw Ham veri.
	 * @return array
	 */
	public static function ayar_temizle( $raw ) {
		$v   = self::ayar_varsayilan();
		$raw = is_array( $raw ) ? $raw : array();

		$v['ses'] = empty( $raw['ses'] ) ? 0 : 1;

		$v['esik_sari']    = max( 30, min( 3600, absint( isset( $raw['esik_sari'] ) ? $raw['esik_sari'] : 180 ) ) );
		$v['esik_kirmizi'] = max( 60, min( 7200, absint( isset( $raw['esik_kirmizi'] ) ? $raw['esik_kirmizi'] : 420 ) ) );

		// Kırmızı eşik sarıdan küçük olamaz; olursa kart doğrudan kırmızıya
		// atlar ve sarı uyarı hiç görünmez.
		if ( $v['esik_kirmizi'] <= $v['esik_sari'] ) {
			$v['esik_kirmizi'] = $v['esik_sari'] + 60;
		}

		$yenileme       = absint( isset( $raw['yenileme'] ) ? $raw['yenileme'] : 5 );
		$v['yenileme']  = max( 3, min( 60, $yenileme ) );

		$v['tamam_penceresi'] = max( 1, min( 24, absint( isset( $raw['tamam_penceresi'] ) ? $raw['tamam_penceresi'] : 2 ) ) );

		$tipler = array();

		foreach ( (array) ( isset( $raw['tipler'] ) ? $raw['tipler'] : array() ) as $tip ) {
			$tip = sanitize_key( $tip );

			if ( isset( self::tipler()[ $tip ] ) ) {
				$tipler[] = $tip;
			}
		}

		// Hiç tip seçilmemişse panel boş kalırdı; hepsine dönülür.
		$v['tipler'] = empty( $tipler ) ? array_keys( self::tipler() ) : $tipler;

		return $v;
	}

	/* -----------------------------------------------------------------
	   OKUMA
	----------------------------------------------------------------- */

	/**
	 * Firestore yapılandırılmış mı?
	 *
	 * @return bool
	 */
	public static function hazir_mi() {
		return class_exists( 'QMO_Firestore' ) && QMO_Firestore::hazir_mi();
	}

	/** Firestore sorgu sınırı (QMO_Firestore::call_listele üst sınırı). */
	const SORGU_LIMIT = 200;

	/** Çekme penceresinin alt sınırı (saat). */
	const CEKME_SAAT = 24;

	/**
	 * Panelin göstereceği kayıtlar.
	 *
	 * @return array|WP_Error
	 */
	public static function kayitlar() {
		$veri = self::panel_verisi();

		return is_wp_error( $veri ) ? $veri : $veri['kayitlar'];
	}

	/**
	 * Kayıtlar + sorgu sınırı doldu mu bilgisi.
	 *
	 * Çekme penceresi en az 24 saattir; kapanmışlar sonra PHP'de
	 * tamam_penceresi'ne göre süzülür, açık kayıtlar her zaman kalır.
	 * Sorgu en yeni 200 belgeyi getirir; doluysa en eski (büyük olasılıkla
	 * hâlâ açık) kayıtlar eksik olabilir, panel bunu uyarıyla bildirir.
	 *
	 * @return array|WP_Error array{kayitlar:array,kesildi:bool}
	 */
	public static function panel_verisi() {
		if ( ! self::hazir_mi() ) {
			return new WP_Error( 'firebase', __( 'Firebase yapılandırılmamış.', 'qrms' ) );
		}

		$onbellek = get_transient( self::ONBELLEK_ANAHTAR );

		if ( is_array( $onbellek ) && isset( $onbellek['kayitlar'] ) ) {
			return $onbellek;
		}

		$ayar = self::ayarlar();

		$saat  = max( self::CEKME_SAAT, (int) $ayar['tamam_penceresi'] );
		$since = gmdate( 'Y-m-d\TH:i:s\Z', time() - ( $saat * HOUR_IN_SECONDS ) );

		$ham = QMO_Firestore::call_listele(
			array(
				'since' => $since,
				'limit' => self::SORGU_LIMIT,
			)
		);

		if ( is_wp_error( $ham ) ) {
			return $ham;
		}

		$masalar = self::masa_adlari();
		$kayit   = array();

		foreach ( $ham as $doc ) {
			$normal = self::normalize( $doc, $masalar );

			if ( null === $normal ) {
				continue;
			}

			if ( ! in_array( $normal['tip'], $ayar['tipler'], true ) ) {
				continue;
			}

			$kayit[] = $normal;
		}

		$sonuc = array(
			'kayitlar' => self::pencere_filtrele( $kayit, time(), (int) $ayar['tamam_penceresi'] * HOUR_IN_SECONDS ),
			'kesildi'  => count( $ham ) >= self::SORGU_LIMIT,
		);

		// Aynı anda birden çok panel açıkken Firestore kotası boşuna
		// tükenmesin: üç saniyelik kısa önbellek beş ekranı tek isteğe indirir.
		set_transient( self::ONBELLEK_ANAHTAR, $sonuc, self::ONBELLEK );

		return $sonuc;
	}

	/**
	 * Firestore belgesini panel kaydına çevirir.
	 *
	 * SAF fonksiyondur; testler doğrudan çağırır.
	 *
	 * @param array $doc     Çözülmüş Firestore belgesi.
	 * @param array $masalar Masa slug => görünen ad.
	 * @return array|null Geçersiz belgede null.
	 */
	public static function normalize( array $doc, array $masalar = array() ) {
		if ( empty( $doc['id'] ) ) {
			return null;
		}

		$tip = isset( $doc['tip'] ) ? sanitize_key( (string) $doc['tip'] ) : '';

		if ( ! isset( self::tipler()[ $tip ] ) ) {
			return null;
		}

		$durum = self::panel_durumu( isset( $doc['durum'] ) ? $doc['durum'] : '', $tip );

		$masa_slug = isset( $doc['masaNo'] ) ? (string) $doc['masaNo'] : '';

		$kalemler = array();

		if ( isset( $doc['items'] ) && is_array( $doc['items'] ) ) {
			foreach ( $doc['items'] as $kalem ) {
				if ( ! is_array( $kalem ) ) {
					continue;
				}

				$kalemler[] = array(
					'ad'    => isset( $kalem['urunAdi'] ) ? (string) $kalem['urunAdi'] : '',
					'adet'  => isset( $kalem['adet'] ) ? max( 1, (int) $kalem['adet'] ) : 1,
					// Müşteri notu kendi dilinde yazılır; qr-chatbot modülü
					// Türkçe çevirisini notTr alanına yazar. İkisi de gösterilir.
					'not'   => isset( $kalem['notOrijinal'] ) ? (string) $kalem['notOrijinal'] : '',
					'notTr' => isset( $kalem['notTr'] ) ? (string) $kalem['notTr'] : '',
					// Sipariş anındaki sunucu birim fiyatı; eski kayıtlarda yok (null).
					'fiyat' => isset( $kalem['birimFiyat'] ) && is_numeric( $kalem['birimFiyat'] ) ? (float) $kalem['birimFiyat'] : null,
				);
			}
		}

		$olusma = isset( $doc['createdAt'] ) ? (string) $doc['createdAt'] : '';
		$zaman  = '' !== $olusma ? strtotime( $olusma ) : 0;

		return array(
			'id'         => (string) $doc['id'],
			'tip'        => $tip,
			'durum'      => $durum,
			'masa'       => $masa_slug,
			'masaAd'     => isset( $masalar[ $masa_slug ] ) ? $masalar[ $masa_slug ] : $masa_slug,
			'kalemler'   => $kalemler,
			'notDili'    => isset( $doc['notDili'] ) ? (string) $doc['notDili'] : '',
			'personel'   => isset( $doc['onaylayanAd'] ) ? (string) $doc['onaylayanAd'] : '',
			'olusma'     => $olusma,
			'olusmaTs'   => $zaman ? $zaman : 0,
			'bitisTs'    => self::bitis_zamani( $durum, $tip, $doc ),
		);
	}

	/**
	 * Alanı Unix zamanına çevirir (yoksa/geçersizse 0).
	 *
	 * @param mixed $deger Firestore'dan çözülmüş zaman metni.
	 * @return int
	 */
	private static function zaman_ts( $deger ) {
		if ( is_int( $deger ) ) {
			return $deger > 0 ? $deger : 0;
		}

		if ( ! is_string( $deger ) || '' === $deger ) {
			return 0;
		}

		$ts = strtotime( $deger );

		return $ts ? (int) $ts : 0;
	}

	/**
	 * Kapanmış kaydın bitiş zamanı (açık kayıtta 0).
	 *
	 *   - iptal: iptalAt, yoksa guncellendi.
	 *   - tamamlandi, garson/hesap: onaylandiAt, yoksa guncellendi.
	 *   - tamamlandi, siparis: guncellendi (son geçiş), yoksa onaylandiAt.
	 *
	 * SAF fonksiyondur.
	 *
	 * @param string $durum Panel durumu.
	 * @param string $tip   Kayıt tipi.
	 * @param array  $doc   Çözülmüş belge.
	 * @return int
	 */
	public static function bitis_zamani( $durum, $tip, array $doc ) {
		if ( 'iptal' !== $durum && 'tamamlandi' !== $durum ) {
			return 0;
		}

		$onay = self::zaman_ts( isset( $doc['onaylandiAt'] ) ? $doc['onaylandiAt'] : '' );
		$gunc = self::zaman_ts( isset( $doc['guncellendi'] ) ? $doc['guncellendi'] : '' );
		$ipt  = self::zaman_ts( isset( $doc['iptalAt'] ) ? $doc['iptalAt'] : '' );

		if ( 'iptal' === $durum ) {
			return $ipt ? $ipt : $gunc;
		}

		if ( self::cagri_tipi_mi( $tip ) ) {
			return $onay ? $onay : $gunc;
		}

		return $gunc ? $gunc : $onay;
	}

	/**
	 * Pencere filtresi: açıklar her zaman, kapananlar yalnızca pencerede.
	 *
	 * Açık = bekliyor/hazirlaniyor/serviste. Kapanmışta ölçüt bitiş zamanı,
	 * yoksa oluşma zamanıdır. SAF fonksiyondur.
	 *
	 * @param array $kayitlar    normalize() çıktıları.
	 * @param int   $simdi       Unix zamanı.
	 * @param int   $pencere_sn  Kapanmışların görüneceği süre (saniye).
	 * @return array
	 */
	public static function pencere_filtrele( array $kayitlar, $simdi, $pencere_sn ) {
		$sinir = (int) $simdi - (int) $pencere_sn;
		$cikti = array();

		foreach ( $kayitlar as $k ) {
			if ( 'tamamlandi' === $k['durum'] || 'iptal' === $k['durum'] ) {
				$ts = ! empty( $k['bitisTs'] ) ? $k['bitisTs'] : $k['olusmaTs'];

				if ( $ts && $ts < $sinir ) {
					continue;
				}
			}

			$cikti[] = $k;
		}

		return $cikti;
	}

	/**
	 * Masa slug'ı => görünen ad.
	 *
	 * Masaların TEK KAYNAĞI qr-masa modülüdür; modül pasifse slug olduğu gibi
	 * gösterilir (panel yine çalışır, yalnızca ad yerine slug görünür).
	 *
	 * @return array<string,string>
	 */
	public static function masa_adlari() {
		if ( ! class_exists( 'QMO_Masalar' ) || ! QMO_Masalar::tablo_var_mi() ) {
			return array();
		}

		$adlar = array();

		foreach ( (array) QMO_Masalar::hepsi() as $masa ) {
			if ( isset( $masa->table_slug ) ) {
				$adlar[ (string) $masa->table_slug ] = (string) $masa->table_name;
			}
		}

		return $adlar;
	}

	/* -----------------------------------------------------------------
	   YAZMA
	----------------------------------------------------------------- */

	/**
	 * QR sipariş akışı açık mı? Açıksa `siparis` tipi kayıtlar WP panelinde salt görüntülenir.
	 *
	 * @return bool
	 */
	public static function siparis_uygulamadan_yonetiliyor() {
		return class_exists( 'RMA_Siparis_Akisi' ) && RMA_Siparis_Akisi::aktif();
	}

	/**
	 * Bir kaydın durumunu değiştirir.
	 *
	 * İstemcinin gördüğü durum ($eski) Firestore'daki güncel durumla
	 * karşılaştırılır; uyuşmazlıkta güncelleme reddedilir (eş zamanlı
	 * çakışmayı engeller).
	 *
	 * @param string $id    Belge kimliği.
	 * @param string $eski  İstemcinin gördüğü durum.
	 * @param string $yeni  Hedef durum.
	 * @return true|WP_Error
	 */
	public static function durum_degistir( $id, $eski, $yeni ) {
		$eski = sanitize_key( $eski );
		$yeni = sanitize_key( $yeni );

		// Tip istemciden değil Firestore belgesinden alınır; ucuz ön kontrol
		// yalnızca bilinmeyen hedefi Firestore'a gitmeden eler.
		if ( ! isset( self::durumlar()[ $yeni ] ) ) {
			return new WP_Error( 'gecis', __( 'Bu durum değişikliği yapılamaz.', 'qrms' ) );
		}

		if ( ! self::hazir_mi() ) {
			return new WP_Error( 'firebase', __( 'Firebase yapılandırılmamış.', 'qrms' ) );
		}

		$mevcut = QMO_Firestore::call_oku( $id );

		if ( is_wp_error( $mevcut ) ) {
			return $mevcut;
		}

		$tip = isset( $mevcut['tip'] ) ? sanitize_key( (string) $mevcut['tip'] ) : '';

		if ( ! isset( self::tipler()[ $tip ] ) ) {
			return new WP_Error( 'gecis', __( 'Bu durum değişikliği yapılamaz.', 'qrms' ) );
		}

		// İKİ DURUM MAKİNESİ OLMAZ: sipariş akışı açıkken siparişler QR Servis
		// uygulamasından yönetilir; WP paneli bu tipte salt görüntülemedir.
		if ( 'siparis' === $tip && self::siparis_uygulamadan_yonetiliyor() ) {
			return new WP_Error( 'akis-uygulama', __( 'Bu şubede siparişler QR Servis uygulamasından yönetiliyor.', 'qrms' ) );
		}

		// Ham Firestore değeri ("onaylandi" dahil) ve istemcinin gördüğü
		// durum aynı tip-duyarlı sözlükten geçirilip karşılaştırılır.
		$gercek = self::panel_durumu( isset( $mevcut['durum'] ) ? $mevcut['durum'] : '', $tip );

		if ( $gercek !== self::panel_durumu( $eski, $tip ) ) {
			if ( 'siparis' === $tip
				&& 'iptal' === $gercek
				&& class_exists( 'QRMS_Siparis_Iptal_Uzlastirma' ) ) {
				QRMS_Siparis_Iptal_Uzlastirma::uzlastir( $id, $mevcut );
			}

			return new WP_Error(
				'cakisma',
				__( 'Bu kayıt başka biri tarafından güncellenmiş. Liste yenileniyor.', 'qrms' )
			);
		}

		// Geçiş, istemcinin değil sunucunun gördüğü durum ve tip üzerinden doğrulanır.
		if ( ! self::gecis_gecerli( $gercek, $yeni, $tip ) ) {
			return new WP_Error( 'gecis', __( 'Bu durum değişikliği yapılamaz.', 'qrms' ) );
		}

		$kullanici = wp_get_current_user();

		$sonuc = QMO_Firestore::call_guncelle(
			$id,
			self::yazma_alanlari(
				$yeni,
				$tip,
				$mevcut,
				(string) get_current_user_id(),
				$kullanici ? (string) $kullanici->display_name : '',
				time()
			),
			true // Belge yukarıda call_oku() ile (şube kontrolüyle) okundu.
		);

		if ( is_wp_error( $sonuc ) ) {
			return $sonuc;
		}

		if ( 'siparis' === $tip && 'iptal' === $yeni && class_exists( 'QRMS_Siparis_Iptal_Uzlastirma' ) ) {
			QRMS_Siparis_Iptal_Uzlastirma::uzlastir( $id );
		}

		// GÜVENLİK: masa oturumunun epoch'u yalnızca masa SİLİNDİĞİNDE
		// artıyordu (bkz. QMO_Masalar::sil() → QMO_Oturum::masayi_kapat()).
		// Hesap istenip ödendiğinde masa silinmez — oturum çerezi elinde
		// kalan bir müşteri, hesabı kapandıktan sonra da hard_cap süresine
		// (varsayılan birkaç saat) kadar sipariş/çağrı atmaya devam edebilirdi.
		// "Hesap" tipi bir çağrı "tamamlandi"ya taşındığında (kasiyer hesabı
		// kapattığında) o masanın oturumu da geçersiz kılınır.
		if ( 'tamamlandi' === $yeni && 'hesap' === $tip && class_exists( 'QMO_Oturum' ) ) {
			$masa = isset( $mevcut['masaNo'] ) ? (string) $mevcut['masaNo'] : '';
			if ( '' !== $masa ) {
				QMO_Oturum::masayi_kapat( $masa );
			}
		}

		// Panel bir sonraki yoklamada yeni durumu görsün.
		delete_transient( self::ONBELLEK_ANAHTAR );

		return true;
	}
}
