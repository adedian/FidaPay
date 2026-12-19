/* Tambah Cepat — tambah data Master Data langsung dari form transaksi (modal kecil, tanpa pindah halaman).
 * Setiap jenis master punya modal & isian sendiri (TYPES di bawah) dan endpoint sendiri; validasi, cek duplikat, audit log,
 * dan izin (master.manage) dijalankan server dengan layanan yang sama seperti halaman Master Data.
 *
 *   App.QuickAdd.open('jenis_antar_jemput', { category: 'antar_jemput', existing: ['Antar saja'], onSaved: function (data) {…} })
 *
 * Modal dibuat sebagai <dialog> terpisah di <body> (bukan di dalam form transaksi), sehingga isian form utama tidak ikut terkirim
 * maupun hilang. Setelah tersimpan, onSaved menerima data terbaru dari server untuk menyegarkan dropdown tanpa reload. */
(function () {
  'use strict';

  var FORM_TYPES = [
    ['spp', 'Bulanan — bulan & tahun (seperti SPP)'],
    ['antar_jemput', 'Bulanan + jenis — bulan, tahun & jenis layanan (seperti Antar Jemput)'],
    ['lainnya', 'Sekali bayar — nama pembayaran saja (seperti Lain-lain)']
  ];

  var TYPES = {
    jenis_antar_jemput: {
      endpoint: 'api/quick-add/preset', icon: 'car', title: 'Tambah Cepat — Jenis Antar Jemput', save: 'Simpan Jenis',
      intro: 'Jenis layanan baru akan masuk ke Master Data dan langsung bisa dipilih pada tagihan ini.',
      fields: [
        { name: 'name', label: 'Nama jenis antar jemput', required: true, max: 150, ph: 'Contoh: Antar saja', span: 2, dup: true },
        { name: 'amount', label: 'Tarif baku (opsional)', money: true, ph: '0', hint: 'Terisi otomatis pada tagihan baru dengan jenis ini.' },
        { name: 'note', label: 'Keterangan (opsional)', max: 150, ph: 'Catatan singkat' }
      ],
      payload: function (v, ctx) { return { category_code: ctx.category, name: v.name, amount: v.amount, note: v.note }; }
    },
    pembayaran_lain: {
      endpoint: 'api/quick-add/preset', icon: 'package', title: 'Tambah Cepat — Jenis Pembayaran Lain-lain', save: 'Simpan Jenis',
      intro: 'Nama pembayaran baru akan masuk ke Master Data dan langsung bisa dipilih pada tagihan ini.',
      fields: [
        { name: 'name', label: 'Nama pembayaran', required: true, max: 150, ph: 'Contoh: Biaya seragam', span: 2, dup: true },
        { name: 'amount', label: 'Nominal baku (opsional)', money: true, ph: '0', hint: 'Terisi otomatis pada tagihan baru dengan nama ini.' },
        { name: 'note', label: 'Keterangan (opsional)', max: 150, ph: 'Catatan singkat' }
      ],
      payload: function (v, ctx) { return { category_code: ctx.category, name: v.name, amount: v.amount, note: v.note }; }
    },
    kategori: {
      endpoint: 'api/quick-add/category', icon: 'tag', title: 'Tambah Cepat — Jenis Tagihan', save: 'Simpan Jenis Tagihan',
      intro: 'Kategori baru akan masuk ke Master Data dan tampil sebagai pilihan kategori tagihan.',
      fields: [
        { name: 'name', label: 'Nama jenis tagihan', required: true, max: 60, ph: 'Contoh: Uang Gedung', span: 2, dup: true },
        { name: 'type', label: 'Bentuk isian', required: true, select: FORM_TYPES, value: 'lainnya', span: 2, hint: 'Menentukan kolom yang muncul di form tagihan (bulan & tahun, jenis layanan, atau nama saja).' },
        { name: 'default_amount', label: 'Nominal baku (opsional)', money: true, ph: '0' },
        { name: 'hint', label: 'Keterangan (opsional)', max: 80, ph: 'Contoh: Seragam, buku, dll.' }
      ],
      payload: function (v) { return { name: v.name, type: v.type, default_amount: v.default_amount, hint: v.hint }; }
    },
    rekening: {
      endpoint: 'api/quick-add/account', icon: 'wallet', title: 'Tambah Cepat — Kas / Rekening', save: 'Simpan Sumber Dana',
      intro: 'Kas atau rekening baru akan masuk ke Master Data dan langsung bisa dipilih sebagai sumber pembayaran.',
      fields: [
        { name: 'type', label: 'Tipe', required: true, select: [['kas', 'Kas (tunai)'], ['bank', 'Rekening (bank)']], value: 'bank' },
        { name: 'name', label: 'Nama kas / rekening', required: true, max: 80, ph: 'Contoh: BSI Operasional', dup: true },
        { name: 'bank_name', label: 'Nama bank', max: 60, ph: 'Contoh: Bank Syariah Indonesia', only: 'bank' },
        { name: 'account_number', label: 'Nomor rekening', max: 40, ph: 'Contoh: 7012345678', only: 'bank' },
        { name: 'account_holder', label: 'Atas nama', max: 100, ph: 'Nama pemilik rekening', span: 2, only: 'bank' }
      ],
      payload: function (v) { return { type: v.type, name: v.name, bank_name: v.bank_name, account_number: v.account_number, account_holder: v.account_holder }; }
    }
  };

  function el(tag, cls, text, parent) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text != null) { e.textContent = text; }
    if (parent) { parent.appendChild(e); }
    return e;
  }
  function norm(s) { return String(s || '').trim().replace(/\s+/g, ' ').toLowerCase(); }

  var uid = 0;
  function open(type, opts) {
    var def = TYPES[type]; if (!def) { return; }
    opts = opts || {};
    var id = 'qa' + (++uid);

    var dlg = el('dialog', 'modal');
    dlg.setAttribute('aria-labelledby', id + '-title');
    var form = el('form', null, null, dlg); form.noValidate = true; form.autocomplete = 'off';
    var head = el('div', 'modal-head', null, form);
    var ico = el('span', 'modal-icon', null, head); ico.setAttribute('aria-hidden', 'true'); ico.appendChild(App.icon(def.icon));
    var h2 = el('h2', null, def.title, head); h2.id = id + '-title';
    var body = el('div', 'modal-body', null, form);
    var err = el('div', 'alert alert-danger', null, body); err.setAttribute('role', 'alert'); err.hidden = true; err.appendChild(App.icon('circle-alert')); var errMsg = el('div', null, null, err);
    el('p', 'hint mb-3', def.intro, body);
    var grid = el('div', 'form-grid', null, body);

    var inputs = {}, wraps = {};
    def.fields.forEach(function (fd) {
      var wrap = el('div', 'field' + (fd.span === 2 ? ' span-2' : ''), null, grid); wrap.setAttribute('data-field', fd.name);
      var label = el('label', 'label', fd.label, wrap); label.setAttribute('for', id + '-' + fd.name);
      if (fd.required) { var rq = el('span', 'req', ' *', label); rq.setAttribute('aria-hidden', 'true'); }
      var input;
      if (fd.select) {
        input = el('select', 'select', null, wrap);
        fd.select.forEach(function (o) { var op = el('option', null, o[1], input); op.value = o[0]; });
        if (fd.value) { input.value = fd.value; }
      } else if (fd.money) {
        var grp = el('div', 'input-group', null, wrap); var af = el('span', 'affix', 'Rp', grp); af.setAttribute('aria-hidden', 'true');
        input = el('input', 'input', null, grp); input.setAttribute('data-money', ''); input.inputMode = 'numeric';
      } else {
        input = el('input', 'input', null, wrap); input.type = 'text';
      }
      input.id = id + '-' + fd.name; input.name = fd.name;
      if (fd.max) { input.maxLength = fd.max; }
      if (fd.ph) { input.placeholder = fd.ph; }
      if (fd.hint) { el('span', 'hint', fd.hint, wrap); }
      var fe = el('span', 'field-error', null, wrap); fe.id = id + '-err-' + fd.name;
      inputs[fd.name] = input; wraps[fd.name] = wrap;
      if (fd.money && App.bindMoney) { App.bindMoney(input); }
    });

    // Isian khusus tipe tertentu (mis. data bank hanya untuk Rekening, tidak untuk Kas)
    function syncOnly() {
      var t = inputs.type ? inputs.type.value : '';
      def.fields.forEach(function (fd) { if (fd.only) { wraps[fd.name].hidden = t !== fd.only; } });
    }
    if (inputs.type) {
      if (opts.defaults && opts.defaults.type) { inputs.type.value = opts.defaults.type; }
      inputs.type.addEventListener('change', syncOnly);
    }
    syncOnly();

    var foot = el('div', 'modal-foot', null, form);
    var cancel = el('button', 'btn btn-secondary', 'Batal', foot); cancel.type = 'button';
    var save = el('button', 'btn btn-primary', null, foot); save.type = 'submit'; save.appendChild(App.icon('check')); save.appendChild(document.createTextNode(def.save));

    function clear() {
      err.hidden = true;
      Object.keys(wraps).forEach(function (k) { wraps[k].classList.remove('has-error'); document.getElementById(id + '-err-' + k).textContent = ''; inputs[k].removeAttribute('aria-invalid'); });
    }
    function setErr(name, msg) {
      var w = wraps[name], box = document.getElementById(id + '-err-' + name);
      if (!w || !box) { return false; }
      w.classList.add('has-error'); box.textContent = ''; box.appendChild(App.icon('circle-alert')); box.appendChild(document.createTextNode(msg));
      inputs[name].setAttribute('aria-invalid', 'true'); return true;
    }
    function fail(errors, message) {
      var rest = [], first = null;
      Object.keys(errors || {}).forEach(function (k) { if (setErr(k, errors[k])) { first = first || k; } else { rest.push(errors[k]); } });
      if (!first || rest.length) { errMsg.textContent = rest.length ? rest.join(' ') : (message || 'Periksa kembali isian Anda.'); err.hidden = false; }
      if (first) { inputs[first].focus(); }
    }
    function close() { try { dlg.close(); } catch (e) { /* sudah tertutup */ } }

    cancel.addEventListener('click', close);
    dlg.addEventListener('close', function () { if (dlg.parentNode) { dlg.parentNode.removeChild(dlg); } if (opts.onClose) { opts.onClose(); } });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) { close(); } });

    form.addEventListener('submit', function (e) {
      e.preventDefault(); e.stopPropagation();
      clear();
      var v = {};
      def.fields.forEach(function (fd) {
        var raw = inputs[fd.name].value;
        v[fd.name] = fd.money ? (App.parseMoney(raw) || '') : String(raw).trim().replace(/\s+/g, ' ');
      });
      var errors = {};
      def.fields.forEach(function (fd) {
        if (fd.required && !v[fd.name] && !(fd.only && wraps[fd.name].hidden)) { errors[fd.name] = fd.label.replace(/ \(.*\)$/, '') + ' wajib diisi.'; }
        if (fd.dup && v[fd.name] && (opts.existing || []).some(function (n) { return norm(n) === norm(v[fd.name]); })) { errors[fd.name] = 'Nama ini sudah ada. Pilih dari daftar atau gunakan nama lain.'; }
      });
      if (Object.keys(errors).length) { fail(errors); return; }

      save.disabled = true; App.setLoading && App.setLoading(save, true);
      App.api(def.endpoint, { method: 'POST', data: def.payload(v, opts) }).then(function (res) {
        close();
        App.toast('success', res.message || 'Berhasil ditambahkan.');
        if (opts.onSaved) { opts.onSaved(res.data || {}); }
      }).catch(function (ex) {
        save.disabled = false; App.setLoading && App.setLoading(save, false);
        fail(ex.errors, ex.message);
      });
    });

    document.body.appendChild(dlg);
    dlg.showModal();
    var first = form.querySelector('input:not([hidden]), select');
    if (first) { first.focus(); }
  }

  /** Tombol kecil "+ Tambah Cepat" (kelas .quick-add-btn) yang disisipkan di sebelah label dropdown. */
  function button(text, title) {
    var b = el('button', 'quick-add-btn', null);
    b.type = 'button'; b.title = title || 'Tambah data baru ke Master Data tanpa meninggalkan form ini';
    b.appendChild(App.icon('plus')); b.appendChild(document.createTextNode(text || 'Tambah Cepat'));
    return b;
  }

  window.App = window.App || {};
  App.QuickAdd = { open: open, button: button };
})();
