/**
 * Header Footer Builder — ön yüz davranışı.
 *
 * Elementor notu: editör/önizleme çerçevesinde widget'lar AJAX ile yeniden
 * basılır ve DOMContentLoaded bir daha çalışmaz. Bu yüzden init idempotent
 * (data-hfb-ready) ve Elementor'un frontend kancalarına da bağlı. Editörde
 * gövde kaydırma kilidi kurulmaz — tuvalin kendi kaydırması bozulmasın.
 */
(function () {
  'use strict';

  var READY_FLAG = 'hfbReady';
  var SCROLL_LOCK_CLASS = 'hfb-scroll-locked';
  var hfbScrollY = 0;
  var hfbScrollLockCount = 0;

  function isEditor(wrap) {
    if (wrap.querySelector('.hfb-header--editor')) {
      return true;
    }

    if (wrap.closest && wrap.closest('#hfb-preview-stage')) {
      return true;
    }

    try {
      return !!(window.elementorFrontend &&
        typeof window.elementorFrontend.isEditMode === 'function' &&
        window.elementorFrontend.isEditMode());
    } catch (e) {
      return false;
    }
  }

  function getScrollbarWidth() {
    return Math.max(0, window.innerWidth - document.documentElement.clientWidth);
  }

  /**
   * iOS Safari dahil: gövdeyi position:fixed yapıp kaydırma konumunu saklar.
   * Zaten kilitliyken tekrar çağrılırsa scrollY okunmaz (0 döner).
   */
  function lockBodyScroll() {
    if (hfbScrollLockCount > 0) {
      hfbScrollLockCount++;
      return;
    }
    hfbScrollLockCount = 1;

    hfbScrollY = window.scrollY || window.pageYOffset || 0;

    var body = document.body;
    var pad = getScrollbarWidth();

    body.classList.add(SCROLL_LOCK_CLASS);
    if (pad > 0) {
      body.style.paddingRight = pad + 'px';
    }

    body.style.position = 'fixed';
    body.style.top = (-hfbScrollY) + 'px';
    body.style.left = '0';
    body.style.right = '0';
    body.style.width = '100%';
    body.style.overflow = 'hidden';
  }

  /**
   * Kilidi açar ve kullanıcıyı kilit anındaki kaydırma konumuna döndürür.
   */
  function unlockBodyScroll() {
    if (hfbScrollLockCount <= 0) {
      return;
    }
    hfbScrollLockCount--;
    if (hfbScrollLockCount > 0) {
      return;
    }

    var y = hfbScrollY;
    var body = document.body;
    var s = body.style;

    s.position = '';
    s.top = '';
    s.left = '';
    s.right = '';
    s.width = '';
    s.overflow = '';
    s.paddingRight = '';
    body.classList.remove(SCROLL_LOCK_CLASS);

    void document.documentElement.scrollHeight;
    window.scrollTo(0, y);
  }

  function initSubmenus(panel) {
    var items = panel.querySelectorAll('.menu-item-has-children > a');

    Array.prototype.forEach.call(items, function (link) {
      var parent = link.parentElement;
      var submenu = parent ? parent.querySelector('.sub-menu') : null;

      if (!submenu) {
        return;
      }

      link.setAttribute('aria-expanded', 'false');
      link.setAttribute('aria-haspopup', 'true');

      // Üst öğeye dokunmak yalnızca listeyi açar; kendi sayfası varsa listenin
      // başına bağlantısı eklenir, yoksa o sayfaya mobilde hiç ulaşılamaz.
      var adres = link.getAttribute('href') || '';
      if (adres && adres.charAt(0) !== '#' && adres.indexOf('javascript:') !== 0) {
        var oge = document.createElement('li');
        var kopya = document.createElement('a');
        oge.className = 'menu-item hfb-ust-baglanti';
        kopya.href = adres;
        kopya.textContent = link.textContent.trim();
        oge.appendChild(kopya);
        submenu.insertBefore(oge, submenu.firstChild);
      }

      link.addEventListener('click', function (e) {
        e.preventDefault();

        var isOpen = parent.classList.contains('is-open');

        Array.prototype.forEach.call(
          panel.querySelectorAll('.menu-item-has-children.is-open'),
          function (openItem) {
            // Üst öğeler açık kalır: iç içe menüde alt dalı açmak dalı kapatmasın.
            if (!openItem.contains(parent)) {
              openItem.classList.remove('is-open');
              var openLink = openItem.querySelector('a');
              if (openLink) {
                openLink.setAttribute('aria-expanded', 'false');
              }
            }
          }
        );

        if (isOpen) {
          parent.classList.remove('is-open');
        } else {
          parent.classList.add('is-open');
        }

        link.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
      });
    });
  }

  function initHeaderWrap(wrap) {
    if (!wrap || wrap.dataset[READY_FLAG] === '1') {
      return;
    }
    wrap.dataset[READY_FLAG] = '1';

    var header = wrap.querySelector('.hfb-header');
    var toggle = wrap.querySelector('.hfb-header__toggle');
    var panel = wrap.querySelector('.hfb-mobile-panel');

    if (!header || !toggle || !panel) {
      return;
    }

    var closeBtn = panel.querySelector('.hfb-mobile-panel__close');
    var backdrop = panel.querySelector('.hfb-mobile-panel__backdrop');
    var editor = isEditor(wrap);

    initSubmenus(panel);

    if (!toggle.getAttribute('data-label-open')) {
      toggle.setAttribute('data-label-open', toggle.getAttribute('aria-label') || 'Menüyü aç');
      // Kapat: PHP aria (hfb_cevir_ui). Sabit TR yazılmaz — adım 4 tampon
      // aria'yı görmez; burada etiket zaten sunucuda basıldı.
      var closeFromPhp = closeBtn ? closeBtn.getAttribute('aria-label') : '';
      toggle.setAttribute('data-label-close', closeFromPhp || 'Menüyü kapat');
    }

    function openPanel() {
      panel.classList.add('is-open');
      panel.setAttribute('aria-hidden', 'false');
      toggle.setAttribute('aria-expanded', 'true');
      toggle.setAttribute('aria-label', toggle.getAttribute('data-label-close'));

      if (!editor) {
        lockBodyScroll();
        // aria-modal diyalog: odak kapat düğmesine taşınır (klavye/ekran okuyucu
        // kullanıcısı panele ulaşabilsin). Geçiş bitmeden odaklanmak
        // visibility:hidden yüzünden başarısız olabilir; stil hesaplandıktan sonra dene.
        window.setTimeout(function () {
          if (closeBtn && panel.classList.contains('is-open')) {
            closeBtn.focus({ preventScroll: true });
          }
        }, 60);
      }
    }

    function closePanel() {
      panel.classList.remove('is-open');
      panel.setAttribute('aria-hidden', 'true');
      toggle.setAttribute('aria-expanded', 'false');
      toggle.setAttribute('aria-label', toggle.getAttribute('data-label-open'));

      var odakPanelde = panel.contains(document.activeElement);

      if (!editor) {
        unlockBodyScroll();
      }

      if (odakPanelde) {
        toggle.focus({ preventScroll: true });
      }

      Array.prototype.forEach.call(
        panel.querySelectorAll('.menu-item-has-children.is-open'),
        function (item) {
          item.classList.remove('is-open');
          var link = item.querySelector('a');
          if (link) {
            link.setAttribute('aria-expanded', 'false');
          }
        }
      );
    }

    toggle.addEventListener('click', function () {
      if (panel.classList.contains('is-open')) {
        closePanel();
      } else {
        openPanel();
      }
    });

    if (closeBtn) {
      closeBtn.addEventListener('click', closePanel);
    }

    if (backdrop) {
      backdrop.addEventListener('click', closePanel);
    }

    document.addEventListener('keydown', function (e) {
      if ((e.key === 'Escape' || e.key === 'Esc') && panel.classList.contains('is-open')) {
        closePanel();
      }
    });

    panel.addEventListener('click', function (e) {
      var link = e.target.closest('.hfb-mobile-panel__nav a');
      if (!link || !panel.classList.contains('is-open')) {
        return;
      }

      var li = link.parentElement;
      if (li && li.classList.contains('menu-item-has-children') && li.firstElementChild === link) {
        return;
      }

      closePanel();
    });

    // Odak tuzağı: panel açıkken Tab/Shift+Tab panelin içinde döner.
    panel.addEventListener('keydown', function (e) {
      if (e.key !== 'Tab' || !panel.classList.contains('is-open')) {
        return;
      }
      var odaklanabilir = panel.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
      );
      var gorunur = Array.prototype.filter.call(odaklanabilir, function (el) {
        return el.offsetWidth > 0 || el.offsetHeight > 0 || el === document.activeElement;
      });
      if (!gorunur.length) {
        return;
      }
      var ilk = gorunur[0];
      var son = gorunur[gorunur.length - 1];
      if (e.shiftKey && document.activeElement === ilk) {
        e.preventDefault();
        son.focus();
      } else if (!e.shiftKey && document.activeElement === son) {
        e.preventDefault();
        ilk.focus();
      }
    });

    // Ekran döndürme / pencere büyütme: hamburger gizlenince açık panel ve gövde
    // kilidi takılı kalmasın.
    window.addEventListener('resize', function () {
      if (panel.classList.contains('is-open') && toggle.offsetWidth === 0 && toggle.offsetHeight === 0) {
        closePanel();
      }
    });

    // "İçeriğe geç": ilk ana içerik alanını bulur; yoksa header'dan sonraki ilk öğeye gider.
    var skip = wrap.querySelector('[data-hfb-skip]');
    if (skip) {
      skip.addEventListener('click', function (e) {
        var hedef = document.querySelector('main, [role="main"], #main, #content, .site-main');
        if (!hedef) {
          var sonraki = wrap.nextElementSibling;
          hedef = sonraki || null;
        }
        if (!hedef) {
          return;
        }
        e.preventDefault();
        if (!hedef.hasAttribute('tabindex')) {
          hedef.setAttribute('tabindex', '-1');
        }
        hedef.focus({ preventScroll: false });
      });
    }

    // Duyuru çubuğu: kapatma tercihi metnin özetiyle saklanır.
    var duyuru = wrap.querySelector('[data-hfb-announce]');
    if (duyuru && !editor) {
      var duyuruAnahtar = 'hfb_announce_' + duyuru.getAttribute('data-hfb-announce');
      var kapali = false;
      try { kapali = localStorage.getItem(duyuruAnahtar) === '1'; } catch (err) {}
      if (kapali) {
        duyuru.parentNode.removeChild(duyuru);
      } else {
        var duyuruKapat = duyuru.querySelector('.hfb-announce__close');
        if (duyuruKapat) {
          duyuruKapat.addEventListener('click', function () {
            try { localStorage.setItem(duyuruAnahtar, '1'); } catch (err) {}
            duyuru.parentNode.removeChild(duyuru);
            stickyDuzenle();
          });
        }
      }
    }

    // Geçerli sayfa bağlantısı ekran okuyucuya bildirilir.
    Array.prototype.forEach.call(
      wrap.querySelectorAll('.current-menu-item > a, .current_page_item > a'),
      function (link) {
        if (!link.hasAttribute('aria-current')) {
          link.setAttribute('aria-current', 'page');
        }
      }
    );

    // position:sticky yalnızca ebeveyni header'dan uzunsa yapışır. Header'ın ebeveyni
    // .hfb-header-wrap ise header kadar kısadır: sticky hiçbir sayfada yapışmaz.
    // Bu yüzden sticky açıkken header sabit (fixed) konuma alınır; wrap, header
    // yüksekliğinde yer tutucu olarak kalır (içerik kaymaz).
    // Duyuru çubuğu varken header, çubuk ekrandan çıkana kadar akışta kalır; hemen
    // sabitlenirse (top:0) çubuğun üstüne biner ve duyuru hiç görünmez.
    function stickyDuzenle() {
      if (!header.classList.contains('hfb-header--sticky') || editor) {
        return;
      }
      var serit = wrap.querySelector('[data-hfb-announce]');
      var seritY = serit ? serit.getBoundingClientRect().height : 0;
      var bar = seritY ? document.getElementById('wpadminbar') : null;
      var ust = bar && getComputedStyle(bar).position === 'fixed' ? bar.offsetHeight : 0;

      wrap.style.minHeight = (header.getBoundingClientRect().height + seritY) + 'px';
      header.classList.toggle('hfb-header--fixed', !seritY || wrap.getBoundingClientRect().top + seritY <= ust);
    }

    stickyDuzenle();
    window.addEventListener('load', stickyDuzenle);
    window.addEventListener('resize', stickyDuzenle);

    if (header.classList.contains('hfb-header--sticky') && !editor) {
      var sonY = window.scrollY || 0;
      var gizleAktif = header.classList.contains('hfb-header--hide-on-scroll');
      var onScroll = function () {
        var y = window.scrollY || 0;
        if (y > 24) {
          header.classList.add('is-scrolled');
        } else {
          header.classList.remove('is-scrolled');
        }

        // Yalnız duyuru varken: eşik geçilince sabitle, en üste dönünce bırak.
        if (duyuru && duyuru.parentNode) {
          stickyDuzenle();
        }

        // Aşağı kaydırırken gizle, yukarı kaydırınca göster; menü açıkken veya
        // odak header içindeyken (klavye) gizleme.
        if (gizleAktif) {
          var asagi = y > sonY + 6;
          var yukari = y < sonY - 6;
          if (asagi && y > 120 && !panel.classList.contains('is-open') && !header.contains(document.activeElement)) {
            header.classList.add('is-hidden');
          } else if (yukari || y <= 24) {
            header.classList.remove('is-hidden');
          }
        }
        sonY = y;
      };

      if (gizleAktif) {
        header.addEventListener('focusin', function () {
          header.classList.remove('is-hidden');
        });
      }

      onScroll();
      window.addEventListener('scroll', onScroll, { passive: true });
    }
  }

  /* Footer menü akordiyonu: başlık düğmesi listeyi açar/kapatır. JS yokken liste açıktır;
     .is-acc-ready sınıfı eklenince CSS kapalı başlatır. "mobile" modunda footer sütunu
     768px'in üstündeyse .is-acc-off listeyi hep açık tutar (aria-expanded da buna uyar). */
  function footerAkordiyon(root) {
    var wraps = (root && root.querySelectorAll ? root : document).querySelectorAll('.hfb-footer-wrap[data-hfb-acc]');
    Array.prototype.forEach.call(wraps, function (wrap) {
      if (wrap.dataset.hfbAccReady) {
        return;
      }
      wrap.dataset.hfbAccReady = '1';
      var mod = wrap.getAttribute('data-hfb-acc');
      var blocks = wrap.querySelectorAll('.hfb-fb--acc');
      if (!blocks.length) {
        return;
      }

      function esitle() {
        var cq = wrap.querySelector('.hfb-footer__cq') || wrap;
        var genis = cq.getBoundingClientRect().width > 768;
        var kapali = 'mobile' === mod && genis;
        wrap.classList.toggle('is-acc-off', kapali);
        Array.prototype.forEach.call(blocks, function (b) {
          var btn = b.querySelector('.hfb-acc__btn');
          if (btn) {
            btn.setAttribute('aria-expanded', (kapali || b.classList.contains('is-open')) ? 'true' : 'false');
            btn.tabIndex = kapali ? -1 : 0;
          }
        });
      }

      Array.prototype.forEach.call(blocks, function (b) {
        var btn = b.querySelector('.hfb-acc__btn');
        if (!btn) {
          return;
        }
        btn.addEventListener('click', function () {
          if (wrap.classList.contains('is-acc-off')) {
            return;
          }
          var acik = b.classList.toggle('is-open');
          btn.setAttribute('aria-expanded', acik ? 'true' : 'false');
        });
      });

      wrap.classList.add('is-acc-ready');
      esitle();
      if (window.ResizeObserver) {
        new ResizeObserver(esitle).observe(wrap.querySelector('.hfb-footer__cq') || wrap);
      } else {
        window.addEventListener('resize', esitle);
      }
    });
  }

  function boot(scope) {
    var root = scope && scope.querySelectorAll ? scope : document;
    var wraps = root.querySelectorAll('.hfb-header-wrap');

    Array.prototype.forEach.call(wraps, initHeaderWrap);
    footerAkordiyon(root);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      boot(document);
    });
  } else {
    boot(document);
  }

  // Elementor editörü / önizlemesi: widget yeniden basıldığında tekrar bağla.
  window.addEventListener('elementor/frontend/init', function () {
    try {
      if (window.elementorFrontend && window.elementorFrontend.hooks) {
        window.elementorFrontend.hooks.addAction('frontend/element_ready/global', function ($scope) {
          boot($scope && $scope[0] ? $scope[0] : document);
        });
      }
    } catch (e) {
      /* Elementor API'si beklenenden farklıysa sessizce standart init'e düş. */
    }

    boot(document);
  });

  window.qrmsHfbBoot = boot;
})();

/* Tema anahtarı (Koyu ↔ Açık) — iki yönlü.
   Sitenin kendi teması (koyu ya da açık) hiçbir öznitelik yokken geçerlidir ve
   açılışta zemin parlaklığından belirlenir. Tercih localStorage'da "light" |
   "dark" olarak tutulur; <head> betiği ilk boyamadan önce uygular. Tercih sitenin
   kendi temasıyla aynıysa öznitelik kaldırılır (kayıtlı renk ayarları aynen geçerli). */
(function () {
  'use strict';
  var KEY = 'qrms_tema';
  var html = document.documentElement;
  var native = 'dark';

  function parseRgb(c) {
    var m = String(c || '').match(/[\d.]+/g);
    return m && m.length >= 3 ? { r: +m[0], g: +m[1], b: +m[2], a: m[3] === undefined ? 1 : +m[3] } : null;
  }

  function parlaklik(c) {
    var f = function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
    return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b);
  }

  /* Sitenin kendi zemini: önce menü zemin belirteci, sonra body/html. */
  function dogalTema() {
    var onceki = html.getAttribute('data-qrms-tema');
    html.removeAttribute('data-qrms-tema');
    var renk = null;
    var v = getComputedStyle(html).getPropertyValue('--rma-bg').trim();
    if (v) {
      var probe = document.createElement('i');
      probe.style.cssText = 'position:absolute;width:0;height:0;background:' + v;
      document.body.appendChild(probe);
      renk = parseRgb(getComputedStyle(probe).backgroundColor);
      document.body.removeChild(probe);
    }
    if (!renk || renk.a < 0.5) { renk = parseRgb(getComputedStyle(document.body).backgroundColor); }
    if (!renk || renk.a < 0.5) { renk = parseRgb(getComputedStyle(html).backgroundColor); }
    if (onceki) { html.setAttribute('data-qrms-tema', onceki); }
    if (!renk || renk.a < 0.5) { return 'light'; }
    return parlaklik(renk) < 0.3 ? 'dark' : 'light';
  }

  function etkin() {
    return html.getAttribute('data-qrms-tema') || native;
  }

  function guncelle() {
    var m = etkin();
    html.setAttribute('data-qrms-eff', m);
    var btns = document.querySelectorAll('.hfb-tema-switch');
    for (var i = 0; i < btns.length; i++) {
      btns[i].setAttribute('aria-checked', m === 'dark' ? 'true' : 'false');
    }
  }

  function uygula(mod) {
    if (mod === native) {
      html.removeAttribute('data-qrms-tema');
    } else {
      html.setAttribute('data-qrms-tema', mod);
    }
    guncelle();
  }

  function baslat() {
    native = dogalTema();
    var kayit = null;
    try { kayit = localStorage.getItem(KEY); } catch (err) {}
    if (kayit === 'light' || kayit === 'dark') {
      uygula(kayit);
    } else {
      uygula(native);
    }
  }

  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.hfb-tema-switch') : null;
    if (!btn) {
      return;
    }
    var hedef = etkin() === 'dark' ? 'light' : 'dark';
    uygula(hedef);
    try { localStorage.setItem(KEY, hedef); } catch (err) {}
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', baslat);
  } else {
    baslat();
  }
})();
