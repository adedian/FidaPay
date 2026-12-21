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

  function filterCount() { return [state.dir, state.category, state.from, state.to].filter(Boolean).length; }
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

  /* ---------- saldo per kas/rekening: deretan chip (klik = saring kas/rekening itu) ---------- */
  function renderAccounts() {
    var box = $('#mut-accounts'); box.textContent = '';
    (data.accounts || []).forEach(function (a) {
      var c = el('button', 'mut-acc' + (state.account === a.id ? ' is-active' : '') + (a.active ? '' : ' is-muted'), null, box);
      c.type = 'button'; c.setAttribute('aria-pressed', state.account === a.id ? 'true' : 'false');
      c.title = (a.opening ? 'Saldo awal ' + App.rupiah(a.opening) + (a.opening_date ? ' (' + fmtDate(a.opening_date) + ')' : '') : 'Saldo awal belum diisi') + ' — klik untuk menampilkan mutasi ' + a.name;
      c.appendChild(App.icon(a.type === 'kas' ? 'wallet' : 'banknote'));
      el('span', 'mut-acc-name', a.name, c);
      el('span', 'mut-acc-saldo tabular' + (a.saldo < 0 ? ' is-keluar' : ''), App.rupiah(a.saldo), c);
      c.addEventListener('click', function () { state.account = state.account === a.id ? 0 : a.id; state.page = 1; syncControls(); load(); });
    });
  }

  /* ---------- ringkasan di kepala "Hasil": baris · debit · kredit · selisih (+ saldo bila satu kas/rekening) ---------- */
  function renderSummary() {
    var s = data.summary, box = $('#mut-sum'); box.textContent = '';
    function part(label, val, cls) { box.appendChild(document.createTextNode(label + ' ')); el('b', cls || '', val, box); }
    box.appendChild(document.createTextNode(App.formatMoney(data.total) + ' baris'));
    box.appendChild(document.createTextNode(' · ')); part('debit', App.rupiah(s.in), 'is-masuk');
    box.appendChild(document.createTextNode(' · ')); part('kredit', App.rupiah(s.out), 'is-keluar');
    box.appendChild(document.createTextNode(' · ')); part('selisih', App.rupiah(s.in - s.out), s.in - s.out < 0 ? 'is-keluar' : '');
    if (state.account > 0 && !s.scoped) {
      box.appendChild(document.createTextNode(' · ')); part(state.from ? 'saldo awal periode' : 'saldo awal', App.rupiah(s.opening));
      box.appendChild(document.createTextNode(' · ')); part('saldo akhir', App.rupiah(s.closing), s.closing < 0 ? 'is-keluar' : '');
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
  var SEL_KEY = 'fp_mut_sel', SEL_MAX = 200, sel = [];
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
    pb.href = sel.length ? App.url('print/mutasi') + '?sel=' + encodeURIComponent(sel.join(',')) : '#';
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

  function cell(tr, cls, text) {
    var td = el('td', cls, null, tr);
    if (text === '' || text == null) { td.classList.add('is-empty'); } else { td.textContent = text; }
    return td;
  }

  function renderRows() {
    tbody.textContent = '';
    var has = data.rows.length > 0;
    wrap.hidden = !has; empty.hidden = has;
    table.classList.toggle('mut-nosaldo', !(state.account > 0));
    var sortBtn = $('#sort-date'); sortBtn.setAttribute('aria-label', 'Urutkan tanggal: ' + (state.order === 'asc' ? 'terlama dulu' : 'terbaru dulu'));
    $('span', sortBtn).textContent = 'Tgl ' + (state.order === 'asc' ? '▲' : '▼');
    if (!has) {
      var filtered = state.q || state.account || state.dir || state.src || state.category || state.from || state.to;
      $('#empty-title').textContent = filtered ? 'Tidak ada mutasi yang cocok' : 'Belum ada mutasi';
      $('#empty-text').textContent = filtered ? 'Coba ubah atau hapus sebagian filter.' : 'Isi saldo awal kas/rekening di Master Data, lalu catat pemasukan dan pengeluaran di sini.';
    }
    data.rows.forEach(function (r) {
      var tr = el('tr', r.src === 'adj' ? 'is-adj' : null, null, tbody);
      var cs = el('td', 'c-sel', null, tr), cb = el('input', 'mut-check', null, cs);
      cb.type = 'checkbox'; cb.dataset.key = rowKey(r); cb.setAttribute('aria-label', 'Pilih ' + (r.code || r.description));
      cb.addEventListener('change', function () { if (!toggleKey(cb.dataset.key, cb.checked)) { cb.checked = false; } saveSel(); paintSel(); });
      var tg = el('td', 'nowrap tabular c-tgl', null, tr);
      el('span', null, fmtDate(r.date), tg);
      if (r.account_name) { el('div', 'cell-sub', r.account_name, tg); }
      var cd = el('td', 'nowrap c-code', null, tr);
      var prefix = String(r.code || '').slice(0, 2).toUpperCase();
      var vc = prefix === 'BM' ? ' vc-in' : (prefix === 'BK' ? ' vc-out' : '');
      if (r.src === 'pay') { var a = el('a', 'cell-link' + vc, r.code, cd); a.href = App.url('pembayaran/' + r.ref_id); a.title = 'Lihat pembayaran ' + r.code; }
      else if (r.code) { el('span', 'tabular' + vc, r.code, cd); } else { cd.classList.add('is-empty'); }
      cell(tr, 'c-party', r.party || '');
      var kd = el('td', 'c-desc', null, tr);
      el('span', 'cell-main', r.description, kd);
      cell(tr, 'c-cat', r.category || '');
      cell(tr, 'c-ref', r.ref_no || '');
      cell(tr, 'c-note', r.note || '');
      var dd = el('td', 'num c-deb' + (r.in ? '' : ' is-empty'), null, tr); if (r.in) { el('span', 'amt is-masuk', App.rupiah(r.in), dd); }
      var kk = el('td', 'num c-kre' + (r.out ? '' : ' is-empty'), null, tr); if (r.out) { el('span', 'amt is-keluar', App.rupiah(r.out), kk); }
      var sd = el('td', 'num c-sal' + (r.running === null ? ' is-empty' : ''), null, tr);
      if (r.running !== null) { el('span', 'amt tabular' + (r.running < 0 ? ' is-keluar' : ''), App.rupiah(r.running), sd); }
      var ac = el('td', 'col-actions c-act', null, tr);
      if (r.src === 'pay') { var v = el('a', 'btn btn-ghost btn-sm', 'Detail', ac); v.href = App.url('pembayaran/' + r.ref_id); }
      else if (r.src === 'mut') {
        if (raw.can_edit) { iconBtn(ac, 'button', 'pencil', 'Ubah mutasi', 'Ubah').addEventListener('click', function () { openForm(null, r.ref_id); }); }
        if (raw.can_void) { iconBtn(ac, 'button', 'circle-x', 'Batalkan mutasi', 'Batalkan').addEventListener('click', function () { openVoid(r); }); }
      } else { el('span', 'muted small', 'Atur Saldo', ac); }
    });
    paintSel();
  }

  function renderPager() {
    App.Table.pager($('#pager'), {
      page: data.filters.page, pages: data.pages, total: data.total, perPage: state.per_page, perPageOptions: [10, 25, 50, 100], noun: 'baris',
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
  $('#filters').addEventListener('submit', function (e) { e.preventDefault(); state.q = ctl.q.value.trim(); state.page = 1; load(); });
  bind(ctl.account, 'account', true); bind(ctl.dir, 'dir'); bind(ctl.src, 'src'); bind(ctl.category, 'category'); bind(ctl.from, 'from'); bind(ctl.to, 'to');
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
    state.q = ''; state.account = 0; state.dir = ''; state.src = ''; state.category = ''; state.from = ''; state.to = ''; state.page = 1;
    syncControls(); load(); ctl.q.focus();
  });
  var bi = $('#btn-in'), bo = $('#btn-out');
  if (bi) { bi.addEventListener('click', function () { openForm('in'); }); }
  if (bo) { bo.addEventListener('click', function () { openForm('out'); }); }

  syncControls(); render();
  App.watch(['payments', 'accounts'], function () { return load({ background: true }); }, data.rev);
})();
