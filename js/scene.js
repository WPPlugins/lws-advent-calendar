// Confetti in the reward window when a box is opened, not when an opened one is reopened, and never on the e-mail
// form a visitor fills first: the window then stays open, and the reward takes the place of the form.
document.querySelectorAll('.lwsp[data-lwsp-confetti="1"]').forEach(function (scene) {
	var dialog = scene.querySelector('.lws-advent-calendar__dialog');
	var content = dialog && dialog.querySelector('.lws-advent-calendar__dialog-content');
	var grid = scene.querySelector('.lws-advent-calendar__grid');
	if (!content || !grid) {
		return;
	}
	var fresh = false;

	// The Free marks the box whose opening it plays; it plays none without motion, where no confetti falls either.
	new MutationObserver(function (mutations) {
		mutations.forEach(function (mutation) {
			if (mutation.target.classList.contains('lws-advent-calendar__box--just-opened')) {
				fresh = true;
			}
		});
	}).observe(grid, { subtree: true, attributes: true, attributeFilter: ['class'] });

	var celebrate = new MutationObserver(function () {
		if (!dialog.open) {
			fresh = false;
			return;
		}
		if (!fresh || !content.querySelector('.lws-advent-calendar__reward-title') || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
			return;
		}
		fresh = false;
		throwConfetti();
	});
	celebrate.observe(dialog, { attributes: true, attributeFilter: ['open'] });
	celebrate.observe(content, { childList: true });

	function throwConfetti() {
		var style = window.getComputedStyle(scene);
		var colors = ['--lwsp-leaf', '--lwsp-leaf2', '--lwsp-trim'].map(function (name) {
			return style.getPropertyValue(name).trim();
		}).filter(Boolean).concat('#ffffff');
		var confetti = document.createElement('div');
		confetti.className = 'lwsp-confetti';
		confetti.setAttribute('aria-hidden', 'true');
		for (var i = 0; i < 40; i++) {
			var piece = document.createElement('span');
			piece.style.left = (Math.random() * 100) + '%';
			piece.style.background = colors[i % colors.length];
			piece.style.animationDuration = (1.2 + Math.random() * 0.4) + 's';
			confetti.appendChild(piece);
		}
		dialog.appendChild(confetti);
		window.setTimeout(function () {
			confetti.remove();
		}, 2200);
	}
});
