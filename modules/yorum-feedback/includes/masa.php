<?php
/**
 * Masa slug çözümlemesi — qr-masa modülü ile köprü.
 *
 * URL parametresi ?masa= ve HMAC oturum çerezi (qr_masa_token) qr-masa
 * ekosisteminin standart yollarıdır; QMO_Masalar::bul() ile slug → id eşlenir.
 *
 * @package QR_Menu_Reviews
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * İstekteki masa slug'ını döndürür (URL önce, sonra oturum çerezi).
 *
 * qr-masa modülü kapalıysa veya oturum yoksa boş string döner; hata üretmez.
 *
 * @return string
 */
function qrm_pro_request_masa_slug() {
    if (isset($_GET['masa']) && is_scalar($_GET['masa'])) {
        $slug = sanitize_title(wp_unslash($_GET['masa']));
        if ($slug !== '') {
            return $slug;
        }
    }

    if (isset($_POST['masa']) && is_scalar($_POST['masa'])) {
        $slug = sanitize_title(wp_unslash($_POST['masa']));
        if ($slug !== '') {
            return $slug;
        }
    }

    if (function_exists('qmo_oturum')) {
        $sess = qmo_oturum();
        if (is_array($sess) && !empty($sess['masa'])) {
            return sanitize_title((string) $sess['masa']);
        }
    }

    return '';
}

/**
 * Slug'dan masa kimliğini çözer.
 *
 * @param string $slug Masa slug'ı.
 * @return int|null Kayıtlı masa yoksa null.
 */
function qrm_pro_masa_id_from_slug($slug) {
    $slug = sanitize_title((string) $slug);
    if ($slug === '' || !class_exists('QMO_Masalar')) {
        return null;
    }

    if (!method_exists('QMO_Masalar', 'bul')) {
        return null;
    }

    $masa = QMO_Masalar::bul($slug);
    if (!$masa || empty($masa->id)) {
        return null;
    }

    return (int) $masa->id;
}

/**
 * Yorum gönderiminde kullanılacak masa bağlamı.
 *
 * table_id yalnızca kayıtlı slug bulunursa yazılır; aksi hâlde serbest metin
 * table_no korunur ve table_id NULL kalır.
 *
 * @param string $table_no_form POST'tan gelen serbest masa no (rakamlar).
 * @return array{table_id:int|null,table_no:string,masa_slug:string}
 */
function qrm_pro_resolve_masa_for_submission($table_no_form = '') {
    $table_no = preg_replace('/[^0-9]/', '', (string) $table_no_form);
    $slug     = qrm_pro_request_masa_slug();
    $table_id = null;

    // Masa QR'dan biliniyorsa müşterinin yazdığı numara değil o geçerlidir.
    $bilinen = qrm_pro_oturum_masa_etiketi();
    if ($bilinen !== '') {
        $table_no = $bilinen;
    }

    if ($slug !== '') {
        $resolved = qrm_pro_masa_id_from_slug($slug);
        if ($resolved !== null && $resolved > 0) {
            $table_id = $resolved;
        }
    }

    return [
        'table_id'   => $table_id,
        'table_no'   => $table_no,
        'masa_slug'  => $slug,
    ];
}

/**
 * Puanlama/yorum formuna erişim izni (spam ve saldırı koruması).
 *
 * Değerlendirme formu yalnızca QR okutarak açılan geçerli bir masa oturumuyla
 * gösterilir ve gönderilebilir; adresi doğrudan açan ya da otomatik araçla
 * uç noktaya POST atan biri formu görmez / gönderemez. Yöneticiler (düzenleme
 * ve önizleme için) muaftır. Masa oturumu altyapısı (qmo_oturum) hiç yüklü
 * değilse mevcut davranış korunur.
 *
 * @return bool
 */
function qrm_pro_form_erisim_izni() {
    if (!function_exists('qmo_oturum')) {
        return true;
    }
    if (function_exists('qmo_masa_guvenligi_muaf_mi') && qmo_masa_guvenligi_muaf_mi()) {
        return true;
    }
    return (bool) qmo_oturum();
}

/**
 * Oturum yokken ziyaretçiye/ajaxa gösterilecek ret metni.
 *
 * @return string
 */
function qrm_pro_form_erisim_mesaji() {
    $metin = __('Bu form yalnızca masanızdaki QR kod okutularak kullanılabilir.', 'qrms');
    return function_exists('qrm_ceviri_review') ? qrm_ceviri_review($metin) : $metin;
}

/**
 * Geçerli masa oturumunun okunur masa etiketi ("masa-3" → "3", "bahce-2" → "Bahçe 2").
 *
 * @return string Oturum yoksa boş.
 */
function qrm_pro_oturum_masa_etiketi() {
    $oturum = function_exists('qmo_oturum') ? qmo_oturum() : false;
    if (!is_array($oturum) || empty($oturum['masa'])) {
        return '';
    }
    $slug = sanitize_title((string) $oturum['masa']);
    if (preg_match('/^masa-(\d+)$/', $slug, $m)) {
        return $m[1];
    }
    $masa = class_exists('QMO_Masalar') && method_exists('QMO_Masalar', 'bul') ? QMO_Masalar::bul($slug) : null;

    return $masa && !empty($masa->table_name) ? (string) $masa->table_name : $slug;
}

/**
 * Yönetim listelerinde masa metni: yalnız rakamsa başına "Masa" eklenir.
 *
 * @param string $table_no Kayıtlı masa değeri.
 * @return string
 */
function qrm_pro_masa_metni($table_no) {
    $table_no = trim((string) $table_no);

    /* translators: %s: masa numarası. */
    return ctype_digit($table_no) ? sprintf(__('Masa %s', 'qrms'), $table_no) : $table_no;
}

/**
 * Alan listesinde puanlama alanı var mı (yani form bir değerlendirme formu mu)?
 *
 * @param array $fields qrm_cf_get_fields() satırları.
 * @return bool
 */
function qrm_cf_has_rating_field($fields) {
    foreach ((array) $fields as $f) {
        $t = is_object($f) ? $f->field_type : (is_array($f) && isset($f['field_type']) ? $f['field_type'] : '');
        if ($t === 'rating_group' || $t === 'rating') {
            return true;
        }
    }
    return false;
}
