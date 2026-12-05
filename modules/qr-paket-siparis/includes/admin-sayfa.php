<?php
/**
 * Yönetim sayfası: QR Menü → Paket Sipariş
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Form gönderimini işler.
 *
 * @return array{kaydedildi:bool,hatalar:string[]}
 */
function qrms_ps_handle_save() {
	$sonuc = array(
		'kaydedildi' => false,
		'hatalar'    => array(),
	);

	if ( ! isset( $_POST['qrms_ps_kaydet'] ) || ! current_user_can( QRMS_Admin::CAPABILITY ) ) {
		return $sonuc;
	}

	check_admin_referer( 'qrms_ps_ayar', 'qrms_ps_nonce' );

	$raw = isset( $_POST['qrms_ps'] ) ? wp_unslash( $_POST['qrms_ps'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- qrms_paket_siparis_sanitize temizler.

	$hatalar = array();
	$temiz   = qrms_paket_siparis_sanitize( $raw, null, $hatalar );

	update_option( QRMS_PS_OPTION, $temiz );

	$sonuc['kaydedildi'] = true;
	$sonuc['hatalar']    = $hatalar;

	return $sonuc;
}

/**
 * Hata kodunun metni.
 *
 * @param string $kod Hata kodu.
 * @return string
 */
function qrms_ps_hata_metni( $kod ) {
	$metinler = array(
		'numara_gecersiz' => __( 'WhatsApp numarası geçersiz olduğu için kaydedilmedi; önceki numara korundu.', 'qrms' ),
		'acilamadi'       => __( 'Geçerli bir WhatsApp numarası olmadan Paket Sipariş açılamaz.', 'qrms' ),
	);

	return isset( $metinler[ $kod ] ) ? $metinler[ $kod ] : '';
}

/**
 * Paket Sipariş yönetim ekranı.
 *
 * @return void
 */
function qrms_ps_admin_sayfasi() {
	if ( ! current_user_can( QRMS_Admin::CAPABILITY ) ) {
		wp_die( esc_html__( 'Bu sayfayı görüntüleme yetkiniz yok.', 'qrms' ) );
	}

	$sonuc   = qrms_ps_handle_save();
	$ayar    = qrms_paket_siparis_ayarlar();
	$numara  = qrms_ps_numara( $ayar['wa_numara'] );
	$acik    = ! empty( $ayar['enabled'] ) && '' !== $numara;
	$sepet   = qrms_ps_ornek_sepet();
	$mesaj   = qrms_paket_siparis_mesaj( $ayar, $sepet );
	$uzunluk = qrms_ps_uzunluk( $mesaj );
	$cs_var  = function_exists( 'qrms_cs_is_open_at' );
	$n       = 'qrms_ps';
	?>
	<div class="wrap qrms-wrap qrms-ps-wrap">
		<h1 class="qrms-title"<?php echo QRMS_Admin_Shell::duplicate_page_title_a11y_attr(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php esc_html_e( 'Paket Sipariş', 'qrms' ); ?></h1>

		<p class="qrms-muted">
			<?php esc_html_e( 'Masada olmayan müşteriler sepetlerini WhatsApp mesajı olarak size gönderir. Masa oturumu olan müşteriler bu seçeneği görmez.', 'qrms' ); ?>
		</p>

		<?php if ( $sonuc['kaydedildi'] ) : ?>
			<div class="qrms-alert qrms-alert-success" role="status">
				<p><?php esc_html_e( 'Paket Sipariş ayarları kaydedildi.', 'qrms' ); ?></p>
			</div>
		<?php endif; ?>

		<?php foreach ( $sonuc['hatalar'] as $kod ) : ?>
			<div class="qrms-alert qrms-alert-error" role="alert">
				<p><?php echo esc_html( qrms_ps_hata_metni( $kod ) ); ?></p>
			</div>
		<?php endforeach; ?>

		<form method="post" action="" class="qrms-form qrms-ps-form" id="qrms-ps-form" novalidate>
			<?php wp_nonce_field( 'qrms_ps_ayar', 'qrms_ps_nonce' ); ?>

			<section class="qrms-card qrms-ps-bolum" aria-labelledby="qrms-ps-h-genel">
				<h2 class="qrms-card-title" id="qrms-ps-h-genel"><?php esc_html_e( 'Genel', 'qrms' ); ?></h2>

				<div class="qrms-field">
					<label class="qrms-label" for="qrms-ps-numara"><?php esc_html_e( 'WhatsApp numarası', 'qrms' ); ?></label>
					<input type="tel" id="qrms-ps-numara" class="qrms-input" name="<?php echo esc_attr( $n ); ?>[wa_numara]" value="<?php echo esc_attr( $ayar['wa_numara'] ); ?>" autocomplete="tel" inputmode="tel" aria-describedby="qrms-ps-numara-acik" data-kayitli="<?php echo esc_attr( $numara ); ?>">
					<p class="description" id="qrms-ps-numara-acik"><?php esc_html_e( 'Siparişler bu numaraya gelir. Ör. 0532 123 45 67 veya +90 532 123 45 67.', 'qrms' ); ?></p>
				</div>

				<div class="qrms-ps-anahtar-satir">
					<input type="hidden" name="<?php echo esc_attr( $n ); ?>[enabled]" id="qrms-ps-enabled" value="<?php echo $acik ? '1' : '0'; ?>">
					<button type="button" id="qrms-ps-sw" class="qrms-ps-sw<?php echo $acik ? ' on' : ''; ?>" role="switch" aria-checked="<?php echo $acik ? 'true' : 'false'; ?>" aria-labelledby="qrms-ps-sw-etiket" aria-describedby="qrms-ps-sw-neden"<?php echo '' === $numara ? ' disabled' : ''; ?>><span aria-hidden="true"></span></button>
					<span class="qrms-label" id="qrms-ps-sw-etiket"><?php esc_html_e( 'Paket Sipariş açık', 'qrms' ); ?></span>
				</div>
				<p class="description qrms-ps-neden" id="qrms-ps-sw-neden" aria-live="polite"><?php echo '' === $numara ? esc_html__( 'Açmak için önce geçerli bir WhatsApp numarası girip kaydedin.', 'qrms' ) : ''; ?></p>
				<?php // AŞAMA 2 bitince kaldırılacak: ön yüz paket akışı henüz yok. ?>
				<p class="qrms-ps-uyari qrms-ps-asama2" role="note"><?php esc_html_e( 'Ön yüz akışı henüz etkin değil, açmadan önce Aşama 2\'yi bekleyin.', 'qrms' ); ?></p>
				<p class="description"><?php esc_html_e( 'Açıkken masada olmayan ziyaretçiler yüzen WhatsApp düğmesini görmez. Masadaki müşteriler görmeye devam eder.', 'qrms' ); ?></p>
			</section>

			<section class="qrms-card qrms-ps-bolum" aria-labelledby="qrms-ps-h-kosul">
				<h2 class="qrms-card-title" id="qrms-ps-h-kosul"><?php esc_html_e( 'Sipariş koşulları', 'qrms' ); ?></h2>

				<div class="qrms-field">
					<label class="qrms-label" for="qrms-ps-min"><?php esc_html_e( 'En az sipariş tutarı (₺)', 'qrms' ); ?></label>
					<input type="number" id="qrms-ps-min" class="qrms-input" name="<?php echo esc_attr( $n ); ?>[min_tutar]" value="<?php echo esc_attr( (string) $ayar['min_tutar'] ); ?>" min="0" step="0.01" inputmode="decimal" aria-describedby="qrms-ps-min-acik">
					<p class="description" id="qrms-ps-min-acik"><?php esc_html_e( '0 yazarsanız alt sınır uygulanmaz.', 'qrms' ); ?></p>
				</div>

				<div class="qrms-field">
					<label class="qrms-ps-secim">
						<input type="checkbox" name="<?php echo esc_attr( $n ); ?>[saate_bagla]" value="1" <?php checked( ! empty( $ayar['saate_bagla'] ) ); ?> aria-describedby="qrms-ps-saat-acik">
						<span><?php esc_html_e( 'Çalışma saatlerine bağla', 'qrms' ); ?></span>
					</label>
					<p class="description" id="qrms-ps-saat-acik">
						<?php
						echo $cs_var
							? esc_html__( 'Kapalı saatlerde aşağıdaki davranış uygulanır.', 'qrms' )
							: esc_html__( 'Çalışma Saatleri etkin değil; bu ayar şimdilik etkisizdir.', 'qrms' );
						?>
					</p>
				</div>

				<fieldset class="qrms-field qrms-ps-fieldset">
					<legend class="qrms-label"><?php esc_html_e( 'Kapalıyken', 'qrms' ); ?></legend>
					<label class="qrms-ps-secim">
						<input type="radio" name="<?php echo esc_attr( $n ); ?>[kapali_davranis]" value="gizle" <?php checked( 'gizle', $ayar['kapali_davranis'] ); ?>>
						<span><?php esc_html_e( 'Düğmeyi gizle', 'qrms' ); ?></span>
					</label>
					<label class="qrms-ps-secim">
						<input type="radio" name="<?php echo esc_attr( $n ); ?>[kapali_davranis]" value="mesaj" <?php checked( 'mesaj', $ayar['kapali_davranis'] ); ?>>
						<span><?php esc_html_e( 'Düğmeyi göster, mesaj yaz', 'qrms' ); ?></span>
					</label>
				</fieldset>

				<div class="qrms-field">
					<label class="qrms-label" for="qrms-ps-kapali-mesaj"><?php esc_html_e( 'Kapalı mesajı', 'qrms' ); ?></label>
					<textarea id="qrms-ps-kapali-mesaj" class="qrms-input" rows="2" name="<?php echo esc_attr( $n ); ?>[kapali_mesaj]" maxlength="300"><?php echo esc_textarea( $ayar['kapali_mesaj'] ); ?></textarea>
				</div>

				<div class="qrms-field">
					<label class="qrms-label" for="qrms-ps-hazirlik"><?php esc_html_e( 'Hazırlık süresi', 'qrms' ); ?></label>
					<input type="text" id="qrms-ps-hazirlik" class="qrms-input" name="<?php echo esc_attr( $n ); ?>[hazirlik_suresi_metni]" value="<?php echo esc_attr( $ayar['hazirlik_suresi_metni'] ); ?>" maxlength="100" placeholder="<?php esc_attr_e( 'Ör. 30–45 dakika', 'qrms' ); ?>">
				</div>

				<div class="qrms-field">
					<label class="qrms-label" for="qrms-ps-teslimat"><?php esc_html_e( 'Teslimat notu', 'qrms' ); ?></label>
					<textarea id="qrms-ps-teslimat" class="qrms-input" rows="2" name="<?php echo esc_attr( $n ); ?>[teslimat_notu]" maxlength="500" aria-describedby="qrms-ps-teslimat-acik"><?php echo esc_textarea( $ayar['teslimat_notu'] ); ?></textarea>
					<p class="description" id="qrms-ps-teslimat-acik"><?php esc_html_e( 'Ör. teslimat bölgesi veya ücreti. Müşteri sipariş öncesi görür.', 'qrms' ); ?></p>
				</div>
			</section>

			<section class="qrms-card qrms-ps-bolum" aria-labelledby="qrms-ps-h-form">
				<h2 class="qrms-card-title" id="qrms-ps-h-form"><?php esc_html_e( 'Müşteri formu', 'qrms' ); ?></h2>

				<fieldset class="qrms-field qrms-ps-fieldset">
					<legend class="qrms-label"><?php esc_html_e( 'Ödeme seçenekleri', 'qrms' ); ?></legend>
					<?php foreach ( qrms_ps_odeme_turleri() as $tur => $etiket ) : ?>
						<label class="qrms-ps-secim">
							<input type="checkbox" name="<?php echo esc_attr( $n . '[odeme][' . $tur . ']' ); ?>" value="1" <?php checked( ! empty( $ayar['odeme'][ $tur ] ) ); ?>>
							<span><?php echo esc_html( $etiket ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>

				<?php for ( $i = 0; $i < 3; $i++ ) : ?>
					<div class="qrms-field">
						<label class="qrms-label" for="qrms-ps-ozel-<?php echo (int) $i; ?>">
							<?php
							/* translators: %d: sıra numarası */
							echo esc_html( sprintf( __( 'Özel ödeme seçeneği %d', 'qrms' ), $i + 1 ) );
							?>
						</label>
						<input type="text" id="qrms-ps-ozel-<?php echo (int) $i; ?>" class="qrms-input" name="<?php echo esc_attr( $n ); ?>[odeme_ozel][]" value="<?php echo esc_attr( isset( $ayar['odeme_ozel'][ $i ] ) ? $ayar['odeme_ozel'][ $i ] : '' ); ?>" maxlength="60">
					</div>
				<?php endfor; ?>

				<div class="qrms-field">
					<label class="qrms-label" for="qrms-ps-kvkk"><?php esc_html_e( 'KVKK rıza kutusu metni', 'qrms' ); ?></label>
					<textarea id="qrms-ps-kvkk" class="qrms-input" rows="3" name="<?php echo esc_attr( $n ); ?>[kvkk_metni]" maxlength="500" aria-describedby="qrms-ps-kvkk-acik"><?php echo esc_textarea( $ayar['kvkk_metni'] ); ?></textarea>
					<p class="description" id="qrms-ps-kvkk-acik"><?php esc_html_e( 'Müşteri bu kutuyu işaretlemeden siparişi gönderemez.', 'qrms' ); ?></p>
				</div>
			</section>

			<section class="qrms-card qrms-ps-bolum" aria-labelledby="qrms-ps-h-mesaj">
				<h2 class="qrms-card-title" id="qrms-ps-h-mesaj"><?php esc_html_e( 'WhatsApp mesajı', 'qrms' ); ?></h2>

				<div class="qrms-field">
					<label class="qrms-label" for="qrms-ps-sablon"><?php esc_html_e( 'Mesaj şablonu', 'qrms' ); ?></label>
					<textarea id="qrms-ps-sablon" class="qrms-input" rows="10" name="<?php echo esc_attr( $n ); ?>[mesaj_sablonu]" maxlength="4000" aria-describedby="qrms-ps-sablon-acik"><?php echo esc_textarea( $ayar['mesaj_sablonu'] ); ?></textarea>
					<p class="description" id="qrms-ps-sablon-acik"><?php esc_html_e( 'Değişkenler: {urunler} {toplam} {odeme} {ad} {telefon} {adres} {not}', 'qrms' ); ?></p>
				</div>

				<div class="qrms-field">
					<label class="qrms-label" for="qrms-ps-satir"><?php esc_html_e( 'Ürün satırı biçimi', 'qrms' ); ?></label>
					<input type="text" id="qrms-ps-satir" class="qrms-input" name="<?php echo esc_attr( $n ); ?>[urun_satiri]" value="<?php echo esc_attr( $ayar['urun_satiri'] ); ?>" maxlength="120" aria-describedby="qrms-ps-satir-acik">
					<p class="description" id="qrms-ps-satir-acik"><?php esc_html_e( 'Her ürün için bir satır. Değişkenler: {adet} {urun} {tutar}', 'qrms' ); ?></p>
				</div>

				<p class="qrms-label" id="qrms-ps-onizleme-baslik"><?php esc_html_e( 'Önizleme (örnek sepet)', 'qrms' ); ?></p>
				<div class="qrms-ps-onizleme" role="region" aria-labelledby="qrms-ps-onizleme-baslik">
					<pre class="qrms-ps-onizleme-metin" id="qrms-ps-onizleme"><?php echo esc_html( $mesaj ); ?></pre>
				</div>
				<p class="description qrms-ps-sayac" id="qrms-ps-sayac" aria-live="polite">
					<?php
					/* translators: 1: karakter sayısı, 2: sınır */
					echo esc_html( sprintf( __( '%1$d / %2$d karakter', 'qrms' ), $uzunluk, QRMS_PS_MESAJ_UYARI ) );
					?>
				</p>
				<p class="qrms-ps-uyari" id="qrms-ps-uyari" role="alert"<?php echo $uzunluk > QRMS_PS_MESAJ_UYARI ? '' : ' hidden'; ?>><?php esc_html_e( 'Mesaj 1500 karakteri aşıyor. Bazı telefonlarda kesilebilir; şablonu kısaltın.', 'qrms' ); ?></p>

				<?php if ( '' !== $numara ) : ?>
					<a class="button qrms-ps-test" id="qrms-ps-test" data-numara="<?php echo esc_attr( $numara ); ?>" href="<?php echo esc_url( 'https://wa.me/' . $numara . '?text=' . rawurlencode( $mesaj ) ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Test mesajı aç', 'qrms' ); ?>
						<span class="screen-reader-text"><?php esc_html_e( '(yeni sekmede açılır)', 'qrms' ); ?></span>
					</a>
					<p class="description"><?php esc_html_e( 'Kayıtlı numaraya, ekrandaki önizleme metniyle açılır.', 'qrms' ); ?></p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'Test mesajı için önce geçerli bir numara kaydedin.', 'qrms' ); ?></p>
				<?php endif; ?>
			</section>

			<section class="qrms-card qrms-ps-bolum" aria-labelledby="qrms-ps-h-gorunum">
				<h2 class="qrms-card-title" id="qrms-ps-h-gorunum"><?php esc_html_e( 'Görünüm', 'qrms' ); ?></h2>

				<div class="qrms-field">
					<label class="qrms-label" for="qrms-ps-buton"><?php esc_html_e( 'Düğme metni', 'qrms' ); ?></label>
					<input type="text" id="qrms-ps-buton" class="qrms-input" name="<?php echo esc_attr( $n ); ?>[buton_metni]" value="<?php echo esc_attr( $ayar['buton_metni'] ); ?>" maxlength="40">
				</div>
			</section>

			<p class="submit">
				<button type="submit" name="qrms_ps_kaydet" value="1" class="button button-primary"><?php esc_html_e( 'Kaydet', 'qrms' ); ?></button>
			</p>
		</form>
	</div>
	<?php
}
