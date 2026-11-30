<?php
/**
 * Masa oturumuna bağlı sayfa içeriği ve tam sayfa önbelleği.
 *
 * SORUN: Garson/hesap çubuğu, chatbot ve yorum formu YALNIZCA geçerli masa
 * oturumu varken basılır. Sunucu önbelleği (LiteSpeed/gws) oturumlu bir
 * ziyaretçinin sayfasını depolarsa, o sürüm oturumsuz herkese servis edilir:
 * QR okutmamış kişi chatbotu, garson çağırmayı ve formu görür. Tersi de olur:
 * oturumsuz sürüm oturumlu müşteriye servis edilir ve butonlar "QR okutun"
 * uyarısına döner.
 *
 * ÇÖZÜM (üç katman, hiçbiri güvenliğin kendisi değildir — uçlar oturumu zaten
 * sunucuda doğrular):
 *   1) Oturumlu yanıt ASLA depolanmaz (DONOTCACHEPAGE + LSCache no-cache).
 *      Böylece önbellekte yalnızca oturumsuz sürüm bulunur.
 *   2) İstemci, sayfa sürümünü (window.qmoOturumUi) ipucu çerezi (qmo_o) ile
 *      karşılaştırır:
 *        - sürüm oturumsuz ama çerez var  → oturumlu müşteri önbellekli sayfa
 *          görmüş; önbellek anahtarını değiştiren bir parametreyle BİR KEZ
 *          yenilenir.
 *        - sürüm oturumlu ama çerez yok   → oturumsuz ziyaretçiye oturumlu
 *          sürüm sızmış; [data-qmo-oturum] öğeleri kaldırılır.
 *   3) Sunucu, oturum geçersizken bayat ipucu çerezini siler.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qmo_oturum_istek_on_yuz_mu' ) ) {
	/**
	 * Tam sayfa HTML döndüren ön yüz isteği mi?
	 *
	 * @return bool
	 */
	function qmo_oturum_istek_on_yuz_mu() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		if ( function_exists( 'is_feed' ) && is_feed() ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'qmo_oturumlu_yanit_onbellege_alinmasin' ) ) {
	/**
	 * Geçerli masa oturumu taşıyan yanıtı önbellekten çıkarır; bayat ipucu
	 * çerezini temizler.
	 */
	function qmo_oturumlu_yanit_onbellege_alinmasin() {
		if ( ! qmo_oturum_istek_on_yuz_mu() || ! function_exists( 'qmo_oturum' ) ) {
			return;
		}

		if ( qmo_oturum() ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			do_action( 'litespeed_control_set_nocache', 'qr-menu-suite: masa oturumlu yanıt' );
			if ( ! headers_sent() ) {
				header( 'X-LiteSpeed-Cache-Control: no-cache' );
				nocache_headers();
			}
			return;
		}

		// Oturum yok/bitti ama ipucu çerezi duruyor: temizle (yalnızca PHP'nin
		// çalıştığı, yani önbellek ıskaladığı isteklerde).
		if ( isset( $_COOKIE['qmo_o'] ) && ! headers_sent() ) {
			setcookie(
				'qmo_o',
				'',
				array(
					'expires'  => time() - DAY_IN_SECONDS,
					'path'     => '/',
					'domain'   => '',
					'secure'   => is_ssl(),
					'httponly' => false,
					'samesite' => 'Lax',
				)
			);
			unset( $_COOKIE['qmo_o'] );
		}
	}
	add_action( 'template_redirect', 'qmo_oturumlu_yanit_onbellege_alinmasin', 0 );
}

if ( ! function_exists( 'qmo_oturum_ui_betigi' ) ) {
	/**
	 * Sayfa sürümünü ilan eder ve uyuşmazlığı düzeltir (head, bağımlılıksız).
	 */
	function qmo_oturum_ui_betigi() {
		if ( ! qmo_oturum_istek_on_yuz_mu() ) {
			return;
		}
		$var = function_exists( 'qmo_oturum' ) && qmo_oturum() ? 1 : 0;
		?>
<script id="qmo-oturum-ui">
window.qmoOturumUi=<?php echo (int) $var; ?>;
(function(d,w){
	var v=w.qmoOturumUi,h=/(?:^|;\s*)qmo_o=1/.test(d.cookie),k='qmo_oturum_yenile';
	if(v===1&&h){try{sessionStorage.removeItem(k);}catch(e){}return;}
	if(v===0&&h){
		/* Oturumlu müşteriye oturumsuz (önbellekli) sayfa geldi: bir kez, önbellek anahtarı değişerek yenile. */
		try{if(sessionStorage.getItem(k)){return;}sessionStorage.setItem(k,'1');}catch(e){return;}
		try{var u=new URL(w.location.href);u.searchParams.set('_o',Date.now().toString(36));w.location.replace(u.toString());}catch(e){}
		return;
	}
	if(v===1&&!h){
		/* Oturumsuz ziyaretçiye oturumlu sürüm sızdı: oturum gerektiren öğeleri kaldır. */
		var temizle=function(){var l=d.querySelectorAll('[data-qmo-oturum]');for(var i=0;i<l.length;i++){l[i].parentNode&&l[i].parentNode.removeChild(l[i]);}};
		if(d.readyState==='loading'){d.addEventListener('DOMContentLoaded',temizle);}else{temizle();}
		var st=d.createElement('style');st.textContent='[data-qmo-oturum]{display:none!important}';(d.head||d.documentElement).appendChild(st);
	}
})(document,window);
</script>
		<?php
	}
	add_action( 'wp_head', 'qmo_oturum_ui_betigi', 1 );
}
