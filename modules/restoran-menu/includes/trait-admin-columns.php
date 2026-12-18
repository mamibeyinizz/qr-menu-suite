<?php

if ( ! defined( 'ABSPATH' ) ) exit;

trait RMA_Admin_Columns_Trait {

    public function add_admin_columns( $columns ) {
        $new = [];
        foreach ( $columns as $key => $title ) {
            if ( $key === 'title' ) {
                $new['rma_thumb'] = 'Görsel';
            }
            $new[ $key ] = $title;
            if ( $key === 'title' ) {
                $new['rma_status']  = 'Yayın';
                $new['rma_tukendi'] = 'Stok';
            }
        }

        // Kategori adı başlık sütununda, ürün adının altında gösterilir
        // (urun_post_states); ayrı sütun tablo genişliğini taşırıyordu.
        // Kategoriye göre süzme: üstteki Kategori filtresi.
        unset( $new['taxonomy-rma_category'] );

        $new['rma_price']  = 'Fiyat';
        $new['rma_etiket'] = 'Etiketler';
        $new['rma_islem']  = 'İşlemler';

        $sira   = [ 'cb', 'rma_thumb', 'title', 'rma_price', 'rma_etiket', 'rma_status', 'rma_tukendi', 'rma_islem' ];
        $sirali = [];
        foreach ( $sira as $anahtar ) {
            if ( isset( $new[ $anahtar ] ) ) {
                $sirali[ $anahtar ] = $new[ $anahtar ];
                unset( $new[ $anahtar ] );
            }
        }
        return $sirali + $new;
    }

    /**
     * Tarih sütunu varsayılan gizli (Ekran Seçenekleri'nden açılır; daha önce
     * tercih kaydetmiş kullanıcılar etkilenmez).
     *
     * @param string[]  $hidden Gizli sütunlar.
     * @param WP_Screen $screen Ekran.
     * @return string[]
     */
    public function default_hidden_columns( $hidden, $screen ) {
        if ( $screen && 'edit-rma_menu_item' === $screen->id ) {
            $hidden[] = 'date';
        }
        return $hidden;
    }

    /**
     * Başlık sütununa kategori ve kısa açıklama ekler (WP durum kancası).
     * Başlık sütununun kendisine ve Hızlı Düzenle verisine dokunulmaz.
     *
     * @param string[] $states Yazı durumları.
     * @param WP_Post  $post   Satır yazısı.
     * @return string[]
     */
    public function urun_post_states( $states, $post ) {
        if ( ! $post || 'rma_menu_item' !== $post->post_type || ! is_admin() ) {
            return $states;
        }

        // Tek durum öğesi: WP öğeler arasına ", " ayracı koyar; kategori ve
        // açıklama aynı öğede olunca ayraç araya girmez.
        $terimler = get_the_terms( $post->ID, 'rma_category' );
        if ( is_array( $terimler ) && $terimler ) {
            $kat = '<span class="rma-urun-kat">' . esc_html( implode( ', ', wp_list_pluck( $terimler, 'name' ) ) ) . '</span>';
        } else {
            $kat = '<span class="rma-urun-kat rma-urun-kat--yok">Kategorisiz</span>';
        }

        $aciklama = $this->urun_kisa_aciklama( $post );
        $desc     = '' !== $aciklama ? '<span class="rma-urun-desc">' . esc_html( $aciklama ) . '</span>' : '';

        $states['rma_bilgi'] = '<span class="rma-urun-bilgi">' . $kat . $desc . '</span>';

        return $states;
    }

    /**
     * Listede gösterilen kısa açıklama (özet yoksa içerikten).
     *
     * @param WP_Post $post Ürün.
     * @return string Düz metin.
     */
    private function urun_kisa_aciklama( $post ) {
        $aciklama = trim( (string) $post->post_excerpt );
        if ( '' === $aciklama ) {
            $aciklama = trim( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ) );
        }
        return '' === $aciklama ? '' : wp_trim_words( $aciklama, 14, '…' );
    }

    /* -----------------------------------------------------------------
       FİLTRELER — Kategori, Yayın, Stok (Tarih çekirdekten gelir)
    ----------------------------------------------------------------- */

    /**
     * Liste üstündeki filtre alanlarına Kategori / Yayın / Stok ekler.
     *
     * @param string $post_type Ekran yazı tipi.
     * @return void
     */
    public function urun_filtre_alanlari( $post_type ) {
        if ( 'rma_menu_item' !== $post_type ) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $kat   = isset( $_GET['rma_kat'] ) ? absint( $_GET['rma_kat'] ) : 0;
        $yayin = isset( $_GET['rma_yayin'] ) ? sanitize_key( wp_unslash( $_GET['rma_yayin'] ) ) : '';
        $stok  = isset( $_GET['rma_stok'] ) ? sanitize_key( wp_unslash( $_GET['rma_stok'] ) ) : '';
        // phpcs:enable

        echo '<label for="rma-filtre-kat" class="screen-reader-text">Kategoriye göre süz</label>';
        wp_dropdown_categories(
            array(
                'taxonomy'        => 'rma_category',
                'name'            => 'rma_kat',
                'id'              => 'rma-filtre-kat',
                'show_option_all' => 'Tüm kategoriler',
                'hide_empty'      => false,
                'hierarchical'    => true,
                'orderby'         => 'name',
                'selected'        => $kat,
                'value_field'     => 'term_id',
                'class'           => 'rma-filtre',
            )
        );

        $secenekler = array(
            'rma_yayin' => array( 'Yayın durumu', $yayin, array( '' => 'Tüm yayın durumları', 'aktif' => 'Aktif', 'gizli' => 'Gizli' ) ),
            'rma_stok'  => array( 'Stok durumu', $stok, array( '' => 'Tüm stok durumları', 'var' => 'Stokta', 'yok' => 'Tükendi' ) ),
        );
        foreach ( $secenekler as $ad => $tanim ) {
            $id = 'rma-filtre-' . substr( $ad, 4 );
            echo '<label for="' . esc_attr( $id ) . '" class="screen-reader-text">' . esc_html( $tanim[0] ) . '</label>';
            echo '<select name="' . esc_attr( $ad ) . '" id="' . esc_attr( $id ) . '" class="rma-filtre">';
            foreach ( $tanim[2] as $deger => $etiket ) {
                echo '<option value="' . esc_attr( $deger ) . '"' . selected( $tanim[1], $deger, false ) . '>' . esc_html( $etiket ) . '</option>';
            }
            echo '</select>';
        }
    }

    /**
     * Kategori / Yayın / Stok filtrelerini ana sorguya uygular.
     *
     * @param WP_Query $query Ana sorgu.
     * @return void
     */
    public function urun_filtre_sorgusu( $query ) {
        global $pagenow;

        if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() ) {
            return;
        }
        if ( 'rma_menu_item' !== $query->get( 'post_type' ) ) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $kat   = isset( $_GET['rma_kat'] ) ? absint( $_GET['rma_kat'] ) : 0;
        $yayin = isset( $_GET['rma_yayin'] ) ? sanitize_key( wp_unslash( $_GET['rma_yayin'] ) ) : '';
        $stok  = isset( $_GET['rma_stok'] ) ? sanitize_key( wp_unslash( $_GET['rma_stok'] ) ) : '';
        // phpcs:enable

        if ( $kat > 0 ) {
            $tq   = (array) $query->get( 'tax_query' );
            $tq[] = array(
                'taxonomy'         => 'rma_category',
                'field'            => 'term_id',
                'terms'            => array( $kat ),
                'include_children' => true,
            );
            $query->set( 'tax_query', $tq );
        }

        $mq = array();
        if ( 'aktif' === $yayin ) {
            // Boş meta = aktif (set_default_active_status ile aynı varsayım).
            $mq[] = array(
                'relation' => 'OR',
                array( 'key' => 'rma_active', 'compare' => 'NOT EXISTS' ),
                array( 'key' => 'rma_active', 'value' => '0', 'compare' => '!=' ),
            );
        } elseif ( 'gizli' === $yayin ) {
            $mq[] = array( 'key' => 'rma_active', 'value' => '0' );
        }

        $tukendi_meta = class_exists( 'RMA_Tukendi' ) ? RMA_Tukendi::META : '_rma_tukendi';
        if ( 'var' === $stok ) {
            $mq[] = array(
                'relation' => 'OR',
                array( 'key' => $tukendi_meta, 'compare' => 'NOT EXISTS' ),
                array( 'key' => $tukendi_meta, 'value' => '1', 'compare' => '!=' ),
            );
        } elseif ( 'yok' === $stok ) {
            $mq[] = array( 'key' => $tukendi_meta, 'value' => '1' );
        }

        if ( $mq ) {
            $mevcut = $query->get( 'meta_query' );
            $mevcut = is_array( $mevcut ) ? $mevcut : array();
            $query->set( 'meta_query', array_merge( array( 'relation' => 'AND' ), $mevcut, $mq ) );
        }
    }

    /* -----------------------------------------------------------------
       TOPLU İŞLEM — Menüde göster / gizle (rma_active; AJAX anahtarıyla
       aynı meta ve aynı yetki kontrolü)
    ----------------------------------------------------------------- */

    /**
     * @param array<string,string> $actions Toplu işlemler.
     * @return array<string,string>
     */
    public function urun_toplu_islemler( $actions ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['post_status'] ) && 'trash' === $_GET['post_status'] ) {
            return $actions;
        }
        $actions['rma_goster'] = 'Menüde göster';
        $actions['rma_gizle']  = 'Menüde gizle';
        return $actions;
    }

    /**
     * Çekirdek edit.php bu kancayı check_admin_referer( 'bulk-posts' )
     * sonrasında çağırır; yazı başına yetki ayrıca kontrol edilir.
     *
     * @param string $redirect Dönüş adresi.
     * @param string $action   Seçilen işlem.
     * @param int[]  $post_ids Seçili ürünler.
     * @return string
     */
    public function urun_toplu_islem_uygula( $redirect, $action, $post_ids ) {
        if ( 'rma_goster' !== $action && 'rma_gizle' !== $action ) {
            return $redirect;
        }

        $deger = 'rma_goster' === $action ? '1' : '0';
        $adet  = 0;
        foreach ( (array) $post_ids as $post_id ) {
            $post_id = (int) $post_id;
            if ( $post_id < 1 || 'rma_menu_item' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
                continue;
            }
            update_post_meta( $post_id, 'rma_active', $deger );
            ++$adet;
        }

        if ( $adet > 0 && method_exists( $this, 'bump_cache_version' ) ) {
            $this->bump_cache_version();
        }

        return add_query_arg(
            array(
                'rma_toplu' => 'rma_goster' === $action ? 'goster' : 'gizle',
                'rma_adet'  => $adet,
            ),
            $redirect
        );
    }

    /**
     * Toplu işlem ve kopyalama sonrası bildirimler.
     *
     * @return void
     */
    public function urun_liste_bildirimleri() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || 'rma_menu_item' !== $screen->post_type ) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if ( 'edit' === $screen->base && isset( $_GET['rma_toplu'], $_GET['rma_adet'] ) ) {
            $adet = absint( $_GET['rma_adet'] );
            $tur  = sanitize_key( wp_unslash( $_GET['rma_toplu'] ) );
            $msj  = 'goster' === $tur
                ? sprintf( '%d ürün menüde gösteriliyor.', $adet )
                : sprintf( '%d ürün menüden gizlendi.', $adet );
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msj ) . '</p></div>';
        }

        if ( 'post' === $screen->base && ! empty( $_GET['rma_kopyalandi'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( 'Ürün kopyalandı. Şu anda kopyayı düzenliyorsunuz.' ) . '</p></div>';
        }
        // phpcs:enable
    }

    /**
     * Bildirim parametreleri adres çubuğundan temizlenir (yenilemede tekrar etmesin).
     *
     * @param string[] $args Kaldırılacak parametreler.
     * @return string[]
     */
    public function urun_kaldirilacak_parametreler( $args ) {
        $args[] = 'rma_toplu';
        $args[] = 'rma_adet';
        $args[] = 'rma_kopyalandi';
        return $args;
    }

    /**
     * Admin ürün listesini kategoriye göre gruplar.
     * Sıra: Kategori Sıralaması sayfasındaki düzen (rma_cat_order) → kategori adı → ürün adı.
     * Yeni kategori eklenince otomatik senkronize olur (dinamik JOIN).
     * Kullanıcı bir kolon başlığına tıklayıp kendi sıralamasını seçerse müdahale edilmez.
     */
    public function admin_group_by_category( $clauses, $query ) {
        global $pagenow, $wpdb;
        if ( ! is_admin() || $pagenow !== 'edit.php' || ! $query->is_main_query() ) return $clauses;
        if ( $query->get( 'post_type' ) !== 'rma_menu_item' ) return $clauses;
        if ( ! empty( $_GET['orderby'] ) ) return $clauses; // manuel kolon sıralamasını ezme

        $clauses['join'] .= "
            LEFT JOIN {$wpdb->term_relationships} rma_tr ON {$wpdb->posts}.ID = rma_tr.object_id
            LEFT JOIN {$wpdb->term_taxonomy} rma_tt ON rma_tr.term_taxonomy_id = rma_tt.term_taxonomy_id AND rma_tt.taxonomy = 'rma_category'
            LEFT JOIN {$wpdb->terms} rma_t ON rma_tt.term_id = rma_t.term_id
            LEFT JOIN {$wpdb->termmeta} rma_tm ON rma_t.term_id = rma_tm.term_id AND rma_tm.meta_key = 'rma_cat_order'
        ";
        $clauses['groupby'] = "{$wpdb->posts}.ID";
        $clauses['orderby'] = "
            ISNULL( MIN( rma_t.name ) ) ASC,
            MIN( COALESCE( CAST( rma_tm.meta_value AS UNSIGNED ), 99999 ) ) ASC,
            MIN( rma_t.name ) ASC,
            {$wpdb->posts}.post_title ASC
        ";
        return $clauses;
    }

    /**
     * Ürün listesini "Tükendi" meta'sına göre daraltır.
     *
     * Genel Bakış analiz şeridindeki "Tükendi Ürün" kutusu `rma_tukendi=1`
     * ile buraya gelir; ayrı bir sayfa değil, filtrelenmiş liste.
     *
     * @param WP_Query $query Ana sorgu.
     * @return void
     */
    public function filter_tukendi_list( $query ) {
        global $pagenow;

        if ( ! is_admin() || $pagenow !== 'edit.php' || ! $query->is_main_query() ) {
            return;
        }
        if ( $query->get( 'post_type' ) !== 'rma_menu_item' ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( empty( $_GET['rma_tukendi'] ) ) {
            return;
        }

        $query->set( 'meta_key', class_exists( 'RMA_Tukendi' ) ? RMA_Tukendi::META : '_rma_tukendi' );
        $query->set( 'meta_value', '1' );
    }

    /**
     * Ürün listesinin üstüne "Tükendi" görünümü ekler.
     *
     * Sayaç qmo_tukendi_urun_sayisi() ile sol menü rozeti ve Genel Bakış
     * şeridinin aynı kaynağıdır.
     *
     * @param array $views Mevcut görünüm bağlantıları.
     * @return array
     */
    public function tukendi_views( $views ) {
        $sayi = function_exists( 'qmo_tukendi_urun_sayisi' ) ? qmo_tukendi_urun_sayisi() : 0;
        $url  = admin_url( 'edit.php?post_type=rma_menu_item&rma_tukendi=1' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $class = ! empty( $_GET['rma_tukendi'] ) ? 'current' : '';

        $views['rma_tukendi'] = '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '">'
            . esc_html__( 'Tükendi', 'qrms' )
            . ' <span class="count">(' . (int) $sayi . ')</span></a>';

        return $views;
    }

    public function render_admin_columns( $column, $post_id ) {
        $post_id = (int) $post_id;

        if ( $column === 'rma_thumb' ) {
            $this->render_thumb_cell( $post_id );
        }

        if ( $column === 'rma_price' ) {
            $ham = trim( (string) get_post_meta( $post_id, 'rma_price', true ) );
            if ( '' === $ham ) {
                $ham = trim( (string) get_post_meta( $post_id, '_qmo_kombin_fiyat', true ) );
            }
            if ( '' === $ham ) {
                echo '<span class="rma-price-cell rma-price-cell--bos">Fiyat yok</span>';
            } else {
                $yazi = class_exists( 'RMA_Kampanya' ) ? RMA_Kampanya::fiyat_yazi( $ham ) : $ham . ' ₺';
                echo '<span class="rma-price-cell">' . esc_html( $yazi ) . '</span>';
            }
        }

        if ( $column === 'rma_etiket' ) {
            $this->render_etiket_cell( $post_id );
        }

        if ( $column === 'rma_islem' ) {
            $this->render_islem_cell( $post_id );
        }

        // Yayın / Stok: AJAX anahtarlarının checkbox'ları ve sınıfları aynen
        // korunur (admin-ui.js bunlara bağlanır); yalnızca etiket metni eklendi.
        if ( $column === 'rma_status' ) {
            $status  = get_post_meta( $post_id, 'rma_active', true );
            if ( $status === '' ) $status = '1';
            $checked = $status === '1' ? 'checked' : '';
            echo "<label class='rma-switch rma-durum' title='Menüde göster / gizle'>
                    <input type='checkbox' class='rma-toggle-status' data-id='{$post_id}' aria-label='Menüde göster' {$checked}>
                    <span class='rma-slider round' aria-hidden='true'></span>
                  </label>";
        }

        if ( $column === 'rma_tukendi' ) {
            $checked = RMA_Tukendi::urun_tukendi( $post_id ) ? 'checked' : '';
            echo "<label class='rma-switch rma-switch-tukendi rma-durum' title='Tükendi olarak işaretle / kaldır'>
                    <input type='checkbox' class='rma-toggle-tukendi' data-id='{$post_id}' aria-label='Tükendi' {$checked}>
                    <span class='rma-slider round' aria-hidden='true'></span>
                  </label>";
        }
    }

    /**
     * Ürün görseli (150 px küçük resim, 56–64 px gösterilir). Sayfadaki tüm
     * görseller ilk satırda tek seferde önbelleğe alınır.
     */
    private function render_thumb_cell( $post_id ) {
        static $hazir = false;
        if ( ! $hazir ) {
            $hazir = true;
            global $wp_query;
            if ( $wp_query instanceof WP_Query && function_exists( 'update_post_thumbnail_cache' ) ) {
                update_post_thumbnail_cache( $wp_query );
            }
        }

        $thumb_id = (int) get_post_thumbnail_id( $post_id );
        $url      = get_edit_post_link( $post_id );
        $img      = $thumb_id
            ? wp_get_attachment_image( $thumb_id, 'thumbnail', false, [ 'class' => 'rma-urun-thumb', 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async', 'sizes' => '64px' ] )
            : '';
        if ( '' === $img ) {
            $img = '<span class="rma-urun-thumb rma-urun-thumb--bos dashicons dashicons-format-image"></span>';
        }

        echo '<a class="rma-urun-thumb-link" href="' . esc_url( (string) $url ) . '" tabindex="-1" aria-hidden="true">' . $img . '</a>';
    }

    /**
     * Etiketler: beslenme/rozet filtreleri, acılık ve özel rozetler.
     * Kartta ilk 2, tabloda ilk 3 gösterilir; kalanı "+N". Kart görünümü
     * için kısa açıklama da burada (yalnızca kartta görünür).
     */
    private function render_etiket_cell( $post_id ) {
        $cipler = [];

        $etiketler = [
            'rma_is_vegan'          => 'Vegan',
            'rma_is_vegetarian'     => 'Vejetaryen',
            'rma_is_gluten_free'    => 'Glutensiz',
            'rma_is_sugar_free'     => 'Şekersiz',
            'rma_badge_popular'     => 'Popüler',
            'rma_badge_new'         => 'Yeni',
            'rma_badge_recommended' => 'Önerilen',
            'rma_badge_discount'    => 'İndirimli',
        ];
        foreach ( $etiketler as $meta => $ad ) {
            if ( '1' === (string) get_post_meta( $post_id, $meta, true ) ) {
                $cipler[] = [ $ad, '' ];
            }
        }

        if ( class_exists( 'RMA_Filtre' ) ) {
            $aci = (int) get_post_meta( $post_id, RMA_Filtre::META_ACI, true );
            $lv  = RMA_Filtre::aci_seviyeleri();
            if ( $aci > 0 && isset( $lv[ $aci ] ) ) {
                $cipler[] = [ $lv[ $aci ], '' ];
            }
        }

        if ( class_exists( 'RMA_Ozel_Rozet' ) ) {
            foreach ( RMA_Ozel_Rozet::urun_rozetleri( $post_id ) as $rozet ) {
                $cipler[] = [ trim( $rozet['ikon'] . ' ' . $rozet['ad'] ), (string) $rozet['renk'] ];
            }
        }

        $post     = get_post( $post_id );
        $aciklama = $post ? $this->urun_kisa_aciklama( $post ) : '';
        if ( '' !== $aciklama ) {
            echo '<p class="rma-kart-desc">' . esc_html( $aciklama ) . '</p>';
        }

        if ( ! $cipler ) {
            echo '<span class="rma-etiket-yok">Etiket yok</span>';
            return;
        }

        $toplam = count( $cipler );
        echo '<span class="rma-chips">';
        foreach ( $cipler as $i => $cip ) {
            $sinif = 'rma-chip';
            if ( $i >= 2 ) $sinif .= ' rma-chip--k-gizli';
            if ( $i >= 3 ) $sinif .= ' rma-chip--t-gizli';
            $stil = preg_match( '/^#[0-9a-fA-F]{3,6}$/', $cip[1] ) ? ' style="--rma-chip-renk:' . esc_attr( $cip[1] ) . '"' : '';
            if ( $stil ) $sinif .= ' rma-chip--renkli';
            echo '<span class="' . esc_attr( $sinif ) . '"' . $stil . '>' . esc_html( $cip[0] ) . '</span>';
        }
        if ( $toplam > 2 ) {
            echo '<span class="rma-chip rma-chip--daha rma-chip--daha-k" title="' . esc_attr( (int) ( $toplam - 2 ) . ' etiket daha' ) . '">+' . (int) ( $toplam - 2 ) . '</span>';
        }
        if ( $toplam > 3 ) {
            echo '<span class="rma-chip rma-chip--daha rma-chip--daha-t" title="' . esc_attr( (int) ( $toplam - 3 ) . ' etiket daha' ) . '">+' . (int) ( $toplam - 3 ) . '</span>';
        }
        echo '</span>';
    }

    /**
     * Üç nokta işlem menüsü. Adresler ve nonce'lar satır eylemleriyle
     * aynıdır: Düzenle, Hızlı düzenle (çekirdek .editinline), Kopyala
     * (rma_duplicate_post), Çöpe at (geri alınabilir; onay JS'te).
     */
    private function render_islem_cell( $post_id ) {
        if ( 'trash' === get_post_status( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
            return; // Çöp görünümü: çekirdeğin Geri Yükle / Kalıcı Sil eylemleri kalır.
        }

        $ad      = wp_strip_all_tags( get_the_title( $post_id ) );
        $duzenle = get_edit_post_link( $post_id );
        $cop     = current_user_can( 'delete_post', $post_id ) ? get_delete_post_link( $post_id ) : '';
        $cogalt  = admin_url( 'admin.php?action=rma_duplicate_post&post=' . $post_id . '&nonce=' . wp_create_nonce( 'rma_duplicate_post_' . $post_id ) );
        $menu_id = 'rma-menu-' . $post_id;

        echo '<div class="rma-menu">';
        echo '<button type="button" class="rma-menu__btn" aria-haspopup="menu" aria-expanded="false" aria-controls="' . esc_attr( $menu_id ) . '" aria-label="' . esc_attr( 'İşlemler: ' . $ad ) . '" title="İşlemler"><span class="dashicons dashicons-ellipsis" aria-hidden="true"></span></button>';
        echo '<div class="rma-menu__list" id="' . esc_attr( $menu_id ) . '" role="menu" aria-label="' . esc_attr( $ad ) . '" hidden>';
        echo '<a role="menuitem" class="rma-menu__item" href="' . esc_url( (string) $duzenle ) . '"><span class="dashicons dashicons-edit" aria-hidden="true"></span>Düzenle</a>';
        echo '<button role="menuitem" type="button" class="rma-menu__item button-link editinline" aria-expanded="false"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>Hızlı düzenle</button>';
        echo '<a role="menuitem" class="rma-menu__item" href="' . esc_url( $cogalt ) . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span>Kopyala</a>';
        if ( $cop ) {
            echo '<a role="menuitem" class="rma-menu__item rma-menu__item--sil" href="' . esc_url( $cop ) . '" data-rma-onay="' . esc_attr( '“' . $ad . '” çöpe taşınsın mı? Çöp sekmesinden geri alabilirsiniz.' ) . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span>Çöpe at</a>';
        }
        echo '</div></div>';
    }

    /* -----------------------------------------------------------------
       DUPLICATE
    ----------------------------------------------------------------- */
    public function add_duplicate_post_link( $actions, $post ) {
        if ( current_user_can( 'edit_posts' ) && $post->post_type === 'rma_menu_item' ) {
            $nonce = wp_create_nonce( 'rma_duplicate_post_' . $post->ID );
            $url   = admin_url( 'admin.php?action=rma_duplicate_post&post=' . $post->ID . '&nonce=' . $nonce );
            $actions['duplicate'] = '<a href="' . esc_url( $url ) . '" title="Bu ürünü çoğalt">Çoğalt</a>';
        }
        return $actions;
    }

    public function duplicate_post_action() {
        if ( ! isset( $_GET['post'], $_GET['nonce'] ) ) {
            wp_die( 'Güvenlik hatası.' );
        }

        $post_id = absint( wp_unslash( $_GET['post'] ) );
        $nonce   = sanitize_text_field( wp_unslash( $_GET['nonce'] ) );

        if ( $post_id < 1 || ! wp_verify_nonce( $nonce, 'rma_duplicate_post_' . $post_id ) ) {
            wp_die( 'Güvenlik hatası.' );
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            wp_die( 'Yetkiniz yok.' );
        }

        $post = get_post( $post_id );
        if ( ! $post || 'rma_menu_item' !== $post->post_type ) {
            wp_die( 'Ürün bulunamadı.' );
        }

        $new_id = $this->duplicate_menu_item( $post );
        if ( is_wp_error( $new_id ) || (int) $new_id < 1 ) {
            wp_die( 'Çoğaltma başarısız.' );
        }

        wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . (int) $new_id . '&rma_kopyalandi=1' ) );
        exit;
    }

    /**
     * Menü ürününün katalog verisini yeni bir yazıya kopyalar.
     *
     * Kopyalanır: başlık/içerik/özet, ürün meta (fiyat, porsiyon, extra,
     * rozet, kombin ilişkileri…), taksonomiler, öne çıkan görsel (aynı
     * attachment ID — dosya çoğaltılmaz).
     *
     * Kopyalanmaz: düzenleme kilidi, görüntüleme sayacı, thumbnail meta
     * satırının çifti (görsel set_post_thumbnail ile yazılır).
     *
     * Tasarım: kopya menüde görünür (`rma_active=1`) ve stokta kabul edilir.
     *
     * @param WP_Post $post Kaynak ürün.
     * @return int|WP_Error Yeni yazı ID.
     */
    public function duplicate_menu_item( $post ) {
        if ( ! $post || empty( $post->ID ) || 'rma_menu_item' !== $post->post_type ) {
            return new WP_Error( 'rma_duplicate_invalid', 'Ürün bulunamadı.' );
        }

        $new_id = wp_insert_post(
            array(
                'post_title'   => $post->post_title . ' (Kopya)',
                'post_content' => $post->post_content,
                'post_excerpt' => $post->post_excerpt,
                'post_status'  => 'publish',
                'post_type'    => 'rma_menu_item',
            ),
            true
        );

        if ( is_wp_error( $new_id ) || (int) $new_id < 1 ) {
            return is_wp_error( $new_id ) ? $new_id : new WP_Error( 'rma_duplicate_insert', 'Çoğaltma başarısız.' );
        }

        $new_id = (int) $new_id;

        foreach ( (array) get_post_custom( $post->ID ) as $key => $values ) {
            if ( $this->duplicate_meta_atlanir( (string) $key ) ) {
                continue;
            }
            foreach ( (array) $values as $value ) {
                add_post_meta( $new_id, $key, maybe_unserialize( $value ) );
            }
        }

        update_post_meta( $new_id, 'rma_active', '1' );
        if ( class_exists( 'RMA_Tukendi' ) ) {
            RMA_Tukendi::kaydet( $new_id, false );
        }

        foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
            $terimler = wp_get_object_terms( $post->ID, $tax, array( 'fields' => 'slugs' ) );
            if ( is_wp_error( $terimler ) ) {
                continue;
            }
            wp_set_object_terms( $new_id, $terimler, $tax, false );
        }

        $thumb = (int) get_post_thumbnail_id( $post->ID );
        if ( $thumb > 0 ) {
            set_post_thumbnail( $new_id, $thumb );
        }

        return $new_id;
    }

    /**
     * Çoğaltmada atlanan meta anahtarları (işlemsel / çekirdek kilitleri).
     *
     * @param string $key Meta anahtarı.
     * @return bool
     */
    private function duplicate_meta_atlanir( $key ) {
        if ( '' === $key ) {
            return true;
        }

        if ( 'rma_views' === $key || '_thumbnail_id' === $key ) {
            return true;
        }

        return ( 0 === strpos( $key, '_edit_' ) || 0 === strpos( $key, '_wp_' ) );
    }

    /* -----------------------------------------------------------------
       HIZLI DÜZENLE — görsel + alerjenler

       WordPress'in hiyerarşik taksonomi kutusu (Menü Kategorileri) aynı
       satırda native gelir; rma_allergen hiyerarşik olmadığı ve
       show_in_quick_edit=false olduğu için çekirdek onu etiket alanı
       olarak basardı. Görsel de çekirdekte yok. İkisi de burada, kategori
       checklist'iyle aynı markup kalıbında eklenir.
    ----------------------------------------------------------------- */

    /**
     * Her ürün satırının gizli #inline_{id} bloğuna görsel ve alerjen
     * verisini yazar. Quick Edit açılınca JS buradan okur (WP'nin kategori
     * ID'lerini .post_category'den okuması ile aynı desen).
     *
     * @param WP_Post $post            Satırdaki yazı.
     * @param mixed   $post_type_object Kullanılmıyor; kanca imzası.
     */
    public function add_quick_edit_inline_data( $post, $post_type_object = null ) {
        if ( ! $post || $post->post_type !== 'rma_menu_item' ) {
            return;
        }

        $thumb_id  = (int) get_post_thumbnail_id( $post->ID );
        $thumb_url = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'thumbnail' ) : '';
        if ( ! is_string( $thumb_url ) ) {
            $thumb_url = '';
        }

        $allergen_ids = wp_get_object_terms( $post->ID, 'rma_allergen', [ 'fields' => 'ids' ] );
        if ( is_wp_error( $allergen_ids ) ) {
            $allergen_ids = [];
        }
        $allergen_ids = array_map( 'intval', (array) $allergen_ids );

        echo '<div class="rma_thumb_id">' . $thumb_id . '</div>';
        echo '<div class="rma_thumb_url">' . esc_html( $thumb_url ) . '</div>';
        echo '<div class="rma_allergen">' . esc_html( implode( ',', $allergen_ids ) ) . '</div>';
    }

    /**
     * Quick Edit şablonuna görsel seçici ve alerjen checklist'ini basar.
     * Kanca her kolon için tetiklenir; markup bir kez basılır.
     *
     * @param string $column_name Kolon anahtarı.
     * @param string $post_type   Yazı tipi.
     */
    public function render_quick_edit_box( $column_name, $post_type ) {
        if ( $post_type !== 'rma_menu_item' ) {
            return;
        }

        static $printed = false;
        if ( $printed ) {
            return;
        }
        if ( $column_name !== 'rma_status' ) {
            return;
        }
        $printed = true;

        wp_nonce_field( 'rma_quick_edit', 'rma_qe_nonce' );

        $allergen_terms = get_terms( [
            'taxonomy'   => 'rma_allergen',
            'hide_empty' => false,
            'orderby'    => 'name',
        ] );
        if ( is_wp_error( $allergen_terms ) ) {
            $allergen_terms = [];
        }
        ?>
        <fieldset class="inline-edit-col-left rma-qe-fieldset rma-qe-image">
            <div class="inline-edit-col">
                <span class="title"><?php echo esc_html( 'Görsel' ); ?></span>
                <div class="rma-qe-image-controls">
                    <img class="rma-qe-thumb-preview" src="" alt="" width="60" height="60" hidden />
                    <input type="hidden" name="rma_qe_thumbnail_id" class="rma-qe-thumb-id" value="" />
                    <p class="rma-qe-image-buttons">
                        <button type="button" class="button rma-qe-select-image"><?php echo esc_html( 'Görsel Seç' ); ?></button>
                        <button type="button" class="button rma-qe-remove-image" hidden><?php echo esc_html( 'Kaldır' ); ?></button>
                    </p>
                </div>
            </div>
        </fieldset>
        <fieldset class="inline-edit-col-center inline-edit-categories rma-qe-fieldset rma-qe-allergens">
            <div class="inline-edit-col">
                <span class="title inline-edit-categories-label"><?php echo esc_html( 'Alerjenler' ); ?></span>
                <input type="hidden" name="rma_qe_allergens[]" value="0" />
                <ul class="cat-checklist rma_allergen-checklist">
                    <?php foreach ( $allergen_terms as $term ) : ?>
                        <li id="rma_allergen-<?php echo (int) $term->term_id; ?>">
                            <label class="selectit">
                                <input type="checkbox" name="rma_qe_allergens[]" value="<?php echo (int) $term->term_id; ?>" />
                                <?php echo esc_html( $term->name ); ?>
                            </label>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </fieldset>
        <?php
    }

    /**
     * Quick Edit kaydı: featured image ve alerjen terim ID'leri.
     * Tam ürün düzenleme formundan gelmez (nonce yok); o akış
     * save_menu_item_meta() ile slug üzerinden alerjen yazar.
     *
     * @param int $post_id Ürün ID'si.
     */
    public function save_quick_edit_fields( $post_id ) {
        if ( ! isset( $_POST['rma_qe_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rma_qe_nonce'] ) ), 'rma_quick_edit' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }
        if ( isset( $_POST['bulk_edit'] ) ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        if ( array_key_exists( 'rma_qe_thumbnail_id', $_POST ) ) {
            $thumb_ham = sanitize_text_field( wp_unslash( $_POST['rma_qe_thumbnail_id'] ) );
            // Boş = JS satırı doldurmadı; mevcut görseli koru. "0" = kaldır.
            if ( '' !== $thumb_ham ) {
                $thumb_id = absint( $thumb_ham );
                if ( $thumb_id > 0 ) {
                    if ( 'attachment' === get_post_type( $thumb_id ) ) {
                        set_post_thumbnail( $post_id, $thumb_id );
                    }
                } else {
                    delete_post_thumbnail( $post_id );
                }
            }
        }

        if ( isset( $_POST['rma_qe_allergens'] ) && is_array( $_POST['rma_qe_allergens'] ) ) {
            $term_ids = array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['rma_qe_allergens'] ) ) ) );
            wp_set_object_terms( $post_id, $term_ids, 'rma_allergen', false );
        }
    }
}
