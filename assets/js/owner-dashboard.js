/* Owner dashboard — [saas_owner_dashboard] (v1.11.0).
   Only job: log out through the existing owner endpoint
   (POST /saas/v1/owner/logout, wp_rest nonce), then go home.
   The page itself is server-rendered. */
(function () {
	'use strict';

	var config = window.esmOwnerDashboardConfig || {};
	var buttons = document.querySelectorAll('[data-esm-logout]');

	function goHome() {
		window.location.href = config.homeUrl || '/';
	}

	Array.prototype.forEach.call(buttons, function (button) {
		button.addEventListener('click', function () {
			button.disabled = true;
			if (!config.logoutUrl) {
				goHome();
				return;
			}
			fetch(config.logoutUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': config.nonce || ''
				},
				body: '{}'
			}).then(goHome).catch(goHome);
		});
	});
})();
