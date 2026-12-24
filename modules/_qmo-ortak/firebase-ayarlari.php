<?php
/**
 * Firebase / şube bağlantısı ayarları — modüller arası ortak bölüm.
 *
 * QMO_Firestore'un okuduğu üç option burada kaydedilir ve tek bir yeniden
 * kullanılabilir form bölümü olarak basılır:
 *
 *   - qmo_branch_id   : Bu sitenin şube kimliği (çağrı/sipariş kayıtlarına yazılır).
 *   - qmo_firebase_sa : Service account JSON (wp-config sabiti yoksa).
 *   - qmo_ana_site    : /create-user ucunun bu sitede açılıp açılmayacağı.
 *
 * Sınıfın kendisi gibi bu bölüm de _qmo-ortak altındadır: aynı yapılandırmayı
 * qr-analiz (REST analitiği + kullanıcı oluşturma) ve qr-chatbot (garson/hesap
 * çağrısı + sipariş) kullanır, ama modüller birbirinden bağımsız lisanslanır.
 * Bölüm tek modülün altında dursaydı, o modül lisanslı değilken diğerinin
 * Firebase yapılandırmasını girecek ekranı kalmazdı.
 *
 * AYRI AYAR GRUBU (qmo_firebase_grup) — options.php gönderilen grubun TÜM
 * option'larını yeniden yazar (formda olmayanları null'lar). Eski eklentide bu
 * alanlar chatbot ile aynı gruptaydı; suite'te bölüm birden fazla modül
 * sayfasında görünebildiği için kendi grubunda ve kendi <form>'unda durur,
 * yoksa chatbot sayfasından kaydetmek analiz sayfasının alanlarını silerdi.
 *
 * Option ADLARI değişmedi — canlı sitelerdeki kayıtlı değerler korunur.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

/** Firebase alanlarının ayar grubu. */
if ( ! defined( 'QMO_FIREBASE_AYAR_GRUBU' ) ) {
	define( 'QMO_FIREBASE_AYAR_GRUBU', 'qmo_firebase_grup' );
}

add_action( 'admin_init', 'qmo_firebase_ayarlarini_kaydet' );

// "Uygulamaya bağla" kartı (eşleştirme kodu, bağlantı testi, servis hesabını kaldırma).
add_action( 'admin_post_qmo_baglan', 'qmo_baglan_isle' );
add_action( 'admin_post_qmo_baglanti_test', 'qmo_baglanti_test_isle' );
add_action( 'admin_post_qmo_sa_kaldir', 'qmo_sa_kaldir_isle' );

/**
 * Firebase option'larını register_setting ile kaydeder.
 *
 * @return void
 */
if ( ! function_exists( 'qmo_firebase_ayarlarini_kaydet' ) ) {
	function qmo_firebase_ayarlarini_kaydet() {
		$grup = QMO_FIREBASE_AYAR_GRUBU;

		// SIRA ÖNEMLİ: options.php seçenekleri kayıt sırasıyla yazar. Servis hesabı
		// önce kaydedilir ki aynı formda girilen yeni JSON, şube doğrulamasında
		// (branches/{id} GET) kullanılabilsin.
		register_setting(
			$grup,
			'qmo_firebase_sa',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'qmo_sa_json_temizle',
			)
		);

		// Şube kimliği İKİ ekrandan kaydedilir (Firebase & Şube Ayarları ve QR
		// Chatbot › Restoran Verisi); ikisi de bu gruba yazar, doğrulama tek yerde.
		register_setting(
			$grup,
			'qmo_branch_id',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'qmo_sube_kimligi_temizle',
			)
		);

		register_setting(
			$grup,
			'qmo_ana_site',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'qmo_bool_temizle',
			)
		);
	}
}

/**
 * Şube kimliğini kaydetmeden önce Firestore'da doğrular (branches/{id}).
 *
 * - QRSERVIS_BRANCH_ID sabiti tanımlıysa değer sabitten gelir; form değeri yok sayılır.
 * - 404 (şube yok) → kayıt YAPILMAZ, mevcut değer korunur, hata gösterilir.
 * - Doğrulanamadı (servis hesabı yok/geçersiz, ağ, izin, 5xx) → kaydedilir, uyarı gösterilir.
 * - Boş değer (temizleme) ve değişmemiş değer doğrulanmaz.
 *
 * @param string $in Girdi.
 * @return string
 */
if ( ! function_exists( 'qmo_sube_kimligi_temizle' ) ) {
	function qmo_sube_kimligi_temizle( $in ) {
		$mevcut = (string) get_option( 'qmo_branch_id', '' );

		if ( defined( 'QRSERVIS_BRANCH_ID' ) && QRSERVIS_BRANCH_ID ) {
			return $mevcut;
		}

		// Eşleştirme (pairSite) yanıtındaki şube sunucunun kendisinden gelir; ayrıca doğrulanmaz.
		if ( class_exists( 'QMO_Baglanti' ) && QMO_Baglanti::eslesme_yaziliyor() ) {
			return sanitize_text_field( (string) $in );
		}

		$yeni = sanitize_text_field( (string) $in );
		if ( '' === $yeni ) {
			return '';
		}

		// Değişmediyse (ör. yalnızca servis hesabı kaydedilirken gizli alanla yeniden
		// gönderilen değer) ağa çıkılmaz.
		if ( $yeni === $mevcut ) {
			return $yeni;
		}

		$var = QMO_Firestore::sube_var_mi( $yeni );

		if ( false === $var ) {
			add_settings_error(
				'qmo_branch_id',
				'qmo_sube_yok',
				'Bu şube kimliği Firestore\'da bulunamadı (branches/' . $yeni . '). Kayıt yapılmadı; kimliği uygulamadaki şube ekranından kopyalayın.',
				'error'
			);
			return $mevcut;
		}

		if ( is_wp_error( $var ) ) {
			add_settings_error(
				'qmo_branch_id',
				'qmo_sube_dogrulanamadi',
				'Şube kimliği kaydedildi ama doğrulanamadı (Firebase bağlantısı/servis hesabı kontrol edilemedi). Kimliğin doğru olduğundan emin olun; yanlış kimlik çağrıların başka şubeye düşmesine yol açar.',
				'warning'
			);
		}

		return $yeni;
	}
}

/**
 * Onay kutusu değerini bool'a çevirir.
 *
 * @param mixed $in Girdi.
 * @return bool
 */
if ( ! function_exists( 'qmo_bool_temizle' ) ) {
	function qmo_bool_temizle( $in ) {
		return ! empty( $in );
	}
}

/**
 * Service account JSON'ını doğrular.
 *
 * Boş gönderilirse mevcut kayıt korunur (form anahtarı hiçbir zaman ekranda
 * geri göstermez).
 *
 * @param string $in Girdi.
 * @return string
 */
if ( ! function_exists( 'qmo_sa_json_temizle' ) ) {
	function qmo_sa_json_temizle( $in ) {
		$in = trim( (string) $in );
		if ( '' === $in ) {
			return (string) get_option( 'qmo_firebase_sa', '' );
		}

		$d = json_decode( $in, true );
		if ( ! is_array( $d ) || empty( $d['client_email'] ) || empty( $d['private_key'] ) ) {
			add_settings_error(
				'qmo_firebase_sa',
				'qmo_sa_gecersiz',
				'Service account JSON geçersiz görünüyor (client_email / private_key bulunamadı). Kayıt yapılmadı.',
				'error'
			);
			return (string) get_option( 'qmo_firebase_sa', '' );
		}

		// Anahtar değişti — önbellekteki access token'ları düşür.
		delete_transient( 'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ) );
		delete_transient( 'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_CLOUD ), 0, 12 ) );

		return wp_json_encode( $d );
	}
}

/**
 * Firebase / şube bağlantısı formunu basar.
 *
 * Kendi <form>'unu açar; modül ayar sayfaları bunu kendi formlarının DIŞINDA
 * çağırmalıdır (iç içe form geçersiz HTML'dir).
 *
 * @param string $baslik Bölüm başlığı.
 * @return void
 */
if ( ! function_exists( 'qmo_firebase_ayar_formu' ) ) {
	function qmo_firebase_ayar_formu( $baslik = 'Firebase / Şube Bağlantısı' ) {
		qmo_baglan_karti();
		?>
		<form method="post" action="options.php" id="qmo-firebase-form">
			<?php settings_fields( QMO_FIREBASE_AYAR_GRUBU ); ?>

			<h2 class="title"><?php echo esc_html( $baslik ); ?></h2>
			<details class="qmo-gelismis">
			<summary><strong>Gelişmiş (elle kurulum)</strong> — şube kimliği ve servis hesabı</summary>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="qmo_branch_id">Şube Kimliği (branchId)</label></th>
					<td>
						<?php if ( defined( 'QRSERVIS_BRANCH_ID' ) && QRSERVIS_BRANCH_ID ) : ?>
							<code><?php echo esc_html( (string) QRSERVIS_BRANCH_ID ); ?></code>
							<p class="description">Şube kimliği <code>wp-config.php</code> içindeki <code>QRSERVIS_BRANCH_ID</code> sabitinden okunuyor; buradan değiştirilemez.</p>
						<?php else : ?>
						<input type="text" id="qmo_branch_id" name="qmo_branch_id"
							value="<?php echo esc_attr( get_option( 'qmo_branch_id', '' ) ); ?>" class="regular-text" />
						<p class="description">Garson/hesap çağrıları, siparişler ve analitik sorguları bu şube kimliğiyle eşleşir. Kaydederken Firestore'da <code>branches/{kimlik}</code> belgesinin varlığı denetlenir.</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="qmo_firebase_sa">Service Account JSON</label></th>
					<td>
						<?php if ( QMO_Firestore::hazir_mi() ) : ?>
							<p class="qmo-durum qmo-durum-ok">
								✓ Yapılandırılmış — proje: <code><?php echo esc_html( QMO_Firestore::project_id() ); ?></code>
								<?php if ( defined( 'QMO_FIREBASE_SA_JSON' ) ) : ?>
									(wp-config.php sabitinden okunuyor)
								<?php endif; ?>
							</p>
						<?php else : ?>
							<p class="qmo-durum qmo-durum-eksik">✗ Henüz yapılandırılmadı — sipariş, çağrı ve analitik özellikleri çalışmaz.</p>
						<?php endif; ?>

						<textarea id="qmo_firebase_sa" name="qmo_firebase_sa" rows="6" cols="70"
							placeholder="Değiştirmek için yeni JSON'ı buraya yapıştırın. Boş bırakırsanız mevcut kayıt korunur."></textarea>

						<p class="description">
							<strong>Güvenlik:</strong> Bu JSON Firebase projenize tam yetki verir. En güvenli yöntem,
							dosyayı buraya değil <code>wp-config.php</code> içine koymaktır:<br>
							<code>define( 'QMO_FIREBASE_SA_JSON', '{ ... }' );</code><br>
							Sabit tanımlıysa buradaki alan yok sayılır. Anahtar hiçbir zaman ekranda geri gösterilmez.
						</p>
					</td>
				</tr>
			</table>
			</details>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Bu site ana site mi?</th>
					<td>
						<label>
							<input type="checkbox" name="qmo_ana_site" value="1"
								<?php checked( (bool) get_option( 'qmo_ana_site', false ) ); ?> />
							Evet — <code>/wp-json/qrservis/v1/create-user</code> ucunu bu sitede aç
						</label>
						<p class="description">
							Yalnızca merkezi yönetim sitesinde işaretleyin. Şube sitelerinde kapalı kalmalı;
							kapalıyken kullanıcı oluşturma ucu hiç kaydedilmez. (Uç <strong>QR Analiz</strong>
							modülüyle gelir.)
						</p>
					</td>
				</tr>
			</table>

			<?php submit_button( 'Firebase Ayarlarını Kaydet' ); ?>
		</form>
		<?php
	}
}

/* =========================================================================
   UYGULAMAYA BAĞLA (eşleştirme kodu)
========================================================================= */

/**
 * Kartın geri döneceği sayfa (yalnız admin.php?page=… slug'ı).
 *
 * @return string
 */
if ( ! function_exists( 'qmo_baglan_geri_url' ) ) {
	function qmo_baglan_geri_url() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce işleyicide doğrulandı.
		$sayfa = isset( $_POST['geri'] ) ? sanitize_key( wp_unslash( $_POST['geri'] ) ) : '';
		if ( '' === $sayfa ) {
			$sayfa = 'qrms-analiz-ayarlar';
		}

		return add_query_arg( 'page', $sayfa, admin_url( 'admin.php' ) ) . '#qmo-baglan-karti';
	}
}

/**
 * Kullanıcıya özel tek seferlik mesaj (URL'ye mesaj yazılmaz).
 *
 * @param string $tur   success | error | warning | info.
 * @param string $metin Mesaj.
 * @return void
 */
if ( ! function_exists( 'qmo_baglan_mesaj' ) ) {
	function qmo_baglan_mesaj( $tur, $metin ) {
		set_transient(
			'qmo_bag_mesaj_' . get_current_user_id(),
			array(
				'tur'   => in_array( $tur, array( 'success', 'error', 'warning', 'info' ), true ) ? $tur : 'info',
				'metin' => (string) $metin,
			),
			120
		);
	}
}

/**
 * Yetki + nonce. Başarısızsa durur.
 *
 * @param string $eylem Nonce eylemi.
 * @return void
 */
if ( ! function_exists( 'qmo_baglan_yetki' ) ) {
	function qmo_baglan_yetki( $eylem ) {
		check_admin_referer( $eylem );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bu işlem için yetkiniz yok.', 'qrms' ), '', array( 'response' => 403 ) );
		}
	}
}

/**
 * `admin_post_qmo_baglan`: kodu pairSite'a gönderir.
 *
 * @return void
 */
if ( ! function_exists( 'qmo_baglan_isle' ) ) {
	function qmo_baglan_isle() {
		qmo_baglan_yetki( 'qmo_baglan' );

		$kod = isset( $_POST['qmo_baglan_kod'] ) ? sanitize_text_field( wp_unslash( $_POST['qmo_baglan_kod'] ) ) : '';
		$r   = QMO_Baglanti::esles( $kod );

		if ( is_wp_error( $r ) ) {
			qmo_baglan_mesaj( 'error', $r->get_error_message() );
		} elseif ( ! empty( $r['atlanan'] ) ) {
			qmo_baglan_mesaj(
				'warning',
				'Site uygulamaya bağlandı. Şu alanlar wp-config.php sabitinden okunduğu için DEĞİŞTİRİLMEDİ: ' . implode( ', ', $r['atlanan'] )
				. '. Sabit değerleri uygulamadaki şubeyle uyuşmuyorsa çağrılar reddedilir; sabitleri kaldırın ya da güncelleyin. Ardından "Bağlantıyı test et".'
			);
		} else {
			qmo_baglan_mesaj( 'success', 'Site uygulamaya bağlandı. Şimdi "Bağlantıyı test et" ile doğrulayın.' );
		}

		// Yeni şubede menü ve masalar yok: sipariş akışı açıksa hemen gönderilir.
		if ( ! is_wp_error( $r ) && class_exists( 'RMA_Siparis_Akisi' ) && RMA_Siparis_Akisi::aktif() ) {
			RMA_Siparis_Akisi::menu_senkron_calistir( 1 );
		}

		wp_safe_redirect( qmo_baglan_geri_url() );
		exit;
	}
}

/**
 * `admin_post_qmo_baglanti_test`.
 *
 * @return void
 */
if ( ! function_exists( 'qmo_baglanti_test_isle' ) ) {
	function qmo_baglanti_test_isle() {
		qmo_baglan_yetki( 'qmo_baglanti_test' );

		$t = QMO_Baglanti::test_et();
		qmo_baglan_mesaj( $t['basarili'] ? 'success' : 'error', $t['mesaj'] );

		wp_safe_redirect( qmo_baglan_geri_url() );
		exit;
	}
}

/**
 * `admin_post_qmo_sa_kaldir`: koşullar sağlanıyorsa qmo_firebase_sa'yı siler.
 *
 * @return void
 */
if ( ! function_exists( 'qmo_sa_kaldir_isle' ) ) {
	function qmo_sa_kaldir_isle() {
		qmo_baglan_yetki( 'qmo_sa_kaldir' );

		if ( empty( $_POST['qmo_sa_kaldir_onay'] ) ) {
			qmo_baglan_mesaj( 'error', 'Servis hesabı silinmedi: onay kutusu işaretlenmedi.' );
		} elseif ( QMO_Baglanti::sa_kaldir() ) {
			qmo_baglan_mesaj( 'success', 'Servis hesabı bu siteden silindi. Servis hesabı gerektiren özellikler kapandı; garson/hesap çağrıları site anahtarıyla gitmeye devam ediyor.' );
		} else {
			qmo_baglan_mesaj( 'error', 'Servis hesabı silinmedi: koşullar sağlanmıyor (bağlantı testi başarılı olmalı; ana sitede ve wp-config sabitinde silinmez).' );
		}

		wp_safe_redirect( qmo_baglan_geri_url() );
		exit;
	}
}

/**
 * Servis hesabı gerektiren özellikler (ekranlarda ve kaldırma onayında listelenir).
 *
 * @return string[]
 */
if ( ! function_exists( 'qmo_sa_gerektiren_ozellikler' ) ) {
	function qmo_sa_gerektiren_ozellikler() {
		return array(
			'QR sipariş (sepet) yalnız \'wp\' modunda (QR Servis Sipariş Akışı kapalı) kapanır: orada sipariş calls/siparis olarak servis hesabıyla yazılır, sepet gizlenir. Akış açıkken ("Siparişler uygulamada") sipariş createQrOrder ile gider, servis hesabı gerekmez.',
			'WP Servis Paneli (çağrı/sipariş listesi ve durum değiştirme)',
			'Sipariş notu çevirisinin sonradan yazılması (\'wp\' modu; akış açıkken çeviri createQrOrder ile gider)',
			'/analytics REST ucu (uygulamadaki analitik ekranı)',
			'/create-user REST ucu (yalnız ana site)',
			'Elle girilen şube kimliğinin Firestore\'da doğrulanması',
		);
	}
}

/**
 * "Uygulamaya bağla" kartı. Kendi formlarını açar; başka bir <form> içinde çağrılmamalıdır.
 *
 * @return void
 */
if ( ! function_exists( 'qmo_baglan_karti' ) ) {
	function qmo_baglan_karti() {
		if ( ! class_exists( 'QMO_Baglanti' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$geri  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$uid   = get_current_user_id();
		$mesaj = get_transient( 'qmo_bag_mesaj_' . $uid );
		if ( is_array( $mesaj ) ) {
			delete_transient( 'qmo_bag_mesaj_' . $uid );
		}
		$mod     = QMO_Baglanti::mod();
		$bagli   = 'anahtar' === $mod;
		$test    = QMO_Baglanti::son_test();
		$eslesme = (int) get_option( QMO_Baglanti::OPT_SON_ESLESME, 0 );
		$sabitler = array();
		foreach ( array( 'QRSERVIS_BRANCH_ID', 'QMO_QR_SITE_KEY', 'QMO_MENU_SITE_KEY' ) as $s ) {
			if ( defined( $s ) && '' !== trim( (string) constant( $s ) ) ) {
				$sabitler[] = $s;
			}
		}
		$post_url = admin_url( 'admin-post.php' );
		?>
		<div class="card qmo-baglan-karti" id="qmo-baglan-karti" style="max-width:780px">
			<h2 class="title">Uygulamaya bağla</h2>

			<?php if ( is_array( $mesaj ) && isset( $mesaj['metin'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $mesaj['tur'] ); ?> inline"><p><?php echo esc_html( $mesaj['metin'] ); ?></p></div>
			<?php endif; ?>

			<?php if ( $bagli ) : ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Durum</th><td><span class="qmo-durum qmo-durum-ok">✓ Uygulamaya bağlı (site anahtarı)</span></td></tr>
					<tr><th scope="row">Şube kimliği</th><td><code><?php echo esc_html( class_exists( 'QMO_Firestore' ) ? QMO_Firestore::branch_id() : (string) get_option( 'qmo_branch_id', '' ) ); ?></code></td></tr>
					<tr><th scope="row">Bağlanma zamanı</th><td><?php echo esc_html( $eslesme ? wp_date( 'd.m.Y H:i', $eslesme ) : '—' ); ?></td></tr>
					<tr><th scope="row">Son test</th><td>
						<?php if ( null === $test ) : ?>
							Henüz test edilmedi.
						<?php else : ?>
							<span class="qmo-durum <?php echo $test['basarili'] ? 'qmo-durum-ok' : 'qmo-durum-eksik'; ?>"><?php echo $test['basarili'] ? '✓' : '✗'; ?></span>
							<?php echo esc_html( wp_date( 'd.m.Y H:i', (int) $test['zaman'] ) . ' — ' . (string) $test['mesaj'] ); ?>
						<?php endif; ?>
					</td></tr>
				</table>

				<form method="post" action="<?php echo esc_url( $post_url ); ?>" style="display:inline-block;margin-right:8px">
					<?php wp_nonce_field( 'qmo_baglanti_test' ); ?>
					<input type="hidden" name="action" value="qmo_baglanti_test">
					<input type="hidden" name="geri" value="<?php echo esc_attr( $geri ); ?>">
					<?php submit_button( 'Bağlantıyı test et', 'secondary', 'submit', false ); ?>
				</form>
			<?php else : ?>
				<p>Uygulamada <strong>Şube → Web sitesi → Siteyi bağla</strong> adımıyla alınan 8 karakterlik kodu buraya yapıştırın. Kod 15 dakika geçerlidir ve tek kullanımlıktır. Servis hesabı JSON'ı gerekmez.</p>
			<?php endif; ?>

			<?php if ( $bagli ) : ?>
			<details style="margin-top:12px"><summary>Yeniden bağla</summary>
			<?php endif; ?>
				<form method="post" action="<?php echo esc_url( $post_url ); ?>" autocomplete="off">
					<?php wp_nonce_field( 'qmo_baglan' ); ?>
					<input type="hidden" name="action" value="qmo_baglan">
					<input type="hidden" name="geri" value="<?php echo esc_attr( $geri ); ?>">
					<p>
						<label for="qmo-baglan-kod">Eşleştirme kodu</label><br>
						<input type="text" id="qmo-baglan-kod" name="qmo_baglan_kod" class="regular-text" maxlength="20" placeholder="XXXX-XXXX" autocomplete="off" spellcheck="false" style="text-transform:uppercase;font-family:monospace" required>
					</p>
					<?php submit_button( $bagli ? 'Yeniden bağla' : 'Bağla', 'primary', 'submit', false ); ?>
				</form>
			<?php if ( $bagli ) : ?>
			</details>
			<?php endif; ?>

			<?php if ( ! empty( $sabitler ) ) : ?>
				<p class="description">Şu alanlar <code>wp-config.php</code> sabitinden okunuyor; eşleştirme bunları değiştirmez: <code><?php echo esc_html( implode( ', ', $sabitler ) ); ?></code>.</p>
			<?php endif; ?>

			<?php qmo_sa_kaldirma_bolumu( $geri ); ?>
		</div>
		<?php
	}
}

/**
 * "Servis hesabını bu siteden kaldır" bölümü (yalnız servis hesabı varken).
 *
 * @param string $geri Geri dönülecek sayfa slug'ı.
 * @return void
 */
if ( ! function_exists( 'qmo_sa_kaldirma_bolumu' ) ) {
	function qmo_sa_kaldirma_bolumu( $geri ) {
		$durum = QMO_Baglanti::sa_kaldirma_durumu();
		if ( 'yok' === $durum ) {
			if ( QMO_Baglanti::sa_ozellikleri_kapali() ) {
				echo '<h3>Servis hesabı</h3><p class="description">Bu sitede servis hesabı yok. Şu özellikler kapalı (servis hesabı gerektirir; personel uygulamasını kullanın):</p><ul style="list-style:disc;margin-left:1.5em">';
				foreach ( qmo_sa_gerektiren_ozellikler() as $o ) {
					echo '<li>' . esc_html( $o ) . '</li>';
				}
				echo '</ul>';
			}
			return;
		}

		echo '<h3>Servis hesabı</h3>';

		if ( 'ana_site' === $durum ) {
			echo '<p class="description">Bu site ana site olarak işaretli: kullanıcı oluşturma (<code>/create-user</code>) servis hesabı ister. Bu yüzden servis hesabını kaldırma düğmesi ana sitede gösterilmez.</p>';
			return;
		}

		echo '<p class="description">Site anahtarı çalıştıktan sonra proje genelinde yetkili servis hesabını bu siteden kaldırabilirsiniz. Kaldırınca şunlar kapanır:</p><ul style="list-style:disc;margin-left:1.5em">';
		foreach ( qmo_sa_gerektiren_ozellikler() as $o ) {
			echo '<li>' . esc_html( $o ) . '</li>';
		}
		echo '</ul>';

		if ( 'sabit' === $durum ) {
			echo '<p><strong>Servis hesabı <code>wp-config.php</code> sabitinden okunuyor.</strong> Kaldırmak için <code>wp-config.php</code> dosyasından <code>QMO_FIREBASE_SA_JSON</code> satırını silin.</p>';
			return;
		}
		if ( 'eski_fonksiyon' === $durum ) {
			echo '<p><strong>Servis hesabı eski bir kod parçacığından okunuyor</strong> (<code>qrservis_service_account_json()</code>). Kaldırmak için o parçacığı (WPCode vb.) devre dışı bırakın.</p>';
			return;
		}

		$etkin = 'etkin' === $durum;
		$neden = array(
			'bagli_degil'  => 'Önce siteyi uygulamaya bağlayın.',
			'test_gerekli' => 'Önce "Bağlantıyı test et" başarılı olmalı (son eşleştirmeden sonra).',
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('Servis hesabı bu siteden silinecek. Emin misiniz?');">
			<?php wp_nonce_field( 'qmo_sa_kaldir' ); ?>
			<input type="hidden" name="action" value="qmo_sa_kaldir">
			<input type="hidden" name="geri" value="<?php echo esc_attr( $geri ); ?>">
			<?php if ( ! $etkin && isset( $neden[ $durum ] ) ) : ?>
				<p class="description"><?php echo esc_html( $neden[ $durum ] ); ?></p>
			<?php endif; ?>
			<p><label><input type="checkbox" name="qmo_sa_kaldir_onay" value="1" required<?php echo $etkin ? '' : ' disabled'; ?>> Yukarıdaki özelliklerin bu sitede kapanacağını anlıyorum.</label></p>
			<?php submit_button( 'Servis hesabını bu siteden kaldır', 'delete', 'submit', false, $etkin ? array() : array( 'disabled' => 'disabled' ) ); ?>
		</form>
		<?php
	}
}
