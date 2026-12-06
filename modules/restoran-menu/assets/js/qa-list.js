/* QA liste ailesi — seçim sütununun tamamı 44 px dokunma hedefidir.
 * Hücreye (kutu dışına) dokunmak kutuyu değiştirir; WordPress'in toplu işlem
 * ve tümünü seç mantığı native change olayı üzerinden çalışmaya devam eder. */
(function () {
	'use strict';

	document.addEventListener('click', function (event) {
		var target = event.target;
		if (!target || target.tagName === 'INPUT' || target.tagName === 'A' || target.tagName === 'LABEL') {
			return;
		}
		var cell = target.closest && target.closest('body.qa-list-screen .wp-list-table .check-column');
		if (!cell) {
			return;
		}
		var box = cell.querySelector('input[type="checkbox"]');
		if (box && !box.disabled) {
			box.click();
		}
	});
})();
