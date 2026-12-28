<?php
/**
 * [qr_calisma_saatleri] kısa kodu.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 3 ) . '/includes/betik.php';

/**
 * Ön yüz stilini kaydeder (kısa kod basılınca kuyruğa alınır).
 *
 * @return void
 */
function qrms_cs_register_frontend_assets() {
	wp_register_style(
		'qrms-cs-frontend',
		QRMS_PLUGIN_URL . 'modules/qr-calisma-saatleri/assets/css/frontend.css',
		array(),
		QRMS_Helpers::asset_version( 'modules/qr-calisma-saatleri/assets/css/frontend.css' )
	);
}

/**
 * Seçilmiş yazı tipini Google Fonts'tan kuyruğa alır.
 *
 * Yalnızca ADLANDIRILMIŞ bir font seçilmişse istek yapılır: hiçbir şey
 * seçilmemişken ya da sistem fontu (Georgia/serif/sans-serif) seçilmişken
 * ön yüze tek bir dış istek bile eklenmez. Sürüm null'dır — Google adresi
 * kendi sürümünü taşır, `?ver=` eklemek önbelleği bozardı.
 *
 * @return void
 */
function qrms_cs_enqueue_font() {
	$url = qrms_cs_google_font_url( qrms_cs_get_font() );

	if ( '' === $url ) {
		return;
	}

	wp_enqueue_style( 'qrms-cs-font', $url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
}

/**
 * Haftalık çalışma saatleri listesi.
 *
 * @param array|string $atts Kısa kod öznitelikleri.
 * @return string
 */
function qrms_cs_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'today'     => '0',
			// Varsayılan kapalı: kart bulunduğu konteynerin/sütunun genişliğini
			// doldurur. Kenardan kenara (100vw) basmak isteyen fullwidth="1"
			// yazar (bkz. QRMS_Shortcodes registry ve admin-sayfa.php yardımı).
			'fullwidth' => '0',
		),
		$atts,
		'qr_calisma_saatleri'
	);

	wp_enqueue_style( 'qrms-cs-frontend' );
	qrms_cs_enqueue_font();

	$hours  = qrms_cs_get();
	$labels = qrms_cs_day_labels();
	$today  = qrms_cs_key_from_iso( (int) wp_date( 'N' ) );
	$only   = ( '1' === (string) $atts['today'] || 'true' === (string) $atts['today'] );

	/*
	 * Tam genişlik (100vw) Elementor boxed container / padding / max-width
	 * kısıtını ezer. Yönetim önizlemesi aynı kısa kodu dar bir kutuda
	 * basar: orada kırılım uygulanmaz, kart kutuya sığar.
	 */
	$fullwidth = ( '1' === (string) $atts['fullwidth'] || 'true' === (string) $atts['fullwidth'] ) && ! is_admin();

	$wrap_class = 'qrms-cs';
	if ( $fullwidth ) {
		$wrap_class .= ' qrms-cs--full';
	}

	$durum = qrms_cs_durum( null, $hours );

	$metin = array(
		'acik'    => qrms_cs_cevir( __( 'Şu an açığız', 'qrms' ) ),
		'kapali'  => qrms_cs_cevir( __( 'Şu an kapalıyız', 'qrms' ) ),
		/* translators: %d: minutes until closing */
		'kapanis' => qrms_cs_cevir( __( 'Kapanışa %d dk.', 'qrms' ) ),
		/* translators: %s: day and time of the next opening */
		'acilis'  => qrms_cs_cevir( __( 'Açılış: %s', 'qrms' ) ),
		'bugun'   => qrms_cs_cevir( __( 'Bugün', 'qrms' ) ),
		'yarin'   => qrms_cs_cevir( __( 'Yarın', 'qrms' ) ),
	);

	if ( 'closing' === $durum['durum'] ) {
		$durum_sinif = 'is-closing';
		$durum_metin = sprintf( $metin['kapanis'], (int) $durum['kalan'] );
	} elseif ( 'open' === $durum['durum'] ) {
		$durum_sinif = 'is-open';
		$durum_metin = $metin['acik'];
	} else {
		$durum_sinif = 'is-shut';
		$durum_metin = $metin['kapali'];
	}

	$sonraki_metin = '';
	if ( 'closed' === $durum['durum'] && ! empty( $durum['sonraki'] ) ) {
		$g = (int) $durum['sonraki']['gun'];
		$gun_adi = ( 0 === $g ) ? $metin['bugun'] : ( 1 === $g ? $metin['yarin'] : $labels[ $durum['sonraki']['key'] ] );
		$sonraki_metin = sprintf( $metin['acilis'], $gun_adi . ' ' . $durum['sonraki']['saat'] );
	}

	/*
	 * Sayfa önbelleğe alınırsa sunucudaki durum/bugün bayatlar. Kart, aynı
	 * hesabın tarayıcıda tekrarlanması için tabloyu ve site saat farkını
	 * taşır (qrms_cs_istemci_betigi). JS yoksa sunucu çıktısı geçerli kalır.
	 */
	$istemci = array(
		'h'    => $hours,
		'off'  => function_exists( 'wp_timezone' )
			? (int) round( wp_timezone()->getOffset( new DateTime( 'now', wp_timezone() ) ) / 60 )
			: (int) round( (float) get_option( 'gmt_offset', 0 ) * 60 ),
		'k'    => qrms_cs_day_keys(),
		'esik' => qrms_cs_kapanis_esigi(),
		'g'    => array_values( $labels ),
		't'    => $metin,
	);

	ob_start();
	?>
	<?php // Dış sarmalayıcı sayfa genişliğine yayılır; kart zemini onda, liste .qrms-cs-inner'da ortalanır. ?>
	<div class="<?php echo esc_attr( $wrap_class ); ?>">
	<?php // Kart ve başlık liste DIŞINDA durur: renk değişkenleri de burada, kapsayıcıda toplanır. ?>
	<section class="qrms-cs-card"<?php echo qrms_cs_inline_style_attr(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr içeride. ?> data-cs="<?php echo esc_attr( wp_json_encode( $istemci ) ); ?>"<?php echo $only ? ' data-cs-only="1"' : ''; ?> aria-labelledby="qrms-cs-baslik">
		<div class="qrms-cs-inner">
		<div class="qrms-cs-head">
			<h2 class="qrms-cs-title" id="qrms-cs-baslik">
				<span class="qrms-cs-badge" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" focusable="false">
						<circle cx="12" cy="12" r="9"></circle>
						<path d="M12 7v5l3 2"></path>
					</svg>
				</span>
				<span class="qrms-cs-title-text"><?php echo esc_html( qrms_cs_cevir( __( 'Çalışma Saatleri', 'qrms' ) ) ); ?></span>
			</h2>
			<?php // Durum metinle birlikte verilir; renk tek başına anlam taşımaz. ?>
			<span class="qrms-cs-status <?php echo esc_attr( $durum_sinif ); ?>">
				<span class="qrms-cs-status-dot" aria-hidden="true"></span>
				<svg class="qrms-cs-status-clock" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
				<span class="qrms-cs-status-text"><?php echo esc_html( $durum_metin ); ?></span>
			</span>
		</div>
		<p class="qrms-cs-next"<?php echo '' === $sonraki_metin ? ' hidden' : ''; ?>><?php echo esc_html( $sonraki_metin ); ?></p>

	<ul class="qrms-cs-list">
		<?php foreach ( qrms_cs_day_keys() as $key ) : ?>
			<?php
			if ( $only && $key !== $today ) {
				continue;
			}

			$day       = $hours[ $key ];
			$classes   = array( 'qrms-cs-item' );
			$is_today  = ( $key === $today );
			$is_closed = ! empty( $day['closed'] );

			if ( $is_today ) {
				$classes[] = 'is-today';
			}
			if ( $is_closed ) {
				$classes[] = 'is-closed';
			}
			?>
			<?php // data-day: yönetimdeki canlı önizleme satırı gün kartıyla bu anahtardan eşleştirir. ?>
			<li class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-day="<?php echo esc_attr( $key ); ?>">
				<span class="qrms-cs-item-day">
					<?php echo esc_html( $labels[ $key ] ); ?>
					<span class="qrms-cs-today-tag"<?php echo $is_today ? '' : ' hidden'; ?>><?php echo esc_html( $metin['bugun'] ); ?></span>
				</span>
				<span class="qrms-cs-item-hours"><?php echo esc_html( qrms_cs_format_day( $day ) ); ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
		</div>
	</section>
	</div>
	<?php
	echo qrms_cs_istemci_betigi(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sabit betik.
	return (string) ob_get_clean();
}

/**
 * Önbellekli sayfada durumu ve "Bugün" satırını tarayıcıda tazeleyen betik.
 *
 * Sayfa başına bir kez basılır. Mantık qrms_cs_durum() ile birebir aynıdır:
 * site saat farkı (off) ile işletmenin yerel saati hesaplanır, gece yarısını
 * aşan mesai önceki günden okunur.
 *
 * @return string
 */
function qrms_cs_istemci_betigi() {
	static $basildi = false;
	if ( $basildi || is_admin() ) {
		return '';
	}
	$basildi = true;

	$js = <<<'JS'
(function(){
	function dk(s){var p=String(s||'00:00').split(':');return (+p[0])*60+(+p[1]||0);}
	function kapsar(d,n){if(!d||d.closed)return false;var o=dk(d.open),c=dk(d.close);if(o===c)return true;return c>o?(n>=o&&n<c):(n>=o);}
	document.querySelectorAll('.qrms-cs-card[data-cs]').forEach(function(card){
		var v;try{v=JSON.parse(card.getAttribute('data-cs'));}catch(e){return;}
		var K=v.k||[];if(K.length!==7)return;
		var h=v.h||{},z=new Date(Date.now()+(v.off||0)*60000);
		var iso=(z.getUTCDay()+6)%7,n=z.getUTCHours()*60+z.getUTCMinutes(),key=K[iso],d=h[key];
		var acik=false,kalan=null,o,c;
		if(kapsar(d,n)){acik=true;o=dk(d.open);c=dk(d.close);if(o!==c)kalan=c>o?c-n:(1440-n)+c;}
		else{var p=h[K[(iso+6)%7]];if(p&&!p.closed){o=dk(p.open);c=dk(p.close);if(c<o&&n<c){acik=true;kalan=c-n;}}}
		var st=card.querySelector('.qrms-cs-status'),tx=card.querySelector('.qrms-cs-status-text'),nx=card.querySelector('.qrms-cs-next'),t=v.t||{};
		if(!st||!tx)return;
		st.classList.remove('is-open','is-closing','is-shut');
		var sonraki='';
		if(acik&&kalan!==null&&kalan<=v.esik){st.classList.add('is-closing');tx.textContent=String(t.kapanis).replace('%d',kalan);}
		else if(acik){st.classList.add('is-open');tx.textContent=t.acik;}
		else{st.classList.add('is-shut');tx.textContent=t.kapali;
			for(var g=0;g<=7;g++){var gk=K[(iso+g)%7],gd=h[gk];if(!gd||gd.closed||!gd.open)continue;if(g===0&&n>=dk(gd.open))continue;
				var ad=g===0?t.bugun:(g===1?t.yarin:(v.g||[])[(iso+g)%7]);sonraki=String(t.acilis).replace('%s',ad+' '+gd.open);break;}}
		if(nx){nx.textContent=sonraki;nx.hidden=!sonraki;}
		if(card.hasAttribute('data-cs-only'))return;
		card.querySelectorAll('.qrms-cs-item').forEach(function(li){
			var bu=li.getAttribute('data-day')===key,tag=li.querySelector('.qrms-cs-today-tag');
			li.classList.toggle('is-today',bu);if(tag)tag.hidden=!bu;
		});
	});
})();
JS;

	return qrms_betik_bas( $js, 'qrms-cs-durum' );
}
