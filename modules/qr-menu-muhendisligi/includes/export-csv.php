<?php
/**
 * Menü mühendisliği raporunun CSV çıktısı.
 *
 * Excel'in Türkçe yerelinde noktalı virgül ayraç bekler ve UTF-8'i BOM
 * olmadan tanımaz; ikisi de burada karşılanır, aksi hâlde dosya tek sütunda
 * ve bozuk karakterlerle açılır.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_qrms_mm_csv', 'qrms_mm_csv_indir' );

/**
 * CSV indirme adresi.
 *
 * @param array $args Rapor parametreleri.
 * @return string
 */
function qrms_mm_csv_url( array $args ) {
	return wp_nonce_url(
		add_query_arg(
			array(
				'action'   => 'qrms_mm_csv',
				'gun'      => $args['gun'],
				'kategori' => $args['kategori'],
			),
			admin_url( 'admin-post.php' )
		),
		'qrms_mm_csv'
	);
}

/**
 * CSV'yi basar ve çıkar.
 *
 * @return void
 */
function qrms_mm_csv_indir() {
	if ( ! current_user_can( QRMS_Admin::CAPABILITY ) ) {
		wp_die( esc_html__( 'Bu işlem için yetkiniz yok.', 'qrms' ) );
	}

	check_admin_referer( 'qrms_mm_csv' );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce yukarıda.
	$args  = QRMS_MM_Rapor::parametreler( wp_unslash( $_GET ) );
	$rapor = QRMS_MM_Rapor::rapor( $args );
	$adlar = QRMS_MM_Hesap::kutular();

	// Tahmin modunda para sütunları boş kalır (adet görüntülenmedir).
	$siparis = 'siparis' === $rapor['kaynak'];

	$dosya = sprintf( 'menu-muhendisligi-%dgun-%s.csv', $args['gun'], gmdate( 'Y-m-d' ) );

	nocache_headers();
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="' . $dosya . '"' );

	$cikti = fopen( 'php://output', 'w' );

	// UTF-8 BOM.
	fwrite( $cikti, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

	$basliklar = array(
		__( 'Ürün', 'qrms' ),
		__( 'Kategori', 'qrms' ),
		__( 'Fiyat', 'qrms' ),
		__( 'Maliyet', 'qrms' ),
		__( 'Katkı payı', 'qrms' ),
		__( 'Marj %', 'qrms' ),
		$siparis ? __( 'Adet', 'qrms' ) : __( 'Etkileşim', 'qrms' ),
		__( 'Menü payı %', 'qrms' ),
		__( 'Ciro', 'qrms' ),
		__( 'Toplam katkı', 'qrms' ),
		__( 'Kutu', 'qrms' ),
		__( 'Aksiyon', 'qrms' ),
	);

	fputcsv( $cikti, $basliklar, ';' );

	foreach ( $rapor['urunler'] as $urun ) {
		fputcsv(
			$cikti,
			array(
				qrms_mm_csv_hucre( $urun['item_name'] ),
				qrms_mm_csv_hucre( $urun['category_name'] ),
				qrms_mm_csv_sayi( $urun['fiyat'] ),
				qrms_mm_csv_sayi( $urun['maliyet'] ),
				qrms_mm_csv_sayi( $urun['katki'] ),
				qrms_mm_csv_sayi( $urun['marj'] ),
				$urun['adet'],
				qrms_mm_csv_sayi( $urun['menu_payi'] ),
				$siparis ? qrms_mm_csv_sayi( $urun['ciro'] ) : '',
				$siparis ? qrms_mm_csv_sayi( $urun['toplam_katki'] ) : '',
				$adlar[ $urun['kutu'] ],
				$urun['aksiyon'],
			),
			';'
		);
	}

	// Rapora giremeyenler de dosyaya girer: eksiği olan ürünü CSV'de
	// görmemek "bu ürün yok" izlenimi verirdi.
	foreach ( $rapor['eksik'] as $urun ) {
		fputcsv(
			$cikti,
			array(
				qrms_mm_csv_hucre( $urun['item_name'] ),
				qrms_mm_csv_hucre( $urun['category_name'] ),
				'', '', '', '', '', '', '', '',
				__( 'Hesaplanamadı', 'qrms' ),
				$urun['sebep'],
			),
			';'
		);
	}

	fclose( $cikti ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

	exit;
}

/**
 * CSV hücresini formül enjeksiyonuna karşı kaçırır.
 *
 * Excel/Sheets bir hücre `=`, `+`, `-`, `@` ile başlıyorsa onu formül sayar.
 * Ürün/kategori adı ürün başlığından geldiği için (yalnızca manage_options
 * tarafından değil, dosya içe/dışa aktarımıyla da yazılabilir) kullanıcı
 * girdisi taşıyabilir; dosyayı açan yöneticinin makinesinde kod çalışmasın
 * diye başa tek tırnak eklenir (Excel bunu görünmez biçim işareti sayar).
 *
 * @param mixed $deger Ham değer.
 * @return string
 */
function qrms_mm_csv_hucre( $deger ) {
	$deger = is_scalar( $deger ) ? (string) $deger : '';

	if ( '' === $deger ) {
		return '';
	}

	if ( in_array( $deger[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		return "'" . $deger;
	}

	return $deger;
}

/**
 * Sayıyı Excel'in Türkçe yerelinin beklediği biçime çevirir.
 *
 * @param float $deger Değer.
 * @return string
 */
function qrms_mm_csv_sayi( $deger ) {
	return str_replace( '.', ',', (string) round( (float) $deger, 2 ) );
}
