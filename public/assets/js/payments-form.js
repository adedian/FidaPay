/* Tambah Pembayaran: (a) Pembayaran Tagihan Santri: rekening tujuan -> santri -> tagihan (centang) -> detail pembayaran (nominal) -> ringkasan -> simpan.
   (b) Pemasukan Lain: uang masuk bukan dari tagihan santri (form sederhana, nomor BM). Keduanya menambah saldo rekening tujuan.
   Aturan bisnis: nominal 1..sisa tagihan; tagihan lunas tidak tampil; server memvalidasi ulang di dalam transaksi + kunci baris.
   request_key mencegah transaksi ganda saat klik dua kali / koneksi diulang. */
(function () {
  'use strict';

  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  function el(tag, cls, text, parent) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text != null) { e.textContent = text; }
    if (parent) { parent.appendChild(e); }
    return e;
  }

  var raw;
  try { raw = JSON.parse($('#pay-form-data').textContent); } catch (e) { return; }
  var Pay = App.Pay; Pay.setCategories(raw.category_meta);

  var form = $('#pay-form');
  var f = { type: $('#f-type'), bank: $('#f-bank'), student: $('#f-student'), nis: $('#f-nis'), date: $('#f-date'), notes: $('#f-notes') };

  /* ---------- Sumber pembayaran: Kas atau Rekening ---------- */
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
    fieldOf('source_type').classList.remove('has-error'); $('#err-source_type').textContent = '';
    fieldOf('bank_account_id').classList.remove('has-error'); $('#err-bank_account_id').textContent = '';
  }
  f.type.addEventListener('change', syncSource);
  syncSource();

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
          bankOpts.push(o);
          f.type.value = b.type;           // pilih tipe sesuai sumber baru, lalu daftar disaring ulang
          syncSource();
          f.bank.value = String(b.id);
          f.bank.dispatchEvent(new Event('change', { bubbles: true }));
        }
      });
    });
  }
  var student = null, invoices = [], selected = {}, amounts = {}, submitting = false, preselect = raw.preselect || 0, loadSeq = 0;
  var requestKey = (window.crypto && crypto.randomUUID) ? crypto.randomUUID().replace(/-/g, '') : (Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2));
  requestKey = requestKey.slice(0, 64);

  /* ---------- Util ---------- */
  function fieldOf(key) { return $('[data-field="' + key + '"]', form); }
  function clearErrors() {
    $$('.field.has-error', form).forEach(function (n) { n.classList.remove('has-error'); });
    $$('.field-error', form).forEach(function (n) { n.textContent = ''; });
    $$('[aria-invalid]', form).forEach(function (n) { n.removeAttribute('aria-invalid'); });
    $$('.pay-amount.is-over', form).forEach(function (n) { n.classList.remove('is-over'); });
    $('#form-error').hidden = true;
  }
  function setError(key, msg) {
    var fld = fieldOf(key), box = $('#err-' + key);
    if (key === 'lines') { box.textContent = msg; return true; }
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
  function byId(id) { return invoices.filter(function (i) { return i.id === id; })[0]; }

  /* ---------- Santri & tagihan ---------- */
  function loadOutstanding(s) {
    var seq = ++loadSeq;
    selected = {}; amounts = {}; invoices = [];
    $('#inv-card').hidden = false; render();
    return App.api('api/payments/outstanding/' + s.id).then(function (r) {
      if (seq !== loadSeq) { return; }
      invoices = r.data.invoices;
      if (preselect && byId(preselect)) { selected[preselect] = true; amounts[preselect] = byId(preselect).sisa; }
      preselect = 0;
      render();
    }).catch(function (e) { if (seq === loadSeq) { App.toast('error', e.message); } });
  }
  function selectStudent(s) {
    student = s; f.nis.value = s.nis || s.code || '';
    var fld = fieldOf('student_id'); fld.classList.remove('has-error'); $('#err-student_id').textContent = '';
    loadOutstanding(s);
  }
  function unselectStudent() {
    loadSeq++; student = null; f.nis.value = ''; invoices = []; selected = {}; amounts = {}; render();
  }
  var combo = App.Combobox(f.student, {
    fetch: function (q, signal) { return App.api('api/students/search?status=semua&limit=8&q=' + encodeURIComponent(q), { signal: signal }).then(function (r) { return r.data.items; }); },
    render: function (s) { return { title: s.name, sub: s.jenjang + ' • Kelas ' + s.kelas + ' • ID ' + s.code + (s.nis ? ' • NIS ' + s.nis : '') }; },
    display: function (s) { return s.name; },
    emptyText: 'Tidak ada santri yang cocok.',
    onSelect: selectStudent,
    onClear: unselectStudent
  });

  /* ---------- Render ---------- */
  function selectedList() { return invoices.filter(function (i) { return selected[i.id]; }); }

  function renderInvoices() {
    var body = $('#inv-body'); body.textContent = '';
    var has = invoices.length > 0;
    $('#inv-wrap').hidden = !has; $('#inv-empty').hidden = has || !student;
    $('#chk-all').checked = has && invoices.every(function (i) { return selected[i.id]; });
    $('#chk-all').disabled = !has;
    invoices.forEach(function (i) {
      var tr = el('tr', selected[i.id] ? 'is-selected' : '', null, body);
      var c = el('td', 'pay-check', null, tr), cb = el('input', null, null, c);
      cb.type = 'checkbox'; cb.checked = !!selected[i.id]; cb.setAttribute('aria-label', 'Pilih ' + i.code);
      cb.addEventListener('change', function () { toggle(i, cb.checked); });
      var n = el('td', 'nowrap', null, tr), a = el('a', 'cell-link', i.code, n); a.href = App.url('tagihan/' + i.id); a.target = '_blank'; a.rel = 'noopener';
      el('td', null, null, tr).appendChild(Pay.catBadge(i.category));
      el('td', 'cell-desc', i.detail || '—', tr);
      var d = el('td', 'nowrap tabular', i.due_date ? Pay.fmtDate(i.due_date) : '—', tr);
      if (i.overdue) { el('div', 'cell-sub is-keluar', 'Lewat jatuh tempo', d); }
      el('td', 'num amt', App.rupiah(i.due), tr);
      el('td', 'num amt', App.rupiah(i.paid), tr);
      el('td', 'num', null, tr).appendChild(el('span', 'amt is-keluar', App.rupiah(i.sisa)));
      tr.addEventListener('click', function (ev) { if (ev.target.closest('a,input')) { return; } cb.checked = !cb.checked; toggle(i, cb.checked); });
    });
  }

  function toggle(i, on) {
    if (on) { selected[i.id] = true; if (!amounts[i.id]) { amounts[i.id] = i.sisa; } } else { delete selected[i.id]; delete amounts[i.id]; }
    render();
  }

  function renderDetails() {
    var body = $('#det-body'), sel = selectedList();
    // pertahankan fokus input yang sedang diketik saat ringkasan dihitung ulang
    body.textContent = '';
    // kartu Detail tampil selama santri punya tagihan bersisa; tombol Tambah di pojok kanan atas dipakai untuk memilih tagihannya
    $('#det-card').hidden = !student || invoices.length === 0;
    $('#det-scroll').hidden = sel.length === 0; $('#det-empty').hidden = sel.length > 0;
    sel.forEach(function (i) {
      var tr = el('tr', null, null, body); tr.dataset.id = String(i.id);
      var t = el('td', 'cell-desc', null, tr); el('div', 'cell-main', i.label, t); el('div', 'cell-sub', i.code, t);
      el('td', 'num amt', App.rupiah(i.sisa), tr);
      var c = el('td', 'num', null, tr), inp = el('input', 'input input--money pay-amount', null, c);
      inp.type = 'text'; inp.value = amounts[i.id] ? App.formatMoney(amounts[i.id]) : ''; inp.dataset.id = String(i.id);
      inp.setAttribute('aria-label', 'Nominal dibayar ' + i.code); inp.placeholder = '0';
      App.bindMoney(inp);
      var after = el('td', 'num', null, tr), av = el('span', 'amt', null, after);
      var msg = el('div', 'cell-sub is-keluar', null, after);
      function upd() {
        var v = App.parseMoney(inp.value); amounts[i.id] = v;
        inp.classList.toggle('is-over', v > i.sisa);
        msg.textContent = v > i.sisa ? 'Melebihi sisa tagihan' : (v <= 0 ? 'Nominal harus lebih dari 0' : '');
        av.textContent = App.rupiah(Math.max(0, i.sisa - v));
        av.className = 'amt' + (i.sisa - v > 0 ? ' is-keluar' : ' is-masuk');
        renderSummary();
      }
      inp.addEventListener('input', upd);
      upd();
      var ac = el('td', 'col-actions', null, tr), rm = el('button', 'btn btn-ghost btn-icon btn-sm btn-danger-ghost', null, ac);
      rm.type = 'button'; rm.title = 'Keluarkan dari detail'; rm.setAttribute('aria-label', 'Keluarkan ' + i.code + ' dari detail pembayaran');
      rm.appendChild(App.icon('x'));
      rm.addEventListener('click', function () { closePicker(); toggle(i, false); });
    });
    updateNav();
  }

  /* ---------- Navigasi Detail: Geser Kiri / Geser Kanan / Tambah ---------- */
  var nav = App.DetailNav.attach($('#det-card'), { scroller: $('#det-scroll'), label: 'Detail pembayaran (dapat digeser)', addLabel: 'Tambah', addAria: 'Tambah tagihan ke detail pembayaran', onAdd: openPicker });
  var picker = null;
  function remaining() { return invoices.filter(function (i) { return !selected[i.id]; }); }
  function updateNav() {
    if (!nav) { return; }
    var n = remaining().length;
    nav.setAdd(!!student && n > 0, !student ? 'Pilih santri lebih dulu' : 'Semua tagihan santri ini sudah ada di detail');
    nav.refresh();
    if (!n) { closePicker(); }
  }
  function closePicker() {
    if (!picker) { return; }
    picker.remove(); picker = null;
    document.removeEventListener('pointerdown', onPickerOutside, true); document.removeEventListener('keydown', onPickerKey, true);
    nav.button('add').setAttribute('aria-expanded', 'false');
  }
  function onPickerOutside(e) { if (picker && !picker.contains(e.target) && !nav.button('add').contains(e.target)) { closePicker(); } }
  function onPickerKey(e) { if (e.key === 'Escape') { e.stopPropagation(); closePicker(); nav.button('add').focus(); } }
  function openPicker(btn) {
    if (picker) { closePicker(); return; }
    var rest = remaining(); if (!rest.length) { return; }
    picker = el('div', 'detail-pop', null, btn.parentNode);
    picker.setAttribute('role', 'menu'); picker.setAttribute('aria-label', 'Tagihan yang dapat ditambahkan');
    el('div', 'detail-pop-title', rest.length + ' tagihan bersisa — pilih untuk ditambahkan', picker);
    rest.forEach(function (i) {
      var b = el('button', 'detail-pop-item', null, picker); b.type = 'button'; b.setAttribute('role', 'menuitem');
      var t = el('span', null, null, b); el('span', null, i.label, t); el('small', null, i.code + (i.due_date ? ' • jatuh tempo ' + Pay.fmtDate(i.due_date) : ''), t);
      el('b', null, App.rupiah(i.sisa), b);
      b.addEventListener('click', function () {
        closePicker(); toggle(i, true);
        var row = $('#det-body tr[data-id="' + i.id + '"]');
        if (row) { row.classList.add('is-added'); row.scrollIntoView({ block: 'nearest', inline: 'nearest' }); var inp = $('input', row); if (inp) { inp.focus(); inp.select(); } }
      });
    });
    if (student) { var a = el('a', 'cell-link detail-pop-foot', 'Buat tagihan baru untuk santri ini', picker); a.href = App.url('tagihan/tambah') + '?student_id=' + student.id; a.target = '_blank'; a.rel = 'noopener'; }
    btn.setAttribute('aria-expanded', 'true');
    document.addEventListener('pointerdown', onPickerOutside, true); document.addEventListener('keydown', onPickerKey, true);
    var first = $('button', picker); if (first) { first.focus(); }
  }

  function renderSummary() {
    var sel = selectedList(), box = $('#summary');
    $('#fin-card').hidden = sel.length === 0; box.hidden = sel.length === 0;
    var due = 0, prev = 0, sisa = 0, now = 0;
    sel.forEach(function (i) { due += i.due; prev += i.paid; sisa += i.sisa; now += amounts[i.id] || 0; });
    $('#sm-due').textContent = App.rupiah(due); $('#sm-prev').textContent = App.rupiah(prev); $('#sm-sisa').textContent = App.rupiah(sisa);
    $('#sm-now').textContent = App.rupiah(now);
    var after = $('#sm-after'); after.textContent = App.rupiah(Math.max(0, sisa - now)); after.className = sisa - now > 0 ? 'is-keluar' : '';
  }

  function render() { renderInvoices(); renderDetails(); renderSummary(); }

  $('#chk-all').addEventListener('change', function () {
    var on = this.checked;
    invoices.forEach(function (i) { if (on) { selected[i.id] = true; if (!amounts[i.id]) { amounts[i.id] = i.sisa; } } else { delete selected[i.id]; delete amounts[i.id]; } });
    render();
  });

  /* ---------- Simpan ---------- */
  function payload() {
    return {
      bank_account_id: parseInt(f.bank.value, 10) || null, student_id: student ? student.id : null,
      payment_date: f.date.value, notes: f.notes.value.trim().replace(/\s+/g, ' '), request_key: requestKey,
      lines: selectedList().map(function (i) { return { item_id: i.id, amount: amounts[i.id] || 0 }; })
    };
  }

  function validate(p) {
    var e = {};
    if (!f.type.value) { e.source_type = 'Pilih Kas atau Rekening.'; }
    else if (!p.bank_account_id) { e.bank_account_id = f.type.value === 'kas' ? 'Kas wajib dipilih.' : 'Rekening wajib dipilih.'; }
    if (!p.student_id) { e.student_id = 'Nama santri wajib dipilih dari data santri.'; }
    if (!p.payment_date) { e.payment_date = 'Tanggal pembayaran wajib diisi.'; } else if (p.payment_date > raw.today) { e.payment_date = 'Tanggal pembayaran tidak boleh di masa depan.'; }
    if (!p.lines.length) { if (p.student_id) { e.lines = 'Pilih minimal satu tagihan yang dibayar.'; } }
    p.lines.forEach(function (l) {
      var i = byId(l.item_id);
      if (l.amount <= 0) { e.lines = 'Nominal pembayaran tiap tagihan harus lebih dari 0.'; }
      else if (i && l.amount > i.sisa) { e.lines = 'Nominal pembayaran ' + i.code + ' melebihi sisa tagihan (' + App.rupiah(i.sisa) + ').'; }
    });
    return e;
  }

  function onSubmit(ev) {
    ev.preventDefault();
    if (submitting) { return; }
    clearErrors();
    var p = payload(), errs = validate(p);
    if (Object.keys(errs).length) { showErrors(errs); if (errs.lines && !errs.bank_account_id && !errs.source_type && !errs.student_id) { $('#inv-card').scrollIntoView({ block: 'nearest' }); } return; }
    var total = p.lines.reduce(function (n, l) { return n + l.amount; }, 0);
    var bankLabel = f.bank.options[f.bank.selectedIndex].textContent;
    var det = [{ label: 'Santri', value: student.name }, { label: f.type.value === 'kas' ? 'Kas tujuan' : 'Rekening tujuan', value: bankLabel }, { label: 'Tanggal dibayar', value: Pay.fmtDate(p.payment_date) }];
    selectedList().forEach(function (i) { det.push({ label: i.label, value: App.rupiah(amounts[i.id]) }); });
    det.push({ label: 'Total pembayaran', value: App.rupiah(total), total: true });
    App.confirm({
      title: 'Simpan pembayaran?',
      message: 'Pembayaran akan mengurangi sisa tagihan dan menambah saldo rekening tujuan sebesar total pembayaran.',
      details: det, confirmText: 'Simpan Pembayaran'
    }).then(function (yes) { if (yes) { save(p); } });
  }

  function save(p) {
    if (submitting) { return; }
    var btn = $('#btn-save'); submitting = true; App.setLoading(btn, true, 'Menyimpan...');
    App.api('api/payments', { method: 'POST', data: p }).then(function (res) {
      window.location.href = App.url('pembayaran/' + res.data.receipt.id + '?saved=created'); // tombol tetap "memuat" hingga pindah halaman
    }).catch(function (err) {
      App.setLoading(btn, false); submitting = false;
      showErrors(err.status === 422 ? err.errors : {}, err.message);
      if (err.status === 422 && student) { loadOutstanding(student); } // sisa mungkin berubah oleh transaksi lain
    });
  }
  form.addEventListener('submit', onSubmit);

  /* ---------- Pemasukan Lain (bukan dari tagihan santri) ---------- */
  var inForm = $('#in-form'), inBusy = false, inKey = requestKey.slice(0, 32) + 'l';
  var modeBtns = $$('#mode-switch [data-mode]');
  function setMode(mode, push) {
    var lain = mode === 'lain';
    modeBtns.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.mode === mode ? 'true' : 'false'); });
    form.hidden = lain; inForm.hidden = !lain;
    if (push) { history.replaceState(null, '', location.pathname + (lain ? '?jenis=lain' : '')); }
  }
  modeBtns.forEach(function (b) { b.addEventListener('click', function () { setMode(b.dataset.mode, true); }); });
  function inField(k) { return $('[data-field="' + k + '"]', inForm); }
  function inClear() {
    $$('.field.has-error', inForm).forEach(function (n) { n.classList.remove('has-error'); });
    $$('.field-error', inForm).forEach(function (n) { n.textContent = ''; });
    $('#in-error').hidden = true;
  }
  function inShow(errors, message) {
    var shown = false;
    Object.keys(errors || {}).forEach(function (k) {
      var fld = inField(k), box = document.getElementById('in-err-' + k);
      if (fld && box) { fld.classList.add('has-error'); box.textContent = ''; box.appendChild(App.icon('circle-alert')); box.appendChild(document.createTextNode(errors[k])); shown = true; }
    });
    if (!shown) { var b = $('#in-error'); $('div', b).textContent = message || 'Periksa kembali isian Anda.'; b.hidden = false; b.scrollIntoView({ block: 'nearest' }); }
  }
  inForm.addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (inBusy) { return; }
    inClear();
    var body = {
      direction: 'in', account_id: $('#in-account').value, amount: App.parseMoney($('#in-amount').value), date: $('#in-date').value,
      description: $('#in-desc').value, category: $('#in-category').value, party: $('#in-party').value, ref_no: $('#in-ref').value, note: $('#in-note').value,
      request_key: inKey
    };
    var errs = {};
    if (!body.account_id) { errs.account_id = 'Pilih rekening tujuan.'; }
    if (!(body.amount > 0)) { errs.amount = 'Nominal wajib diisi dan harus lebih dari 0.'; }
    if (!body.date) { errs.date = 'Tanggal wajib diisi.'; } else if (body.date > raw.today) { errs.date = 'Tanggal tidak boleh di masa depan.'; }
    if (!String(body.description).trim()) { errs.description = 'Uraian wajib diisi.'; }
    if (Object.keys(errs).length) { inShow(errs); return; }
    var btn = $('#in-save'); inBusy = true; App.setLoading(btn, true, 'Menyimpan...');
    App.api('api/mutations', { method: 'POST', data: body }).then(function () {
      window.location.href = App.url('pembayaran') + '?saved=lain';
    }).catch(function (err) {
      App.setLoading(btn, false); inBusy = false;
      inShow(err.status === 422 ? err.errors : {}, err.message);
    });
  });

  /* ---------- Awal ---------- */
  setMode(raw.mode === 'lain' ? 'lain' : 'santri', false);
  render();
  if (raw.student) { combo.setValue(raw.student); selectStudent(raw.student); }
  App.watch(['accounts'], function () { /* daftar rekening dimuat ulang saat halaman dibuka */ }, raw.rev);
})();
