<?php
if (!defined('ABSPATH')) exit;

// Küçük yardımcı: isim baş harfinden renkli avatar üretir
function qrm_pro_avatar_html($name) {
    $name = trim((string)$name) !== '' ? $name : 'M';
    $initial = mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
    $colors = ['#6366f1', '#ec4899', '#10b981', '#f59e0b', '#3b82f6', '#8b5cf6', '#ef4444', '#14b8a6'];
    $idx = array_sum(array_map('ord', str_split(substr($name, 0, 3)))) % count($colors);
    return '<span class="qrm-avatar" style="background:' . esc_attr($colors[$idx]) . '">' . esc_html($initial) . '</span>';
}

// JS kapalıyken (klasik POST akışı) Google yönlendirme ekranını sunucu tarafında üretir
function qrm_pro_render_google_cta($settings, $avg) {
    $stars = round($avg);
    $stars_html = str_repeat('★', $stars) . str_repeat('☆', 5 - $stars);
    ob_start();
    ?>
    <div class="qrm-google-cta" id="qrmGoogleCta">
        <div class="qrm-google-cta-icon">✓</div>
        <div class="qrm-google-cta-stars"><?php echo $stars_html; ?></div>
        <h3><?php echo esc_html(qrm_ceviri_option('qrm_settings.google_review_headline', $settings['google_review_headline'])); ?></h3>
        <p><?php echo esc_html(qrm_ceviri_option('qrm_settings.google_review_subtext', $settings['google_review_subtext'])); ?></p>
        <a href="<?php echo esc_url($settings['google_review_url']); ?>" target="_blank" rel="noopener noreferrer" class="qrm-btn qrm-google-btn"><?php echo esc_html(qrm_ceviri_option('qrm_settings.google_review_btn_text', $settings['google_review_btn_text'])); ?></a>
        <button type="button" class="qrm-google-skip" onclick="<?php echo esc_attr('document.getElementById(\'qrmGoogleCta\').outerHTML=' . wp_json_encode('<div class="qrm-alert qrm-success">' . esc_html(qrm_ceviri_review(__('Değerlendirmeniz için teşekkürler!', 'qrms'))) . '</div>') . ';'); ?>"><?php echo esc_html(qrm_ceviri_option('qrm_settings.google_review_skip_text', $settings['google_review_skip_text'])); ?></button>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Puanlama kriterleri HTML'i (crit_1..5). Stepper ve tek sayfa aynı çıktıyı kullanır.
 *
 * @param array $settings
 * @param int   $ac_index Otomatik renk indeksi (referans).
 * @return string
 */
function qrm_pro_render_rating_criteria($settings, &$ac_index) {
    $aktif = 0;
    for ($i = 1; $i <= 5; $i++) {
        if (!empty($settings['crit_' . $i . '_active'])) {
            $aktif++;
        }
    }
    $ilerleme_kalibi = qrm_ceviri_review(__('%1$d/%2$d puanlandı', 'qrms'));

    ob_start();
    ?>
    <div class="qrm-multi-rating">
        <div class="qrm-rating-guide">
            <p class="qrm-rating-hint"><?php echo esc_html(qrm_ceviri_review(__('Her kriteri 1–5 yıldızla puanlayın.', 'qrms'))); ?></p>
            <p class="qrm-rating-progress" aria-live="polite" data-tpl="<?php echo esc_attr($ilerleme_kalibi); ?>"><?php echo esc_html(sprintf($ilerleme_kalibi, 0, $aktif)); ?></p>
        </div>
        <?php
        for ($i = 1; $i <= 5; $i++) {
            if (empty($settings['crit_' . $i . '_active'])) {
                continue;
            }
            $c_name   = qrm_ceviri_option('qrm_settings.crit_' . $i . '_name', $settings['crit_' . $i . '_name']);
            if (trim((string) $c_name) === '') {
                // Ayarda ad boş bırakılmışsa etiketsiz (neyin puanlandığı belli olmayan)
                // satır yerine varsayılan kriter adı gösterilir.
                $varsayilan = qrm_pro_default_settings();
                $c_name     = $varsayilan['crit_' . $i . '_name'];
            }
            $ac_attr  = qrm_pro_auto_color_style($settings, $ac_index);
            $ac_class = $ac_attr ? ' qrm-ac' : '';
            echo '<div class="qrm-rating-row' . $ac_class . '"' . $ac_attr . ' role="radiogroup" aria-labelledby="cr_name_' . $i . '">
                    <span id="cr_name_' . $i . '">' . esc_html($c_name) . '</span>
                    <div class="qrm-rating-stars">
                        <input type="radio" id="cr_' . $i . '_5" name="rating_' . $i . '" value="5"><label for="cr_' . $i . '_5"></label>
                        <input type="radio" id="cr_' . $i . '_4" name="rating_' . $i . '" value="4"><label for="cr_' . $i . '_4"></label>
                        <input type="radio" id="cr_' . $i . '_3" name="rating_' . $i . '" value="3"><label for="cr_' . $i . '_3"></label>
                        <input type="radio" id="cr_' . $i . '_2" name="rating_' . $i . '" value="2"><label for="cr_' . $i . '_2"></label>
                        <input type="radio" id="cr_' . $i . '_1" name="rating_' . $i . '" value="1"><label for="cr_' . $i . '_1"></label>
                    </div>
                  </div>';
        }
        ?>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Yorum formu görsel yükleme alanı.
 *
 * @param array $media_limits
 * @return string
 */
function qrm_pro_render_review_media_upload($media_limits) {
    if (!is_array($media_limits)) {
        return '';
    }
    ob_start();
    ?>
    <div class="qrm-input-group qrm-media-upload" data-max-files="<?php echo esc_attr((string) $media_limits['max_files']); ?>" data-max-mb="<?php echo esc_attr((string) ($media_limits['max_bytes'] / (1024 * 1024))); ?>">
        <label for="qrm_review_media"><?php echo esc_html(qrm_ceviri_review(__('Fotoğraf ekle (isteğe bağlı)', 'qrms'))); ?></label>
        <input type="file" id="qrm_review_media" name="qrm_review_media[]" accept="image/jpeg,image/png,image/webp" multiple>
        <p class="qrm-media-hint description">
            <?php
            printf(
                esc_html(qrm_ceviri_review(__('En fazla %1$d görsel, dosya başına %2$d MB. JPEG, PNG veya WebP.', 'qrms'))),
                (int) $media_limits['max_files'],
                (int) ($media_limits['max_bytes'] / (1024 * 1024))
            );
            ?>
        </p>
        <div class="qrm-media-previews" aria-live="polite"></div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * JS kapalıyken klasik POST gönderimini işler.
 *
 * Yorum ve iletişim kısa kodları aynı gövdeyi kullanır; iletişim formu
 * `form_source === 'contact'` kontrolünü parametre olarak alır.
 *
 * @param array  $settings    Eklenti ayarları.
 * @param string $form_source 'review' veya 'contact'.
 * @return array{message:string,show_google_cta:bool,cta_avg:float|int,auto_open_reward:false|array}
 */
function qrm_pro_process_classic_form_submission($settings, $form_source = 'review') {
    $message          = '';
    $show_google_cta  = false;
    $cta_avg          = 0;
    $auto_open_reward = false;

    $gonderildi = $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['qrm_review_submit']);
    if ($form_source === 'contact') {
        $gonderildi = $gonderildi && isset($_POST['qrm_form_source']) && $_POST['qrm_form_source'] === 'contact';
    }

    // Değerlendirme formu yalnızca geçerli masa oturumunda işlenir (iletişim hariç).
    if ($gonderildi && $form_source !== 'contact' && !qrm_pro_form_erisim_izni()) {
        return ['message' => '<div class="qrm-alert qrm-error">' . esc_html(qrm_pro_form_erisim_mesaji()) . '</div>', 'show_google_cta' => false, 'cta_avg' => 0, 'auto_open_reward' => false];
    }

    if ($gonderildi && wp_verify_nonce($_POST['qrm_review_nonce'], 'qrm_submit_review')) {
        $result = qrm_pro_handle_review_submission($settings);
        if ($result['success']) {
            if (!empty($result['show_google'])) {
                $show_google_cta = true;
                $cta_avg = $result['avg'];
            } else {
                $message = '<div class="qrm-alert qrm-success">' . esc_html($result['message']) . '</div>';
                // v4.1.0: Ödül modülü açıksa popup sayfa yüklenir yüklenmez gösterilir.
                // Popup JS gerektirdiği için, JS tamamen kapalı ziyaretçilere eski
                // satır içi Google CTA'sı <noscript> içinde yedek olarak sunulur.
                if (!empty($result['show_reward'])) {
                    // JS kapalı akışta popup'ı sunucu açar; kod talebini
                    // yetkilendiren anahtar da bu yüzden popup'a gömülür.
                    $auto_open_reward = [
                        'review_id' => (int) $result['review_id'],
                        'claim'     => (string) $result['reward_claim'],
                    ];
                    $message .= '<noscript>' . qrm_pro_render_google_cta($settings, $result['avg']) . '</noscript>';
                }
            }
        } else {
            $message = '<div class="qrm-alert qrm-error">' . esc_html($result['message']) . '</div>';
        }
    }

    return [
        'message'          => $message,
        'show_google_cta'  => $show_google_cta,
        'cta_avg'          => $cta_avg,
        'auto_open_reward' => $auto_open_reward,
    ];
}

// 8. FRONT-END: PAYLAŞILAN YARDIMCILAR (Tema renkleri, otomatik renklendirme, stil/script bloğu)

function qrm_pro_hex_to_rgba($hex, $alpha = 1) {
    $hex = ltrim((string)$hex, '#');
    if (strlen($hex) == 3) { $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2]; }
    if (strlen($hex) != 6 || !ctype_xdigit($hex)) { return "rgba(0,0,0,$alpha)"; }
    $r = hexdec(substr($hex, 0, 2)); $g = hexdec(substr($hex, 2, 2)); $b = hexdec(substr($hex, 4, 2));
    return "rgba($r,$g,$b,$alpha)";
}

function qrm_pro_get_theme_colors($settings) {
    $bg_color = '#ffffff'; $text_color = '#1e293b'; $border_color = '#e2e8f0'; $card_bg = '#ffffff';
    if ($settings['theme_style'] == 'dark') {
        $bg_color = '#1f2937'; $text_color = '#f9fafb'; $border_color = '#374151'; $card_bg = '#111827';
    } elseif ($settings['theme_style'] == 'transparent') {
        $bg_color = 'transparent'; $text_color = 'inherit'; $border_color = 'rgba(0,0,0,0.1)'; $card_bg = 'transparent';
    }
    return [$bg_color, $text_color, $border_color, $card_bg];
}

/**
 * Alan sütun genişliği: yalnızca 'full' (tekli) veya 'half' (ikili).
 *
 * Elementor Form widget Column Width bu kısa kodlara uygulanmaz;
 * genişlik bu değerden CSS class `.half` ile üretilir.
 *
 * @param mixed $value
 * @return string 'full'|'half'
 */
function qrm_pro_sanitize_column_width($value) {
    return ($value === 'half') ? 'half' : 'full';
}

/**
 * Kaydedilmiş sütun genişliği. Sütun henüz yoksa (eski kurulum) önceki
 * otomatik davranışa düşer — migration çalışınca DB'deki değer geçerli olur.
 *
 * @param object|array $field
 * @param string       $context 'review' (yorum/iletişim) veya 'custom'
 * @return string 'full'|'half'
 */
function qrm_pro_field_column_width($field, $context = 'custom') {
    $row = is_object($field) ? get_object_vars($field) : (array) $field;

    if (isset($row['column_width']) && $row['column_width'] !== '' && $row['column_width'] !== null) {
        return qrm_pro_sanitize_column_width($row['column_width']);
    }

    if ($context === 'review') {
        $key = isset($row['field_key']) ? $row['field_key'] : '';
        return in_array($key, ['customer_name', 'customer_phone', 'table_no'], true) ? 'half' : 'full';
    }

    $type = isset($row['field_type']) ? $row['field_type'] : (isset($row['type']) ? $row['type'] : '');
    return in_array($type, ['text', 'email', 'tel', 'number', 'date'], true) ? 'half' : 'full';
}

// Otomatik renklendirme aktifse, formdaki sıradaki alan için CSS custom property döndürür (3 renk döngüsel).
function qrm_pro_auto_color_style($settings, &$ac_index) {
    if (empty($settings['auto_color_enabled'])) return '';
    $colors = [$settings['auto_color_1'], $settings['auto_color_2'], $settings['auto_color_3']];
    $color = $colors[$ac_index % 3];
    $ac_index++;
    return ' style="--qrm-ac:' . esc_attr($color) . ';--qrm-ac-soft:' . esc_attr(qrm_pro_hex_to_rgba($color, 0.14)) . ';"';
}

/**
 * Seçilmemiş yıldız rengi. Açık/bilinmeyen zeminde #7c8aa0 (#f8fafc üzerinde
 * 3,35:1, beyazda 3,50:1); koyu panelde (#374151 vb.) eski açık ton (6,9:1)
 * zaten yeterli kontrast verir, koyu temada düşürülmez.
 *
 * @param string $panel_bg Yıldızın oturduğu zemin (#rgb / #rrggbb).
 * @return string
 */
function qrm_pro_yildiz_pasif_rengi($panel_bg) {
    $hex = ltrim(trim((string) $panel_bg), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (preg_match('/^[0-9a-f]{6}$/i', $hex)) {
        $lum = 0;
        foreach ([0.2126, 0.7152, 0.0722] as $k => $w) {
            $v = hexdec(substr($hex, $k * 2, 2)) / 255;
            $lum += $w * ($v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4));
        }
        if ($lum < 0.18) {
            return '#cbd5e1';
        }
    }
    return '#7c8aa0';
}

/**
 * PAYLAŞILAN FORM STİLLERİ (v4.2.0)
 *
 * Yıldız puanlama, giriş alanları, buton, uyarı kutusu, captcha ve telefon alanı
 * stilleri tek bir yerde tanımlanır. Hem yorum/iletişim formu (qrm_pro_render_style_block)
 * hem de özel form builder formları (qrm_cf_form_style_block) bunu kullanır; böylece
 * v4.1.1'de düzeltilen input[type="tel"] sınıfı hatalar yeni formlarda tekrar etmez.
 *
 * @param array  $v     border_color, text_color, btn_color, btn_text_color, input_bg, panel_bg, radius
 * @param string $scope Boş değilse tüm seçiciler bu ön ekle sınırlandırılır (aynı sayfada
 *                      farklı renk temalı birden fazla form bulunabilsin diye).
 */
function qrm_pro_input_css($v, $scope = '') {
    $v = array_merge([
        'border_color'   => '#e2e8f0',
        'text_color'     => '#1e293b',
        'btn_color'      => '#10b981',
        'btn_text_color' => '#ffffff',
        'input_bg'       => '#ffffff',
        'panel_bg'       => '#f8fafc',
        'radius'         => 10,
    ], (array) $v);

    $border = $v['border_color'];
    $text   = $v['text_color'];
    $btn    = $v['btn_color'];
    $btn_tx = qrm_pro_okunur_metin_rengi($btn, $v['btn_text_color']);
    $in_bg  = $v['input_bg'];
    $panel  = $v['panel_bg'];
    $r      = intval($v['radius']) . 'px';

    // Ortak giriş alanı gövdesi: text / tel / textarea ve (yeni) email, number, date, select
    // aynı görünümü paylaşır. Yeni bir alan tipi eklemek için seçici listesine eklemek yeter.
    $star_off = qrm_pro_yildiz_pasif_rengi($panel);

    $input_body = "width: 100%; padding: 14px 16px; border: 1px solid $border; border-radius: $r; font-size: 15px; background: $in_bg; color: $text; font-family: inherit; transition: border-color .2s ease, box-shadow .2s ease;";
    $input_focus = "outline:none; border-color: $btn; box-shadow: 0 0 0 3px {$btn}22;";

    $rules = [
        // --- Yıldız puanlama ---
        ['.qrm-rating-stars', 'display: inline-flex; flex-direction: row-reverse; gap: 2px;'],
        ['.qrm-rating-stars input', 'position:absolute; opacity:0; width:1px; height:1px;'],
        // Pasif yıldız zemine karşı ≥3:1 (WCAG 1.4.11); seçili/hover #f59e0b değişmedi.
        // Dokunma alanı en az 44px: glif ortalanır, kutu büyür.
        ['.qrm-rating-stars label', 'cursor: pointer; font-size: 30px; color: ' . $star_off . '; transition: color .15s ease, transform .15s ease; line-height: 1; margin:0; min-width:44px; min-height:44px; display:inline-flex; align-items:center; justify-content:center;'],
        ['.qrm-rating-stars label:before', "content: '★';"],
        ['.qrm-rating-stars label:hover', 'transform: scale(1.15);'],
        ['.qrm-rating-stars input:checked ~ label, .qrm-rating-stars label:hover, .qrm-rating-stars label:hover ~ label', 'color: #f59e0b;'],
        ['.qrm-rating-stars input:focus-visible ~ label', 'outline: 2px solid #f59e0b; outline-offset: 2px; border-radius: 4px;'],

        // --- Giriş alanları ---
        ['.qrm-input-row', 'display: flex; flex-wrap: wrap; gap: 15px;'],
        ['.qrm-input-group', 'margin-bottom: 15px; flex: 1 1 100%;'],
        ['.qrm-input-group.half', 'flex: 1 1 calc(50% - 15px);'],
        ['.qrm-input-group label', 'display: block; font-weight: 600; margin-bottom: 8px; font-size: 14px; opacity: 0.9;'],
        ['.qrm-input-group input[type="text"], .qrm-input-group input[type="tel"], .qrm-input-group textarea', $input_body],
        ['.qrm-input-group input[type="text"]:focus, .qrm-input-group input[type="tel"]:focus, .qrm-input-group textarea:focus', $input_focus],
        // Bot tuzağı ekran dışı DEĞİL, kırpılarak gizlenir: büyük negatif left sağdan
        // sola dillerde (ar/he/fa) kaydırılabilir taşma yaratıyor, belge ~10.000px
        // genişleyip mobilde sayfa simsiyah/boş görünüyordu.
        ['.qrm-honeypot', 'position: absolute !important; width: 1px !important; height: 1px !important; margin: -1px !important; padding: 0 !important; border: 0 !important; overflow: hidden !important; clip: rect(0 0 0 0) !important; clip-path: inset(50%) !important; white-space: nowrap !important;'],

        // --- Buton ---
        ['.qrm-btn', "background: $btn; color: $btn_tx; border: none; padding: 16px 32px; border-radius: $r; font-size: 16px; font-weight: 600; cursor: pointer; width: 100%; text-transform: uppercase; letter-spacing: 0.5px; transition: transform .15s ease, box-shadow .15s ease, opacity .2s ease; display:flex; align-items:center; justify-content:center; gap:10px;"],
        // Tema `button:hover/:focus{background:#c36}` yazar; seçilen buton rengi korunur.
        ['.qrm-btn:hover, .qrm-btn:focus', "background: $btn; color: $btn_tx;"],
        ['.qrm-btn:hover', "transform: translateY(-2px); box-shadow: 0 8px 20px {$btn}44;"],
        ['.qrm-btn:disabled', 'opacity: .75; cursor: not-allowed; transform:none;'],
        ['.qrm-spinner', 'width:18px; height:18px; border-radius:50%; border:2.5px solid rgba(255,255,255,.4); border-top-color:#fff; animation: qrmSpin .7s linear infinite; display:inline-block;'],

        // --- Uyarı kutuları ---
        ['.qrm-alert', 'padding: 16px; border-radius: 10px; margin-bottom: 25px; text-align: center; font-weight: 500;'],
        ['.qrm-success', 'background: #dcfce7; color: #166534; border: 1px solid #bbf7d0;'],
        ['.qrm-error', 'background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;'],

        // --- Güvenlik sorusu (captcha) ---
        ['.qrm-captcha', "display:flex; align-items:center; flex-wrap:wrap; gap:10px; margin:4px 0 20px; padding:14px 16px; background:$panel; border:1px solid $border; border-radius:$r;"],
        ['.qrm-captcha label', 'font-weight:600; font-size:14px; margin:0;'],
        ['.qrm-captcha input', "width:90px; padding:10px 12px; border:1px solid $border; border-radius:8px; font-size:15px; text-align:center; background:$in_bg; color:$text;"],
        ['.qrm-captcha input:focus', "outline:none; border-color:$btn; box-shadow:0 0 0 3px {$btn}22;"],

        // --- TR telefon alanı (mevcut text stiliyle aynı görünmeli; taban kuraldan sonra gelir) ---
        ['.qrm-input-group input.qrm-tel-input', $input_body],
        ['.qrm-input-group input.qrm-tel-input:focus', $input_focus],
    ];

    return qrm_pro_css_rules($rules, $scope);
}

/**
 * Puanlama Kriterleri widget'ı (.qrm-multi-rating/.qrm-rating-row) ve adım
 * gezinme çubuğu (.qrm-nav-row/.qrm-btn-secondary) — hem yorum formunda hem
 * özel formlarda (qrm_cf_form_style_block) kullanılır.
 *
 * Önceden bu kurallar yalnızca qrm_pro_render_style_block()'un gömülü
 * <style> bloğunda, kapsamsız (scope'suz) tanımlıydı. Özel formlar (forms/
 * render.php) kendi kopyasını hiç basmıyordu — aynı sayfada [qr_menu_reviews]
 * kısa kodu da varsa ondan sızan stille tesadüfen görünüyordu, yoksa
 * (rating_group / google_reward genelleştirildikten sonra herhangi bir özel
 * formda) tamamen stilsiz kalıyordu. Artık paylaşılan tek fonksiyon.
 *
 * .qrm-multi-rating'e açık `width:100%` verilir: `.qrm-input-row`/
 * `.qrm-cf-fields` flex konteynerinin İÇİNDE (özel formlarda widget'lar aynı
 * satırda basılıyor) flex-basis:auto varsayılanı içeriğe göre daralıyor,
 * satırın geri kalanı boş kalıyor ve puanlama kutusu sayfanın solunda dar bir
 * blok gibi görünüyordu.
 *
 * @param array  $v     border_color, panel_bg, radius
 * @param string $scope Boş değilse tüm seçiciler bu ön ekle sınırlandırılır.
 */
function qrm_pro_rating_group_css($v, $scope = '') {
    $v = array_merge([
        'border_color' => '#e2e8f0',
        'panel_bg'     => '#f8fafc',
        'radius'       => 10,
    ], (array) $v);

    $border = $v['border_color'];
    $panel  = $v['panel_bg'];
    $r      = intval($v['radius']) . 'px';

    $rules = [
        ['.qrm-multi-rating', "width:100%; box-sizing:border-box; display:flex; flex-direction:column; gap:16px; margin-bottom:8px; padding:22px 20px; background:$panel; border-radius:$r;"],
        ['.qrm-rating-row', 'display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:4px 16px; border-radius:10px; transition:background .2s ease;'],
        ['.qrm-rating-row > span', 'font-weight:600; font-size:15px; line-height:1.3;'],
        ['.qrm-rating-row.qrm-ac', 'padding:10px 12px; background:var(--qrm-ac-soft, transparent); border-left:4px solid var(--qrm-ac, transparent);'],

        // Yönerge + canlı ilerleme (aria-live alanı).
        ['.qrm-rating-guide', 'display:flex; flex-wrap:wrap; justify-content:space-between; align-items:baseline; gap:2px 12px;'],
        ['.qrm-rating-hint, .qrm-rating-progress', 'margin:0; font-size:13px; line-height:1.4; opacity:.8;'],
        ['.qrm-rating-progress', 'font-weight:600; font-variant-numeric:tabular-nums;'],

        // Adım gezinmesi: son alanla buton arasına, önceki dar 6px yerine
        // gerçek bir nefes payı.
        ['.qrm-nav-row', 'display:flex; gap:12px; margin-top:32px;'],
        ['.qrm-nav-row .qrm-btn', 'flex:1 1 auto;'],

        // "Geri" butonu: temanın <button>'lara uyguladığı global stil (ör.
        // kenarlık rengi) bunu ezmesin diye kritik özellikler !important —
        // aynı sitede nav ileri/geri görünürlüğünü de aynı sorun etkilemişti.
        ['.qrm-btn-secondary', "background:transparent !important; border:1.5px solid $border !important; color:inherit !important; padding:16px 24px !important; border-radius:$r !important; font-size:15px; font-weight:600; cursor:pointer; flex:0 0 auto; transition:background .2s ease, border-color .2s ease, transform .15s ease; display:flex; align-items:center; justify-content:center; gap:8px;"],
        ['.qrm-btn-secondary:hover', "background:$panel !important; border-color:currentColor !important; transform:translateY(-1px);"],
        ['.qrm-btn-secondary:active', 'transform:translateY(0);'],

        // Dar ekran: ad üstte, yıldızlar altta ve aynı sol kenardan başlar. Yıldız kutusu
        // 44px, glif ortalı: kutu içindeki boşluk kadar negatif kenar boşluğu glifi ad ile hizalar.
        ['@media(max-width:600px)', '.qrm-multi-rating{padding:18px 16px; gap:12px;} .qrm-rating-row{gap:0 12px;} .qrm-rating-row > span{flex:1 1 100%;} .qrm-rating-row .qrm-rating-stars{display:flex; flex:1 1 100%; justify-content:flex-end; gap:6px; margin-left:-7px; width:calc(100% + 7px);}'],
    ];

    return qrm_pro_css_rules($rules, $scope);
}

/**
 * Ek alan tipleri (v4.2.0 form builder): e-posta, sayı, tarih, açılır liste,
 * tek/çoklu seçim. Yorum formu bu tipleri kullanmadığı için ayrı tutulur —
 * böylece mevcut formun çıktısı hiç değişmez.
 */
function qrm_cf_extra_field_css($v, $scope = '') {
    $border = $v['border_color'];
    $text   = $v['text_color'];
    $btn    = $v['btn_color'];
    $in_bg  = $v['input_bg'];
    $panel  = $v['panel_bg'];
    $r      = intval($v['radius']) . 'px';

    $body  = "width: 100%; padding: 14px 16px; border: 1px solid $border; border-radius: $r; font-size: 15px; background: $in_bg; color: $text; font-family: inherit; transition: border-color .2s ease, box-shadow .2s ease;";
    $focus = "outline:none; border-color: $btn; box-shadow: 0 0 0 3px {$btn}22;";

    $rules = [
        ['.qrm-input-group input[type="email"], .qrm-input-group input[type="number"], .qrm-input-group input[type="date"], .qrm-input-group select', $body],
        ['.qrm-input-group input[type="email"]:focus, .qrm-input-group input[type="number"]:focus, .qrm-input-group input[type="date"]:focus, .qrm-input-group select:focus', $focus],
        ['.qrm-input-group select', 'appearance:none; -webkit-appearance:none; background-image:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 12 12\'%3E%3Cpath fill=\'%2394a3b8\' d=\'M2 4l4 4 4-4z\'/%3E%3C/svg%3E"); background-repeat:no-repeat; background-position:right 14px center; background-size:12px; padding-right:38px;'],
        ['.qrm-choice-list', 'display:flex; flex-direction:column; gap:8px;'],
        ['.qrm-choice-list.inline', 'flex-direction:row; flex-wrap:wrap; gap:10px 18px;'],
        ['.qrm-choice', "display:flex; align-items:center; gap:9px; cursor:pointer; font-weight:500; font-size:15px; padding:10px 12px; border:1px solid $border; border-radius:$r; background:$panel; transition:border-color .2s ease, background .2s ease;"],
        ['.qrm-choice:hover', "border-color:$btn;"],
        ['.qrm-choice input', "width:auto; margin:0; accent-color:$btn; flex:0 0 auto;"],
        ['.qrm-choice span', 'line-height:1.35;'],
        ['.qrm-cf-desc', 'font-size:14px; line-height:1.6; opacity:.75; margin:0 0 22px;'],
        ['.qrm-cf-required', 'color:#ef4444; margin-left:2px;'],
    ];

    return qrm_pro_css_rules($rules, $scope);
}

/** Kural dizisini CSS metnine çevirir; $scope verilmişse her seçiciyi kapsamla sınırlar. */
function qrm_pro_css_rules($rules, $scope = '') {
    $scope = trim((string) $scope);
    $out = '';
    foreach ($rules as $rule) {
        list($selectors, $declarations) = $rule;
        if ($scope !== '' && strpos(ltrim($selectors), '@media') === 0) {
            // @media bloğu: kapsam, içteki her kuralın seçicisine eklenir
            // (önceden "$scope @media…" üretilip geçersiz CSS olarak düşüyordu).
            $declarations = preg_replace_callback('/([^{}]+)\{([^{}]*)\}/', function ($m) use ($scope) {
                $parts = array_map(function ($sel) use ($scope) {
                    return $scope . ' ' . trim($sel);
                }, explode(',', $m[1]));
                return implode(', ', $parts) . '{' . $m[2] . '}';
            }, $declarations);
            $out .= $selectors . ' { ' . $declarations . " }\n";
            continue;
        }
        if ($scope !== '') {
            $parts = array_map(function ($sel) use ($scope) {
                return $scope . ' ' . trim($sel);
            }, explode(',', $selectors));
            $selectors = implode(', ', $parts);
        }
        $out .= $selectors . ' { ' . $declarations . " }\n";
    }
    return $out;
}

function qrm_pro_render_style_block($settings) {
    list($bg_color, $text_color, $border_color, $card_bg) = qrm_pro_get_theme_colors($settings);
    ob_start();
    ?>
    <style>
        .qrm-wrap-full { width: 100%; font-family: inherit; color: <?php echo $text_color; ?>; box-sizing: border-box; max-width: 800px; margin: 0 auto;}
        .qrm-wrap-full *, .qrm-wrap-full *:before, .qrm-wrap-full *:after { box-sizing: border-box; }

        @keyframes qrmFadeInUp { from { opacity:0; transform: translateY(14px);} to { opacity:1; transform: translateY(0);} }
        @keyframes qrmPopIn { 0% { opacity:0; transform: scale(.85);} 100% { opacity:1; transform: scale(1);} }
        @keyframes qrmSpin { to { transform: rotate(360deg); } }
        .qrm-fade-in { animation: qrmFadeInUp .45s ease both; }

        /* Premium İstatistik Kutusu */
        .qrm-stats-panel { background: <?php echo $card_bg; ?>; padding: 25px; border-radius: 16px; border: 1px solid <?php echo $border_color; ?>; display: flex; flex-wrap: wrap; gap: 30px; margin-bottom: 40px; box-shadow: 0 4px 20px rgba(0,0,0,0.02);}
        .qrm-global-score { display: flex; flex-direction: column; align-items: center; justify-content: center; flex: 1 1 150px; border-right: 1px solid <?php echo $border_color; ?>; }
        .qrm-global-score .big-num { font-size: 48px; font-weight: 800; line-height: 1; color: <?php echo $text_color; ?>; }
        .qrm-global-score .stars { color: #f59e0b; font-size: 20px; margin: 5px 0;}
        .qrm-global-score .total-count { font-size: 13px; opacity: 0.6; }
        .qrm-crit-bars { flex: 2 1 300px; display: flex; flex-direction: column; gap: 10px; justify-content: center;}
        .qrm-crit-bar-row { display: flex; align-items: center; gap: 10px; font-size: 13px; font-weight: 600;}
        .qrm-crit-bar-label { width: 110px; opacity: 0.8;}
        .qrm-crit-bar-track { flex-grow: 1; height: 8px; background: <?php echo ($settings['theme_style'] == 'dark') ? '#374151' : '#e2e8f0'; ?>; border-radius: 4px; overflow: hidden; }
        .qrm-crit-bar-fill { height: 100%; background: linear-gradient(90deg,#f59e0b,#fbbf24); border-radius: 4px; transition: width .6s ease; }
        .qrm-crit-bar-val { width: 30px; text-align: right; }
        @media(max-width:600px){ .qrm-global-score{ border-right: none; border-bottom: 1px solid <?php echo $border_color; ?>; padding-bottom:20px; } }

        /* Form Css */
        .qrm-form-box { background: <?php echo $bg_color; ?>; padding: 30px; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,0.04); margin-bottom: 40px; border: 1px solid <?php echo $border_color; ?>; transition: box-shadow .3s ease; }
        .qrm-form-box h3 { margin-top: 0; font-size: 22px; font-weight: 700; margin-bottom: 34px; text-align: center;}

        /* Çoklu Yıldız Sistemi + adım gezinmesi: qrm_pro_rating_group_css() —
           özel formlarla (forms/render.php) paylaşılan tek tanım. */
        <?php echo qrm_pro_rating_group_css([
            'border_color' => $border_color,
            'panel_bg'     => ($settings['theme_style'] == 'dark') ? '#374151' : '#f8fafc',
            'radius'       => 10,
        ]); ?>

        /* Premium Otomatik Renklendirme (3 renk döngüsel, tüm form alanlarını kapsar) */
        .qrm-input-group.qrm-ac input[type="text"],
        .qrm-input-group.qrm-ac input[type="tel"],
        .qrm-input-group.qrm-ac textarea { border-left: 4px solid var(--qrm-ac, <?php echo $border_color; ?>); }
        .qrm-input-group.qrm-ac input[type="text"]:focus,
        .qrm-input-group.qrm-ac input[type="tel"]:focus,
        .qrm-input-group.qrm-ac textarea:focus { border-color: var(--qrm-ac, <?php echo $settings['btn_color']; ?>); box-shadow: 0 0 0 3px var(--qrm-ac-soft, transparent); }
        .qrm-input-group.qrm-ac label:before { content:''; display:inline-block; width:8px; height:8px; border-radius:50%; background:var(--qrm-ac, transparent); margin-right:6px; vertical-align:middle; }

        /* Giriş alanları / buton / uyarı / captcha / telefon alanı: paylaşılan blok.
           type="tel" alanlar (masa no) da text ile aynı görünümü alır — v4.1.1 düzeltmesi
           artık qrm_pro_input_css() içinde tek yerde tanımlı. */
        <?php echo qrm_pro_input_css([
            'border_color'   => $border_color,
            'text_color'     => $text_color,
            'btn_color'      => $settings['btn_color'],
            'btn_text_color' => $settings['btn_text_color'],
            'input_bg'       => ($settings['theme_style'] == 'dark') ? '#1f2937' : '#fff',
            'panel_bg'       => ($settings['theme_style'] == 'dark') ? '#374151' : '#f8fafc',
            'radius'         => 10,
        ]); ?>

        /* Google Yönlendirme Ekranı */
        .qrm-google-cta { text-align:center; padding: 20px 10px 5px; animation: qrmFadeInUp .5s ease both; }
        .qrm-google-cta-icon { width:56px; height:56px; line-height:56px; border-radius:50%; background:#dcfce7; color:#16a34a; font-size:28px; font-weight:700; margin:0 auto 14px; animation: qrmPopIn .4s ease .1s both; }
        .qrm-google-cta-stars { color:#f59e0b; font-size:24px; letter-spacing:2px; margin-bottom:10px; }
        .qrm-google-cta h3 { font-size:20px; font-weight:700; margin:0 0 8px; }
        .qrm-google-cta p { font-size:14px; opacity:.8; margin: 0 0 22px; line-height:1.5; }
        .qrm-google-btn { background:#fff; color:#3c4043; border:1px solid <?php echo $border_color; ?>; box-shadow:0 2px 10px rgba(0,0,0,.06); text-decoration:none; }
        .qrm-google-btn:hover { box-shadow:0 8px 20px rgba(0,0,0,.12); }
        .qrm-google-skip { background:none; border:none; color: inherit; opacity:.55; font-size:13px; margin-top:16px; cursor:pointer; text-decoration:underline; padding:6px; }
        .qrm-google-skip:hover { opacity:.9; }

        /* Yorumlar Listesi */
        .qrm-reviews-grid { display: flex; flex-direction: column; gap: 20px; }
        .qrm-review-item { background: <?php echo $card_bg; ?>; padding: 22px 22px 20px; border-radius: 12px; border: 1px solid <?php echo $border_color; ?>; position: relative; transition: transform .2s ease, box-shadow .2s ease; }
        .qrm-review-item:hover { transform: translateY(-3px); box-shadow: 0 10px 24px rgba(0,0,0,.06); }
        .qrm-review-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px; gap: 10px; }
        .qrm-review-who { display:flex; align-items:center; gap:10px; }
        .qrm-avatar { width:36px; height:36px; min-width:36px; border-radius:50%; color:#fff; font-weight:700; font-size:14px; display:flex; align-items:center; justify-content:center; }
        .qrm-reviewer-name { font-weight: 700; font-size: 15px; display: block;}
        .qrm-review-date { font-size: 12px; opacity: 0.6; white-space: nowrap; }
        .qrm-review-stars { color: #b45309; font-size: 15px; margin-top: 2px; display:block;}
        .qrm-review-text { font-size: 15px; line-height: 1.6; margin: 12px 0 0 0; opacity: 0.9; }

        .qrm-review-media { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
        .qrm-review-media-item { border: none; padding: 0; background: none; cursor: pointer; border-radius: 8px; overflow: hidden; line-height: 0; }
        .qrm-review-media-item img { display: block; width: 72px; height: 72px; object-fit: cover; border-radius: 8px; border: 1px solid <?php echo $border_color; ?>; transition: transform .2s ease; }
        .qrm-review-media-item:hover img { transform: scale(1.04); }

        .qrm-media-lightbox { position: fixed; inset: 0; z-index: 99999; background: rgba(15,23,42,.88); display: flex; align-items: center; justify-content: center; padding: 24px; }
        .qrm-media-lightbox[hidden] { display: none !important; }
        .qrm-media-lightbox-img { max-width: min(96vw, 1200px); max-height: 90vh; border-radius: 10px; box-shadow: 0 20px 60px rgba(0,0,0,.45); }
        .qrm-media-lightbox-close { position: absolute; top: 16px; right: 20px; border: none; background: transparent; color: #fff; font-size: 36px; line-height: 1; cursor: pointer; padding: 4px 10px; }
        button.qrm-media-lightbox-close:hover, button.qrm-media-lightbox-close:focus { background: rgba(255,255,255,.12); color: #fff; }

        .qrm-media-upload input[type="file"] { width: 100%; font-size: 14px; }
        .qrm-media-hint { margin: 6px 0 0; font-size: 12px; opacity: .75; }
        .qrm-media-previews { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 12px; }
        .qrm-media-preview { position: relative; width: 72px; height: 72px; }
        .qrm-media-preview img { width: 72px; height: 72px; object-fit: cover; border-radius: 8px; border: 1px solid <?php echo $border_color; ?>; display: block; }
        .qrm-media-preview-remove { position: absolute; top: -6px; right: -6px; width: 22px; height: 22px; border-radius: 50%; border: none; background: #ef4444; color: #fff; font-size: 14px; line-height: 1; cursor: pointer; padding: 0; }

        .qrm-load-more-wrap { text-align: center; margin-top: 30px; }
        .qrm-load-more-btn { background: transparent; border: 2px solid <?php echo $settings['btn_color']; ?>; color: <?php echo $settings['btn_color']; ?>; padding: 12px 30px; border-radius: 30px; font-weight: 600; cursor: pointer; transition: all 0.3s; }
        .qrm-load-more-btn:hover { background: <?php echo $settings['btn_color']; ?>; color: <?php echo $settings['btn_text_color']; ?>; }

        .qrm-empty-state { text-align:center; padding: 30px 10px; opacity:.6; font-size:14px; }
        .qrm-empty-filtered a { color: inherit; font-weight: 600; }

        .qrm-reviews-toolbar { margin: 0 0 20px; padding: 16px 18px; background: <?php echo ($settings['theme_style'] == 'dark') ? '#374151' : '#f8fafc'; ?>; border: 1px solid <?php echo $border_color; ?>; border-radius: 12px; }
        .qrm-reviews-toolbar-row { display: flex; flex-wrap: wrap; gap: 14px 18px; align-items: flex-end; }
        .qrm-reviews-field { display: flex; flex-direction: column; gap: 6px; min-width: 140px; flex: 1 1 140px; }
        .qrm-reviews-field-label { font-size: 12px; font-weight: 700; opacity: .75; text-transform: uppercase; letter-spacing: .04em; }
        .qrm-reviews-select { width: 100%; padding: 10px 12px; border: 1px solid <?php echo $border_color; ?>; border-radius: 8px; background: <?php echo ($settings['theme_style'] == 'dark') ? '#1f2937' : '#fff'; ?>; color: inherit; font-size: 14px; }
        .qrm-reviews-photos-field { flex-direction: row; align-items: center; gap: 8px; min-width: auto; font-size: 14px; font-weight: 500; }
        .qrm-reviews-photos-field input { width: auto; margin: 0; accent-color: <?php echo $settings['btn_color']; ?>; }
        .qrm-reviews-pages { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; margin-top: 24px; }
        .qrm-reviews-page-btn { min-width: 38px; height: 38px; padding: 0 10px; border: 1px solid <?php echo $border_color; ?>; border-radius: 999px; background: transparent; color: inherit; font-weight: 600; cursor: pointer; transition: all .2s ease; }
        .qrm-reviews-page-btn:hover, .qrm-reviews-page-btn.is-active { background: <?php echo $settings['btn_color']; ?>; color: <?php echo $settings['btn_text_color']; ?>; border-color: <?php echo $settings['btn_color']; ?>; }

        /* --- Aşamalı Form (Wizard) --- */
        <?php echo qrm_pro_steps_css([
            'btn_color'      => $settings['btn_color'],
            'btn_text_color' => $settings['btn_text_color'],
            'border_color'   => $border_color,
            'theme_style'    => $settings['theme_style'],
        ]); ?>
        .qrm-step-error { background:#fee2e2; color:#991b1b; border:1px solid #fecaca; padding:11px 14px; border-radius:8px; font-size:13px; margin-bottom:16px; text-align:center; }

        /* TR telefon input otomatik renklendirme çizgisi (taban stil paylaşılan blokta) */
        .qrm-input-group.qrm-ac input.qrm-tel-input { border-left:4px solid var(--qrm-ac, <?php echo $border_color; ?>); }

        @media(max-width:768px){
            .qrm-form-box { padding: 24px; }
            .qrm-form-box h3 { font-size: 20px; margin-bottom: 26px; }
        }

        @media(max-width:480px){
            .qrm-form-box, .qrm-stats-panel { padding: 20px; border-radius: 14px; }
            .qrm-form-box h3 { margin-bottom: 22px; }
            .qrm-global-score .big-num { font-size: 38px; }
            .qrm-input-group.half { flex: 1 1 100%; }
        }
    </style>
    <?php
    return ob_get_clean();
}

/** Tek bir yorum formu alanını render eder. */
function qrm_pro_render_review_field($f, $settings, &$ac_index) {
    $req_attr   = $f->is_required ? 'required' : '';
    $class_half = qrm_pro_field_column_width($f, 'review') === 'half' ? 'half' : '';
    $ac_attr    = qrm_pro_auto_color_style($settings, $ac_index);
    $ac_class   = $ac_attr ? ' qrm-ac' : '';

    ob_start();
    ?>
    <div class="qrm-input-group <?php echo $class_half . $ac_class; ?>"<?php echo $ac_attr; ?> data-field-key="<?php echo esc_attr($f->field_key); ?>">
        <?php if ($f->field_type != 'checkbox'): ?>
            <label><?php echo esc_html(qrm_ceviri_form_alan($f->id, $f->field_label)); ?> <?php echo $f->is_required ? '<span style="color:red">*</span>' : ''; ?></label>
        <?php endif; ?>

        <?php if ($f->field_type == 'textarea'): ?>
            <textarea name="<?php echo esc_attr($f->field_key); ?>" rows="4" <?php echo $req_attr; ?>></textarea>
        <?php elseif ($f->field_type == 'checkbox'): ?>
            <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-weight:normal;">
                <input type="checkbox" name="<?php echo esc_attr($f->field_key); ?>" value="1" <?php echo $req_attr; ?> style="width:auto;">
                <?php echo esc_html(qrm_ceviri_form_alan($f->id, $f->field_label)); ?>
            </label>
        <?php elseif ($f->field_key == 'customer_phone'): ?>
            <input type="tel" inputmode="numeric" autocomplete="tel" class="qrm-tel-input"
                   name="customer_phone" placeholder="<?php echo esc_attr(qrm_ceviri_review(__('0 (5__) ___ __ __', 'qrms'))); ?>" maxlength="17" <?php echo $req_attr; ?>>
        <?php elseif ($f->field_key == 'table_no'): ?>
            <input type="tel" inputmode="numeric" pattern="[0-9]*" name="table_no"
                   oninput="this.value=this.value.replace(/[^0-9]/g,'')" <?php echo $req_attr; ?>>
        <?php else: ?>
            <input type="text" name="<?php echo esc_attr($f->field_key); ?>" <?php echo $req_attr; ?>>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

// Form kutusunu üretir: puanlama kriterleri + müşteri bilgi alanları + gönder butonu.
// $form_source: 'review' (normal yorum formu) veya 'contact' (İletişim shortcode'u).
// $auto_open_reward (v4.1.0): JS kapalı klasik POST akışında ödül popup'ı sayfa açılır açılmaz gösterilir.
//   v4.2.2'den beri bool yerine ['review_id' => int, 'claim' => string] dizisi de olabilir:
//   o akışta istemciye dönen bir AJAX yanıtı olmadığı için, kod talebini yetkilendiren
//   tek kullanımlık anahtar popup'a sunucudan gömülmek zorundadır.
function qrm_pro_render_review_form($settings, $active_fields, $message, $show_google_cta, $cta_avg, $form_source = 'review', $auto_open_reward = false) {
    $ac_index = 0;
    $form_title = ($form_source === 'contact')
        ? qrm_ceviri_option('qrm_settings.contact_form_title', $settings['contact_form_title'])
        : qrm_ceviri_option('qrm_settings.form_title', $settings['form_title']);
    // Masa QR'dan biliniyorsa müşteriye tekrar sorulmaz.
    if (qrm_pro_oturum_masa_etiketi() !== '') {
        $active_fields = array_values(array_filter((array) $active_fields, static function ($f) {
            return $f->field_key !== 'table_no';
        }));
    }
    // İletişim formu yorum formuyla aynı alanları kullanır; varsayılan etiket
    // orada "Yorumunuz" kalırsa müşteri yanlış forma geldiğini sanıyor.
    if ($form_source === 'contact') {
        $active_fields = array_map(static function ($f) {
            if ($f->field_type === 'textarea' && trim((string) $f->field_label) === 'Yorumunuz') {
                $f = clone $f;
                $f->field_label = 'Mesajınız';
            }
            return $f;
        }, (array) $active_fields);
    }
    $captcha_var = qrm_pro_captcha_gerekli($form_source);
    $cap = $captcha_var ? qrm_pro_make_captcha() : null;
    $ts  = qrm_pro_make_ts_token();
    $media_on = ($form_source === 'review') && qrm_pro_media_is_enabled($settings);
    $media_limits = $media_on ? qrm_pro_media_limits($settings) : null;

    $step_data    = qrm_pro_build_steps($settings, $active_fields, [
        'media_on'    => $media_on,
        'form_source' => $form_source,
    ]);
    $steps        = $step_data['steps'];
    if ($form_source === 'contact') {
        foreach ($steps as $i => $adim) {
            if (isset($adim['label']) && $adim['label'] === qrm_ceviri_review('Yorumunuz')) {
                $steps[$i]['label'] = qrm_ceviri_review('Mesajınız');
            }
        }
    }
    $use_stepper  = $step_data['use_stepper'];
    $steps_json   = wp_json_encode(qrm_pro_steps_js_config($steps), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    ob_start();
    ?>
    <div class="qrm-form-box qrm-fade-in" id="qrm-form-box">
        <div id="qrm-form-box-inner">
        <?php if ($show_google_cta): ?>
            <?php echo qrm_pro_render_google_cta($settings, $cta_avg); ?>
        <?php else: ?>
            <?php echo $message; ?>
            <h3><?php echo esc_html($form_title); ?></h3>
            <form method="POST" action="#qrm-form-box" id="qrm-review-form"<?php echo $media_on ? ' enctype="multipart/form-data"' : ''; ?><?php echo $use_stepper ? ' data-qrm-steps="' . esc_attr($steps_json) . '"' : ''; ?>>
                <?php wp_nonce_field('qrm_submit_review', 'qrm_review_nonce'); ?>
                <input type="hidden" name="qrm_form_source" value="<?php echo esc_attr($form_source); ?>">
                <input type="hidden" name="qrm_ts" value="<?php echo esc_attr($ts); ?>">
                <div class="qrm-honeypot" aria-hidden="true">
                    <?php // Tuzak name/id=qrm_website. Etiket aria-hidden; çevirmek yemi değiştirir, ziyaretçiye faydası yok. ?>
                    <label for="qrm_website">Web sitesi</label>
                    <input type="text" id="qrm_website" name="qrm_website" tabindex="-1" autocomplete="off">
                </div>

                <?php if ($use_stepper): ?>
                    <?php echo qrm_pro_steps_head($steps, 1); ?>
                <?php endif; ?>

                <div class="qrm-step-panels">
                <?php if ($use_stepper): ?>
                    <?php foreach ($steps as $idx => $step):
                        $num = $step['step'];
                        $hidden = ($num > 1) ? ' hidden' : '';
                        $lid = 'qrm-step-panel-' . esc_attr($step['id']);
                    ?>
                    <div class="qrm-step" data-step="<?php echo (int) $num; ?>" data-step-type="<?php echo esc_attr($step['type']); ?>" id="<?php echo $lid; ?>" aria-labelledby="qrm-step-lbl-<?php echo esc_attr($step['id']); ?>"<?php echo $hidden; ?>>
                        <?php
                        $step_fields = [];
                        if ($step['type'] === 'comment') {
                            $step_fields = $step_data['comment_fields'];
                        } elseif ($step['type'] === 'info') {
                            $step_fields = $step_data['info_fields'];
                        } elseif (!empty($step['field_objects'])) {
                            $step_fields = $step['field_objects'];
                        }

                        if ($step['type'] === 'rating' || !empty($step['has_rating'])) {
                            echo qrm_pro_render_rating_criteria($settings, $ac_index);
                        }
                        if ($step['type'] === 'google_reward' || !empty($step['has_google_reward'])) {
                            echo qrm_reward_render_step_panel($settings);
                        }
                        if ($step['type'] === 'summary') : ?>
                            <div class="qrm-step-summary" id="qrm-step-summary-body" aria-live="polite"></div>
                        <?php elseif (!empty($step_fields)) : ?>
                            <div class="qrm-input-row">
                                <?php foreach ($step_fields as $f) {
                                    echo qrm_pro_render_review_field($f, $settings, $ac_index);
                                } ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($step['has_media']) || ($step['type'] === 'comment' && $media_on)) {
                            echo qrm_pro_render_review_media_upload($media_limits);
                        } ?>

                        <?php if (!empty($step['consent'])) {
                            echo qrm_pro_render_consent_checkbox($settings);
                        } ?>
                        <?php if ($captcha_var && !empty($step['captcha'])): ?>
                            <div class="qrm-captcha">
                                <label for="qrm_captcha"><?php echo esc_html(qrm_ceviri_review(__('Güvenlik sorusu:', 'qrms'))); ?> <?php echo (int)$cap['a'] . ' + ' . (int)$cap['b']; ?> = ?</label>
                                <input type="text" id="qrm_captcha" name="qrm_captcha" inputmode="numeric" autocomplete="off"
                                       oninput="this.value=this.value.replace(/[^0-9]/g,'')" required>
                                <input type="hidden" name="qrm_captcha_hash" value="<?php echo esc_attr($cap['hash']); ?>">
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                    <?php echo qrm_pro_steps_shared_nav(); ?>
                <?php else: ?>
                    <?php
                    $has_rating = false;
                    for ($i = 1; $i <= 5; $i++) {
                        if ($form_source === 'review' && $settings['crit_'.$i.'_active']) {
                            $has_rating = true;
                            break;
                        }
                    }
                    if ($has_rating) {
                        echo qrm_pro_render_rating_criteria($settings, $ac_index);
                    } ?>
                    <div class="qrm-input-row">
                    <?php foreach ($active_fields as $f) {
                        echo qrm_pro_render_review_field($f, $settings, $ac_index);
                    } ?>
                    </div>

                    <?php if ($media_on) {
                        echo qrm_pro_render_review_media_upload($media_limits);
                    } ?>

                    <?php echo qrm_pro_render_consent_checkbox($settings); ?>

                    <?php if ($captcha_var): ?>
                    <div class="qrm-captcha">
                        <label for="qrm_captcha"><?php echo esc_html(qrm_ceviri_review(__('Güvenlik sorusu:', 'qrms'))); ?> <?php echo (int)$cap['a'] . ' + ' . (int)$cap['b']; ?> = ?</label>
                        <input type="text" id="qrm_captcha" name="qrm_captcha" inputmode="numeric" autocomplete="off"
                               oninput="this.value=this.value.replace(/[^0-9]/g,'')" required>
                        <input type="hidden" name="qrm_captcha_hash" value="<?php echo esc_attr($cap['hash']); ?>">
                    </div>
                    <?php endif; ?>

                    <button type="submit" name="qrm_review_submit" class="qrm-btn"><span class="qrm-btn-label"><?php echo esc_html(qrm_ceviri_review(__('Gönder', 'qrms'))); ?></span></button>
                <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>
        </div>
    </div>
    <?php
    // v4.2.0: Ödül modülü açıksa popup wp_footer'da basılmak üzere sıraya alınır.
    // (Doğrudan buraya basmak, the_content'in birden fazla kez çalıştığı sitelerde
    // popup'ın kaybolmasına yol açıyordu — bkz. qrm_reward_queue_popup açıklaması.)
    if (qrm_reward_is_active($settings)) {
        echo qrm_reward_queue_popup($settings, $auto_open_reward);
    }
    return ob_get_clean();
}/**
 * Zemin üzerinde okunur metin rengi (WCAG AA, 4.5:1).
 *
 * İstenen renk yeterli kontrast veriyorsa aynen döner; vermiyorsa siyah ya da
 * beyazdan daha okunur olanı seçilir (ör. açık yeşil düğmede beyaz yazı).
 *
 * @param string $bg Zemin rengi (#rgb / #rrggbb).
 * @param string $fg İstenen yazı rengi.
 * @return string
 */
function qrm_pro_okunur_metin_rengi($bg, $fg) {
    $lum = function ($hex) {
        $hex = ltrim(trim((string) $hex), '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            return null;
        }
        $c = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        foreach ($c as $k => $v) {
            $v = $v / 255;
            $c[$k] = $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
        }
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    $lb = $lum($bg);
    $lf = $lum($fg);
    if ($lb === null || $lf === null) {
        return $fg;
    }
    $oran = function ($a, $b) { return (max($a, $b) + 0.05) / (min($a, $b) + 0.05); };
    if ($oran($lb, $lf) >= 4.5) {
        return $fg;
    }
    return $oran($lb, 0.0) >= $oran($lb, 1.0) ? '#0b0b0b' : '#ffffff';
}


