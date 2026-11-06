/*! Partners Carousel – dependency-free slider */
(function () {
	'use strict';

	var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	function Carousel(el) {
		this.el = el;
		this.viewport = el.querySelector('.pcar-viewport');
		this.track = el.querySelector('.pcar-track');
		this.prevBtn = el.querySelector('.pcar-prev');
		this.nextBtn = el.querySelector('.pcar-next');
		this.dotsWrap = el.querySelector('.pcar-dots');

		try {
			this.cfg = JSON.parse(el.getAttribute('data-config'));
		} catch (e) {
			return;
		}

		this.slides = [].slice.call(this.track.children);
		this.count = this.slides.length;
		this.index = 0;
		this.offset = 0;
		this.perView = 1;
		this.step = 0;
		this.canSlide = false;
		this.busy = false;
		this.timer = null;
		this.snapTimer = null;
		this.hold = { hover: false, focus: false, hidden: false, offscreen: false };
		this.drag = null;
		this.moved = false;

		this.bind();
		this.layout();
		el.classList.add('is-ready');
		this.play();
	}

	Carousel.prototype.pick = function (width) {
		var c = this.cfg;
		if (width <= c.bp.mobile) { return c.perView.mobile; }
		if (width <= c.bp.tablet) { return c.perView.tablet; }
		return c.perView.desktop;
	};

	Carousel.prototype.clone = function (node) {
		var c = node.cloneNode(true);
		c.classList.add('is-clone');
		c.setAttribute('aria-hidden', 'true');
		[].forEach.call(c.querySelectorAll('a'), function (a) { a.setAttribute('tabindex', '-1'); });
		return c;
	};

	/* Build clones, size slides, position track. Safe to call repeatedly. */
	Carousel.prototype.layout = function () {
		var cfg = this.cfg, vw = this.viewport.clientWidth, i, c;
		/* Safety: never size slides from a width larger than the page itself. */
		vw = Math.min(vw, document.documentElement.clientWidth);
		if (!vw) { return; }

		clearTimeout(this.snapTimer);
		this.busy = false;

		[].forEach.call(this.track.querySelectorAll('.is-clone'), function (n) {
			n.parentNode.removeChild(n);
		});

		var pv = Math.max(1, this.pick(Math.min(this.el.clientWidth, document.documentElement.clientWidth) || vw));
		this.perView = pv;
		this.canSlide = this.count > pv;
		this.el.classList.toggle('is-static', !this.canSlide);

		this.slideW = (vw - cfg.gap * (pv - 1)) / pv;
		this.step = this.slideW + cfg.gap;
		this.offset = 0;

		if (this.canSlide && cfg.loop) {
			for (i = 0; i < pv; i++) {
				this.track.appendChild(this.clone(this.slides[i]));
			}
			for (i = this.count - 1; i >= this.count - pv; i--) {
				this.track.insertBefore(this.clone(this.slides[i]), this.track.firstChild);
			}
			this.offset = pv;
		}

		[].forEach.call(this.track.children, function (s) {
			s.style.width = this.slideW + 'px';
			s.style.flexBasis = this.slideW + 'px';
		}, this);

		this.maxIndex = cfg.loop ? this.count - 1 : Math.max(0, this.count - pv);
		this.index = Math.max(0, Math.min(this.maxIndex, this.index));

		if (this.canSlide) {
			this.move(this.index, false);
		} else {
			this.track.style.transition = 'none';
			this.track.style.transform = 'none';
		}

		this.buildDots();
		this.updateUI();
		this.canSlide ? this.play() : this.stop();
	};

	Carousel.prototype.move = function (i, animate) {
		this.index = i;
		this.track.style.transition = animate ? 'transform ' + this.cfg.speed + 'ms ease' : 'none';
		this.track.style.transform = 'translate3d(' + (-(i + this.offset) * this.step) + 'px,0,0)';
		if (!animate) { void this.track.offsetWidth; } // commit before the next animated move.
	};

	Carousel.prototype.goTo = function (i) {
		var self = this, n = this.count;
		if (!this.canSlide || this.busy) { return; }

		if (this.cfg.loop) {
			this.busy = true;
			this.move(i, true);
			this.updateUI(((i % n) + n) % n);
			this.snapTimer = setTimeout(function () {
				var j = ((i % n) + n) % n;
				if (j !== i) { self.move(j, false); }
				self.index = j;
				self.busy = false;
			}, this.cfg.speed + 30);
		} else {
			i = Math.max(0, Math.min(this.maxIndex, i));
			this.move(i, true);
			this.updateUI(i);
		}
	};

	Carousel.prototype.next = function () { this.goTo(this.index + 1); };
	Carousel.prototype.prev = function () { this.goTo(this.index - 1); };

	/* ---- Dots / buttons ---- */
	Carousel.prototype.buildDots = function () {
		var self = this, total, i, b;
		if (!this.dotsWrap) { return; }
		this.dotsWrap.innerHTML = '';
		if (!this.canSlide) { return; }
		total = this.cfg.loop ? this.count : this.maxIndex + 1;
		for (i = 0; i < total; i++) {
			b = document.createElement('button');
			b.type = 'button';
			b.className = 'pcar-dot';
			b.setAttribute('aria-label', 'Go to slide ' + (i + 1));
			(function (idx) {
				b.addEventListener('click', function () { self.goTo(idx); self.restart(); });
			})(i);
			this.dotsWrap.appendChild(b);
		}
	};

	Carousel.prototype.updateUI = function (active) {
		if (active === undefined) { active = this.index; }
		if (this.dotsWrap) {
			[].forEach.call(this.dotsWrap.children, function (d, k) {
				var on = k === active;
				d.classList.toggle('is-active', on);
				if (on) { d.setAttribute('aria-current', 'true'); } else { d.removeAttribute('aria-current'); }
			});
		}
		if (!this.cfg.loop) {
			if (this.prevBtn) { this.prevBtn.disabled = active <= 0; }
			if (this.nextBtn) { this.nextBtn.disabled = active >= this.maxIndex; }
		}
	};

	/* ---- Autoplay ---- */
	Carousel.prototype.held = function () {
		var h = this.hold;
		return h.hover || h.focus || h.hidden || h.offscreen;
	};

	Carousel.prototype.stop = function () {
		clearTimeout(this.timer);
		this.timer = null;
	};

	Carousel.prototype.play = function () {
		var self = this;
		this.stop();
		if (!this.cfg.autoplay || reduceMotion || !this.canSlide || this.held() || this.drag) { return; }
		this.timer = setTimeout(function () {
			if (!self.cfg.loop && self.index >= self.maxIndex) {
				self.goTo(0);
			} else {
				self.next();
			}
			self.play();
		}, this.cfg.delay);
	};

	Carousel.prototype.restart = function () { this.play(); };

	/* ---- Events ---- */
	Carousel.prototype.bind = function () {
		var self = this, el = this.el, vp = this.viewport, resizeT;

		if (this.prevBtn) { this.prevBtn.addEventListener('click', function () { self.prev(); self.restart(); }); }
		if (this.nextBtn) { this.nextBtn.addEventListener('click', function () { self.next(); self.restart(); }); }

		if (this.cfg.pauseHover) {
			el.addEventListener('mouseenter', function () { self.hold.hover = true; self.stop(); });
			el.addEventListener('mouseleave', function () { self.hold.hover = false; self.play(); });
			el.addEventListener('focusin', function () { self.hold.focus = true; self.stop(); });
			el.addEventListener('focusout', function () { self.hold.focus = false; self.play(); });
		}

		document.addEventListener('visibilitychange', function () {
			self.hold.hidden = document.hidden;
			self.held() ? self.stop() : self.play();
		});

		if ('IntersectionObserver' in window) {
			new IntersectionObserver(function (entries) {
				self.hold.offscreen = !entries[0].isIntersecting;
				self.held() ? self.stop() : self.play();
			}).observe(el);
		}

		el.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowLeft') { self.prev(); self.restart(); }
			if (e.key === 'ArrowRight') { self.next(); self.restart(); }
		});

		/* Resize: react to the carousel's own container, not just the window. */
		var onResize = function () {
			clearTimeout(resizeT);
			resizeT = setTimeout(function () { self.layout(); }, 120);
		};
		if ('ResizeObserver' in window) {
			var lastW = el.clientWidth;
			new ResizeObserver(function () {
				if (el.clientWidth !== lastW) { lastW = el.clientWidth; onResize(); }
			}).observe(el);
		} else {
			window.addEventListener('resize', onResize);
		}

		/* Swipe / drag */
		vp.addEventListener('dragstart', function (e) { e.preventDefault(); });
		vp.addEventListener('pointerdown', function (e) {
			if (!self.canSlide || self.busy || (e.pointerType === 'mouse' && e.button !== 0)) { return; }
			self.drag = { x: e.clientX, base: -(self.index + self.offset) * self.step };
			self.moved = false;
			self.stop();
		});
		window.addEventListener('pointermove', function (e) {
			if (!self.drag) { return; }
			var dx = e.clientX - self.drag.x;
			if (!self.moved && Math.abs(dx) < 6) { return; }
			self.moved = true;
			vp.classList.add('is-dragging');
			self.track.style.transition = 'none';
			self.track.style.transform = 'translate3d(' + (self.drag.base + dx) + 'px,0,0)';
		});
		var end = function (e) {
			if (!self.drag) { return; }
			var dx = e.clientX - self.drag.x, thr = Math.min(60, self.step / 4);
			self.drag = null;
			vp.classList.remove('is-dragging');
			if (self.moved) {
				if (dx < -thr) { self.next(); } else if (dx > thr) { self.prev(); } else { self.goTo(self.index); }
			}
			self.play();
		};
		window.addEventListener('pointerup', end);
		window.addEventListener('pointercancel', end);

		/* Don't follow a link when the gesture was a drag. */
		vp.addEventListener('click', function (e) {
			if (self.moved) { e.preventDefault(); e.stopPropagation(); self.moved = false; }
		}, true);
	};

	function init() {
		[].forEach.call(document.querySelectorAll('.pcar:not(.is-ready)'), function (el) {
			if (!el.__pcar) { el.__pcar = new Carousel(el); }
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
	window.pcarInit = init;
})();
