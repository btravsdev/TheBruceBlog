(function () {
	'use strict';

	function fitPostTitle(el) {
		var text = (el.textContent || '').trim();
		if (!text) {
			return;
		}

		var len = text.length;
		// Mikrobe wdth axis: 75–125. Short titles go wide; long titles condense.
		var t = Math.min(1, Math.max(0, (len - 10) / 36));
		var wdth = Math.round(125 - t * 50);
		el.style.fontVariationSettings = '"wdth" ' + wdth;

		var parent = el.parentElement;
		if (!parent) {
			return;
		}

		var maxWidth = parent.clientWidth;
		if (!maxWidth) {
			return;
		}

		// Prefer filling the poster width across roughly 1–3 lines.
		var maxPx = Math.min(80, Math.max(40, maxWidth * 0.18));
		var minPx = 28;
		var low = minPx;
		var high = maxPx;
		var best = minPx;

		el.style.whiteSpace = 'normal';
		el.style.width = '100%';
		el.style.maxWidth = '100%';

		for (var i = 0; i < 12; i++) {
			var mid = (low + high) / 2;
			el.style.fontSize = mid + 'px';
			var lines = el.scrollHeight / (mid * 0.9);
			var overflows = el.scrollWidth > maxWidth + 1 || lines > 3.15;

			if (overflows) {
				high = mid;
			} else {
				best = mid;
				low = mid;
			}
		}

		el.style.fontSize = best + 'px';
	}

	function fitAllTitles(root) {
		var scope = root || document;
		scope.querySelectorAll('.chesperry-poster .wp-block-post-title').forEach(fitPostTitle);
	}

	function initSearch() {
		document.querySelectorAll('[data-chesperry-search]').forEach(function (wrap) {
			var toggle = wrap.querySelector('.chesperry-search__toggle');
			var form = wrap.querySelector('.chesperry-search__form');
			var input = wrap.querySelector('.chesperry-search__input');
			if (!toggle || !form || !input) {
				return;
			}

			function openSearch() {
				form.hidden = false;
				wrap.classList.add('is-open');
				toggle.setAttribute('aria-expanded', 'true');
				window.requestAnimationFrame(function () {
					input.focus();
				});
			}

			function closeSearch() {
				if (input.value) {
					return;
				}
				form.hidden = true;
				wrap.classList.remove('is-open');
				toggle.setAttribute('aria-expanded', 'false');
			}

			toggle.addEventListener('click', function () {
				if (form.hidden) {
					openSearch();
				} else if (!input.value) {
					closeSearch();
				} else {
					form.requestSubmit();
				}
			});

			document.addEventListener('keydown', function (event) {
				if (event.key === 'Escape' && !form.hidden) {
					input.value = '';
					closeSearch();
					toggle.focus();
				}
			});

			document.addEventListener('click', function (event) {
				if (!wrap.contains(event.target) && !form.hidden && !input.value) {
					closeSearch();
				}
			});
		});
	}

	function onReady(fn) {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', fn);
		} else {
			fn();
		}
	}

	onReady(function () {
		initSearch();
		fitAllTitles();
		window.addEventListener('resize', function () {
			fitAllTitles();
		});
	});

	if (window.wp && wp.domReady) {
		wp.domReady(function () {
			fitAllTitles(document);
		});
	}
})();
