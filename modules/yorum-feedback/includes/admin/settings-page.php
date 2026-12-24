<?php
if (!defined('ABSPATH')) exit;

// 5. ADMİN: AYARLAR & PUANLAMA
//
// Suite'e taşınırken sadeleşti:
//   - "Müşteri Bilgileri Formu" sekmesi Formlar düzenleyicisine taşındı
//     (qrms-yf-formlar&view=edit&system=review); bu sayfadaki JS sekme kabuğu kalktı.
//   - Google/ödül durumunu tekrarlayan bilgi kartı kaldırıldı: aynı checklist zaten
//     "Google & Ödül Sistemi" sayfasının başında duruyor. Geriye tek satırlık bir
//     bağlantı kaldı.
//
// google_review_* alanları bu formda YOK; kaydederken de dokunulmuyor (aşağıdaki
// array_key_exists koruması). O ayarların tek sahibi "Google & Ödül Sistemi"dir.

function qrm_pro_admin_settings() {
    if (!current_user_can('manage_options')) {
        wp_die('Bu sayfayı görüntüleme yetkiniz yok.');
    }

    $notice = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['qrm_save_settings'])) {
        check_admin_referer('qrm_save_review_form_settings');
        qrm_pro_admin_save_settings();
        $notice = 'Ayarlar ve puanlama kriterleri kaydedildi.';
    }

    $settings = qrm_pro_get_settings();
    ?>
    <div class="wrap qrm-pro-wrap">
        <h1<?php echo QRMS_Admin_Shell::duplicate_page_title_a11y_attr(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>Ayarlar &amp; Puanlama</h1>
        <?php
        if (function_exists('rma_ceviri_option_alan_dil_sayisi')) {
            $ceviri_n = rma_ceviri_option_alan_dil_sayisi(array(
                'qrm_settings.form_title',
                'qrm_settings.contact_form_title',
                'qrm_settings.qrm_consent_text',
                'qrm_settings.crit_1_name',
                'qrm_settings.crit_2_name',
                'qrm_settings.crit_3_name',
                'qrm_settings.crit_4_name',
                'qrm_settings.crit_5_name',
            ));
            echo rma_ceviri_bayat_uyari_html(rma_ceviri_bayat_uyari_ekran_metni($ceviri_n));
        }
        ?>

        <?php if ($notice !== ''): ?>
            <div class="notice notice-success is-dismissible"><p><?php echo esc_html($notice); ?></p></div>
        <?php endif; ?>

        <form method="POST">
            <?php wp_nonce_field('qrm_save_review_form_settings'); ?>

            <nav class="qrm-set-nav" aria-label="Ayar bölümleri">
                <a href="#qrm-set-puanlama">Puanlama ve form</a>
                <a href="#qrm-set-liste">Yorum listesi</a>
                <a href="#qrm-set-onay">Onay ve gizlilik</a>
                <a href="#qrm-set-guvenlik">Güvenlik</a>
                <a href="#qrm-set-rapor">Raporlama</a>
            </nav>

            <section class="qrm-set-section" id="qrm-set-puanlama" aria-labelledby="qrm-set-puanlama-h">
                <h2 class="qrm-set-section-title" id="qrm-set-puanlama-h">Puanlama ve form</h2>
                <p class="qrm-set-section-desc">Müşterinin doldurduğu yorum formunda neyin sorulacağı ve formun nasıl görüneceği. Alanlar ve adımlar Formlar sayfasındaki düzenleyicide.</p>
            <div class="qrm-card-row">
                <div class="qrm-card">
                    <h3>Puanlama Kriterleri</h3>
                    <p class="description">Müşteriden 5 yıldız üzerinden istenecek puanlama başlıkları. İstemediğinizi kapatabilirsiniz.</p>
                    <table class="form-table">
                        <?php for($i=1; $i<=5; $i++): ?>
                        <tr>
                            <th>Kriter <?php echo $i; ?></th>
                            <td>
                                <input type="text" name="crit_<?php echo $i; ?>_name" aria-label="<?php echo esc_attr(sprintf(__('Kriter %d adı', 'qrms'), $i)); ?>" value="<?php echo esc_attr($settings['crit_'.$i.'_name']); ?>" class="regular-text">
                                <label style="margin-left:10px;">
                                    <input type="checkbox" name="crit_<?php echo $i; ?>_active" value="1" <?php checked($settings['crit_'.$i.'_active'], 1); ?>> Aktif
                                </label>
                            </td>
                        </tr>
                        <?php endfor; ?>
                    </table>
                </div>

                <div class="qrm-card">
                    <h3>Form Görünümü</h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="qrm_form_title">Form Başlığı</label></th>
                            <td><input type="text" id="qrm_form_title" name="form_title" class="regular-text" value="<?php echo esc_attr($settings['form_title']); ?>"></td>
                        </tr>
                        <tr>
                            <th><label>Buton Rengi</label></th>
                            <td><input type="text" name="btn_color" class="qrm-color-picker" value="<?php echo esc_attr($settings['btn_color']); ?>"></td>
                        </tr>
                        <tr>
                            <th><label>Buton Yazı Rengi</label></th>
                            <td><input type="text" name="btn_text_color" class="qrm-color-picker" value="<?php echo esc_attr($settings['btn_text_color']); ?>"></td>
                        </tr>
                        <tr>
                            <th><label for="qrm_theme_style">Tema Stili</label></th>
                            <td>
                                <select id="qrm_theme_style" name="theme_style">
                                    <option value="light" <?php selected($settings['theme_style'], 'light'); ?>>Aydınlık Kutu</option>
                                    <option value="dark" <?php selected($settings['theme_style'], 'dark'); ?>>Karanlık Kutu</option>
                                    <option value="transparent" <?php selected($settings['theme_style'], 'transparent'); ?>>Saydam</option>
                                </select>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <div class="qrm-card">
                <h3><?php esc_html_e('Yorum Görseli Yükleme', 'qrms'); ?></h3>
                <p class="description">
                    <?php esc_html_e('Müşteriler yorum formundan fotoğraf ekleyebilir. Kapalıyken form ve akış eskisiyle aynıdır.', 'qrms'); ?>
                </p>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e('Görsel yükleme', 'qrms'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="qrm_media_enabled" value="1" <?php checked(!empty($settings['qrm_media_enabled'])); ?>>
                                <?php esc_html_e('Yorum formunda fotoğraf yüklemeye izin ver', 'qrms'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="qrm_media_max_files"><?php esc_html_e('Azami dosya sayısı', 'qrms'); ?></label></th>
                        <td>
                            <input type="number" id="qrm_media_max_files" name="qrm_media_max_files" min="1" max="5" step="1"
                                   class="small-text" value="<?php echo esc_attr((string) max(1, min(5, (int) $settings['qrm_media_max_files']))); ?>">
                            <p class="description"><?php esc_html_e('Varsayılan 2, üst sınır 5.', 'qrms'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="qrm_media_max_mb"><?php esc_html_e('Dosya başına azami boyut (MB)', 'qrms'); ?></label></th>
                        <td>
                            <input type="number" id="qrm_media_max_mb" name="qrm_media_max_mb" min="1" max="8" step="1"
                                   class="small-text" value="<?php echo esc_attr((string) max(1, min(8, (int) $settings['qrm_media_max_mb']))); ?>">
                            <p class="description"><?php esc_html_e('Varsayılan 3 MB, üst sınır 8 MB. Yalnızca JPEG, PNG ve WebP.', 'qrms'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="qrm-card">
                <h3><?php esc_html_e('Hesap Sonrası Puanlama', 'qrms'); ?></h3>
                <p class="description">
                    <?php esc_html_e('Müşteri menüde "Hesap İste" düğmesine bastıktan yaklaşık 1,5 saniye sonra puanlama formu alt panel olarak açılır. Aynı masa oturumunda en fazla bir kez açılır; müşteri puan verdiyse hiç açılmaz.', 'qrms'); ?>
                </p>
                <table class="form-table">
                    <tr>
                        <th><label for="qrm_bill_panel_enabled"><?php esc_html_e('Hesap istendikten sonra puanlama penceresini göster', 'qrms'); ?></label></th>
                        <td>
                            <label>
                                <input type="checkbox" id="qrm_bill_panel_enabled" name="qrm_bill_panel_enabled" value="1" <?php checked(!empty($settings['qrm_bill_panel_enabled'])); ?>>
                                <?php esc_html_e('Açık', 'qrms'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="qrm_bill_panel_form"><?php esc_html_e('Pencerede gösterilecek form', 'qrms'); ?></label></th>
                        <td>
                            <select id="qrm_bill_panel_form" name="qrm_bill_panel_form">
                                <option value="" <?php selected((string) $settings['qrm_bill_panel_form'], ''); ?>><?php esc_html_e('Ana yorum formu', 'qrms'); ?></option>
                                <?php foreach (qrm_bill_panel_form_choices() as $bp_key => $bp_title) : ?>
                                    <option value="<?php echo esc_attr($bp_key); ?>" <?php selected((string) $settings['qrm_bill_panel_form'], $bp_key); ?>><?php echo esc_html($bp_title); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Sayfada "Bizi Değerlendirin" gibi puanlamalı bir özel form kullanıyorsanız onu seçin.', 'qrms'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <details class="qrm-card qrm-set-adv">
                <summary><h3>Otomatik Renklendirme</h3> <span class="qrm-set-adv-tag">Gelişmiş</span></summary>
                <p class="description">Açıldığında formdaki tüm alanlar (puanlama kriterleri ve bilgi alanları) aşağıdaki üç rengi sırayla kullanır.</p>
                <table class="form-table">
                    <tr>
                        <th><label>Aktif Et</label></th>
                        <td><label><input type="checkbox" name="auto_color_enabled" value="1" <?php checked($settings['auto_color_enabled'], 1); ?>> Otomatik renklendirmeyi etkinleştir</label></td>
                    </tr>
                    <tr>
                        <th><label>Renk 1</label></th>
                        <td><input type="text" name="auto_color_1" class="qrm-color-picker" value="<?php echo esc_attr($settings['auto_color_1']); ?>"></td>
                    </tr>
                    <tr>
                        <th><label>Renk 2</label></th>
                        <td><input type="text" name="auto_color_2" class="qrm-color-picker" value="<?php echo esc_attr($settings['auto_color_2']); ?>"></td>
                    </tr>
                    <tr>
                        <th><label>Renk 3</label></th>
                        <td><input type="text" name="auto_color_3" class="qrm-color-picker" value="<?php echo esc_attr($settings['auto_color_3']); ?>"></td>
                    </tr>
                </table>
            </details>
            </section>

            <section class="qrm-set-section" id="qrm-set-liste" aria-labelledby="qrm-set-liste-h">
                <h2 class="qrm-set-section-title" id="qrm-set-liste-h">Yorum listesi</h2>
                <p class="qrm-set-section-desc">Onaylanan yorumların menü sayfasında nasıl ve kaç tane gösterileceği.</p>
                <div class="qrm-card">
                    <h3>Liste ve puan özeti</h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="qrm_reviews_per_page">Sayfada Gösterilecek Yorum</label></th>
                            <td>
                                <select id="qrm_reviews_per_page" name="reviews_per_page">
                                    <option value="3" <?php selected($settings['reviews_per_page'], '3'); ?>>3 Yorum</option>
                                    <option value="5" <?php selected($settings['reviews_per_page'], '5'); ?>>5 Yorum</option>
                                    <option value="all" <?php selected($settings['reviews_per_page'], 'all'); ?>>Tümü</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="qrm_public_reviews_show"><?php esc_html_e('Yorumlar sayfada görünsün mü?', 'qrms'); ?></label></th>
                            <td>
                                <label><input type="checkbox" id="qrm_public_reviews_show" name="public_reviews_show" value="1" <?php checked(!empty($settings['public_reviews_show'])); ?>> <?php esc_html_e('Evet, onaylanan yorumlar ana sayfada formun hemen üstünde gösterilsin', 'qrms'); ?></label>
                                <p class="description"><?php esc_html_e('Yalnızca onayladığınız yorumlar yayınlanır. Misafir adı kısaltılarak ("Ayşe Y.") gösterilir; e-posta ve telefon asla gösterilmez.', 'qrms'); ?></p>
                                <p>
                                    <label for="qrm_public_reviews_count"><?php esc_html_e('Kaç yorum gösterilsin?', 'qrms'); ?></label>
                                    <input type="number" id="qrm_public_reviews_count" name="public_reviews_count" min="1" max="20" class="small-text" value="<?php echo esc_attr((int) (isset($settings['public_reviews_count']) ? $settings['public_reviews_count'] : 5)); ?>">
                                </p>
                                <p>
                                    <label for="qrm_public_reviews_sort"><?php esc_html_e('Sıralama', 'qrms'); ?></label>
                                    <select id="qrm_public_reviews_sort" name="public_reviews_sort">
                                        <?php $prs = isset($settings['public_reviews_sort']) ? $settings['public_reviews_sort'] : 'rating_high'; ?>
                                        <?php foreach (qrm_pro_reviews_sort_options() as $k => $etiket): ?>
                                            <option value="<?php echo esc_attr($k); ?>" <?php selected($prs, $k); ?>><?php echo esc_html($etiket); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </p>
                                <p><label><input type="checkbox" name="public_reviews_only_text" value="1" <?php checked(!empty($settings['public_reviews_only_text'])); ?>> <?php esc_html_e('Yalnızca yorum metni yazılmış değerlendirmeleri göster', 'qrms'); ?></label></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="qrm_reviews_pagination_mode"><?php esc_html_e('Yorum listesi sayfalama', 'qrms'); ?></label></th>
                            <td>
                                <select id="qrm_reviews_pagination_mode" name="qrm_reviews_pagination_mode">
                                    <option value="loadmore" <?php selected($settings['qrm_reviews_pagination_mode'], 'loadmore'); ?>><?php esc_html_e('Daha Fazla Yükle (varsayılan)', 'qrms'); ?></option>
                                    <option value="pages" <?php selected($settings['qrm_reviews_pagination_mode'], 'pages'); ?>><?php esc_html_e('Sayfa numaraları', 'qrms'); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e('Ön yüzdeki yorum listesinin nasıl sayfalanacağını belirler.', 'qrms'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label>Puan Özeti</label></th>
                            <td>
                                <label><input type="checkbox" name="show_overall_stats" value="1" <?php checked(isset($settings['show_overall_stats']) ? $settings['show_overall_stats'] : 1, 1); ?>> Sayfa başında genel puan durumunu göster</label>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e('Puanlama görünümü', 'qrms'); ?></th>
                            <td>
                                <?php $rdm = isset($settings['rating_display_mode']) ? $settings['rating_display_mode'] : 'breakdown'; ?>
                                <label><input type="radio" name="rating_display_mode" value="breakdown" <?php checked($rdm, 'breakdown'); ?>> <?php esc_html_e('Kriter kırılımını göster', 'qrms'); ?></label><br>
                                <label><input type="radio" name="rating_display_mode" value="single" <?php checked($rdm, 'single'); ?>> <?php esc_html_e('Sadece genel ortalamayı göster', 'qrms'); ?></label>
                                <p class="description"><?php esc_html_e('Yalnızca önyüzdeki puan özeti widget\'ını etkiler. Yönetici yorum listesindeki kırılım her zaman görünür.', 'qrms'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>
            </section>

            <section class="qrm-set-section" id="qrm-set-onay" aria-labelledby="qrm-set-onay-h">
                <h2 class="qrm-set-section-title" id="qrm-set-onay-h">Onay ve gizlilik</h2>
                <p class="qrm-set-section-desc">Yorumların yayına çıkış kuralı ve kişisel verilerle ilgili tercihler.</p>
                <div class="qrm-card">
                    <h3>Yayın onayı</h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="qrm_auto_approve">Otomatik Onay</label></th>
                            <td>
                                <select id="qrm_auto_approve" name="auto_approve_rating">
                                    <option value="0" <?php selected($settings['auto_approve_rating'], 0); ?>>Kapalı — tümünü ben onaylayayım</option>
                                    <option value="4" <?php selected($settings['auto_approve_rating'], 4); ?>>Ortalaması 4 ve üzeri olanları anında yayınla</option>
                                </select>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="qrm-card">
                    <h3><?php esc_html_e('Düşük puan uyarısı', 'qrms'); ?></h3>
                    <p class="description"><?php esc_html_e('Düşük puan geldiği anda masa numarası ve yorumla birlikte e-posta alırsınız; müşteri masadan kalkmadan ilgilenebilirsiniz.', 'qrms'); ?></p>
                    <table class="form-table">
                        <tr>
                            <th><?php esc_html_e('Durum', 'qrms'); ?></th>
                            <td><label><input type="checkbox" name="qrm_low_alert_enabled" value="1" <?php checked(!empty($settings['qrm_low_alert_enabled']), true); ?>> <?php esc_html_e('Düşük puanda e-posta gönder', 'qrms'); ?></label></td>
                        </tr>
                        <tr>
                            <th><label for="qrm_low_alert_threshold"><?php esc_html_e('Uyarı eşiği', 'qrms'); ?></label></th>
                            <td>
                                <select id="qrm_low_alert_threshold" name="qrm_low_alert_threshold">
                                    <?php foreach (['2', '2.5', '3', '3.5'] as $qrm_esik): ?>
                                        <option value="<?php echo esc_attr($qrm_esik); ?>" <?php selected((float) $settings['qrm_low_alert_threshold'], (float) $qrm_esik); ?>><?php echo esc_html(sprintf(__('Ortalama %s ve altı', 'qrms'), str_replace('.', ',', $qrm_esik))); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="qrm_low_alert_email"><?php esc_html_e('Alıcı e-posta', 'qrms'); ?></label></th>
                            <td>
                                <input type="email" id="qrm_low_alert_email" name="qrm_low_alert_email" class="regular-text"
                                       value="<?php echo esc_attr($settings['qrm_low_alert_email']); ?>" placeholder="<?php echo esc_attr(get_option('admin_email')); ?>">
                                <p class="description"><?php esc_html_e('Boş bırakırsanız site yöneticisinin adresine gider.', 'qrms'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

            <div class="qrm-card">
                <h3><?php esc_html_e('KVKK / Pazarlama İzni', 'qrms'); ?></h3>
                <p class="description">
                    <?php esc_html_e('İsteğe bağlı onay kutusu tüm yorum, iletişim ve özel formlarda gösterilir. Metin boş bırakılırsa kutu hiç render edilmez; işaretlenmezse form normal gönderilir.', 'qrms'); ?>
                </p>
                <table class="form-table">
                    <tr>
                        <th><label for="qrm_consent_text"><?php esc_html_e('Onay metni', 'qrms'); ?></label></th>
                        <td>
                            <input type="text" id="qrm_consent_text" name="qrm_consent_text" class="large-text"
                                   value="<?php echo esc_attr($settings['qrm_consent_text']); ?>"
                                   placeholder="<?php esc_attr_e('Kampanya ve duyurulardan haberdar olmak istiyorum', 'qrms'); ?>">
                            <p class="description"><?php esc_html_e('Checkbox yanında görünen metin. Boşsa özellik kapalıdır.', 'qrms'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="qrm_consent_page_url"><?php esc_html_e('Aydınlatma Metni linki', 'qrms'); ?></label></th>
                        <td>
                            <input type="url" id="qrm_consent_page_url" name="qrm_consent_page_url" class="large-text"
                                   value="<?php echo esc_attr($settings['qrm_consent_page_url']); ?>"
                                   placeholder="https://">
                            <p class="description"><?php esc_html_e('Onay metninin yanında "Aydınlatma Metni" bağlantısı olarak açılır.', 'qrms'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="qrm_saklama_gun"><?php esc_html_e('Saklama süresi', 'qrms'); ?></label></th>
                        <td>
                            <input type="number" id="qrm_saklama_gun" name="qrm_saklama_gun" min="0" step="1" class="small-text"
                                   value="<?php echo esc_attr((string) get_option('qrm_saklama_gun', defined('QRM_PRIVACY_SAKLAMA_VARSAYILAN') ? QRM_PRIVACY_SAKLAMA_VARSAYILAN : 365)); ?>">
                            <?php esc_html_e('gün', 'qrms'); ?>
                            <p class="description">
                                <?php esc_html_e('Bu süreden eski kayıtlarda ad, telefon ve dahili not günlük olarak anonimleştirilir; form gönderimleri silinir. Yorum metni ve puan istatistik için korunur. Varsayılan 365 gün. 0 = süresiz (önerilmez, KVKK). IP adresleri her durumda 30 günde silinir.', 'qrms'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Eklenti silinirken', 'qrms'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="qrms_uninstall_veri_sil" value="1"
                                    <?php checked((bool) get_option('qrms_uninstall_veri_sil'), true); ?>>
                                <?php esc_html_e('Eklenti WordPress\'ten silindiğinde tüm tabloları ve ayarları da sil', 'qrms'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Varsayılan olarak kapalıdır: eklenti kaldırılsa bile yorumlar, ödüller ve analitik veritabanında kalır. İşaretlerseniz kaldırma işlemi bu verileri geri alınamaz biçimde siler.', 'qrms'); ?>
                            </p>
                        </td>
                    </tr>
                </table>
            </div>
            </section>

            <section class="qrm-set-section" id="qrm-set-guvenlik" aria-labelledby="qrm-set-guvenlik-h">
                <h2 class="qrm-set-section-title" id="qrm-set-guvenlik-h">Güvenlik</h2>
                <p class="qrm-set-section-desc">Aynı kişinin arka arkaya form göndermesini sınırlar.</p>
            <details class="qrm-card qrm-set-adv">
                <summary><h3>Spam Koruması</h3> <span class="qrm-set-adv-tag">Gelişmiş</span></summary>
                <p class="description">
                    Aynı ziyaretçi (IP ve girdiği e-posta/telefon üzerinden tanınır) bu süre dolmadan
                    ikinci bir form gönderemez. Yorum, iletişim ve özel formların hepsinde geçerlidir.
                    Yönetici ve editörler bu kısıttan muaftır.
                </p>
                <table class="form-table">
                    <tr>
                        <th><label for="qrm_spam_cooldown_minutes">Gönderimler arası bekleme</label></th>
                        <td>
                            <input type="number" id="qrm_spam_cooldown_minutes" name="qrm_spam_cooldown_minutes" min="0" max="1440" step="1"
                                   class="small-text" value="<?php echo intval($settings['qrm_spam_cooldown_minutes']); ?>"> dakika
                            <p class="description">Varsayılan 10 dakika. <code>0</code> yazarsanız kapanır (honeypot ve güvenlik sorusu çalışmaya devam eder).</p>
                        </td>
                    </tr>
                </table>
            </details>
            </section>

            <section class="qrm-set-section" id="qrm-set-rapor" aria-labelledby="qrm-set-rapor-h">
                <h2 class="qrm-set-section-title" id="qrm-set-rapor-h">Raporlama</h2>
                <p class="qrm-set-section-desc">Rapor ekranındaki vardiya kırılımı ve puan düşüşü uyarısı.</p>
            <details class="qrm-card qrm-set-adv">
                <summary><h3><?php esc_html_e('Rapor Vardiyaları', 'qrms'); ?></h3> <span class="qrm-set-adv-tag">Gelişmiş</span></summary>
                <p class="description">
                    <?php esc_html_e('Tüm Yorumlar → Rapor ekranındaki vardiya kırılımı bu saatlere göre hesaplanır. Bitiş saati hariçtir; gece yarısını geçen aralıklar (ör. 23–06) desteklenir.', 'qrms'); ?>
                </p>
                <table class="widefat striped qrm-shifts-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Ad', 'qrms'); ?></th>
                            <th><?php esc_html_e('Başlangıç (saat)', 'qrms'); ?></th>
                            <th><?php esc_html_e('Bitiş (saat)', 'qrms'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $shifts = qrm_pro_get_shifts($settings);
                        foreach ($shifts as $idx => $shift):
                        ?>
                        <tr>
                            <td>
                                <input type="text" name="qrm_shifts[<?php echo (int) $idx; ?>][name]" class="regular-text"
                                       value="<?php echo esc_attr($shift['name']); ?>">
                            </td>
                            <td>
                                <input type="number" name="qrm_shifts[<?php echo (int) $idx; ?>][start]" min="0" max="23" step="1" class="small-text"
                                       value="<?php echo esc_attr((string) (int) $shift['start']); ?>">
                            </td>
                            <td>
                                <input type="number" name="qrm_shifts[<?php echo (int) $idx; ?>][end]" min="0" max="23" step="1" class="small-text"
                                       value="<?php echo esc_attr((string) (int) $shift['end']); ?>">
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </details>

            <details class="qrm-card qrm-set-adv">
                <summary><h3><?php esc_html_e('Trend & Düşüş Uyarısı', 'qrms'); ?></h3> <span class="qrm-set-adv-tag">Gelişmiş</span></summary>
                <p class="description">
                    <?php esc_html_e('Rapor ekranındaki kriter trendleri ve son 7 günlük düşüş uyarısı bu eşiğe göre çalışır.', 'qrms'); ?>
                </p>
                <table class="form-table">
                    <tr>
                        <th><label for="qrm_trend_drop_threshold"><?php esc_html_e('Düşüş uyarı eşiği', 'qrms'); ?></label></th>
                        <td>
                            <input type="number" id="qrm_trend_drop_threshold" name="qrm_trend_drop_threshold"
                                   min="0.1" max="5" step="0.1" class="small-text"
                                   value="<?php echo esc_attr(number_format((float) $settings['qrm_trend_drop_threshold'], 1, '.', '')); ?>">
                            <?php esc_html_e('puan', 'qrms'); ?>
                            <p class="description"><?php esc_html_e('Bir kriterin son 7 günlük ortalaması, önceki 7 güne göre bu kadar veya daha fazla düşerse uyarı verilir (varsayılan 0,5).', 'qrms'); ?></p>
                        </td>
                    </tr>
                </table>
            </details>
            </section>

            <p class="submit">
                <input type="submit" name="qrm_save_settings" class="button button-primary button-large" value="Kaydet">
                <a href="<?php echo esc_url(qrm_pro_admin_url('qrms-yf-odul')); ?>" class="button" style="margin-left:8px;">Google &amp; Ödül Ayarları</a>
            </p>
        </form>
    </div>
    <?php
}

/**
 * Ayarlar formunun kaydı.
 *
 * Yalnızca bu sayfanın sahip olduğu anahtarlara dokunur. google_review_* ve ödül
 * ayarları burada hiç okunmaz — o alanlar formda yok, koruma olmadan her kayıt
 * onları sessizce sıfırlardı.
 *
 * @return void
 */
function qrm_pro_admin_save_settings() {
    $settings = qrm_pro_get_settings();

    // Eksik POST alanı mevcut değeri korur.
    if (isset($_POST['form_title'])) {
        $settings['form_title'] = sanitize_text_field(wp_unslash($_POST['form_title']));
    }
    $settings['btn_color']      = (isset($_POST['btn_color']) ? sanitize_hex_color(wp_unslash($_POST['btn_color'])) : '') ?: $settings['btn_color'];
    $settings['btn_text_color'] = (isset($_POST['btn_text_color']) ? sanitize_hex_color(wp_unslash($_POST['btn_text_color'])) : '') ?: $settings['btn_text_color'];
    if (isset($_POST['theme_style'])) {
        $settings['theme_style'] = sanitize_text_field(wp_unslash($_POST['theme_style']));
    }
    // Eksik POST alanı mevcut değeri korur (0'a/boşa çekilmez).
    if (isset($_POST['auto_approve_rating'])) {
        $settings['auto_approve_rating'] = intval($_POST['auto_approve_rating']);
    }
    if (isset($_POST['reviews_per_page'])) {
        $settings['reviews_per_page'] = sanitize_text_field(wp_unslash($_POST['reviews_per_page']));
    }
    $pagination_mode = isset($_POST['qrm_reviews_pagination_mode'])
        ? sanitize_key(wp_unslash($_POST['qrm_reviews_pagination_mode']))
        : 'loadmore';
    $settings['qrm_reviews_pagination_mode'] = in_array($pagination_mode, ['loadmore', 'pages'], true)
        ? $pagination_mode
        : 'loadmore';
    $settings['show_overall_stats']  = isset($_POST['show_overall_stats']) ? 1 : 0;
    $rdm = isset($_POST['rating_display_mode']) ? sanitize_key(wp_unslash($_POST['rating_display_mode'])) : 'breakdown';
    $settings['rating_display_mode'] = in_array($rdm, ['breakdown', 'single'], true) ? $rdm : 'breakdown';

    for ($i = 1; $i <= 5; $i++) {
        // Boş/eksik POST adı silmez: önceki ad, o da yoksa varsayılan korunur.
        $crit_name = isset($_POST['crit_'.$i.'_name']) ? trim(sanitize_text_field(wp_unslash($_POST['crit_'.$i.'_name']))) : '';
        if ($crit_name === '') {
            $crit_name = trim((string) ($settings['crit_'.$i.'_name'] ?? ''));
        }
        if ($crit_name === '') {
            $crit_defaults = isset($crit_defaults) ? $crit_defaults : qrm_pro_default_settings();
            $crit_name     = $crit_defaults['crit_'.$i.'_name'];
        }
        $settings['crit_'.$i.'_name']   = $crit_name;
        $settings['crit_'.$i.'_active'] = isset($_POST['crit_'.$i.'_active']) ? 1 : 0;
    }

    $settings['auto_color_enabled'] = isset($_POST['auto_color_enabled']) ? 1 : 0;
    $settings['auto_color_1'] = (isset($_POST['auto_color_1']) ? sanitize_hex_color(wp_unslash($_POST['auto_color_1'])) : '') ?: $settings['auto_color_1'];
    $settings['auto_color_2'] = (isset($_POST['auto_color_2']) ? sanitize_hex_color(wp_unslash($_POST['auto_color_2'])) : '') ?: $settings['auto_color_2'];
    $settings['auto_color_3'] = (isset($_POST['auto_color_3']) ? sanitize_hex_color(wp_unslash($_POST['auto_color_3'])) : '') ?: $settings['auto_color_3'];

    $settings['qrm_bill_panel_enabled'] = isset($_POST['qrm_bill_panel_enabled']) ? 1 : 0;
    $bp_form = isset($_POST['qrm_bill_panel_form']) ? sanitize_key(wp_unslash($_POST['qrm_bill_panel_form'])) : '';
    $settings['qrm_bill_panel_form'] = ($bp_form !== '' && array_key_exists($bp_form, qrm_bill_panel_form_choices())) ? $bp_form : '';

    // 0 = kapalı, üst sınır 1 gün.
    if (isset($_POST['qrm_spam_cooldown_minutes'])) {
        $settings['qrm_spam_cooldown_minutes'] = max(0, min(1440, intval($_POST['qrm_spam_cooldown_minutes'])));
    }

    if (function_exists('qrm_pro_sanitize_shifts_from_post')) {
        $settings['qrm_shifts'] = qrm_pro_sanitize_shifts_from_post(
            isset($_POST['qrm_shifts']) ? wp_unslash($_POST['qrm_shifts']) : []
        );
    }

    $settings['qrm_trend_drop_threshold'] = qrm_pro_trend_drop_threshold([
        'qrm_trend_drop_threshold' => isset($_POST['qrm_trend_drop_threshold'])
            ? floatval(wp_unslash($_POST['qrm_trend_drop_threshold']))
            : 0.5,
    ]);

    $settings['qrm_low_alert_enabled'] = isset($_POST['qrm_low_alert_enabled']) ? 1 : 0;
    if (isset($_POST['qrm_low_alert_threshold'])) {
        $settings['qrm_low_alert_threshold'] = max(1, min(4, floatval(wp_unslash($_POST['qrm_low_alert_threshold']))));
    }
    if (isset($_POST['qrm_low_alert_email'])) {
        $settings['qrm_low_alert_email'] = sanitize_email(wp_unslash($_POST['qrm_low_alert_email']));
    }

    if (array_key_exists('qrm_consent_text', $_POST)) {
        $settings['qrm_consent_text'] = sanitize_text_field(wp_unslash($_POST['qrm_consent_text']));
    }
    if (array_key_exists('qrm_consent_page_url', $_POST)) {
        $settings['qrm_consent_page_url'] = esc_url_raw(trim(wp_unslash($_POST['qrm_consent_page_url'])));
    }

    // Saklama süresi ve kaldırma tercihi ayrı option'larda durur: ilkini cron,
    // ikincisini uninstall.php okur — ikisi de qrm_settings dizisi yüklenmeden
    // erişilebilir olmalı.
    if (array_key_exists('qrm_saklama_gun', $_POST)) {
        update_option('qrm_saklama_gun', max(0, intval(wp_unslash($_POST['qrm_saklama_gun']))), false);
    }

    update_option('qrms_uninstall_veri_sil', isset($_POST['qrms_uninstall_veri_sil']) ? 1 : 0, false);

    $settings['qrm_media_enabled']   = isset($_POST['qrm_media_enabled']) ? 1 : 0;
    $settings['qrm_media_max_files'] = max(1, min(5, intval($_POST['qrm_media_max_files'] ?? 2)));
    $settings['qrm_media_max_mb']    = max(1, min(8, intval($_POST['qrm_media_max_mb'] ?? 3)));

    $settings['public_reviews_show']      = isset($_POST['public_reviews_show']) ? 1 : 0;
    $settings['public_reviews_count']     = max(1, min(20, intval($_POST['public_reviews_count'] ?? 5)));
    $prs_raw = isset($_POST['public_reviews_sort']) ? sanitize_key(wp_unslash($_POST['public_reviews_sort'])) : 'rating_high';
    $settings['public_reviews_sort']      = array_key_exists($prs_raw, qrm_pro_reviews_sort_options()) ? $prs_raw : 'rating_high';
    $settings['public_reviews_only_text'] = isset($_POST['public_reviews_only_text']) ? 1 : 0;

    // Adım etiketleri ve özet adımı Formlar > Ana Yorum Formu düzenleyicisinde (qrm_review_form_layout).

    update_option('qrm_settings', $settings);
    qrm_pro_flush_trend_drop_cache();
}
