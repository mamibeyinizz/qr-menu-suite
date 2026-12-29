/* =====================================================================
   QR MENÜ — FRONTEND (VANILLA JS)

   v6 performans revizyonu:
   - jQuery bağımlılığı kaldırıldı (menü sayfasında ~90 KB indirme +
     ayrıştırma tasarrufu). Script 'defer' ile yüklenir.
   - Scroll sırasında bölüm konumları her karede yeniden ölçülmüyor;
     ölçümler önbelleklenip yalnızca gerçekten değiştiğinde (içerik,
     yeniden boyutlanma, görsel yüklenmesi) tazeleniyor. Eski kod her
     scroll karesinde her bölüm için offset() okuyarak zorunlu yeniden
     yerleşim (layout thrashing) tetikliyordu — mobilde ana jank kaynağı.
   - Kart listesi ölçümünde jQuery'nin :visible seçicisi kullanılmıyor
     (her kart için ayrı layout okuması demekti).
   - Kaydırma animasyonları native `scrollTo({behavior:'smooth'})` ile
     yapılıyor; JS tabanlı kare kare animasyon yok.

   Sunucudan gelen global'ler (trait-frontend.php içinde basılır):
   AJAX_URL, NONCE, SUGGEST_CFG, STICKY_ON, RMA_I18N
===================================================================== */
(function () {
'use strict';

var state = {
    activeFilters : [],
    sortBy        : '',
    search        : '',
    activeSection : '',
    scrollLocked  : false,
    // Özel aralıklar. 0 = "sınır yok"; sunucu da aynı kuralı uygular
    // (RMA_Filtre::temizle_aralik).
    calMin        : 0,
    calMax        : 0,
    priceMin      : 0,
    priceMax      : 0
};

var wrap, filterTrigger, filterBadge, chipBar,
    panelOverlay, panelSheet,
    nav, navWrapper, navBlur, content, loader, modal, modalBox;

// Panel açılmadan önce odakta olan öğe: kapanışta odak oraya döner.
var panelLastFocus = null;

/* -----------------------------------------------------------------
   KÜÇÜK YARDIMCILAR
----------------------------------------------------------------- */
function qs(sel, root)  { return (root || document).querySelector(sel); }
function qsa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

function docTop(el) {
    return el.getBoundingClientRect().top + (window.pageYOffset || document.documentElement.scrollTop || 0);
}

function scrollY() {
    return window.pageYOffset || document.documentElement.scrollTop || 0;
}

// Tarayıcı `scrollTo({behavior})` seçeneğini ve CSS scroll-behavior'ı
// destekliyor mu? Desteklemiyorsa kaydırma zaten hep anlıktır.
var RMA_SMOOTH_OK = !!(document.documentElement.style &&
                       'scrollBehavior' in document.documentElement.style);

/**
 * ANINDA (animasyonsuz) kaydırma.
 *
 * Stil dosyasında `html { scroll-behavior: smooth }` tanımlı: bu yüzden
 * düz `window.scrollTo(0, y)` çağrısı bile yumuşak animasyona dönüşür.
 * Gövde kilidi açıldığı anda belge konumu 0 olduğundan, kilidi çözen
 * kaydırma 0'dan hedefe doğru animasyonla akıyordu — kullanıcının
 * gördüğü "önce en başa gitti, sonra hızla ürüne kaydı" hareketinin
 * asıl kaynağı buydu. Burada scroll-behavior hem seçenekle hem de
 * geçici satır içi stille zorla kapatılır.
 *
 * @param {number} y Hedef belge kaydırma konumu.
 */
function scrollToInstant(y) {
    var root = document.documentElement;
    var prev = root.style.scrollBehavior;

    root.style.scrollBehavior = 'auto';
    if (RMA_SMOOTH_OK) {
        window.scrollTo({ top: y, left: 0, behavior: 'auto' });
    } else {
        window.scrollTo(0, y);
    }
    root.style.scrollBehavior = prev;
}

// Sunucuya form-encoded POST. jQuery'nin dizi/nesne serileştirmesiyle
// aynı biçimi üretir, böylece PHP tarafı değişmeden çalışır.
// XHR kullanılır: fetch/Promise gerektirmez, dolayısıyla eski mobil
// tarayıcılarda da (QR menüyü tarayan her cihazda) çalışır.
function encodeForm(data) {
    var pairs = [];

    function push(key, val) {
        pairs.push(encodeURIComponent(key) + '=' + encodeURIComponent(val == null ? '' : String(val)));
    }

    Object.keys(data).forEach(function (key) {
        var val = data[key];
        if (Object.prototype.toString.call(val) === '[object Array]') {
            val.forEach(function (item) { push(key + '[]', item); });
        } else {
            push(key, val);
        }
    });

    return pairs.join('&');
}

/**
 * @param {Object}   data Gönderilecek alanlar.
 * @param {Function} cb   cb(json|null, status) — json ayrıştırılamazsa null.
 */
function postForm(data, cb) {
    // Önbellekten gelen sayfada nonce tazelenene kadar bekle (taze-anahtar.js);
    // taze sayfada qmoTazeHazir zaten çözülmüş gelir, gecikme olmaz.
    if (window.qmoTazeHazir && !data.__taze) {
        window.qmoTazeHazir.then(function () {
            if (data.security) data.security = NONCE;
            data.__taze = 1;
            postForm(data, cb);
        });
        return;
    }
    delete data.__taze;

    var xhr = new XMLHttpRequest();
    xhr.open('POST', AJAX_URL, true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

    xhr.onreadystatechange = function () {
        if (xhr.readyState !== 4) return;

        var json = null;
        if (xhr.status >= 200 && xhr.status < 300) {
            try { json = JSON.parse(xhr.responseText); } catch (e) { json = null; }
        }
        cb(json, xhr.status);
    };

    xhr.send(encodeForm(data));
}

/* -----------------------------------------------------------------
   ÇEVİRİ KÖPRÜSÜ
   RMA_I18N, çeviri eklentisi kuruluyken PHP tarafından basılır
   (trait-frontend.php). Yoksa Türkçe sabitlere düşülür — eklenti
   olmadan da davranış değişmez.
----------------------------------------------------------------- */
function rmaText(key, fallback) {
    return (typeof RMA_I18N !== 'undefined' && RMA_I18N && RMA_I18N[key]) || fallback;
}

function rmaLang() {
    if (typeof RMA_I18N !== 'undefined' && RMA_I18N && RMA_I18N.lang) return RMA_I18N.lang;
    return window.rmaCeviriDil || 'tr';
}

/* -----------------------------------------------------------------
   MASA BİLGİSİ
   QR kod adresi ?masa=masa-31 biçimindedir. Değer menü isteklerine
   eklenir; qr-analiz modülü görüntüleme/tıklama kayıtlarını buna göre
   masa bazında tutar. Modül kurulu değilse alan sunucuda yok sayılır.

   Adres çubuğunda parametre yoksa (ör. müşteri menüde gezerken adres
   temizlendiyse) imzalı masa oturumu çerezinden okunur; çerezin ilk
   alanı masa slug'ıdır ve içeriği sunucuda HMAC ile doğrulanır.
----------------------------------------------------------------- */
var rmaMasaCache = null;

function rmaMasa() {
    if (rmaMasaCache !== null) return rmaMasaCache;

    var masa = '';

    try {
        var m = /[?&]masa=([^&#]*)/.exec(window.location.search);
        if (m) masa = decodeURIComponent(m[1].replace(/\+/g, ' '));
    } catch (e) { masa = ''; }

    if (!masa) {
        try {
            var c = /(?:^|;\s*)qr_masa_token=([^;]*)/.exec(document.cookie);
            if (c) masa = decodeURIComponent(c[1]).split('|')[0];
        } catch (e2) { masa = ''; }
    }

    rmaMasaCache = String(masa || '').slice(0, 64);
    return rmaMasaCache;
}

/* -----------------------------------------------------------------
   NAV YÜKSEKLİĞİ / STICKY
----------------------------------------------------------------- */
var navOffsetTop = 0;

function navHeight() {
    return (nav && nav.offsetHeight) || 52;
}

function updateNavHeightVar() {
    document.documentElement.style.setProperty('--rma-nav-h', navHeight() + 'px');
}

/*
 * Yapışkan site header'ı: çubuk onun o an görünen alt kenarında durur. Ölçüler
 * yalnız yerleşim değişince alınır; kaydırmada sadece header'ın sınıfları okunur.
 */
var ust = { header: null, h: 0, bar: 0, barSabit: 0 };

function olcUst() {
    var bar = document.getElementById('wpadminbar');
    ust.header   = qs('.hfb-header.hfb-header--sticky');
    ust.h        = ust.header ? ust.header.offsetHeight : 0;
    ust.bar      = bar ? bar.offsetHeight : 0;
    ust.barSabit = bar && getComputedStyle(bar).position === 'fixed' ? ust.bar : 0;
}

/** Ekranın üstünde şu an kapalı olan yükseklik. */
function ustKenar() {
    var h = ust.header;
    if (!h || !h.classList.contains('hfb-header--fixed')) return ust.barSabit;
    // Gizli header kendi boyu kadar yukarı kayar; altında yönetici çubuğu payı kalır.
    return ust.bar + (h.classList.contains('is-hidden') ? 0 : ust.h);
}

/** Atlama ve vurgu hesabı için ayrılan pay: header görünür sayılır. */
function ustPay() {
    return ust.header ? ust.bar + ust.h : ust.barSabit;
}

/*
 * Bulanık arka plan KAYAN nav'ın üstünde değil, kardeş bir katmanda durur.
 * iOS WebKit, yatay kaydırılan bir öğenin kendi üzerindeki backdrop-filter'ı
 * çocuklarına da uygular: kategori butonları silinir, geriye yalnızca aktif
 * butonun bulanık altın parıltısı kalırdı. Katmanın çocuğu olmadığı için
 * bulanıklaşacak içeriği de yoktur; yalnızca arkadaki sayfayı bulandırır.
 */
function syncNavBlur() {
    if (!navBlur || !nav) return;
    navBlur.classList.toggle('is-sticky', nav.classList.contains('is-sticky'));
    navBlur.style.transform = nav.style.transform;
    navBlur.style.setProperty('top', nav.style.top, 'important');
}

function recalcNavOffset() {
    olcUst();
    if (!STICKY_ON || !nav) return;
    nav.classList.remove('is-sticky');
    nav.style.transform = '';
    nav.style.removeProperty('top');
    syncNavBlur();
    if (navWrapper) navWrapper.style.paddingTop = '0px';
    navOffsetTop = navWrapper ? docTop(navWrapper) : 0;
    updateNavHeightVar();
}

/* -----------------------------------------------------------------
   BÖLÜM KONUMLARI — ÖNBELLEKLİ ÖLÇÜM

   Scroll sırasında DOM'dan tek bir okuma bile yapılmaz; aktif kategori
   önceden ölçülmüş konum listesinden bulunur.
----------------------------------------------------------------- */
var sectionTops = [];   // [{ slug, top }]
var measureTimer = null;

function measureSections() {
    measureTimer = null;
    if (!content) { sectionTops = []; return; }
    var top = scrollY();
    sectionTops = qsa('.rma-section', content).map(function (el) {
        return { slug: el.getAttribute('data-cat-slug') || '', top: el.getBoundingClientRect().top + top };
    });
}

function scheduleMeasure() {
    if (measureTimer) return;
    measureTimer = setTimeout(measureSections, 120);
}

function onScroll() {
    var top  = scrollY();
    var navH = navHeight();

    if (STICKY_ON && navOffsetTop > 0 && wrap) {
        // Menü konteynerinin (.rma-wrap) viewport'a göre alt sınırı.
        // Nav yalnızca menü içeriği görünürken sabit kalmalı; menü bitince
        // (çalışma saatleri, yorumlar vb. Elementor bölümleri) serbest bırakılır.
        var wrapBottomVp = wrap.getBoundingClientRect().bottom;
        var ustY         = ustKenar();
        var pastTop      = top >= navOffsetTop - ustY;
        var overlap      = navH + ustY - wrapBottomVp; // menü bitişine yaklaştıkça artar (0 → navH)

        if (pastTop && overlap < navH) {
            if (!nav.classList.contains('is-sticky')) {
                nav.classList.add('is-sticky');
                if (navWrapper) navWrapper.style.paddingTop = navH + 'px';
                updateNavHeightVar();
            }
            // Satır içi !important: betik öncesi basılan top:0 kuralını geçer.
            nav.style.setProperty('top', ustY + 'px', 'important');
            // Menü biterken nav'ı yukarı süzerek çıkar (ani kaybolma / jank yok).
            nav.style.transform = overlap > 0 ? 'translateY(' + (-overlap) + 'px)' : '';
        } else if (nav.classList.contains('is-sticky')) {
            nav.classList.remove('is-sticky');
            if (navWrapper) navWrapper.style.paddingTop = '0px';
            nav.style.transform = '';
            nav.style.removeProperty('top');
            updateNavHeightVar();
        }
    }
    syncNavBlur();
    if (!state.scrollLocked) syncNavOnScroll(top, navH);
}

function syncNavOnScroll(top, navH) {
    if (!sectionTops.length) return;

    var offset  = navH + 28 + ustPay();
    var current = '';
    for (var i = 0; i < sectionTops.length; i++) {
        if (top + offset >= sectionTops[i].top) current = sectionTops[i].slug;
    }
    if (current && current !== state.activeSection) {
        state.activeSection = current;
        setActiveBtn(current, true);
    }
}

function setActiveBtn(slug, scrollBtn) {
    var active = null;
    qsa('.rma-nav-btn', nav).forEach(function (btn) {
        var isActive = btn.getAttribute('data-slug') === slug;
        btn.classList.toggle('active', isActive);
        // Görsel "aktif" durumun ekran okuyucudaki karşılığı. Yalnızca
        // bildirim amaçlıdır; davranış ve sınıf mantığı değişmez.
        if (isActive) btn.setAttribute('aria-current', 'true');
        else btn.removeAttribute('aria-current');
        if (isActive) active = btn;
    });

    if (scrollBtn && active && nav) {
        var pos = active.offsetLeft - (nav.offsetWidth / 2) + (active.offsetWidth / 2);
        if (nav.scrollTo) {
            nav.scrollTo({ left: Math.max(0, pos), behavior: 'smooth' });
        } else {
            nav.scrollLeft = Math.max(0, pos);
        }
    }
}

var unlockTimer = null;

/**
 * Bölümün güvenli üst boşluğu.
 *
 * Tek kaynak CSS'tir: `.rma-section { scroll-margin-top: calc(var(--rma-nav-h) + 16px) }`.
 * Burada okunarak JS'te ikinci bir sabit tutulması önlenir; --rma-nav-h
 * zaten updateNavHeightVar() ile ölçülen gerçek nav yüksekliğidir.
 *
 * @param {Element} section Hedef bölüm.
 * @return {number} Bölümün üstünde bırakılacak piksel boşluğu.
 */
function sectionScrollMargin(section) {
    var m = 0;
    if (window.getComputedStyle) {
        m = parseFloat(window.getComputedStyle(section).scrollMarginTop) || 0;
    }
    return m > 0 ? m : navHeight() + 16;
}

function scrollToSection(slug) {
    var section = qs('.rma-section[data-cat-slug="' + (window.CSS && CSS.escape ? CSS.escape(slug) : slug) + '"]', content);
    if (!section) return;

    /*
     * ÇİFT OFFSET DÜZELTMESİ
     *
     * Nav sabitlendiğinde (.is-sticky) akıştan çıkar ve yerini korumak için
     * .rma-nav-wrapper'a navH kadar padding-top eklenir; sabitlik çözülünce
     * bu padding kaldırılır. Yani bölümlerin BELGE konumu, sabitlik durumu
     * değiştiği anda navH kadar kayar.
     *
     * Eski hesap (docTop - navH - 12) hedefi ÖLÇÜM ANINDAKİ düzene göre
     * buluyordu; yumuşak kaydırma sürerken sabitlik durumu değişince içerik
     * navH kadar kayıyor ve hedef bölüm ya nav'ın altında kalıyor ya da
     * gereğinden çok aşağıda duruyordu.
     *
     * Çözüm: önce telafi padding'i çıkarılarak bölümün sabitlikten bağımsız
     * konumu (base) bulunur, sonra kaydırma BİTTİĞİNDE nav'ın sabit olup
     * olmayacağı hesaba katılarak hedef üretilir. İki durumda da bölümün
     * üstünde tam olarak scroll-margin-top kadar boşluk kalır.
     */
    var navH = navHeight();
    var pad  = ( navWrapper && parseFloat(navWrapper.style.paddingTop) ) || 0;
    var base = docTop(section) - pad;
    var gap  = sectionScrollMargin(section) + ustPay();

    // 1) Nav hedefte SABİT kalacaksa: telafi padding'i yürürlükte olacağı
    //    için bölüm navH kadar aşağıda olur.
    var target = base + navH - gap;

    // 2) Hesaplanan konum nav'ın sabitlenme eşiğinin üstündeyse nav akışta
    //    kalır; telafi padding'i olmaz. (Bu dalda target her zaman eşiğin
    //    altında çıkar, dolayısıyla iki dal birbiriyle çelişmez.)
    if (!STICKY_ON || target < navOffsetTop - ustPay()) target = base - gap;

    target = Math.max(0, target);
    state.scrollLocked = true;
    window.scrollTo({ top: target, behavior: 'smooth' });

    function unlock() {
        clearTimeout(unlockTimer);
        state.activeSection = slug;
        state.scrollLocked  = false;
    }

    // Kaydırma gerçekten bittiğinde çöz; desteklenmiyorsa zaman aşımı
    // güvenlik ağı olarak kalır (uzun mesafelerde erken çözülme olmasın).
    if ('onscrollend' in window) {
        window.addEventListener('scrollend', unlock, { once: true });
    }
    clearTimeout(unlockTimer);
    unlockTimer = setTimeout(unlock, 900);
}

/* -----------------------------------------------------------------
   FİLTRE PANELİ
----------------------------------------------------------------- */
function openPanel() {
    syncPanelFromState();
    panelLastFocus = document.activeElement;
    panelOverlay.classList.add('open');
    panelSheet.classList.add('open');
    document.body.style.overflow = 'hidden';
    filterTrigger.classList.add('active');
    filterTrigger.setAttribute('aria-expanded', 'true');

    // Odak panele taşınır: klavye kullanıcısı Tab'la sayfanın geri kalanında
    // dolaşmak zorunda kalmasın.
    var first = panelSheet.querySelector('.rma-panel-close');
    if (first) first.focus();
}

function closePanel() {
    // Odak kapanan panelin içindeyse önce dışarı alınır; aksi hâlde tarayıcı
    // odağı <body>'ye düşürür ve klavye kullanıcısı yerini kaybeder.
    var focusInside = panelSheet.contains(document.activeElement);

    panelOverlay.classList.remove('open');
    panelSheet.classList.remove('open');
    document.body.style.overflow = '';
    filterTrigger.classList.remove('active');
    filterTrigger.setAttribute('aria-expanded', 'false');

    if (focusInside) {
        var hedef = (panelLastFocus && document.contains(panelLastFocus)) ? panelLastFocus : filterTrigger;
        if (hedef && hedef.focus) hedef.focus();
    }
    panelLastFocus = null;
}

/* Panel açıkken Tab odağı panelin içinde döndürür (focus trap). */
function trapPanelFocus(e) {
    if (e.key !== 'Tab' || !panelSheet || !panelSheet.classList.contains('open')) return;

    var odaklanabilir = qsa(
        'button, [href], input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])',
        panelSheet
    ).filter(function (el) { return el.offsetParent !== null || el === document.activeElement; });

    if (!odaklanabilir.length) return;

    var ilk = odaklanabilir[0];
    var son = odaklanabilir[odaklanabilir.length - 1];

    if (e.shiftKey && document.activeElement === ilk) {
        e.preventDefault();
        son.focus();
    } else if (!e.shiftKey && document.activeElement === son) {
        e.preventDefault();
        ilk.focus();
    }
}

/* -----------------------------------------------------------------
   AKTİF FİLTRE CHIP'LERİ

   Etiketler sunucudan gelir (RMA_FILTER_LABELS); JS ikinci bir etiket
   listesi tutmaz, böylece panele eklenen bir filtre chip'te "bilinmeyen"
   görünmez. Aralıklar kendi chip'lerini üretir.
----------------------------------------------------------------- */
function filterLabel(key) {
    if (typeof RMA_FILTER_LABELS !== 'undefined' && RMA_FILTER_LABELS && RMA_FILTER_LABELS[key]) {
        return RMA_FILTER_LABELS[key];
    }
    return key;
}

/** Aralık chip metni: "Kalori 100–500", "Fiyat en çok 250". */
function rangeChipText(baslik, min, max) {
    if (min > 0 && max > 0) return baslik + ' ' + min + '–' + max;
    if (max > 0) return baslik + ' ' + rmaText('rangeUpTo', 'en çok') + ' ' + max;
    return baslik + ' ' + rmaText('rangeFrom', 'en az') + ' ' + min;
}

/** Chip listesini state'ten üretir. */
function activeChips() {
    var chips = state.activeFilters.map(function (key) {
        return { type: 'filter', key: key, text: filterLabel(key) };
    });

    if (state.calMin > 0 || state.calMax > 0) {
        chips.push({
            type: 'range', key: 'cal',
            text: rangeChipText(rmaText('calRange', 'Kalori'), state.calMin, state.calMax)
        });
    }
    if (state.priceMin > 0 || state.priceMax > 0) {
        chips.push({
            type: 'range', key: 'price',
            text: rangeChipText(rmaText('priceRange', 'Fiyat'), state.priceMin, state.priceMax)
        });
    }

    return chips;
}

function renderChips() {
    if (!chipBar) return;

    var chips = activeChips();
    var total = chips.length + (state.sortBy ? 1 : 0);

    if (filterBadge) {
        filterBadge.textContent = String(total);
        filterBadge.classList.toggle('visible', total > 0);
    }
    if (filterTrigger) filterTrigger.classList.toggle('has-selection', total > 0);

    if (!chips.length) {
        chipBar.innerHTML = '';
        chipBar.hidden = true;
        return;
    }

    var kaldir = rmaText('removeChip', 'Filtreyi kaldır');
    var html = '';

    chips.forEach(function (chip) {
        html += '<button type="button" class="rma-chip" data-chip-type="' + chip.type + '" data-chip-key="' +
                escapeAttr(chip.key) + '" aria-label="' + escapeAttr(kaldir + ': ' + chip.text) + '">' +
                '<span class="rma-chip-text">' + escapeHtml(chip.text) + '</span>' +
                '<span class="rma-chip-x" aria-hidden="true">×</span></button>';
    });

    html += '<button type="button" class="rma-chip rma-chip-clear" data-chip-type="all">' +
            escapeHtml(rmaText('clearAll', 'Tümünü temizle')) + '</button>';

    chipBar.innerHTML = html;
    chipBar.hidden = false;
}

function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function escapeAttr(s) { return escapeHtml(s); }

/** Panel kontrollerini state ile eşitler (chip kaldırma ve temizleme sonrası). */
function syncPanelFromState() {
    qsa('.rma-filter-card').forEach(function (card) {
        var secili = state.activeFilters.indexOf(card.getAttribute('data-value')) !== -1;
        card.classList.toggle('selected', secili);
        var cb = card.querySelector('input[type="checkbox"]');
        if (cb) cb.checked = secili;
    });

    setRangeInput('#rma-cal-min',   state.calMin);
    setRangeInput('#rma-cal-max',   state.calMax);
    setRangeInput('#rma-price-min', state.priceMin);
    setRangeInput('#rma-price-max', state.priceMax);

    qsa('.rma-sort-pill').forEach(function (pill) {
        var val = pill.getAttribute('data-value') || '';
        var secili = (state.sortBy || '') === val;
        pill.classList.toggle('selected', secili);
        var radio = pill.querySelector('input[type="radio"]');
        if (radio) radio.checked = secili;
    });
}

function setRangeInput(sel, value) {
    var el = qs(sel);
    if (el) el.value = value > 0 ? String(value) : '';
}

function readRangeInput(sel) {
    var el = qs(sel);
    if (!el) return 0;
    var n = parseInt(el.value, 10);
    return (isNaN(n) || n < 0) ? 0 : n;
}

/** Bütün filtreleri düşürür (Sıfırla, chip "Tümünü temizle", boş durum butonu). */
function clearAllFilters(keepSort) {
    state.activeFilters = [];
    state.calMin = state.calMax = state.priceMin = state.priceMax = 0;
    if (!keepSort) state.sortBy = '';

    syncPanelFromState();

    if (!keepSort) {
        qsa('.rma-sort-pill').forEach(function (pill) { pill.classList.remove('selected'); });
        var def = qs('.rma-sort-pill[data-value=""]');
        if (def) {
            def.classList.add('selected');
            var defRadio = def.querySelector('input[type="radio"]');
            if (defRadio) defRadio.checked = true;
        }
    }

    renderChips();
}

/**
 * Filtre kullanımını analitiğe yazar.
 *
 * Mevcut beacon'ı kullanır (qr-analiz pasifse global tanımsızdır ve çağrı
 * sessizce düşer). rma_load_items zaten menu_view yazıyor — burada ikinci
 * bir görüntüleme kaydı ÜRETİLMEZ, yalnızca filtre anahtarları işlenir.
 */
function trackFilters(keys) {
    if (!window.qrmsAnalitikOnyuz || typeof window.qrmsAnalitikOnyuz.yaz !== 'function') return;

    keys.forEach(function (key) {
        try { window.qrmsAnalitikOnyuz.yaz('menu_filter', { item_name: key }); } catch (e) {}
    });
}

/* -----------------------------------------------------------------
   DELEGE EDİLMİŞ OLAY DİNLEYİCİLERİ
   Tüm tıklamalar tek bir document dinleyicisinde toplanır; kart sayısı
   arttıkça dinleyici sayısı artmaz. Dinleyiciler yalnızca menü bu
   sayfada gerçekten varsa (init içinde) kurulur.
----------------------------------------------------------------- */
var searchTimer = null;

function bindEvents() {

document.addEventListener('click', function (e) {
    if (!e.target || typeof e.target.closest !== 'function') return;

    var el;

    // Filtre kartı: durum değişimi TARAYICIYA bırakılır (label → checkbox) ve
    // .selected sınıfı aşağıdaki 'change' dinleyicisinde eşitlenir.
    //
    // Eskiden burada cb.checked elle ters çevriliyordu; label tıklamasında
    // tarayıcının kendi geçişiyle üst üste gelip birbirini götürdüğü için
    // fare ile çalışıyordu ama KLAVYE ile çalışmıyordu: odaklı checkbox'a
    // Space basıldığında tarayıcı kutuyu işaretliyor, hemen ardından bu
    // satır onu geri alıyordu.
    if (e.target.closest('.rma-filter-card')) {
        return;
    }

    if ((el = e.target.closest('.rma-sort-pill'))) {
        qsa('.rma-sort-pill').forEach(function (pill) { pill.classList.remove('selected'); });
        el.classList.add('selected');
        var radio = el.querySelector('input[type="radio"]');
        if (radio) radio.checked = true;
        return;
    }

    if (e.target.closest('#rma-panel-reset')) {
        // Panel içindeki kontrolleri sıfırlar; henüz uygulanmaz (Uygula
        // basılana kadar menü tazelenmez — mevcut davranış).
        qsa('.rma-filter-card').forEach(function (card) {
            card.classList.remove('selected');
            var cb2 = card.querySelector('input[type="checkbox"]');
            if (cb2) cb2.checked = false;
        });
        setRangeInput('#rma-cal-min', 0);
        setRangeInput('#rma-cal-max', 0);
        setRangeInput('#rma-price-min', 0);
        setRangeInput('#rma-price-max', 0);
        qsa('.rma-sort-pill').forEach(function (pill) { pill.classList.remove('selected'); });
        var def = qs('.rma-sort-pill[data-value=""]');
        if (def) {
            def.classList.add('selected');
            var defRadio = def.querySelector('input[type="radio"]');
            if (defRadio) defRadio.checked = true;
        }
        return;
    }

    if (e.target.closest('#rma-panel-apply')) {
        state.activeFilters = qsa('.rma-filter-card.selected input[type="checkbox"]').map(function (cb3) {
            return cb3.value;
        });
        state.calMin   = readRangeInput('#rma-cal-min');
        state.calMax   = readRangeInput('#rma-cal-max');
        state.priceMin = readRangeInput('#rma-price-min');
        state.priceMax = readRangeInput('#rma-price-max');

        var selectedPill = qs('.rma-sort-pill.selected');
        state.sortBy = (selectedPill && selectedPill.getAttribute('data-value')) || '';

        renderChips();
        trackFilters(state.activeFilters);
        closePanel();
        loadAll();
        return;
    }

    // Chip: tek filtreyi düşür / tümünü temizle.
    if ((el = e.target.closest('.rma-chip'))) {
        var tur = el.getAttribute('data-chip-type');

        if (tur === 'all') {
            // Sıralama bir filtre değildir; chip çubuğundan temizlenmez.
            clearAllFilters(true);
        } else if (tur === 'range') {
            if (el.getAttribute('data-chip-key') === 'cal') {
                state.calMin = state.calMax = 0;
            } else {
                state.priceMin = state.priceMax = 0;
            }
            syncPanelFromState();
            renderChips();
        } else {
            var anahtar = el.getAttribute('data-chip-key');
            state.activeFilters = state.activeFilters.filter(function (k) { return k !== anahtar; });
            syncPanelFromState();
            renderChips();
        }

        loadAll();
        return;
    }

    // Boş durumdaki "Filtreleri temizle".
    if (e.target.closest('.rma-empty-reset')) {
        clearAllFilters(true);
        loadAll();
        return;
    }

    if (e.target.closest('#rma-panel-close')) { closePanel(); return; }

    if ((el = e.target.closest('.rma-nav-btn'))) {
        var slug = el.getAttribute('data-slug');
        setActiveBtn(slug, false);
        scrollToSection(slug);
        return;
    }

    if (e.target.closest('.rma-modal-close')) { closeModal(); return; }
    if (e.target === modal) { closeModal(); return; }

    if ((el = e.target.closest('.rma-card'))) { openModal(el); return; }
});

// Detay isteği parmak değdiği anda başlar; tıklama aynı isteğe bağlanır. Ön yükleme
// sayılır (görüntülenme artmaz); büyük görsel kaydırma dokunuşlarında indirilmez.
document.addEventListener('pointerdown', function (e) {
    if (e.button || !e.target || typeof e.target.closest !== 'function') return;
    var card = e.target.closest('.rma-card');
    var id = card && card.getAttribute('data-id');
    if (id) rmaFetch(id, 'dokunma', function () {});
}, { passive: true });

// Filtre kartının checkbox'ı klavyeyle (Tab + Space) de değiştirilebilir;
// o yolda tıklama dinleyicisi çalışmaz ve .selected sınıfı geride kalırdı.
document.addEventListener('change', function (e) {
    if (!e.target || e.target.type !== 'checkbox') return;
    var kart = e.target.closest && e.target.closest('.rma-filter-card');
    if (!kart) return;
    kart.classList.toggle('selected', e.target.checked);
});

// Panel açıkken Tab odağı panelin içinde kalır.
document.addEventListener('keydown', trapPanelFocus);

// Kartlar role="button" + tabindex taşıyor: klavye ile de açılabilsin.
document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    var card = e.target.closest && e.target.closest('.rma-card');
    if (!card) return;
    e.preventDefault();
    openModal(card);
});

document.addEventListener('input', function (e) {
    if (!e.target || e.target.id !== 'rma-search') return;
    clearTimeout(searchTimer);
    rmaTemizleGoster();
    var val = String(e.target.value || '').trim();
    searchTimer = setTimeout(function () {
        if (val !== state.search) { state.search = val; loadAll(); }
    }, 320);
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { closeModal(); closePanel(); }
    else if (modal && modal.classList.contains('open') && e.key === 'ArrowRight') rmaNav(1);
    else if (modal && modal.classList.contains('open') && e.key === 'ArrowLeft')  rmaNav(-1);
});

// Mobilde donanım/tarayıcı geri tuşu: modal açıkken pushlanan state pop
// edilince buraya düşer. Sayfadan çıkmak yerine sadece modalı kapatır.
window.addEventListener('popstate', function () {
    if (modal && modal.classList.contains('open') && !modal.classList.contains('rma-closing')) {
        rmaHistoryPushed = false;
        rmaDismiss(rmaPendingDismissMode);
    }
});

} /* bindEvents */

// Arama kutusu: temizle düğmesi, Enter = klavyeyi kapat, Esc = temizle, ekran okuyucu durumu.
function rmaTemizleGoster() {
    var input = qs('#rma-search'), btn = qs('#rma-search-clear');
    if (input && btn) btn.hidden = !String(input.value || '').length;
}
function rmaAramayiTemizle(odakla) {
    var input = qs('#rma-search');
    if (!input) return;
    input.value = '';
    rmaTemizleGoster();
    clearTimeout(searchTimer);
    if (state.search !== '') { state.search = ''; loadAll(); }
    if (odakla) input.focus();
}
function rmaAramaDurumu(data) {
    var el = qs('#rma-search-durum');
    if (!el) return;
    if (!state.search) { el.textContent = ''; return; }
    var n = data && typeof data.bulunan !== 'undefined' ? parseInt(data.bulunan, 10) || 0 : null;
    if (n === null) return;
    el.textContent = n > 0
        ? rmaText('searchFound', '%d ürün bulundu').replace('%d', n)
        : rmaText('searchNone', 'Sonuç bulunamadı');
}
document.addEventListener('click', function (e) {
    var t = e.target && e.target.closest ? e.target.closest('#rma-search-clear, .rma-empty-arama-temizle') : null;
    if (!t) return;
    e.preventDefault();
    e.stopPropagation();
    rmaAramayiTemizle(true);
}, true);
document.addEventListener('keydown', function (e) {
    if (!e.target || e.target.id !== 'rma-search') return;
    if (e.key === 'Enter') { e.preventDefault(); e.target.blur(); }
    else if (e.key === 'Escape' && e.target.value) { e.preventDefault(); e.stopPropagation(); rmaAramayiTemizle(true); }
}, true);

function restoreSearchValue() {
    var input = qs('#rma-search');
    // Kullanıcı kutuya yazarken DOKUNMA: yanıt, isteğin gönderildiği andaki metinle döner;
    // o sırada yazılan harfler varsa bu atama onları silerdi (yavaş yazan ya da yavaş
    // bağlantıdaki kullanıcıda "wifi" → "wi" olurdu).
    if (input && state.search && document.activeElement !== input) input.value = state.search;
    rmaTemizleGoster();
}

/* -----------------------------------------------------------------
   MENÜYÜ YÜKLE
----------------------------------------------------------------- */
var loadSeq = 0;

// Son 20 sorgunun yanıtı (sayfa ömrü boyunca). Menü bir oturumda değişmez; değişse bile
// sayfa yenilenince sıfırlanır.
var rmaSonucOnbellek = {};
var rmaOnbellekSira  = [];
function rmaOnbellegeYaz(k, data) {
    if (!rmaSonucOnbellek[k]) {
        rmaOnbellekSira.push(k);
        if (rmaOnbellekSira.length > 20) delete rmaSonucOnbellek[rmaOnbellekSira.shift()];
    }
    rmaSonucOnbellek[k] = data;
}

// Arama oturumu kimliği: sayfa/sekme başına rastgele, kişisel veri taşımaz. Analiz, aynı
// ziyaretçinin harf harf yazdığı kelimeyi tek aramaya indirmek için kullanır; IP'ye
// güvenilmez (paylaşımlı Wi-Fi'de herkes tek IP, bazı ağlarda istek başına değişir).
var rmaSid = (function () {
    var yeni = function () { return Math.random().toString(36).slice(2, 12) + Math.random().toString(36).slice(2, 6); };
    try {
        var s = sessionStorage.getItem('rma_sid');
        if (!s) { s = yeni(); sessionStorage.setItem('rma_sid', s); }
        return s;
    } catch (e) { return yeni(); }
})();

function loadAll(ilkYukleme) {
    // Hızlı yazarken birden çok istek uçuşta olabilir; yalnızca SON isteğin yanıtı
    // ekrana basılır. Yoksa geç dönen eski bir yanıt (ör. "kebap") yeni aramanın
    // ("tiramisu") sonucunu ezer ve kutudaki metinle ekran çelişir.
    var seq = ++loadSeq;

    // Titreme yok: liste zaten doluysa eski sonuçlar yerinde kalır (soluklaşır) ve
    // yanıt gelince TEK seferde değiştirilir. Boş ekran yalnız ilk yüklemede görünür.
    var yenile = !!content.firstElementChild && !ilkYukleme;
    // Sayfa HTML'iyle gelen menü: silinmez, devralınır; istek yalnız güncelliğini sorar.
    var hazir = ilkYukleme ? (content.getAttribute('data-ozet') || '') : '';
    var params = {
        filters     : state.activeFilters,
        sort_by     : state.sortBy,
        search      : state.search,
        cal_min     : state.calMin,
        cal_max     : state.calMax,
        price_min   : state.priceMin,
        price_max   : state.priceMax,
        lang        : rmaLang(),
        masa        : rmaMasa()
    };
    var anahtar = JSON.stringify(params);

    // Aynı sorgu az önce yanıtlandıysa (ör. harf silip geri yazma) ağ beklenmez.
    if (yenile && rmaSonucOnbellek[anahtar]) {
        sonucuBas(rmaSonucOnbellek[anahtar]);
        return;
    }

    if (hazir) {
        menuyuDevral();
    } else if (yenile) {
        content.classList.add('rma-content--yenileniyor');
        content.setAttribute('aria-busy', 'true');
    } else {
        content.innerHTML = '';
        sectionTops = [];
        loader.style.display = 'block';
    }

    function bitir() {
        loader.style.display = 'none';
        content.classList.remove('rma-content--yenileniyor');
        content.removeAttribute('aria-busy');
    }

    function sonucuBas(data) {
        bitir();
        content.innerHTML = data.html;
        rmaAramaDurumu(data);
        rebuildNav(data.categories, data.has_suggestions);
        recalcNavOffset();
        measureSections();
        onScroll();
        restoreSearchValue();
        watchContentSize();
    }

    postForm({
        action      : 'rma_load_items',
        security    : NONCE,
        filters     : state.activeFilters,
        sort_by     : state.sortBy,
        search      : state.search,
        cal_min     : state.calMin,
        cal_max     : state.calMax,
        price_min   : state.priceMin,
        price_max   : state.priceMax,
        suggest_cfg : JSON.stringify(typeof SUGGEST_CFG !== 'undefined' ? SUGGEST_CFG : {}),
        lang        : rmaLang(),
        masa        : rmaMasa(),
        sid         : rmaSid,
        ilk_yukleme : ilkYukleme ? '1' : '',
        ozet        : hazir
    }, function (res, status) {
        if (seq !== loadSeq) return;
        bitir();

        // Menü zaten ekranda: aynıysa ya da istek başarısızsa olduğu gibi kalır.
        if (hazir && (!res || !res.success || !res.data || res.data.ayni)) return;

        if (res && res.success && res.data) {
            try { sessionStorage.removeItem('rmaReloadGuard'); } catch (e) {}
            rmaOnbellegeYaz(anahtar, res.data);
            sonucuBas(res.data);
            return;
        }

        // Sunucu 200 döndürdü ama success:false ise ürün yok demektir.
        if (res && status >= 200 && status < 300) {
            showEmpty(rmaText('empty', 'Ürün bulunamadı.'));
            nav.innerHTML = '';
            return;
        }

        // 429: istek sınırı doldu (aynı çıkış adresinden çok sayıda istek). Sayfayı yenilemek
        // durumu kötüleştirir; kısa bir bekleme sonrası kendiliğinden bir kez daha denenir.
        if (status === 429) {
            showEmpty(rmaText('rateLimit', 'Çok hızlı işlem yaptınız. Birkaç saniye içinde yeniden deneniyor…'));
            if (!state.rateRetryBekliyor) {
                state.rateRetryBekliyor = true;
                setTimeout(function () { state.rateRetryBekliyor = false; if (seq === loadSeq) loadAll(); }, 4000);
            }
            return;
        }

        // Bayat nonce (önbellek) durumunda sayfayı EN FAZLA BİR KEZ yenile.
        // Guard olmadan kalıcı 403 sonsuz reload döngüsüne yol açar.
        var reloaded = false;
        try { reloaded = sessionStorage.getItem('rmaReloadGuard') === '1'; } catch (e) {}

        if ((status === 403 || status === 400) && !reloaded) {
            try { sessionStorage.setItem('rmaReloadGuard', '1'); } catch (e) {}
            showEmpty(rmaText('reloading', 'Sayfa yenileniyor…'));
            setTimeout(function () { location.reload(); }, 1200);
        } else {
            showEmpty(rmaText('loadError', 'Yükleme hatası oluştu. Lütfen sayfayı yenileyin.'));
        }
    });
}

/** Sunucudan hazır gelen listeyi (içerik + kategori düğmeleri) betiğe bağlar. */
function menuyuDevral() {
    var ilk = nav.querySelector('.rma-nav-btn');
    loader.style.display = 'none';
    state.activeSection = ilk ? ilk.getAttribute('data-slug') : '';
    updateNavHeightVar();
    recalcNavOffset();
    measureSections();
    onScroll();
    restoreSearchValue();
    watchContentSize();
}

function showEmpty(text) {
    var div = document.createElement('div');
    div.className = 'rma-empty';
    div.textContent = text;
    content.innerHTML = '';
    content.appendChild(div);
    sectionTops = [];
}

function rebuildNav(cats, hasSuggestions) {
    nav.innerHTML = '';
    if (!cats || !cats.length) return;

    // Tek fragment ile tek DOM yazımı — buton başına reflow yok.
    var frag = document.createDocumentFragment();

    if (hasSuggestions) {
        var suggBtn = document.createElement('button');
        suggBtn.type = 'button';
        suggBtn.className = 'rma-nav-btn rma-suggestions-btn active';
        suggBtn.setAttribute('aria-current', 'true');
        suggBtn.setAttribute('data-slug', '__suggestions__');
        suggBtn.textContent = rmaText('suggestions', 'Öneriler');
        frag.appendChild(suggBtn);
    }

    cats.forEach(function (cat, i) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'rma-nav-btn' + (!hasSuggestions && i === 0 ? ' active' : '');
        if (!hasSuggestions && i === 0) btn.setAttribute('aria-current', 'true');
        btn.setAttribute('data-slug', cat.slug);
        btn.textContent = cat.name;
        frag.appendChild(btn);
    });

    nav.appendChild(frag);

    state.activeSection = hasSuggestions ? '__suggestions__' : (cats.length ? cats[0].slug : '');
    updateNavHeightVar();
}

/* -----------------------------------------------------------------
   İÇERİK BOYUTU İZLEME
   Görseller yüklendikçe / font değiştikçe bölüm konumları kayar.
   ResizeObserver varsa onu, yoksa görsel yükleme olaylarını kullanırız.
----------------------------------------------------------------- */
var contentObserver = null;

function watchContentSize() {
    if (contentObserver || !content) return;
    if (typeof ResizeObserver === 'function') {
        contentObserver = new ResizeObserver(scheduleMeasure);
        contentObserver.observe(content);
    } else {
        // Yedek: her görselin yüklenmesi ölçümü tazeler (capture fazında,
        // load olayı kabarcıklanmadığı için).
        content.addEventListener('load', scheduleMeasure, true);
    }
}

/* -----------------------------------------------------------------
   GÖVDE KAYDIRMA KİLİDİ

   Modal açıkken gövde `position:fixed` yapılır. Kapanışta menü, TEK bir
   `scrollTo` çağrısıyla nihai konuma oturur. Ara adım (önce kilit
   anındaki konuma dön, sonra karta yumuşak kaydır) bilinçli olarak
   kaldırıldı: iki ayrı kaydırma mobilde "önce en başa gitti, sonra
   ürüne döndü" şeklinde çift zıplama olarak görülüyordu.
----------------------------------------------------------------- */
var rmaScrollY      = 0;      // kilit anındaki belge kaydırma konumu
var rmaScrollLocked = false;  // idempotency bayrağı

function lockBodyScroll() {
    // Zaten kilitliyken tekrar çağrılırsa konumu OKUMA: gövde fixed iken
    // scrollY() 0 döner ve rmaScrollY sıfırlanırdı (kapanışta menü en
    // başa atlıyordu).
    if (rmaScrollLocked) return;
    rmaScrollLocked = true;

    rmaScrollY = scrollY();
    var s = document.body.style;
    s.position = 'fixed';
    s.top      = -rmaScrollY + 'px';
    s.left     = '0';
    s.right    = '0';
    s.width    = '100%';
    s.overflow = 'hidden';
}

/**
 * Kilidi açar ve belgeyi TEK kaydırma işlemiyle nihai konuma oturtur.
 *
 * @param {number} [targetY] Nihai belge kaydırma konumu. Verilmezse kilit
 *                           anındaki konum kullanılır — yani parametresiz
 *                           çağrı eski davranışı birebir korur.
 */
function unlockBodyScroll(targetY) {
    if (!rmaScrollLocked) return;
    rmaScrollLocked = false;

    var y = (typeof targetY === 'number' && isFinite(targetY)) ? Math.max(0, targetY) : rmaScrollY;
    var s = document.body.style;

    // `top`, position temizlenmeden HEMEN önce nihai hedefe göre ayarlanır:
    // aradaki hiçbir noktada tarayıcının farklı bir konumu boyama fırsatı
    // olmaz (tüm blok tek event-loop turunda, senkron çalışır).
    s.top      = -y + 'px';
    s.position = '';
    s.top      = '';
    s.left     = '';
    s.right    = '';
    s.width    = '';
    s.overflow = '';

    // Gövde fixed iken belge yüksekliği çöker (içerik akıştan çıkmıştır).
    // Yeniden yerleşimi burada zorlamazsak scrollTo, henüz güncellenmemiş
    // (küçük) kaydırma aralığına kırpılabilir — sonuç: menü en başa
    // yapışır. scrollHeight okuması yerleşimi senkron olarak tazeler.
    void document.documentElement.scrollHeight;

    // Tek çağrı, anında (behavior:'auto'). İkinci bir smooth kaydırma yok.
    scrollToInstant(y);
    rmaScrollY = y;
}

/* ===== Ürün detay modalı: aç / kapat / yatay geçiş / kaydırma ===== */
// DOM-index tabanlı: aynı ürün birden çok bölümde (öneriler + kendi kategorisi)
// görünebildiği için id yerine kartın gerçek konumu (rmaIdx) esas alınır.
var rmaCards = [];      // o an görünür kart DOM elemanları (sıralı)
var rmaIds   = [];      // rmaCards ile paralel id listesi (prefetch için)
var rmaIdx   = -1;      // açık kartın listedeki konumu
var rmaBusy  = false;   // eşzamanlı geçişleri engelle
var rmaCache = {};      // id -> detay HTML (komşular önceden çekilir)

var RMA_EASE_SETTLE = 'cubic-bezier(0.32, 0.72, 0, 1)';   // yumuşak yerleşme (iOS hissi)
var RMA_EASE_OUT    = 'cubic-bezier(0.4, 0, 0.2, 1)';     // çıkış

var rmaHistoryPushed      = false;  // modal açıkken push edilmiş bir history state var mı
var rmaPendingDismissMode = 'fade'; // popstate ile kapanırken hangi animasyon kullanılacak
var rmaDismissTimer       = null;   // kapanış animasyonu zamanlayıcısı (yeniden açılışta iptal edilir)
var rmaPrevScrollRestore  = null;   // modal açılmadan önceki history.scrollRestoration değeri

/**
 * Modal açıkken tarayıcının kendi kaydırma geri yüklemesini kapatır.
 *
 * Modal açılışında push edilen history state, gövde `position:fixed`
 * iken oluşturulduğu için tarayıcı o girdinin kaydırma konumunu 0 olarak
 * kaydediyor; `history.back()` sırasında da menüyü bir anlığına en başa
 * çekiyordu. Kapanış tamamlanınca eski değer geri verilir — böylece
 * sayfadan çıkıp geri dönen kullanıcı normal geri yüklemeyi kaybetmez.
 */
function rmaHoldScrollRestoration() {
    if (!('scrollRestoration' in history) || rmaPrevScrollRestore !== null) return;
    try {
        rmaPrevScrollRestore = history.scrollRestoration;
        history.scrollRestoration = 'manual';
    } catch (e) { rmaPrevScrollRestore = null; }
}

function rmaReleaseScrollRestoration() {
    if (rmaPrevScrollRestore === null) return;
    try { history.scrollRestoration = rmaPrevScrollRestore; } catch (e) {}
    rmaPrevScrollRestore = null;
}

/**
 * Ürün detayını getirir. prefetch=true olan istekler sunucuda görüntülenme
 * sayacını ARTIRMAZ — sessiz ön yükleme gerçek bir görüntülenme değildir
 * ve her komşu kart için gereksiz bir yazma sorgusu doğuruyordu.
 */
function rmaFetch(id, prefetch, cb) {
    if (rmaCache[id]) { cb(rmaCache[id]); return; }
    // Aynı ürün için istek yoldaysa ikincisi açılmaz.
    if (rmaBekleyen[id]) { rmaBekleyen[id].push({ cb: cb, prefetch: prefetch }); return; }
    var sira = rmaBekleyen[id] = [{ cb: cb, prefetch: prefetch }];

    var payload = { action: 'rma_get_product_details', id: id, security: NONCE, lang: rmaLang(), masa: rmaMasa(), sid: rmaSid };
    if (prefetch) payload.prefetch = '1';

    postForm(payload, function (res) {
        var html = res && res.success ? res.data : null;
        delete rmaBekleyen[id];
        if (html !== null) {
            rmaCache[id] = html;
            // Ön yüklemede yalnızca HTML'i saklamak yetmiyordu: kullanıcı
            // komşu karta geçtiğinde metin anında geliyor ama görsel o an
            // ilk kez indirilmeye başlıyordu. Görseli de şimdiden tarayıcı
            // önbelleğine düşür.
            if (prefetch === true) rmaWarmImage(html);
        }
        sira.forEach(function (b) {
            // Ön yükleme başarısızsa gerçek açılış kendi isteğini yapar.
            if (html === null && prefetch && !b.prefetch) { rmaFetch(id, false, b.cb); return; }
            b.cb(html);
        });
    });
}

/**
 * Ekrandaki kartların detayını tarayıcı boştayken TEK istekle alır.
 * Veri tasarrufu açıkken çalışmaz; görsel indirilmez.
 */
function rmaTopluOnYukle() {
    var ag = navigator.connection;
    if ((ag && ag.saveData) || !content) return;

    var ids = [], kartlar = qsa('.rma-card', content);
    for (var i = 0; i < kartlar.length && ids.length < 8; i++) {
        var r = kartlar[i].getBoundingClientRect();
        if (r.top > window.innerHeight) break;
        var id = String(kartlar[i].getAttribute('data-id'));
        if (r.bottom > 0 && !rmaCache[id] && !rmaBekleyen[id]) ids.push(id);
    }
    if (!ids.length) return;

    var bekleyen = ids.map(function (id) { return (rmaBekleyen[id] = []); });
    var birakildi = false;

    // Bekleyen kartlar ya yanıttan beslenir ya da kendi isteğini açar.
    function dagit(veri) {
        if (birakildi) return;
        birakildi = true;
        ids.forEach(function (id, n) {
            var html = typeof veri[id] === 'string' && veri[id] ? veri[id] : null;
            delete rmaBekleyen[id];
            if (html !== null) rmaCache[id] = html;
            bekleyen[n].forEach(function (b) {
                if (html === null) { rmaFetch(id, b.prefetch, b.cb); return; }
                b.cb(html);
            });
        });
    }

    // Toplu yanıt gecikir ya da kaybolursa pencere önizlemede takılmaz.
    var sigorta = setTimeout(function () { dagit({}); }, 2000);

    postForm({ action: 'rma_get_product_details_batch', ids: ids.join(','), security: NONCE, lang: rmaLang(), masa: rmaMasa(), sid: rmaSid }, function (res) {
        clearTimeout(sigorta);
        dagit((res && res.success && res.data && typeof res.data === 'object') ? res.data : {});
        rmaYukseklikTahmini(rmaCache[ids[0]]);
    });
}

/**
 * İlk dokunuştan önce detayın yüksekliğini öğrenir: kapalı pencereye görünmez
 * basılır, sepet gibi ekler olayla bağlanır, ölçülüp silinir.
 */
function rmaYukseklikTahmini(html) {
    var inner = modal ? qs('.rma-modal-inner', modal) : null;
    if (!html || !inner || rmaSonYukseklik || modal.classList.contains('open')) return;

    var sablon = document.createElement('template');
    sablon.innerHTML = html;
    // Görsel kutusunun yüksekliği CSS'te sabit; dosya indirilmesin.
    qsa('img', sablon.content).forEach(function (img) { img.removeAttribute('src'); img.removeAttribute('srcset'); });

    modal.style.visibility = 'hidden';
    modal.style.display = 'flex';
    inner.innerHTML = '';
    inner.appendChild(sablon.content);
    document.dispatchEvent(new CustomEvent('rma:detay-basildi'));
    rmaSonYukseklik = inner.offsetHeight;
    inner.innerHTML = '';
    modal.style.visibility = '';
    modal.style.display = '';
}

function rmaTopluKur() {
    var zaman = 0;
    function bos() {
        if (window.requestIdleCallback) window.requestIdleCallback(rmaTopluOnYukle, { timeout: 2000 });
        else rmaTopluOnYukle();
    }
    function planla() { clearTimeout(zaman); zaman = setTimeout(bos, 600); }
    if (document.readyState === 'complete') planla();
    else window.addEventListener('load', planla);
    window.addEventListener('scroll', planla, { passive: true });
}

/**
 * Detay HTML'indeki ana ürün görselini arka planda indirtir (yalnızca
 * tarayıcı önbelleğini ısıtmak için; DOM'a hiçbir şey eklenmez).
 * srcset/sizes de kopyalanır, böylece ısıtılan dosya modalın gerçekten
 * göstereceği dosyayla aynı olur.
 *
 * @param {string} html Sunucudan gelen detay HTML'i.
 */
function rmaWarmImage(html) {
    if (!html) return;

    var tpl = document.createElement('template');
    if (!('content' in tpl)) return;   // çok eski tarayıcı: ısıtmayı atla

    tpl.innerHTML = html;              // template içeriği inert: kendisi indirmez
    var src = tpl.content.querySelector('img.rma-modal-img');
    if (!src) return;

    var warm = new Image();
    var ss   = src.getAttribute('srcset');
    var sz   = src.getAttribute('sizes');
    if (sz) warm.sizes  = sz;
    if (ss) warm.srcset = ss;
    warm.src = src.getAttribute('src') || '';
}

/**
 * Modal görselini "yükleniyor" durumuna alır: kartın ZATEN indirilmiş
 * küçük görseli bulanık zemin (blur-up) olarak gösterilir, büyük görsel
 * yüklenince yerine yumuşakça geçer. İndirme süresi değişmez ama
 * kullanıcı boş bir kutuya bakmaz.
 *
 * @param {number} idx rmaCards içindeki konum (küçük görselin kaynağı).
 */
function rmaPrepImage(idx) {
    var img = modal ? qs('.rma-modal-img', modal) : null;
    if (!img) return;

    var holder = img.parentNode;
    if (img.classList && img.classList.contains('rma-img-placeholder')) {
        if (holder && holder.classList) holder.classList.remove('rma-img-loading');
        return;
    }

    var card   = rmaCards[idx];
    var thumb  = card ? qs('.rma-card-img', card) : null;
    var ph     = thumb ? (thumb.currentSrc || thumb.src) : '';

    if (holder && holder.classList) {
        if (ph) holder.style.setProperty('--rma-ph', 'url("' + ph.replace(/"/g, '%22') + '")');
        else    holder.style.removeProperty('--rma-ph');
        holder.classList.toggle('rma-has-ph', !!ph);
        holder.classList.add('rma-img-loading');
    }

    function done() {
        if (holder && holder.classList) holder.classList.remove('rma-img-loading');
    }

    // Görsel önbellekten geldiyse (ön ısıtma işe yaradıysa) load olayı
    // hiç tetiklenmeyebilir — tamamlanmışsa hemen göster.
    if (img.complete && img.naturalWidth > 0) { done(); return; }
    img.addEventListener('load',  done, { once: true });
    img.addEventListener('error', done, { once: true });
}

// onbellekten=true: detay önceden yüklendiği için sunucuya detay isteği gitmedi,
// yani tıklama orada sayılmadı. tik=1 ile aynı istekte sayılması istenir.
function rmaAnalitikDetay(id, onbellekten) {
    var an = window.qrmsAnalitikOnyuz;
    if (!an || typeof an.yaz !== 'function' || !id) return;
    an.yaz('item_detail_open', { item_id: String(id), tik: onbellekten ? 1 : 0 });
}

// Açık kartın komşularını (önceki + sonraki) sessizce önceden yükle —
// böylece kaydırınca AJAX beklemesi olmadan anında yumuşak geçiş olur.
function rmaPrefetch(idx) {
    [ idx - 1, idx + 1 ].forEach(function (i) {
        if (i >= 0 && i < rmaIds.length) {
            var id = rmaIds[i];
            if (!rmaCache[id]) rmaFetch(id, true, function () {});
        }
    });
}

var rmaBekleyen = {};   // yoldaki detay istekleri
var rmaIstek = 0;   // yalnız son istenen ürünün yanıtı basılır
var rmaSonYukseklik = 0;   // son detayın doğal yüksekliği: sonraki önizleme aynı yeri ayırır

// Ayrılan min-height ölçüme karışmaz; kısa üründe öğrenilen değer küçülür.
function rmaYukseklikOgren() {
    var inner = modal ? qs('.rma-modal-inner', modal) : null;
    if (!inner || !qs('.rma-modal-body[data-id]', inner)) return;
    var ayrilan = inner.style.minHeight;
    var kaydirma = modalBox.scrollTop;
    inner.style.minHeight = '';
    if (inner.offsetHeight) rmaSonYukseklik = inner.offsetHeight;
    inner.style.minHeight = ayrilan;
    modalBox.scrollTop = kaydirma;
}

// Ürün değişirken ve pencere kapanırken: son hâli (geç eklenenlerle) öğren, ayrılan yeri bırak.
function rmaYukseklikBirak() {
    var inner = modal ? qs('.rma-modal-inner', modal) : null;
    if (!inner) return;
    rmaYukseklikOgren();
    inner.style.minHeight = '';
}

/*
 * Detay sunucudan gelene kadar kutu boş kalmasın: görsel, ad, fiyat ve açıklama
 * zaten ekrandaki karttan alınır. .rma-modal-body KULLANILMAZ; sepet gibi ekler
 * düğmelerini o sınıfa bağlar ve ürün kimliği henüz yoktur.
 */
function rmaOnizleme(idx) {
    var inner = modal ? qs('.rma-modal-inner', modal) : null;
    var card  = rmaCards[idx];
    if (!inner || !card) return;

    function ekle(kap, etiket, sinif, metin) {
        var el = document.createElement(etiket);
        el.className = sinif;
        if (metin) el.textContent = metin;
        kap.appendChild(el);
        return el;
    }

    var kutu = document.createElement('div');
    kutu.className = 'rma-modal-onizleme';
    // Telefonda ayrılan yer .rma-modal-inner'da durur: detay basılınca kalır, kısa ürün kutuyu
    // küçültüp başlığı aşağı kaydırmaz. 640 px üstünde yalnız önizleme kutusu (eski davranış).
    if (!rmaSonYukseklik) modalBox.classList.add('rma-tam-boy');
    else if (window.matchMedia('(max-width: 639px)').matches) inner.style.minHeight = rmaSonYukseklik + 'px';
    else kutu.style.minHeight = rmaSonYukseklik + 'px';

    var gorsel = ekle(kutu, 'div', 'rma-modal-img-wrap');
    var thumb  = qs('img.rma-card-img', card);
    if (thumb) {
        var img = ekle(gorsel, 'img', 'rma-modal-img');
        img.alt = '';
        img.src = thumb.currentSrc || thumb.src;
    } else {
        ekle(gorsel, 'div', 'rma-modal-img rma-img-placeholder');
    }

    var govde  = ekle(kutu, 'div', 'rma-modal-govde');
    var baslik = qs('.rma-card-title', card);
    if (baslik) ekle(govde, 'h2', 'rma-modal-title', baslik.textContent.trim());

    // Fiyat grubu kopyalanır: üstü çizili eski fiyat ve kombin görünümü korunur.
    var grup = qs('.rma-card-price-group', card);
    if (grup) {
        var fiyat = ekle(govde, 'p', 'rma-modal-price');
        qsa(':scope > :not(.rma-card-prep)', grup).forEach(function (n) {
            var k = n.cloneNode(true);
            if (k.classList.contains('rma-card-price') && !k.classList.contains('rma-price-new')) {
                fiyat.appendChild(document.createTextNode(k.textContent));
            } else {
                k.classList.remove('rma-card-price');
                fiyat.appendChild(k);
            }
        });
    }

    var aciklama = qs('.rma-card-desc', card);
    if (aciklama && aciklama.textContent.trim()) ekle(govde, 'p', 'rma-modal-desc', aciklama.textContent.trim());

    var iskelet = ekle(govde, 'div', 'rma-modal-iskelet');
    iskelet.setAttribute('aria-hidden', 'true');
    for (var i = 0; i < 3; i++) ekle(iskelet, 'span', '');

    inner.innerHTML = '';
    inner.appendChild(kutu);
    modalBox.scrollTop = 0;
}

// İçeriği doğrudan yerleştir (ilk açılış). idx = rmaCards içindeki konum.
function rmaShow(idx) {
    var id = rmaIds[idx];
    if (id == null) return;
    var onbellekten = !!rmaCache[id] || !!rmaBekleyen[id];
    var sira = ++rmaIstek;
    rmaYukseklikBirak();
    if (!rmaCache[id]) rmaOnizleme(idx);
    rmaFetch(id, false, function (html) {
        if (sira !== rmaIstek) return;
        var inner = qs('.rma-modal-inner', modal);
        if (html == null) {
            var hata = document.createElement('p');
            hata.className = 'rma-modal-desc';
            hata.textContent = rmaText('loadError', 'Yükleme hatası oluştu. Lütfen sayfayı yenileyin.');
            var govde = inner && qs('.rma-modal-govde', inner);
            if (govde) {
                var iskelet = qs('.rma-modal-iskelet', govde);
                if (iskelet) iskelet.remove();
                govde.appendChild(hata);
            }
            return;
        }
        if (inner) {
            inner.innerHTML = html;
            document.dispatchEvent(new CustomEvent('rma:detay-basildi'));
            rmaYukseklikOgren();
        }
        if (modalBox) modalBox.scrollTop = 0;
        rmaIdx = idx;
        rmaPrepImage(idx);
        rmaPrefetch(idx);
        rmaAnalitikDetay(id, onbellekten);
    });
}

// Sürükleme iptal edilince kutuyu merkeze yumuşakça geri yaylandır
function rmaSpringBack() {
    if (!modalBox) return;
    modalBox.style.transition = 'transform .34s ' + RMA_EASE_SETTLE + ', opacity .34s ease-out';
    modalBox.style.transform  = 'translate(0,0)';
    modalBox.style.opacity    = '1';
}

// Yatay geçiş — kutu tabanlı carousel: mevcut kart kayma yönünde savrulur,
// yeni kart (önceden cache'lenmiş) karşı taraftan yumuşakça yerleşir.
function rmaSwipe(step) {
    if (rmaBusy) return;
    var ni = rmaIdx + step;
    if (ni < 0 || ni >= rmaIds.length) { rmaSpringBack(); return; }
    if (!modalBox) return;

    var w    = modalBox.offsetWidth || 360;
    var outX = step > 0 ? -w * 0.55 : w * 0.55;   // mevcut kartın savrulma yönü
    var inX  = step > 0 ?  w * 0.55 : -w * 0.55;  // yeni kartın giriş yönü

    rmaBusy = true;
    rmaIstek++;   // bekleyen ilk açılış yanıtı yeni kartın üstüne yazmasın
    var id = rmaIds[ni];
    var onbellekten = !!rmaCache[id] || !!rmaBekleyen[id];

    // 1) mevcut kartı kayma yönünde savur + solup git
    modalBox.style.transition = 'transform .20s ' + RMA_EASE_OUT + ', opacity .20s ease-out';
    modalBox.style.transform  = 'translateX(' + outX + 'px)';
    modalBox.style.opacity    = '0';

    var swapped = false;
    function doSwap(html) {
        if (swapped) return;
        swapped = true;

        if (html != null) {
            var inner = qs('.rma-modal-inner', modal);
            if (inner) {
                rmaYukseklikBirak();
                inner.innerHTML = html;
                document.dispatchEvent(new CustomEvent('rma:detay-basildi'));
                rmaYukseklikOgren();
            }
            modalBox.scrollTop = 0;
            rmaPrepImage(ni);
            rmaAnalitikDetay(id, onbellekten);
        }
        // 2) yeni kartı karşı tarafa ışınla (animasyonsuz)
        modalBox.style.transition = 'none';
        modalBox.style.transform  = 'translateX(' + inX + 'px)';
        modalBox.style.opacity    = '0';
        void modalBox.offsetHeight; // reflow
        // 3) merkeze yumuşakça yerleş
        modalBox.style.transition = 'transform .36s ' + RMA_EASE_SETTLE + ', opacity .30s ease-out';
        modalBox.style.transform  = 'translateX(0)';
        modalBox.style.opacity    = '1';
        rmaIdx = ni;
        rmaPrefetch(ni);
        setTimeout(function () { rmaBusy = false; }, 360);
    }

    // içerik hazır olması ile savrulma süresi (min 180ms) senkronize edilir
    var htmlReady = null, htmlDone = false, timeDone = false;
    rmaFetch(id, false, function (html) { htmlReady = html; htmlDone = true; if (timeDone) doSwap(htmlReady); });
    setTimeout(function () { timeDone = true; if (htmlDone) doSwap(htmlReady); }, 180);
}

function openModal(el) {
    rmaCards = qsa('.rma-card', content);
    rmaIds   = rmaCards.map(function (c) { return String(c.getAttribute('data-id')); });
    rmaIdx   = rmaCards.indexOf(el);           // tıklanan kartın gerçek konumu
    if (rmaIdx < 0) rmaIdx = 0;

    // Devam eden bir kapanış varsa iptal et: aksi halde 300 ms sonra
    // tetiklenen zamanlayıcı, yeni açılan modalı kapatır ve kilidi
    // yanlış konumla çözerdi.
    if (rmaDismissTimer) { clearTimeout(rmaDismissTimer); rmaDismissTimer = null; }

    // önceki kapatmadan kalan inline stilleri temizle
    if (modalBox) {
        modalBox.style.transition = '';
        modalBox.style.transform  = '';
        modalBox.style.opacity    = '';
    }
    modal.classList.remove('rma-closing');
    if (modalBox) modalBox.classList.remove('rma-tam-boy');

    rmaShow(rmaIdx);
    modal.classList.add('open');
    lockBodyScroll();
    rmaInitGestures();

    // Geri tuşu ile kapatma: modal açılırken sahte bir history state push edilir.
    // Kullanıcı geri tuşuna basınca sayfadan çıkmak yerine bu state pop edilir
    // ve aşağıdaki 'popstate' dinleyicisi modalı kapatır.
    if (!rmaHistoryPushed) {
        rmaHoldScrollRestoration();
        history.pushState({ rmaModal: true }, '');
        rmaHistoryPushed = true;
    }
}

// Klavye okları da aynı yumuşak geçişi kullanır
function rmaNav(step) {
    if (rmaIdx < 0 || rmaBusy) return false;
    var ni = rmaIdx + step;
    if (ni < 0 || ni >= rmaIds.length) return false;
    rmaSwipe(step);
    return true;
}

/**
 * Modalda en son görülen kart için NİHAİ kaydırma konumunu hesaplar —
 * kaydırmayı kendisi YAPMAZ. Böylece hedef, gövde hâlâ `position:fixed`
 * iken hesaplanıp kilit açılışıyla birlikte tek seferde uygulanabilir.
 *
 * @param {number} idx   rmaCards içindeki konum.
 * @param {number} baseY Ölçümün referans aldığı belge konumu. Gövde
 *                       kilitliyken window.scrollY 0 olduğu için kilit
 *                       anındaki konum (rmaScrollY) geçilmelidir.
 * @return {number} Hedef konum; kart zaten tamamen görünürse baseY.
 */
function rmaCardTargetY(idx, baseY) {
    var el = rmaCards[idx];
    if (!el) return baseY;

    var rect    = el.getBoundingClientRect();
    var navH    = navHeight();
    var cardTop = rect.top + baseY;   // belge koordinatı
    var cardH   = rect.height;
    var visTop  = baseY + navH + 12;
    var visBot  = baseY + window.innerHeight - 12;

    // kart zaten tamamen görünüyorsa konumu değiştirme
    if (cardTop >= visTop && (cardTop + cardH) <= visBot) return baseY;
    return Math.max(0, cardTop - navH - 24);
}

// Menüyü, modalda en son görülen kartı görünür kılacak konuma ANINDA
// kaydırır. Kapanış akışı artık bunu çağırmıyor (kaydırma tek çağrıyla
// unlockBodyScroll içinde yapılıyor); imza dış kullanım için korundu.
function rmaScrollToCard(idx) {
    var base   = scrollY();
    var target = rmaCardTargetY(idx, base);
    if (target !== base) scrollToInstant(target);
}

// Animasyonlu kapatma. mode: 'down' (aşağı kaydırarak) | 'fade' (buton/overlay/esc)
function rmaDismiss(mode) {
    // Modal zaten kapanıyorsa veya kapalıysa tekrar çalıştırma
    // (requestClose -> history.back() -> popstate zincirinde çift tetiklenmeyi önler)
    if (!modal.classList.contains('open') || modal.classList.contains('rma-closing')) return;

    var lastIdx = (rmaIdx >= 0 && rmaIdx < rmaCards.length) ? rmaIdx : -1;

    if (modalBox) {
        modalBox.style.transition = 'transform .30s ' + RMA_EASE_OUT + ', opacity .28s ease-out';
        modalBox.style.transform  = (mode === 'down') ? 'translateY(100%)' : 'translateY(14px) scale(0.985)';
        modalBox.style.opacity    = '0';
    }
    modal.classList.add('rma-closing');   // overlay arka planı solar

    clearTimeout(rmaDismissTimer);
    rmaDismissTimer = setTimeout(function () {
        rmaDismissTimer = null;

        rmaYukseklikBirak();
        modal.classList.remove('open');
        modal.classList.remove('rma-closing');
        if (modalBox) {
            modalBox.style.transition = '';
            modalBox.style.transform  = '';
            modalBox.style.opacity    = '';
        }
        var inner = qs('.rma-modal-inner', modal);
        if (inner) inner.innerHTML = '';

        // Hedef konum, gövde HÂLÂ fixed iken hesaplanır; kilit açılışı ve
        // kaydırma tek adımda olur. Önceki sürüm önce kilit anındaki
        // konuma dönüp ardından rAF içinde karta smooth kaydırıyordu —
        // arka arkaya iki scrollTo, "önce başa, sonra ürüne" çift
        // zıplamasının kaynağıydı.
        var targetY = (lastIdx >= 0) ? rmaCardTargetY(lastIdx, rmaScrollY) : rmaScrollY;
        unlockBodyScroll(targetY);
        rmaReleaseScrollRestoration();
    }, 300);
}

// Kapatma isteklerinin tek giriş noktası. Modal açılışında bir history state
// push edildiyse önce history.back() çağrılır (fiziksel/UI geri tuşuyla aynı
// davranış); asıl kapanma animasyonu popstate dinleyicisinde tetiklenir.
// State push edilmemişse (beklenmedik durum) doğrudan kapatılır.
function requestClose(mode) {
    rmaPendingDismissMode = mode || 'fade';
    if (rmaHistoryPushed) {
        rmaHistoryPushed = false;
        history.back();
    } else {
        rmaDismiss(rmaPendingDismissMode);
    }
}

function closeModal() { requestClose('fade'); }

/* Dokunmatik jestler: en üstteyken aşağı çekme = kapat, yatay kaydırma = ürün geçişi.
   Mesafe eşiği + hız (flick) algısı ile premium his. */
function rmaInitGestures() {
    if (!modalBox || modalBox.dataset.rmaGest) return;
    modalBox.dataset.rmaGest = '1';

    var box = modalBox;
    var startX = 0, startY = 0, dx = 0, dy = 0, axis = null, active = false, atTop = false, startT = 0;
    var H_THRESH = 45, V_THRESH = 95, H_VELO = 0.35, V_VELO = 0.5;

    box.addEventListener('touchstart', function (e) {
        if (rmaBusy || e.touches.length !== 1) { active = false; return; }
        startX = e.touches[0].clientX;
        startY = e.touches[0].clientY;
        dx = 0; dy = 0; axis = null; active = true;
        atTop  = box.scrollTop <= 0;
        startT = Date.now();
        box.style.transition = 'none';
    }, { passive: true });

    box.addEventListener('touchmove', function (e) {
        if (!active) return;
        dx = e.touches[0].clientX - startX;
        dy = e.touches[0].clientY - startY;
        if (!axis) {
            if (Math.abs(dx) > Math.abs(dy) && Math.abs(dx) > 8) { axis = 'x'; }
            else if (Math.abs(dy) > Math.abs(dx) && Math.abs(dy) > 8) {
                if (atTop && dy > 0) { axis = 'y'; } else { active = false; return; }
            } else { return; }
        }
        if (axis === 'x') {
            e.preventDefault();
            var rx = dx;
            // uçlarda kauçuk direnç
            if ((rmaIdx <= 0 && dx > 0) || (rmaIdx >= rmaIds.length - 1 && dx < 0)) rx = dx * 0.28;
            box.style.transform = 'translateX(' + rx + 'px)';
            box.style.opacity   = String(Math.max(0.55, 1 - Math.abs(rx) / 900));
        } else if (axis === 'y') {
            e.preventDefault();
            var mv = Math.max(0, dy);
            box.style.transform = 'translateY(' + mv + 'px)';
            box.style.opacity   = String(Math.max(0.45, 1 - mv / 500));
        }
    }, { passive: false });

    box.addEventListener('touchend', function () {
        if (!active) return;
        active = false;
        var dt = Math.max(1, Date.now() - startT);
        if (axis === 'y') {
            var vy = dy / dt;
            if (dy > V_THRESH || vy > V_VELO) { requestClose('down'); }
            else { rmaSpringBack(); }
        } else if (axis === 'x') {
            var vx = dx / dt;
            if (Math.abs(dx) > H_THRESH || Math.abs(vx) > H_VELO) { rmaSwipe(dx < 0 ? 1 : -1); }
            else { rmaSpringBack(); }
        }
        axis = null;
    });
}

/* -----------------------------------------------------------------
   SAYFA AÇILIŞI — KAYDIRMA KONUMU
   Tarayıcı önceki ziyaretteki kaydırmayı (scroll restoration /
   bfcache) geri yükleyebiliyor; kullanıcı banner yerine ilk kategori
   bölümünde ("Ana Yemek" vb.) açılıyordu. Menü sayfasında açılışta
   her zaman en üstten başlanır; kategori butonlarına tıklama etkilenmez.
----------------------------------------------------------------- */
var rmaPageScrollInited = false;

function rmaEnsurePageTop() {
    if (window.location.hash) {
        try {
            history.replaceState(null, '', window.location.pathname + window.location.search);
        } catch (e) {}
    }
    scrollToInstant(0);
}

function rmaInitPageScroll() {
    if (rmaPageScrollInited) return;
    rmaPageScrollInited = true;

    if ('scrollRestoration' in history) {
        try { history.scrollRestoration = 'manual'; } catch (e) {}
    }

    rmaEnsurePageTop();

    window.addEventListener('pageshow', function (e) {
        if (e.persisted) rmaEnsurePageTop();
    }, { passive: true });

    // Bazı tarayıcılar scrollRestoration'ı load'ta yine uygular.
    window.addEventListener('load', function () {
        rmaEnsurePageTop();
    }, { once: true, passive: true });
}

/* -----------------------------------------------------------------
   BAŞLAT
----------------------------------------------------------------- */
function init() {
    rmaInitPageScroll();

    wrap          = qs('.rma-wrap');
    filterTrigger = qs('#rma-filter-trigger');
    filterBadge   = qs('#rma-filter-badge');
    chipBar       = qs('#rma-active-chips');
    panelOverlay  = qs('#rma-panel-overlay');
    panelSheet    = qs('#rma-panel-sheet');
    nav           = qs('#rma-nav');
    navWrapper    = qs('.rma-nav-wrapper');
    content       = qs('#rma-content');
    loader        = qs('#rma-loader');
    modal         = qs('#rma-modal');
    modalBox      = modal ? qs('.rma-modal-box', modal) : null;

    // Sabit nav'ın bulanık arka plan katmanı (yalnızca sabitlik açıkken).
    if (STICKY_ON && navWrapper && nav) {
        navBlur = document.createElement('div');
        navBlur.className = 'rma-nav-blur';
        navBlur.setAttribute('aria-hidden', 'true');
        navWrapper.insertBefore(navBlur, nav);
    }

    // Menü bu sayfada yoksa hiçbir dinleyici kurma. (Örn. yalnızca
    // [rma_qr_notice] kısa kodunun bulunduğu sayfalar.)
    if (!content || !nav || !loader) return;

    bindEvents();
    rmaInitGestures();

    if (filterTrigger) filterTrigger.addEventListener('click', openPanel);
    if (panelOverlay)  panelOverlay.addEventListener('click', closePanel);

    // Scroll: requestAnimationFrame throttle — kare başına en fazla bir
    // hesaplama. Dinleyici passive: tarayıcı kaydırmayı beklemeden sürdürür.
    var rmaTicking = false;
    window.addEventListener('scroll', function () {
        if (rmaTicking) return;
        rmaTicking = true;
        window.requestAnimationFrame(function () {
            onScroll();
            rmaTicking = false;
        });
    }, { passive: true });

    window.addEventListener('resize', function () {
        recalcNavOffset();
        scheduleMeasure();
        onScroll();
    }, { passive: true });

    // Header gizlenip göründüğünde (sınıf) çubuk yeni alt kenara geçer; boyu
    // değiştiğinde ya da duyuru çubuğu kalktığında ölçüler yenilenir.
    var header = qs('.hfb-header');
    if (header && window.MutationObserver) {
        var sonSinif = header.className;
        new MutationObserver(function () {
            if (header.className === sonSinif) return;
            sonSinif = header.className;
            onScroll();
        }).observe(header, { attributes: true, attributeFilter: ['class'] });
    }
    if (header && window.ResizeObserver) {
        var gozcu = new ResizeObserver(function () {
            recalcNavOffset();
            scheduleMeasure();
            onScroll();
        });
        gozcu.observe(header);
        if (header.parentNode) gozcu.observe(header.parentNode);
    }

    // Yazı tipleri yerleşince bölüm konumları kayabilir.
    if (document.fonts && document.fonts.ready && typeof document.fonts.ready.then === 'function') {
        document.fonts.ready.then(scheduleMeasure);
    }

    loadAll(true);
    rmaTopluKur();

}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}

})();
