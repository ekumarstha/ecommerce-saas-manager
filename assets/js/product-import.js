(function () {
	'use strict';
	document.querySelectorAll('.esm-import-wrap form').forEach(function (form) {
		form.addEventListener('submit', function (event) {
			var confirmText = form.getAttribute('data-confirm');
			if (confirmText && !window.confirm(confirmText)) {
				event.preventDefault();
				return;
			}
			var button = form.querySelector('button[type="submit"]');
			if (button) {
				button.disabled = true;
				button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>' + button.textContent;
			}
		});
	});
})();
