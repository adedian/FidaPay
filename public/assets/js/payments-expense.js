/* Tambah Pengeluaran: sumber dana (kas/rekening) -> detail pengeluaran -> ringkasan saldo -> tanggal & keterangan -> simpan (nomor BK).
   Mengurangi saldo sumber dana; saldo tidak boleh minus (server memeriksa ulang di dalam transaksi + kunci baris).
   request_key mencegah transaksi ganda saat klik dua kali / koneksi diulang. Semua teks lewat textContent. */
(function () {
  'use strict';

  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  var raw;
  try { raw = JSON.parse($('#exp-form-data').textContent); } catch (e) { return; }

  var form = $('#pay-form');
  var f = { type: $('#f-type'), bank: $('#f-bank'), category: $('#f-category'), amount: $('#f-amount'), party: $('#f-party'), desc: $('#f-desc'), date: $('#f-date'), ref: $('#f-ref'), note: $('#f-note') };
  var submitting = false;
  var requestKey = ((window.crypto && crypto.randomUUID) ? crypto.randomUUID().replace(/-/g, '') : (Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2))).slice(0, 64);

  function fmtDate(iso) { var p = String(iso || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : (iso || ''); }
  function fieldOf(key) { return $('[data-field="' + key + '"]', form); }
  function clearErrors() {
    $$('.field.has-error', form).forEach(function (n) { n.classList.remove('has-error'); });
    $$('.field-error', form).forEach(function (n) { n.textContent = ''; });
    $$('[aria-invalid]', form).forEach(function (n) { n.removeAttribute('aria-invalid'); });
    $('#form-error').hidden = true;
  }
  function setError(key, msg) {
    var fld = fieldOf(key), box = $('#err-' + key);
    if (!fld || !box) { return false; }
    fld.classList.add('has-error'); box.textContent = ''; box.appendChild(App.icon('circle-alert')); box.appendChild(document.createTextNode(msg));
    var i = $('input,select', fld); if (i) { i.setAttribute('aria-invalid', 'true'); }
    return true;
  }
  function showErrors(errors, message) {
    var first = null, shown = false;
    Object.keys(errors || {}).forEach(function (k) {
      if (setError(k, errors[k])) { shown = true; if (!first && fieldOf(k)) { first = $('input,select', fieldOf(k)); } }
    });
    if (first && first.focus) { first.focus(); }
    if (!shown) { var b = $('#form-error'); $('div', b).textContent = message || 'Periksa kembali isian Anda.'; b.hidden = false; b.scrollIntoView({ block: 'nearest' }); }
  }

  /* ---------- Sumber dana: Kas atau Rekening ---------- */
  var accounts = {};
  raw.banks.forEach(function (b) { accounts[b.id] = b; });
  var bankOpts = Array.prototype.slice.call(f.bank.options).filter(function (o) { return o.value !== ''; });
  var bankField = $('#f-bank-field'), bankEmpty = $('#f-bank-empty');
  function syncSource() {
    var t = f.type.value, list = bankOpts.filter(function (o) { return o.dataset.type === t; });
    while (f.bank.options.length > 1) { f.bank.remove(1); }
    list.forEach(function (o) { f.bank.appendChild(o); });
    f.bank.value = '';
    bankField.hidden = !t; bankEmpty.hidden = !t || list.length > 0;
    $('#f-bank-label').firstChild.textContent = t === 'kas' ? 'Kas ' : 'Rekening ';
    f.bank.options[0].textContent = t === 'kas' ? '— Pilih kas —' : '— Pilih rekening —';
    if (list.length === 1) { f.bank.value = list[0].value; }   // hanya satu pilihan: langsung terpilih
    ['source_type', 'account_id'].forEach(function (k) { fieldOf(k).classList.remove('has-error'); $('#err-' + k).textContent = ''; });
    renderSummary();
  }
  f.type.addEventListener('change', syncSource);
  f.bank.addEventListener('change', renderSummary);

  /* ---------- Tambah Cepat: kas/rekening baru dari Master Data (hanya Super Admin; modal di quick-add.js) ---------- */
  var bankSlot = $('#qa-bank-slot');
  if (raw.can_master && bankSlot && App.QuickAdd) {
    var bankBtn = App.QuickAdd.button('Tambah Cepat', 'Tambah kas/rekening baru ke Master Data tanpa meninggalkan form ini');
    bankSlot.appendChild(bankBtn);
    bankBtn.addEventListener('click', function () {
      App.QuickAdd.open('rekening', {
        defaults: { type: f.type.value || 'bank' },
        existing: bankOpts.map(function (o) { return o.textContent.split(' — ')[0]; }),
        onSaved: function (data) {
          var b = data.item; if (!b) { return; }
          var o = document.createElement('option'); o.value = String(b.id); o.textContent = b.label; o.dataset.type = b.type;
          bankOpts.push(o); accounts[b.id] = { id: b.id, label: b.label, type: b.type, saldo: 0 };
          f.type.value = b.type;           // pilih tipe sesuai sumber baru, lalu daftar disaring ulang
          syncSource();
          f.bank.value = String(b.id);
          f.bank.dispatchEvent(new Event('change', { bubbles: true }));
        }
      });
    });
  }

  /* ---------- Ringkasan saldo ---------- */
  function current() { return accounts[parseInt(f.bank.value, 10)] || null; }
  function renderSummary() {
    var a = current(), box = $('#summary'), hint = $('#f-bank-saldo');
    box.hidden = !a;
    hint.textContent = a ? 'Saldo saat ini ' + App.rupiah(a.saldo) + ' — saldo tidak boleh menjadi minus' : '';
    if (!a) { return; }
    var now = App.parseMoney(f.amount.value), after = a.saldo - now;
    $('#sm-saldo').textContent = App.rupiah(a.saldo);
    $('#sm-now').textContent = App.rupiah(now);
    var el = $('#sm-after'); el.textContent = App.rupiah(after); el.className = after < 0 ? 'is-keluar' : 'is-masuk';
  }
  f.amount.addEventListener('input', renderSummary);

  /* ---------- Simpan ---------- */
  function payload() {
    var clean = function (v) { return String(v).trim().replace(/\s+/g, ' '); };
    return {
      direction: 'out', account_id: f.bank.value, amount: App.parseMoney(f.amount.value), date: f.date.value,
      description: clean(f.desc.value), category: clean(f.category.value), party: clean(f.party.value), ref_no: clean(f.ref.value), note: clean(f.note.value),
      request_key: requestKey
    };
  }
  function validate(p) {
    var e = {}, a = accounts[parseInt(p.account_id, 10)];
    if (!f.type.value) { e.source_type = 'Pilih Kas atau Rekening.'; }
    else if (!p.account_id) { e.account_id = f.type.value === 'kas' ? 'Kas wajib dipilih.' : 'Rekening wajib dipilih.'; }
    if (!(p.amount > 0)) { e.amount = 'Nominal wajib diisi dan harus lebih dari 0.'; }
    else if (a && p.amount > a.saldo) { e.amount = 'Saldo tidak cukup (saldo saat ini ' + App.rupiah(a.saldo) + ').'; }
    if (!p.description) { e.description = 'Uraian wajib diisi.'; }
    if (!p.date) { e.date = 'Tanggal wajib diisi.'; } else if (p.date > raw.today) { e.date = 'Tanggal tidak boleh di masa depan.'; }
    return e;
  }
  function onSubmit(ev) {
    ev.preventDefault();
    if (submitting) { return; }
    clearErrors();
    var p = payload(), errs = validate(p);
    if (Object.keys(errs).length) { showErrors(errs); return; }
    var det = [
      { label: f.type.value === 'kas' ? 'Kas sumber' : 'Rekening sumber', value: f.bank.options[f.bank.selectedIndex].textContent },
      { label: 'Tanggal', value: fmtDate(p.date) }
    ];
    if (p.category) { det.push({ label: 'Kategori', value: p.category }); }
    if (p.party) { det.push({ label: 'Kepada', value: p.party }); }
    det.push({ label: 'Uraian', value: p.description });
    det.push({ label: 'Total pengeluaran', value: App.rupiah(p.amount), total: true });
    App.confirm({
      title: 'Simpan pengeluaran?',
      message: 'Pengeluaran akan mengurangi saldo sumber dana sebesar nominal di atas.',
      details: det, confirmText: 'Simpan Pengeluaran'
    }).then(function (yes) { if (yes) { save(p); } });
  }
  function save(p) {
    if (submitting) { return; }
    var btn = $('#btn-save'); submitting = true; App.setLoading(btn, true, 'Menyimpan...');
    App.api('api/mutations', { method: 'POST', data: p }).then(function () {
      window.location.href = App.url('pembayaran') + '?saved=out';   // tombol tetap "memuat" hingga pindah halaman
    }).catch(function (err) {
      App.setLoading(btn, false); submitting = false;
      showErrors(err.status === 422 ? err.errors : {}, err.message);
    });
  }
  form.addEventListener('submit', onSubmit);

  syncSource();
  App.watch(['accounts'], function () { /* daftar rekening dimuat ulang saat halaman dibuka */ }, raw.rev);
})();
