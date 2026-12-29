<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Bir `_elementor_data` JSON'unda etiket doğrudan mı yoksa Elementor'un
 * "Global Widget" / "Şablon Ekle" (Insert Template) referansı üzerinden mi
 * geçiyor arar.
 *
 * b04d185'teki düz `strpos()` kontrolleri yalnızca widget/kısa kod JSON'u
 * sayfanın KENDİ verisine GÖMÜLÜYSE eşleşir. Elementor'da bir widget/bölüm
 * "Global" olarak kaydedilip yeniden kullanıldığında veya "Şablon Ekle"
 * widget'ıyla başka bir Elementor Library şablonuna referans verildiğinde,
 * sayfanın verisinde widget'ın kendisi DEĞİL yalnızca bir şablon ID
 * referansı durur; gerçek içerik o ID'nin KENDİ `_elementor_data`'sındadır.
 *
 * VARSAYIM (gerçek Elementor Pro ortamında doğrulanmadı): bu referanslar
 * JSON içinde "template_id" / "templateID" / "templateId" anahtarlarından
 * biriyle sayısal bir ID olarak durur. Bu, Elementor'un genel "Şablon Ekle"
 * widget'ı ve global widget/bölüm mekanizması için bilinen, yaygın
 * isimlendirmedir; ancak sürüme göre farklılaşabilir. Anahtar hiç
 * eşleşmezse fonksiyon güvenle `false` döner — davranış b04d185'teki düz
 * metin taramasına geri düşer, hiçbir şey kırılmaz.
 *
 * Güvenlik önlemleri:
 * - `$stack`: geçerli çağrı zincirindeki ID'leri tutar; bir ID kendi
 *   zincirinde tekrar görünürse (A→B→A) o dal sessizce atlanır (döngü
 *   koruması).
 * - `$depth`: 3 seviyeden sonra iniş durur (savunma amaçlı ikinci sınır).
 * - `static $cache`: aynı şablon ID'sinin `_elementor_data`'sı istek
 *   boyunca yalnızca BİR kez `get_post_meta()` ile okunur; sonraki tüm
 *   çağrılar (farklı kısa kod etiketleri dahil) önbellekten okur.
 *
 * Bu fonksiyon yalnızca sayfanın/şablonun KENDİ verisinde bulduğu ID'leri
 * çözer; hiçbir zaman tüm `elementor_library` kayıtlarını taramaz.
 *
 * @param string     $tag   Aranan kısa kod/widget etiketi.
 * @param string     $data  Taranacak ham `_elementor_data` JSON metni.
 * @param array<int> $stack Geçerli çağrı zincirindeki şablon ID'leri (döngü koruması).
 * @param int        $depth Geçerli derinlik.
 * @return bool
 */
if ( ! function_exists( 'rma_elementor_data_contains' ) ) {
    function rma_elementor_data_contains( $tag, $data, array $stack = array(), $depth = 0 ) {
        static $cache = array();

        if ( ! is_string( $data ) || '' === $data ) {
            return false;
        }

        if ( false !== strpos( $data, $tag ) ) {
            return true;
        }

        if ( $depth >= 3 ) {
            return false;
        }

        if ( ! preg_match_all( '/"template(?:_id|ID|Id)"\s*:\s*"?(\d+)"?/', $data, $matches ) ) {
            return false;
        }

        foreach ( array_unique( $matches[1] ) as $template_id ) {
            $template_id = (int) $template_id;

            if ( $template_id <= 0 || in_array( $template_id, $stack, true ) ) {
                continue;
            }

            if ( ! array_key_exists( $template_id, $cache ) ) {
                $raw = get_post_meta( $template_id, '_elementor_data', true );
                $cache[ $template_id ] = ( is_string( $raw ) && '' !== $raw ) ? $raw : false;
            }

            $referenced_data = $cache[ $template_id ];

            if ( false === $referenced_data ) {
                continue;
            }

            if ( rma_elementor_data_contains( $tag, $referenced_data, array_merge( $stack, array( $template_id ) ), $depth + 1 ) ) {
                return true;
            }
        }

        return false;
    }
}

trait RMA_Frontend_Trait {

    private $assets_loaded = false;

    /**
     * Eklenti varlıkları bu istekte gerekli mi?
     *
     * PERF: Karar istek başına bir kez verilir. Elementor verisi (çok büyük
     * bir JSON meta alanı olabilir) yalnızca Elementor gerçekten yüklüyse
     * okunur — Elementor kullanmayan sitelerde bu meta hiç çekilmez.
     */
    private function should_load_assets() {
        if ( isset( $this->rma_memo['should_load_assets'] ) ) {
            return $this->rma_memo['should_load_assets'];
        }

        $result = false;
        $post   = get_post();

        if ( $post instanceof WP_Post ) {
            if ( has_shortcode( $post->post_content, 'restaurant_menu' )
                || has_shortcode( $post->post_content, 'rma_qr_notice' ) ) {
                $result = true;
            } elseif ( did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' ) ) {
                $elementor_data = get_post_meta( $post->ID, '_elementor_data', true );
                if ( $elementor_data && rma_elementor_data_contains( 'rma_menu_widget', $elementor_data ) ) {
                    $result = true;
                }
            }
        }

        // $post'un kendi içeriği/Elementor verisi boş kalabilir: widget bir
        // Elementor Pro Theme Builder şablonunda (header/footer/tekil/arşiv)
        // kullanılıyorsa, o veri $post->ID'de değil şablonun KENDİ post'unda
        // durur. Bu dal yalnızca gerekince (önceki kontrol bulamadıysa) ve
        // yalnızca Elementor yüklüyse çalışır; Elementor Pro yoksa veya API
        // beklenenden farklıysa theme_builder_has_menu_widget() sessizce
        // false döner ve mevcut "yedek enqueue" (shortcode_menu vb.) devreye
        // girer — davranış hiçbir zaman kırılmaz, yalnızca genişler.
        if ( ! $result && ( did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' ) ) ) {
            $result = $this->theme_builder_has_menu_widget();
        }

        $this->rma_memo['should_load_assets'] = $result;
        return $result;
    }

    /**
     * Elementor Pro Theme Builder şablonlarından biri (header/footer/tekil/
     * arşiv/arama/404) menü widget'ını içeriyor mu?
     *
     * `get_post_meta( $post->ID, '_elementor_data' )` yalnızca GÜNCEL
     * yazının kendi verisine bakar; widget site geneli bir Theme Builder
     * şablonundaysa (ayrı bir post) bu yoldan hiç görünmez — bu da FOUC'un
     * asıl nedenidir (bkz. analiz raporu). Elementor Pro API'sine
     * class_exists()/method_exists() ile temkinli erişilir; herhangi bir
     * katman eksikse, sürüm uyuşmazlığı varsa veya bir istisna oluşursa
     * sessizce false döner.
     *
     * @return bool
     */
    private function theme_builder_has_menu_widget() {
        if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
            return false;
        }

        try {
            $module = \ElementorPro\Modules\ThemeBuilder\Module::instance();

            if ( ! $module || ! method_exists( $module, 'get_conditions_manager' ) ) {
                return false;
            }

            $manager = $module->get_conditions_manager();

            if ( ! $manager || ! method_exists( $manager, 'get_documents_for_location' ) ) {
                return false;
            }

            foreach ( array( 'header', 'footer', 'single', 'archive', 'search-results', '404' ) as $location ) {
                $documents = $manager->get_documents_for_location( $location );

                if ( empty( $documents ) ) {
                    continue;
                }

                foreach ( (array) $documents as $document ) {
                    $doc_id = ( is_object( $document ) && method_exists( $document, 'get_main_id' ) )
                        ? (int) $document->get_main_id()
                        : ( is_numeric( $document ) ? (int) $document : 0 );

                    if ( ! $doc_id ) {
                        continue;
                    }

                    $data = get_post_meta( $doc_id, '_elementor_data', true );
                    if ( rma_elementor_data_contains( 'rma_menu_widget', $data ) ) {
                        return true;
                    }
                }
            }
        } catch ( \Exception $e ) {
            return false;
        } catch ( \Error $e ) {
            return false;
        }

        return false;
    }

    public function frontend_scripts_styles() {
        if ( ! $this->should_load_assets() ) return;
        $this->enqueue_frontend_assets();
    }

    /**
     * Eklentiyle gelen Plus Jakarta Sans (OFL, değişken 300–800; latin + latin-ext).
     *
     * @return string
     */
    private function yerel_yazi_tipi_css() {
        $alt = array(
            'latin'     => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
            'latin-ext' => 'U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C4,U+2113,U+2C60-2C7F,U+A720-A7FF',
        );
        $css = '';
        foreach ( $alt as $ad => $aralik ) {
            $css .= "@font-face{font-family:'Plus Jakarta Sans';font-style:normal;font-weight:300 800;font-display:swap;"
                . 'src:url(' . esc_url_raw( RMA_PLUGIN_URL . 'assets/fonts/plus-jakarta-sans-' . $ad . '.woff2' ) . ") format('woff2');"
                . 'unicode-range:' . $aralik . '}';
        }
        return $css;
    }

    public function enqueue_frontend_assets() {
        if ( $this->assets_loaded ) return;
        $this->assets_loaded = true;

        if ( function_exists( 'qmo_varliklari_kaydet' ) ) {
            qmo_varliklari_kaydet();
        }

        wp_register_style( 'rma-style', RMA_PLUGIN_URL . 'assets/css/rma-frontend.css', [ 'qmo-floating-layers' ], $this->asset_version( 'assets/css/rma-frontend.css' ) );
        wp_enqueue_style( 'rma-style' );

        // Kayar kategori navigasyonu ayrı bir dosyada: admin'deki canlı
        // önizleme de aynı dosyayı yükler, böylece iki taraf tek kaynaktan
        // beslenir. Görünüm --rma-nav-* değişkenleriyle sürüldüğü ve bu
        // değişkenler :root'ta tanımlandığı için yükleme sırası fark etmez.
        wp_enqueue_style(
            'rma-nav',
            RMA_PLUGIN_URL . 'assets/css/rma-nav.css',
            [ 'rma-style' ],
            $this->asset_version( 'assets/css/rma-nav.css' )
        );

        $c  = $this->get_color_settings();
        $t  = $this->get_typo_settings();
        $nd = $this->get_nav_design_settings();
        // Aktif sekme yazısı zeminin parlaklığına göre (koyu vurguda siyah yazı 2.6:1 kalıyordu).
        $nav_active_text = '#0a0a0a';
        if ( preg_match( '/^#([0-9a-f]{6})$/i', (string) $nd['active'], $m ) ) {
            $lum = 0;
            foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $w ) {
                $ch   = hexdec( substr( $m[1], $i * 2, 2 ) ) / 255;
                $lum += $w * ( $ch <= 0.03928 ? $ch / 12.92 : pow( ( $ch + 0.055 ) / 1.055, 2.4 ) );
            }
            $nav_active_text = ( 1.05 / ( $lum + 0.05 ) ) > ( ( $lum + 0.05 ) / 0.0503 ) ? '#ffffff' : '#0a0a0a';
        }

        $active_indicator_css = $this->get_nav_indicator_css( $nd['active_indicator'] );

        $sticky_css = '';
        if ( $nd['sticky'] === '1' ) {
            /*
             * Bulanıklık nav'ın KENDİSİNE değil, JS'in eklediği .rma-nav-blur
             * kardeş katmanına uygulanır. Kaydırılan (overflow-x:auto) bir
             * öğedeki backdrop-filter iOS'ta içindeki butonları da bulanıklaştırıp
             * siliyordu. Bulanıklık kapalıysa katmanın stili hiç basılmaz.
             */
            $blur_css = $nd['blur'] === '1'
                ? "
.rma-nav-blur {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    height: var(--rma-nav-h);
    z-index: 89;
    pointer-events: none;
    backdrop-filter: blur(20px) saturate(200%);
    -webkit-backdrop-filter: blur(20px) saturate(200%);
}
.rma-nav-blur.is-sticky { display: block; }"
                : '';
            $sticky_css = "
.rma-nav.is-sticky {
    position: fixed !important;
    top: 0 !important;
    left: 0 !important;
    right: 0 !important;
    width: 100% !important;
    max-width: 100% !important;
    background: var(--rma-nav-bg) !important;
    border-bottom: 1px solid var(--rma-nav-border);
    box-shadow: 0 4px 28px rgba(0,0,0,0.55), 0 2px 0 var(--rma-nav-active) !important;
    z-index: 90 !important;
}
body.admin-bar .rma-nav.is-sticky,
body.admin-bar .rma-nav-blur { top: 32px !important; }
@media (max-width: 782px) {
    body.admin-bar .rma-nav.is-sticky,
    body.admin-bar .rma-nav-blur { top: 46px !important; }
}
@media (max-width: 600px) {
    body.admin-bar .rma-nav.is-sticky,
    body.admin-bar .rma-nav-blur { top: 0 !important; }
}{$blur_css}";
        }

        $fonts_needed    = array_unique( [ $t['heading_font'], $t['body_font'], $t['price_font'] ] );
        $google_font_map = [
            'Plus Jakarta Sans'  => 'Plus+Jakarta+Sans:wght@300;400;500;600;700;800',
            'Nunito'             => 'Nunito:wght@300;400;600;700;800',
            'Nunito Sans'        => 'Nunito+Sans:wght@300;400;600;700;800',
            'Inter'              => 'Inter:wght@300;400;500;600;700',
            'Cormorant Garamond' => 'Cormorant+Garamond:ital,wght@0,400;0,600;0,700;1,400',
            'DM Sans'            => 'DM+Sans:wght@300;400;500;600',
            'Playfair Display'   => 'Playfair+Display:ital,wght@0,400;0,600;1,400',
            'Lato'               => 'Lato:wght@300;400;700',
            'Montserrat'         => 'Montserrat:wght@300;400;600;700',
            'Raleway'            => 'Raleway:wght@300;400;600;700',
            'Open Sans'          => 'Open+Sans:wght@300;400;600',
            'Roboto'             => 'Roboto:wght@300;400;500;700',
            'Merriweather'       => 'Merriweather:ital,wght@0,400;0,700;1,400',
            'Poppins'            => 'Poppins:wght@300;400;500;600;700',
        ];
        $families = [];
        foreach ( $fonts_needed as $fn ) {
            // Varsayılan aile eklentiyle gelir: üçüncü taraf bağlantısı ve CSS isteği olmaz.
            if ( 'Plus Jakarta Sans' === $fn ) {
                wp_add_inline_style( 'rma-style', $this->yerel_yazi_tipi_css() );
                continue;
            }
            if ( isset( $google_font_map[ $fn ] ) ) $families[] = $google_font_map[ $fn ];
        }
        if ( ! empty( $families ) ) {
            wp_enqueue_style( 'rma-fonts', 'https://fonts.googleapis.com/css2?' . implode( '&', array_map( fn( $f ) => 'family=' . $f, array_unique( $families ) ) ) . '&display=swap', [], null );

            // Google Fonts, render'ı bloklayan ayrı bir host'a bağlanır.
            // preconnect ile DNS + TLS el sıkışması stil dosyası istenmeden
            // önce başlar; ilk yazı gösterimi belirgin biçimde erkene alınır.
            add_filter( 'wp_resource_hints', [ $this, 'font_resource_hints' ], 10, 2 );
        }

        /*
         * "Kategori Başlığı Rengi" (renk ayarı) ile "Başlık Rengi" (tipografi
         * ayarı) aynı öğeyi hedefliyor. CSS tarafında zincir şöyle kuruldu:
         *     color: var(--rma-section-title, var(--rma-heading-color))
         * Bu zincirin çalışabilmesi için --rma-section-title yalnızca
         * restoran sahibi varsayılandan FARKLI bir değer seçtiyse basılır;
         * aksi halde tanımsız bırakılıp tipografi ayarının yürürlükte kalması
         * sağlanır. (Daha önce token basılıyor ama CSS'te hiç okunmuyordu —
         * yani renk ayarının ön yüzde hiçbir etkisi yoktu.)
         */
        $color_defaults    = $this->get_color_defaults();
        $section_title_var = ( $c['section_title'] !== $color_defaults['section_title'] )
            ? "    --rma-section-title:   {$c['section_title']};\n"
            : '';

        $css_dynamic = "
:root {
    --rma-bg:              {$c['bg']};
    --rma-card:            {$c['card']};
    --rma-text:            {$c['text']};
    --rma-border:          {$c['border']};
    --rma-accent:          {$c['accent']};
    --rma-accent-dim:      color-mix(in srgb,{$c['accent']} 40%,transparent);
    --rma-desc:            {$c['desc']};
    --rma-toolbar-bg:      {$c['toolbar_bg']};
    --rma-modal-bg:        {$c['modal_bg']};
    --rma-filter-btn-border: {$c['filter_btn_border']};
    --rma-filter-btn-text:   {$c['filter_btn_text']};
{$section_title_var}    --rma-radius:          14px;
    --rma-gold-glow:       0 0 18px color-mix(in srgb,{$c['accent']} 35%,transparent);
    --rma-shadow:          0 8px 32px rgba(0,0,0,0.45);
    --rma-font-display:    '{$t['heading_font']}',system-ui,sans-serif;
    --rma-font-body:       '{$t['body_font']}',system-ui,sans-serif;
    --rma-font-price:      '{$t['price_font']}',system-ui,sans-serif;

    --rma-nav-bg:          {$nd['bg']};
    --rma-nav-text:        {$nd['text']};
    --rma-nav-active:      {$nd['active']};
    --rma-nav-active-text: {$nav_active_text};
    --rma-nav-border:      {$nd['border_color']};
    --rma-nav-pt:          {$nd['padding_top']}px;
    --rma-nav-pb:          {$nd['padding_bottom']}px;
    --rma-nav-btn-ph:      {$nd['btn_padding_h']}px;
    --rma-nav-btn-pv:      {$nd['btn_padding_v']}px;
    --rma-nav-btn-gap:     {$nd['btn_spacing']}px;
    --rma-nav-font-size:   {$nd['font_size']}rem;
    --rma-nav-font-weight: {$nd['font_weight']};
    --rma-nav-h:           52px;

    --rma-heading-size:    {$t['heading_size']}rem;
    --rma-heading-weight:  {$t['heading_weight']};
    --rma-heading-style:   {$t['heading_style']};
    --rma-heading-color:   {$t['heading_color']};
    --rma-body-size:       {$t['body_size']}rem;
    --rma-body-weight:     {$t['body_weight']};
    --rma-body-color:      {$t['body_color']};
    --rma-desc-size:       {$t['desc_size']}rem;
    --rma-desc-color:      {$t['desc_color']};
    --rma-price-size:      {$t['price_size']}rem;
    --rma-price-color:     {$t['price_color']};
    --rma-modal-title-size:{$t['modal_title_size']}rem;
}
{$sticky_css}
{$active_indicator_css}
";

        wp_add_inline_style( 'rma-style', $css_dynamic );

        // PERF: Frontend script'i artık saf vanilla JS — jQuery bağımlılığı
        // kaldırıldı. Menü sayfasında jQuery'yi başka hiçbir bileşen
        // istemiyorsa ~90 KB'lık indirme + ayrıştırma maliyeti tamamen düşer.
        // 'defer' stratejisi ile script HTML ayrıştırmasını da bloklamaz
        // (WP 6.3+; eski sürümlerde dizi "footer" olarak yorumlanır ve
        // davranış eskisiyle aynı kalır).
        wp_register_script(
            'rma-script',
            RMA_PLUGIN_URL . 'assets/js/rma-frontend.js',
            [],
            $this->asset_version( 'assets/js/rma-frontend.js' ),
            [
                'strategy'  => 'defer',
                'in_footer' => true,
            ]
        );
        wp_enqueue_script( 'rma-script' );

        $ajax_url       = admin_url( 'admin-ajax.php' );
        $nonce          = wp_create_nonce( 'rma_ajax_nonce' );
        $suggest_config = $this->get_suggestion_config();
        $suggest_json   = wp_json_encode( $suggest_config );
        $sticky_enabled = ( $nd['sticky'] === '1' ) ? 'true' : 'false';

        // Yalnızca JS'te basılan metinler ve aktif dil. Sunucudan geçmedikleri
        // için çeviri tablosuna buradan köprüleniyor; çeviri eklentisi yoksa
        // t() orijinal Türkçeyi döndürür ve davranış değişmez.
        $i18n_json = wp_json_encode( [
            'suggestions' => $this->t( 'Öneriler' ),
            'empty'       => $this->t( 'Ürün bulunamadı.' ),
            'loadError'   => $this->t( 'Yükleme hatası oluştu. Lütfen sayfayı yenileyin.' ),
            'reloading'   => $this->t( 'Sayfa yenileniyor…' ),
            'searchFound' => $this->t( '%d ürün bulundu' ),
            'searchNone'  => $this->t( 'Sonuç bulunamadı' ),
            'lang'        => $this->current_lang(),
            // Aktif filtre chip'leri ve boş durum — yalnızca JS'te basılır.
            'clearAll'    => $this->t( 'Tümünü temizle' ),
            'removeChip'  => $this->t( 'Filtreyi kaldır' ),
            'calRange'    => $this->t( 'Kalori' ),
            'priceRange'  => $this->t( 'Fiyat' ),
            'rangeUpTo'   => $this->t( 'en çok' ),
            'rangeFrom'   => $this->t( 'en az' ),
        ] );

        // Chip etiketleri: anahtar => çevrilmiş ad. Kayıt defteri (RMA_Filtre)
        // ile panel ve chip'ler aynı kaynaktan beslenir; JS'te ikinci bir
        // etiket listesi tutulmaz.
        $filter_labels = [];
        foreach ( RMA_Filtre::ozellik_kartlari() as $key => $card ) {
            $filter_labels[ $key ] = $this->t( $card['label'] );
        }
        foreach ( $this->get_allergen_definitions() as $slug => $def ) {
            $filter_labels[ 'allergen_' . $slug ] = $this->t_allergen_label( $slug, $def['label'] );
        }
        $filter_labels_json = wp_json_encode( $filter_labels );

        // Değişken adları geriye dönük uyumluluk için korunuyor: özel
        // temalar/parçacıklar bu global'lere dokunuyor olabilir.
        $js_dynamic = <<<JSCODE
var AJAX_URL    = '{$ajax_url}';
var NONCE       = '{$nonce}';
var SUGGEST_CFG = {$suggest_json};
var STICKY_ON   = {$sticky_enabled};
var RMA_I18N    = {$i18n_json};
var RMA_FILTER_LABELS = {$filter_labels_json};
JSCODE;

        wp_add_inline_script( 'rma-script', $js_dynamic, 'before' );
    }

    /**
     * Google Fonts için preconnect ipuçları.
     *
     * @param array  $urls
     * @param string $relation_type
     * @return array
     */
    public function font_resource_hints( $urls, $relation_type ) {
        if ( 'preconnect' !== $relation_type ) return $urls;

        $urls[] = [ 'href' => 'https://fonts.googleapis.com' ];
        $urls[] = [ 'href' => 'https://fonts.gstatic.com', 'crossorigin' => 'anonymous' ];

        return $urls;
    }

    public function shortcode_qr_notice( $atts ) {
        $this->enqueue_frontend_assets();
        $a = shortcode_atts( [ 'style' => 'inline' ], $atts );
        $text = $this->t( 'Bu bilgilere karekod ile ulaşabilirsiniz. Karekod kullanamayan tüketiciler talep ederse bilgi kendilerine ayrıca sunulur.' );
        if ( $a['style'] === 'banner' ) {
            return '<div class="rma-qr-notice rma-qr-notice-banner"><span class="rma-qr-notice-icon">📱</span><span>' . esc_html( $text ) . '</span></div>';
        }
        return '<p class="rma-qr-notice">' . esc_html( $text ) . '</p>';
    }

    public function shortcode_menu( $atts ) {
        // Yedek enqueue: wp_enqueue_scripts anında tespit edilemeyen
        // durumlar için (tema builder, arşiv, dinamik render).
        $this->enqueue_frontend_assets();

        $a           = shortcode_atts( [ 'show_search' => 'yes' ], $atts );
        $show_search = $a['show_search'] !== 'no';

        // İlk menü sayfayla birlikte gelir; betik onu devralır ve arka planda tazeler.
        $ilk      = $this->ilk_menu_payload();
        $ilk_var  = ! empty( $ilk['bulunan'] ) && ! empty( $ilk['html'] );
        // İlk ekrandaki kart görselleri geciktirilmez (LCP).
        $ilk_html = $ilk_var ? preg_replace( '/ loading="lazy"/', ' loading="eager"', $ilk['html'], 3 ) : '';

        ob_start(); ?>
<div class="rma-wrap">

    <div class="rma-toolbar"<?php echo $show_search ? '' : ' style="justify-content:flex-end;"'; ?>>
        <?php if ( $show_search ) : ?>
        <form class="rma-search-wrap" role="search" action="#" onsubmit="return false;">
            <svg class="rma-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <input type="search" id="rma-search" class="rma-search-input" placeholder="<?php echo esc_attr( $this->t( 'Ürün ara…' ) ); ?>" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" enterkeyhint="search" inputmode="search" maxlength="60" aria-label="<?php echo esc_attr( $this->t( 'Menüde ara' ) ); ?>" aria-describedby="rma-search-durum">
            <button type="button" class="rma-search-clear" id="rma-search-clear" hidden aria-label="<?php echo esc_attr( $this->t( 'Aramayı temizle' ) ); ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
            <p class="rma-sr-only" id="rma-search-durum" role="status" aria-live="polite"></p>
        </form>
        <?php endif; ?>
        <button id="rma-filter-trigger" class="rma-filter-trigger" type="button" aria-haspopup="dialog" aria-expanded="false" aria-controls="rma-panel-sheet" aria-label="<?php echo esc_attr( $this->t( 'Filtrele ve Sırala' ) ); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
            </svg>
            <span class="rma-filter-trigger-label"><?php echo esc_html( $this->t( 'Filtrele' ) ); ?></span>
            <span id="rma-filter-badge" class="rma-filter-badge" aria-live="polite">0</span>
        </button>
    </div>

    <?php // Aktif filtre chip'leri — istemcide basılır, boşken gizli kalır. ?>
    <div id="rma-active-chips" class="rma-active-chips" role="status" aria-live="polite" hidden></div>

    <?php
    /*
     * role="tablist" BİLİNÇLİ OLARAK KALDIRILDI.
     *
     * Butonlar sekme değil, sayfa içi atlama bağlantısıdır: rma-frontend.js
     * tıklamada ilgili bölüme kaydırır (scrollToSection), bir tab panelini
     * göstermez/gizlemez. Gerçek tab semantiği için role="tab" +
     * aria-selected + aria-controls + ok tuşlarıyla dolaşım (roving
     * tabindex) gerekirdi; bunların hiçbiri yok. Rolü yerinde bırakmak
     * ekran okuyucuya "içinde hiç sekme olmayan sekme listesi" duyuruyor ve
     * <nav> landmark'ını da yutuyordu. Kaldırılınca öğe doğal
     * "gezinme" landmark'ına döner; aktif kategori aria-current ile
     * bildirilir (bkz. setActiveBtn).
     */
    ?>
    <div class="rma-nav-wrapper">
        <nav class="rma-nav" id="rma-nav" aria-label="<?php echo esc_attr( $this->t( 'Menü kategorileri' ) ); ?>"><?php
            if ( $ilk_var ) {
                echo $this->ilk_menu_nav( $ilk ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- içeride kaçırılır.
            }
        ?></nav>
    </div>

    <?php
    /*
     * role="main" KALDIRILDI: kısa kod bir sayfa şablonunun içine gömülür ve
     * sayfada zaten bir <main> bulunur. İkinci bir "main" landmark'ı ekran
     * okuyucuda yinelenen/çakışan bölge olarak duyuruluyordu. Kaldırmak
     * yalnızca semantiği düzeltir; hiçbir CSS/JS bu role'e bağlı değildir.
     */
    ?>
    <div class="rma-content" id="rma-content"<?php echo $ilk_var ? ' data-ozet="' . esc_attr( $this->menu_ozeti( $ilk ) ) . '"' : ''; ?>><?php
        echo $ilk_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- AJAX yanıtıyla aynı, kart şablonunda kaçırılmış HTML.
    ?></div>
    <div class="rma-loader" id="rma-loader" aria-live="polite" aria-label="<?php echo esc_attr( $this->t( 'Yükleniyor' ) ); ?>"><?php echo esc_html( $this->t( 'Menü yükleniyor' ) ); ?></div>

</div>

<div id="rma-panel-overlay" class="rma-panel-overlay" aria-hidden="true"></div>

<div id="rma-panel-sheet" class="rma-panel-sheet" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $this->t( 'Filtrele ve Sırala' ) ); ?>">
    <div class="rma-panel-header">
        <div class="rma-panel-title">
            <span class="rma-panel-title-dot"></span>
            <?php echo esc_html( $this->t( 'Filtrele & Sırala' ) ); ?>
        </div>
        <button id="rma-panel-close" class="rma-panel-close" aria-label="<?php echo esc_attr( $this->t( 'Kapat' ) ); ?>" type="button">&#x2715;</button>
    </div>

    <div class="rma-panel-body">
        <div class="rma-panel-section">
            <div class="rma-panel-section-label"><?php echo esc_html( $this->t( 'Sırala' ) ); ?></div>
            <div class="rma-sort-pills">
                <?php foreach ( RMA_Filtre::siralama_secenekleri() as $value => $pill ) : ?>
                <label class="rma-sort-pill<?php echo '' === $value ? ' selected' : ''; ?>" data-value="<?php echo esc_attr( $value ); ?>">
                    <input type="radio" name="rma_sort_panel" value="<?php echo esc_attr( $value ); ?>"<?php echo '' === $value ? ' checked' : ''; ?>>
                    <span class="rma-sort-pill-check" aria-hidden="true">✓</span>
                    <span class="rma-sort-pill-icon"><?php echo RMA_Filtre_Ikon::svg( $pill['icon'] ); ?></span>
                    <span class="rma-sort-pill-name"><?php echo esc_html( $this->t( $pill['label'] ) ); ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <?php
        /**
         * Kart bölümleri tek bir yardımcıdan basılır.
         *
         * @param string $label Bölüm başlığı (çevrilmiş).
         * @param array  $cards data-value => [icon, label] listesi.
         */
        $render_cards = function ( $label, array $cards ) {
            if ( ! $cards ) {
                return;
            }
            ?>
        <div class="rma-panel-section">
            <div class="rma-panel-section-label"><?php echo esc_html( $label ); ?></div>
            <div class="rma-filter-cards">
                <?php foreach ( $cards as $value => $card ) : ?>
                <label class="rma-filter-card" data-value="<?php echo esc_attr( $value ); ?>">
                    <input type="checkbox" value="<?php echo esc_attr( $value ); ?>">
                    <span class="rma-filter-card-tick" aria-hidden="true">✓</span>
                    <span class="rma-filter-card-icon" aria-hidden="true"><?php echo RMA_Filtre_Ikon::svg( $card['icon'] ); ?></span>
                    <span class="rma-filter-card-name"><?php echo esc_html( $card['label'] ); ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
            <?php
        };

        $allergen_cards = [];
        foreach ( RMA_Filtre::alerjen_kartlari( $this->get_allergen_definitions() ) as $value => $card ) {
            $slug = substr( $value, strlen( 'allergen_' ) );
            $allergen_cards[ $value ] = [
                'icon'  => $card['icon'],
                'label' => $this->t_allergen_label( $slug, $card['label'] ),
            ];
        }
        $render_cards( $this->t( 'Alerjenleri Hariç Tut' ), $allergen_cards );
        ?>

        <div class="rma-panel-section">
            <div class="rma-panel-section-label"><?php echo esc_html( $this->t( 'Kalori' ) ); ?></div>
            <div class="rma-range-row">
                <label class="rma-range-field">
                    <span class="rma-range-label"><?php echo esc_html( $this->t( 'En az (kcal)' ) ); ?></span>
                    <input type="number" id="rma-cal-min" class="rma-range-input" inputmode="numeric" min="0" max="<?php echo esc_attr( RMA_Filtre::KALORI_TAVAN ); ?>" step="10" placeholder="0">
                </label>
                <span class="rma-range-sep" aria-hidden="true">–</span>
                <label class="rma-range-field">
                    <span class="rma-range-label"><?php echo esc_html( $this->t( 'En çok (kcal)' ) ); ?></span>
                    <input type="number" id="rma-cal-max" class="rma-range-input" inputmode="numeric" min="0" max="<?php echo esc_attr( RMA_Filtre::KALORI_TAVAN ); ?>" step="10" placeholder="<?php echo esc_attr( $this->t( 'Sınırsız' ) ); ?>">
                </label>
            </div>
        </div>

        <div class="rma-panel-section">
            <div class="rma-panel-section-label"><?php echo esc_html( $this->t( 'Fiyat' ) ); ?></div>
            <div class="rma-range-row">
                <label class="rma-range-field">
                    <span class="rma-range-label"><?php echo esc_html( $this->t( 'En az' ) ); ?></span>
                    <input type="number" id="rma-price-min" class="rma-range-input" inputmode="numeric" min="0" max="<?php echo esc_attr( RMA_Filtre::FIYAT_TAVAN ); ?>" step="1" placeholder="0">
                </label>
                <span class="rma-range-sep" aria-hidden="true">–</span>
                <label class="rma-range-field">
                    <span class="rma-range-label"><?php echo esc_html( $this->t( 'En çok' ) ); ?></span>
                    <input type="number" id="rma-price-max" class="rma-range-input" inputmode="numeric" min="0" max="<?php echo esc_attr( RMA_Filtre::FIYAT_TAVAN ); ?>" step="1" placeholder="<?php echo esc_attr( $this->t( 'Sınırsız' ) ); ?>">
                </label>
            </div>
        </div>

        <?php
        $feature_cards = [];
        foreach ( RMA_Filtre::ozellik_kartlari() as $value => $card ) {
            $feature_cards[ $value ] = [
                'icon'  => $card['icon'],
                'label' => $this->t( $card['label'] ),
            ];
        }
        $render_cards( $this->t( 'Ürün Özellikleri' ), $feature_cards );
        ?>
    </div>

    <div class="rma-panel-footer">
        <button id="rma-panel-reset" class="rma-panel-btn-reset" type="button"><?php echo esc_html( $this->t( 'Sıfırla' ) ); ?></button>
        <button id="rma-panel-apply" class="rma-panel-btn-apply" type="button"><?php echo esc_html( $this->t( 'Uygula' ) ); ?></button>
    </div>
</div>

<div id="rma-modal" class="rma-modal-overlay" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $this->t( 'Ürün detayı' ) ); ?>">
    <div class="rma-modal-box">
        <div class="rma-modal-handle"></div>
        <button class="rma-modal-close" aria-label="<?php echo esc_attr( $this->t( 'Kapat' ) ); ?>">&#x2715;</button>
        <div class="rma-modal-inner"></div>
    </div>
</div>
        <?php
        $cikti = ob_get_clean();

        // "Sepet ile Sipariş" anahtarı açıksa menünün altına [qmo_sepet]
        // çıktısını ekle. qr-chatbot yüklü değilse function_exists no-op;
        // masa oturumu yoksa qmo_sepet_shortcode() zaten boş döner.
        if ( function_exists( 'qmo_sepet_menuye_ekle' ) ) {
            $cikti = qmo_sepet_menuye_ekle( $cikti );
        }

        /**
         * Menü kısa kodunun son çıktısı (diğer modüller kendi kökünü ekler).
         *
         * @param string $cikti Menü HTML'i.
         */
        return (string) apply_filters( 'rma_menu_cikti', $cikti );
    }

    /**
     * Kategori düğmeleri — rma-frontend.js:rebuildNav() ile aynı işaretleme.
     *
     * @param array $ilk İlk menü yanıtı.
     * @return string
     */
    private function ilk_menu_nav( array $ilk ) {
        $dugmeler = [];
        if ( ! empty( $ilk['has_suggestions'] ) ) {
            $dugmeler[] = [ '__suggestions__', $this->t( 'Öneriler' ), ' rma-suggestions-btn' ];
        }
        foreach ( (array) ( $ilk['categories'] ?? [] ) as $kat ) {
            $dugmeler[] = [ $kat['slug'], $kat['name'], '' ];
        }

        $html = '';
        foreach ( $dugmeler as $i => $d ) {
            $html .= sprintf(
                '<button type="button" class="rma-nav-btn%s%s"%s data-slug="%s">%s</button>',
                $d[2],
                0 === $i ? ' active' : '',
                0 === $i ? ' aria-current="true"' : '',
                esc_attr( $d[0] ),
                esc_html( $d[1] )
            );
        }

        return $html;
    }

    private function render_card( $id ) {
        $img = get_the_post_thumbnail_url( $id, 'thumbnail' );

        // Ham post alanları kullanılıyor: CSV'deki title/excerpt/content
        // sütunlarıyla birebir aynı metin, dolayısıyla çeviri eşleşmesi kesin.
        $title = $this->t_field( $id, 'product', 'title', get_post_field( 'post_title', $id ) );

        $excerpt_raw = (string) get_post_field( 'post_excerpt', $id );
        if ( trim( $excerpt_raw ) !== '' ) {
            $desc = $this->t_field( $id, 'product', 'excerpt', $excerpt_raw );
        } else {
            // Özet boşken eski kod get_the_excerpt() ile içerikten otomatik
            // özet üretiyordu (varsayılan 55 kelime). Kart görünümü değişmesin
            // diye aynı uzunluk korunuyor.
            $content = $this->t_field( $id, 'product', 'content', (string) get_post_field( 'post_content', $id ) );
            $desc    = trim( $content ) !== ''
                ? wp_trim_words( strip_shortcodes( $content ), 55, '…' )
                : '';
        }

        $badges = '';
        if ( get_post_meta( $id, 'rma_badge_recommended', true ) === '1' ) $badges .= '<span class="rma-badge recommended">' . esc_html( $this->t( 'Önerilen' ) ) . '</span>';
        if ( get_post_meta( $id, 'rma_badge_popular',     true ) === '1' ) $badges .= '<span class="rma-badge popular">' . esc_html( $this->t( 'Popüler' ) ) . '</span>';
        if ( get_post_meta( $id, 'rma_badge_new',         true ) === '1' ) $badges .= '<span class="rma-badge new">' . esc_html( $this->t( 'Yeni' ) ) . '</span>';
        if ( get_post_meta( $id, 'rma_badge_discount',    true ) === '1' ) $badges .= '<span class="rma-badge discount">%</span>';
        // Aktif fiyat kampanyası indirimse otomatik rozet ("%15", "-10 ₺").
        $badges .= RMA_Kampanya::rozet_html( $id );
        // İşletmenin kendi tanımladığı rozetler ("Hızlı Servis", "Acı"…).
        $badges .= RMA_Ozel_Rozet::rozet_html( $id );

        $tukendi     = RMA_Tukendi::urun_tukendi_etkin( $id );
        $servis_disi = RMA_Servis_Saati::servis_disi_mi( $id );
        // Servis saati dışındaki ürün de tükendi gibi görünür: menüde kalır,
        // etiket alır, sepete eklenemez. İki durum aynı anda olabilir;
        // etiket önceliği tükendidedir (stok bilgisi daha bağlayıcı).
        $tukendi_rozet = RMA_Tukendi::rozet_html( $id );
        if ( '' === $tukendi_rozet ) {
            $tukendi_rozet = RMA_Servis_Saati::rozet_html( $id );
        }

        $kart_sinif = 'rma-card'
            . ( $tukendi ? ' is-tukendi' : '' )
            . ( $servis_disi ? ' is-servis-disi' : '' );

        $aria_label = $title;
        if ( $tukendi ) {
            $aria_label .= ' (' . RMA_Tukendi::etiket() . ')';
        } elseif ( $servis_disi ) {
            $aria_label .= ' (' . RMA_Servis_Saati::etiket() . ')';
        }

        $prep_time = get_post_meta( $id, 'rma_prep_time', true );
        $prep_html = '';
        if ( $prep_time !== '' && (int) $prep_time > 0 ) {
            $prep_html = '<span class="rma-card-prep" aria-label="' . esc_attr( $this->t( 'Hazırlanış süresi' ) ) . '"><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>' . esc_html( (int) $prep_time ) . ' ' . esc_html( $this->t( 'dk' ) ) . '</span>';
        }

        // Fiyat gösterimi tek yerden gelir: aktif kampanya varsa üstü çizili
        // eski fiyat + yeni fiyat, yoksa (kombin dahil) kampanya öncesi çıktının
        // birebir aynısı. Bkz. class-kampanya.php.
        $price_inner = RMA_Kampanya::fiyat_html( $id, [ 'sinif' => 'rma-card-price' ] );

        $has_img = is_string( $img ) && '' !== $img;
        if ( $has_img ) {
            $img_html = sprintf(
                '<img src="%s" class="rma-card-img" alt="%s" loading="lazy" decoding="async" width="220" height="220">',
                esc_url( $img ),
                esc_attr( $title )
            );
        } else {
            $img_html = '<span class="rma-img-placeholder" aria-hidden="true"></span>';
        }

        return sprintf(
            '<div class="%s" data-id="%d"%s tabindex="0" role="button" aria-label="%s">
                <div class="rma-card-img-wrap%s">
                    <div class="rma-card-badges">%s</div>
                    %s
                    %s
                </div>
                <div class="rma-card-body">
                    <h3 class="rma-card-title">%s</h3>
                    <p class="rma-card-desc">%s</p>
                    <div class="rma-card-footer">
                        <div class="rma-card-price-group">
                            %s
                            %s
                        </div>
                        <span class="rma-card-arrow" aria-hidden="true">&#8250;</span>
                    </div>
                </div>
            </div>',
            esc_attr( $kart_sinif ),
            $id,
            ( $tukendi ? ' data-tukendi="1"' : '' ) . ( $servis_disi ? ' data-servis-disi="1"' : '' ),
            esc_attr( $aria_label ),
            $has_img ? '' : ' is-placeholder',
            $badges,
            $img_html,
            $tukendi_rozet,
            esc_html( $title ),
            esc_html( $desc ),
            $price_inner,
            $prep_html
        );
    }
}
