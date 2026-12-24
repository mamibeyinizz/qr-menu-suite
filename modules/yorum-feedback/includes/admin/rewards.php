<?php
if (!defined('ABSPATH')) exit;

// GOOGLE & ÖDÜL SİSTEMİ ADMİN SAYFASI
//
// v4.2.0: Google yönlendirme ayarları da bu sayfaya taşındı ve tüm ayar sekmeleri
// TEK BİR FORM + TEK KAYDET işlemiyle gönderiliyor. Böylece "bir sayfada kaydetmek
// diğer sayfanın ayarını eziyor" hata sınıfı yapısal olarak imkânsız hâle geliyor.

function qrm_reward_admin_page() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- görünüm seçimi.
    $view_kasa = isset($_GET['view']) && sanitize_key(wp_unslash($_GET['view'])) === 'kasa';

    if ($view_kasa) {
        // GÜVENLİK (BULGU-001): eskiden edit_posts (Contributor/Author dahil
        // her rolde var) kontrol ediliyordu; bu görünüm AJAX uçlarıyla aynı
        // nonce'u (qrm_reward_cashier) kullandığı için kapısı da aynı özel
        // capability ile korunur (bkz. includes/rewards/capabilities.php).
        if (!current_user_can(QRM_REWARD_CAP) && !current_user_can('manage_options')) {
            wp_die(esc_html__('Bu sayfayı görüntüleme yetkiniz yok.', 'qrms'));
        }
        qrm_reward_admin_cashier_view();
        return;
    }

    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Bu sayfayı görüntüleme yetkiniz yok.', 'qrms'));
    }

    $view = (isset($_GET['tab']) && sanitize_key($_GET['tab']) === 'codes') ? 'codes' : 'settings';
    $notices = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['qrm_reward_save_all'])) {
        check_admin_referer('qrm_reward_save_all');
        $notices = qrm_reward_admin_save_all();
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['qrm_reward_code_action']) || isset($_POST['qrm_reward_manual_create']))) {
        check_admin_referer('qrm_reward_codes');
        qrm_reward_admin_handle_code_actions();
    }

    $settings = qrm_pro_get_settings();
    $sub = isset($_GET['sub']) ? sanitize_key($_GET['sub']) : 'kurulum';
    if (!in_array($sub, ['kurulum', 'popup', 'sablonlar'], true)) $sub = 'kurulum';
    ?>
    <div class="wrap qrm-pro-wrap">
        <h1<?php echo QRMS_Admin_Shell::duplicate_page_title_a11y_attr(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>Google &amp; Ödül Sistemi</h1>

        <?php foreach ($notices as $n): ?>
            <div class="notice notice-<?php echo esc_attr($n['type']); ?> is-dismissible"><p><?php echo wp_kses_post($n['text']); ?></p></div>
        <?php endforeach; ?>

        <h2 class="nav-tab-wrapper">
            <a href="<?php echo esc_url(qrm_pro_admin_url('qrms-yf-odul')); ?>" class="nav-tab <?php echo $view === 'settings' ? 'nav-tab-active' : ''; ?>">Ayarlar</a>
            <a href="<?php echo esc_url(qrm_pro_admin_url('qrms-yf-odul', ['tab' => 'codes'])); ?>" class="nav-tab <?php echo $view === 'codes' ? 'nav-tab-active' : ''; ?>">Ödül Kodları</a>
            <a href="<?php echo esc_url(qrm_pro_admin_url('qrms-yf-odul', ['view' => 'kasa'])); ?>" class="nav-tab" target="_blank" rel="noopener">Kasa Doğrulama ↗</a>
        </h2>

        <?php
        if ($view === 'codes') {
            qrm_reward_admin_codes_tab($settings);
        } else {
            qrm_reward_admin_setup_banner($settings);
            qrm_reward_admin_settings_view($settings, $sub);
        }
        ?>
    </div>
    <?php
}

// --- TEK KAYDET: tüm ayar sekmeleri + şablonlar aynı POST'ta ---

function qrm_reward_admin_save_all() {
    $settings = qrm_pro_get_settings();
    $notices = [];

    // 1) Google yönlendirme ayarları
    if (array_key_exists('google_review_url', $_POST)) {
        $normalized = qrm_reward_normalize_google_url(wp_unslash($_POST['google_review_url']));
        $settings['google_review_url'] = $normalized['url'];

        if ($normalized['status'] === 'placeid') {
            $notices[] = ['type' => 'info', 'text' => 'Girdiğiniz Place ID tam değerlendirme linkine çevrildi: <code>' . esc_html($normalized['url']) . '</code>'];
        } elseif ($normalized['status'] === 'maps') {
            $notices[] = ['type' => 'warning', 'text' => 'Bu bir Google Haritalar bağlantısına benziyor. Çalışabilir, ancak değerlendirme penceresini doğrudan açmayabilir. En güvenlisi Place ID Finder ile bulduğunuz Place ID\'yi yapıştırmaktır.'];
        } elseif ($normalized['status'] === 'unknown') {
            $notices[] = ['type' => 'warning', 'text' => 'Bu geçerli bir Google değerlendirme linkine benzemiyor, kontrol eder misiniz? Kaydedildi, ancak müşterileriniz yanlış bir sayfaya yönlendirilebilir.'];
        }
    }
    $settings['google_review_enabled'] = isset($_POST['google_review_enabled']) ? 1 : 0;

    if (array_key_exists('google_review_threshold', $_POST)) {
        $threshold = floatval(str_replace(',', '.', $_POST['google_review_threshold']));
        $settings['google_review_threshold'] = min(5, max(1, $threshold));
    }

    foreach (['google_review_headline', 'google_review_btn_text', 'google_review_skip_text'] as $key) {
        if (array_key_exists($key, $_POST)) $settings[$key] = sanitize_text_field(wp_unslash($_POST[$key]));
    }
    if (array_key_exists('google_review_subtext', $_POST)) {
        $settings['google_review_subtext'] = sanitize_textarea_field(wp_unslash($_POST['google_review_subtext']));
    }

    // 2) Ödül modülü + popup ayarları
    $settings['qrm_reward_enabled'] = isset($_POST['qrm_reward_enabled']) ? 1 : 0;
    $settings['qrm_reward_google_required'] = isset($_POST['qrm_reward_google_required']) ? 1 : 0;

    $text_fields = [
        'qrm_reward_popup_title', 'qrm_reward_popup_button_text', 'qrm_reward_popup_claim_text',
        'qrm_reward_popup_waiting_text', 'qrm_reward_popup_skip_text', 'qrm_reward_popup_email_step_title',
        'qrm_reward_popup_email_placeholder', 'qrm_reward_popup_email_button_text',
        'qrm_reward_popup_success_text', 'qrm_reward_popup_copy_text', 'qrm_reward_popup_copied_text',
        'qrm_reward_email_subject',
    ];
    foreach ($text_fields as $key) {
        if (array_key_exists($key, $_POST)) $settings[$key] = sanitize_text_field(wp_unslash($_POST[$key]));
    }

    $textarea_fields = [
        'qrm_reward_popup_text', 'qrm_reward_popup_email_step_text',
        'qrm_reward_popup_already_used_text', 'qrm_reward_popup_error_text', 'qrm_reward_email_intro',
    ];
    foreach ($textarea_fields as $key) {
        if (array_key_exists($key, $_POST)) $settings[$key] = sanitize_textarea_field(wp_unslash($_POST[$key]));
    }

    if (array_key_exists('qrm_reward_popup_theme', $_POST)) {
        $theme = sanitize_text_field($_POST['qrm_reward_popup_theme']);
        $settings['qrm_reward_popup_theme'] = in_array($theme, ['light', 'dark', 'custom'], true) ? $theme : 'light';
    }
    foreach (['qrm_reward_popup_bg_color', 'qrm_reward_popup_text_color', 'qrm_reward_popup_btn_color', 'qrm_reward_popup_btn_text_color'] as $key) {
        if (array_key_exists($key, $_POST)) {
            $settings[$key] = sanitize_hex_color($_POST[$key]) ?: $settings[$key];
        }
    }
    if (array_key_exists('qrm_reward_popup_border_radius', $_POST)) {
        $settings['qrm_reward_popup_border_radius'] = max(0, min(40, intval($_POST['qrm_reward_popup_border_radius'])));
    }
    if (array_key_exists('qrm_reward_wait_seconds', $_POST)) {
        $settings['qrm_reward_wait_seconds'] = max(5, min(120, intval($_POST['qrm_reward_wait_seconds'])));
    }
    if (array_key_exists('qrm_reward_auto_trigger_seconds', $_POST)) {
        $settings['qrm_reward_auto_trigger_seconds'] = max(15, min(30, intval($_POST['qrm_reward_auto_trigger_seconds'])));
    }
    if (array_key_exists('qrm_reward_valid_days', $_POST)) {
        $settings['qrm_reward_valid_days'] = max(0, min(3650, intval($_POST['qrm_reward_valid_days'])));
    }
    $settings['qrm_reward_require_return'] = isset($_POST['qrm_reward_require_return']) ? 1 : 0;
    if (array_key_exists('qrm_reward_min_away_seconds', $_POST)) {
        $settings['qrm_reward_min_away_seconds'] = max(5, min(120, intval($_POST['qrm_reward_min_away_seconds'])));
    }
    if (array_key_exists('qrm_reward_confirm_text', $_POST)) {
        $settings['qrm_reward_confirm_text'] = sanitize_textarea_field(wp_unslash($_POST['qrm_reward_confirm_text']));
    }
    if (array_key_exists('qrm_reward_events_retention_days', $_POST)) {
        $settings['qrm_reward_events_retention_days'] = max(30, min(730, intval($_POST['qrm_reward_events_retention_days'])));
    }

    update_option('qrm_settings', $settings);

    // 3) İndirim şablonları (aynı POST içinde)
    if (isset($_POST['tpl']) && is_array($_POST['tpl'])) {
        qrm_reward_admin_save_templates_post();
    }

    array_unshift($notices, ['type' => 'success', 'text' => 'Tüm ayarlar kaydedildi.']);
    return $notices;
}

function qrm_reward_admin_save_templates_post() {
    $rows = isset($_POST['tpl']) && is_array($_POST['tpl']) ? wp_unslash($_POST['tpl']) : [];
    $default_id = isset($_POST['tpl_default']) ? sanitize_key($_POST['tpl_default']) : '';

    $prepared = [];
    foreach ($rows as $row) {
        if (!empty($row['delete'])) continue;
        if (!isset($row['name']) || trim($row['name']) === '') continue;
        $id = !empty($row['id']) ? sanitize_key($row['id']) : qrm_reward_new_template_id();
        $prepared[] = [
            'id'         => $id,
            'name'       => $row['name'],
            'percent'    => isset($row['percent']) ? $row['percent'] : 0,
            'active'     => !empty($row['active']) ? 1 : 0,
            'is_default' => ($default_id !== '' && $default_id === $id) ? 1 : 0,
        ];
    }

    // Hiçbiri varsayılan işaretlenmemişse ilk aktif şablon varsayılan olur.
    $has_default = false;
    foreach ($prepared as $p) { if ($p['is_default']) { $has_default = true; break; } }
    if (!$has_default) {
        foreach ($prepared as $i => $p) {
            if ($p['active']) { $prepared[$i]['is_default'] = 1; break; }
        }
    }

    qrm_reward_save_templates($prepared);
}

// --- KURULUM SİHİRBAZI (checklist) ---

/**
 * Hızlı kurulum checklist bağlantısı: doğru alt sekme + hedef alan çapası.
 *
 * @param array $step qrm_reward_setup_status() adımı (sub + field gerekli).
 * @return string
 */
function qrm_reward_admin_setup_goto_href($step) {
    $field  = isset($step['field']) ? (string) $step['field'] : '';
    $anchor = (strpos($field, '#') === 0) ? substr($field, 1) : 'qrm-rw-field-' . $field;
    return qrm_pro_admin_url('qrms-yf-odul', ['sub' => $step['sub']]) . '#' . $anchor;
}

function qrm_reward_admin_setup_banner($settings) {
    $status = qrm_reward_setup_status($settings);
    $funnel = function_exists('qrm_reward_get_funnel_stats') ? qrm_reward_get_funnel_stats(30) : [];
    ?>
    <?php if ($status['all_ok']): ?>
    <details class="qrm-card qrm-rw-setup-win" style="margin-top:16px; border-left:4px solid #10b981;">
        <summary style="cursor:pointer; font-weight:600; font-size:15px; display:block; line-height:1.5;">🚀 Kurulum <em style="font-style:normal; color:#166534;">✅ tamamlandı</em><br><small style="font-weight:400; opacity:.7; font-size:13px;">Görmek veya değiştirmek için açın</small></summary>
    <?php endif; ?>
    <div<?php echo $status['all_ok'] ? ' style="margin-top:14px;"' : ' class="qrm-card" style="margin-top:16px; border-left:4px solid #f59e0b;"'; ?>>
        <?php if (!$status['all_ok']): ?><h3 style="margin-top:0;">🚀 Hızlı Kurulum</h3><?php endif; ?>

        <?php if ($status['all_ok']): ?>
            <div style="background:#dcfce7; border:1px solid #86efac; color:#166534; padding:16px 18px; border-radius:8px; font-size:15px; font-weight:600; margin-bottom:14px;">
                ✅ Popup çalışıyor — eşiği geçen müşterilere ödül popup'ı gösteriliyor.
            </div>
        <?php else: $first = $status['missing'][0]; ?>
            <div style="background:#fef3c7; border:1px solid #fcd34d; color:#92400e; padding:16px 18px; border-radius:8px; font-size:15px; margin-bottom:14px;">
                <strong>Popup henüz çalışmıyor.</strong> Eksik adım: <?php echo esc_html($first['label']); ?> — <?php echo esc_html($first['hint']); ?>
                <a href="<?php echo esc_url(qrm_reward_admin_setup_goto_href($first)); ?>" class="button button-primary qrm-rw-goto" data-sub="<?php echo esc_attr($first['sub']); ?>" data-field="<?php echo esc_attr($first['field']); ?>" style="margin-left:10px;">Bu ayara git</a>
            </div>
        <?php endif; ?>

        <ul style="margin:0; font-size:14px; line-height:2;">
            <?php foreach ($status['steps'] as $step): ?>
                <li style="list-style:none;">
                    <span style="font-size:16px;"><?php echo $step['ok'] ? '✅' : '❌'; ?></span>
                    <span style="<?php echo $step['ok'] ? '' : 'font-weight:600;'; ?>"><?php echo esc_html($step['label']); ?></span>
                    <?php if (!$step['ok']): ?>
                        <span style="opacity:.75;">— <?php echo esc_html($step['hint']); ?></span>
                        <a href="<?php echo esc_url(qrm_reward_admin_setup_goto_href($step)); ?>" class="qrm-rw-goto" data-sub="<?php echo esc_attr($step['sub']); ?>" data-field="<?php echo esc_attr($step['field']); ?>">düzelt</a>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <p style="margin-bottom:0;">
            <button type="button" class="button" id="qrm-rw-selftest">🔍 Test Et</button>
            <button type="button" class="button" id="qrm-rw-preview-btn">👁 Popup'ı Önizle</button>
            <span id="qrm-rw-selftest-result" style="margin-left:10px; font-size:13px;"></span>
        </p>
        <p class="description" style="margin-bottom:0;">"Test Et", 5 yıldızlık bir gönderimi <strong>kayıt oluşturmadan</strong> simüle eder ve popup'ın açılıp açılmayacağını söyler.</p>
    </div>
    <?php if ($status['all_ok']): ?>
    </details>
    <?php endif; ?>

    <?php if (!empty($funnel)): ?>
    <div class="qrm-card" style="margin-top:16px;">
        <h3 style="margin-top:0;">📊 Dönüşüm Hunisi <span style="font-weight:400; font-size:13px; opacity:.7;">(son 30 gün, benzersiz oturum)</span></h3>
        <table class="widefat striped" style="max-width:720px;">
            <thead>
                <tr>
                    <th>Adım</th>
                    <th style="width:100px; text-align:right;">Sayı</th>
                    <th style="width:120px; text-align:right;">Gösterime göre</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($funnel as $step): ?>
                <tr>
                    <td><?php echo esc_html($step['label']); ?></td>
                    <td style="text-align:right;"><strong><?php echo number_format_i18n($step['count']); ?></strong></td>
                    <td style="text-align:right;">
                        <?php
                        if ($step['pct'] === null) {
                            echo '—';
                        } else {
                            echo '%' . esc_html(rtrim(rtrim(number_format_i18n($step['pct'], 1), '0'), ',.') ?: '0');
                        }
                        ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="description" style="margin-bottom:0;">Her satır, popup'ı gören müşterilerin yüzde kaçının o adıma ulaştığını gösterir.</p>
    </div>
    <?php endif; ?>
    <?php
}

// --- AYARLAR GÖRÜNÜMÜ: tek form, JS sekmeleri ---

function qrm_reward_admin_settings_view($settings, $sub = 'kurulum') {
    $varsayilan = qrm_pro_default_settings();
    $kurulum_tamam = function_exists('qrm_reward_setup_status') ? !empty(qrm_reward_setup_status($settings)['all_ok']) : false;
    $templates = qrm_reward_get_templates();
    $default_template = qrm_reward_get_default_template();
    ?>
    <h2 class="nav-tab-wrapper" style="margin-top:18px;">
        <a href="#" class="nav-tab qrm-rw-subtab" data-sub="kurulum">1. Kurulum</a>
        <a href="#" class="nav-tab qrm-rw-subtab" data-sub="popup">2. Popup Görünümü</a>
        <a href="#" class="nav-tab qrm-rw-subtab" data-sub="sablonlar">3. İndirim Şablonları</a>
    </h2>

    <?php
    if (function_exists('rma_ceviri_option_alan_dil_sayisi')) {
        echo rma_ceviri_bayat_uyari_html(rma_ceviri_bayat_uyari_ekran_metni(rma_ceviri_option_alan_dil_sayisi(array(
            'qrm_settings.google_review_headline',
            'qrm_settings.google_review_subtext',
            'qrm_settings.google_review_btn_text',
            'qrm_settings.google_review_skip_text',
            'qrm_settings.qrm_reward_popup_title',
            'qrm_settings.qrm_reward_popup_text',
            'qrm_settings.qrm_reward_popup_button_text',
            'qrm_settings.qrm_reward_popup_claim_text',
            'qrm_settings.qrm_reward_popup_waiting_text',
            'qrm_settings.qrm_reward_popup_skip_text',
            'qrm_settings.qrm_reward_popup_email_step_title',
            'qrm_settings.qrm_reward_popup_email_step_text',
            'qrm_settings.qrm_reward_popup_email_placeholder',
            'qrm_settings.qrm_reward_popup_email_button_text',
            'qrm_settings.qrm_reward_popup_success_text',
            'qrm_settings.qrm_reward_popup_already_used_text',
            'qrm_settings.qrm_reward_popup_error_text',
            'qrm_settings.qrm_reward_popup_copy_text',
            'qrm_settings.qrm_reward_popup_copied_text',
            'qrm_settings.qrm_reward_email_subject',
            'qrm_settings.qrm_reward_email_intro',
        ))));
    }
    ?>
    <form method="POST" id="qrm-reward-settings-form">
        <?php wp_nonce_field('qrm_reward_save_all'); ?>
        <input type="hidden" name="qrm_reward_save_all" value="1">

        <!-- ================= SEKME 1: KURULUM ================= -->
        <div class="qrm-rw-pane" data-pane="kurulum">
            <div style="display:flex; gap:20px; flex-wrap:wrap; align-items:flex-start;">
                <div style="flex:1 1 560px; min-width:min(420px,100%);">
                    <?php if ($kurulum_tamam): ?>
                    <details class="qrm-rw-setup-win" style="margin-bottom:20px;">
                        <summary style="cursor:pointer; font-weight:600; font-size:15px; padding:6px 0; display:block; line-height:1.5;">⚙ Kurulum ayarları <em style="font-style:normal; color:#166534;">✅ tamamlandı</em><br><small style="font-weight:400; opacity:.7; font-size:13px;">Google linki, açma/kapama ve metinler — düzenlemek için açın</small></summary>
                    <?php endif; ?>
                    <div class="qrm-card">
                        <h3>1️⃣ Google Değerlendirme Linki <span style="color:#b91c1c;">(zorunlu)</span></h3>
                        <p class="description">İşletmenizin Google değerlendirme sayfası. Aşağıdakilerden <strong>herhangi birini</strong> yapıştırabilirsiniz, biz doğru biçime çeviririz:</p>
                        <ul style="font-size:13px; line-height:1.8; margin-left:18px; list-style:disc;">
                            <li>Place ID (örn. <code>ChIJN1t_tDeuEmsRUsoyG83frY4</code>) — <a href="https://developers.google.com/maps/documentation/places/web-service/place-id" target="_blank" rel="noopener">Place ID Finder</a></li>
                            <li>Hazır değerlendirme linki (<code>search.google.com/local/writereview?placeid=...</code>)</li>
                            <li>Google Haritalar / <code>g.page</code> bağlantısı</li>
                        </ul>
                        <table class="form-table">
                            <tr>
                                <th><label>İşletme Linki veya Place ID</label></th>
                                <td>
                                    <input type="text" name="google_review_url" id="qrm-rw-field-google_review_url" class="large-text" style="font-family:monospace;"
                                           placeholder="ChIJ... veya https://search.google.com/local/writereview?placeid=..."
                                           value="<?php echo esc_attr($settings['google_review_url']); ?>">
                                    <?php if (!empty($settings['google_review_url'])): ?>
                                        <p class="description">Kayıtlı link: <a href="<?php echo esc_url($settings['google_review_url']); ?>" target="_blank" rel="noopener">test etmek için tıklayın ↗</a></p>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </table>
                    </div>

                    <div class="qrm-card">
                        <h3>2️⃣ Açma / Kapama</h3>
                        <table class="form-table">
                            <tr>
                                <th><label>Google Yönlendirme</label></th>
                                <td><label><input type="checkbox" name="google_review_enabled" id="qrm-rw-field-google_review_enabled" value="1" <?php checked($settings['google_review_enabled'], 1); ?>> Google yönlendirmesini etkinleştir</label>
                                    <p class="description">Kapalıyken ne satır içi CTA ne de ödül popup'ı gösterilir.</p></td>
                            </tr>
                            <tr>
                                <th><label>Ödül Popup Modülü</label></th>
                                <td><label><input type="checkbox" name="qrm_reward_enabled" id="qrm-rw-field-qrm_reward_enabled" value="1" <?php checked($settings['qrm_reward_enabled'], 1); ?>> Ödül sistemini etkinleştir (indirim kodu popup'ı)</label>
                                    <br><label style="display:inline-block; margin-top:10px;"><input type="checkbox" name="qrm_reward_google_required" value="1" <?php checked(qrm_reward_google_sart($settings), true); ?>> Kodu yalnız Google'a giden müşteriye ver</label>
                                    <p class="description"><strong>Önerilen: kapalı.</strong> Google, indirim karşılığı bırakılan yorumları yasaklar; tespit ettiğinde siler ve işletme profilini kısıtlayabilir. Kapalıyken kod, puanı ne olursa olsun formu dolduran herkese verilir; Google bağlantısı kodun altında isteğe bağlı görünür.</p>
                                    <p class="description">Açıkken eşiği geçen müşteriye popup gösterilir; kapalıyken eski satır içi Google CTA'sı çalışır.</p></td>
                            </tr>
                            <tr>
                                <th><label>Kod Geçerlilik Süresi</label></th>
                                <td>
                                    <input type="number" name="qrm_reward_valid_days" min="0" max="3650" value="<?php echo esc_attr((int) ($settings['qrm_reward_valid_days'] ?? 30)); ?>" class="small-text"> gün
                                    <p class="description">Yeni üretilen kodların son kullanma tarihi. <strong>0</strong> = süresiz. Mevcut kodlar etkilenmez.</p>
                                </td>
                            </tr>
                            <tr>
                                <th><label>Yönlendirme Eşiği</label></th>
                                <td>
                                    <select name="google_review_threshold">
                                        <?php foreach ([3, 3.5, 4, 4.5, 5] as $opt): ?>
                                            <option value="<?php echo $opt; ?>" <?php selected((float)$settings['google_review_threshold'], (float)$opt); ?>><?php echo number_format($opt, 1); ?> ve üzeri</option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description">Bu puanın altındaki değerlendirmeler Google'a yönlendirilmez, yalnızca size ulaşır.</p>
                                </td>
                            </tr>
                        </table>
                    </div>

                    <div class="qrm-card">
                        <h3>Satır İçi CTA Metinleri <span style="font-weight:400; font-size:13px; opacity:.7;">(ödül popup'ı kapalıyken kullanılır)</span></h3>
                        <table class="form-table">
                            <tr><th><label>Ekran Başlığı</label></th>
                                <td><input type="text" name="google_review_headline" class="regular-text" value="<?php echo esc_attr($settings['google_review_headline']); ?>"></td></tr>
                            <tr><th><label>Ekran Açıklaması</label></th>
                                <td><textarea name="google_review_subtext" class="large-text" rows="2"><?php echo esc_textarea($settings['google_review_subtext']); ?></textarea></td></tr>
                            <tr><th><label>Buton Metni</label></th>
                                <td><input type="text" name="google_review_btn_text" class="regular-text" value="<?php echo esc_attr($settings['google_review_btn_text']); ?>"></td></tr>
                            <tr><th><label>Geç Butonu Metni</label></th>
                                <td><input type="text" name="google_review_skip_text" class="regular-text" value="<?php echo esc_attr($settings['google_review_skip_text']); ?>"></td></tr>
                        </table>
                    </div>
                    <?php if ($kurulum_tamam): ?>
                    </details>
                    <?php endif; ?>
                </div>
                <?php qrm_reward_admin_preview_box($default_template); ?>
            </div>
        </div>

        <!-- ================= SEKME 2: POPUP ================= -->
        <div class="qrm-rw-pane" data-pane="popup" style="display:none;">
            <div style="display:flex; gap:20px; flex-wrap:wrap; align-items:flex-start;">
                <div style="flex:1 1 560px; min-width:min(420px,100%);">
                    <div class="qrm-card">
                        <h3>⏱ Süreler ve Davranış</h3>
                        <table class="form-table">
                            <tr>
                                <th><label>Bekleme Süresi</label></th>
                                <td><input type="number" name="qrm_reward_wait_seconds" min="5" max="120" value="<?php echo esc_attr($settings['qrm_reward_wait_seconds']); ?>" class="small-text"> saniye
                                    <p class="description">Müşteri "Google'da Değerlendir"e bastıktan sonra buton bu süre boyunca dolum göstergesiyle kilitli kalır (önerilen: 30). Visibility API desteklenmiyorsa yedek yol olarak kullanılır.</p></td>
                            </tr>
                            <tr>
                                <th><label>Otomatik Geçiş</label></th>
                                <td><input type="number" name="qrm_reward_auto_trigger_seconds" min="15" max="30" value="<?php echo esc_attr($settings['qrm_reward_auto_trigger_seconds']); ?>" class="small-text"> saniye
                                    <p class="description">Müşteri hiçbir şey yapmazsa popup bu süre sonunda kendiliğinden e-posta adımına geçer (15-30 sn).</p></td>
                            </tr>
                            <tr>
                                <th><label>Dönüş Zorunluluğu</label></th>
                                <td><label><input type="checkbox" name="qrm_reward_require_return" value="1" <?php checked(!empty($settings['qrm_reward_require_return']), true); ?>> Google'a gidip dönmeyi ölç (davranış tabanlı)</label>
                                    <p class="description">Kapalıyken eski süre tabanlı davranış birebir korunur.</p></td>
                            </tr>
                            <tr>
                                <th><label>Min. Ayrılma Süresi</label></th>
                                <td><input type="number" name="qrm_reward_min_away_seconds" min="5" max="120" value="<?php echo esc_attr(isset($settings['qrm_reward_min_away_seconds']) ? $settings['qrm_reward_min_away_seconds'] : 20); ?>" class="small-text"> saniye
                                    <p class="description">Kullanıcının Google sekmesinde geçirdiği minimum süre (5-120 sn). Üç koşul sağlanmazsa onay adımı gösterilir.</p></td>
                            </tr>
                            <tr>
                                <th><label>Onay Metni</label></th>
                                <td><textarea name="qrm_reward_confirm_text" class="large-text" rows="2"><?php echo esc_textarea(isset($settings['qrm_reward_confirm_text']) ? $settings['qrm_reward_confirm_text'] : 'Google\'da değerlendirmeyi tamamladınız mı?'); ?></textarea></td>
                            </tr>
                            <tr>
                                <th><label>Olay Saklama</label></th>
                                <td><input type="number" name="qrm_reward_events_retention_days" min="30" max="730" value="<?php echo esc_attr(isset($settings['qrm_reward_events_retention_days']) ? $settings['qrm_reward_events_retention_days'] : 180); ?>" class="small-text"> gün
                                    <p class="description">Dönüşüm olayları bu süreden eski olanlar günlük cron ile silinir.</p></td>
                            </tr>
                        </table>
                    </div>

                    <div class="qrm-card">
                        <h3>📝 Popup Metinleri</h3>
                        <table class="form-table">
                            <tr><th><label>Başlık</label></th>
                                <td><input type="text" class="regular-text" name="qrm_reward_popup_title" value="<?php echo esc_attr($settings['qrm_reward_popup_title']); ?>"></td></tr>
                            <tr><th><label>Açıklama</label></th>
                                <td><textarea class="large-text" name="qrm_reward_popup_text" rows="2"><?php echo esc_textarea($settings['qrm_reward_popup_text']); ?></textarea></td></tr>
                            <tr><th><label>Buton Metni</label></th>
                                <td><input type="text" class="regular-text" name="qrm_reward_popup_button_text" value="<?php echo esc_attr($settings['qrm_reward_popup_button_text']); ?>"></td></tr>
                            <tr><th><label>Bekleme Metni</label></th>
                                <td><input type="text" class="regular-text" name="qrm_reward_popup_waiting_text" value="<?php echo esc_attr($settings['qrm_reward_popup_waiting_text']); ?>">
                                    <p class="description">Geri sayım sırasında butonda görünür, sonuna kalan saniye eklenir.</p></td></tr>
                            <tr><th><label>Kod Alma Buton Metni</label></th>
                                <td><input type="text" class="regular-text" name="qrm_reward_popup_claim_text" value="<?php echo esc_attr($settings['qrm_reward_popup_claim_text']); ?>"></td></tr>
                            <tr><th><label>Vazgeç Linki</label></th>
                                <td><input type="text" class="regular-text" name="qrm_reward_popup_skip_text" value="<?php echo esc_attr($settings['qrm_reward_popup_skip_text']); ?>"></td></tr>
                        </table>

                        <h4 style="margin-bottom:0;">E-posta Adımı</h4>
                        <table class="form-table">
                            <tr><th><label>Başlık</label></th>
                                <td><input type="text" class="regular-text" name="qrm_reward_popup_email_step_title" value="<?php echo esc_attr($settings['qrm_reward_popup_email_step_title']); ?>"></td></tr>
                            <tr><th><label>Açıklama</label></th>
                                <td><textarea class="large-text" name="qrm_reward_popup_email_step_text" rows="2"><?php echo esc_textarea($settings['qrm_reward_popup_email_step_text']); ?></textarea></td></tr>
                            <tr><th><label>Input Placeholder</label></th>
                                <td><input type="text" class="regular-text" name="qrm_reward_popup_email_placeholder" value="<?php echo esc_attr($settings['qrm_reward_popup_email_placeholder']); ?>"></td></tr>
                            <tr><th><label>Gönder Buton Metni</label></th>
                                <td><input type="text" class="regular-text" name="qrm_reward_popup_email_button_text" value="<?php echo esc_attr($settings['qrm_reward_popup_email_button_text']); ?>"></td></tr>
                        </table>

                        <h4 style="margin-bottom:0;">Sonuç Ekranları</h4>
                        <table class="form-table">
                            <tr><th><label>Kod Gösterim Mesajı</label></th>
                                <td><input type="text" class="regular-text" name="qrm_reward_popup_success_text" value="<?php echo esc_attr($settings['qrm_reward_popup_success_text']); ?>"></td></tr>
                            <tr><th><label>"Zaten Kod Alınmış" Mesajı</label></th>
                                <td><textarea class="large-text" name="qrm_reward_popup_already_used_text" rows="2"><?php echo esc_textarea($settings['qrm_reward_popup_already_used_text']); ?></textarea></td></tr>
                            <tr><th><label>Hata Mesajı</label></th>
                                <td><textarea class="large-text" name="qrm_reward_popup_error_text" rows="2"><?php echo esc_textarea($settings['qrm_reward_popup_error_text']); ?></textarea></td></tr>
                            <tr><th><label>Kopyala / Kopyalandı</label></th>
                                <td>
                                    <input type="text" class="regular-text" style="width:150px;" name="qrm_reward_popup_copy_text" value="<?php echo esc_attr($settings['qrm_reward_popup_copy_text']); ?>">
                                    <input type="text" class="regular-text" style="width:150px;" name="qrm_reward_popup_copied_text" value="<?php echo esc_attr($settings['qrm_reward_popup_copied_text']); ?>">
                                </td></tr>
                        </table>
                    </div>

                    <div class="qrm-card">
                        <h3>🎨 Görünüm</h3>
                        <table class="form-table">
                            <tr>
                                <th><label>Tema</label></th>
                                <td>
                                    <select name="qrm_reward_popup_theme" id="qrm-rw-theme">
                                        <option value="light" <?php selected($settings['qrm_reward_popup_theme'], 'light'); ?>>Aydınlık</option>
                                        <option value="dark" <?php selected($settings['qrm_reward_popup_theme'], 'dark'); ?>>Karanlık</option>
                                        <option value="custom" <?php selected($settings['qrm_reward_popup_theme'], 'custom'); ?>>Özel (aşağıdaki renkler)</option>
                                    </select>
                                </td>
                            </tr>
                            <tr><th><label>Arkaplan Rengi</label></th>
                                <td><input type="text" class="qrm-color-picker" name="qrm_reward_popup_bg_color" value="<?php echo esc_attr($settings['qrm_reward_popup_bg_color']); ?>"></td></tr>
                            <tr><th><label>Yazı Rengi</label></th>
                                <td><input type="text" class="qrm-color-picker" name="qrm_reward_popup_text_color" value="<?php echo esc_attr($settings['qrm_reward_popup_text_color']); ?>"></td></tr>
                            <tr><th><label>Buton Rengi</label></th>
                                <td><input type="text" class="qrm-color-picker" name="qrm_reward_popup_btn_color" value="<?php echo esc_attr($settings['qrm_reward_popup_btn_color']); ?>"></td></tr>
                            <tr><th><label>Buton Yazı Rengi</label></th>
                                <td><input type="text" class="qrm-color-picker" name="qrm_reward_popup_btn_text_color" value="<?php echo esc_attr($settings['qrm_reward_popup_btn_text_color']); ?>"></td></tr>
                            <tr><th><label>Köşe Yuvarlaklığı</label></th>
                                <td><input type="number" class="small-text" name="qrm_reward_popup_border_radius" min="0" max="40" value="<?php echo esc_attr($settings['qrm_reward_popup_border_radius']); ?>"> px</td></tr>
                        </table>
                    </div>

                    <div class="qrm-card">
                        <h3>✉️ E-posta</h3>
                        <table class="form-table">
                            <tr><th><label>Konu</label></th>
                                <td><input type="text" class="regular-text" name="qrm_reward_email_subject" value="<?php echo esc_attr($settings['qrm_reward_email_subject']); ?>"></td></tr>
                            <tr><th><label>Giriş Metni</label></th>
                                <td><textarea class="large-text" name="qrm_reward_email_intro" rows="3"><?php echo esc_textarea($settings['qrm_reward_email_intro']); ?></textarea>
                                    <p class="description">Kod ve indirim etiketi bu metnin altına otomatik eklenir.</p></td></tr>
                        </table>
                    </div>
                </div>
                <?php qrm_reward_admin_preview_box($default_template); ?>
            </div>
        </div>

        <!-- ================= SEKME 3: ŞABLONLAR ================= -->
        <div class="qrm-rw-pane" data-pane="sablonlar" style="display:none;">
            <div class="qrm-card" id="qrm-rw-templates">
                <h3>İndirim Şablonları</h3>
                <p class="description">"Otomatik" işaretli şablon, popup üzerinden e-posta girerek kod alan müşteriler için kullanılır. Manuel kod üretirken şablonu Ödül Kodları sekmesinde tek tek seçebilirsiniz.</p>
                <table class="wp-list-table widefat striped">
                    <thead>
                        <tr>
                            <th style="width:35%;">Şablon Adı</th>
                            <th style="width:15%;">İndirim (%)</th>
                            <th style="width:12%;">Aktif</th>
                            <th style="width:20%;">Otomatik kodlar için varsayılan</th>
                            <th style="width:10%;">Sil</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $i = 0; foreach ($templates as $t): ?>
                        <tr>
                            <td>
                                <input type="hidden" name="tpl[<?php echo $i; ?>][id]" value="<?php echo esc_attr($t['id']); ?>">
                                <input type="text" class="regular-text" name="tpl[<?php echo $i; ?>][name]" value="<?php echo esc_attr($t['name']); ?>">
                            </td>
                            <td><input type="number" step="0.5" min="0" max="100" class="small-text" name="tpl[<?php echo $i; ?>][percent]" value="<?php echo esc_attr($t['percent']); ?>"></td>
                            <td><label><input type="checkbox" name="tpl[<?php echo $i; ?>][active]" value="1" <?php checked($t['active'], 1); ?>> Aktif</label></td>
                            <td><label><input type="radio" name="tpl_default" value="<?php echo esc_attr($t['id']); ?>" <?php checked($t['is_default'], 1); ?>> Varsayılan</label></td>
                            <td><label style="color:#b91c1c;"><input type="checkbox" name="tpl[<?php echo $i; ?>][delete]" value="1"> Sil</label></td>
                        </tr>
                    <?php $i++; endforeach; ?>
                        <tr style="background:#f0fdf4;">
                            <td>
                                <input type="hidden" name="tpl[<?php echo $i; ?>][id]" value="">
                                <input type="text" class="regular-text" name="tpl[<?php echo $i; ?>][name]" placeholder="Yeni şablon adı (örn. VIP %20)">
                            </td>
                            <td><input type="number" step="0.5" min="0" max="100" class="small-text" name="tpl[<?php echo $i; ?>][percent]" value=""></td>
                            <td><label><input type="checkbox" name="tpl[<?php echo $i; ?>][active]" value="1" checked> Aktif</label></td>
                            <td><span class="description">Kaydettikten sonra seçilebilir</span></td>
                            <td>—</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <p class="submit" style="position:sticky; bottom:0; background:#f0f0f1; padding:12px 0; margin:0; border-top:1px solid #dcdcde;">
            <input type="submit" class="button button-primary button-large" value="💾 Tüm Ayarları Kaydet">
            <span class="description" style="margin-left:10px;">Üç sekmenin tamamı tek seferde kaydedilir — bir sekmedeki değişiklik diğerini asla etkilemez.</span>
        </p>
    </form>

    <!-- Popup önizleme katmanı -->
    <div id="qrm-rw-preview-overlay" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,.55); z-index:100000; align-items:center; justify-content:center;">
        <div id="qrm-rw-preview-overlay-inner" style="max-width:400px; width:92%;"></div>
    </div>

    <script>
    jQuery(document).ready(function($){
        var form = $('#qrm-reward-settings-form');
        var startSub = <?php echo wp_json_encode($sub); ?>;
        // Sayfa slug'ı JS içine gömülmez; adres PHP tarafından üretilir.
        var subUrlBase = <?php echo wp_json_encode(qrm_pro_admin_url('qrms-yf-odul', ['sub' => ''])); ?>;

        // --- Sekmeler: sayfa yenilenmez, POST tek seferde tüm alanları gönderir ---
        function showSub(name) {
            $('.qrm-rw-pane').hide();
            $('.qrm-rw-pane[data-pane="' + name + '"]').show();
            $('.qrm-rw-subtab').removeClass('nav-tab-active');
            $('.qrm-rw-subtab[data-sub="' + name + '"]').addClass('nav-tab-active');
            if (history.replaceState) {
                history.replaceState(null, '', subUrlBase + encodeURIComponent(name));
            }
            paint();
        }
        function resolveSetupField(field) {
            if (!field) return $();
            if (field.charAt(0) === '#' || field.charAt(0) === '.') {
                return $(field).first();
            }
            var $el = form.find('[name="' + field + '"]').first();
            if (!$el.length) {
                $el = $('#qrm-rw-field-' + field);
            }
            return $el;
        }

        function highlightSetupField($input) {
            if (!$input || !$input.length) return;

            var $highlight = $input;
            if ($input.is(':checkbox, :radio')) {
                $highlight = $input.closest('tr');
                if (!$highlight.length) $highlight = $input.closest('label');
            } else if ($input.is('div, section, table')) {
                $highlight = $input;
            }

            var adminBar = parseInt($('#wpadminbar').outerHeight(), 10) || 0;
            var top = $highlight.offset().top - adminBar - 20;
            $('html, body').animate({ scrollTop: Math.max(0, top) }, 200);

            $highlight.addClass('qrm-highlight');
            window.setTimeout(function() { $highlight.removeClass('qrm-highlight'); }, 2000);

            if ($input.is(':checkbox, :radio, input, textarea, select, button')) {
                $input.trigger('focus');
            }
        }

        function gotoSetupField(sub, field) {
            showSub(sub);
            window.setTimeout(function() {
                highlightSetupField(resolveSetupField(field));
            }, 50);
        }

        $('.qrm-rw-subtab').on('click', function(e){
            e.preventDefault();
            showSub($(this).data('sub'));
        });
        $(document).on('click', '.qrm-rw-goto', function(e){
            e.preventDefault();
            gotoSetupField($(this).data('sub'), $(this).data('field'));
        });
        showSub(startSub);

        if (window.location.hash) {
            var $hashTarget = $(window.location.hash);
            if ($hashTarget.length) {
                var paneFromHash = $hashTarget.closest('.qrm-rw-pane').data('pane');
                if (paneFromHash) showSub(paneFromHash);
                window.setTimeout(function() { highlightSetupField($hashTarget); }, 150);
            }
        }

        // --- Canlı önizleme ---
        function val(name) { return form.find('[name="' + name + '"]').val() || ''; }
        // PHP'deki qrm_pro_okunur_metin_rengi() ile aynı kural: 4.5:1 altındaysa siyah/beyazdan okunanı seç.
        function parlaklik(hex) {
            var h = String(hex).replace('#', ''); if (h.length === 3) h = h[0]+h[0]+h[1]+h[1]+h[2]+h[2];
            var t = [0, 2, 4].map(function(i){ var v = parseInt(h.substr(i, 2), 16) / 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); });
            return .2126 * t[0] + .7152 * t[1] + .0722 * t[2];
        }
        function oran(a, b) { var x = parlaklik(a), y = parlaklik(b); return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); }
        function okunur(zemin, metin) {
            if (oran(zemin, metin) >= 4.5) return metin;
            return oran(zemin, '#ffffff') >= oran(zemin, '#000000') ? '#ffffff' : '#000000';
        }
        function googleSart() { return form.find('[name="qrm_reward_google_required"]').is(':checked'); }
        function metin(ad) {
            var v = val(ad), notr = <?php echo wp_json_encode([
            'qrm_reward_popup_title' => [$varsayilan['qrm_reward_popup_title'], 'Teşekkür ederiz!'],
            'qrm_reward_popup_text'  => [$varsayilan['qrm_reward_popup_text'], 'Görüşünüz bizim için değerli. Bir sonraki siparişinizde kullanacağınız indirim kodunuz hazır.'],
        ]); ?>;
            return (!googleSart() && notr[ad] && v === notr[ad][0]) ? notr[ad][1] : v;
        }
        function paint() {
            var theme = $('#qrm-rw-theme').val() || 'light';
            var bg = val('qrm_reward_popup_bg_color'), fg = val('qrm_reward_popup_text_color'),
                btnBg = val('qrm_reward_popup_btn_color'), btnFg = val('qrm_reward_popup_btn_text_color');
            if (theme === 'light') { bg = '#ffffff'; fg = '#1e293b'; btnBg = '#10b981'; btnFg = '#ffffff'; }
            if (theme === 'dark')  { bg = '#111827'; fg = '#f9fafb'; btnBg = '#10b981'; btnFg = '#ffffff'; }
            btnFg = okunur(btnBg, btnFg);
            var radius = parseInt(val('qrm_reward_popup_border_radius'), 10);
            if (isNaN(radius)) radius = 18;

            $('.qrm-rw-preview-modal').css({ background: bg, color: fg, borderRadius: radius + 'px' });
            $('.qrm-rw-preview-btn').css({ background: btnBg, color: btnFg, borderRadius: Math.max(6, Math.min(18, radius)) + 'px' });
            $('.qrm-rw-preview-title').text(metin('qrm_reward_popup_title'));
            $('.qrm-rw-preview-text').text(metin('qrm_reward_popup_text'));
            $('.qrm-rw-preview-btn').text(val(googleSart() ? 'qrm_reward_popup_button_text' : 'qrm_reward_popup_claim_text'));
            $('.qrm-rw-preview-skip').text(val('qrm_reward_popup_skip_text'));
        }
        form.on('input change keyup', 'input, textarea, select', paint);
        form.find('.qrm-color-picker').each(function(){
            var el = this;
            setTimeout(function(){
                $(el).closest('.wp-picker-container').on('click keyup', function(){ setTimeout(paint, 60); });
            }, 300);
        });
        paint();

        // --- Popup'ı büyük önizle ---
        $('#qrm-rw-preview-btn').on('click', function(){
            var clone = $('.qrm-rw-pane:visible .qrm-rw-preview-modal').first().clone();
            if (!clone.length) clone = $('.qrm-rw-preview-modal').first().clone();
            $('#qrm-rw-preview-overlay-inner').empty().append(clone);
            $('#qrm-rw-preview-overlay').css('display', 'flex');
        });
        $('#qrm-rw-preview-overlay').on('click', function(){ $(this).hide(); });

        // --- Test Et (kayıt oluşturmadan simülasyon) ---
        $('#qrm-rw-selftest').on('click', function(){
            var btn = $(this), out = $('#qrm-rw-selftest-result');
            btn.prop('disabled', true);
            out.css('color', '').text('Kontrol ediliyor...');
            $.post(ajaxurl, {
                action: 'qrm_reward_admin_selftest',
                nonce: <?php echo wp_json_encode(wp_create_nonce('qrm_reward_admin')); ?>
            }, function(res){
                btn.prop('disabled', false);
                if (res && res.show_reward) {
                    out.css('color', '#166534').html('✅ ' + res.message);
                } else {
                    out.css('color', '#b91c1c').html('❌ ' + ((res && res.message) ? res.message : 'Bilinmeyen hata'));
                }
            }, 'json').fail(function(){
                btn.prop('disabled', false);
                out.css('color', '#b91c1c').text('Bağlantı hatası.');
            });
        });
    });
    </script>
    <?php
}

/** Sağ sütundaki canlı önizleme kutusu (her sekmede aynı işaretleme kullanılır). */
function qrm_reward_admin_preview_box($default_template) {
    ?>
    <div style="flex:0 0 340px;">
        <div class="qrm-card" style="position:sticky; top:40px;">
            <h3>👁 Canlı Önizleme</h3>
            <p class="description">Metin ve renkleri değiştirdikçe anında güncellenir.</p>
            <div style="background:#0f172a1a; padding:22px; border-radius:12px;">
                <div class="qrm-rw-preview-modal" style="background:#fff; color:#1e293b; border-radius:18px; padding:24px 20px; text-align:center; box-shadow:0 10px 30px rgba(0,0,0,.15);">
                    <div style="width:46px;height:46px;border-radius:50%;background:rgba(0,0,0,.06);display:flex;align-items:center;justify-content:center;font-size:22px;margin:0 auto 12px;">🎁</div>
                    <div class="qrm-rw-preview-title" style="font-size:17px;font-weight:700;margin-bottom:8px;"></div>
                    <div class="qrm-rw-preview-text" style="font-size:13px;line-height:1.5;opacity:.82;margin-bottom:18px;"></div>
                    <div class="qrm-rw-preview-btn" style="background:#10b981;color:#000;font-size:14px;font-weight:600;padding:13px 16px;border-radius:10px;"></div>
                    <div class="qrm-rw-preview-skip" style="font-size:13px;opacity:.75;margin-top:12px;"></div>
                </div>
            </div>
            <p class="description" style="margin-top:12px; margin-bottom:0;">
                Otomatik kodlarda kullanılacak şablon:
                <strong><?php echo $default_template ? esc_html(qrm_reward_template_label($default_template)) : 'tanımlı değil'; ?></strong>
            </p>
        </div>
    </div>
    <?php
}
