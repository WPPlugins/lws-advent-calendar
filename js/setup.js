// Setup wizard: one step of the form at a time, the rail of steps kept in line. Without this script the three steps
// show one under the other and the form submits as it is.
(function () {
	'use strict';

	var text = window.codefaeriesAdventCalendarSetup || {};

	function format(template) {
		var args = Array.prototype.slice.call(arguments, 1);
		var next = 0;
		return String(template || '').replace(/%(?:(\d)\$)?s/g, function (match, position) {
			return String(args[position ? Number(position) - 1 : next++]);
		});
	}

	/** A Y-m-d day written with a PHP date format and the site's month names, as the server writes it. */
	function day(ymd, phpFormat) {
		var parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd || '');
		if (!parts) {
			return '';
		}
		var month = (text.months || [])[Number(parts[2]) - 1] || parts[2];
		var tokens = {
			d: parts[3],
			j: String(Number(parts[3])),
			F: month,
			M: month.slice(0, 3),
			m: parts[2],
			n: String(Number(parts[2])),
			Y: parts[1],
			y: parts[1].slice(2),
		};
		var out = '';
		var format = String(phpFormat || '');
		for (var i = 0; i < format.length; i++) {
			var c = format.charAt(i);
			if ('\\' === c && i + 1 < format.length) {
				out += format.charAt(++i);
			} else {
				out += Object.prototype.hasOwnProperty.call(tokens, c) ? tokens[c] : c;
			}
		}
		return out;
	}

	var preview = document.querySelector('.lws-advent-calendar-setup__preview');
	if (preview) {
		var previewDate = preview.querySelector('input');
		var previewLink = preview.querySelector('a');
		previewDate.addEventListener('change', function () {
			var url = new URL(preview.dataset.base, window.location.href);
			url.searchParams.set(preview.dataset.arg, previewDate.value);
			url.searchParams.set('_wpnonce', preview.dataset.previewNonce);
			previewLink.href = url.toString();
		});
	}

	var form = document.querySelector('form.lws-advent-calendar-setup__panel');
	if (!form) {
		return;
	}
	form.classList.add('is-js');
	form.noValidate = true;

	var steps = Array.prototype.slice.call(form.querySelectorAll('.lws-advent-calendar-setup__step'));
	var railSteps = Array.prototype.slice.call(form.querySelectorAll('.lws-advent-calendar-setup__rail-step'));
	var names = railSteps.map(function (li) {
		return li.querySelector('.lws-advent-calendar-setup__rail-title').textContent;
	});
	var mstep = form.querySelector('.lws-advent-calendar-setup__mstep p');
	var bars = Array.prototype.slice.call(form.querySelectorAll('.lws-advent-calendar-setup__bars i'));
	var current = Number(form.dataset.current) || 1;
	var visited = Number(form.dataset.visited) || 1;
	var errorStep = Number(form.dataset.error) || 0;
	var field = function (name) {
		return form.elements[name];
	};
	var checked = function (name) {
		var input = form.querySelector('input[name="' + name + '"]:checked');
		return input ? input.value : '';
	};

	function amount(value) {
		var type = field('coupon_type');
		return 'fixed_cart' === (type && type.value) ? value + ' ' + text.currency : value + ' %';
	}

	function summary(n) {
		if (1 === n) {
			var first = day(field('first_date').value, text.dayMonth);
			return format('login' === checked('mode') ? text.sumLogin : text.sumEmail, field('count').value, first);
		}
		if (2 === n) {
			var reward = checked('reward');
			if ('coupon' === reward) {
				var last = field('last_bigger').checked ? field('coupon_last_amount').value : '';
				return '' === last ? format(text.sumCoupon, amount(field('coupon_amount').value)) : format(text.sumCouponLast, amount(field('coupon_amount').value), amount(last));
			}
			return 'text' === reward ? text.sumText : text.sumSkip;
		}
		var theme = form.querySelector('input[name="theme"]:checked');
		var look = theme ? theme.closest('label').querySelector('.lws-advent-calendar-setup__theme-name span').textContent : text.proTheme;
		return look + ', ' + (field('publish').checked ? text.published : text.unpublished);
	}

	function show(n, focus) {
		current = n;
		visited = Math.max(visited, n);
		steps.forEach(function (step) {
			step.classList.toggle('is-current', Number(step.dataset.step) === n);
		});
		railSteps.forEach(function (li, index) {
			var s = index + 1;
			var state = s === n ? (s === errorStep ? 'is-error' : 'is-current') : (s === errorStep ? 'is-error' : (s <= visited ? 'is-done' : ''));
			li.classList.remove('is-current', 'is-done', 'is-error');
			if (state) {
				li.classList.add(state);
			}
			if (s === n) {
				li.setAttribute('aria-current', 'step');
			} else {
				li.removeAttribute('aria-current');
			}
			li.querySelector('.lws-advent-calendar-setup__rail-summary').textContent = 'is-done' === state ? summary(s) : ('is-error' === state ? li.dataset.fix : '');
			bars[index].className = state;
		});
		mstep.textContent = format(text.stepOf, n, names[n - 1]);
		if (focus) {
			var heading = steps[n - 1].querySelector('h2');
			heading.focus({ preventScroll: true });
			form.scrollIntoView({ block: 'start' });
		}
	}

	/** Whether a field sits in the fields of a reward card that is not chosen, which the submit ignores. */
	function unchosen(input) {
		var more = input.closest('.lws-advent-calendar-setup__more');
		return !!more && !more.parentNode.querySelector('input[name="reward"]').checked;
	}

	/** @return bool whether every field of the step passes; the first that does not tells why. */
	function valid(step) {
		var fields = Array.prototype.slice.call(step.querySelectorAll('input, select, textarea'));
		for (var i = 0; i < fields.length; i++) {
			if (!fields[i].disabled && !unchosen(fields[i]) && !fields[i].checkValidity()) {
				fields[i].reportValidity();
				return false;
			}
		}
		return true;
	}

	form.addEventListener('click', function (event) {
		var button = event.target.closest('button');
		if (button && button.classList.contains('lws-advent-calendar-setup__next')) {
			if (valid(steps[current - 1])) {
				if (current === errorStep) {
					errorStep = 0;
				}
				show(current + 1, true);
			}
			return;
		}
		if (button && button.classList.contains('lws-advent-calendar-setup__prev')) {
			show(current - 1, true);
			return;
		}
		// A click anywhere on a reward card that is not one of its fields chooses it.
		var card = event.target.closest('.lws-advent-calendar-setup__choice');
		if (card && !event.target.closest('.lws-advent-calendar-setup__more, label, input')) {
			var radio = card.querySelector('input[name="reward"]');
			radio.checked = true;
			radio.dispatchEvent(new Event('change', { bubbles: true }));
		}
	});

	// A field changed on an earlier step after leaving it: back to that step to say why.
	var submitting = false;
	var submitButton = form.querySelector('button[type="submit"]');
	form.addEventListener('submit', function (event) {
		// A second click would race the first request and show its answer instead.
		if (submitting) {
			event.preventDefault();
			return;
		}
		for (var s = 0; s < steps.length; s++) {
			if (s + 1 !== current) {
				show(s + 1, false);
			}
			if (!valid(steps[s])) {
				event.preventDefault();
				show(s + 1, true);
				valid(steps[s]);
				return;
			}
		}
		show(steps.length, false);
		submitting = true;
		submitButton.disabled = true;
	});
	// Back to this page from the browser history: the form can be sent again.
	window.addEventListener('pageshow', function (event) {
		if (event.persisted) {
			submitting = false;
			submitButton.disabled = false;
		}
	});

	// The last box discount follows its checkbox, and its unit the unit of the daily discount.
	var lastBigger = field('last_bigger');
	var lastAmount = field('coupon_last_amount');
	var unit = form.querySelector('.lws-advent-calendar-setup__unit');
	var couponType = field('coupon_type');
	function syncLast() {
		if (lastBigger) {
			lastAmount.disabled = !lastBigger.checked;
		}
		if (unit && couponType) {
			unit.textContent = couponType.options[couponType.selectedIndex].text;
		}
	}
	if (lastBigger) {
		lastBigger.addEventListener('change', syncLast);
		couponType.addEventListener('change', syncLast);
		syncLast();
	}

	// The date of the last box follows the first date and the number of boxes, and so does the coupon end date
	// while it holds its default, December 31 of the last box's year.
	var lastBox = form.querySelector('.lws-advent-calendar-setup__last-box');
	var couponEnd = field('coupon_end');
	function lastDay() {
		var parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(field('first_date').value);
		var count = Number(field('count').value);
		if (!parts || count < 1 || count > 31) {
			return '';
		}
		return new Date(Date.UTC(Number(parts[1]), Number(parts[2]) - 1, Number(parts[3]) + count - 1)).toISOString().slice(0, 10);
	}
	var endFollows = couponEnd && couponEnd.value === lastDay().slice(0, 4) + '-12-31';
	function syncLastBox() {
		var last = lastDay();
		if (!last) {
			// Out of range, the field tells why: no date that belongs to another number.
			lastBox.textContent = text.boxRange;
			return;
		}
		lastBox.textContent = format(text.lastBox, day(last, text.fullDate));
		if (couponEnd && endFollows) {
			couponEnd.value = last.slice(0, 4) + '-12-31';
		}
	}
	field('first_date').addEventListener('input', syncLastBox);
	field('count').addEventListener('input', syncLastBox);
	if (couponEnd) {
		couponEnd.addEventListener('input', function () {
			endFollows = false;
		});
	}
	syncLastBox();

	var reset = form.querySelector('.lws-advent-calendar-setup__reset');
	if (reset) {
		reset.hidden = false;
		reset.addEventListener('click', function () {
			var color = field('color');
			color.value = color.dataset.default;
		});
	}

	var copy = form.querySelector('.lws-advent-calendar-setup__copy');
	if (copy) {
		copy.hidden = false;
		var copyLabel = copy.querySelector('span');
		var copyText = copyLabel.textContent;
		var code = form.querySelector('.lws-advent-calendar-setup__shortcode code');
		var copied = function () {
			copyLabel.textContent = text.copied;
			window.setTimeout(function () {
				copyLabel.textContent = copyText;
			}, 2000);
		};
		copy.addEventListener('click', function () {
			// The clipboard API exists on secure origins only; a site served over http selects and copies instead.
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(code.textContent).then(copied);
				return;
			}
			var range = document.createRange();
			range.selectNodeContents(code);
			var selection = window.getSelection();
			selection.removeAllRanges();
			selection.addRange(range);
			if (document.execCommand('copy')) {
				copied();
			}
		});
	}

	show(current, false);
})();
