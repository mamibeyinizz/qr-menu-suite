<?php
if (!defined('ABSPATH')) exit;

// 2. YÖNETİM SAYFALARI — KAYIT DEFTERİ, ADRESLER, ESKİ ADRES YÖNLENDİRMELERİ
//
// Suite'e taşınırken modülün kendi "QR Yorumlar" üst menüsü kaldırıldı: sol
// menüde yalnızca "Yorum & Feedback" satırı var, dört ekrana o satırın açtığı
// hub ekranındaki kartlardan gidiliyor. Sayfa kaydının kendisi module.php'de
// yapılır (suite entegrasyonu orada durur); burada yalnızca sayfaların TANIMI,
// adres üretimi ve eski adres haritası vardır.
//
// Sayfa tanımı tek yerde (qrm_pro_admin_pages) durur; sayfa kayıtları, hub
// kartları ve varlık kuyruğunun "bu benim sayfam mı" kontrolü aynı listeden
// beslenir — restoran-menu modülündeki get_subpages() deseninin aynısı.
//
// ÖNEMLİ (v4.2.0'daki 403 hatasının dersi): Bir admin sayfası ASLA `admin_menu`
// sırasında add_submenu_page() ile kaydedilip remove_submenu_page() ile menüden
// çıkarılmamalı. WordPress, admin.php?page=X isteklerinde üst menüyü $submenu
// dizisini tarayarak bulur (get_admin_page_parent()); satır o anda kaldırılmışsa
// parent boş kalır, hook adı hesaplanamaz ve WordPress "bu sayfaya erişmenize
// izin verilmiyor" der. Bu yüzden her satır gerçek bir sayfa olarak kayıtlıdır;
// düzenleyici gibi ara ekranlar ise kayıtlı bir sayfanın görünümüdür (view).
//
// Sayfaların sol menüde GÖRÜNMEMESİ ayrı bir iştir ve suite tarafından, route
// çözüldükten sonra (`admin_head`) yapılır — bkz.
// QRMS_Admin::hide_module_subpages(). Modül burada hiçbir şey gizlemez.

/**
 * Hub ekranındaki kart grupları — başlık sırası burada belirlenir.
 *
 * Kartların hangi başlığın altına gireceği qrm_pro_admin_pages()'teki `group`
 * anahtarından okunur; iki liste tek yerden eşleşsin diye grup anahtarları
 * yalnızca burada tanımlıdır.
 *
 * @return array<string,string> Grup anahtarı => başlık.
 */
function qrm_pro_admin_page_groups() {
    return [
        'yorumlar' => __( 'Yorumlar', 'qrms' ),
        'formlar'  => __( 'Formlar', 'qrms' ),
        'ayarlar'  => __( 'Ayarlar', 'qrms' ),
    ];
}

/**
 * Modülün yönetim sayfaları — tek kaynak.
 *
 * Sıra, hub ekranındaki kart sırasını belirler (grup içinde de aynı sıra).
 * `render` her sayfanın tek callback'idir; `desc` ve `icon` hub kartlarında,
 * `group` ise kartın hangi başlığın altına gireceğinde kullanılır.
 *
 * @return array<string,array{title:string,menu_title:string,render:string,desc:string,icon:string,group:string}>
 */
function qrm_pro_admin_pages() {
    return [
        'qrms-yf-yorumlar' => [
            'title'      => __( 'Tüm Yorumlar', 'qrms' ),
            'menu_title' => __( 'Tüm Yorumlar', 'qrms' ),
            'render'     => 'qrm_pro_admin_dashboard',
            'desc'       => __( 'Gelen değerlendirmeleri okuyun; yayınlayın, yayından kaldırın ya da silin.', 'qrms' ),
            'icon'       => 'dashicons-testimonial',
            'group'      => 'yorumlar',
        ],
        // Ana Yorum Formu ve İletişim Formu artık ayrı sayfa değil; Formlar
        // listesinde silinemez sistem satırları olarak durur (view=edit&system=).
        'qrms-yf-formlar' => [
            'title'      => __( 'Geri Bildirim Formları', 'qrms' ),
            'menu_title' => __( 'Geri Bildirim Formları', 'qrms' ),
            'render'     => 'qrm_cf_admin_forms_page',
            'desc'       => __( 'Kendi oluşturduğunuz formlar.', 'qrms' ),
            'icon'       => 'dashicons-feedback',
            'group'      => 'formlar',
        ],
        'qrms-yf-ayarlar' => [
            'title'      => __( 'Puanlama & Ayarlar', 'qrms' ),
            'menu_title' => __( 'Puanlama & Ayarlar', 'qrms' ),
            'render'     => 'qrm_pro_admin_settings',
            'desc'       => __( 'Puanlama kriterleri, form görünümü, otomatik onay ve spam koruması.', 'qrms' ),
            'icon'       => 'dashicons-admin-settings',
            'group'      => 'ayarlar',
        ],
        'qrms-yf-odul' => [
            'title'      => __( 'Google & Ödüller', 'qrms' ),
            'menu_title' => __( 'Google & Ödüller', 'qrms' ),
            'render'     => 'qrm_reward_admin_page',
            'desc'       => __( 'Google yorum yönlendirmesi, indirim kodu popup\'ı ve kod yönetimi.', 'qrms' ),
            'icon'       => 'dashicons-tickets-alt',
            'group'      => 'ayarlar',
        ],
    ];
}

/**
 * Modülün başlangıç (hub) ekranının slug'ı.
 *
 * Suite'in modül satırı budur; QRMS_Admin bu slug'ı MODULE_PAGE_PREFIX ile
 * üretir, burada tek bir yerden okunur.
 *
 * @return string
 */
function qrm_pro_hub_slug() {
    return class_exists('QRMS_Admin')
        ? QRMS_Admin::get_module_page_slug('yorum-feedback')
        : 'qrms-module-yorum-feedback';
}

/**
 * Modülün bir yönetim sayfasının tam adresi.
 *
 * Bağlantılar TEK yerden üretilir: sayfa slug'ı ile bağlantılar arasında kayma
 * olmasın diye (v4.2.0'daki 403 hatasının kaynağı buydu). Göreli "?page=..."
 * bağlantıları bilinçli olarak kullanılmaz — suite menüsündeki bir sayfadan
 * basıldığında hangi ekrana gittikleri belirsizdi.
 *
 * @param string $slug Sayfa slug'ı (qrm_pro_admin_pages anahtarı) ya da hub slug'ı.
 * @param array  $args Ek sorgu parametreleri.
 * @return string
 */
function qrm_pro_admin_url($slug, $args = []) {
    $args = array_merge(['page' => $slug], $args);
    return admin_url('admin.php?' . http_build_query($args));
}

/**
 * Suite'e taşınmadan önceki sayfa adresine (yer imi, eski link, eski e-posta
 * bildirimi) gelenler yeni adreslerine yönlendirilir.
 *
 * Kanca seçimi önemli: wp-admin/admin.php, menüyü kuran wp-admin/menu.php'yi
 * do_action('admin_init')'ten ÖNCE yükler ve erişim kontrolünü orada yapar. Bu
 * yüzden admin_init çok geç kalır; WordPress'in 403'ten hemen önce tetiklediği
 * admin_page_access_denied kancası kullanılır (henüz çıktı basılmadığı için
 * yönlendirme güvenle yapılabilir).
 */
add_action('admin_page_access_denied', 'qrm_pro_redirect_legacy_pages');
function qrm_pro_redirect_legacy_pages() {
    if (empty($_GET['page'])) return;

    $slug   = sanitize_key($_GET['page']);
    $target = qrm_pro_legacy_page_target($slug, wp_unslash($_GET));
    if ($target === '') return;

    if (class_exists('QRMS_Helpers') && method_exists('QRMS_Helpers', 'legacy_slug_hit')) {
        QRMS_Helpers::legacy_slug_hit($slug);
    }

    wp_safe_redirect($target);
    exit;
}

/**
 * Eski sayfa slug'ının yeni adresi. Bilinmeyen slug için boş string döner.
 *
 * İki kuşak adres birden karşılanır:
 *   - v4.1.x'in ayrı menü maddeleri (qrm-pro-form, qrm-pro-insights, …)
 *   - v4.2.x'in sekmeli tekil sayfaları (qrm-pro-main&tab=insights, …)
 * Sekme/görünüm parametreleri artık ayrı birer sayfa olduğu için, adreste
 * taşınan tab/sub değerleri hedef sayfayı belirlemekte kullanılır. Kaldırılan
 * "Detaylı İçgörüler" ekranının adresleri yorum listesine düşer.
 *
 * Saf fonksiyon: yönlendirme ve exit çağıranın işi, böylece test edilebilir.
 *
 * @param string $page Eski sayfa slug'ı.
 * @param array  $args İstekteki diğer parametreler (tab, sub, view, form_id).
 * @return string Tam admin adresi ya da boş string.
 */
function qrm_pro_legacy_page_target($page, $args = []) {
    $tab     = isset($args['tab']) ? sanitize_key($args['tab']) : '';
    $sub     = isset($args['sub']) ? sanitize_key($args['sub']) : '';
    $view    = isset($args['view']) ? sanitize_key($args['view']) : '';
    $form_id = isset($args['form_id']) ? intval($args['form_id']) : 0;

    switch ($page) {
        // "Detaylı İçgörüler" ekranı kaldırıldı; onun iki eski adresi de yorum
        // listesine düşer — kriter ortalamaları oradaki puan kırılımında zaten
        // görünür ve kullanıcı boş bir 403 yerine çalışan bir ekrana varır.
        case 'qrm-pro-main':
        case 'qrm-pro-insights':
            return qrm_pro_admin_url('qrms-yf-yorumlar');

        // Ayarlar — "Müşteri Bilgileri Formu" sekmesi Formlar düzenleyicisine taşındı.
        case 'qrm-pro-settings':
            return $sub === 'alanlar'
                ? qrm_pro_admin_url('qrms-yf-formlar', ['view' => 'edit', 'system' => 'review'])
                : qrm_pro_admin_url('qrms-yf-ayarlar');

        case 'qrm-pro-form':
        case 'qrms-yf-form-alanlari':
            return qrm_pro_admin_url('qrms-yf-formlar', ['view' => 'edit', 'system' => 'review']);

        case 'qrm-pro-contact':
        case 'qrms-yf-iletisim':
            return qrm_pro_admin_url('qrms-yf-formlar', ['view' => 'edit', 'system' => 'contact']);

        case 'qrm-pro-rewards':
            $reward_args = [];
            if ($tab === 'codes') $reward_args['tab'] = 'codes';
            if ($sub !== '')      $reward_args['sub'] = $sub;
            return qrm_pro_admin_url('qrms-yf-odul', $reward_args);

        // Formlar — sekmeleri ve düzenleyici görünümü kendi sayfasında korunur.
        case 'qrm-forms':
            $form_args = [];
            if ($view === 'edit')        $form_args['view'] = 'edit';
            if ($tab === 'submissions')  $form_args['tab'] = 'submissions';
            if ($form_id > 0)            $form_args['form_id'] = $form_id;
            return qrm_pro_admin_url('qrms-yf-formlar', $form_args);

        case 'qrm-form-edit':
            $form_args = ['view' => 'edit'];
            if ($form_id > 0) $form_args['form_id'] = $form_id;
            return qrm_pro_admin_url('qrms-yf-formlar', $form_args);

        case 'qrm-form-submissions':
            $form_args = ['tab' => 'submissions'];
            if ($form_id > 0) $form_args['form_id'] = $form_id;
            return qrm_pro_admin_url('qrms-yf-formlar', $form_args);
    }

    return '';
}

/**
 * Menü rozetlerinin kaynağı — onay bekleyen yorum, okunmamış form gönderimi ve
 * eksik ödül kurulumu.
 *
 * Tek kaynak: hem sol menüdeki "Yorum & Feedback" satırı hem de hub
 * ekranındaki kartlar buradan beslenir.
 *
 * @return array{bekleyen:int,formlar:int,odul:bool,trend_drop:int}
 */
function qrm_pro_menu_badge_state() {
    // Menü kaydı sırasında her satır için bir kez sorulur; sayaç sorgusu istek
    // başına bir kez çalışsın diye sonuç saklanır.
    static $state = null;
    if ($state !== null) return $state;

    $settings = qrm_pro_get_settings();

    // İkisi de önbellekli sayaçlardır (transient + istek içi memo), yani sol
    // menü her admin sayfasında yeni bir sorgu açmaz.
    $stats = qrm_pro_review_stats();
    $trend = qrm_pro_trend_drop_state();

    $state = [
        'bekleyen'   => (int) $stats['pending'],
        'formlar'    => (int) qrm_cf_unread_total(),
        // Ödül modülü açık ama yapılandırması eksikse (Google linki boş ya da
        // yönlendirme kapalı) popup hiç gösterilmez. Sessizce fark edilmemesin.
        'odul'       => !empty($settings['qrm_reward_enabled']) && !qrm_reward_is_active($settings),
        'trend_drop' => is_array($trend['alerts']) ? count($trend['alerts']) : 0,
    ];

    return $state;
}

/**
 * Modülün sol menüdeki satırına eklenecek rozet HTML'i (yoksa boş string).
 *
 * Ekranların kendi menü satırları kaldırıldığı (sol menü tek seviyeye indi)
 * için rozet modülün TEK satırında toplanır: bekleyen işlerin (onay bekleyen
 * yorum + okunmamış form gönderimi) toplamı, hiçbiri yoksa eksik ödül kurulumu
 * için bir ünlem. Hangi ekranın ilgilendiği hub kartlarındaki rozetlerden
 * okunur.
 *
 * @return string
 */
function qrm_pro_menu_badge() {
    $state = qrm_pro_menu_badge_state();
    $bekleyen = (int) $state['bekleyen'];
    $formlar  = (int) $state['formlar'];
    $toplam   = $bekleyen + $formlar;

    if ($toplam > 0) {
        $parcalar = [];

        if ($bekleyen > 0) {
            /* translators: %d: onay bekleyen yorum sayısı. */
            $parcalar[] = sprintf(_n('%d onay bekleyen yorum', '%d onay bekleyen yorum', $bekleyen, 'qrms'), $bekleyen);
        }
        if ($formlar > 0) {
            /* translators: %d: okunmamış form gönderimi sayısı. */
            $parcalar[] = sprintf(_n('%d okunmamış form gönderimi', '%d okunmamış form gönderimi', $formlar, 'qrms'), $formlar);
        }

        return ' <span class="update-plugins count-' . $toplam . '" title="' . esc_attr(implode(', ', $parcalar)) . '">'
            . '<span class="update-count">' . $toplam . '</span></span>';
    }

    if ($state['odul']) {
        return ' <span class="update-plugins count-1" title="'
            . esc_attr__('Ödül popup modülü açık ama Google Yorum Linki/yönlendirme eksik', 'qrms') . '">'
            . '<span class="update-count">!</span></span>';
    }

    $trend_drop = isset($state['trend_drop']) ? (int) $state['trend_drop'] : 0;
    if ($trend_drop > 0) {
        return ' <span class="update-plugins count-' . $trend_drop . '" title="'
            . esc_attr__('Kriter puanında düşüş uyarısı — Rapor sekmesine bakın', 'qrms') . '">'
            . '<span class="update-count">' . esc_html(number_format_i18n($trend_drop)) . '</span></span>';
    }

    return '';
}

/* -------------------------------------------------------------------------
 * ŞEMA (İNDEKS) GÜNCELLEMESİNİN YÖNETİCİYE BİLDİRİLMESİ
 *
 * Güncelleme admin_init'te kendiliğinden çalışır (bkz. qr-menu-reviews.php);
 * burada yalnızca sonucu bildirilir. Başarısızsa — en sık sebebi veritabanı
 * kullanıcısının ALTER yetkisinin olmamasıdır — yönetici sessizce yavaş bir
 * siteyle baş başa kalmasın diye kalıcı bir uyarı ve elle tetikleme butonu
 * gösterilir.
 * ---------------------------------------------------------------------- */

add_action('admin_notices', 'qrm_pro_schema_notice');
/**
 * Şema güncellemesinin sonucunu bildirir.
 *
 * @return void
 */
function qrm_pro_schema_notice() {
    if (!current_user_can('manage_options')) return;

    // Suite'in kendi ekranları dışında hiçbir yerde görünmez (lisans
    // uyarısındaki davranışın aynısı) — panelin tamamını kirletmez.
    if (!class_exists('QRMS_Admin') || !QRMS_Admin::is_plugin_screen()) return;

    $sonuc = get_transient(QRM_PRO_SCHEMA_NOTICE);

    if ($sonuc === 'ok') {
        delete_transient(QRM_PRO_SCHEMA_NOTICE);
        echo '<div class="notice notice-success is-dismissible"><p>'
            . '<strong>Yorum veritabanı şeması güncellendi.</strong> '
            . 'Yorum listesi ve puan ortalamaları için eksik olan indeksler oluşturuldu; '
            . 'bu sorgular artık tablonun tamamını taramıyor.'
            . '</p></div>';
        return;
    }

    if (!qrm_pro_schema_pending()) return;

    // Buraya düşüyorsa güncelleme denendi ve başarısız oldu (ya da yetki yoktu).
    if ($sonuc === 'hata') delete_transient(QRM_PRO_SCHEMA_NOTICE);
    ?>
    <div class="notice notice-warning">
        <p>
            <strong>Yorum tablosunda eksik veritabanı indeksleri var.</strong>
            İndeksler olmadan yorum listesi ve puan ortalamaları her sorguda tablonun
            tamamını tarar; yorum sayısı arttıkça sayfalar belirgin şekilde yavaşlar.
        </p>
        <?php if ($sonuc === 'hata'): ?>
            <p>
                Otomatik oluşturma denendi ama <strong>başarısız oldu</strong>. En sık sebebi,
                veritabanı kullanıcısının <code>ALTER</code> yetkisinin olmamasıdır — hosting
                sağlayıcınızdan bu yetkiyi isteyip aşağıdaki butonla tekrar deneyebilirsiniz.
            </p>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="qrm_pro_schema_upgrade">
            <?php wp_nonce_field('qrm_pro_schema_upgrade'); ?>
            <p>
                <button type="submit" class="button button-primary">Eksik indeksleri şimdi oluştur</button>
            </p>
        </form>
    </div>
    <?php
}

add_action('admin_post_qrm_pro_schema_upgrade', 'qrm_pro_schema_upgrade_handler');
/**
 * "Eksik indeksleri şimdi oluştur" butonunun işleyicisi.
 *
 * @return void
 */
function qrm_pro_schema_upgrade_handler() {
    if (!current_user_can('manage_options')) {
        wp_die('Bu işlem için yetkiniz yok.');
    }

    check_admin_referer('qrm_pro_schema_upgrade');

    set_transient(
        QRM_PRO_SCHEMA_NOTICE,
        qrm_pro_schema_upgrade() ? 'ok' : 'hata',
        5 * MINUTE_IN_SECONDS
    );

    // Nereden tetiklendiyse oraya dön; referer yoksa modülün hub'ına.
    wp_safe_redirect(wp_get_referer() ?: qrm_pro_admin_url('qrms-yf-yorumlar'));
    exit;
}


/**
 * Üst çubukta "Kod Doğrula": müşterinin e-postayla gelen indirim kodunu
 * (Kasa Doğrulama ekranı) her yönetim sayfasından tek dokunuşla sorgulatır.
 */
add_action('qrms_panel_header_actions', 'qrm_reward_header_kod_dogrula');
function qrm_reward_header_kod_dogrula() {
    if (!function_exists('qrm_reward_is_active') || !defined('QRM_REWARD_CAP')) {
        return;
    }
    if (!current_user_can(QRM_REWARD_CAP) && !current_user_can('manage_options')) {
        return;
    }
    $url = qrm_pro_admin_url('qrms-yf-odul', ['view' => 'kasa']);
    ?>
    <a class="qrms-shell__action" href="<?php echo esc_url($url); ?>" title="<?php esc_attr_e('İndirim kodunu doğrula', 'qrms'); ?>">
        <span class="dashicons dashicons-tickets-alt" aria-hidden="true"></span>
        <span class="qrms-shell__action-label"><?php esc_html_e('Kod Doğrula', 'qrms'); ?></span>
        <span class="screen-reader-text"><?php esc_html_e('İndirim kodunu doğrula', 'qrms'); ?></span>
    </a>
    <?php
}
