<?php
if (!defined('ABSPATH')) exit;

// FORM DÜZENLEYİCİ: GERÇEK CANLI ÖNİZLEME
//
// Düzenleyicideki kaydedilmemiş taslak (alan JSON'u + form ayarları) sunucuya
// gönderilir; form, sitedeki kısa kodun kullandığı render fonksiyonlarıyla
// (qrm_pro_render_review_form / qrm_cf_render_form, aynı stil bloğu, aynı
// frontend-form.css, aynı adım betiği) çizilir ve bir iframe belgesi olarak
// döner. Hiçbir şey kaydedilmez: taslak yalnızca bu isteğin bellekteki
// kopyasına uygulanır.

add_action('wp_ajax_qrm_cf_builder_preview', 'qrm_cf_builder_preview_ajax');

/**
 * POST'taki adım etiketlerini (qrm_cf_settings[step_labels]) okur.
 *
 * @return array<int,string>
 */
function qrm_cf_preview_posted_step_labels() {
    $out = [];
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- çağıran check_ajax_referer yapar.
    $raw = isset($_POST['qrm_cf_settings']['step_labels']) ? wp_unslash($_POST['qrm_cf_settings']['step_labels']) : [];
    if (!is_array($raw)) {
        return $out;
    }
    foreach ($raw as $n => $label) {
        $n = (int) $n;
        if ($n < 1 || !is_scalar($label)) {
            continue;
        }
        $out[qrm_pro_sanitize_step_no($n)] = sanitize_text_field((string) $label);
    }
    return $out;
}

/**
 * Ana Yorum / İletişim formunun taslak hâlini çizer.
 *
 * @param string $system review|contact
 * @param array  $state  Düzenleyici alan JSON'u.
 * @return string
 */
function qrm_cf_preview_render_system($system, array $state) {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- çağıran check_ajax_referer yapar.
    $settings = qrm_pro_get_settings();
    $title    = isset($_POST['qrm_cf_title']) ? sanitize_text_field(wp_unslash($_POST['qrm_cf_title'])) : '';
    $rows_db  = qrm_pro_get_review_form_fields();

    if ($system === 'review') {
        $parsed = qrm_pro_builder_state_to_review_save($state);
        $layout = $parsed['layout'];
        $layout['step_labels']   = qrm_cf_preview_posted_step_labels();
        $layout['summary_label'] = isset($_POST['qrm_cf_summary_label'])
            ? sanitize_text_field(wp_unslash($_POST['qrm_cf_summary_label']))
            : qrm_pro_get_review_form_layout($settings)['summary_label'];
        $settings['qrm_review_form_layout'] = qrm_pro_compact_review_layout($layout);
        if (isset($_POST['qrm_cf_summary_present'])) {
            $settings['qrm_steps_summary_enabled'] = !empty($_POST['qrm_cf_summary_enabled']) ? 1 : 0;
        }
        if ($title !== '') {
            $settings['form_title'] = $title;
        }

        // Alanlar: veritabanındaki satırlar, düzenleyicideki sıra/etiket/zorunluluk/aktiflikle.
        $by_id = [];
        foreach ((array) $rows_db as $row) {
            $by_id[(int) $row->id] = $row;
        }
        $active = [];
        foreach ($parsed['rows'] as $id => $data) {
            if (!isset($by_id[$id])) {
                continue;
            }
            $row = clone $by_id[$id];
            $row->field_label  = sanitize_text_field((string) $data['label']);
            $row->is_required  = (int) $data['required'];
            $row->is_active    = (int) $data['active'];
            $row->column_width = qrm_pro_sanitize_column_width($data['column_width']);
            if ($row->field_key === 'comment') {
                $row->is_required = 1;
                $row->is_active   = 1;
            }
            if ($row->is_active) {
                $active[] = $row;
            }
        }
    } else {
        if ($title !== '') {
            $settings['contact_form_title'] = $title;
        }
        $active = array_values(array_filter((array) $rows_db, static function ($r) {
            return !empty($r->is_active);
        }));
    }
    // phpcs:enable

    $html = qrm_pro_render_style_block($settings)
        . '<div class="qrm-wrap-full">'
        . qrm_pro_render_review_form($settings, $active, '', false, 0, $system, false)
        . '</div>';

    unset($GLOBALS['qrm_pro_form_scripts']['qrm-pro-contact-form']);
    qrm_pro_render_form_script($settings, 0, false);
    if (!empty($GLOBALS['qrm_pro_form_scripts']['qrm-pro-contact-form'])) {
        $html .= qrm_pro_print_form_script_tag($GLOBALS['qrm_pro_form_scripts']['qrm-pro-contact-form'], 'qrm-pro-preview-form');
    }
    return $html;
}

/**
 * Özel formun taslak hâlini çizer.
 *
 * @param array $state Düzenleyici alan JSON'u.
 * @return string
 */
function qrm_cf_preview_render_custom(array $state) {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- çağıran check_ajax_referer yapar.
    $form_id = isset($_POST['qrm_cf_form_id']) ? (int) $_POST['qrm_cf_form_id'] : 0;
    $raw_s   = isset($_POST['qrm_cf_settings']) ? wp_unslash($_POST['qrm_cf_settings']) : [];
    $s       = qrm_cf_sanitize_form_settings(is_array($raw_s) ? $raw_s : []);

    $form = (object) [
        'id'          => $form_id,
        'form_key'    => isset($_POST['qrm_cf_form_key']) ? sanitize_key(wp_unslash($_POST['qrm_cf_form_key'])) : '',
        'title'       => isset($_POST['qrm_cf_title']) ? sanitize_text_field(wp_unslash($_POST['qrm_cf_title'])) : '',
        'description' => isset($_POST['qrm_cf_description']) ? sanitize_textarea_field(wp_unslash($_POST['qrm_cf_description'])) : '',
        'status'      => 'active',
        'settings'    => '',
    ];
    // phpcs:enable

    $fields = [];
    $used   = [];
    foreach ($state as $i => $f) {
        if (!is_array($f)) {
            continue;
        }
        $type = isset($f['type']) ? sanitize_key($f['type']) : '';
        if (!qrm_cf_is_valid_field_type($type)) {
            continue;
        }
        $label = isset($f['label']) ? sanitize_text_field($f['label']) : '';
        $opts  = qrm_cf_type_has_options($type) ? qrm_cf_parse_options(isset($f['options']) ? $f['options'] : []) : [];
        $step  = qrm_pro_sanitize_step_no(isset($f['step_no']) ? $f['step_no'] : 1);
        $used[] = $step;
        $fields[] = (object) [
            'id'           => 0,
            'form_id'      => $form_id,
            'field_key'    => isset($f['key']) && sanitize_key($f['key']) !== '' ? sanitize_key($f['key']) : 'alan_' . (int) $i,
            'label'        => trim($label) !== '' ? $label : qrm_cf_type_label($type),
            'field_type'   => $type,
            'options'      => $opts ? wp_json_encode($opts) : '',
            'is_required'  => !empty($f['required']) ? 1 : 0,
            'sort_order'   => (int) $i,
            'column_width' => qrm_pro_sanitize_column_width(isset($f['column_width']) ? $f['column_width'] : 'full'),
            'step_no'      => $step,
        ];
    }

    // Kayıttaki gibi boş adımlar atılır.
    $c = qrm_pro_compact_steps($used, qrm_cf_preview_posted_step_labels());
    foreach ($fields as $f) {
        $f->step_no = $c['map'][$f->step_no];
    }
    $s['step_labels'] = $c['labels'];

    return qrm_cf_form_style_block($form->id, $s)
        . qrm_cf_render_form($form, $fields, $s)
        . qrm_cf_render_form_script($form, $s);
}

/**
 * Önizleme HTML'ini tam bir iframe belgesine sarar.
 *
 * @param string $body
 * @return string
 */
function qrm_cf_preview_document($body) {
    $css     = QRMS_PLUGIN_URL . 'modules/yorum-feedback/assets/css/frontend-form.css';
    $css_ver = class_exists('QRMS_Helpers') ? QRMS_Helpers::asset_version('modules/yorum-feedback/assets/css/frontend-form.css') : '';
    $font    = QRMS_PLUGIN_URL . 'assets/fonts/';

    $base = '@font-face{font-family:"Manrope";font-style:normal;font-weight:200 800;font-display:swap;src:url("' . esc_url($font . 'manrope-var-latin-ext.woff2') . '") format("woff2");unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+1E00-1E9F,U+20A0-20AB,U+20AD-20C4;}'
        . '@font-face{font-family:"Manrope";font-style:normal;font-weight:200 800;font-display:swap;src:url("' . esc_url($font . 'manrope-var-latin.woff2') . '") format("woff2");unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2212;}'
        . 'html,body{margin:0;background:#f6f7f7;}body{font-family:"Manrope",system-ui,-apple-system,"Segoe UI",sans-serif;font-size:16px;line-height:1.6;color:#1e293b;padding:16px;}'
        . '.qrm-reward-popup,.qrm-reward-overlay{display:none!important;}';

    // Önizlemede gönderim ve bağlantılar çalışmaz.
    $guard = '(function(){document.addEventListener("submit",function(e){e.preventDefault();e.stopImmediatePropagation();},true);'
        . 'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a[href]");if(a){e.preventDefault();}},true);})();';

    return '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<link rel="stylesheet" href="' . esc_url(add_query_arg('ver', $css_ver, $css)) . '">'
        . '<style>' . $base . '</style>'
        . '</head><body class="qrm-onizleme">'
        . '<script>' . $guard . '</script>'
        . $body
        . '</body></html>';
}

/**
 * wp_ajax_qrm_cf_builder_preview: taslağı çizer, iframe belgesi döner.
 *
 * @return void
 */
function qrm_cf_builder_preview_ajax() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Yetkiniz yok.'], 403);
    }
    check_ajax_referer('qrm_cf_builder_preview', 'nonce');

    $system = isset($_POST['system']) ? sanitize_key(wp_unslash($_POST['system'])) : '';
    if ($system !== '' && !qrm_pro_is_system_form($system)) {
        $system = '';
    }
    $raw   = isset($_POST['qrm_cf_fields_json']) ? wp_unslash($_POST['qrm_cf_fields_json']) : '';
    $state = $raw !== '' ? json_decode($raw, true) : [];
    if (!is_array($state)) {
        $state = [];
    }

    $GLOBALS['qrm_pro_onizleme'] = true;
    $body = '';
    try {
        $body = ($system !== '')
            ? qrm_cf_preview_render_system($system, $state)
            : qrm_cf_preview_render_custom($state);
    } catch (\Throwable $e) {
        if (function_exists('qrm_pro_debug_log')) {
            qrm_pro_debug_log('builder preview: ' . $e->getMessage());
        }
        wp_send_json_error(['message' => 'Önizleme çizilemedi.']);
    }

    wp_send_json_success(['html' => qrm_cf_preview_document($body)]);
}
