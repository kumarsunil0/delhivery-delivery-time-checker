(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var testBtn = document.getElementById('ddtc-test-btn');
		var testInput = document.getElementById('ddtc-test-pin');
		var testResult = document.getElementById('ddtc-test-result');
		var clearCacheBtn = document.getElementById('ddtc-clear-cache-btn');
		var cacheStatus = document.getElementById('ddtc-cache-status');

		if (typeof ddtcAdminConfig === 'undefined') {
			return;
		}

		function escapeHtml(str) {
			return String(str || '')
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;')
				.replace(/"/g, '&quot;');
		}

		function renderMessage(type, html) {
			if (!testResult) {
				return;
			}
			testResult.innerHTML = '<div class="ddtc-test-box ' + type + '">' + html + '</div>';
		}

		function runTest() {
			if (!testInput || !testBtn) {
				return;
			}
			var pin = testInput.value.replace(/\D+/g, '');
			testInput.value = pin;

			if (!/^[1-9][0-9]{5}$/.test(pin)) {
				renderMessage('is-error', escapeHtml(ddtcAdminConfig.i18n.invalidPin));
				return;
			}

			testBtn.disabled = true;
			renderMessage('', escapeHtml(ddtcAdminConfig.i18n.testing));

			var body = new URLSearchParams({
				action: 'ddtc_admin_test_pincode',
				nonce: ddtcAdminConfig.nonce,
				pincode: pin
			});

			fetch(ddtcAdminConfig.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (res) {
					return res.json();
				})
				.then(function (payload) {
					if (!payload || !payload.success) {
						var msg = (payload && payload.data && payload.data.message) ? payload.data.message : ddtcAdminConfig.i18n.error;
						renderMessage('is-error', escapeHtml(msg));
						return;
					}

					var d = payload.data;
					if (!d.serviceable) {
						renderMessage('is-error', escapeHtml(d.message));
						return;
					}

					var html = '<strong>Serviceable: ' + escapeHtml(d.origin_pincode) + ' &rarr; ' + escapeHtml(d.destination_pincode) + '</strong>';
					html += '<ul>';
					if (d.location) {
						html += '<li>Location: ' + escapeHtml(d.location) + '</li>';
					}
					html += '<li>Estimated Delivery: <strong>' + escapeHtml(d.date_range_text) + '</strong> (' + escapeHtml(d.delivery_range_text) + ')</li>';
					html += '<li>Mode: ' + escapeHtml(d.mode) + (d.zone ? ' (Zone ' + escapeHtml(d.zone) + ')' : '') + '</li>';
					html += '<li>Prepaid: ' + (d.prepaid ? 'Yes' : 'No') + ' | COD: ' + (d.cod ? 'Yes' : 'No') + ' | ODA: ' + (d.is_oda ? 'Yes' : 'No') + '</li>';
					if (d.shipping_estimate !== null && typeof d.shipping_estimate !== 'undefined') {
						html += '<li>Approx. Freight: &#8377;' + escapeHtml(d.shipping_estimate) + '</li>';
					}
					html += '<li>Source: <code>' + escapeHtml(d.source) + '</code></li>';
					html += '</ul>';
					renderMessage('is-success', html);
				})
				.catch(function () {
					renderMessage('is-error', escapeHtml(ddtcAdminConfig.i18n.error));
				})
				.finally(function () {
					testBtn.disabled = false;
				});
		}

		if (testBtn && testInput) {
			testBtn.addEventListener('click', runTest);
			testInput.addEventListener('keydown', function (e) {
				if (e.key === 'Enter') {
					e.preventDefault();
					runTest();
				}
			});
		}

		if (clearCacheBtn) {
			clearCacheBtn.addEventListener('click', function () {
				clearCacheBtn.disabled = true;
				if (cacheStatus) {
					cacheStatus.textContent = ddtcAdminConfig.i18n.clearing;
				}

				var body = new URLSearchParams({
					action: 'ddtc_admin_clear_cache',
					nonce: ddtcAdminConfig.nonce
				});

				fetch(ddtcAdminConfig.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body.toString()
				})
					.then(function (res) {
						return res.json();
					})
					.then(function (payload) {
						if (cacheStatus) {
							cacheStatus.textContent = (payload && payload.success && payload.data.message)
								? payload.data.message
								: ddtcAdminConfig.i18n.error;
						}
					})
					.catch(function () {
						if (cacheStatus) {
							cacheStatus.textContent = ddtcAdminConfig.i18n.error;
						}
					})
					.finally(function () {
						clearCacheBtn.disabled = false;
					});
			});
		}
	});
})();
