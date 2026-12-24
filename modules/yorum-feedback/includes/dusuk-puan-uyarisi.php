<?php
if (!defined('ABSPATH')) exit;

// DÜŞÜK PUAN UYARISI: müşteri hâlâ masadayken yöneticiye e-posta.
// Ad ve telefon e-postaya yazılmaz; yönetici panelden görür (KVKK).

/** Saatte en fazla kaç uyarı gönderilir (kötüye kullanımda posta kutusu dolmasın). */
const QRM_LOW_ALERT_SAATLIK = 12;

/**
 * Bu puan için uyarı gönderilmeli mi?
 *
 * @param array $settings Ayarlar.
 * @param float $avg      Ortalama puan.
 * @return bool
 */
function qrm_pro_dusuk_puan_mi($settings, $avg) {
    return !empty($settings['qrm_low_alert_enabled'])
        && $avg > 0
        && $avg <= (float) $settings['qrm_low_alert_threshold'];
}

/** Uyarı alıcısı: ayardaki adres, yoksa site yöneticisi. */
function qrm_pro_dusuk_puan_alici($settings) {
    $to = isset($settings['qrm_low_alert_email']) ? trim((string) $settings['qrm_low_alert_email']) : '';
    return is_email($to) ? $to : (string) get_option('admin_email');
}

/**
 * E-posta konu ve gövdesi.
 *
 * @return array{0:string,1:string}
 */
function qrm_pro_dusuk_puan_metni($settings, $review_id, $avg, array $ratings, $comment, $table_no) {
    $masa = trim((string) $table_no) !== '' ? qrm_pro_masa_metni($table_no) : __('Masa belirtilmedi', 'qrms');
    $puan = number_format((float) $avg, 1, ',', '');
    $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);

    $satirlar = '';
    for ($i = 1; $i <= 5; $i++) {
        if (empty($ratings['rating_' . $i])) continue;
        $satirlar .= '<tr><td style="padding:8px 12px;border:1px solid #e2e8f0;background:#f8fafc;">' . esc_html($settings['crit_' . $i . '_name'])
            . '</td><td style="padding:8px 12px;border:1px solid #e2e8f0;font-weight:700;">' . (int) $ratings['rating_' . $i] . '/5</td></tr>';
    }

    $govde  = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:24px;color:#1e293b;">';
    $govde .= '<p style="margin:0 0 4px;font-size:22px;font-weight:700;">' . esc_html($masa) . ' · ' . esc_html($puan) . '/5</p>';
    $govde .= '<p style="font-size:14px;color:#475569;margin:0 0 18px;">' . esc_html(sprintf(
        /* translators: %s: saat */
        __('%s itibarıyla düşük puan geldi. Müşteri büyük olasılıkla hâlâ masada.', 'qrms'),
        current_time('H:i')
    )) . '</p>';
    if (trim((string) $comment) !== '') {
        $govde .= '<blockquote style="margin:0 0 18px;padding:12px 16px;background:#fef2f2;border-left:4px solid #b91c1c;font-size:16px;">' . nl2br(esc_html($comment)) . '</blockquote>';
    }
    if ($satirlar !== '') {
        $govde .= '<table style="border-collapse:collapse;font-size:14px;margin:0 0 18px;">' . $satirlar . '</table>';
    }
    $govde .= '<p style="font-size:14px;margin:0;"><a href="' . esc_url(admin_url('admin.php?page=qrms-yf-yorumlar')) . '">' . esc_html__('Yorumu panelde aç', 'qrms') . '</a></p></div>';

    return [sprintf('[%s] %s: %s/5', $site, $masa, $puan), $govde];
}

/**
 * Uyarıyı, yanıt müşteriye gittikten sonra gönderilmek üzere sıraya alır.
 * SMTP yavaşlığı ya da hatası yorum gönderimini etkilemez.
 */
function qrm_pro_dusuk_puan_uyar($settings, $review_id, $avg, array $ratings, $comment, $table_no) {
    if (!qrm_pro_dusuk_puan_mi($settings, $avg)) return false;

    $to = qrm_pro_dusuk_puan_alici($settings);
    if (!is_email($to)) return false;

    $anahtar = 'qrm_low_alert_' . gmdate('YmdH');
    $sayi    = (int) get_transient($anahtar);
    if ($sayi >= QRM_LOW_ALERT_SAATLIK) return false;
    set_transient($anahtar, $sayi + 1, HOUR_IN_SECONDS);

    list($konu, $govde) = qrm_pro_dusuk_puan_metni($settings, $review_id, $avg, $ratings, $comment, $table_no);

    add_action('shutdown', static function () use ($to, $konu, $govde) {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        if (!wp_mail($to, $konu, $govde, ['Content-Type: text/html; charset=UTF-8'])) {
            qrm_pro_debug_log('Düşük puan uyarısı gönderilemedi.');
        }
    }, 20);

    return true;
}
