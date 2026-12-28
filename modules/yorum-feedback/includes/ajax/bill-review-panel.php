<?php
/**
 * Hesap istendikten sonra puanlama penceresi (alt panel / modal).
 *
 * Akış: qr-chatbot buttons.js, "Hesap İste" AJAX'ı başarılı dönünce
 * qmoData.hesapPuan yapılandırması varsa bill-panel.js/css dosyalarını o anda
 * yükler; panel bu dosyadaki qrm_bill_review_panel ucundan mevcut puanlama
 * formunu (ayrı bir kopya değil, mevcut render fonksiyonları) HTML olarak alır.
 * Sayfa ilk yüklemesinde hiçbir JS/CSS/HTML eklenmez.
 *
 * @package QR_Menu_Reviews
 */

if (!defined('ABSPATH')) exit;

const QRM_BILL_PANEL_COOKIE = 'qrm_puan_verdi';

/**
 * Yönetim ayarı: hesap istendikten sonra puanlama penceresi açılsın mı?
 * Varsayılan açık (anahtar eski kurulumlarda yoksa qrm_pro_get_settings() varsayılanı gelir).
 *
 * @param array|null $settings
 * @return bool
 */
function qrm_bill_panel_enabled($settings = null) {
    if ($settings === null) {
        $settings = qrm_pro_get_settings();
    }
    return !empty($settings['qrm_bill_panel_enabled']);
}

/**
 * Pencerede gösterilebilecek özel formlar (aktif + puanlama alanı olan): key => başlık.
 *
 * @return array<string,string>
 */
function qrm_bill_panel_form_choices() {
    $out = [];
    foreach (qrm_pro_cf_review_forms() as $form) {
        if ($form->status === 'active') {
            $out[(string) $form->form_key] = (string) $form->title;
        }
    }
    return $out;
}

/**
 * Müşteri bu masada puan verdi mi? (Gönderim başarılı olunca sunucu çerezi yazar.)
 *
 * @return bool
 */
function qrm_bill_panel_puan_verildi_mi() {
    if (!isset($_COOKIE[QRM_BILL_PANEL_COOKIE])) {
        return false;
    }
    $deger = sanitize_title(wp_unslash((string) $_COOKIE[QRM_BILL_PANEL_COOKIE]));
    $masa  = qrm_pro_request_masa_slug();
    return $deger !== '' && $deger === ($masa !== '' ? $masa : '1');
}

/**
 * Başarılı bir puanlama gönderiminden sonra "bu masada puan verildi" işaretini yazar.
 * Hem ana yorum formu hem puanlamalı özel formlar çağırır; panel bir daha açılmaz.
 *
 * @return void
 */
function qrm_bill_panel_puan_verildi_isaretle() {
    if (headers_sent()) {
        return;
    }
    $masa = qrm_pro_request_masa_slug();
    setcookie(QRM_BILL_PANEL_COOKIE, $masa !== '' ? $masa : '1', [
        'expires'  => time() + 6 * HOUR_IN_SECONDS,
        'path'     => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
        'domain'   => defined('COOKIE_DOMAIN') && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * qmoData (buttons.js) yapılandırması. Modül kapalıysa ya da ayar kapalıysa
 * anahtar hiç eklenmez; buttons.js bu durumda hiçbir şey yapmaz.
 *
 * @param array  $veri   qmoData dizisi.
 * @param string $handle Script handle.
 * @return array
 */
function qrm_bill_panel_js_verisi($veri, $handle) {
    if ($handle !== 'qmo-buttons' || !qrm_bill_panel_enabled() || !qrm_pro_form_erisim_izni()) {
        return $veri;
    }

    $js  = 'modules/yorum-feedback/assets/js/bill-panel.js';
    $css = 'modules/yorum-feedback/assets/css/bill-panel.css';

    $veri['hesapPuan'] = [
        'action'  => 'qrm_bill_review_panel',
        'js'      => QRMS_PLUGIN_URL . $js,
        'css'     => QRMS_PLUGIN_URL . $css,
        'ver'     => QRMS_Helpers::asset_version($js),
        'cssVer'  => QRMS_Helpers::asset_version($css),
        'gecikme' => 1500,
        'masa'    => qrm_pro_request_masa_slug(),
        'baslik'  => qrm_ceviri_review(__('Bizi Değerlendirin', 'qrms')),
        'kapat'   => qrm_ceviri_review(__('Kapat', 'qrms')),
    ];
    return $veri;
}
add_filter('qmo_js_verisi', 'qrm_bill_panel_js_verisi', 10, 2);

/**
 * Seçili puanlama formunun HTML'i (mevcut render fonksiyonları; kopya form yok).
 *
 * @param array $settings qrm_pro_get_settings().
 * @return string Boş dönerse render edilemedi.
 */
function qrm_bill_panel_render($settings) {
    $key = sanitize_key((string) $settings['qrm_bill_panel_form']);

    // Özel form (ör. "Bizi Değerlendirin").
    if ($key !== '') {
        $form = qrm_cf_get_form_by_key($key);
        if (!$form || $form->status !== 'active') {
            return '';
        }
        $fields = qrm_cf_get_fields($form->id);
        if (!$fields || !qrm_cf_has_rating_field($fields)) {
            return '';
        }
        $s = qrm_cf_get_form_settings($form);
        return qrm_cf_form_style_block($form->id, $s)
            . qrm_cf_render_form($form, $fields, $s)
            . qrm_cf_render_form_script($form, $s);
    }

    // Ana yorum formu ([qr_menu_reviews] içindeki form; liste/istatistik olmadan).
    global $wpdb;
    $active_fields = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}qrm_form_fields WHERE is_active = 1 ORDER BY sort_order ASC");
    if (!$active_fields) {
        return '';
    }

    $html = qrm_pro_render_style_block($settings)
        . '<div class="qrm-wrap-full">'
        . qrm_pro_render_review_form($settings, $active_fields, '', false, 0, 'review', false)
        . '</div>';

    // Betik wp_footer'a kuyruklanır (AJAX'ta footer yok): kuyruktan alıp yanıta gömeriz.
    qrm_pro_render_form_script($settings, 0, false);
    if (!empty($GLOBALS['qrm_pro_form_scripts']['qrm-pro-contact-form'])) {
        $html .= qrm_pro_print_form_script_tag($GLOBALS['qrm_pro_form_scripts']['qrm-pro-contact-form'], 'qrm-pro-bill-form');
    }
    return $html;
}

add_action('wp_ajax_qrm_bill_review_panel', 'qrm_bill_panel_ajax');
add_action('wp_ajax_nopriv_qrm_bill_review_panel', 'qrm_bill_panel_ajax');

/**
 * Puanlama panelinin HTML'ini döndürür. Nonce + geçerli masa oturumu zorunlu
 * (hesap_iste ucuyla aynı koruma).
 *
 * @return void
 */
function qrm_bill_panel_ajax() {
    if (function_exists('qmo_oturum_zorla')) {
        qmo_oturum_zorla();
    } elseif (!qrm_pro_form_erisim_izni()) {
        wp_send_json_error(['kod' => 'oturum'], 403);
    }

    $settings = qrm_pro_get_settings();
    if (!qrm_bill_panel_enabled($settings)) {
        wp_send_json_error(['kod' => 'kapali']);
    }
    if (qrm_bill_panel_puan_verildi_mi()) {
        wp_send_json_error(['kod' => 'verildi']);
    }

    qrm_pro_bootstrap_lang();

    $html = '';
    try {
        $html = qrm_bill_panel_render($settings);
    } catch (\Throwable $e) {
        qrm_pro_debug_log('bill-panel render: ' . $e->getMessage());
    }

    if ($html === '') {
        wp_send_json_error(['kod' => 'form_yok']);
    }

    // Panel, form kısa kodu olmayan menü sayfasında açılır: form stili yanıtla gelir.
    $css  = 'modules/yorum-feedback/assets/css/frontend-form.css';
    $html = '<link rel="stylesheet" href="' . esc_url(add_query_arg('ver', QRMS_Helpers::asset_version($css), QRMS_PLUGIN_URL . $css)) . '">' . $html;

    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mevcut render fonksiyonları kendi çıktısını kaçışlar.
    wp_send_json_success(['html' => $html]);
}
