/* QA kart sayfası — (1) sekmelere kart kalıbı sınıfları, (2) kaydedilmemiş
 * değişiklik uyarısı.
 *
 * Uyarı kuralı: bir form kendisi gönderilirken kendi kirliliği uyarıyı
 * tetiklemez; ama başka bir formda kaydedilmemiş değişiklik varsa sayfadan
 * ayrılmadan önce sorulur. Böylece bir formu kaydetmek, diğer formun
 * kaydedilmemiş değişikliğini sessizce silemez. */
(function () {
	'use strict';

	var root = document.getElementById('qrms-shell-content') || document.body;

	// (1) Sekme sınıfları: shell'in .qrms-modnav-tab öğelerine kart kalıbı adları.
	Array.prototype.forEach.call(document.querySelectorAll('.qrms-modnav-tab'), function (tab) {
		tab.classList.add('qa-card-page__tab');
		tab.classList.toggle('qa-card-page__tab--on', tab.classList.contains('is-current'));
	});

	// (2) Kaydedilmemiş değişiklik.
	var forms = Array.prototype.filter.call(root.querySelectorAll('form'), function (f) {
		return (f.method || '').toLowerCase() === 'post';
	});
	if (!forms.length) {
		return;
	}

	function snapshot(form) {
		var parts = [];
		new FormData(form).forEach(function (value, key) {
			// Dosya girdisi: seçilen dosyanın adı/boyutu imzaya girer; aksi halde
			// dosya seçmek formu kirli işaretlemez.
			parts.push(key + '=' + (typeof value === 'string' ? value : 'file:' + value.name + ':' + value.size));
		});
		return parts.join('&');
	}

	forms.forEach(function (form) {
		form.__qaSnap = snapshot(form);
		form.dataset.qaDirty = '0';
		form.addEventListener('submit', function () {
			form.dataset.qaSaving = '1';
		});
	});

	function refresh(form) {
		if (forms.indexOf(form) === -1) {
			return;
		}
		form.dataset.qaDirty = snapshot(form) !== form.__qaSnap ? '1' : '0';
	}

	root.addEventListener('input', function (e) {
		if (e.target && e.target.form) {
			refresh(e.target.form);
		}
	}, true);
	root.addEventListener('change', function (e) {
		if (e.target && e.target.form) {
			refresh(e.target.form);
		}
	}, true);

	window.addEventListener('beforeunload', function (e) {
		var dirty = forms.some(function (f) {
			return f.dataset.qaDirty === '1' && f.dataset.qaSaving !== '1';
		});
		if (!dirty) {
			return;
		}
		e.preventDefault();
		e.returnValue = '';
	});
})();
