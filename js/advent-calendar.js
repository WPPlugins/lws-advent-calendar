(function () {
	'use strict';

	var JUST_OPENED = 'lws-advent-calendar__box--just-opened';
	var STATE = 'codefaeries_advent_calendar_state';
	var IDENTIFY = 'codefaeries_advent_calendar_identify';
	var OPEN = 'codefaeries_advent_calendar_open';
	var APPLY = 'codefaeries_advent_calendar_apply_coupon';

	function doorOf(root, boxId) {
		return root.querySelector('.lws-advent-calendar__box[data-box="' + boxId + '"] .lws-advent-calendar__door');
	}

	function setGrid(root, html) {
		root.querySelector('.lws-advent-calendar__grid').innerHTML = html;
	}

	function setStatus(root, message) {
		root.querySelector('.lws-advent-calendar__status').textContent = message || '';
	}

	function fill(template, values) {
		var text = template;
		values.forEach(function (value, index) {
			text = text.split('%' + (index + 1) + '$s').join(value);
		});
		return text.split('%s').join(values[0]);
	}

	/** @return {string} the day of a timestamp as "December 1", in the page language and the site timezone. */
	function dayOf(root, timestamp) {
		var language = document.documentElement.lang || navigator.language || undefined;
		var options = { month: 'long', day: 'numeric' };
		var date = new Date(timestamp * 1000);
		try {
			return new Intl.DateTimeFormat(language, Object.assign({ timeZone: root.dataset.timezone }, options)).format(date);
		} catch (e) {
			// An unknown language or timezone: the browser's own.
			return new Intl.DateTimeFormat(undefined, options).format(date);
		}
	}

	/** Writes the line under the grid from its timestamp: empty when there is none or it is past. */
	function writeNext(root) {
		var line = root.querySelector('.lws-advent-calendar__next');
		var next = line ? Number(line.dataset.next) : 0;
		// A preview reasons from its fixed instant, which the page gives; anywhere else, from the browser clock.
		var now = root.dataset.now ? Number(root.dataset.now) : Date.now() / 1000;
		var seconds = next - now;
		var text = '';
		if (!line) {
			return;
		}
		if (next > 0 && seconds > 0) {
			var minutes = Math.ceil(seconds / 60);
			if (seconds >= 86400) {
				text = fill(root.dataset.nextDate, [dayOf(root, next)]);
			} else if (minutes >= 60) {
				text = fill(root.dataset.nextHours, [String(Math.floor(minutes / 60)), String(minutes % 60)]);
			} else {
				text = fill(root.dataset.nextMinutes, [String(minutes)]);
			}
		}
		line.textContent = text;
	}

	/** Takes a new timestamp from the server, which knows the day better than a page kept by a cache. */
	function setNext(root, timestamp) {
		var line = root.querySelector('.lws-advent-calendar__next');
		if (line && undefined !== timestamp) {
			line.dataset.next = String(timestamp);
			writeNext(root);
		}
	}

	/** Refreshes the line each minute until the calendar leaves the document. */
	function keepNext(root) {
		writeNext(root);
		var timer = window.setInterval(function () {
			if (root.isConnected) {
				writeNext(root);
			} else {
				window.clearInterval(timer);
			}
		}, 60000);
	}

	/** Shows the dialog for a box, named by its heading; the dialog may already be open, holding the e-mail form. */
	function showDialog(root, boxId, label) {
		var dialog = root.querySelector('.lws-advent-calendar__dialog');
		dialog.setAttribute('aria-label', label);
		dialog.dataset.box = boxId;
		if (!dialog.open) {
			dialog.showModal();
		}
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
		showDialog(root, boxId, title ? title.textContent : '');
		// The dialog itself takes the focus, and its name is read; Tab then reaches the close button.
		dialog.focus();
	}

	/** Shows the e-mail form in the dialog; once the visitor is known, the click on that box is replayed. */
	function askEmail(root, boxId) {
		var template = root.querySelector('.lws-advent-calendar__identify-template');
		var dialog = root.querySelector('.lws-advent-calendar__dialog');
		if (!template || !dialog) {
			setStatus(root, root.dataset.error);
			return;
		}
		var content = dialog.querySelector('.lws-advent-calendar__dialog-content');
		content.innerHTML = '';
		content.appendChild(template.content.cloneNode(true));
		var title = content.querySelector('.lws-advent-calendar__identify-title');
		showDialog(root, boxId, title ? title.textContent : '');
		content.querySelector('input[type="email"]').focus();
	}

	/** Only a page rendered without a logged-in user holds the form: a customer's page never asks for an address. */
	function canAskEmail(root) {
		return !!root.querySelector('.lws-advent-calendar__identify-template');
	}

	/** @return {Element|null} the e-mail form the open dialog shows. */
	function shownForm(root) {
		var dialog = root.querySelector('.lws-advent-calendar__dialog');
		return dialog && dialog.open ? dialog.querySelector('.lws-advent-calendar__identify') : null;
	}

	/** Puts a message in the alert of the form and the focus back on its field. The alert is emptied first and
	 *  filled a moment later, so that the same message given twice is announced twice. */
	function refuse(form, message, invalidAddress) {
		var error = form.querySelector('.lws-advent-calendar__identify-error');
		var field = form.querySelector('input[type="email"]');
		form.removeAttribute('aria-busy');
		if (invalidAddress) {
			field.setAttribute('aria-invalid', 'true');
		}
		field.focus();
		error.textContent = '';
		window.setTimeout(function () {
			error.textContent = message;
		}, 100);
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

	/** @return {Promise<{status: number, success: boolean, data: Object}>} */
	function post(root, action, fields) {
		var body = new FormData();
		body.append('action', action);
		body.append('calendar', root.dataset.calendar || '1');
		if (root.dataset.nonce) {
			body.append('nonce', root.dataset.nonce);
		}
		if (root.dataset.preview) {
			body.append('preview', root.dataset.preview);
			body.append('previewNonce', root.dataset.previewNonce || '');
		}
		Object.keys(fields || {}).forEach(function (name) {
			body.append(name, fields[name]);
		});
		return fetch(root.dataset.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (response) {
				return response.json().then(function (json) {
					var answer = json && 'object' === typeof json ? json : {};
					return { status: response.status, success: true === answer.success, data: answer.data || {} };
				});
			});
	}

	/** Takes the state of whoever is asking: a fresh nonce, whether the visitor is known, and the grid when asked. */
	function refresh(root, withGrid) {
		return post(root, STATE).then(function (answer) {
			if (!answer.success) {
				throw new Error('state');
			}
			root.dataset.nonce = answer.data.nonce;
			root.dataset.identified = answer.data.identified ? '1' : '';
			if (withGrid) {
				setGrid(root, answer.data.html);
			}
			setNext(root, answer.data.nextBox);
		});
	}

	/** A write whose nonce went stale, on a page kept by a cache or open since yesterday, takes a fresh one and is replayed once. */
	function write(root, action, fields) {
		return post(root, action, fields).then(function (answer) {
			if (403 !== answer.status || true !== answer.data.staleNonce) {
				return answer;
			}
			return refresh(root, false).then(function () {
				return post(root, action, fields);
			});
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
		write(root, APPLY, { box: button.dataset.box })
			.then(function (answer) {
				status.textContent = (answer.data.message || root.dataset.error) + ' ';
				if (answer.data.cartUrl) {
					var link = document.createElement('a');
					link.href = answer.data.cartUrl;
					link.textContent = answer.data.cartText;
					status.appendChild(link);
				}
				button.disabled = answer.success;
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
		write(root, OPEN, { box: boxId })
			.then(function (answer) {
				if (answer.success && answer.data.justOpened) {
					// The new grid no longer holds the animated box: it replaces the old one once the effect ends.
					return opening.then(function () {
						return answer;
					});
				}
				box.classList.remove(JUST_OPENED);
				return answer;
			})
			.then(function (answer) {
				var data = answer.data;
				// Opened from the e-mail form, the dialog stays open on it until the reward takes its place.
				var form = shownForm(root);
				if (401 === answer.status && data.needEmail) {
					door.disabled = false;
					root.dataset.identified = '';
					if (form && root.dataset.identifiedHere) {
						// The address was accepted on this page, yet the server sees nobody: the browser keeps no cookie.
						refuse(form, form.dataset.cookies, false);
					} else if (canAskEmail(root)) {
						// The participant cookie is gone or no longer verifies: ask again, then replay this click.
						askEmail(root, boxId);
					} else {
						setStatus(root, data.message || root.dataset.error);
					}
					return;
				}
				if (data.html) {
					setGrid(root, data.html);
				} else {
					door.disabled = false;
				}
				if (answer.success) {
					setStatus(root, data.message);
					showReward(root, data.box);
				} else if (form) {
					refuse(form, data.message || root.dataset.error, false);
				} else {
					setStatus(root, data.message || root.dataset.error);
					var current = doorOf(root, boxId);
					if (current) {
						current.focus();
					}
				}
			})
			.catch(function () {
				box.classList.remove(JUST_OPENED);
				door.disabled = false;
				var form = shownForm(root);
				if (form) {
					refuse(form, root.dataset.error, false);
				} else {
					setStatus(root, root.dataset.error);
				}
			});
	}

	function clickDoor(root, door) {
		var box = door.closest('.lws-advent-calendar__box');
		if ('opened' === box.dataset.state) {
			showReward(root, box.dataset.box);
		} else if (box.dataset.lockedMessage) {
			setStatus(root, box.dataset.lockedMessage);
		} else if (box.dataset.openable) {
			if ('email' === root.dataset.mode && !root.dataset.identified && canAskEmail(root)) {
				askEmail(root, box.dataset.box);
			} else {
				open(root, door, box.dataset.box);
			}
		}
	}

	function identify(root, form) {
		if (form.getAttribute('aria-busy')) {
			return;
		}
		var field = form.querySelector('input[type="email"]');
		var boxId = form.closest('.lws-advent-calendar__dialog').dataset.box;
		var email = field.value.trim();
		if (!email || !field.checkValidity()) {
			refuse(form, form.dataset.invalid, true);
			return;
		}
		form.querySelector('.lws-advent-calendar__identify-error').textContent = '';
		field.removeAttribute('aria-invalid');
		// Busy rather than disabled: a disabled button holding the focus would drop it to the page.
		form.setAttribute('aria-busy', 'true');
		write(root, IDENTIFY, { email: email })
			.then(function (answer) {
				if (!answer.success) {
					refuse(form, answer.data.message || root.dataset.error, 400 === answer.status);
					return;
				}
				root.dataset.nonce = answer.data.nonce;
				root.dataset.identified = '1';
				root.dataset.identifiedHere = '1';
				setGrid(root, answer.data.html);
				setNext(root, answer.data.nextBox);
				// The click is replayed on the refreshed grid, the dialog still open on the form.
				var door = doorOf(root, boxId);
				var box = door ? door.closest('.lws-advent-calendar__box') : null;
				if (box && 'opened' === box.dataset.state) {
					showReward(root, boxId);
				} else if (box && box.dataset.openable) {
					open(root, door, boxId);
				} else {
					refuse(form, root.dataset.error, false);
				}
			})
			.catch(function () {
				refuse(form, root.dataset.error, false);
			});
	}

	document.querySelectorAll('.lws-advent-calendar[data-ajax-url]').forEach(function (root) {
		keepNext(root);
		// A page without a logged-in user holds nobody's state, so that a cache may keep it: the state is fetched.
		var ready = 'email' === root.dataset.mode
			? refresh(root, true).catch(function () {
				setStatus(root, root.dataset.error);
			})
			: Promise.resolve();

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
			var boxId = door.closest('.lws-advent-calendar__box').dataset.box;
			ready.then(function () {
				// The state may have replaced the grid since the click.
				var current = doorOf(root, boxId);
				if (current && !current.disabled) {
					clickDoor(root, current);
				}
			});
		});

		root.addEventListener('submit', function (event) {
			var form = event.target.closest('.lws-advent-calendar__identify');
			if (form) {
				event.preventDefault();
				identify(root, form);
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
