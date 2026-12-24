<?php
if (!defined('ABSPATH')) exit;

/**
 * Yorum/form sabit metnini QR Çeviri tablosundan geçirir (item_type=review).
 *
 * Çeviri yoksa veya modül kapalıysa girdi (Türkçe) döner. AJAX uçlarında
 * dil rma_get_current_lang() — $_REQUEST['lang'] sonra rma_lang cookie.
 * admin-ajax cache dışı; fetch credentials: 'same-origin'.
 *
 * Bu modül _qmo-ortak yüklemez; köprü burada durur.
 *
 * @param string $metin Türkçe kaynak (genelde __( '…', 'qrms' ) çıktısı).
 * @return string
 */
if (!function_exists('qrm_ceviri_review')) {
    function qrm_ceviri_review($metin) {
        $metin = (string) $metin;
        if (function_exists('rma_ceviri_modul')) {
            return rma_ceviri_modul('review', $metin);
        }
        return $metin;
    }
}

/**
 * form-script.php inline JS için localize yükü.
 *
 * Script wp_enqueue ile değil shortcode çıktısına gömülür; footer
 * wp_localize_script yarışırdı. Aynı dizi burada JSON olarak basılır.
 *
 * @return array<string,string>
 */
if (!function_exists('qrm_ceviri_review_js_metinleri')) {
    function qrm_ceviri_review_js_metinleri() {
        return [
            'genericError' => qrm_ceviri_review(__('Bir şeyler ters gitti, lütfen tekrar deneyin.', 'qrms')),
            'rateRequired' => qrm_ceviri_review(__('Devam etmek için lütfen tüm kriterleri puanlayın.', 'qrms')),
            'thanks'       => qrm_ceviri_review(__('Değerlendirmeniz için teşekkürler!', 'qrms')),
            'loading'      => qrm_ceviri_review(__('Yükleniyor…', 'qrms')),
            'mediaError'   => qrm_ceviri_review(__('Geçersiz görsel veya boyut sınırı aşıldı.', 'qrms')),
            'loadMore'     => qrm_ceviri_review(__('Daha Fazla Göster', 'qrms')),
            'filterEmpty'  => qrm_ceviri_review(__('Bu filtreye uygun yorum yok.', 'qrms')),
            'clearFilters' => qrm_ceviri_review(__('Filtreyi temizle', 'qrms')),
            'fieldRequired'=> qrm_ceviri_review(__('Lütfen zorunlu alanları doldurun.', 'qrms')),
            'summaryEdit'  => qrm_ceviri_review(__('Düzenle', 'qrms')),
        ];
    }
}

// 0. VARSAYILAN AYARLAR VE GÜVENLİ GETTER
// Not: get_option() doğrudan çağrılmaz. Böylece eklenti güncellendiğinde
// (reaktivasyon olmadan) yeni ayar anahtarları eski kurulumlarda da eksiksiz gelir.
//
/**
 * Yönetici option metnini QR Çeviri tablosundan geçirir (item_type=option).
 *
 * Hash uyuşmazsa veya çeviri yoksa girdi (yönetici metni) döner.
 *
 * @param string $field qrm_settings.* anahtarı.
 * @param string $metin Canlı yönetici metni.
 * @return string
 */
if (!function_exists('qrm_ceviri_option')) {
    function qrm_ceviri_option($field, $metin) {
        $metin = (string) $metin;
        if (function_exists('rma_ceviri_option')) {
            return rma_ceviri_option($field, $metin);
        }
        return $metin;
    }
}

/**
 * Yorum formu alan etiketi (item_type=form_field, field=label).
 *
 * @param int    $id     qrm_form_fields.id.
 * @param string $etiket field_label.
 * @return string
 */
if (!function_exists('qrm_ceviri_form_alan')) {
    function qrm_ceviri_form_alan($id, $etiket) {
        $etiket = (string) $etiket;
        if (function_exists('rma_ceviri_veri')) {
            return rma_ceviri_veri('form_field', (int) $id, 'label', $etiket);
        }
        return $etiket;
    }
}

/**
 * Özel form alan etiketi (item_type=cf_field, field=label).
 *
 * @param int    $id     qrm_custom_form_fields.id.
 * @param string $etiket label.
 * @return string
 */
if (!function_exists('qrm_ceviri_cf_alan')) {
    function qrm_ceviri_cf_alan($id, $etiket) {
        $etiket = (string) $etiket;
        if (function_exists('rma_ceviri_veri')) {
            return rma_ceviri_veri('cf_field', (int) $id, 'label', $etiket);
        }
        return $etiket;
    }
}

/**
 * Özel form başlık/gönder/başarı (item_type=cf_form).
 *
 * @param int    $id    qrm_custom_forms.id.
 * @param string $field title|submit_text|success_message.
 * @param string $metin Canlı metin.
 * @return string
 */
if (!function_exists('qrm_ceviri_cf_form')) {
    function qrm_ceviri_cf_form($id, $field, $metin) {
        $metin = (string) $metin;
        if (function_exists('rma_ceviri_veri')) {
            return rma_ceviri_veri('cf_form', (int) $id, $field, $metin);
        }
        return $metin;
    }
}

/**
 * Özel form alan seçeneği (item_type=cf_field, field=option_N).
 *
 * @param int    $id    qrm_custom_form_fields.id.
 * @param int    $index Seçenek sırası (0 tabanlı).
 * @param string $metin Orijinal seçenek metni.
 * @return string
 */
if (!function_exists('qrm_ceviri_cf_field_option')) {
    function qrm_ceviri_cf_field_option($id, $index, $metin) {
        $metin = (string) $metin;
        if ($metin === '') {
            return '';
        }
        if (function_exists('rma_ceviri_veri')) {
            return rma_ceviri_veri('cf_field', (int) $id, 'option_' . (int) $index, $metin);
        }
        return $metin;
    }
}

/**
 * İstek dilini çözümler (qr-ceviri kapalıysa 'tr').
 *
 * @return string
 */
if (!function_exists('qrm_pro_current_lang')) {
    function qrm_pro_current_lang() {
        if (function_exists('rma_get_current_lang')) {
            return rma_get_current_lang();
        }
        return 'tr';
    }
}

/**
 * AJAX uçlarında dil bağlamını başlatır.
 *
 * @return void
 */
if (!function_exists('qrm_pro_bootstrap_lang')) {
    function qrm_pro_bootstrap_lang() {
        qrm_pro_current_lang();
    }
}

// P1: Aşağıdaki varsayılanlar yönetici option'ıdır (VERİ).
// CSV'ye item_type=option, field=qrm_settings.* olarak çıkar.
function qrm_pro_default_settings() {
    return [
        'form_title' => 'Deneyiminizi Paylaşın',
        'btn_color' => '#10b981',
        'btn_text_color' => '#ffffff',
        'theme_style' => 'light',
        'auto_approve_rating' => 0,
        'reviews_per_page' => 3,
        // Ana sayfada formun üstünde herkese açık yorum bloğu.
        'public_reviews_show'      => 0,
        'public_reviews_count'     => 5,
        'public_reviews_sort'      => 'rating_high',
        'public_reviews_only_text' => 1,
        'qrm_reviews_pagination_mode' => 'loadmore',
        'show_overall_stats' => 1,
        // Önyüz istatistik widget'ı: kriter bar'ları (breakdown) veya yalnızca ortalama.
        'rating_display_mode' => 'breakdown',
        // Yorum formu adım/widget düzeni. Boş = önyüz eski sabit sırayı kullanır.
        'qrm_review_form_layout' => [],
        'crit_1_name' => 'Yemek Lezzeti', 'crit_1_active' => 1,
        'crit_2_name' => 'Hizmet Hızı', 'crit_2_active' => 1,
        'crit_3_name' => 'Temizlik', 'crit_3_active' => 1,
        'crit_4_name' => 'Atmosfer', 'crit_4_active' => 1,
        'crit_5_name' => 'Fiyat / Performans', 'crit_5_active' => 1,
        // Google Yorum Yönlendirme (Review Gating)
        'google_review_enabled' => 1,
        'google_review_url' => '',
        'google_review_threshold' => 3.5,
        'google_review_headline' => 'Bizi Sevdiğinize Sevindik! 🎉',
        'google_review_subtext' => 'Deneyiminizi 30 saniyenizi ayırıp Google üzerinden paylaşır mısınız? Bize çok yardımcı olur.',
        'google_review_btn_text' => "Google'da Değerlendir",
        'google_review_skip_text' => 'Hayır, teşekkürler',
        // Otomatik Form Alanı Renklendirme (Premium)
        'auto_color_enabled' => 0,
        'auto_color_1' => '#6366f1',
        'auto_color_2' => '#ec4899',
        'auto_color_3' => '#f59e0b',
        // İletişim Formu (ayrı shortcode, yorum listesi/ortalama olmadan)
        'contact_form_title' => 'Bize Ulaşın',
        // Hesap istendikten sonra puanlama penceresi (alt panel). Varsayılan açık.
        // qrm_bill_panel_form: boş = ana yorum formu, doluysa puanlamalı özel formun anahtarı.
        'qrm_bill_panel_enabled' => 1,
        'qrm_bill_panel_form'    => '',
        // Spam koruması: aynı kişi kaç dakikada bir form gönderebilir (0 = kapalı).
        // Tüm formlar için geçerlidir; yetkili kullanıcılar (edit_posts) muaftır.
        'qrm_spam_cooldown_minutes' => 10,

        // Rapor vardiyaları (v4.2.3) — saatler 0-23, bitiş saati hariçtir.
        'qrm_shifts' => [
            ['name' => 'Sabah', 'start' => 6,  'end' => 12],
            ['name' => 'Öğle',  'start' => 12, 'end' => 17],
            ['name' => 'Akşam', 'start' => 17, 'end' => 23],
            ['name' => 'Gece',  'start' => 23, 'end' => 6],
        ],
        // Kriter düşüş uyarısı eşiği (puan) — v4.2.4.
        'qrm_trend_drop_threshold' => 0.5,

        // Düşük puan uyarısı: müşteri masadayken yöneticiye e-posta.
        // Mevcut kurulumda habersiz e-posta başlamasın diye kapalı; yeni kurulumda açık.
        'qrm_low_alert_enabled'   => 0,
        'qrm_low_alert_threshold' => 3,
        'qrm_low_alert_email'     => '',

        // KVKK / pazarlama izni (v4.2.7) — metin boşsa checkbox render edilmez.
        'qrm_consent_text' => '',
        'qrm_consent_page_url' => '',

        // Yorum formu görsel yükleme (v4.2.8) — varsayılan kapalı.
        'qrm_media_enabled'   => 0,
        'qrm_media_max_files' => 2,
        'qrm_media_max_mb'    => 3,

        // Çok adımlı yorum formu (v4.4.0)
        'qrm_steps_summary_enabled' => 0,

        // --- Google Review Ödül Sistemi (v4.1.0) ---
        // Not: google_review_url / google_review_threshold gibi mevcut ayarlar
        // tekrar üretilmez, ödül modülü doğrudan onları okur.
        'qrm_reward_enabled' => 0,
        'qrm_reward_popup_title' => 'Bizi Sevdiğinize Sevindik!',
        'qrm_reward_popup_text' => 'Bizi Google üzerinden puanlayın ve bir sonraki siparişinizde %10 indirim kazanın!',
        'qrm_reward_popup_button_text' => "Google'da Değerlendir ve Kazan",
        'qrm_reward_popup_claim_text' => 'Kodunu Al',
        'qrm_reward_popup_waiting_text' => 'Değerlendirmeniz kontrol ediliyor...',
        'qrm_reward_popup_skip_text' => 'Şimdi değil',
        'qrm_reward_popup_email_step_title' => 'Son bir adım!',
        'qrm_reward_popup_email_step_text' => 'İndirim kodunuzu gönderebilmemiz için e-posta adresinizi yazın.',
        'qrm_reward_popup_email_placeholder' => 'ornek@eposta.com',
        'qrm_reward_popup_email_button_text' => 'Kodumu Gönder',
        'qrm_reward_popup_success_text' => 'İşte indirim kodunuz:',
        'qrm_reward_popup_already_used_text' => 'Bu e-posta adresi daha önce bir indirim kodu almış. Her e-posta adresi yalnızca bir kez kod alabilir.',
        'qrm_reward_popup_error_text' => 'Kod oluşturulamadı, lütfen birazdan tekrar deneyin.',
        'qrm_reward_popup_copy_text' => 'Kopyala',
        'qrm_reward_popup_copied_text' => 'Kopyalandı ✓',
        // Görsel özelleştirme
        'qrm_reward_popup_theme' => 'light',          // light | dark | custom
        'qrm_reward_popup_bg_color' => '#ffffff',
        'qrm_reward_popup_text_color' => '#1e293b',
        'qrm_reward_popup_btn_color' => '#10b981',
        'qrm_reward_popup_btn_text_color' => '#ffffff',
        'qrm_reward_popup_border_radius' => 18,
        // Süreler
        'qrm_reward_wait_seconds' => 30,              // Google butonuna basınca beklenen süre
        'qrm_reward_auto_trigger_seconds' => 20,      // hiç tıklanmazsa otomatik e-posta adımı (15-30)
        'qrm_reward_valid_days' => 30,                // kod geçerlilik süresi (gün); 0 = süresiz
        // Davranış tabanlı dönüşüm ölçümü (v4.3.1)
        // 1 = kod, Google'a gidene verilir. 0 = kod, formu dolduran herkese verilir
        // (Google'ın teşvikli yorum yasağına uygun; yeni kurulumların varsayılanı).
        'qrm_reward_google_required' => 1,
        'qrm_reward_require_return' => 1,             // 0 = eski süre tabanlı davranış
        'qrm_reward_min_away_seconds' => 20,            // sekmeden ayrılma süresi eşiği (5-120)
        'qrm_reward_confirm_text' => 'Google\'da değerlendirmeyi tamamladınız mı?',
        'qrm_reward_events_retention_days' => 180,      // olay tablosu saklama süresi
        // E-posta
        'qrm_reward_email_subject' => 'İndirim kodunuz hazır!',
        'qrm_reward_email_intro' => 'Değerlendirmeniz için teşekkür ederiz. Aşağıdaki indirim kodunu bir sonraki ziyaretinizde kullanabilirsiniz.',
    ];
}
function qrm_pro_get_settings() {
    return wp_parse_args(get_option('qrm_settings', []), qrm_pro_default_settings());
}

/**
 * Olumlu/olumsuz yorum ayrımının VARSAYILAN eşiği.
 *
 * Yorum listesindeki "Olumlu" / "Olumsuz" sekmeleri, sekme sayaçları ve
 * sayaçları üreten SQL'in tamamı bu tek değerden beslenir; eşik hiçbir yere
 * ikinci kez yazılmaz.
 */
const QRM_PRO_SENTIMENT_THRESHOLD = 3.0;

/**
 * Olumlu/olumsuz ayrımının eşiği.
 *
 * Ortalama puanı eşiğe EŞİT ya da üzerinde olan yorum olumlu, altındaki
 * olumsuz sayılır — nötr bir üçüncü kova yoktur, her yorum ikisinden birine
 * düşer.
 *
 * @return float 0-5 aralığına sıkıştırılmış eşik.
 */
function qrm_pro_sentiment_threshold() {
    /**
     * Olumlu/olumsuz ayrımının eşiği.
     *
     * @param float $threshold Varsayılan QRM_PRO_SENTIMENT_THRESHOLD.
     */
    $threshold = (float) apply_filters('qrm_pro_sentiment_threshold', QRM_PRO_SENTIMENT_THRESHOLD);

    return max(0.0, min(5.0, $threshold));
}

/**
 * Geliştirme günlüğü (v4.2.0). Üretimde tamamen sessizdir: yalnızca WP_DEBUG
 * ve WP_DEBUG_LOG açıkken yazar. Kod tabanında doğrudan error_log() çağrısı
 * yapılmaz, gerekiyorsa bu yardımcı kullanılır.
 */
function qrm_pro_debug_log($message) {
    if (!defined('WP_DEBUG') || !WP_DEBUG) return;
    if (!defined('WP_DEBUG_LOG') || !WP_DEBUG_LOG) return;
    if (!is_scalar($message)) $message = wp_json_encode($message);
    error_log('[QRM] ' . $message);
}

/**
 * Yöneticinin yazdığı form adım etiketlerini çeviri kataloğuna ekler.
 *
 * Adım etiketleri (Puanlama ayarlarındaki qrm_step_labels, yorum formu
 * düzenindeki step_labels ve her özel formun step_labels'ı) ön yüzde
 * qrm_ceviri_review() ile, yani SABİT 'review' kataloğu üzerinden
 * çevrilir. Katalog yalnızca koddaki metinleri içerdiği için yöneticinin
 * yazdığı "Bizi Puanlayın." gibi etiketler CSV dışa aktarımına hiç
 * çıkmıyor, dolayısıyla hiçbir dilde çevrilemiyordu. Anahtar metinden
 * türetildiği için (rma_ceviri_ui_anahtari) etiket değişirse eski çeviri
 * kendiliğinden devre dışı kalır.
 *
 * Yalnızca dışa aktarma / yönetim ekranlarında çağrılır; ön yüz çeviri
 * aramasını etkilemez.
 *
 * @param array<string,string[]> $katalog Tip => metinler.
 * @return array<string,string[]>
 */
if (!function_exists('qrm_ceviri_adim_etiketleri_katalogu')) {
    function qrm_ceviri_adim_etiketleri_katalogu($katalog) {
        $ek = [];

        if (function_exists('qrm_pro_get_settings')) {
            $settings = qrm_pro_get_settings();
            foreach (['qrm_step_labels'] as $alan) {
                if (!empty($settings[$alan]) && is_array($settings[$alan])) {
                    $ek = array_merge($ek, array_values($settings[$alan]));
                }
            }
            if (function_exists('qrm_pro_get_review_form_layout')) {
                $layout = qrm_pro_get_review_form_layout($settings);
                if (!empty($layout['step_labels']) && is_array($layout['step_labels'])) {
                    $ek = array_merge($ek, array_values($layout['step_labels']));
                }
                if (!empty($layout['summary_label'])) {
                    $ek[] = $layout['summary_label'];
                }
            }
        }

        global $wpdb;
        if (isset($wpdb) && function_exists('qrm_cf_forms_table') && function_exists('qrm_cf_get_form_settings')) {
            $tablo = qrm_cf_forms_table();
            $var   = function_exists('rma_ceviri_db_tablo_var_mi') ? rma_ceviri_db_tablo_var_mi($tablo) : true;
            $formlar = $var ? $wpdb->get_results("SELECT id, settings FROM {$tablo}") : [];
            foreach ((array) $formlar as $form) {
                $ayar = qrm_cf_get_form_settings($form);
                if (!empty($ayar['step_labels']) && is_array($ayar['step_labels'])) {
                    $ek = array_merge($ek, array_values($ayar['step_labels']));
                }
            }
        }

        $ek = array_filter(array_map(static function ($m) {
            return trim(sanitize_text_field((string) $m));
        }, $ek), 'strlen');

        if ($ek) {
            $mevcut           = isset($katalog['review']) ? (array) $katalog['review'] : [];
            $katalog['review'] = array_values(array_unique(array_merge($mevcut, $ek)));
        }

        return $katalog;
    }
    add_filter('rma_ceviri_modul_kaynak_metinleri', 'qrm_ceviri_adim_etiketleri_katalogu');
}
