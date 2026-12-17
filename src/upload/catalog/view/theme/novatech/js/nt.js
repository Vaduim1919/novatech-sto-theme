/* Novatech-STO theme scripts */
(function () {
  window.ntDrawer = function (open) {
    document.documentElement.classList.toggle('nt-noscroll', !!open);
  };

  window.ntCatalog = function (force) {
    var m = document.getElementById('nt-mega');
    if (!m) return;
    var open = typeof force === 'boolean' ? force : !m.classList.contains('open');
    m.classList.toggle('open', open);
  };

  window.ntFocusSearch = function () {
    ntDrawer(false);
    var i = document.querySelector('#search input[name=search]');
    if (i) { window.scrollTo(0, 0); i.focus(); }
  };

  window.ntCallback = function (open) {
    var m = document.getElementById('nt-callback');
    if (!m) return;
    m.classList.toggle('open', open !== false);
    if (open !== false) { var i = m.querySelector('input[name=phone]'); if (i) setTimeout(function () { i.focus(); }, 50); }
  };

  window.ntCallbackSend = function (form, url) {
    var msg = form.querySelector('.nt-cb-msg');
    var data = new FormData(form);
    data.append('page', location.href);
    fetch(url, { method: 'POST', body: data, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.success) { msg.className = 'nt-cb-msg ok'; msg.textContent = msg.getAttribute('data-ok'); form.reset(); }
        else { msg.className = 'nt-cb-msg err'; msg.textContent = msg.getAttribute('data-err'); }
      })
      .catch(function () { msg.className = 'nt-cb-msg err'; msg.textContent = msg.getAttribute('data-err'); });
    return false;
  };

  // слайдер на головній
  var cur = 0, timer = null;
  window.ntSlide = function (i, rel) {
    var s = document.querySelectorAll('#nt-slider .nt-slide');
    var d = document.querySelectorAll('#nt-slider .nt-dots button');
    if (!s.length) return;
    cur = rel ? (cur + i + s.length) % s.length : i;
    for (var k = 0; k < s.length; k++) { s[k].classList.toggle('active', k === cur); if (d[k]) d[k].classList.toggle('active', k === cur); }
    clearInterval(timer); timer = setInterval(function () { ntSlide(1, true); }, 7000);
  };

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { ntDrawer(false); ntCatalog(false); ntCallback(false); }
  });

  document.addEventListener('click', function (e) {
    var m = document.getElementById('nt-mega');
    if (m && m.classList.contains('open') && !e.target.closest('.nt-catalog-wrap')) ntCatalog(false);
    var cb = document.getElementById('nt-callback');
    if (cb && e.target === cb) ntCallback(false);
  });

  document.addEventListener('DOMContentLoaded', function () {
    // мегаменю: наведення на розділ показує його підкатегорії
    var items = document.querySelectorAll('.nt-mega-list li');
    var panels = document.querySelectorAll('.nt-mega-panel');
    Array.prototype.forEach.call(items, function (li) {
      li.addEventListener('mouseenter', function () {
        var i = li.getAttribute('data-i');
        Array.prototype.forEach.call(items, function (x) { x.classList.toggle('active', x === li); });
        Array.prototype.forEach.call(panels, function (p) { p.classList.toggle('active', p.getAttribute('data-i') === i); });
      });
    });

    if (document.querySelectorAll('#nt-slider .nt-slide').length > 1) {
      timer = setInterval(function () { ntSlide(1, true); }, 7000);
    }

    // лічильник кошика в нижній панелі
    var c = document.getElementById('nt-cart-count'), bn = document.getElementById('nt-bn-count');
    if (c && bn && c.textContent.trim() !== '0') bn.textContent = c.textContent.trim();
    if (c) c.setAttribute('data-n', c.textContent.trim());

    // липка кнопка «Купити» на сторінці товару (телефон)
    var btn = document.getElementById('button-cart'), bar = document.getElementById('nt-sticky-buy');
    if (btn && bar && 'IntersectionObserver' in window) {
      new IntersectionObserver(function (en) { bar.classList.toggle('show', !en[0].isIntersecting && en[0].boundingClientRect.top < 0); }).observe(btn);
    }
  });

  // оновлюємо лічильники після додавання/видалення з кошика
  if (window.jQuery) {
    jQuery(document).ajaxSuccess(function (ev, xhr, settings) {
      if (!settings.url || !/checkout\/cart\/(add|remove)/.test(settings.url)) return;
      setTimeout(function () {
        var t = (jQuery('#cart-total').text() || '').match(/^\s*(\d+)/);
        var n = t ? t[1] : '';
        var c = document.getElementById('nt-cart-count'), bn = document.getElementById('nt-bn-count');
        if (c) { c.textContent = n; c.setAttribute('data-n', n); }
        if (bn) bn.textContent = n && n !== '0' ? n : '';
      }, 150);
    });
  }
})();
