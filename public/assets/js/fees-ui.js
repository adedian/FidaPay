/* ==========================================================================
   App.Fees — kolom isian tarif tagihan (dipakai form Data Santri dan grid Master Data)
     App.Fees.cell(parent, cat, {label})  -> {el, amount, desc, get(), set(fee)}
         cat = {code, name, type, default_amount, presets[]}; type 'spp' hanya nominal,
         type lain menambah isian jenis/nama (saran dari Master Data).
     App.Fees.datalistFor(cat)            -> id <datalist> berisi preset kategori
   Semua teks lewat textContent / properti DOM.
   ========================================================================== */
(function () {
  'use strict';

  function el(tag, cls, text, parent) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text != null) { e.textContent = text; }
    if (parent) { parent.appendChild(e); }
    return e;
  }

  var seq = 0;

  function datalistFor(cat) {
    var id = 'fee-dl-' + cat.code, dl = document.getElementById(id);
    if (!dl) { dl = el('datalist', null, null, document.body); dl.id = id; }
    dl.textContent = '';
    (cat.presets || []).forEach(function (p) { var o = el('option', null, null, dl); o.value = p.name; });
    return id;
  }

  function cell(parent, cat, opts) {
    opts = opts || {};
    var n = ++seq;
    var wrap = el('div', 'fee-cell', null, parent);
    var ig = el('div', 'input-group', null, wrap);
    el('span', 'affix', 'Rp', ig).setAttribute('aria-hidden', 'true');
    var amt = el('input', 'input input--fee', null, ig);
    amt.type = 'text'; amt.id = opts.id || ('fee-amt-' + n);
    amt.setAttribute('data-money', '');
    amt.placeholder = cat.default_amount ? App.formatMoney(cat.default_amount) : '0';
    amt.setAttribute('aria-label', opts.label || ('Tarif ' + cat.name));
    if (App.bindMoney) { App.bindMoney(amt); }

    var desc = null;
    if (cat.type !== 'spp') {
      desc = el('input', 'input input--fee-desc', null, wrap);
      desc.type = 'text'; desc.maxLength = 150; desc.id = (opts.id ? opts.id + '-desc' : 'fee-desc-' + n);
      desc.setAttribute('list', datalistFor(cat)); desc.autocomplete = 'off';
      desc.placeholder = cat.type === 'antar_jemput' ? 'Jenis (mis. Antar-Jemput)' : 'Nama pembayaran (opsional)';
      desc.setAttribute('aria-label', (opts.label || ('Tarif ' + cat.name)) + ' — jenis/nama');
    }

    return {
      el: wrap, amount: amt, desc: desc,
      get: function () { return { amount: App.parseMoney(amt.value) || 0, description: desc ? desc.value.trim().replace(/\s+/g, ' ') : '' }; },
      set: function (f) {
        amt.value = f && f.amount ? App.formatMoney(f.amount) : '';
        if (desc) { desc.value = (f && f.description) || ''; }
      }
    };
  }

  App.Fees = { cell: cell, datalistFor: datalistFor };
})();
