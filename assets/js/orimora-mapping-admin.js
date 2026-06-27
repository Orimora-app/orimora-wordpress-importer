/**
 * Mapping editor: add/remove rows. The server reindexes posted rows (array_values),
 * so new-row keys only need to be unique within the form — `new_<n>` avoids
 * clashing with the existing numeric keys. No build step; vanilla JS.
 */
(function () {
	'use strict';

	var table = document.getElementById('orimora-map-table');
	var tpl = document.getElementById('orimora-map-row-tpl');
	if (!table || !tpl) {
		return;
	}
	var tbody = table.querySelector('tbody');
	if (!tbody) {
		return;
	}
	var counter = tbody.querySelectorAll('tr').length;

	document.addEventListener('click', function (e) {
		var addBtn = e.target.closest('.orimora-add-row');
		if (addBtn) {
			e.preventDefault();
			var html = tpl.innerHTML.replace(/__INDEX__/g, 'new_' + counter++);
			tbody.insertAdjacentHTML('beforeend', html);
			return;
		}
		var removeBtn = e.target.closest('.orimora-remove-row');
		if (removeBtn) {
			e.preventDefault();
			var row = removeBtn.closest('tr');
			if (row) {
				row.remove();
			}
		}
	});
})();
