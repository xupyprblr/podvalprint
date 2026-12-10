/* Шапка и главная в дизайн-системе: выпадающее меню (наведение и клик), мобильное меню, карта по клику. */
(function () {
	'use strict';

	/* Выпадающие пункты меню: открываются по клику (aria-expanded), закрываются кликом мимо и Esc. */
	var toggles = document.querySelectorAll('.js-pp-drop');
	function closeAll(except) {
		toggles.forEach(function (btn) {
			if (btn === except) return;
			btn.setAttribute('aria-expanded', 'false');
			var menu = document.getElementById(btn.getAttribute('aria-controls'));
			if (menu) menu.hidden = true;
		});
	}
	toggles.forEach(function (btn) {
		btn.addEventListener('click', function (e) {
			e.stopPropagation();
			var open = btn.getAttribute('aria-expanded') === 'true';
			closeAll(btn);
			btn.setAttribute('aria-expanded', open ? 'false' : 'true');
			var menu = document.getElementById(btn.getAttribute('aria-controls'));
			if (menu) menu.hidden = open;
		});
	});
	document.addEventListener('click', function (e) {
		if (!e.target.closest('.pp-dropdown')) closeAll(null);
	});

	/* На устройствах с мышью меню раскрывается при наведении; клик и клавиатура работают как раньше. */
	if (window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
		toggles.forEach(function (btn) {
			var li = btn.parentElement;
			var menu = document.getElementById(btn.getAttribute('aria-controls'));
			var timer = null;
			if (!li || !menu) return;
			li.addEventListener('mouseenter', function () {
				clearTimeout(timer);
				closeAll(btn);
				btn.setAttribute('aria-expanded', 'true');
				menu.hidden = false;
			});
			li.addEventListener('mouseleave', function () {
				timer = setTimeout(function () {
					btn.setAttribute('aria-expanded', 'false');
					menu.hidden = true;
				}, 180);
			});
		});
	}

	/* Мобильное меню под шапкой. */
	var burger = document.querySelector('.js-pp-burger');
	var panel = document.getElementById('pp-mnav');
	function setMenu(open) {
		if (!burger || !panel) return;
		burger.setAttribute('aria-expanded', open ? 'true' : 'false');
		panel.classList.toggle('is-open', open);
		panel.hidden = !open;
		var icon = burger.querySelector('.js-pp-burger-icon');
		if (icon && burger.dataset.iconClose && burger.dataset.iconMenu) {
			icon.innerHTML = open ? burger.dataset.iconClose : burger.dataset.iconMenu;
		}
	}
	if (burger && panel) {
		burger.addEventListener('click', function () {
			setMenu(burger.getAttribute('aria-expanded') !== 'true');
		});
	}

	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') return;
		closeAll(null);
		if (burger && burger.getAttribute('aria-expanded') === 'true') {
			setMenu(false);
			burger.focus();
		}
	});

	/* Карта: iframe грузится только по клику, чтобы не тянуть скрипты карт на первом экране. */
	document.querySelectorAll('.js-pp-map').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var src = btn.getAttribute('data-src');
			if (!src) return;
			var frame = document.createElement('iframe');
			frame.src = src;
			frame.loading = 'lazy';
			frame.title = btn.getAttribute('data-title') || '';
			frame.referrerPolicy = 'no-referrer-when-downgrade';
			btn.parentNode.replaceChild(frame, btn);
		});
	});

	/* Изделия на главной: кружки цвета меняют фото карточки. */
	document.addEventListener('click', function (e) {
		var sw = e.target.closest ? e.target.closest('.pp-garment__swatch') : null;
		if (!sw) return;
		var card = sw.closest('.pp-card');
		var img = card && card.querySelector('[data-pp-garment-img]');
		if (!img || sw.getAttribute('aria-pressed') === 'true') return;
		card.querySelectorAll('.pp-garment__swatch').forEach(function (b) {
			b.setAttribute('aria-pressed', b === sw ? 'true' : 'false');
		});
		var label = card.querySelector('[data-pp-garment-color]');
		if (label) label.textContent = sw.getAttribute('data-name') || '';
		var next = new Image();
		img.classList.add('is-swapping');
		next.onload = next.onerror = function () {
			img.src = sw.getAttribute('data-src');
			img.alt = sw.getAttribute('data-alt') || img.alt;
			img.classList.remove('is-swapping');
		};
		next.src = sw.getAttribute('data-src');
	});
})();
