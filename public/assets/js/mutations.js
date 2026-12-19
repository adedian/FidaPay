/* Mutasi Kas & Bank: buku besar gabungan (pembayaran santri + pemasukan/pengeluaran + penyesuaian saldo) per kas/rekening,
   dengan saldo awal dan saldo akhir berjalan. Filter, paginasi, catat/ubah/batalkan. Semua teks lewat textContent. */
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
  var state = { q: F.q, account: F.account, dir: F.dir, src: F.src, category: F.category, from: F.from, to: F.to, order: F.order, page: F.page, per_page: F.per_page };
  var ctl = { q: $('#f-q'), account: $('#f-account'), dir: $('#f-dir'), src: $('#f-src'), category: $('#f-category'), from: $('#f-from'), to: $('#f-to') };

  function fmtDate(iso) { var p = String(iso || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : (iso || ''); }
  function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function today() { var p = TODAY.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

  function filterCount() { return [state.src, state.category, state.from, state.to].filter(Boolean).length; }
  function syncControls() {
    ctl.q.value = state.q; ctl.account.value = state.account ? String(state.account) : ''; ctl.dir.value = state.dir; ctl.src.value = state.src;
    ctl.category.value = state.category; ctl.from.value = state.from; ctl.to.value = state.to;
  }
  function queryString() {
    var p = new URLSearchParams();
    ['q', 'dir', 'src', 'category', 'from', 'to'].forEach(function (k) { if (state[k]) { p.set(k, state[k]); } });
    if (state.account) { p.set('account', state.account); }
    if (state.order === 'asc') { p.set('order', 'asc'); }
    if (state.page > 1) { p.set('page', state.page); }
    if (state.per_page !== 25) { p.set('per_page', state.per_page); }
    return p.toString();
  }

  /* ---------- kartu saldo per kas/rekening ---------- */
  function renderAccounts() {
    var box = $('#mut-accounts'); box.textContent = '';
    (data.accounts || []).forEach(function (a) {
      var c = el('button', 'mut-acc' + (state.account === a.id ? ' is-active' : '') + (a.active ? '' : ' is-muted'), null, box);
      c.type = 'button'; c.title = 'Tampilkan mutasi ' + a.name;
      var top = el('div', 'mut-acc-top', null, c);
      top.appendChild(App.icon(a.type === 'kas' ? 'wallet' : 'banknote'));
      el('span', 'mut-acc-name', a.name, top);
      el('div', 'mut-acc-saldo tabular' + (a.saldo < 0 ? ' is-keluar' : ''), App.rupiah(a.saldo), c);
      el('div', 'mut-acc-sub', a.opening ? 'Saldo awal ' + App.rupiah(a.opening) + (a.opening_date ? ' (' + fmtDate(a.opening_date) + ')' : '') : 'Saldo awal belum diisi', c);
      c.addEventListener('click', function () { state.account = state.account === a.id ? 0 : a.id; state.page = 1; syncControls(); load(); });
    });
  }

  function renderSummary() {
    var s = data.summary, scoped = state.account > 0 ? '' : ' (semua kas/rekening)';
    $('#s-open-label').textContent = state.from ? 'Saldo Awal Periode' : 'Saldo Awal';
    $('#s-close-label').textContent = (state.from ? 'Saldo Akhir Periode' : 'Saldo Akhir') + (s.scoped ? '*' : '');
    $('#s-open').textContent = App.rupiah(s.opening);
    $('#s-in').textContent = App.rupiah(s.in);
    $('#s-out').textContent = App.rupiah(s.out);
    var cl = $('#s-close'); cl.textContent = App.rupiah(s.closing); cl.className = 'stat-value' + (s.closing < 0 ? ' is-keluar' : '');
    $('#s-close').title = s.scoped ? 'Saldo akhir hanya dari mutasi yang cocok dengan filter' + scoped : '';
  }

  var tbody = $('#tbody'), wrap = $('#table-wrap'), empty = $('#empty');

  function iconBtn(parent, tag, name, title, short) {
    var b = el(tag, 'btn btn-ghost btn-icon btn-sm', null, parent);
    if (tag === 'button') { b.type = 'button'; }
    b.title = title; b.dataset.short = short; b.setAttribute('aria-label', title); b.appendChild(App.icon(name));
    return b;
  }

  function renderRows() {
    tbody.textContent = '';
    var has = data.rows.length > 0;
    wrap.hidden = !has; empty.hidden = has;
    if (!has) {
      var filtered = state.q || state.account || state.dir || state.src || state.category || state.from || state.to;
      $('#empty-title').textContent = filtered ? 'Tidak ada mutasi yang cocok' : 'Belum ada mutasi';
      $('#empty-text').textContent = filtered ? 'Coba ubah atau hapus sebagian filter.' : 'Isi saldo awal kas/rekening di Master Data, lalu catat pemasukan dan pengeluaran di sini.';
    }
    data.rows.forEach(function (r) {
      var tr = el('tr', null, null, tbody);
      el('td', 'nowrap tabular', fmtDate(r.date), tr);
      var cd = el('td', 'nowrap', null, tr);
      if (r.src === 'pay') { var a = el('a', 'cell-link', r.code, cd); a.href = App.url('pembayaran/' + r.ref_id); }
      else if (r.code) { el('span', 'tabular', r.code, cd); } else { el('span', 'muted', '—', cd); }
      el('td', null, r.account_name || 'Tanpa kas/rekening', tr);
      var kd = el('td', 'cell-desc', null, tr);
      el('div', 'cell-main', r.description, kd);
      var sub = [r.party, r.ref_no ? 'Ref: ' + r.ref_no : '', r.note].filter(Boolean).join(' • ');
      if (sub) { el('div', 'cell-sub', sub, kd); }
      if (r.category) { el('span', 'badge ' + (r.src === 'pay' ? 'badge-info' : r.src === 'adj' ? 'badge-muted' : 'badge-gold'), r.category, el('div', 'cell-sub', null, kd)); }
      el('td', 'num', null, tr).appendChild(r.in ? el('span', 'amt is-masuk', App.rupiah(r.in)) : el('span', 'muted', '—'));
      el('td', 'num', null, tr).appendChild(r.out ? el('span', 'amt is-keluar', App.rupiah(r.out)) : el('span', 'muted', '—'));
      var sd = el('td', 'num', null, tr);
      if (r.running === null) { el('span', 'muted', '—', sd); } else { el('span', 'amt tabular' + (r.running < 0 ? ' is-keluar' : ''), App.rupiah(r.running), sd); }
      var ac = el('td', 'col-actions', null, tr);
      if (r.src === 'pay') { var v = iconBtn(ac, 'a', 'eye', 'Lihat pembayaran', 'Detail'); v.href = App.url('pembayaran/' + r.ref_id); }
      else if (r.src === 'mut') {
        if (raw.can_edit) { iconBtn(ac, 'button', 'pencil', 'Ubah mutasi', 'Ubah').addEventListener('click', function () { openForm(null, r.ref_id); }); }
        if (raw.can_void) { iconBtn(ac, 'button', 'circle-x', 'Batalkan mutasi', 'Batalkan').addEventListener('click', function () { openVoid(r); }); }
      } else { el('span', 'muted small', 'Atur Saldo', ac); }
    });
  }

  function renderPager() {
    App.Table.pager($('#pager'), {
      page: data.filters.page, pages: data.pages, total: data.total, perPage: state.per_page, perPageOptions: [10, 25, 50, 100], noun: 'mutasi',
      onPage: function (p) { state.page = p; load(); },
      onPerPage: function (n) { state.per_page = n; state.page = 1; load(); }
    });
  }

  function updateLinks() {
    var n = filterCount(), b = $('#f-count'); b.hidden = n === 0; b.textContent = String(n);
    var p = new URLSearchParams();
    ['q', 'dir', 'src', 'category', 'from', 'to'].forEach(function (k) { if (state[k]) { p.set(k, state[k]); } });
    if (state.account) { p.set('account', state.account); }
    var qs = p.toString();
    var pr = $('#btn-print-mut'); if (pr) { pr.href = App.url('print/mutasi') + (qs ? '?' + qs : ''); }
    ['xlsx', 'pdf'].forEach(function (f) { var a = $('#btn-export-' + f); if (a) { a.href = App.url('api/mutations/export') + '?format=' + f + (qs ? '&' + qs : ''); } });
  }

  function render() { updateLinks(); renderAccounts(); renderSummary(); renderRows(); renderPager(); }

  function load(opts) {
    opts = opts || {};
    if (ctrl) { ctrl.abort(); }
    ctrl = new AbortController(); var mine = ++seq;
    wrap.classList.add('is-refreshing');
    var qs = queryString();
    history.replaceState(null, '', location.pathname + (qs ? '?' + qs : ''));
    return App.api('api/mutations/list' + (qs ? '?' + qs : ''), { signal: ctrl.signal, headers: opts.background ? { 'X-Background-Poll': '1' } : {} })
      .then(function (res) { if (mine !== seq) { return; } data = res.data; state.page = data.filters.page; render(); })
      .catch(function (e) { if (e && e.name === 'AbortError') { return; } if (mine === seq) { App.toast('error', e.message); } })
      .then(function () { if (mine === seq) { wrap.classList.remove('is-refreshing'); } });
  }

  /* ---------- dialog catat / ubah ---------- */
  var dlg = $('#mut-dialog'), form = $('#mut-form'), errBox = $('#mut-error'), editingId = 0, direction = 'in', reqKey = '', busy = false;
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
  function paintDirection() {
    var masuk = direction === 'in';
    $('#mut-title').textContent = (editingId ? 'Ubah ' : 'Catat ') + (masuk ? 'Pemasukan' : 'Pengeluaran');
    $('.modal-icon', dlg).replaceChildren(App.icon(masuk ? 'arrow-down-left' : 'arrow-up-right'));
    $('#mut-party-label').textContent = masuk ? 'Dari (sumber dana)' : 'Kepada (penerima)';
    var list = $('#mut-cat-list'); list.textContent = '';
    (raw.categories[direction] || []).forEach(function (c) { el('option', null, null, list).value = c; });
    $('#mut-save').textContent = editingId ? 'Simpan Perubahan' : (masuk ? 'Simpan Pemasukan' : 'Simpan Pengeluaran');
  }
  function paintSaldo() {
    var id = parseInt($('#mut-account').value, 10), a = (data.accounts || []).filter(function (x) { return x.id === id; })[0];
    $('#mut-saldo').textContent = a ? 'Saldo saat ini ' + App.rupiah(a.saldo) : '';
  }
  function fillForm(m) {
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
    if (!id) { direction = dir; paintDirection(); fillForm(null); dlg.showModal(); $('#mut-amount').focus(); return; }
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
    busy = true; var btn = $('#mut-save'); var label = btn.textContent; App.setLoading(btn, true, 'Menyimpan...');
    App.api(editingId ? 'api/mutations/' + editingId : 'api/mutations', { method: editingId ? 'PUT' : 'POST', data: body })
      .then(function (res) { dlg.close(); App.toast('success', res.message); return load(); })
      .catch(function (err) { showErrors(err.status === 422 ? err.errors : {}, err.message); })
      .then(function () { busy = false; App.setLoading(btn, false); btn.textContent = label; });
  });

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
  $('#filters').addEventListener('submit', function (e) { e.preventDefault(); });
  bind(ctl.account, 'account', true); bind(ctl.dir, 'dir'); bind(ctl.src, 'src'); bind(ctl.category, 'category'); bind(ctl.from, 'from'); bind(ctl.to, 'to');
  $$('.chip[data-range]').forEach(function (c) {
    c.addEventListener('click', function () {
      var t = today(), from = new Date(t);
      if (c.dataset.range === 'week') { from.setDate(from.getDate() - 6); } else if (c.dataset.range === 'month') { from.setDate(1); }
      state.from = iso(from); state.to = iso(t); ctl.from.value = state.from; ctl.to.value = state.to; state.page = 1; load();
    });
  });
  var toolbar = $('#filters'), toggle = $('#f-toggle');
  toggle.addEventListener('click', function () { var open = !toolbar.classList.contains('is-open'); toolbar.classList.toggle('is-open', open); toggle.setAttribute('aria-expanded', String(open)); });
  if (filterCount() > 0) { toolbar.classList.add('is-open'); toggle.setAttribute('aria-expanded', 'true'); }
  $('#f-reset').addEventListener('click', function () {
    state.q = ''; state.account = 0; state.dir = ''; state.src = ''; state.category = ''; state.from = ''; state.to = ''; state.page = 1;
    syncControls(); load(); ctl.q.focus();
  });
  var bi = $('#btn-in'), bo = $('#btn-out');
  if (bi) { bi.addEventListener('click', function () { openForm('in'); }); }
  if (bo) { bo.addEventListener('click', function () { openForm('out'); }); }

  syncControls(); render();
  App.watch(['payments', 'accounts'], function () { return load({ background: true }); }, data.rev);
})();
