/* Подсказки акций в корзине и оформлении заказа. Своё место в шаблоне: <div data-fd-promo-hints></div>. */
(function () {
	'use strict';
	if (window.fdPromoHints) { return; }
	window.fdPromoHints = true;
	var box = null, timer = null, last = '';

	function place() {
		var manual = document.querySelector('[data-fd-promo-hints]');
		if (manual) { return manual; }
		var anchor = document.querySelector('#basket-root, #bx-soa-order');
		if (!anchor || !anchor.parentNode) { return null; }
		var el = document.createElement('div');
		el.setAttribute('data-fd-promo-hints', '');
		anchor.parentNode.insertBefore(el, anchor);
		return el;
	}

	function render(hints) {
		// корзина может перерисовать свой контейнер вместе с подсказкой — тогда ставим её заново
		if (!box || !document.body.contains(box)) { box = place(); last = ''; }
		if (!box) { return; }
		var key = JSON.stringify(hints);
		if (key === last) { return; }
		last = key;
		box.textContent = '';
		if (!hints.length) { return; }
		var ul = document.createElement('ul');
		ul.className = 'fd-promo-hints';
		hints.forEach(function (h) {
			var li = document.createElement('li');
			var b = document.createElement('b'); b.textContent = h.title;
			var s = document.createElement('span'); s.textContent = h.text;
			li.appendChild(b); li.appendChild(s);
			if (h.url) { var a = document.createElement('a'); a.href = h.url; a.textContent = 'Выбрать'; li.appendChild(a); }
			ul.appendChild(li);
		});
		box.appendChild(ul);
	}

	function load() {
		var url = location.pathname + (location.pathname.indexOf('?') < 0 ? '?' : '&') + 'fd_promo=hints';
		fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
			// при ошибке сервера (перегрузка, защита от частых запросов) прежние подсказки остаются
			.then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
			.then(function (d) { render(Array.isArray(d.hints) ? d.hints : []); })
			.catch(function () {});
	}

	function refresh() { clearTimeout(timer); timer = setTimeout(load, 700); }

	// Блок «Акция» в карточке товара: свой для каждого покупателя, страница может быть в композитном кеше
	function notes() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-fd-promo-note-slot]'), function (slot) {
			if (slot.getAttribute('data-fd-done')) { return; }
			slot.setAttribute('data-fd-done', '1');
			var id = parseInt(slot.getAttribute('data-fd-promo-note-slot'), 10);
			if (!id) { return; }
			fetch(location.pathname + '?fd_promo=note&id=' + id, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
				.then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
				.then(function (d) { if (d && d.html) { slot.innerHTML = d.html; } })
				.catch(function () {});
		});
	}

	// Метки акций в списке товаров: ID берётся из стандартной разметки карточки (bx_…_ID_…)
	function labels() {
		var items = {}, ids = [];
		Array.prototype.forEach.call(document.querySelectorAll('[data-entity="item"][id^="bx_"]'), function (el) {
			if (el.getAttribute('data-fd-label')) { return; }
			var m = /^bx_[0-9a-z]+_(\d+)_[0-9a-f]{32}$/.exec(el.id);
			if (!m) { return; }
			el.setAttribute('data-fd-label', '1');
			(items[m[1]] = items[m[1]] || []).push(el);
			if (ids.indexOf(m[1]) < 0) { ids.push(m[1]); }
		});
		if (!ids.length) { return; }
		fetch(location.pathname + '?fd_promo=labels&ids=' + ids.slice(0, 100).join(','), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
			.then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
			.then(function (d) {
				Object.keys(d.labels || {}).forEach(function (id) {
					(items[id] || []).forEach(function (el) {
						var place = el.querySelector('[data-entity="image-wrapper"], .product-item-image-wrapper') || el;
						var tag = document.createElement('span');
						tag.className = 'fd-promo-tag';
						tag.textContent = d.labels[id].label;
						tag.title = d.labels[id].title;
						if (getComputedStyle(place).position === 'static') { place.style.position = 'relative'; }
						place.appendChild(tag);
					});
				});
			})
			.catch(function () {});
	}

	function start() {
		notes();
		labels();
		if (window.BX && BX.addCustomEvent) { BX.addCustomEvent('onAjaxSuccess', function () { setTimeout(labels, 50); }); }
		if (!document.querySelector('[data-fd-promo-hints], #basket-root, #bx-soa-order')) { return; }
		load();
		if (window.BX && BX.addCustomEvent) { BX.addCustomEvent('OnBasketChange', refresh); }
		// Корзина перерисовывается после каждого изменения количества — по этому и обновляем подсказки
		var root = document.querySelector('#basket-root, #bx-soa-order');
		if (root && window.MutationObserver) {
			new MutationObserver(function (list) {
				for (var i = 0; i < list.length; i++) {
					if (!box || !box.contains(list[i].target)) { refresh(); return; }
				}
			}).observe(root, { childList: true, subtree: true, characterData: true });
		}
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
})();
