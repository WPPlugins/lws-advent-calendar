(function ($) {
	'use strict';

	var reset = document.querySelector('.lws-advent-calendar-look-reset');
	if (reset) {
		reset.addEventListener('click', function (event) {
			event.preventDefault();
			var input = document.getElementById('lws-advent-calendar-look-color');
			input.value = input.dataset.default;
		});
	}

	var root = document.querySelector('.lws-advent-calendar-boxes');
	if (!root) {
		return;
	}
	var preview = root.querySelector('.lws-advent-calendar-boxes__preview');
	if (preview) {
		var previewDate = preview.querySelector('input');
		var previewLink = preview.querySelector('a');
		var previewSync = function () {
			var url = new URL(preview.dataset.base, window.location.href);
			url.searchParams.set(preview.dataset.arg, previewDate.value);
			url.searchParams.set('_wpnonce', preview.dataset.previewNonce);
			previewLink.href = url.toString();
		};
		previewDate.addEventListener('input', previewSync);
		previewDate.addEventListener('change', previewSync);
	}

	var dialog = root.querySelector('.lws-advent-calendar-dialog');
	var form = dialog.querySelector('form');
	var error = dialog.querySelector('.lws-advent-calendar-dialog__error');
	var coupon = $(form.elements.reward_coupon);

	function post(action, data) {
		data.append('action', action);
		data.append('nonce', root.dataset.nonce);
		data.append('calendar', root.dataset.calendar);
		return fetch(root.dataset.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data })
			.then(function (response) {
				return response.json();
			});
	}

	function showError(message) {
		error.querySelector('p').textContent = message || root.dataset.error;
		error.hidden = false;
	}

	var suggested = { code: '', end: '', suffix: '' };

	function randomSuffix() {
		var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		var out = '';
		for (var i = 0; i < 4; i++) {
			out += chars.charAt(Math.floor(Math.random() * chars.length));
		}
		return out;
	}

	/** Fills the code and the end date of a new coupon, unless the person typed their own. */
	function suggest() {
		if ('new_coupon' !== form.elements.reward_type.value) {
			return;
		}
		var slug = form.elements.label.value.toUpperCase().replace(/[^A-Z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 52).replace(/-+$/, '');
		var code = 'ADVENT-' + (slug ? slug + '-' : '') + suggested.suffix;
		if ('' === form.elements.coupon_code.value || form.elements.coupon_code.value === suggested.code) {
			form.elements.coupon_code.value = code;
			suggested.code = code;
		}
		var year = /^(\d{4})-/.exec(form.elements.open_date.value);
		var end = year ? year[1] + '-12-31' : '';
		if (end && (form.elements.coupon_end.value === suggested.end || ('' === form.elements.coupon_end.value && '' === suggested.end))) {
			form.elements.coupon_end.value = end;
			suggested.end = end;
		}
	}

	/** Shows the rows matching the reward type: text, new coupon or existing coupon. */
	function sync() {
		form.classList.toggle('is-coupon', 'coupon' === form.elements.reward_type.value);
		form.classList.toggle('is-new-coupon', 'new_coupon' === form.elements.reward_type.value);
		suggest();
	}

	var couponEdit = dialog.querySelector('.lws-advent-calendar-coupon-edit');

	/** Points the link to the selected coupon in WooCommerce, hidden when none is selected. */
	function syncEditLink() {
		var id = form.elements.reward_coupon.value;
		couponEdit.hidden = !id;
		if (id) {
			couponEdit.href = root.dataset.couponEdit + '?post=' + encodeURIComponent(id) + '&action=edit';
		}
	}

	/** Opens the dialog on a box, or empty to add one. */
	function edit(box) {
		form.reset();
		suggested = { code: '', end: '', suffix: randomSuffix() };
		error.hidden = true;
		form.elements.id.value = box ? box.id : 0;
		if (box) {
			form.elements.open_date.value = box.open_date;
			form.elements.label.value = box.label;
			form.elements.reward_type.value = box.reward_type;
			form.elements.reward_text.value = box.reward_text;
			form.elements.reward_note.value = box.reward_note || '';
		}
		coupon.empty();
		if (box && box.coupon_id) {
			coupon.append(new Option(box.coupon_code, box.coupon_id, true, true));
		}
		coupon.trigger('change');
		dialog.querySelector('h2').textContent = box ? root.dataset.editTitle : root.dataset.addTitle;
		sync();
		dialog.showModal();
	}

	// The dialog is in the top layer and makes the rest of the page inert: the list must open inside it, in the
	// field's wrapper, whose stylesheet rule corrects selectWoo's top offset.
	coupon.selectWoo({
		dropdownParent: coupon.parent(),
		width: '100%',
		placeholder: root.dataset.search,
		ajax: {
			url: root.dataset.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			delay: 250,
			data: function (params) {
				return { action: 'codefaeries_advent_calendar_search_coupons', nonce: root.dataset.nonce, term: params.term || '' };
			},
			processResults: function (json) {
				return { results: json.success ? json.data : [] };
			}
		}
	});

	coupon.on('change', syncEditLink);

	form.addEventListener('change', function (event) {
		if ('reward_type' === event.target.name) {
			sync();
		}
	});

	['open_date', 'label'].forEach(function (name) {
		form.elements[name].addEventListener('input', suggest);
	});

	form.addEventListener('submit', function (event) {
		event.preventDefault();
		var submit = form.querySelector('[type="submit"]');
		submit.disabled = true;
		error.hidden = true;
		post('codefaeries_advent_calendar_save_box', new FormData(form))
			.then(function (json) {
				if (json.success) {
					window.location.reload();
					return;
				}
				submit.disabled = false;
				showError(json.data && json.data.message);
			})
			.catch(function () {
				submit.disabled = false;
				showError();
			});
	});

	dialog.querySelectorAll('.lws-advent-calendar-dialog__close, .lws-advent-calendar-dialog__cancel').forEach(function (button) {
		button.addEventListener('click', function () {
			dialog.close();
		});
	});

	root.querySelector('.lws-advent-calendar-boxes__add').addEventListener('click', function () {
		edit(null);
	});

	var season = root.querySelector('.lws-advent-calendar-boxes__season');
	season.addEventListener('click', function () {
		if (season.disabled || !window.confirm(root.dataset.seasonConfirm)) {
			return;
		}
		season.disabled = true;
		var data = new FormData();
		data.append('fingerprint', season.dataset.fingerprint || '');
		post('codefaeries_advent_calendar_next_season', data)
			.then(function (json) {
				if (json.success) {
					window.location.reload();
					return;
				}
				season.disabled = false;
				window.alert((json.data && json.data.message) || root.dataset.error);
			})
			.catch(function () {
				season.disabled = false;
				window.alert(root.dataset.error);
			});
	});

	root.querySelector('tbody').addEventListener('click', function (event) {
		var row = event.target.closest('tr[data-box]');
		if (!row) {
			return;
		}
		var box = JSON.parse(row.dataset.box);
		if (event.target.closest('.lws-advent-calendar-boxes__edit')) {
			edit(box);
		} else if (event.target.closest('.lws-advent-calendar-boxes__delete') && window.confirm(root.dataset.confirm)) {
			var data = new FormData();
			data.append('id', box.id);
			post('codefaeries_advent_calendar_delete_box', data)
				.then(function (json) {
					if (json.success) {
						window.location.reload();
					} else {
						window.alert((json.data && json.data.message) || root.dataset.error);
					}
				})
				.catch(function () {
					window.alert(root.dataset.error);
				});
		}
	});
})(jQuery);
