/**
 * Ürün listesi (edit.php?post_type=rma_menu_item) — yalnızca arayüz.
 *
 * Çekirdek işlevler değişmez; buradaki her kontrol mevcut bir işleve bağlanır:
 *  - Üç nokta menüsü → Düzenle / Hızlı düzenle (.editinline) / Kopyala / Çöpe at
 *  - Toplu işlem çubuğu → çekirdek toplu işlem seçimi + #doaction
 *  - Filtre paneli → çekirdek "Süz" formu (GET)
 *  - Bildirim → admin-ui.js Yayın/Stok anahtarlarının sonucu (rma:toggle)
 */
(function ($) {
	'use strict';

	var tablo = document.querySelector('.wp-list-table');
	var form = document.getElementById('posts-filter');
	if (!tablo || !form) {
		return;
	}

	/* ---------------------------------------------------------------
	   Bildirim (aria-live)
	--------------------------------------------------------------- */
	var bildirim = document.createElement('div');
	bildirim.className = 'rma-bildirim';
	bildirim.setAttribute('role', 'status');
	bildirim.setAttribute('aria-live', 'polite');
	document.body.appendChild(bildirim);
	var bildirimZaman = 0;

	function bildir(metin, hata) {
		bildirim.textContent = metin;
		bildirim.classList.toggle('rma-bildirim--hata', !!hata);
		bildirim.classList.add('is-acik');
		window.clearTimeout(bildirimZaman);
		bildirimZaman = window.setTimeout(function () {
			bildirim.classList.remove('is-acik');
		}, hata ? 5000 : 2500);
	}

	if ($) {
		$(document).on('rma:toggle', function (e, d) {
			if (!d) return;
			if (!d.ok) {
				bildir('Değişiklik kaydedilemedi, geri alındı. Bağlantınızı kontrol edip tekrar deneyin.', true);
				return;
			}
			if (d.action === 'rma_toggle_status') {
				bildir(d.on ? 'Ürün menüde gösteriliyor.' : 'Ürün menüden gizlendi.');
			} else {
				bildir(d.on ? 'Ürün tükendi olarak işaretlendi.' : 'Ürün stokta olarak işaretlendi.');
			}
		});
	}

	/* ---------------------------------------------------------------
	   Üç nokta işlem menüsü
	--------------------------------------------------------------- */
	var acikMenu = null;

	function menuKapat(odakDon) {
		if (!acikMenu) return;
		var btn = acikMenu.querySelector('.rma-menu__btn');
		var liste = acikMenu.querySelector('.rma-menu__list');
		liste.hidden = true;
		liste.classList.remove('is-yukari', 'is-sola');
		btn.setAttribute('aria-expanded', 'false');
		acikMenu.closest('tr') && acikMenu.closest('tr').classList.remove('rma-menu-acik');
		if (odakDon) btn.focus();
		acikMenu = null;
	}

	function menuAc(kap, ilkOge) {
		menuKapat(false);
		var btn = kap.querySelector('.rma-menu__btn');
		var liste = kap.querySelector('.rma-menu__list');
		liste.hidden = false;
		btn.setAttribute('aria-expanded', 'true');
		kap.closest('tr') && kap.closest('tr').classList.add('rma-menu-acik');
		acikMenu = kap;

		// Ekran dışına taşmasın: altta yer yoksa yukarı, sağda yer yoksa sola.
		var r = liste.getBoundingClientRect();
		var altBosluk = window.innerHeight - r.bottom;
		if (altBosluk < 8 && r.top - r.height - btn.offsetHeight > 8) {
			liste.classList.add('is-yukari');
		}
		r = liste.getBoundingClientRect();
		if (r.left < 8) {
			liste.classList.add('is-sola');
		}

		var ogeler = liste.querySelectorAll('[role="menuitem"]');
		if (ilkOge && ogeler.length) ogeler[0].focus();
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('.rma-menu__btn');
		if (btn) {
			e.preventDefault();
			var kap = btn.closest('.rma-menu');
			if (acikMenu === kap) {
				menuKapat(false);
			} else {
				menuAc(kap, e.detail === 0); // klavyeyle açıldıysa ilk öğeye odak
			}
			return;
		}
		if (acikMenu && !e.target.closest('.rma-menu__list')) {
			menuKapat(false);
		}
	});

	// Menü öğesi seçilince menü kapanır (Hızlı düzenle çekirdek JS'i aynı tıklamayı işler).
	document.addEventListener('click', function (e) {
		var oge = e.target.closest('.rma-menu__item');
		if (oge && acikMenu && acikMenu.contains(oge)) {
			window.setTimeout(function () { menuKapat(false); }, 0);
		}
	});

	document.addEventListener('keydown', function (e) {
		if (!acikMenu) return;
		var ogeler = Array.prototype.slice.call(acikMenu.querySelectorAll('[role="menuitem"]'));
		var i = ogeler.indexOf(document.activeElement);
		if (e.key === 'Escape') {
			e.preventDefault();
			menuKapat(true);
		} else if (e.key === 'ArrowDown') {
			e.preventDefault();
			ogeler[(i + 1) % ogeler.length].focus();
		} else if (e.key === 'ArrowUp') {
			e.preventDefault();
			ogeler[(i - 1 + ogeler.length) % ogeler.length].focus();
		} else if (e.key === 'Home') {
			e.preventDefault();
			ogeler[0].focus();
		} else if (e.key === 'End') {
			e.preventDefault();
			ogeler[ogeler.length - 1].focus();
		} else if (e.key === 'Tab') {
			menuKapat(false);
		}
	});

	window.addEventListener('resize', function () { menuKapat(false); });

	/* ---------------------------------------------------------------
	   Onay: tek ürün çöpe at
	--------------------------------------------------------------- */
	document.addEventListener('click', function (e) {
		var a = e.target.closest('[data-rma-onay]');
		if (a && !window.confirm(a.getAttribute('data-rma-onay'))) {
			e.preventDefault();
			e.stopImmediatePropagation();
		}
	}, true);

	/* ---------------------------------------------------------------
	   Toplu işlem çubuğu: seçim yokken görünmez
	--------------------------------------------------------------- */
	var toplu = document.querySelector('.tablenav.top .bulkactions');
	var secim = document.getElementById('bulk-action-selector-top');
	var uygula = document.getElementById('doaction');

	if (toplu && secim && uygula) {
		var cubuk = document.createElement('div');
		cubuk.className = 'rma-toplu';
		cubuk.setAttribute('role', 'region');
		cubuk.setAttribute('aria-label', 'Toplu işlemler');
		cubuk.hidden = true;

		var sayac = document.createElement('strong');
		sayac.className = 'rma-toplu__sayi';
		sayac.setAttribute('aria-live', 'polite');
		cubuk.appendChild(sayac);

		var butonlar = document.createElement('div');
		butonlar.className = 'rma-toplu__butonlar';
		cubuk.appendChild(butonlar);

		var tanim = {
			rma_goster: { ikon: 'visibility', metin: 'Menüde göster' },
			rma_gizle: { ikon: 'hidden', metin: 'Menüde gizle' },
			edit: { ikon: 'edit', metin: 'Toplu düzenle' },
			trash: { ikon: 'trash', metin: 'Çöpe at', tehlike: true, onay: 'Seçili {n} ürün çöpe taşınsın mı? Çöp sekmesinden geri alabilirsiniz.' },
			untrash: { ikon: 'undo', metin: 'Geri yükle' },
			'delete': { ikon: 'trash', metin: 'Kalıcı olarak sil', tehlike: true, onay: 'Seçili {n} ürün KALICI olarak silinecek. Bu işlem geri alınamaz. Devam edilsin mi?' }
		};

		var sira = ['rma_goster', 'rma_gizle', 'untrash', 'edit', 'trash', 'delete'];
		Array.prototype.slice.call(secim.options).sort(function (a, b) {
			var x = sira.indexOf(a.value), y = sira.indexOf(b.value);
			return (x < 0 ? 99 : x) - (y < 0 ? 99 : y);
		}).forEach(function (opt) {
			if (opt.value === '-1') return;
			var t = tanim[opt.value] || { ikon: 'yes', metin: opt.textContent.trim() };
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'rma-toplu__btn' + (t.tehlike ? ' rma-toplu__btn--tehlike' : '');
			b.innerHTML = '<span class="dashicons dashicons-' + t.ikon + '" aria-hidden="true"></span><span></span>';
			b.lastChild.textContent = t.metin;
			b.addEventListener('click', function () {
				if (t.onay && !window.confirm(t.onay.replace('{n}', seciliSayi()))) return;
				secim.value = opt.value;
				uygula.click();
			});
			butonlar.appendChild(b);
		});

		var temizle = document.createElement('button');
		temizle.type = 'button';
		temizle.className = 'rma-toplu__btn rma-toplu__btn--ikincil';
		temizle.textContent = 'Seçimi temizle';
		temizle.addEventListener('click', function () {
			tablo.querySelectorAll('.check-column input[type="checkbox"]').forEach(function (c) { c.checked = false; });
			guncelle();
		});
		butonlar.appendChild(temizle);

		// Çekirdek seçim + Uygula çubuğun içinde (görünmez) kalır: form gönderimi aynıdır.
		toplu.classList.add('rma-toplu__cekirdek');
		cubuk.appendChild(toplu);
		tablo.parentNode.insertBefore(cubuk, tablo.nextSibling);

		var seciliSayi = function () {
			return tablo.querySelectorAll('tbody .check-column input[type="checkbox"]:checked').length;
		};

		// Çubuk ekranın altına sabit; yatayda tablonun genişliğini izler
		// (panel kabuğunun taşma ayarı sticky'yi etkisiz bırakıyordu).
		var hizala = function () {
			if (cubuk.hidden) return;
			var r = tablo.getBoundingClientRect();
			var sol = Math.max(r.left, 8);
			var gen = Math.min(r.right, window.innerWidth - 8) - sol;
			cubuk.style.left = sol + 'px';
			cubuk.style.width = gen + 'px';
		};

		var guncelle = function () {
			var n = seciliSayi();
			cubuk.hidden = n === 0;
			sayac.textContent = n + ' ürün seçildi';
			document.body.classList.toggle('rma-secim-var', n > 0);
			hizala();
		};
		window.addEventListener('resize', hizala);

		// Çekirdek "tümünü seç" kutuları change olayı üretmez; tıklamadan sonra sayılır.
		tablo.addEventListener('click', function (e) {
			if (e.target.closest('.check-column')) window.setTimeout(guncelle, 0);
		});
		tablo.addEventListener('change', function (e) {
			if (e.target.closest('.check-column')) guncelle();
		});
		guncelle();
	}

	/* ---------------------------------------------------------------
	   Filtre paneli
	--------------------------------------------------------------- */
	var panel = document.querySelector('.tablenav.top .alignleft.actions:not(.bulkactions)');
	var aramaKutusu = form.querySelector('.search-box');
	var adres = new URL(window.location.href);

	function aktifFiltreSayisi() {
		var n = 0;
		if (!panel) return 0;
		panel.querySelectorAll('select').forEach(function (s) {
			if (s.value !== '' && s.value !== '0' && s.value !== '-1') n++;
		});
		return n;
	}

	function temizAdres(silinecek) {
		var u = new URL(window.location.href);
		silinecek.concat(['paged', 'filter_action', 'action', 'action2', '_wpnonce', '_wp_http_referer']).forEach(function (k) {
			u.searchParams.delete(k);
		});
		return u.toString();
	}

	if (panel) {
		panel.id = 'rma-filtre-panel';
		panel.classList.add('rma-filtre-panel');

		var suz = document.getElementById('post-query-submit');
		if (suz) suz.value = 'Uygula';

		var n = aktifFiltreSayisi();
		if (n > 0) {
			var sifirla = document.createElement('a');
			sifirla.className = 'button rma-filtre-temizle';
			sifirla.href = temizAdres(['m', 'rma_kat', 'rma_yayin', 'rma_stok', 'cat']);
			sifirla.textContent = 'Temizle';
			panel.appendChild(sifirla);
		}

		// Dar ekranda panel bir düğmeyle açılır; uygulanan filtreler URL'de kalır.
		var ac = document.createElement('button');
		ac.type = 'button';
		ac.className = 'button rma-filtre-ac';
		ac.setAttribute('aria-controls', 'rma-filtre-panel');
		ac.setAttribute('aria-expanded', 'false');
		ac.innerHTML = '<span class="dashicons dashicons-filter" aria-hidden="true"></span><span>Filtreler</span>';
		if (n > 0) {
			var rozet = document.createElement('span');
			rozet.className = 'rma-filtre-sayi';
			rozet.textContent = n;
			rozet.setAttribute('aria-label', n + ' aktif filtre');
			ac.appendChild(rozet);
		}
		ac.addEventListener('click', function () {
			var acik = panel.classList.toggle('is-acik');
			ac.setAttribute('aria-expanded', acik ? 'true' : 'false');
			if (acik) {
				var ilk = panel.querySelector('select');
				ilk && ilk.focus();
			}
		});
		if (aramaKutusu) {
			aramaKutusu.appendChild(ac);
		}
	}

	/* ---------------------------------------------------------------
	   Arama temizleme
	--------------------------------------------------------------- */
	var arama = document.getElementById('post-search-input');
	if (arama && aramaKutusu) {
		arama.setAttribute('placeholder', 'Ürün adıyla ara');
		var araBtn = document.getElementById('search-submit');
		if (araBtn) araBtn.value = 'Ara';
		if (arama.value.trim() !== '') {
			var sil = document.createElement('a');
			sil.className = 'rma-arama-temizle';
			sil.href = temizAdres(['s']);
			sil.setAttribute('aria-label', 'Aramayı temizle');
			sil.innerHTML = '<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>';
			arama.insertAdjacentElement('afterend', sil);
			aramaKutusu.classList.add('has-deger');
		}
	}

	/* ---------------------------------------------------------------
	   Boş durum + yükleniyor
	--------------------------------------------------------------- */
	var bos = tablo.querySelector('tr.no-items td');
	if (bos && (adres.searchParams.get('s') || aktifFiltreSayisi() > 0)) {
		var p = document.createElement('p');
		var a = document.createElement('a');
		a.href = temizAdres(['s', 'm', 'rma_kat', 'rma_yayin', 'rma_stok', 'cat']);
		a.className = 'button';
		a.textContent = 'Aramayı ve filtreleri temizle';
		p.appendChild(a);
		bos.appendChild(p);
	}

	form.addEventListener('submit', function () {
		tablo.classList.add('is-yukleniyor');
		tablo.setAttribute('aria-busy', 'true');
	});
}(window.jQuery));
