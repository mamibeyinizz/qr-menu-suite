<?php
/**
 * E-posta (SMTP) gönderimi.
 *
 * Yorum ödül kodları, form bildirimleri ve giriş adresi uyarıları wp_mail()
 * ile gider. Sunucunun varsayılan posta fonksiyonu çoğu paylaşımlı hostingde
 * SPF/DKIM eşleşmediği için spam klasörüne düşer ya da hiç iletilmez; bu sınıf
 * Genel Ayarlar → E-posta sekmesinden girilen posta kutusu bilgileriyle SMTP
 * üzerinden gönderim yapar.
 *
 * Parola veritabanında şifreli saklanır (sodium_crypto_secretbox, anahtar
 * wp-config tuzlarından türer). Daha güvenli seçenek: wp-config.php içine
 * `define( 'QRMS_SMTP_PASS', '...' );` yazmak; sabit varsa ayardaki parola
 * kullanılmaz ve veritabanına parola yazılmaz.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

/**
 * SMTP ayarları ve PHPMailer bağlantısı.
 */
class QRMS_SMTP {

	const OPTION = 'qrms_smtp';
	const ACTION = 'qrms_smtp_kaydet';
	const TEST   = 'qrms_smtp_test';
	const NONCE  = 'qrms_smtp_nonce';
	const SON    = 'qrms_smtp_son_hata';

	/**
	 * Kanca kayıtları.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'kaydet' ) );
		add_action( 'admin_post_' . self::TEST, array( __CLASS__, 'test_gonder' ) );
		add_action( 'phpmailer_init', array( __CLASS__, 'phpmailer_ayarla' ), 20 );
		add_filter( 'wp_mail_from', array( __CLASS__, 'gonderen_adres' ), 20 );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'gonderen_ad' ), 20 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'hatayi_kaydet' ) );
	}

	/**
	 * Varsayılanlar.
	 *
	 * @return array<string,mixed>
	 */
	public static function varsayilanlar() {
		return array(
			'aktif'     => 0,
			'host'      => '',
			'port'      => 465,
			'sifreleme' => 'ssl',
			'kullanici' => '',
			'parola'    => '',
			'from'      => '',
			'from_ad'   => '',
		);
	}

	/**
	 * Kayıtlı ayarlar (parola çözülmüş; yalnızca sunucu tarafında kullanılır).
	 *
	 * @return array<string,mixed>
	 */
	public static function ayarlar() {
		$s = wp_parse_args( (array) get_option( self::OPTION, array() ), self::varsayilanlar() );
		if ( defined( 'QRMS_SMTP_PASS' ) && '' !== (string) QRMS_SMTP_PASS ) {
			$s['parola'] = (string) QRMS_SMTP_PASS;
		} else {
			$s['parola'] = self::coz( (string) $s['parola'] );
		}
		return $s;
	}

	/**
	 * Bağlantı için gerekli alanlar dolu mu?
	 *
	 * @param array<string,mixed> $s Ayarlar.
	 * @return bool
	 */
	public static function hazir_mi( $s ) {
		return ! empty( $s['aktif'] ) && '' !== $s['host'] && '' !== $s['kullanici'] && '' !== $s['parola'];
	}

	/**
	 * Parolayı şifreler.
	 *
	 * @param string $duz Düz parola.
	 * @return string
	 */
	private static function sifrele( $duz ) {
		if ( '' === $duz ) {
			return '';
		}
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$anahtar = hash( 'sha256', wp_salt( 'auth' ), true );
			$nonce   = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return 's1:' . base64_encode( $nonce . sodium_crypto_secretbox( $duz, $nonce, $anahtar ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		return 'b0:' . base64_encode( $duz ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Parolayı çözer.
	 *
	 * @param string $kayit Depolanan değer.
	 * @return string
	 */
	private static function coz( $kayit ) {
		if ( 0 === strpos( $kayit, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$ham = base64_decode( substr( $kayit, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false === $ham || strlen( $ham ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}
			$nonce = substr( $ham, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$duz   = sodium_crypto_secretbox_open( substr( $ham, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, hash( 'sha256', wp_salt( 'auth' ), true ) );
			return false === $duz ? '' : $duz;
		}
		if ( 0 === strpos( $kayit, 'b0:' ) ) {
			$duz = base64_decode( substr( $kayit, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			return false === $duz ? '' : $duz;
		}
		return '';
	}

	/**
	 * PHPMailer'ı SMTP'ye çevirir.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Posta nesnesi.
	 * @return void
	 */
	public static function phpmailer_ayarla( $mailer ) {
		$s = self::ayarlar();
		if ( ! self::hazir_mi( $s ) ) {
			return;
		}
		$mailer->isSMTP();
		$mailer->Host     = $s['host']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$mailer->Port     = (int) $s['port']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$mailer->SMTPAuth = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$mailer->Username = $s['kullanici']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$mailer->Password = $s['parola']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		if ( in_array( $s['sifreleme'], array( 'ssl', 'tls' ), true ) ) {
			$mailer->SMTPSecure = ( 'ssl' === $s['sifreleme'] ) ? 'ssl' : 'tls'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		} else {
			$mailer->SMTPSecure  = ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			$mailer->SMTPAutoTLS = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		}
		$mailer->Timeout = 15; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	}

	/**
	 * Gönderen adresi: SMTP kutusuyla aynı alan adından olmalı, aksi hâlde
	 * sunucu reddeder ya da spam sayar.
	 *
	 * @param string $varsayilan WordPress'in belirlediği adres.
	 * @return string
	 */
	public static function gonderen_adres( $varsayilan ) {
		$s = self::ayarlar();
		if ( ! self::hazir_mi( $s ) ) {
			return $varsayilan;
		}
		$from = is_email( $s['from'] ) ? $s['from'] : ( is_email( $s['kullanici'] ) ? $s['kullanici'] : '' );
		return '' !== $from ? $from : $varsayilan;
	}

	/**
	 * Gönderen adı.
	 *
	 * @param string $varsayilan WordPress'in belirlediği ad.
	 * @return string
	 */
	public static function gonderen_ad( $varsayilan ) {
		$s = self::ayarlar();
		if ( ! self::hazir_mi( $s ) || '' === trim( (string) $s['from_ad'] ) ) {
			return $varsayilan;
		}
		return (string) $s['from_ad'];
	}

	/**
	 * Son gönderim hatasını sakla (ayar ekranında gösterilir).
	 *
	 * @param \WP_Error $hata Hata.
	 * @return void
	 */
	public static function hatayi_kaydet( $hata ) {
		if ( is_wp_error( $hata ) ) {
			update_option( self::SON, array( 'zaman' => time(), 'mesaj' => wp_strip_all_tags( $hata->get_error_message() ) ), false );
		}
	}

	/**
	 * Ayar formu kaydı.
	 *
	 * @return void
	 */
	public static function kaydet() {
		if ( ! current_user_can( QRMS_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Bu işlem için yetkiniz yok.', 'qrms' ) );
		}
		check_admin_referer( self::NONCE );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce yukarıda doğrulandı.
		$ham   = isset( $_POST['qrms_smtp'] ) && is_array( $_POST['qrms_smtp'] ) ? wp_unslash( $_POST['qrms_smtp'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$eski  = (array) get_option( self::OPTION, array() );
		$yeni  = self::varsayilanlar();

		$yeni['aktif']     = empty( $ham['aktif'] ) ? 0 : 1;
		$yeni['host']      = isset( $ham['host'] ) ? preg_replace( '/[^a-zA-Z0-9\.\-]/', '', (string) $ham['host'] ) : '';
		$port              = isset( $ham['port'] ) ? (int) $ham['port'] : 465;
		$yeni['port']      = ( $port > 0 && $port < 65536 ) ? $port : 465;
		$yeni['sifreleme'] = ( isset( $ham['sifreleme'] ) && in_array( $ham['sifreleme'], array( 'ssl', 'tls', 'yok' ), true ) ) ? $ham['sifreleme'] : 'ssl';
		$yeni['kullanici'] = isset( $ham['kullanici'] ) ? sanitize_text_field( $ham['kullanici'] ) : '';
		$yeni['from']      = isset( $ham['from'] ) && is_email( $ham['from'] ) ? sanitize_email( $ham['from'] ) : '';
		$yeni['from_ad']   = isset( $ham['from_ad'] ) ? sanitize_text_field( $ham['from_ad'] ) : '';

		// Parola alanı boş bırakılırsa mevcut parola korunur.
		$yeni_parola = isset( $ham['parola'] ) ? (string) $ham['parola'] : '';
		if ( '' !== $yeni_parola ) {
			$yeni['parola'] = self::sifrele( $yeni_parola );
		} else {
			$yeni['parola'] = isset( $eski['parola'] ) ? (string) $eski['parola'] : '';
		}
		// phpcs:enable

		update_option( self::OPTION, $yeni, false );
		wp_safe_redirect( add_query_arg( array( 'page' => QRMS_Admin::SETTINGS_SLUG, 'tab' => 'eposta', 'kaydedildi' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Test e-postası gönderir ve sonucu sekmede gösterir.
	 *
	 * @return void
	 */
	public static function test_gonder() {
		if ( ! current_user_can( QRMS_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Bu işlem için yetkiniz yok.', 'qrms' ) );
		}
		check_admin_referer( self::NONCE );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$alici = isset( $_POST['test_alici'] ) ? sanitize_email( wp_unslash( $_POST['test_alici'] ) ) : '';
		if ( ! is_email( $alici ) ) {
			$alici = (string) wp_get_current_user()->user_email;
		}

		delete_option( self::SON );
		$ok = wp_mail(
			$alici,
			sprintf( /* translators: %s: site adı */ __( '%s — SMTP test e-postası', 'qrms' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			__( 'Bu e-posta QR Menu Suite SMTP ayarlarınızın çalıştığını doğrulamak için gönderildi.', 'qrms' )
		);

		$hata = get_option( self::SON );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => QRMS_Admin::SETTINGS_SLUG,
					'tab'       => 'eposta',
					'test'      => $ok ? 'ok' : 'hata',
					'test_alici' => rawurlencode( $alici ),
					'test_hata' => ( ! $ok && is_array( $hata ) ) ? rawurlencode( (string) $hata['mesaj'] ) : '',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Sekme gövdesi.
	 *
	 * @return void
	 */
	public static function render_settings_tab() {
		$s     = self::ayarlar();
		$sabit = defined( 'QRMS_SMTP_PASS' ) && '' !== (string) QRMS_SMTP_PASS;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$test      = isset( $_GET['test'] ) ? sanitize_key( wp_unslash( $_GET['test'] ) ) : '';
		$test_hata = isset( $_GET['test_hata'] ) ? sanitize_text_field( wp_unslash( $_GET['test_hata'] ) ) : '';
		$test_alici = isset( $_GET['test_alici'] ) ? sanitize_email( wp_unslash( $_GET['test_alici'] ) ) : '';
		$kaydedildi = ! empty( $_GET['kaydedildi'] );
		// phpcs:enable
		$son = get_option( self::SON );
		?>
		<div class="qrms-settings-genel">
			<?php if ( $kaydedildi ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'E-posta ayarları kaydedildi.', 'qrms' ); ?></p></div>
			<?php endif; ?>
			<?php if ( 'ok' === $test ) : ?>
				<div class="notice notice-success inline"><p><?php echo esc_html( sprintf( /* translators: %s: e-posta */ __( 'Test e-postası %s adresine gönderildi. Gelen kutunuzu (ve spam klasörünü) kontrol edin.', 'qrms' ), $test_alici ) ); ?></p></div>
			<?php elseif ( 'hata' === $test ) : ?>
				<div class="notice notice-error inline"><p><strong><?php esc_html_e( 'Test e-postası gönderilemedi.', 'qrms' ); ?></strong> <?php echo esc_html( $test_hata ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="qrms-card">
				<h2 class="qrms-card-title"><?php esc_html_e( 'SMTP ile e-posta gönder', 'qrms' ); ?></h2>
				<p class="qrms-muted"><?php esc_html_e( 'Yorum ödül kodları, form bildirimleri ve sistem e-postaları bu posta kutusu üzerinden gönderilir. Hosting panelindeki "Posta İstemcisi Ayarları" ekranındaki bilgileri girin.', 'qrms' ); ?></p>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::NONCE ); ?>

				<p>
					<label>
						<input type="checkbox" name="qrms_smtp[aktif]" value="1" <?php checked( ! empty( $s['aktif'] ) ); ?>>
						<?php esc_html_e( 'SMTP gönderimini etkinleştir', 'qrms' ); ?>
					</label>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="qrms-smtp-host"><?php esc_html_e( 'Giden sunucu', 'qrms' ); ?></label></th>
						<td><input type="text" id="qrms-smtp-host" name="qrms_smtp[host]" class="regular-text" value="<?php echo esc_attr( $s['host'] ); ?>" placeholder="mail.alanadiniz.com" autocomplete="off"></td>
					</tr>
					<tr>
						<th scope="row"><label for="qrms-smtp-port"><?php esc_html_e( 'Port', 'qrms' ); ?></label></th>
						<td>
							<input type="number" id="qrms-smtp-port" name="qrms_smtp[port]" class="small-text" value="<?php echo esc_attr( (string) $s['port'] ); ?>" min="1" max="65535">
							<select name="qrms_smtp[sifreleme]" aria-label="<?php esc_attr_e( 'Şifreleme', 'qrms' ); ?>">
								<option value="ssl" <?php selected( $s['sifreleme'], 'ssl' ); ?>>SSL/TLS (465)</option>
								<option value="tls" <?php selected( $s['sifreleme'], 'tls' ); ?>>STARTTLS (587)</option>
								<option value="yok" <?php selected( $s['sifreleme'], 'yok' ); ?>><?php esc_html_e( 'Şifresiz (önerilmez)', 'qrms' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="qrms-smtp-user"><?php esc_html_e( 'Kullanıcı adı', 'qrms' ); ?></label></th>
						<td><input type="text" id="qrms-smtp-user" name="qrms_smtp[kullanici]" class="regular-text" value="<?php echo esc_attr( $s['kullanici'] ); ?>" placeholder="test@alanadiniz.com" autocomplete="off"></td>
					</tr>
					<tr>
						<th scope="row"><label for="qrms-smtp-pass"><?php esc_html_e( 'Parola', 'qrms' ); ?></label></th>
						<td>
							<?php if ( $sabit ) : ?>
								<em><?php esc_html_e( 'wp-config.php içindeki QRMS_SMTP_PASS sabiti kullanılıyor.', 'qrms' ); ?></em>
							<?php else : ?>
								<input type="password" id="qrms-smtp-pass" name="qrms_smtp[parola]" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo '' !== $s['parola'] ? esc_attr__( '•••••••• (değiştirmek için yazın)', 'qrms' ) : ''; ?>">
								<p class="description"><?php esc_html_e( 'Parola veritabanında şifreli saklanır. Boş bırakırsanız mevcut parola korunur.', 'qrms' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="qrms-smtp-from"><?php esc_html_e( 'Gönderen adresi', 'qrms' ); ?></label></th>
						<td><input type="email" id="qrms-smtp-from" name="qrms_smtp[from]" class="regular-text" value="<?php echo esc_attr( $s['from'] ); ?>" placeholder="<?php esc_attr_e( 'Boşsa kullanıcı adı kullanılır', 'qrms' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="qrms-smtp-from-ad"><?php esc_html_e( 'Gönderen adı', 'qrms' ); ?></label></th>
						<td><input type="text" id="qrms-smtp-from-ad" name="qrms_smtp[from_ad]" class="regular-text" value="<?php echo esc_attr( $s['from_ad'] ); ?>"></td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Kaydet', 'qrms' ); ?></button></p>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="qrms-card">
				<h2 class="qrms-card-title"><?php esc_html_e( 'Test e-postası', 'qrms' ); ?></h2>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::TEST ); ?>">
				<?php wp_nonce_field( self::NONCE ); ?>
				<p>
					<label for="qrms-smtp-test"><?php esc_html_e( 'Alıcı', 'qrms' ); ?></label>
					<input type="email" id="qrms-smtp-test" name="test_alici" class="regular-text" value="<?php echo esc_attr( (string) wp_get_current_user()->user_email ); ?>">
					<button type="submit" class="button"><?php esc_html_e( 'Test gönder', 'qrms' ); ?></button>
				</p>
				<?php if ( is_array( $son ) && ! empty( $son['mesaj'] ) ) : ?>
					<p class="qrms-muted"><?php echo esc_html( sprintf( /* translators: 1: tarih 2: hata */ __( 'Son hata (%1$s): %2$s', 'qrms' ), wp_date( 'd.m.Y H:i', (int) $son['zaman'] ), $son['mesaj'] ) ); ?></p>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}
}
