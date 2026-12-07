(function () {
	'use strict';

	var STORAGE_KEY = 'ddtc_last_pincode';

	function escapeHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function isValidPin(pin) {
		return /^[1-9][0-9]{5}$/.test(pin);
	}

	function getSavedPin() {
		try {
			var saved = window.localStorage.getItem(STORAGE_KEY) || '';
			return isValidPin(saved) ? saved : '';
		} catch (e) {
			return '';
		}
	}

	function savePin(pin) {
		try {
			window.localStorage.setItem(STORAGE_KEY, pin);
		} catch (e) {
			// Ignore storage failures in private browsing modes.
		}
	}

	function renderResult(widget, type, html) {
		var box = widget.querySelector('.ddtc-result');
		if (!box) {
			return;
		}
		box.innerHTML = '<div class="ddtc-status ' + type + '">' + html + '</div>';
	}

	function buildSuccessHtml(widget, data) {
		var i18n = ddtcFrontendConfig.i18n;
		var showCod = widget.getAttribute('data-show-cod') === '1';
		var showPrepaid = widget.getAttribute('data-show-prepaid') === '1';

		var html = '<div class="ddtc-status-top">';
		html += '<div class="ddtc-delivery-main">' + escapeHtml(i18n.estimatedBy) + ' ' + escapeHtml(data.date_range_text) + '</div>';
		html += '</div>';

		var subParts = [escapeHtml(data.delivery_range_text)];
		if (data.mode) {
			subParts.push(escapeHtml(data.mode));
		}
		if (data.location) {
			subParts.push(escapeHtml(data.destination_pincode + ' (' + data.location + ')'));
		} else {
			subParts.push(escapeHtml(data.destination_pincode));
		}

		html += '<div class="ddtc-delivery-sub">' + subParts.join(' &bull; ') + '</div>';

		if (data.shipping_estimate !== null && typeof data.shipping_estimate !== 'undefined') {
			html += '<div class="ddtc-delivery-sub">Approx. Shipping: &#8377;' + escapeHtml(data.shipping_estimate) + '</div>';
		}

		var badges = [];
		if (showPrepaid) {
			badges.push(
				'<span class="ddtc-badge ' + (data.prepaid ? '' : 'is-muted') + '">' +
				escapeHtml(data.prepaid ? i18n.prepaidYes : i18n.prepaidNo) +
				'</span>'
			);
		}
		if (showCod) {
			badges.push(
				'<span class="ddtc-badge ' + (data.cod ? '' : 'is-muted') + '">' +
				escapeHtml(data.cod ? i18n.codYes : i18n.codNo) +
				'</span>'
			);
		}

		if (badges.length > 0) {
			html += '<div class="ddtc-badges">' + badges.join('') + '</div>';
		}

		if (data.is_oda) {
			html += '<div class="ddtc-oda-note">' + escapeHtml(i18n.odaNote) + '</div>';
		}

		return html;
	}

	function checkPincode(widget, rawPin) {
		if (typeof ddtcFrontendConfig === 'undefined') {
			return;
		}

		var input = widget.querySelector('.ddtc-input');
		var button = widget.querySelector('.ddtc-submit');
		var pin = String(rawPin || '').replace(/\D+/g, '');

		if (input) {
			input.value = pin;
		}

		if (!isValidPin(pin)) {
			renderResult(widget, 'is-error', escapeHtml(ddtcFrontendConfig.i18n.invalidPin));
			return;
		}

		widget.classList.add('is-loading');
		if (button) {
			button.disabled = true;
		}
		renderResult(widget, 'is-loading', escapeHtml(ddtcFrontendConfig.i18n.checking));

		var body = new URLSearchParams({
			action: 'ddtc_check_delivery',
			nonce: ddtcFrontendConfig.nonce,
			pincode: pin,
			origin: widget.getAttribute('data-origin') || '',
			mode: widget.getAttribute('data-mode') || '',
			sig: widget.getAttribute('data-sig') || ''
		});

		fetch(ddtcFrontendConfig.ajaxUrl, {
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
					var errMsg = (payload && payload.data && payload.data.message)
						? payload.data.message
						: ddtcFrontendConfig.i18n.networkError;
					renderResult(widget, 'is-error', escapeHtml(errMsg));
					return;
				}

				var data = payload.data;
				if (!data.serviceable) {
					renderResult(widget, 'is-error', escapeHtml(data.message));
					return;
				}

				savePin(pin);
				renderResult(widget, 'is-success', buildSuccessHtml(widget, data));
			})
			.catch(function () {
				renderResult(widget, 'is-error', escapeHtml(ddtcFrontendConfig.i18n.networkError));
			})
			.finally(function () {
				widget.classList.remove('is-loading');
				if (button) {
					button.disabled = false;
				}
			});
	}

	function initWidget(widget) {
		if (widget.getAttribute('data-ddtc-init') === '1') {
			return;
		}
		widget.setAttribute('data-ddtc-init', '1');

		var form = widget.querySelector('.ddtc-form');
		var input = widget.querySelector('.ddtc-input');

		if (input) {
			input.addEventListener('input', function () {
				var cleaned = input.value.replace(/\D+/g, '').slice(0, 6);
				if (input.value !== cleaned) {
					input.value = cleaned;
				}
			});
		}

		if (form) {
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				checkPincode(widget, input ? input.value : '');
			});
		}

		var savedPin = getSavedPin();
		if (savedPin && input && !input.value) {
			input.value = savedPin;
			checkPincode(widget, savedPin);
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		var widgets = document.querySelectorAll('.ddtc-widget');
		for (var i = 0; i < widgets.length; i++) {
			initWidget(widgets[i]);
		}
	});
})();
