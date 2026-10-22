(function () {
  'use strict';

  var root = document.documentElement;
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var isMobile = function () { return window.innerWidth < 720; };
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var clamp = function (v, a, b) { return Math.min(b, Math.max(a, v)); };

  /* ---------- Hero load-in ---------- */
  function start() {
    requestAnimationFrame(function () { document.body.classList.add('is-loaded'); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();

  var nav = $('.nav');

  /* ---------- Mobile menu ---------- */
  var toggle = $('.nav-toggle');
  var links = $('.nav-links');
  $$('.nav-links > li').forEach(function (li, i) { li.style.setProperty('--i', i); });

  function setMenu(open) {
    if (!toggle || !links) return;
    toggle.classList.toggle('is-open', open);
    links.classList.toggle('is-open', open);
    root.classList.toggle('menu-open', open);
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', toggle.getAttribute(open ? 'data-label-close' : 'data-label-open') || '');
    if (open) { var first = $('a', links); if (first) setTimeout(function () { first.focus(); }, 60); }
  }
  if (toggle && links) {
    toggle.addEventListener('click', function () { setMenu(!links.classList.contains('is-open')); });
    $$('a', links).forEach(function (a) { a.addEventListener('click', function () { setMenu(false); }); });
    document.addEventListener('keydown', function (e) {
      if (!links.classList.contains('is-open')) return;
      if (e.key === 'Escape') { setMenu(false); toggle.focus(); return; }
      if (e.key === 'Tab') {            // keep focus inside the open menu
        var f = $$('a, button', nav).filter(function (n) { return n.offsetParent !== null; });
        if (!f.length) return;
        var first = f[0], last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    });
    window.addEventListener('resize', function () { if (window.innerWidth > 1100) setMenu(false); });
  }

  /* ---------- Film (optional section): the video file is requested only when play is pressed; it pauses when scrolled away ---------- */
  $$('[data-adfilm]').forEach(function (box) {
    var link = $('.adfilm-play', box);
    if (!link) return;
    link.addEventListener('click', function (e) {
      e.preventDefault();
      var v = document.createElement('video');
      v.controls = true; v.playsInline = true; v.autoplay = true; v.preload = 'auto';
      if (box.getAttribute('data-poster')) v.poster = box.getAttribute('data-poster');
      var s = document.createElement('source');
      s.src = box.getAttribute('data-src'); s.type = box.getAttribute('data-type') || 'video/mp4';
      v.appendChild(s);
      box.classList.add('is-playing');
      box.replaceChildren(v);
      v.focus({ preventScroll: true });
      if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) { if (!entries[0].isIntersecting && !v.paused) v.pause(); }, { threshold: 0.15 }).observe(v);
      }
    });
  });

  /* ---------- Brand video (optional section): plays once when it is on screen; click replays ---------- */
  $$('video[data-brandfilm]').forEach(function (v) {
    if (reduced || !('IntersectionObserver' in window)) { v.controls = true; return; }
    var io = new IntersectionObserver(function (entries) {
      if (entries[0].isIntersecting) { v.play().catch(function () { v.controls = true; }); io.disconnect(); }
    }, { threshold: 0.55 });
    io.observe(v);
    v.addEventListener('click', function () { v.currentTime = 0; v.play().catch(function () {}); });
  });

  /* ---------- Scroll reveal (once) ---------- */
  $$('[data-stagger]').forEach(function (group) {
    $$(':scope > *', group).slice(0, 6).forEach(function (el, i) {
      el.classList.add('reveal');
      el.style.transitionDelay = (i * 80) + 'ms';
    });
  });
  var revealEls = $$('.reveal, .img-reveal, .route, .wave');
  if (reduced || !('IntersectionObserver' in window)) {
    revealEls.forEach(function (el) { el.classList.add('is-visible'); });
  } else {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('is-visible'); io.unobserve(en.target); }
      });
    }, { threshold: 0.15, rootMargin: '0px 0px -8% 0px' });
    revealEls.forEach(function (el) { io.observe(el); });
  }

  /* ---------- Counters (once, 1400ms ease-out) ---------- */
  var counters = $$('[data-count]');
  function fmt(n, el) { return Math.round(n).toLocaleString('en-US') + (el.getAttribute('data-suffix') || ''); }
  if (!reduced && 'IntersectionObserver' in window) {
    counters.forEach(function (el) { el.textContent = fmt(0, el); });
    var cio = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        cio.unobserve(en.target);
        var el = en.target, end = parseFloat(el.getAttribute('data-count')), dur = 1400, t0 = null;
        (function tick(t) {
          if (t0 === null) t0 = t;
          var p = clamp((t - t0) / dur, 0, 1);
          el.textContent = fmt(end * (1 - Math.pow(1 - p, 3)), el);
          if (p < 1) requestAnimationFrame(tick);
        })(performance.now());
      });
    }, { threshold: 0.6 });
    counters.forEach(function (el) { cio.observe(el); });
  }

  /* ---------- Scroll loop: parallax + value chain (one rAF, transform only) ---------- */
  var hero = $('.hero');
  var heroMedia = hero && $('.hero-media', hero);
  var heroContent = hero && $('.hero-content', hero);
  var plx = $$('[data-parallax]');
  var driftX = $$('[data-drift-x]');                    // fish that slide slightly sideways while scrolling
  var gauge = $('[data-depth-gauge]');
  var gaugeNow = gauge && $('[data-depth-now]', gauge);
  var gaugeTrack = gauge && $('.depth-gauge-track', gauge);
  var gaugeBox = gauge && gauge.parentNode;
  var gaugeMax = gauge ? parseFloat(gauge.getAttribute('data-depth-max')) : 0;
  var gaugeLast = '';
  var drift = $$('[data-drift]');                       // slow vertical drift in px (products page depth labels and photos)
  var chain = $('[data-chain]');
  var steps = chain ? $$('.chain-step', chain) : [];
  var frames = chain ? $$('.chain-frame', chain) : [];
  var fill = chain && $('.chain-fill', chain);
  var stepsBox = chain && $('.chain-steps', chain);
  var count = chain && $('.chain-count', chain);
  var activeIdx = -1;
  var ticking = false;

  function setActive(idx) {
    if (idx === activeIdx) return;
    activeIdx = idx;
    steps.forEach(function (s, i) { s.classList.toggle('is-active', i === idx); });
    frames.forEach(function (f, i) { f.classList.toggle('is-active', i === idx); });
    if (count) count.textContent = ('0' + (idx + 1)).slice(-2) + ' / ' + ('0' + steps.length).slice(-2);
  }

  function update() {
    ticking = false;
    var y = window.pageYOffset, vh = window.innerHeight;

    if (nav) nav.classList.toggle('is-scrolled', y > 40);

    if (!reduced && !isMobile()) {
      if (hero && y < hero.offsetHeight) {
        var hh = hero.offsetHeight, hp = clamp(y / hh, 0, 1);
        heroMedia.style.transform = 'translate3d(0,' + (hp * 0.08 * hh).toFixed(1) + 'px,0)';
        heroContent.style.transform = 'translate3d(0,' + (-hp * 0.08 * hh).toFixed(1) + 'px,0)';
      }
      plx.forEach(function (el) {
        var r = el.parentNode.getBoundingClientRect();
        if (r.bottom < -100 || r.top > vh + 100) return;
        var mid = (r.top + r.height / 2 - vh / 2) / vh;       // -1 .. 1 across the viewport
        el.style.transform = 'translate3d(0,' + (mid * -0.06 * r.height).toFixed(1) + 'px,0)';
      });
    }

    if (!reduced && !isMobile()) {
      drift.forEach(function (el) {
        var r = el.parentNode.getBoundingClientRect();
        if (r.bottom < -150 || r.top > vh + 150) return;
        var mid = (r.top + r.height / 2 - vh / 2) / vh;
        el.style.transform = 'translate3d(0,' + (mid * -parseFloat(el.getAttribute('data-drift'))).toFixed(1) + 'px,0)';
      });
    }

    if (!reduced) {
      driftX.forEach(function (el) {
        var r = el.parentNode.getBoundingClientRect();
        if (r.bottom < -150 || r.top > vh + 150) return;
        var mid = (r.top + r.height / 2 - vh / 2) / vh;
        el.style.transform = 'translate3d(' + (mid * parseFloat(el.getAttribute('data-drift-x'))).toFixed(1) + 'px,0,0)';
      });
    }

    if (gauge) {
      var gb = gaugeBox.getBoundingClientRect();
      var gp = clamp((vh * 0.4 - gb.top) / gb.height, 0, 1);
      var dm = Math.round(gp * gaugeMax / 10) * 10;
      var label = dm === 0 ? '0 m' : '−' + dm + ' m';
      if (label !== gaugeLast) { gaugeLast = label; gaugeNow.textContent = label; }
      gaugeNow.style.transform = 'translate3d(0,' + (gp * (gaugeTrack.clientHeight - 24)).toFixed(1) + 'px,0)';
    }

    if (chain && steps.length) {
      var box = stepsBox.getBoundingClientRect();
      var prog = clamp((vh * 0.5 - box.top) / box.height, 0, 1);
      fill.style.transform = 'scaleY(' + prog.toFixed(4) + ')';
      var idx = 0;
      steps.forEach(function (s, i) { if (s.getBoundingClientRect().top < vh * 0.55) idx = i; });
      if (box.top > vh * 0.55) idx = 0;
      setActive(idx);
    }
  }
  function onScroll() { if (!ticking) { ticking = true; requestAnimationFrame(update); } }
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll);
  update();

  /* ---------- Hero slideshow (only when the admin added two or more slides) ---------- */
  var slideBox = $('.hero-media[data-slides]');
  if (slideBox && !reduced) {
    var slides = $$('.hero-slide', slideBox);
    var delay = Math.max(3, parseInt(slideBox.getAttribute('data-slides'), 10) || 6) * 1000;
    var current = 0;
    setInterval(function () {
      if (document.hidden || slides.length < 2) return;
      slides[current].classList.remove('is-active');
      current = (current + 1) % slides.length;
      slides[current].classList.add('is-active');
    }, delay);
  }

  /* ---------- Catalogue refine: submit when a choice changes (it is a plain GET form without JS) ---------- */
  $$('form[data-autosubmit]').forEach(function (f) {
    $$('select', f).forEach(function (s) { s.addEventListener('change', function () { $$('select', f).forEach(function (x) { if (!x.value) x.disabled = true; }); f.submit(); }); });
  });

  /* ---------- Catalogue search: filters the rows while typing (the form also works as a plain GET) ---------- */
  var searchBox = $('[data-catalog-search]');
  if (searchBox) {
    var searchRows = $$('.prow'), searchGroups = $$('[data-catalog-group]'), searchCount = $('[data-catalog-count]'), searchHost = $('.catch');
    var runSearch = function () {
      var q = searchBox.value.trim().toLowerCase(), shown = 0;
      searchRows.forEach(function (row) {
        var hit = q === '' || (row.getAttribute('data-search') || '').indexOf(q) !== -1;
        row.hidden = !hit;
        if (hit) shown++;
      });
      searchGroups.forEach(function (g) { g.hidden = $$('.prow:not([hidden])', g).length === 0; });
      if (searchCount) searchCount.textContent = shown;
      if (searchHost) searchHost.classList.toggle('is-searching', q !== '');
    };
    searchBox.addEventListener('input', runSearch);
    if (searchBox.value.trim() !== '') runSearch();
  }

  /* ---------- Inquiry list: pick several products, send one inquiry (kept in this browser only) ---------- */
  var INQUIRY_KEY = 'jbm.inquiry';
  var bar = $('[data-inquiry-bar]');
  var picked = $('[data-inquiry-picked]');
  function readInquiry() {
    try {
      var list = JSON.parse(localStorage.getItem(INQUIRY_KEY) || '[]');
      return Array.isArray(list) ? list.filter(function (x) { return x && typeof x.name === 'string' && x.name; }).slice(0, 20) : [];
    } catch (err) { return []; }
  }
  function writeInquiry(list) {
    try { localStorage.setItem(INQUIRY_KEY, JSON.stringify(list.slice(0, 20))); } catch (err) { /* private mode: the list lives for this page only */ }
    renderInquiry(list);
  }
  function inquiryHas(list, name) { return list.some(function (x) { return x.name === name; }); }
  function renderInquiryRows(ul, list, removeLabel) {
    ul.textContent = '';
    list.forEach(function (item) {
      var li = document.createElement('li');
      var span = document.createElement('span');
      span.textContent = item.name;
      if (item.code) { var code = document.createElement('span'); code.className = 'inquiry-item-code'; code.textContent = item.code; span.appendChild(code); }
      var rm = document.createElement('button');
      rm.type = 'button'; rm.className = 'inquiry-remove'; rm.setAttribute('data-inquiry-remove', item.name);
      rm.setAttribute('aria-label', removeLabel + ': ' + item.name); rm.textContent = '\u00D7';
      li.appendChild(span); li.appendChild(rm); ul.appendChild(li);
    });
  }
  function renderInquiry(list) {
    list = list || readInquiry();
    $$('[data-inquiry-item]').forEach(function (box) {
      var btn = $('[data-inquiry-add]', box);
      if (!btn) return;
      var on = inquiryHas(list, box.getAttribute('data-name'));
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      var text = $('.prow-add-text', btn);
      if (text) text.textContent = btn.getAttribute(on ? 'data-label-added' : 'data-label-add');
    });
    if (bar) {
      var removeLabel = bar.getAttribute('data-remove') || 'Remove';
      $('[data-inquiry-count]', bar).textContent = list.length;
      renderInquiryRows($('[data-inquiry-listbox]', bar), list, removeLabel);
      bar.hidden = list.length === 0;
      if (!list.length) { $('[data-inquiry-panel]', bar).hidden = true; $('[data-inquiry-toggle]', bar).setAttribute('aria-expanded', 'false'); }
    }
    if (picked) {
      var field = $('#f-items');
      picked.hidden = list.length === 0;
      renderInquiryRows($('ul', picked), list, (bar && bar.getAttribute('data-remove')) || 'Remove');
      if (field) field.value = list.map(function (x) { return x.name + (x.code ? ' (' + x.code + ')' : ''); }).join('\n');
      var sel = $('#f-product');
      if (sel && list.length) {
        var want = list.length === 1 ? list[0].name : 'Other / multiple';
        if ($('option[value="' + want.replace(/"/g, '\\"') + '"]', sel)) { sel.value = want; sel.dispatchEvent(new Event('change')); }
      }
    }
  }
  function clearInquiry() { writeInquiry([]); }
  document.addEventListener('click', function (e) {
    var t = e.target.closest ? e.target : null;
    if (!t) return;
    var add = t.closest('[data-inquiry-add]');
    if (add) {
      var box = add.closest('[data-inquiry-item]');
      var list = readInquiry(), name = box.getAttribute('data-name');
      list = inquiryHas(list, name) ? list.filter(function (x) { return x.name !== name; }) : list.concat([{ name: name, code: box.getAttribute('data-code') || '' }]);
      writeInquiry(list);
      return;
    }
    var rm = t.closest('[data-inquiry-remove]');
    if (rm) { var n = rm.getAttribute('data-inquiry-remove'); writeInquiry(readInquiry().filter(function (x) { return x.name !== n; })); return; }
    if (t.closest('[data-inquiry-clear]')) { clearInquiry(); return; }
    var tog = t.closest('[data-inquiry-toggle]');
    if (tog && bar) {
      var panel = $('[data-inquiry-panel]', bar), open = panel.hidden;
      panel.hidden = !open; tog.setAttribute('aria-expanded', open ? 'true' : 'false');
      return;
    }
    if (bar && !t.closest('[data-inquiry-bar]')) { $('[data-inquiry-panel]', bar).hidden = true; $('[data-inquiry-toggle]', bar).setAttribute('aria-expanded', 'false'); }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && bar && !$('[data-inquiry-panel]', bar).hidden) { $('[data-inquiry-panel]', bar).hidden = true; $('[data-inquiry-toggle]', bar).setAttribute('aria-expanded', 'false'); $('[data-inquiry-toggle]', bar).focus(); }
  });
  window.addEventListener('storage', function (e) { if (e.key === INQUIRY_KEY) renderInquiry(); });
  renderInquiry();

  /* ---------- Inquiry form: saved on the server (works without JS too) ---------- */
  var form = $('#inquiry-form');
  if (form) {
    // optional fields are folded on phones, unless one already has a value or an error (e.g. after a failed send)
    var more = $('.field-more', form);
    if (more && isMobile() && !$('[aria-invalid]', more) && !$$('input, textarea', more).some(function (f) { return f.value; })) more.open = false;
    var status = $('#form-status');
    var submit = $('button[type="submit"]', form);

    // "Other / multiple": ask for the fish by Latin or English name (the field is always visible without JavaScript)
    var otherBox = $('#field-other', form), productSel = $('#f-product', form);
    function syncOther(e) {
      if (!otherBox || !productSel) return;
      var on = productSel.value === 'Other / multiple';
      otherBox.classList.toggle('is-on', on);
      if (on && e && e.isTrusted) { var i = $('input', otherBox); if (i) i.focus(); }
    }
    if (productSel) { productSel.addEventListener('change', syncOther); syncOther(); }

    // product links in the catalogue pre-select the product
    $$('[data-product]').forEach(function (a) {
      a.addEventListener('click', function () {
        var sel = $('#f-product');
        if (sel) sel.value = a.getAttribute('data-product');
      });
    });

    var success = $('#form-success', form);
    var submitLabel = $('.btn-label', submit);
    var idleLabel = submitLabel ? submitLabel.textContent : '';

    function setStatus(text, isError) {
      status.textContent = text || '';
      status.className = 'form-status' + (isError ? ' is-error' : '');
    }
    function setBusy(busy) {
      submit.disabled = busy;
      submit.classList.toggle('is-busy', busy);
      form.setAttribute('aria-busy', String(busy));
      if (submitLabel) submitLabel.textContent = busy ? form.getAttribute('data-sending') : idleLabel;
    }
    function errorFor(field) { return field && field.id ? $('#e-' + field.id.replace('f-', '')) : null; }
    function clearField(field) {
      var msg = errorFor(field);
      if (msg) msg.textContent = '';
      field.removeAttribute('aria-invalid');
      field.removeAttribute('aria-describedby');
    }
    function clearErrors() {
      $$('[aria-invalid]', form).forEach(clearField);
    }
    function showErrors(errors) {
      var firstField = null;
      Object.keys(errors).forEach(function (name) {
        var field = form.elements[name];
        if (field && field.length && !field.tagName) field = field[0];
        var msg = errorFor(field) || $('#e-' + name);
        if (field) {
          field.setAttribute('aria-invalid', 'true');
          if (msg) field.setAttribute('aria-describedby', msg.id);
          if (!firstField) firstField = field;
        }
        if (msg) msg.textContent = errors[name][0];
        if (field && more && more.contains(field)) more.open = true;
      });
      if (firstField) firstField.focus();
    }
    // an error goes away as soon as the field is changed
    form.addEventListener('input', function (e) { if (e.target.getAttribute && e.target.getAttribute('aria-invalid')) clearField(e.target); });
    form.addEventListener('change', function (e) { if (e.target.getAttribute && e.target.getAttribute('aria-invalid')) clearField(e.target); });

    // after a successful send the fields make way for a message that stays; "send another" brings them back
    function showSuccess(text) {
      if (!success) { setStatus(text, false); return; }
      $('[data-success-text]', success).textContent = text || '';
      success.hidden = false;
      form.classList.add('is-sent');
      success.focus({ preventScroll: true });
      var top = form.getBoundingClientRect().top;
      if (top < 0 || top > window.innerHeight * 0.6) form.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
    }
    var again = $('[data-form-again]', form);
    if (again) again.addEventListener('click', function (e) {
      e.preventDefault();
      success.hidden = true;
      form.classList.remove('is-sent');
      setStatus('', false);
      if (window.turnstile) try { window.turnstile.reset(); } catch (err) { /* widget not ready */ }
      var first = $('#f-name', form);
      if (first) first.focus();
    });

    form.addEventListener('submit', function (e) {
      if (!window.fetch || !window.FormData) return;     // plain POST fallback
      e.preventDefault();
      if (submit.disabled) return;                       // one send at a time
      clearErrors();
      setBusy(true);
      setStatus(form.getAttribute('data-sending'), false);

      fetch(form.action, {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: new FormData(form),
        credentials: 'same-origin'
      }).then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (body) { return { res: res, body: body }; });
      }).then(function (r) {
        if (r.res.ok) {
          form.reset();
          syncOther();
          clearInquiry();
          setStatus('', false);
          showSuccess(r.body.message);
        } else if (r.res.status === 422 && r.body.errors) {
          setStatus(r.body.message || form.getAttribute('data-check'), true);
          showErrors(r.body.errors);
        } else {
          setStatus(r.body.message || form.getAttribute('data-error'), true);
        }
      }).catch(function () {
        setStatus(form.getAttribute('data-error'), true);
      }).then(function () {
        setBusy(false);
      });
    });
  }

  /* ---------- Product spec sheet: the browser's print dialog (save as PDF there); style.css lays out the page ---------- */
  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  /* ---------- Page transitions ---------- */
  window.addEventListener('pageshow', function () { document.body.classList.remove('is-leaving'); });
  if (!reduced) {
    document.addEventListener('click', function (e) {
      var a = e.target.closest && e.target.closest('a[href]');
      if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      if (a.target && a.target !== '_self') return;
      if (a.hasAttribute('download') || a.hasAttribute('data-no-transition')) return;
      var u;
      try { u = new URL(a.href, location.href); } catch (err) { return; }
      if (u.protocol !== location.protocol || u.host !== location.host) return;
      if (u.pathname === location.pathname && u.search === location.search) return;   // same-page anchor
      if (/^\/(admin|livewire)/.test(u.pathname)) return;
      e.preventDefault();
      document.body.classList.add('is-leaving');
      setTimeout(function () { location.href = u.href; }, 440);   // --dur-base in style.css
    });
  }
})();
