/* Pembayaran: satu daftar transaksi uang masuk & keluar per kas/rekening (konsep Mutasi Bank di Cashflow MRB), dengan saldo awal
   dan saldo berjalan. Jenis: Pembayaran Santri (BYR), Pemasukan Lain (BM), Pengeluaran (BK), Penyesuaian Saldo.
   Filter, paginasi, Tambah Pengeluaran / ubah / detail / batalkan transaksi kas. Pembayaran santri dicatat di halaman Tambah Pembayaran.
   Semua teks lewat textContent. */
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
  try { raw = JSON.parse($('#mut-data').textContent); } catch (e) { return; }
  var TODAY = raw.today, F = raw.filters, data = raw, ctrl = null, seq = 0;
  var state = { q: F.q, code: F.code, account: F.account, student_id: F.student_id, type: F.type, status: F.status, category: F.category, from: F.from, to: F.to, order: F.order, page: F.page, per_page: F.per_page };
  var ctl = { q: $('#f-q'), code: $('#f-code'), account: $('#f-account'), type: $('#f-type'), status: $('#f-status'), category: $('#f-category'), from: $('#f-from'), to: $('#f-to') };

  function fmtDate(iso) { var p = String(iso || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : (iso || ''); }
  function fmtDateTime(s) { var d = String(s || '').replace('T', ' '); return fmtDate(d.slice(0, 10)) + ' ' + d.slice(11, 16); }
  function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function today() { var p = TODAY.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

  function filterCount() { return [state.code, state.category, state.status !== 'aktif' ? state.status : ''].filter(Boolean).length; }
  function syncControls() {
    ctl.q.value = state.q; ctl.code.value = state.code; ctl.account.value = state.account ? String(state.account) : ''; ctl.type.value = state.type; ctl.status.value = state.status;
    ctl.category.value = state.category; ctl.from.value = state.from; ctl.to.value = state.to;
  }
  function filterParams() {
    var p = new URLSearchParams();
    ['q', 'code', 'type', 'category', 'from', 'to'].forEach(function (k) { if (state[k]) { p.set(k, state[k]); } });
    if (state.status !== 'aktif') { p.set('status', state.status); }
    if (state.account) { p.set('account', state.account); }
    if (state.student_id) { p.set('student_id', state.student_id); }
    return p;
  }
  function queryString() {
    var p = filterParams();
    if (state.order === 'asc') { p.set('order', 'asc'); }
    if (state.page > 1) { p.set('page', state.page); }
    if (state.per_page !== 25) { p.set('per_page', state.per_page); }
    return p.toString();
  }
  function accountById(id) { return (data.accounts || []).filter(function (a) { return a.id === id; })[0]; }

  /* ---------- saldo per kas/rekening: deretan chip (klik = saring rekening itu) ---------- */
  function renderAccounts() {
    var box = $('#mut-accounts'); box.textContent = '';
    (data.accounts || []).forEach(function (a) {
      var c = el('button', 'mut-acc' + (state.account === a.id ? ' is-active' : '') + (a.active ? '' : ' is-muted'), null, box);
      c.type = 'button'; c.setAttribute('aria-pressed', state.account === a.id ? 'true' : 'false');
      c.title = (a.opening ? 'Saldo awal ' + App.rupiah(a.opening) + (a.opening_date ? ' (' + fmtDate(a.opening_date) + ')' : '') : 'Saldo awal belum diisi') + ' — klik untuk menampilkan transaksi ' + a.name;
      c.appendChild(App.icon(a.type === 'kas' ? 'wallet' : 'banknote'));
      el('span', 'mut-acc-name', a.name, c);
      el('span', 'mut-acc-saldo tabular' + (a.saldo < 0 ? ' is-keluar' : ''), App.rupiah(a.saldo), c);
      c.addEventListener('click', function () { state.account = state.account === a.id ? 0 : a.id; state.page = 1; syncControls(); load(); });
    });
  }

  /* ---------- ringkasan: pemasukan · pengeluaran · selisih · saldo ---------- */
  function renderSummary() {
    var s = data.summary, box = $('#mut-sum'); box.textContent = '';
    function item(label, val, cls) { var d = el('div', 'pay-sum-item', null, box); el('span', 'pay-sum-label', label, d); el('b', 'pay-sum-val tabular ' + (cls || ''), val, d); }
    item('Transaksi', App.formatMoney(data.total));
    item('Pemasukan', App.rupiah(s.in), 'is-masuk');
    item('Pengeluaran', App.rupiah(s.out), 'is-keluar');
    item('Selisih', App.rupiah(s.in - s.out), s.in - s.out < 0 ? 'is-keluar' : '');
    if (state.account > 0 && !s.scoped) {
      item(state.from ? 'Saldo awal periode' : 'Saldo awal', App.rupiah(s.opening));
      item('Saldo akhir', App.rupiah(s.closing), s.closing < 0 ? 'is-keluar' : '');
    } else if (state.account > 0) {
      var a = accountById(state.account); if (a) { item('Saldo ' + a.name, App.rupiah(a.saldo), a.saldo < 0 ? 'is-keluar' : ''); }
    } else {
      var tot = (data.accounts || []).reduce(function (n, a) { return n + a.saldo; }, 0);
      item('Saldo semua rekening', App.rupiah(tot), tot < 0 ? 'is-keluar' : '');
    }
  }

  var tbody = $('#tbody'), wrap = $('#table-wrap'), empty = $('#empty'), table = $('.mut-list');

  function iconBtn(parent, tag, name, title, short) {
    var b = el(tag, 'btn btn-ghost btn-icon btn-sm', null, parent);
    if (tag === 'button') { b.type = 'button'; }
    b.title = title; b.dataset.short = short; b.setAttribute('aria-label', title); b.appendChild(App.icon(name));
    return b;
  }

  /* ---------- pilih baris untuk "Cetak Detail" (bertahan antar halaman/filter selama tab terbuka) ---------- */
  var SEL_KEY = 'fp_pay_sel', SEL_MAX = 200, sel = [];
  try { var sj = JSON.parse(window.sessionStorage.getItem(SEL_KEY) || '[]'); if (Array.isArray(sj)) { sel = sj.map(String); } } catch (x) { /* sessionStorage tidak tersedia */ }
  function saveSel() { try { window.sessionStorage.setItem(SEL_KEY, JSON.stringify(sel)); } catch (x) { /* abaikan */ } }
  function rowKey(r) { return r.src + ':' + r.ref_id; }
  function paintSel() {
    var boxes = $$('.mut-check[data-key]', tbody), on = 0;
    boxes.forEach(function (b) { var c = sel.indexOf(b.dataset.key) !== -1; b.checked = c; if (c) { on++; } var tr = b.closest('tr'); if (tr) { tr.classList.toggle('is-picked', c); } });
    var all = $('#sel-all'); all.checked = boxes.length > 0 && on === boxes.length; all.indeterminate = on > 0 && on < boxes.length;
    $('#sel-count').textContent = sel.length ? sel.length + ' baris dipilih' : '';
    $('#sel-clear').hidden = !sel.length;
    var pb = $('#btn-print-sel');
    pb.setAttribute('aria-disabled', sel.length ? 'false' : 'true');
    pb.classList.toggle('is-disabled', !sel.length);
    pb.href = sel.length ? App.url('print/transaksi') + '?sel=' + encodeURIComponent(sel.join(',')) : '#';
  }
  function toggleKey(k, on) {
    var i = sel.indexOf(k);
    if (on && i === -1) { if (sel.length >= SEL_MAX) { App.toast('warning', 'Maksimal ' + SEL_MAX + ' baris sekali cetak.'); return false; } sel.push(k); }
    if (!on && i !== -1) { sel.splice(i, 1); }
    return true;
  }
  $('#btn-print-sel').addEventListener('click', function (e) { if (!sel.length) { e.preventDefault(); App.toast('warning', 'Centang baris pada tabel terlebih dahulu.'); } });
  $('#sel-clear').addEventListener('click', function () { sel = []; saveSel(); paintSel(); });
  $('#sel-all').addEventListener('change', function (e) {
    var on = e.target.checked;
    $$('.mut-check[data-key]', tbody).forEach(function (b) { toggleKey(b.dataset.key, on); });
    saveSel(); paintSel();
  });

  var TYPE_BADGE = { pay: ['badge-success', 'arrow-down-left'], 'in': ['badge-success', 'arrow-down-left'], out: ['badge-keluar', 'arrow-up-right'], adj: ['badge-muted', 'arrow-left-right'] };

  function renderRows() {
    tbody.textContent = '';
    var has = data.rows.length > 0;
    wrap.hidden = !has; empty.hidden = has;
    var sortBtn = $('#sort-date'); sortBtn.setAttribute('aria-label', 'Urutkan tanggal: ' + (state.order === 'asc' ? 'terlama dulu' : 'terbaru dulu'));
    $('span', sortBtn).textContent = 'Tanggal ' + (state.order === 'asc' ? '▲' : '▼');
    if (!has) {
      var filtered = state.q || state.code || state.account || state.student_id || state.type || state.category || state.from || state.to || state.status !== 'aktif';
      $('#empty-title').textContent = filtered ? 'Tidak ada transaksi yang cocok' : 'Belum ada transaksi';
      $('#empty-text').textContent = filtered ? 'Coba ubah atau hapus sebagian filter.' : 'Isi saldo awal rekening di Master Data, lalu catat pembayaran santri atau pengeluaran di sini.';
    }
    var base = (data.filters.page - 1) * state.per_page;
    data.rows.forEach(function (r, idx) {
      var tr = el('tr', (r.src === 'adj' ? 'is-adj ' : '') + (r.in ? 'is-in ' : '') + (r.out ? 'is-out ' : '') + (r.voided ? 'is-muted is-voided' : ''), null, tbody);
      var cs = el('td', 'c-no', null, tr), cb = el('input', 'mut-check', null, cs);
      cb.type = 'checkbox'; cb.dataset.key = rowKey(r); cb.setAttribute('aria-label', 'Pilih ' + (r.code || r.description));
      cb.addEventListener('change', function () { if (!toggleKey(cb.dataset.key, cb.checked)) { cb.checked = false; } saveSel(); paintSel(); });
      el('span', 'c-no-n tabular', String(base + idx + 1), cs);
      el('td', 'nowrap tabular c-tgl', fmtDate(r.date), tr);
      var cd = el('td', 'nowrap c-code', null, tr);
      var vc = (r.type === 'out' ? ' vc-out' : ' vc-in');
      if (r.src === 'pay') { var a = el('a', 'cell-link' + vc, r.code, cd); a.href = App.url('pembayaran/' + r.ref_id); a.title = 'Lihat detail & cetak bukti ' + r.code; }
      else if (r.src === 'mut') {
        var ob = el('button', 'cell-link link-btn' + vc, r.code, cd); ob.type = 'button'; ob.title = 'Lihat detail & cetak bukti ' + r.code;
        ob.addEventListener('click', function () { openDetail(r.ref_id); });
      } else { cd.classList.add('is-empty'); }
      var jd = el('td', 'c-jenis', null, tr), bd = TYPE_BADGE[r.type] || TYPE_BADGE.adj;
      var badge = el('span', 'badge ' + bd[0], null, jd); badge.appendChild(App.icon(bd[1])); badge.appendChild(document.createTextNode(r.type_label));
      if (r.voided) { el('div', 'cell-sub is-keluar', 'Dibatalkan', jd); }
      var rk = el('td', 'c-acc', r.account_name || '', tr); if (!r.account_name) { rk.textContent = '—'; }
      var kd = el('td', 'c-desc', null, tr);
      el('span', 'cell-main', r.description, kd);
      var subs = [];
      if (r.src === 'pay') { subs.push('Santri: ' + r.party); }
      else if (r.party) { subs.push((r.type === 'out' ? 'Kepada: ' : 'Dari: ') + r.party); }
      if (r.category && r.src !== 'adj') { subs.push(r.category); }
      if (r.ref_no) { subs.push('Ref: ' + r.ref_no); }
      if (r.note) { subs.push(r.note); }
      if (subs.length) { el('div', 'cell-sub', subs.join(' • '), kd); }
      if (r.voided && r.void_reason) { el('div', 'cell-sub is-keluar', 'Dibatalkan: ' + r.void_reason, kd); }
      var dd = el('td', 'num c-deb' + (r.in ? '' : ' is-empty'), null, tr); if (r.in) { el('span', 'amt is-masuk' + (r.voided ? ' is-strike' : ''), App.rupiah(r.in), dd); }
      var kk = el('td', 'num c-kre' + (r.out ? '' : ' is-empty'), null, tr); if (r.out) { el('span', 'amt is-keluar' + (r.voided ? ' is-strike' : ''), App.rupiah(r.out), kk); }
      var sd = el('td', 'num c-sal' + (r.running === null ? ' is-empty' : ''), null, tr);
      if (r.running !== null) { el('span', 'amt tabular' + (r.running < 0 ? ' is-keluar' : ''), App.rupiah(r.running), sd); }
      var ac = el('td', 'col-actions c-act', null, tr);
      if (r.src === 'pay') {
        var v = iconBtn(ac, 'a', 'eye', 'Detail pembayaran', 'Detail'); v.href = App.url('pembayaran/' + r.ref_id);
        var pp = iconBtn(ac, 'a', 'printer', 'Cetak bukti pembayaran', 'Cetak'); pp.href = App.url('print/pembayaran/' + r.ref_id);
      } else if (r.src === 'mut') {
        iconBtn(ac, 'button', 'eye', 'Detail transaksi', 'Detail').addEventListener('click', function () { openDetail(r.ref_id); });
        var pk = iconBtn(ac, 'a', 'printer', 'Cetak bukti', 'Cetak'); pk.href = App.url('print/bukti-kas/' + r.ref_id);
        if (!r.voided && raw.can_edit) { iconBtn(ac, 'button', 'pencil', 'Ubah transaksi', 'Ubah').addEventListener('click', function () { openForm(null, r.ref_id); }); }
        if (!r.voided && raw.can_void) { iconBtn(ac, 'button', 'circle-x', 'Batalkan transaksi', 'Batalkan').addEventListener('click', function () { openVoid(r); }); }
      } else { el('span', 'muted small', 'Atur Saldo', ac); }
    });
    paintSel();
  }

  function renderPager() {
    App.Table.pager($('#pager'), {
      page: data.filters.page, pages: data.pages, total: data.total, perPage: state.per_page, perPageOptions: [10, 25, 50, 100], noun: 'transaksi',
      onPage: function (p) { state.page = p; load(); },
      onPerPage: function (n) { state.per_page = n; state.page = 1; load(); }
    });
  }

  function updateLinks() {
    var n = filterCount(), b = $('#f-count'); b.hidden = n === 0; b.textContent = String(n);
    var qs = filterParams().toString();
    var pr = $('#btn-print-mut'); if (pr) { pr.href = App.url('print/transaksi') + (qs ? '?' + qs : ''); }
    ['xlsx', 'pdf'].forEach(function (f) { var a = $('#btn-export-' + f); if (a) { a.href = App.url('api/payments/export') + '?format=' + f + (qs ? '&' + qs : ''); } });
    // Laporan Pembayaran enam kolom: hanya pembayaran santri; membawa pencarian, rekening, kategori tagihan, tanggal
    var rp = $('#btn-print-report');
    if (rp) {
      var p = new URLSearchParams();
      if (state.q) { p.set('q', state.q); }
      if (state.account) { p.set('bank_id', state.account); }
      if (state.student_id) { p.set('student_id', state.student_id); }
      if (state.category.indexOf('t:') === 0) { p.set('category', state.category.slice(2)); }
      if (state.from) { p.set('from', state.from); }
      if (state.to) { p.set('to', state.to); }
      rp.href = App.url('print/laporan-pembayaran') + (p.toString() ? '?' + p.toString() : '');
    }
  }

  function render() { updateLinks(); renderAccounts(); renderSummary(); renderRows(); renderPager(); }

  function load(opts) {
    opts = opts || {};
    if (ctrl) { ctrl.abort(); }
    ctrl = new AbortController(); var mine = ++seq;
    wrap.classList.add('is-refreshing');
    var qs = queryString();
    history.replaceState(null, '', location.pathname + (qs ? '?' + qs : ''));
    return App.api('api/payments/list' + (qs ? '?' + qs : ''), { signal: ctrl.signal, headers: opts.background ? { 'X-Background-Poll': '1' } : {} })
      .then(function (res) { if (mine !== seq) { return; } data = res.data; state.page = data.filters.page; render(); })
      .catch(function (e) { if (e && e.name === 'AbortError') { return; } if (mine === seq) { App.toast('error', e.message); } })
      .then(function () { if (mine === seq) { wrap.classList.remove('is-refreshing'); } });
  }

  /* ---------- dialog tambah pengeluaran / ubah transaksi kas ---------- */
  var dlg = $('#mut-dialog'), form = $('#mut-form'), errBox = $('#mut-error'), editingId = 0, direction = 'out', reqKey = '', busy = false;
  function newKey() { return 'm' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10); }
  function clearErrors() {
    errBox.hidden = true;
    form.querySelectorAll('.field.has-error').forEach(function (f) { f.classList.remove('has-error'); });
    form.querySelectorAll('.field-error').forEach(function (e) { e.textContent = ''; });
  }
  function showErrors(errors, message) {
    var shown = false;
    Object.keys(errors || {}).forEach(function (k) {
      var e = document.getElementById('mut-err-' + k), f = form.querySelector('[data-field="' + k + '"]');
      if (e && f) { e.textContent = errors[k]; f.classList.add('has-error'); shown = true; }
    });
    if (!shown) { $('div', errBox).textContent = message || 'Gagal menyimpan.'; errBox.hidden = false; }
  }
  function req(text) { var l = el('span', 'req', '*'); l.setAttribute('aria-hidden', 'true'); return [document.createTextNode(text + ' '), l]; }
  function setLabel(id, text, required) { var n = $(id); n.textContent = ''; if (required) { req(text).forEach(function (x) { n.appendChild(x); }); } else { n.textContent = text; } }
  function paintDirection() {
    var masuk = direction === 'in';
    $('#mut-title').textContent = editingId ? (masuk ? 'Ubah Pemasukan Lain' : 'Ubah Pengeluaran') : 'Tambah Pengeluaran';
    $('.modal-icon', dlg).replaceChildren(App.icon(masuk ? 'arrow-down-left' : 'arrow-up-right'));
    setLabel('#mut-account-label', masuk ? 'Rekening Tujuan' : 'Rekening Sumber', true);
    setLabel('#mut-category-label', masuk ? 'Kategori Pembayaran' : 'Kategori Pengeluaran', false);
    setLabel('#mut-amount-label', masuk ? 'Nominal' : 'Nominal Pengeluaran', true);
    setLabel('#mut-desc-label', masuk ? 'Uraian Pembayaran' : 'Uraian Pengeluaran', true);
    $('#mut-party-label').textContent = masuk ? 'Dari (sumber dana)' : 'Kepada (penerima)';
    var list = $('#mut-cat-list'); list.textContent = '';
    (raw.categories[direction] || []).forEach(function (c) { el('option', null, null, list).value = c; });
    $('#mut-save').textContent = editingId ? 'Simpan Perubahan' : 'Simpan Pengeluaran';
  }
  function paintSaldo() {
    var id = parseInt($('#mut-account').value, 10), a = accountById(id);
    $('#mut-saldo').textContent = a ? 'Saldo saat ini ' + App.rupiah(a.saldo) + (direction === 'out' ? ' — saldo tidak boleh menjadi minus' : '') : '';
  }
  function fillForm(m) {
    $('#mut-code').value = m ? m.code : 'Otomatis saat disimpan';
    $('#mut-account').value = m ? String(m.account_id) : (state.account ? String(state.account) : '');
    $('#mut-amount').value = m ? App.formatMoney(m.amount) : '';
    $('#mut-date').value = m ? m.date : TODAY;
    $('#mut-desc').value = m ? m.description : '';
    $('#mut-category').value = m && m.category ? m.category : '';
    $('#mut-party').value = m && m.party ? m.party : '';
    $('#mut-ref').value = m && m.ref_no ? m.ref_no : '';
    $('#mut-note').value = m && m.note ? m.note : '';
    paintSaldo();
  }
  function openForm(dir, id) {
    clearErrors(); form.reset(); editingId = id || 0; reqKey = newKey();
    if (!id) { direction = dir || 'out'; paintDirection(); fillForm(null); dlg.showModal(); $('#mut-amount').focus(); return; }
    App.api('api/mutations/' + id).then(function (res) {
      direction = res.data.direction; paintDirection(); fillForm(res.data);
      $('#mut-account').disabled = false; dlg.showModal(); $('#mut-amount').focus();
    }).catch(function (e) { App.toast('error', e.message); });
  }
  $('#mut-account').addEventListener('change', paintSaldo);
  $('#mut-cancel').addEventListener('click', function () { dlg.close(); });
  form.addEventListener('submit', function (e) {
    e.preventDefault(); if (busy) { return; } clearErrors();
    var body = {
      direction: direction, account_id: $('#mut-account').value, amount: App.parseMoney($('#mut-amount').value), date: $('#mut-date').value,
      description: $('#mut-desc').value, category: $('#mut-category').value, party: $('#mut-party').value, ref_no: $('#mut-ref').value, note: $('#mut-note').value,
      request_key: reqKey
    };
    // validasi sisi layar (server tetap memeriksa ulang di dalam transaksi database)
    var errs = {};
    if (!body.account_id) { errs.account_id = direction === 'out' ? 'Pilih rekening sumber.' : 'Pilih rekening tujuan.'; }
    if (!(body.amount > 0)) { errs.amount = 'Nominal wajib diisi dan harus lebih dari 0.'; }
    if (!body.date) { errs.date = 'Tanggal wajib diisi.'; } else if (body.date > TODAY) { errs.date = 'Tanggal tidak boleh di masa depan.'; }
    if (!String(body.description).trim()) { errs.description = 'Uraian wajib diisi.'; }
    var acc = accountById(parseInt(body.account_id, 10));
    if (!editingId && direction === 'out' && acc && body.amount > acc.saldo && !errs.amount) { errs.amount = 'Saldo tidak cukup (saldo saat ini ' + App.rupiah(acc.saldo) + ').'; }
    if (Object.keys(errs).length) { showErrors(errs); return; }
    busy = true; var btn = $('#mut-save'); var label = btn.textContent; App.setLoading(btn, true, 'Menyimpan...');
    App.api(editingId ? 'api/mutations/' + editingId : 'api/mutations', { method: editingId ? 'PUT' : 'POST', data: body })
      .then(function (res) { dlg.close(); App.toast('success', res.message); return load(); })
      .catch(function (err) { showErrors(err.status === 422 ? err.errors : {}, err.message); })
      .then(function () { busy = false; App.setLoading(btn, false); btn.textContent = label; });
  });

  /* ---------- dialog detail transaksi kas/bank ---------- */
  var ddlg = $('#dt-dialog'), detailRow = null;
  function openDetail(id) {
    App.api('api/mutations/' + id).then(function (res) {
      var m = res.data, masuk = m.direction === 'in', list = $('#dt-list'); list.textContent = '';
      detailRow = m;
      $('#dt-title').textContent = masuk ? 'Detail Pemasukan Lain' : 'Detail Pengeluaran';
      $('#dt-sub').textContent = m.code + (m.by ? ' • dicatat oleh ' + m.by : '') + (m.created_at ? ' • ' + fmtDateTime(m.created_at) : '');
      $('#dt-icon').replaceChildren(App.icon(masuk ? 'arrow-down-left' : 'arrow-up-right'));
      function row(label, val, cls, span) { if (val === null || val === undefined || val === '') { return; } var d = el('div', span ? 'span-2' : '', null, list); el('dt', null, label, d); el('dd', cls || '', val, d); }
      row('Nomor Bukti', m.code); row('Tanggal Transaksi', fmtDate(m.date));
      row('Jenis Transaksi', masuk ? 'Pemasukan Lain' : 'Pengeluaran');
      row(masuk ? 'Rekening Tujuan' : 'Rekening Sumber', m.account_name);
      row(masuk ? 'Kategori Pembayaran' : 'Kategori Pengeluaran', m.category);
      row(masuk ? 'Dari' : 'Kepada', m.party);
      row('Nominal', App.rupiah(m.amount), masuk ? 'is-masuk' : 'is-keluar');
      row('Uraian', m.description, '', true); row('No. Referensi / Lampiran', m.ref_no); row('Keterangan Tambahan', m.note, '', true);
      var vb = $('#dt-void'); vb.hidden = !m.voided_at;
      if (m.voided_at) { $('div', vb).textContent = 'Dibatalkan ' + fmtDateTime(m.voided_at) + '. Alasan: ' + (m.void_reason || '—') + '. Tidak dihitung ke saldo.'; }
      $('#dt-print').href = App.url('print/bukti-kas/' + m.id);
      $$('.dt-act', ddlg).forEach(function (n) { n.remove(); });
      var foot = $('.modal-foot', ddlg), printBtn = $('#dt-print');
      if (!m.voided_at && raw.can_edit) {
        var eb = el('button', 'btn btn-secondary dt-act', 'Ubah', foot); eb.type = 'button'; foot.insertBefore(eb, printBtn);
        eb.addEventListener('click', function () { ddlg.close(); openForm(null, m.id); });
      }
      if (!m.voided_at && raw.can_void) {
        var vbn = el('button', 'btn btn-secondary btn-danger-ghost dt-act', 'Batalkan', foot); vbn.type = 'button'; foot.insertBefore(vbn, printBtn);
        vbn.addEventListener('click', function () { ddlg.close(); openVoid({ ref_id: m.id, code: m.code, account_name: m.account_name, in: masuk ? m.amount : 0, out: masuk ? 0 : m.amount, description: m.description }); });
      }
      ddlg.showModal();
    }).catch(function (e) { App.toast('error', e.message); });
  }
  $('#dt-close').addEventListener('click', function () { ddlg.close(); });

  /* ---------- dialog batalkan ---------- */
  var vdlg = $('#mv-dialog'), vform = $('#mv-form'), voiding = null;
  function openVoid(r) {
    voiding = r; $('#mv-error').hidden = true; $('#mv-err-reason').textContent = ''; $('#mv-reason').value = '';
    $('#mv-info').textContent = (r.code || '') + ' · ' + (r.account_name || '') + ' · ' + App.rupiah(r.in || r.out) + (r.in ? ' (masuk)' : ' (keluar)') + ' · ' + r.description;
    vdlg.showModal(); $('#mv-reason').focus();
  }
  $('#mv-cancel').addEventListener('click', function () { vdlg.close(); });
  vform.addEventListener('submit', function (e) {
    e.preventDefault();
    var reason = $('#mv-reason').value.trim().replace(/\s+/g, ' ');
    if (reason.length < 3) { $('#mv-err-reason').textContent = 'Alasan pembatalan wajib diisi (minimal 3 karakter).'; $('#mv-reason').focus(); return; }
    var btn = $('#mv-save'); App.setLoading(btn, true, 'Membatalkan...');
    App.api('api/mutations/' + voiding.ref_id + '/void', { method: 'POST', data: { reason: reason } })
      .then(function (res) { vdlg.close(); App.toast('success', res.message); return load(); })
      .catch(function (err) { var box = $('#mv-error'); $('div', box).textContent = (err.errors && err.errors.reason) || err.message; box.hidden = false; })
      .then(function () { App.setLoading(btn, false); });
  });

  /* ---------- filter ---------- */
  function bind(c, key, num) { c.addEventListener('change', function () { state[key] = num ? (parseInt(c.value, 10) || 0) : c.value; state.page = 1; load(); }); }
  ctl.q.addEventListener('input', App.debounce(function () { state.q = ctl.q.value.trim(); state.page = 1; load(); }, 260));
  ctl.code.addEventListener('input', App.debounce(function () { state.code = ctl.code.value.trim(); state.page = 1; load(); }, 260));
  $('#filters').addEventListener('submit', function (e) { e.preventDefault(); state.q = ctl.q.value.trim(); state.page = 1; load(); });
  bind(ctl.account, 'account', true); bind(ctl.type, 'type'); bind(ctl.status, 'status'); bind(ctl.category, 'category'); bind(ctl.from, 'from'); bind(ctl.to, 'to');
  $$('.chip[data-range]').forEach(function (c) {
    c.addEventListener('click', function () {
      var t = today(), from = new Date(t);
      if (c.dataset.range === 'week') { from.setDate(from.getDate() - 6); } else if (c.dataset.range === 'month') { from.setDate(1); }
      state.from = iso(from); state.to = iso(t); ctl.from.value = state.from; ctl.to.value = state.to; state.page = 1; load();
    });
  });
  var adv = $('#f-adv'); if (filterCount() > 0) { adv.open = true; }
  $('#sort-date').addEventListener('click', function () { state.order = state.order === 'asc' ? 'desc' : 'asc'; state.page = 1; load(); });
  $('#f-reset').addEventListener('click', function () {
    state.q = ''; state.code = ''; state.account = 0; state.student_id = 0; state.type = ''; state.status = 'aktif'; state.category = ''; state.from = ''; state.to = ''; state.page = 1;
    syncControls(); load(); ctl.q.focus();
  });
  var bo = $('#btn-out');
  if (bo) { bo.addEventListener('click', function () { openForm('out'); }); }

  syncControls(); render();
  // Kembali dari Tambah Pembayaran (pemasukan lain): konfirmasi sekali, lalu bersihkan alamat
  if (new URLSearchParams(location.search).get('saved')) { App.toast('success', 'Pembayaran berhasil disimpan. Saldo rekening bertambah.'); var q0 = queryString(); history.replaceState(null, '', location.pathname + (q0 ? '?' + q0 : '')); }
  App.watch(['payments', 'accounts'], function () { return load({ background: true }); }, data.rev);
})();
