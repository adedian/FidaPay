/* Navigasi bagian "Detail": tombol Geser Kiri, Geser Kanan, dan Tambah di pojok kanan atas kartu Detail.
   App.DetailNav.attach(card, { scroller, addLabel, onAdd | addHref, addTitle })  ->  { refresh(), setAdd(enabled, reason), button('add') }
   - Geser menggeser tabel/daftar detail secara horizontal (layar kecil maupun besar); tombol nonaktif di ujung/bila tak ada yang digeser.
   - Tambah: onAdd(tombol) dijalankan halaman (mis. membuka daftar tagihan yang bisa ditambahkan), atau addHref untuk berpindah halaman.
   Teks selalu lewat textContent. */
(function () {
  'use strict';

  function el(tag, cls, text, parent) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text != null) { e.textContent = text; }
    if (parent) { parent.appendChild(e); }
    return e;
  }

  function attach(card, opts) {
    var head = card && card.querySelector('.card-head');
    var scroller = opts.scroller;
    if (!head || !scroller) { return null; }
    var old = head.querySelector('.detail-nav'); if (old) { old.remove(); }

    var bar = el('div', 'detail-nav', null, head);
    bar.setAttribute('role', 'group'); bar.setAttribute('aria-label', 'Navigasi detail');

    function btn(cls, iconName, label, short) {
      var b = el(opts.addHref && cls === 'add' ? 'a' : 'button', 'btn btn-secondary btn-sm detail-nav-btn detail-nav-' + cls, null, bar);
      if (b.tagName === 'BUTTON') { b.type = 'button'; }
      b.appendChild(App.icon(iconName));
      el('span', 'detail-nav-text', label, b);
      b.setAttribute('aria-label', short || label);
      return b;
    }
    var left = btn('left', 'chevron-left', 'Geser Kiri', 'Geser detail ke kiri');
    var right = btn('right', 'chevron-right', 'Geser Kanan', 'Geser detail ke kanan');
    var add = btn('add', 'plus', opts.addLabel || 'Tambah', opts.addAria || opts.addLabel || 'Tambah detail');
    add.classList.replace('btn-secondary', 'btn-primary');
    if (opts.addHref) { add.href = opts.addHref; }

    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var cur = 0;   // baris aktif bila tabel muat seluruhnya (mode "antar baris")
    function step() { return Math.max(200, Math.round(scroller.clientWidth * 0.8)); }
    function rows() { return Array.prototype.filter.call(scroller.querySelectorAll('tbody tr'), function (r) { return !r.hidden && r.offsetParent !== null; }); }
    function overflowX() { return scroller.scrollWidth - scroller.clientWidth > 2; }
    /* Dua mode: (1) tabel lebih lebar dari kotaknya -> geser mendatar; (2) tabel muat tetapi ada lebih dari satu data -> pindah antar baris
       (baris aktif ditandai dan digulirkan ke tampilan), jadi Geser Kiri/Kanan tetap berfungsi saat data lebih dari satu. */
    function go(dir) {
      if (overflowX()) { scroller.scrollBy({ left: dir * step(), behavior: reduced ? 'auto' : 'smooth' }); return; }
      var rs = rows(); if (rs.length < 2) { return; }
      cur = Math.max(0, Math.min(rs.length - 1, cur + dir));
      state();
      rs[cur].scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: reduced ? 'auto' : 'smooth' });
    }
    left.addEventListener('click', function () { go(-1); });
    right.addEventListener('click', function () { go(1); });

    function state() {
      var rs = rows(), rowMode = !overflowX() && rs.length > 1;
      Array.prototype.forEach.call(scroller.querySelectorAll('tr.is-current'), function (r) { r.classList.remove('is-current'); });
      if (rowMode) {
        cur = Math.max(0, Math.min(rs.length - 1, cur));
        rs[cur].classList.add('is-current');
        left.disabled = cur <= 0; right.disabled = cur >= rs.length - 1;
        left.title = left.disabled ? 'Sudah di data pertama' : 'Data sebelumnya (' + cur + ' dari ' + rs.length + ')';
        right.title = right.disabled ? 'Sudah di data terakhir' : 'Data berikutnya (' + (cur + 2) + ' dari ' + rs.length + ')';
        return;
      }
      var max = scroller.scrollWidth - scroller.clientWidth, x = Math.round(scroller.scrollLeft);
      var can = max > 2;
      left.disabled = !can || x <= 1;
      right.disabled = !can || x >= max - 1;
      left.title = right.title = '';
      if (!can) { left.title = right.title = 'Seluruh detail sudah terlihat'; }
      else if (left.disabled) { left.title = 'Sudah di sisi paling kiri'; }
      else if (right.disabled) { right.title = 'Sudah di sisi paling kanan'; }
      else { left.title = 'Geser ke kiri'; right.title = 'Geser ke kanan'; }
    }
    scroller.addEventListener('scroll', state, { passive: true });
    window.addEventListener('resize', state);
    if (typeof ResizeObserver !== 'undefined') { new ResizeObserver(state).observe(scroller); }
    if (typeof MutationObserver !== 'undefined') { new MutationObserver(function () { state(); }).observe(scroller, { childList: true, subtree: true }); }
    // papan ketik: panah kiri/kanan pada tabel yang difokuskan menggeser detail (atau pindah antar baris)
    if (!scroller.hasAttribute('tabindex')) { scroller.tabIndex = 0; scroller.setAttribute('role', 'region'); scroller.setAttribute('aria-label', opts.label || 'Detail (dapat digeser)'); }

    var api = {
      refresh: state,
      setAdd: function (enabled, reason) {
        if (add.tagName === 'A') { add.hidden = !enabled; }
        else { add.disabled = !enabled; }
        add.title = enabled ? (opts.addTitle || '') : (reason || '');
      },
      button: function (which) { return which === 'add' ? add : which === 'left' ? left : right; }
    };
    if (opts.onAdd && !opts.addHref) { add.addEventListener('click', function () { opts.onAdd(add); }); }
    state();
    return api;
  }

  App.DetailNav = { attach: attach };
})();
