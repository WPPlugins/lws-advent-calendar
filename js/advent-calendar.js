(function () {
	'use strict';

	var JUST_OPENED = 'lws-advent-calendar__box--just-opened';

	function doorOf(root, boxId) {
		return root.querySelector('.lws-advent-calendar__box[data-box="' + boxId + '"] .lws-advent-calendar__door');
	}

	function setStatus(root, message) {
		root.querySelector('.lws-advent-calendar__status').textContent = message || '';
	}

	function showReward(root, boxId) {
		var reward = root.querySelector('.lws-advent-calendar__box[data-box="' + boxId + '"] .lws-advent-calendar__reward');
		var dialog = root.querySelector('.lws-advent-calendar__dialog');
		if (!reward || !dialog) {
			return;
		}
		var content = dialog.querySelector('.lws-advent-calendar__dialog-content');
		content.innerHTML = reward.innerHTML;
		var title = content.querySelector('.lws-advent-calendar__reward-title');
		dialog.setAttribute('aria-label', title ? title.textContent : '');
		dialog.dataset.box = boxId;
		dialog.showModal();
		// The dialog itself takes the focus, and its name is read; Tab then reaches the close button.
		dialog.focus();
	}

	/** Plays the opening effect on a box; the promise resolves when it ends, at once without motion. */
	function playOpening(box) {
		return new Promise(function (resolve) {
			if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
				resolve();
				return;
			}
			box.addEventListener('animationend', resolve, { once: true });
			window.setTimeout(resolve, 1500);
			box.classList.add(JUST_OPENED);
		});
	}

	function post(root, action, boxId) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', root.dataset.nonce);
		body.append('box', boxId);
		return fetch(root.dataset.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (response) {
				return response.json();
			});
	}

	/** Copies through a selected field; the modal dialog makes the rest of the page inert, so the field sits inside it. */
	function copyBySelection(button, code) {
		var field = document.createElement('textarea');
		field.value = code;
		field.readOnly = true;
		field.className = 'lws-advent-calendar__copy-field';
		button.after(field);
		field.select();
		var copied = false;
		try {
			copied = document.execCommand('copy');
		} catch (e) {
			copied = false;
		}
		field.remove();
		button.focus();
		return copied;
	}

	/** The Clipboard API exists only on a secure origin: a site served over http copies by selection. */
	function copyCode(root, button) {
		var status = button.parentNode.querySelector('.lws-advent-calendar__copy-status');
		var code = button.textContent;
		var done = function () {
			status.textContent = root.dataset.copied;
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(code).then(done, function () {
				if (copyBySelection(button, code)) {
					done();
				}
			});
		} else if (copyBySelection(button, code)) {
			done();
		}
	}

	function applyCoupon(root, button) {
		var status = button.closest('.lws-advent-calendar__dialog').querySelector('.lws-advent-calendar__apply-status');
		button.disabled = true;
		post(root, 'codefaeries_advent_calendar_apply_coupon', button.dataset.box)
			.then(function (json) {
				var data = json.data || {};
				status.textContent = (data.message || root.dataset.error) + ' ';
				if (data.cartUrl) {
					var link = document.createElement('a');
					link.href = data.cartUrl;
					link.textContent = data.cartText;
					status.appendChild(link);
				}
				button.disabled = !!json.success;
			})
			.catch(function () {
				button.disabled = false;
				status.textContent = root.dataset.error;
			});
	}

	/** Plays the opening effect while the server records the opening, then shows the reward once both are done. */
	function open(root, door, boxId) {
		var box = door.closest('.lws-advent-calendar__box');
		door.disabled = true;
		var opening = playOpening(box);
		post(root, 'codefaeries_advent_calendar_open', boxId)
			.then(function (json) {
				if (json.success && json.data.justOpened) {
					// The new grid no longer holds the animated box: it replaces the old one once the effect ends.
					return opening.then(function () {
						return json;
					});
				}
				box.classList.remove(JUST_OPENED);
				return json;
			})
			.then(function (json) {
				var data = json.data || {};
				if (data.html) {
					root.querySelector('.lws-advent-calendar__grid').innerHTML = data.html;
				}
				setStatus(root, data.message || (json.success ? '' : root.dataset.error));
				if (json.success) {
					showReward(root, data.box);
				} else {
					var current = doorOf(root, boxId);
					if (current) {
						current.focus();
					}
				}
			})
			.catch(function () {
				box.classList.remove(JUST_OPENED);
				door.disabled = false;
				setStatus(root, root.dataset.error);
			});
	}

	document.querySelectorAll('.lws-advent-calendar[data-nonce]').forEach(function (root) {
		root.addEventListener('click', function (event) {
			var apply = event.target.closest('.lws-advent-calendar__apply');
			if (apply && apply.closest('.lws-advent-calendar__dialog')) {
				applyCoupon(root, apply);
				return;
			}
			var code = event.target.closest('.lws-advent-calendar__coupon-code');
			if (code && code.closest('.lws-advent-calendar__dialog')) {
				copyCode(root, code);
				return;
			}
			var door = event.target.closest('.lws-advent-calendar__door');
			if (!door || door.disabled) {
				return;
			}
			var box = door.closest('.lws-advent-calendar__box');
			if ('opened' === box.dataset.state) {
				showReward(root, box.dataset.box);
			} else if ('openable' === box.dataset.state) {
				open(root, door, box.dataset.box);
			}
		});

		var dialog = root.querySelector('.lws-advent-calendar__dialog');
		dialog.addEventListener('close', function () {
			// The grid may have been replaced while the dialog was open: give focus back to the new door.
			var door = doorOf(root, dialog.dataset.box);
			if (door) {
				door.focus();
			}
		});
	});
})();
