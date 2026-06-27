/**
 * Import page: "select all" toggle + a confirm prompt before a re-import (which
 * replaces title + body). Delegated listeners — no inline handlers. The confirm
 * message is localized via wp_localize_script (window.orimoraImport).
 */
(function () {
	'use strict';

	document.addEventListener('change', function (e) {
		var toggle = e.target.closest('.orimora-toggle-all');
		if (!toggle) {
			return;
		}
		var form = toggle.closest('form');
		if (!form) {
			return;
		}
		form.querySelectorAll('input[name="orimora_docs[]"]').forEach(function (cb) {
			cb.checked = toggle.checked;
		});
	});

	document.addEventListener('submit', function (e) {
		var form = e.target.closest('.orimora-import-form');
		if (!form) {
			return;
		}
		var any = false;
		var reimport = false;
		form.querySelectorAll('input[name="orimora_docs[]"]:checked').forEach(function (cb) {
			any = true;
			if (cb.dataset.reimport === '1') {
				reimport = true;
			}
		});
		if (!any) {
			e.preventDefault();
			return;
		}
		if (reimport) {
			var msg =
				(window.orimoraImport && window.orimoraImport.confirmReimport) ||
				'Re-import selected documents?';
			if (!window.confirm(msg)) {
				e.preventDefault();
			}
		}
	});
})();
