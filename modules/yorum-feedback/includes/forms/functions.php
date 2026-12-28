<?php
if (!defined('ABSPATH')) exit;

// ÖZEL FORM BUILDER MODÜLÜ (v4.2.0): ALAN TİPİ KAYIT DEFTERİ, CRUD, DOĞRULAMA
//
// Tasarım kuralı: yeni bir alan tipi eklemek için üç noktaya dokunmak yeter —
//   1) qrm_cf_field_types()  (kayıt defteri: etiket, ikon, seçenek gerektiriyor mu)
//   2) qrm_cf_render_field() (render switch/case'i, includes/forms/render.php)
//   3) qrm_cf_validate_value() (doğrulama switch/case'i, bu dosya)
// Başka hiçbir yerde alan tipi listesi sabitlenmez.

/**
 * Desteklenen alan tipleri.
 *
 * label      : Admin paletinde görünen isim
 * icon       : Dashicon sınıfı
 * has_options: Seçenek listesi (select/radio/checkbox) gerektirir mi
 * hint       : Palette gösterilen kısa açıklama
 */
function qrm_cf_field_types($include_system = false) {
    $types = [
        'text'     => ['label' => 'Kısa Metin',      'icon' => 'dashicons-editor-textcolor', 'has_options' => false, 'hint' => 'Ad, konu, başlık'],
        'textarea' => ['label' => 'Uzun Metin',      'icon' => 'dashicons-editor-paragraph', 'has_options' => false, 'hint' => 'Açıklama, mesaj'],
        'email'    => ['label' => 'E-posta',         'icon' => 'dashicons-email-alt',        'has_options' => false, 'hint' => 'E-posta adresi'],
        'tel'      => ['label' => 'Telefon',         'icon' => 'dashicons-phone',            'has_options' => false, 'hint' => 'Cep / sabit hat'],
        'number'   => ['label' => 'Sayı',            'icon' => 'dashicons-calculator',       'has_options' => false, 'hint' => 'Kişi sayısı, adet'],
        'select'   => ['label' => 'Açılır Liste',    'icon' => 'dashicons-arrow-down-alt2',  'has_options' => true,  'hint' => 'Tek seçim, açılır'],
        'radio'    => ['label' => 'Tek Seçim',       'icon' => 'dashicons-marker',           'has_options' => true,  'hint' => 'Seçeneklerden biri'],
        'checkbox' => ['label' => 'Çoklu Seçim',     'icon' => 'dashicons-yes',              'has_options' => true,  'hint' => 'Birden fazla seçilebilir'],
        'rating'   => ['label' => 'Yıldız Puanlama', 'icon' => 'dashicons-star-filled',      'has_options' => false, 'hint' => '1-5 yıldız'],
        'date'     => ['label' => 'Tarih',           'icon' => 'dashicons-calendar-alt',     'has_options' => false, 'hint' => 'Gün seçimi'],
        // Widget'lar veri alanı değildir; qrm_settings'teki GLOBAL ayarları
        // (crit_1..5, Google/ödül metinleri) okur, her ikisi de herhangi bir
        // özel formda kullanılabilir — yalnızca KONUM/SIRA burada belirlenir.
        // İsim/aktiflik gibi içerik ayarları ilgili admin sayfasında kalır.
        // google_reward: formda puanlama alanı (rating ya da rating_group)
        // varsa canlı ortalamayla eşik kontrolü yapılır, yoksa panel her
        // zaman nötr (CTA'sız) kalır (bkz. qrm_reward_render_step_panel).
        'rating_group' => [
            'label' => 'Puanlama Kriterleri',
            'icon' => 'dashicons-star-filled',
            'has_options' => false,
            'hint' => 'crit_1..5 — konum/sıra',
            'is_widget' => true,
        ],
        'google_reward' => [
            'label' => 'Google & Ödül Yönlendirme',
            'icon' => 'dashicons-awards',
            'has_options' => false,
            'hint' => 'Bilgi / yönlendirme paneli',
            'is_widget' => true,
        ],
    ];

    if (!$include_system) {
        foreach ($types as $key => $meta) {
            if (!empty($meta['is_system_only'])) {
                unset($types[$key]);
            }
        }
    }

    return $types;
}

function qrm_cf_is_valid_field_type($type) {
    return array_key_exists($type, qrm_cf_field_types());
}

function qrm_cf_type_has_options($type) {
    $types = qrm_cf_field_types();
    return !empty($types[$type]['has_options']);
}

function qrm_cf_type_label($type) {
    $types = qrm_cf_field_types();
    return isset($types[$type]) ? $types[$type]['label'] : $type;
}

// --- FORM AYARLARI (settings sütunundaki JSON) ---

function qrm_cf_default_form_settings() {
    // P1: submit_text / success_message form ayarı (item_type=cf_form).
    //
    // Tema/buton rengi, Ayarlar & Puanlama > Form Görünümü'nde seçilen marka
    // rengiyle başlar: restoran zaten bir marka rengi seçmişse her yeni özel
    // form o rengi tekrar tekrar elle girmek yerine hazır gelir. Bu yalnızca
    // HENÜZ KAYDEDİLMEMİŞ bir formun ön dolgusudur — form bir kez kaydedilince
    // kendi değerini taşır, global ayar sonradan değişse bile etkilenmez.
    $marka = qrm_pro_get_settings();

    return [
        'submit_text'     => 'Gönder',
        'success_message' => 'Formunuz bize ulaştı, teşekkür ederiz.',
        'show_title'      => 1,
        'title_align'     => 'left',   // left | center | right
        // Kapalıyken form, bulunduğu Elementor sütununun/konteynerin genişliğini
        // doldurur (normal kutulu düzen). Açıksa .qrm-form-fullbleed ile
        // konteyneri delip 100vw'a (sayfa kenarına) yayılır — yalnızca gerçekten
        // kenardan kenara istenen basit/tekil formlar için (varsayılan kapalı;
        // çok adımlı, markalı bir form için kenara yayılmak yanlış görünürdü).
        'full_width'      => 0,
        // Bildirim
        'notify_enabled'  => 0,
        'notify_email'    => '',
        // Görünüm (yorum formundaki stil değişkenleriyle aynı mantık)
        'theme_style'     => !empty($marka['theme_style']) ? $marka['theme_style'] : 'light',
        'btn_color'       => !empty($marka['btn_color']) ? $marka['btn_color'] : '#10b981',
        'btn_text_color'  => !empty($marka['btn_text_color']) ? $marka['btn_text_color'] : '#ffffff',
        'border_radius'   => 10,
        'step_labels'     => [],
    ];
}

/** Form satırındaki JSON ayarları varsayılanlarla birleştirip döndürür. */
function qrm_cf_get_form_settings($form) {
    $raw = is_object($form) ? $form->settings : (is_array($form) ? (isset($form['settings']) ? $form['settings'] : '') : $form);
    $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
    if (!is_array($decoded)) $decoded = [];
    return array_merge(qrm_cf_default_form_settings(), $decoded);
}

/** Admin POST'undan gelen ham ayarları temizler. */
function qrm_cf_sanitize_form_settings($raw) {
    $defaults = qrm_cf_default_form_settings();
    $out = $defaults;
    if (!is_array($raw)) return $out;

    if (isset($raw['submit_text']))     $out['submit_text']     = sanitize_text_field($raw['submit_text']);
    if (isset($raw['success_message'])) $out['success_message'] = sanitize_textarea_field($raw['success_message']);
    $out['show_title']     = !empty($raw['show_title']) ? 1 : 0;
    if (isset($raw['title_align']) && in_array($raw['title_align'], ['left', 'center', 'right'], true)) {
        $out['title_align'] = $raw['title_align'];
    }
    $out['full_width']    = !empty($raw['full_width']) ? 1 : 0;
    $out['notify_enabled'] = !empty($raw['notify_enabled']) ? 1 : 0;

    if (isset($raw['notify_email'])) {
        $email = sanitize_email($raw['notify_email']);
        $out['notify_email'] = is_email($email) ? $email : '';
    }
    if ($out['notify_enabled'] && $out['notify_email'] === '') {
        $out['notify_email'] = get_option('admin_email');
    }

    if (isset($raw['theme_style']) && in_array($raw['theme_style'], ['light', 'dark', 'transparent'], true)) {
        $out['theme_style'] = $raw['theme_style'];
    }
    foreach (['btn_color', 'btn_text_color'] as $key) {
        if (isset($raw[$key])) {
            $color = sanitize_hex_color($raw[$key]);
            if ($color) $out[$key] = $color;
        }
    }
    if (isset($raw['border_radius'])) {
        $out['border_radius'] = max(0, min(40, intval($raw['border_radius'])));
    }
    if (isset($raw['step_labels']) && is_array($raw['step_labels'])) {
        $labels = [];
        foreach ($raw['step_labels'] as $n => $label) {
            $n = (int) $n;
            if ($n < 1) {
                continue;
            }
            $n = qrm_pro_sanitize_step_no($n);
            $labels[$n] = sanitize_text_field($label);
        }
        $out['step_labels'] = $labels;
    }
    if ($out['submit_text'] === '')     $out['submit_text']     = $defaults['submit_text'];
    if ($out['success_message'] === '') $out['success_message'] = $defaults['success_message'];

    return $out;
}

// --- SLUG / SHORTCODE ---

/** Başlıktan shortcode anahtarı üretir (TR karakterler dahil). */
function qrm_cf_slugify($text) {
    $text = (string) $text;
    $tr = ['ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'İ' => 'i',
           'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u'];
    $text = strtr($text, $tr);
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim((string) $text, '-');
    if ($text === '') $text = 'form';
    return substr($text, 0, 50);
}

/** Aynı anahtardan ikinci bir form olamaz; çakışırsa -2, -3 ... eklenir. */
function qrm_cf_unique_form_key($key, $exclude_id = 0) {
    global $wpdb;
    $table = qrm_cf_forms_table();
    $base  = qrm_cf_slugify($key);
    $try   = $base;
    $i     = 2;

    while (true) {
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE form_key = %s AND id != %d LIMIT 1",
            $try,
            intval($exclude_id)
        ));
        if (!$exists) return $try;
        $suffix = '-' . $i;
        $try = substr($base, 0, 50 - strlen($suffix)) . $suffix;
        $i++;
    }
}

/**
 * Formlar sayfasının bağlantıları TEK yerden üretilir — admin slug'ı ile bağlantılar
 * arasında kayma olmasın diye (v4.2.0'daki 403 hatasının kaynağı buydu).
 * Slug'ın kendisi de tek yerde durur: qrm_pro_admin_pages() kayıt defteri.
 *
 *   qrm_cf_admin_url()                                   -> Formlarım sekmesi
 *   qrm_cf_admin_url(['tab' => 'submissions'])           -> Gönderiler sekmesi
 *   qrm_cf_admin_url(['view' => 'edit', 'form_id' => 3]) -> Düzenleyici görünümü
 */
function qrm_cf_admin_url($args = []) {
    return qrm_pro_admin_url('qrms-yf-formlar', $args);
}

function qrm_cf_form_shortcode($form) {
    $key = is_object($form) ? $form->form_key : (string) $form;
    return '[qr_menu_form key="' . $key . '"]';
}

function qrm_cf_status_label($status) {
    $map = ['active' => 'Aktif', 'draft' => 'Taslak', 'archived' => 'Arşiv'];
    return isset($map[$status]) ? $map[$status] : $status;
}

function qrm_cf_submission_status_label($status) {
    $map = ['new' => 'Yeni', 'read' => 'Okundu', 'archived' => 'Arşiv'];
    return isset($map[$status]) ? $map[$status] : $status;
}

// --- FORM CRUD ---

function qrm_cf_get_forms($args = []) {
    global $wpdb;
    $table = qrm_cf_forms_table();
    $status = isset($args['status']) ? sanitize_key($args['status']) : '';

    if ($status !== '') {
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE status = %s ORDER BY created_at DESC",
            $status
        ));
    }
    return $wpdb->get_results("SELECT * FROM $table ORDER BY created_at DESC");
}

function qrm_cf_get_form($id) {
    global $wpdb;
    $table = qrm_cf_forms_table();
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", intval($id)));
}

function qrm_cf_get_form_by_key($key) {
    global $wpdb;
    $table = qrm_cf_forms_table();
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE form_key = %s", (string) $key));
}

/**
 * Form kaydeder (id verilmişse günceller, verilmemişse oluşturur).
 *
 * @param array $data id, title, description, form_key, status, settings (dizi)
 * @return int|WP_Error Form id'si
 */
function qrm_cf_save_form($data) {
    global $wpdb;
    $table = qrm_cf_forms_table();

    $id    = isset($data['id']) ? intval($data['id']) : 0;
    $title = isset($data['title']) ? sanitize_text_field($data['title']) : '';
    if (trim($title) === '') {
        return new WP_Error('qrm_cf_no_title', 'Form başlığı boş olamaz.');
    }

    $status = isset($data['status']) ? sanitize_key($data['status']) : 'draft';
    if (!in_array($status, ['active', 'draft', 'archived'], true)) $status = 'draft';

    $key_source = (isset($data['form_key']) && trim((string) $data['form_key']) !== '') ? $data['form_key'] : $title;
    $form_key   = qrm_cf_unique_form_key($key_source, $id);

    $row = [
        'form_key'    => $form_key,
        'title'       => $title,
        'description' => isset($data['description']) ? sanitize_textarea_field($data['description']) : '',
        'status'      => $status,
        'settings'    => wp_json_encode(qrm_cf_sanitize_form_settings(isset($data['settings']) ? $data['settings'] : [])),
        'updated_at'  => current_time('mysql'),
    ];

    if ($id > 0) {
        $wpdb->update($table, $row, ['id' => $id]);
        return $id;
    }

    $row['created_at'] = current_time('mysql');
    $wpdb->insert($table, $row);
    $new_id = (int) $wpdb->insert_id;
    if (!$new_id) {
        return new WP_Error('qrm_cf_insert_failed', 'Form kaydedilemedi.');
    }
    return $new_id;
}

/** Formu, alanlarını ve gönderimlerini siler. */
function qrm_cf_delete_form($id) {
    global $wpdb;
    $id = intval($id);
    if ($id <= 0) return false;

    $wpdb->delete(qrm_cf_fields_table(), ['form_id' => $id], ['%d']);
    $wpdb->delete(qrm_cf_submissions_table(), ['form_id' => $id], ['%d']);

    qrm_cf_flush_unread_total();
    return (bool) $wpdb->delete(qrm_cf_forms_table(), ['id' => $id], ['%d']);
}

// --- ALAN CRUD ---

function qrm_cf_get_fields($form_id) {
    global $wpdb;
    $table = qrm_cf_fields_table();
    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $table WHERE form_id = %d ORDER BY sort_order ASC, id ASC",
        intval($form_id)
    ));
}

/** Alan satırındaki JSON seçenek listesini diziye çevirir. */
function qrm_cf_field_options($field) {
    $raw = is_object($field) ? ($field->options ?? '') : $field;
    $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
    if (!is_array($decoded)) return [];
    $out = [];
    foreach ($decoded as $opt) {
        $opt = trim((string) $opt);
        if ($opt !== '') $out[] = $opt;
    }
    return $out;
}

/**
 * Özel form alan etiketi (çeviri köprüsü).
 *
 * @param object|array $field Alan satırı.
 * @return string
 */
function qrm_cf_field_label($field) {
    $id    = is_object($field) ? (int) $field->id : (int) $field['id'];
    $label = is_object($field) ? (string) $field->label : (string) $field['label'];

    return qrm_ceviri_cf_alan($id, $label);
}

/** Ham seçenek metnini (satır başına bir seçenek) diziye çevirir. */
function qrm_cf_parse_options($raw) {
    if (is_array($raw)) {
        $lines = $raw;
    } else {
        $lines = preg_split('/\r\n|\r|\n/', (string) $raw);
    }
    $out = [];
    foreach ($lines as $line) {
        $line = sanitize_text_field($line);
        if (trim($line) !== '') $out[] = $line;
    }
    return $out;
}

/**
 * Formun alanlarını tamamen değiştirir (sil + yeniden yaz).
 * Alan seti düzenleyicide bir bütün olarak gönderildiği için diff yerine
 * replace tercih edildi; gönderim verisi field_key ile eşleştiği için
 * satır id'lerinin değişmesi kayıtları etkilemez.
 *
 * @param int   $form_id
 * @param array $fields  [['field_key'=>..,'label'=>..,'field_type'=>..,'options'=>[],'is_required'=>0|1,'column_width'=>'full'|'half'], ...]
 * @return int Kaydedilen alan sayısı
 */
function qrm_cf_replace_fields($form_id, $fields) {
    global $wpdb;
    $form_id = intval($form_id);
    $table   = qrm_cf_fields_table();
    if ($form_id <= 0) return 0;

    $wpdb->delete($table, ['form_id' => $form_id], ['%d']);

    $order = 0;
    $used_keys = [];
    $yazilacak = [];
    $saved = 0;

    foreach ((array) $fields as $field) {
        $type = isset($field['field_type']) ? sanitize_key($field['field_type']) : '';
        if (!qrm_cf_is_valid_field_type($type)) continue;

        $label = isset($field['label']) ? sanitize_text_field($field['label']) : '';
        if (trim($label) === '') $label = qrm_cf_type_label($type);

        $key = isset($field['field_key']) ? sanitize_key($field['field_key']) : '';
        if ($key === '') $key = qrm_cf_slugify($label);
        $key = str_replace('-', '_', $key);
        if ($key === '') $key = 'alan';

        // Aynı form içinde alan anahtarı tekilleştirilir (gönderim JSON'unda çakışmasın).
        $base = substr($key, 0, 50);
        $key  = $base;
        $i    = 2;
        while (in_array($key, $used_keys, true)) {
            $suffix = '_' . $i;
            $key = substr($base, 0, 50 - strlen($suffix)) . $suffix;
            $i++;
        }
        $used_keys[] = $key;

        $options = qrm_cf_type_has_options($type) ? qrm_cf_parse_options(isset($field['options']) ? $field['options'] : []) : [];

        // Satır satır INSERT yerine biriktir; tek sorguda yazılır.
        $yazilacak[] = [
            $form_id,
            $key,
            $label,
            $type,
            $options ? wp_json_encode($options) : '',
            !empty($field['is_required']) ? 1 : 0,
            $order,
            qrm_pro_sanitize_column_width(isset($field['column_width']) ? $field['column_width'] : 'full'),
            qrm_pro_sanitize_step_no(isset($field['step_no']) ? $field['step_no'] : 1),
        ];

        $order++;
        $saved++;
    }

    if ($yazilacak) {
        // Alan sayısı kullanıcı tarafından belirlenir; tek dev sorgu
        // max_allowed_packet'e takılmasın diye parçalanır.
        foreach (array_chunk($yazilacak, 200) as $parca) {
            $degerler = [];
            $params   = [];

            foreach ($parca as $satir) {
                $degerler[] = '(%d, %s, %s, %s, %s, %d, %d, %s, %d)';
                foreach ($satir as $deger) $params[] = $deger;
            }

            $wpdb->query($wpdb->prepare(
                "INSERT INTO $table (form_id, field_key, label, field_type, options, is_required, sort_order, column_width, step_no)
                 VALUES " . implode(', ', $degerler),
                $params
            ));
        }
    }

    return $saved;
}

// --- GÖNDERİM DOĞRULAMA (saf fonksiyon: birim testlerinden doğrudan çağrılabilir) ---

/**
 * Tek bir alanın değerini tipine göre doğrular ve normalize eder.
 *
 * @return array ['ok' => bool, 'value' => mixed, 'error' => string]
 */
function qrm_cf_validate_value($field, $raw) {
    $type    = is_object($field) ? $field->field_type : $field['field_type'];
    $label   = qrm_cf_field_label($field);
    $options = qrm_cf_field_options($field);

    switch ($type) {
        case 'textarea':
            return ['ok' => true, 'value' => sanitize_textarea_field((string) $raw), 'error' => ''];

        case 'email':
            $email = sanitize_email((string) $raw);
            if ($email !== '' && !is_email($email)) {
                return ['ok' => false, 'value' => '', 'error' => sprintf(qrm_ceviri_review(__('"%s" alanına geçerli bir e-posta adresi girin.', 'qrms')), $label)];
            }
            return ['ok' => true, 'value' => $email, 'error' => ''];

        case 'tel':
            $digits = preg_replace('/[^0-9]/', '', (string) $raw);
            if ($digits === '') return ['ok' => true, 'value' => '', 'error' => ''];
            // TR cep numarası ise mevcut normalizasyon kullanılır, değilse
            // (sabit hat / yurt dışı) makul uzunluk kontrolüyle yetinilir.
            $tr = qrm_pro_normalize_tr_phone($raw);
            if ($tr !== false && $tr !== '') {
                return ['ok' => true, 'value' => $tr, 'error' => ''];
            }
            if (strlen($digits) < 7 || strlen($digits) > 15) {
                return ['ok' => false, 'value' => '', 'error' => sprintf(qrm_ceviri_review(__('"%s" alanına geçerli bir telefon numarası girin.', 'qrms')), $label)];
            }
            return ['ok' => true, 'value' => $digits, 'error' => ''];

        case 'number':
            $val = trim((string) $raw);
            if ($val === '') return ['ok' => true, 'value' => '', 'error' => ''];
            if (!is_numeric(str_replace(',', '.', $val))) {
                return ['ok' => false, 'value' => '', 'error' => sprintf(qrm_ceviri_review(__('"%s" alanına yalnızca sayı girin.', 'qrms')), $label)];
            }
            return ['ok' => true, 'value' => (string) (float) str_replace(',', '.', $val), 'error' => ''];

        case 'rating':
            $val = intval($raw);
            if ($val === 0) return ['ok' => true, 'value' => '', 'error' => ''];
            if ($val < 1 || $val > 5) {
                return ['ok' => false, 'value' => '', 'error' => sprintf(qrm_ceviri_review(__('"%s" alanı için 1-5 arası bir puan seçin.', 'qrms')), $label)];
            }
            return ['ok' => true, 'value' => (string) $val, 'error' => ''];

        case 'rating_group':
        case 'google_reward':
            // Widget'lar KENDİ anahtarları altında POST verisi taşımaz (rating_group'un
            // gerçek verisi rating_1..5'te durur); bu yüzden burada her zaman ok=true
            // döner. Gerçek doğrulama qrm_cf_validate_submission()'da yapılır — orada
            // tüm $post dizisine erişim var. Buradan "value" boş dönmesi, çağıranın
            // varsayılan "zorunlu alan boş" kontrolünü YANLIŞLIKLA tetiklemesin diye
            // qrm_cf_validate_submission() bu tipleri o kontrolden ayrıca muaf tutar.
            return ['ok' => true, 'value' => '', 'error' => ''];

        case 'date':
            $val = trim((string) $raw);
            if ($val === '') return ['ok' => true, 'value' => '', 'error' => ''];
            $parts = explode('-', $val);
            if (count($parts) !== 3 || !checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
                return ['ok' => false, 'value' => '', 'error' => sprintf(qrm_ceviri_review(__('"%s" alanına geçerli bir tarih seçin.', 'qrms')), $label)];
            }
            return ['ok' => true, 'value' => $val, 'error' => ''];

        case 'select':
        case 'radio':
            $val = sanitize_text_field((string) $raw);
            if ($val === '') return ['ok' => true, 'value' => '', 'error' => ''];
            if (!in_array($val, $options, true)) {
                return ['ok' => false, 'value' => '', 'error' => sprintf(qrm_ceviri_review(__('"%s" alanı için geçersiz bir seçenek gönderildi.', 'qrms')), $label)];
            }
            return ['ok' => true, 'value' => $val, 'error' => ''];

        case 'checkbox':
            $vals = is_array($raw) ? $raw : ($raw === '' || $raw === null ? [] : [$raw]);
            $clean = [];
            foreach ($vals as $v) {
                $v = sanitize_text_field((string) $v);
                if ($v === '') continue;
                if (!in_array($v, $options, true)) {
                    return ['ok' => false, 'value' => [], 'error' => sprintf(qrm_ceviri_review(__('"%s" alanı için geçersiz bir seçenek gönderildi.', 'qrms')), $label)];
                }
                $clean[] = $v;
            }
            return ['ok' => true, 'value' => $clean, 'error' => ''];

        case 'text':
        default:
            return ['ok' => true, 'value' => sanitize_text_field((string) $raw), 'error' => ''];
    }
}

function qrm_cf_value_is_empty($value) {
    if (is_array($value)) return count($value) === 0;
    return trim((string) $value) === '';
}

/**
 * Tüm gönderimi alan tanımlarına göre doğrular.
 * Sunucu tarafı doğrulama tarayıcıdaki "required" özniteliğine güvenmez.
 *
 * @param array $fields qrm_cf_get_fields() çıktısı
 * @param array $post   Ham gönderim dizisi ($_POST)
 * @return array ['ok' => bool, 'errors' => [string], 'data' => [field_key => value]]
 */
function qrm_cf_validate_submission($fields, $post) {
    $data         = [];
    $errors       = [];
    $widget_types = qrm_cf_field_types(true);

    foreach ((array) $fields as $field) {
        $key      = is_object($field) ? $field->field_key : $field['field_key'];
        $label    = qrm_cf_field_label($field);
        $type     = is_object($field) ? $field->field_type : $field['field_type'];
        $required = is_object($field) ? !empty($field->is_required) : !empty($field['is_required']);

        // Widget'lar (rating_group, google_reward) kendi anahtarları altında hiç
        // POST verisi taşımaz; genel "zorunlu alan boş" kontrolü bunlara
        // uygulanırsa her koşulda hatalı biçimde tetiklenir — gönderim hiçbir
        // zaman tamamlanamaz. rating_group zorunluysa gerçek doğrulama
        // rating_1..5 üzerinden burada ayrıca yapılır; google_reward salt
        // bilgi panelidir, hiçbir zaman doğrulama gerektirmez.
        if (!empty($widget_types[$type]['is_widget'])) {
            if ($type === 'rating_group' && $required) {
                $rg = qrm_cf_validate_rating_group_submission($post, $label);
                if (!$rg['ok']) {
                    $errors[] = $rg['error'];
                    continue;
                }
                $data = array_merge($data, $rg['data']);
            }
            continue;
        }

        $raw = array_key_exists($key, (array) $post) ? $post[$key] : '';

        $result = qrm_cf_validate_value($field, $raw);
        if (!$result['ok']) {
            $errors[] = $result['error'];
            continue;
        }
        if ($required && qrm_cf_value_is_empty($result['value'])) {
            $errors[] = sprintf(qrm_ceviri_review(__('"%s" alanı zorunludur.', 'qrms')), $label);
            continue;
        }
        $data[$key] = $result['value'];
    }

    return ['ok' => count($errors) === 0, 'errors' => $errors, 'data' => $data];
}

/**
 * Puanlama Kriterleri widget'ı zorunluysa gerçek puanları rating_1..5
 * POST anahtarlarından doğrular (global crit_1..5_active ayarına göre).
 *
 * @param array  $post  Ham $_POST
 * @param string $label Hata mesajında kullanılacak alan etiketi
 * @return array{ok:bool,error?:string,data?:array}
 */
function qrm_cf_validate_rating_group_submission($post, $label) {
    $settings = qrm_pro_get_settings();
    $data     = [];

    for ($i = 1; $i <= 5; $i++) {
        if (empty($settings['crit_' . $i . '_active'])) {
            continue;
        }
        $val = isset($post['rating_' . $i]) ? intval($post['rating_' . $i]) : 0;
        if ($val < 1 || $val > 5) {
            return ['ok' => false, 'error' => sprintf(qrm_ceviri_review(__('"%s" alanı zorunludur.', 'qrms')), $label)];
        }
        $data['rating_' . $i] = $val;
    }

    return ['ok' => true, 'data' => $data];
}

/**
 * google_reward widget'ı için gönderim sonrası yanıt alanları.
 *
 * Yorum formuyla (ajax/submit-review.php) AYNI eşik mantığını paylaşır:
 * formda gerçek bir puanlama kaynağı (rating_group ya da tekli 'rating'
 * alanı) yoksa hiçbir zaman tetiklenmez — google_reward'ın kendisi puan
 * taşımaz, göstermek için birinden ödünç almak zorundadır.
 *
 * NOT: review_id burada gerçek bir wp_qrm_reviews satırına değil, BU
 * gönderimin kendi kimliğine (submission_id, wp_qrm_custom_form_submissions)
 * işaret eder. Ödül modülü bu değeri yalnızca talep anahtarının/olay
 * kaydının ad alanı olarak kullanır (qrm_reward_issue_claim,
 * qrm_reward_log_event) — wp_qrm_reviews'a hiç geri okuma yapmaz, bu yüzden
 * güvenlidir. Tek bilinen yan etki: Tüm Yorumlar panelindeki arama kutusu
 * reward tablosundaki source_review_id'yi wp_qrm_reviews.id sanıp eşleştirir;
 * id'ler tesadüfen çakışırsa arama sonucu yanlış bir yoruma işaret edebilir
 * — kozmetik, veri bütünlüğünü etkilemez.
 *
 * @param array $fields        qrm_cf_get_fields() çıktısı
 * @param array $data          qrm_cf_validate_submission()'ın döndürdüğü $data
 * @param int   $submission_id Az önce oluşturulan gönderim kaydının id'si
 * @return array{show_reward:bool,review_id:int,reward_claim:string,show_google:bool,google_url:string}
 */
function qrm_cf_reward_response(array $fields, array $data, $submission_id) {
    $out = [
        'show_reward'  => false,
        'review_id'    => 0,
        'reward_claim' => '',
        'show_google'  => false,
        'google_url'   => '',
    ];

    $has_reward_widget = false;
    $rating_field_key  = '';
    foreach ($fields as $field) {
        $type = is_object($field) ? $field->field_type : $field['field_type'];
        if ($type === 'google_reward') {
            $has_reward_widget = true;
        }
        if ($type === 'rating' && $rating_field_key === '') {
            $rating_field_key = is_object($field) ? $field->field_key : $field['field_key'];
        }
    }
    if (!$has_reward_widget) {
        return $out;
    }

    // Canlı JS tarafındaki gating ile aynı öncelik: önce rating_group'un
    // çoklu kriter ortalaması, yoksa tekli 'rating' alanı.
    $avg = null;
    $sum = 0;
    $cnt = 0;
    for ($i = 1; $i <= 5; $i++) {
        if (isset($data['rating_' . $i])) {
            $sum += (int) $data['rating_' . $i];
            $cnt++;
        }
    }
    if ($cnt > 0) {
        $avg = $sum / $cnt;
    } elseif ($rating_field_key !== '' && isset($data[$rating_field_key]) && $data[$rating_field_key] !== '') {
        $avg = (float) $data[$rating_field_key];
    }

    if ($avg === null) {
        return $out;
    }

    $settings  = qrm_pro_get_settings();
    $threshold = floatval($settings['google_review_threshold']);
    $eligible  = !empty($settings['google_review_enabled']) && !empty($settings['google_review_url']) && $avg >= $threshold;

    $reward_on   = function_exists('qrm_reward_is_active') && qrm_reward_is_active($settings);
    $show_reward = $reward_on && qrm_reward_hak_var($settings, $avg);

    $out['show_google']  = $eligible && !$reward_on;
    $out['google_url']   = $eligible ? esc_url_raw($settings['google_review_url']) : '';
    $out['show_reward']  = $show_reward;
    $out['review_id']    = $show_reward ? (int) $submission_id : 0;
    $out['reward_claim'] = ($show_reward && function_exists('qrm_reward_issue_claim'))
        ? qrm_reward_issue_claim((int) $submission_id, (float) $avg)
        : '';

    return $out;
}

// --- GÖNDERİM CRUD ---

function qrm_cf_insert_submission($form_id, $data, $ip = '', array $consent = []) {
    global $wpdb;

    if (empty($consent)) {
        $consent = [
            'consent_marketing' => 0,
            'consent_at'        => null,
            'consent_text_hash' => null,
        ];
    }

    $wpdb->insert(qrm_cf_submissions_table(), [
        'form_id'             => intval($form_id),
        'data'                => wp_json_encode($data),
        'status'              => 'new',
        'ip_address'          => substr((string) $ip, 0, 100),
        'created_at'          => current_time('mysql'),
        'consent_marketing'   => (int) $consent['consent_marketing'],
        'consent_at'          => $consent['consent_at'],
        'consent_text_hash'   => $consent['consent_text_hash'],
    ], ['%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s']);

    qrm_cf_flush_unread_total();

    return (int) $wpdb->insert_id;
}

function qrm_cf_get_submissions($form_id, $args = []) {
    global $wpdb;
    $table    = qrm_cf_submissions_table();
    $per_page = isset($args['per_page']) ? max(1, intval($args['per_page'])) : 25;
    $paged    = isset($args['paged']) ? max(1, intval($args['paged'])) : 1;
    $offset   = ($paged - 1) * $per_page;
    $status   = isset($args['status']) ? sanitize_key($args['status']) : '';

    if (in_array($status, ['new', 'read', 'archived'], true)) {
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE form_id = %d AND status = %s ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
            intval($form_id), $status, $per_page, $offset
        ));
    }
    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $table WHERE form_id = %d ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
        intval($form_id), $per_page, $offset
    ));
}

/**
 * Bir formun TÜM gönderimlerini (sayfalamasız) döner.
 *
 * Tüm Yorumlar köprüsü (bkz. includes/admin/reviews-cf-bridge.php) puanlama
 * ve sıralama için tüm veriye ihtiyaç duyar; restoran başına gönderim hacmi
 * (onlarca/yüzlerce) düşünüldüğünde tek seferde çekmek makuldür.
 *
 * @param int $form_id
 * @return array
 */
function qrm_cf_get_all_submissions($form_id) {
    global $wpdb;
    $table = qrm_cf_submissions_table();

    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $table WHERE form_id = %d ORDER BY created_at DESC, id DESC",
        intval($form_id)
    ));
}

function qrm_cf_count_submissions($form_id, $status = '') {
    global $wpdb;
    $table = qrm_cf_submissions_table();
    if (in_array($status, ['new', 'read', 'archived'], true)) {
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE form_id = %d AND status = %s",
            intval($form_id), $status
        ));
    }
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $table WHERE form_id = %d",
        intval($form_id)
    ));
}

/** Okunmamış gönderim sayacının saklandığı transient. */
const QRM_CF_UNREAD_TRANSIENT = 'qrm_cf_unread_total';

/** Sayaç önbelleğinin ömrü. */
const QRM_CF_UNREAD_TTL = 5 * MINUTE_IN_SECONDS;

/**
 * Tüm formlardaki okunmamış gönderim sayısı (admin menü rozeti için).
 *
 * Bu sayaç sol menü etiketinden okunur, yani wp-admin'in HER sayfasında —
 * eklentinin kendi ekranlarında değil, panelin tamamında — bir COUNT sorgusu
 * açıyordu. Yönetici bir oturumda onlarca sayfa gezdiğinde bu, hiç değişmeyen
 * bir sayı için onlarca bağlantı kullanımı demekti.
 *
 * Artık kısa ömürlü bir transient'te durur ve gönderim geldiğinde / okundu
 * işaretlendiğinde / silindiğinde qrm_cf_flush_unread_total() ile
 * geçersizlenir; TTL yalnızca emniyet kemeridir.
 *
 * @return int
 */
function qrm_cf_unread_total() {
    global $wpdb;

    // Memo $GLOBALS'ta durur ki flush aynı istek içinde onu da temizleyebilsin.
    if (isset($GLOBALS['qrm_cf_unread_memo'])) {
        return (int) $GLOBALS['qrm_cf_unread_memo'];
    }

    $saklanan = get_transient(QRM_CF_UNREAD_TRANSIENT);
    if ($saklanan !== false) {
        $GLOBALS['qrm_cf_unread_memo'] = (int) $saklanan;
        return (int) $saklanan;
    }

    $table = qrm_cf_submissions_table();
    $suppress = $wpdb->suppress_errors(true);
    $sayi = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'new'");
    $wpdb->suppress_errors($suppress);

    set_transient(QRM_CF_UNREAD_TRANSIENT, $sayi, QRM_CF_UNREAD_TTL);
    $GLOBALS['qrm_cf_unread_memo'] = $sayi;

    return $sayi;
}

/**
 * Okunmamış gönderim sayacını geçersizler.
 *
 * @return void
 */
function qrm_cf_flush_unread_total() {
    unset($GLOBALS['qrm_cf_unread_memo']);
    delete_transient(QRM_CF_UNREAD_TRANSIENT);
}

function qrm_cf_set_submission_status($id, $status) {
    global $wpdb;
    if (!in_array($status, ['new', 'read', 'archived'], true)) return false;

    $ok = (bool) $wpdb->update(qrm_cf_submissions_table(), ['status' => $status], ['id' => intval($id)], ['%s'], ['%d']);

    qrm_cf_flush_unread_total();

    return $ok;
}

function qrm_cf_mark_all_read($form_id) {
    global $wpdb;
    $table = qrm_cf_submissions_table();
    $sayi = (int) $wpdb->query($wpdb->prepare(
        "UPDATE $table SET status = 'read' WHERE form_id = %d AND status = 'new'",
        intval($form_id)
    ));

    qrm_cf_flush_unread_total();

    return $sayi;
}

function qrm_cf_delete_submission($id) {
    global $wpdb;

    $ok = (bool) $wpdb->delete(qrm_cf_submissions_table(), ['id' => intval($id)], ['%d']);

    qrm_cf_flush_unread_total();

    return $ok;
}

/** Gönderim satırındaki JSON veriyi diziye çevirir. */
function qrm_cf_submission_data($submission) {
    $raw = is_object($submission) ? $submission->data : $submission;
    $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
    return is_array($decoded) ? $decoded : [];
}

/** Tek bir gönderim değerini tabloda/e-postada gösterilecek metne çevirir. */
function qrm_cf_format_value($field, $value) {
    $type = is_object($field) ? $field->field_type : $field['field_type'];

    if (is_array($value)) {
        return implode(', ', $value);
    }
    if ($type === 'rating' && $value !== '') {
        $n = max(0, min(5, intval($value)));
        return str_repeat('★', $n) . str_repeat('☆', 5 - $n) . ' (' . $n . '/5)';
    }
    return (string) $value;
}

/**
 * rating_group widget'ının bir gönderimdeki puanlarını okur.
 *
 * google_reward'ın aksine bu widget POST verisi taşır, ama KENDİ alan
 * anahtarı altında değil — rating_1..5 anahtarlarında durur (bkz.
 * qrm_cf_validate_rating_group_submission). Bu yüzden tablo/CSV/e-posta
 * gibi yerlerde $data[$field->field_key] okumak hep boş döner; gerçek
 * değerler buradan çekilmelidir.
 *
 * @param array $data qrm_cf_submission_data() çıktısı
 * @return array i => ['name' => kriter adı, 'value' => 1-5] yalnızca gönderimde bulunan kriterler
 */
function qrm_cf_rating_group_values(array $data) {
    $settings = qrm_pro_get_settings();
    $out = [];

    for ($i = 1; $i <= 5; $i++) {
        if (!isset($data['rating_' . $i])) continue;
        $val = intval($data['rating_' . $i]);
        if ($val < 1 || $val > 5) continue;
        $out[$i] = [
            'name'  => $settings['crit_' . $i . '_name'] !== '' ? $settings['crit_' . $i . '_name'] : sprintf(__('Kriter %d', 'qrms'), $i),
            'value' => $val,
        ];
    }

    return $out;
}

/** rating_group puanlarını tabloda/CSV'de/e-postada tek satırlık metne çevirir. */
function qrm_cf_rating_group_text(array $data) {
    $values = qrm_cf_rating_group_values($data);
    if (!$values) return '';

    $parts = [];
    foreach ($values as $v) {
        $parts[] = $v['name'] . ': ' . $v['value'] . '/5';
    }
    return implode(' · ', $parts);
}

/**
 * Ham `data` JSON satırlarından rating_1..5 toplam/sayaçlarını çıkarır.
 * qrm_cf_rating_group_stats() (tek form) ve qrm_cf_rating_group_totals()
 * (tüm formlar) aynı biriktirme mantığını paylaşır.
 *
 * @param array $raw_rows submissions.data sütunundan gelen JSON string dizisi
 * @return array{sums:array<int,int>, counts:array<int,int>, with_rating:int}
 */
function qrm_cf_rating_group_accumulate(array $raw_rows) {
    $sums        = [];
    $counts      = [];
    $with_rating = 0;

    foreach ($raw_rows as $raw) {
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) continue;

        $found = false;
        for ($i = 1; $i <= 5; $i++) {
            if (!isset($decoded['rating_' . $i])) continue;
            $val = intval($decoded['rating_' . $i]);
            if ($val < 1 || $val > 5) continue;
            $sums[$i]   = (isset($sums[$i]) ? $sums[$i] : 0) + $val;
            $counts[$i] = (isset($counts[$i]) ? $counts[$i] : 0) + 1;
            $found = true;
        }
        if ($found) $with_rating++;
    }

    return ['sums' => $sums, 'counts' => $counts, 'with_rating' => $with_rating];
}

/**
 * Bir forma ait TÜM gönderimler üzerinden rating_group ortalamalarını
 * hesaplar. Hub'daki "Genel Ortalama" kutusu yalnızca Ana Yorum Formu'nun
 * tablosunu (wp_qrm_reviews) sayar; özel formdaki puanlama kriterleri tamamen
 * ayrı bir veri kaynağıdır (data JSON'u içinde rating_1..5) ve o sayıya hiç
 * karışmaz — dolayısıyla kendi özetini kendi taşımalıdır.
 *
 * @param int $form_id
 * @return array{count:int, overall_avg:float, criteria:array} criteria: i => ['name'=>, 'avg'=>, 'count'=>]
 */
function qrm_cf_rating_group_stats($form_id) {
    global $wpdb;
    $table = qrm_cf_submissions_table();
    $rows  = $wpdb->get_col($wpdb->prepare("SELECT data FROM $table WHERE form_id = %d", intval($form_id)));
    $acc   = qrm_cf_rating_group_accumulate($rows);

    $settings      = qrm_pro_get_settings();
    $criteria      = [];
    $overall_sum   = 0;
    $overall_count = 0;
    for ($i = 1; $i <= 5; $i++) {
        if (empty($settings['crit_' . $i . '_active']) || empty($acc['counts'][$i])) continue;
        $criteria[$i] = [
            'name'  => $settings['crit_' . $i . '_name'],
            'avg'   => $acc['sums'][$i] / $acc['counts'][$i],
            'count' => $acc['counts'][$i],
        ];
        $overall_sum   += $acc['sums'][$i];
        $overall_count += $acc['counts'][$i];
    }

    return [
        'count'       => $acc['with_rating'],
        'overall_avg' => $overall_count > 0 ? $overall_sum / $overall_count : 0.0,
        'criteria'    => $criteria,
    ];
}

/**
 * rating_group widget'ı içeren TÜM özel formlardaki puanlamaların genel
 * toplamı — hub ekranındaki "Toplam Yorum" / "Genel Ortalama" kutuları,
 * Ana Yorum Formu'nun (wp_qrm_reviews) yanına bunu da eklemek için kullanır.
 * Kriter kırılımı vermez, yalnızca birleştirilmiş gönderim sayısı ve puan
 * ortalamasıdır — form bazlı kırılım için qrm_cf_rating_group_stats() vardır.
 *
 * @return array{count:int, avg:float}
 */
function qrm_cf_rating_group_totals() {
    global $wpdb;

    $form_ids = $wpdb->get_col("SELECT DISTINCT form_id FROM " . qrm_cf_fields_table() . " WHERE field_type = 'rating_group'");
    if (!$form_ids) {
        return ['count' => 0, 'avg' => 0.0];
    }

    $placeholders = implode(',', array_fill(0, count($form_ids), '%d'));
    $rows = $wpdb->get_col($wpdb->prepare(
        "SELECT data FROM " . qrm_cf_submissions_table() . " WHERE form_id IN ($placeholders)",
        $form_ids
    ));
    $acc = qrm_cf_rating_group_accumulate($rows);

    $sum = array_sum($acc['sums']);
    $n   = array_sum($acc['counts']);

    return [
        'count' => $acc['with_rating'],
        'avg'   => $n > 0 ? $sum / $n : 0.0,
    ];
}

/**
 * Gönderimden cooldown kimlik bilgilerini (e-posta / telefon) çıkarır.
 * İlk e-posta ve ilk telefon alanı yeterlidir; yoksa yalnızca IP ile kimliklendirilir.
 *
 * @return array ['email' => string, 'phone' => string]
 */
function qrm_cf_cooldown_identifiers($fields, $data) {
    $out = ['email' => '', 'phone' => ''];

    foreach ((array) $fields as $field) {
        $type = is_object($field) ? $field->field_type : $field['field_type'];
        $key  = is_object($field) ? $field->field_key : $field['field_key'];
        if (!isset($data[$key]) || !is_string($data[$key]) || $data[$key] === '') continue;

        if ($type === 'email' && $out['email'] === '') {
            $out['email'] = $data[$key];
        } elseif ($type === 'tel' && $out['phone'] === '') {
            $out['phone'] = $data[$key];
        }
    }

    return $out;
}

// --- BİLDİRİM E-POSTASI ---

/**
 * Yeni gönderimde admin'e bildirim gönderir (form ayarında açıksa).
 * Ödül modülündeki wp_mail deseniyle aynı: content-type filtresi geçici eklenir.
 */
function qrm_cf_notify_admin($form, $fields, $data) {
    $settings = qrm_cf_get_form_settings($form);
    if (empty($settings['notify_enabled'])) return false;

    $to = $settings['notify_email'] !== '' ? $settings['notify_email'] : get_option('admin_email');
    if (!is_email($to)) return false;

    $site_name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $subject   = sprintf('[%s] Yeni form gönderimi: %s', $site_name, $form->title);

    $body  = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:24px;color:#1e293b;">';
    $body .= '<h2 style="margin:0 0 4px;font-size:19px;">' . esc_html($form->title) . '</h2>';
    $body .= '<p style="font-size:13px;opacity:.65;margin:0 0 18px;">' . esc_html(current_time('d.m.Y H:i')) . ' tarihinde yeni bir gönderim alındı.</p>';
    $body .= '<table style="width:100%;border-collapse:collapse;font-size:14px;">';

    $widget_types = qrm_cf_field_types(true);
    foreach ((array) $fields as $field) {
        // google_reward salt bilgi panelidir, hiç POST verisi taşımaz — bildirimde
        // boş bir satır olarak görünmesin. rating_group ise ayrı ele alınır: kendi
        // anahtarı boş olsa da gerçek puanları rating_1..5'te taşır (bkz.
        // qrm_cf_rating_group_text).
        if ($field->field_type === 'google_reward') {
            continue;
        }
        if ($field->field_type === 'rating_group') {
            $rg_text = qrm_cf_rating_group_text($data);
            if ($rg_text === '') continue;
            $body .= '<tr>';
            $body .= '<td style="padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:600;width:36%;">' . esc_html($field->label) . '</td>';
            $body .= '<td style="padding:9px 12px;border:1px solid #e2e8f0;">' . esc_html($rg_text) . '</td>';
            $body .= '</tr>';
            continue;
        }
        if (!empty($widget_types[$field->field_type]['is_widget'])) {
            continue;
        }
        $key   = $field->field_key;
        $value = isset($data[$key]) ? qrm_cf_format_value($field, $data[$key]) : '';
        $body .= '<tr>';
        $body .= '<td style="padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:600;width:36%;">' . esc_html($field->label) . '</td>';
        $body .= '<td style="padding:9px 12px;border:1px solid #e2e8f0;">' . nl2br(esc_html($value)) . '</td>';
        $body .= '</tr>';
    }

    $body .= '</table>';
    $body .= '<p style="font-size:13px;margin:18px 0 0;"><a href="' . esc_url(qrm_cf_admin_url(['tab' => 'submissions', 'form_id' => intval($form->id)])) . '">Yönetim panelinde görüntüle →</a></p>';
    $body .= '</div>';

    add_filter('wp_mail_content_type', 'qrm_cf_mail_content_type');
    $sent = wp_mail($to, $subject, $body);
    remove_filter('wp_mail_content_type', 'qrm_cf_mail_content_type');

    if (!$sent) {
        qrm_pro_debug_log('Form bildirim e-postası gönderilemedi: form_id=' . intval($form->id));
    }
    return $sent;
}

function qrm_cf_mail_content_type() {
    return 'text/html';
}


/**
 * Puanlamalı özel form gönderimini yorum kaydına da yazar.
 *
 * Özel formdaki rating_group (rating_1..5) + yorum metni (key: yorum / comment
 * ya da ilk textarea) qrm_reviews tablosuna da düşer; böylece Yorumlar
 * ekranındaki onay akışı, genel puan istatistikleri ve herkese açık yorum
 * bloğu bu formla da çalışır. Puan yoksa hiçbir şey yazılmaz.
 *
 * @param array $fields Form alanları.
 * @param array $data   Doğrulanmış gönderim verisi.
 * @return int Yeni yorum id'si (0 = yazılmadı).
 */
function qrm_cf_bridge_review(array $fields, array $data, $submission_id = 0) {
    global $wpdb;

    if (!qrm_cf_has_rating_field($fields)) {
        return 0;
    }

    $toplam = 0; $adet = 0; $puan = [];
    for ($i = 1; $i <= 5; $i++) {
        $v = isset($data['rating_' . $i]) ? (int) $data['rating_' . $i] : 0;
        if ($v < 0 || $v > 5) $v = 0;
        $puan[$i] = $v;
        if ($v > 0) { $toplam += $v; $adet++; }
    }
    if ($adet === 0) {
        return 0;
    }
    $ort = $toplam / $adet;

    $isim = ''; $yorum = '';
    foreach ($fields as $f) {
        $key  = is_object($f) ? $f->field_key : $f['field_key'];
        $type = is_object($f) ? $f->field_type : $f['field_type'];
        if ($isim === '' && ($key === 'ad_soyad' || $key === 'isim') && isset($data[$key])) {
            $isim = sanitize_text_field((string) $data[$key]);
        }
        if ($yorum === '' && ($key === 'yorum' || $key === 'comment' || $type === 'textarea') && isset($data[$key])) {
            $yorum = sanitize_textarea_field((string) $data[$key]);
        }
    }

    $ayar   = qrm_pro_get_settings();
    $status = (!empty($ayar['auto_approve_rating']) && $ort >= (float) $ayar['auto_approve_rating']) ? 1 : 0;
    $masa   = isset($data['_qrm_masa_slug']) ? (string) $data['_qrm_masa_slug'] : '';
    $etiket = qrm_pro_oturum_masa_etiketi();
    if ($etiket !== '') {
        $masa = $etiket;
    } elseif ($masa !== '' && preg_match('/^masa-(\d+)$/', $masa, $m)) {
        $masa = $m[1];
    }

    $ok = $wpdb->insert(
        $wpdb->prefix . 'qrm_reviews',
        [
            'rating'        => $ort,
            'rating_1'      => $puan[1], 'rating_2' => $puan[2], 'rating_3' => $puan[3],
            'rating_4'      => $puan[4], 'rating_5' => $puan[5],
            'comment'       => $yorum,
            'customer_name' => $isim,
            'table_no'      => $masa,
            'status'        => $status,
            'form_source'   => 'review',
        ],
        ['%f', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s']
    );
    if ($ok === false) {
        return 0;
    }
    $review_id = (int) $wpdb->insert_id;
    qrm_pro_flush_review_stats();

    // Gönderim, Tüm Yorumlar listesinde (reviews-cf-bridge.php) ikinci kez
    // görünmesin diye yorum kaydıyla eşleştirilir.
    if ($submission_id > 0 && $review_id > 0) {
        $tablo = qrm_cf_submissions_table();
        $ham   = $wpdb->get_var($wpdb->prepare("SELECT data FROM $tablo WHERE id = %d", (int) $submission_id));
        $dizi  = is_string($ham) ? json_decode($ham, true) : null;
        if (is_array($dizi)) {
            $dizi['_qrm_review_id'] = $review_id;
            $wpdb->update($tablo, ['data' => wp_json_encode($dizi, JSON_UNESCAPED_UNICODE)], ['id' => (int) $submission_id], ['%s'], ['%d']);
        }
    }

    return $review_id;
}
