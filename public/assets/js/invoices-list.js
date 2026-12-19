/* Daftar Tagihan: cari, filter (kategori/status/periode/tanggal), sort, paginasi, ringkasan sesuai filter,
   detail, ubah, hapus, pintasan Bayar. Data awal dari JSON di halaman; diperbarui otomatis lewat polling. */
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
  try { raw = JSON.parse($('#inv-list-data').textContent); } catch (e) { return; }
  var canEdit = !!raw.can_edit, canDelete = !!raw.can_delete, canPay = !!raw.can_create, TODAY = raw.today, Pay = App.Pay;
  Pay.setCategories(raw.category_meta);

  var F = raw.filters;
  var state = {
    q: F.q, student_id: F.student_id || 0, category: F.category, status: F.status, month: F.month, year: F.year, from: F.from, to: F.to,
    sort: F.sort, dir: F.dir, page: F.page, per_page: F.per_page
  };
  var data = raw, options = raw.options, lastIds = null, fresh = {}, ctrl = null, seq = 0;
  var ctl = {
    q: $('#f-q'), category: $('#f-category'), status: $('#f-status'), month: $('#f-month'), year: $('#f-year'),
    from: $('#f-from'), to: $('#f-to')
  };

  function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function today() { var p = TODAY.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

  function fillYears() {
    ctl.year.textContent = ''; el('option', null, 'Semua', ctl.year).value = '';
    var ys = options.years.slice(); if (state.year && ys.indexOf(state.year) === -1) { ys.push(state.year); ys.sort(function (a, b) { return b - a; }); }
    ys.forEach(function (y) { el('option', null, String(y), ctl.year).value = String(y); });
    ctl.year.value = state.year ? String(state.year) : '';
  }
  function filterCount() { return [state.month, state.year, state.from, state.to].filter(Boolean).length; }
  function updateFilterCount() { var n = filterCount(), b = $('#f-count'); b.hidden = n === 0; b.textContent = String(n); }
  function syncControls() {
    ctl.q.value = state.q; ctl.category.value = state.category; ctl.status.value = state.status;
    ctl.month.value = state.month ? String(state.month) : ''; ctl.from.value = state.from; ctl.to.value = state.to; fillYears();
  }

  function queryString() {
    var p = new URLSearchParams();
    ['q', 'student_id', 'category', 'status', 'month', 'year', 'from', 'to'].forEach(function (k) { if (state[k]) { p.set(k, state[k]); } });
    if (!(state.sort === 'date' && state.dir === 'desc')) { p.set('sort', state.sort); p.set('dir', state.dir); }
    if (state.page > 1) { p.set('page', state.page); }
    if (state.per_page !== 25) { p.set('per_page', state.per_page); }
    return p.toString();
  }

  var tbody = $('#tbody'), wrap = $('#table-wrap'), empty = $('#empty');

  function renderSummary() {
    var s = data.summary;
    $('#s-count').textContent = App.formatMoney(s.count);
    $('#s-due').textContent = App.rupiah(s.due);
    $('#s-paid').textContent = App.rupiah(s.paid);
    var n = $('#s-sisa'); n.textContent = App.rupiah(s.sisa); n.className = 'stat-value ' + (s.sisa > 0 ? 'is-keluar' : '');
  }

  function iconBtn(parent, tag, name, title, short) {
    var b = el(tag, 'btn btn-ghost btn-icon btn-sm', null, parent);
    if (tag === 'button') { b.type = 'button'; }
    b.title = title; b.dataset.short = short; b.setAttribute('aria-label', title); b.appendChild(App.icon(name));
    return b;
  }

  function renderRows() {
    tbody.textContent = '';
    var has = data.items.length > 0;
    wrap.hidden = !has; empty.hidden = has;
    if (!has) {
      var filtered = state.q || state.student_id || state.category || state.status || state.month || state.year || state.from || state.to;
      $('#empty-title').textContent = filtered ? 'Tidak ada tagihan yang cocok' : 'Belum ada tagihan';
      $('#empty-text').textContent = filtered ? 'Coba ubah atau hapus sebagian filter.' : 'Buat tagihan SPP, antar jemput, atau tagihan lain untuk santri.';
      var cta = $('#empty-cta'); if (cta) { cta.hidden = !!filtered; }
    }
    var now = Date.now();
    data.items.forEach(function (t) { if (lastIds && lastIds.indexOf(t.id) === -1) { fresh[t.id] = now + 2500; } });

    data.items.forEach(function (t) {
      var tr = el('tr', 'row-st-' + t.status + (fresh[t.id] && fresh[t.id] > now ? ' is-new' : ''), null, tbody);
      var c = el('td', 'nowrap', null, tr), a = el('a', 'cell-link', t.code, c); a.href = App.url('tagihan/' + t.id);
      var dt = el('td', 'nowrap tabular', null, tr); el('div', 'cell-main', Pay.fmtDate(t.date), dt);
      if (t.due_date) { el('div', 'cell-sub' + (t.overdue ? ' is-keluar' : ''), 'Tempo ' + Pay.fmtDate(t.due_date) + (t.overdue ? ' • lewat' : ''), dt); }
      var nm = el('td', 'col-name', null, tr); el('div', 'cell-main', null, nm).appendChild(App.studentLink(t.student_id, t.student)); el('div', 'cell-sub nowrap', t.jenjang + ' ' + t.kelas, nm);
      el('td', 'nowrap', t.nis || t.student_code || '', tr);
      el('td', null, null, tr).appendChild(Pay.catBadge(t.category));
      var kd = el('td', 'cell-desc', null, tr); el('div', 'cell-main', t.detail || '—', kd);
      if (t.notes) { el('div', 'cell-sub', t.notes, kd); }
      el('td', 'num amt', App.rupiah(t.due), tr);
      var pc = el('td', 'num amt', App.rupiah(t.paid), tr);
      var bar = el('div', 'pay-progress pay-progress--mini', null, pc); bar.setAttribute('aria-hidden', 'true');
      el('span', null, null, bar).style.width = (t.due > 0 ? Math.min(100, Math.round(t.paid / t.due * 100)) : 0) + '%';
      el('td', 'num', null, tr).appendChild(el('span', 'amt' + (t.sisa > 0 ? ' is-keluar' : ''), App.rupiah(t.sisa)));
      el('td', null, null, tr).appendChild(Pay.statusBadge(t.status));

      var ac = el('td', 'col-actions', null, tr);
      var v = iconBtn(ac, 'a', 'eye', 'Detail', 'Detail'); v.href = App.url('tagihan/' + t.id);
      if (canPay && t.sisa > 0 && t.student_status !== 'nonaktif') { var py = iconBtn(ac, 'a', 'banknote', 'Bayar tagihan ini', 'Bayar'); py.href = App.url('pembayaran/tambah?student_id=' + t.student_id + '&item=' + t.id); }
      if (canEdit) { var ed = iconBtn(ac, 'a', 'pencil', 'Ubah', 'Ubah'); ed.href = App.url('tagihan/' + t.id + '/ubah'); }
      if (canDelete) { iconBtn(ac, 'button', 'trash', 'Hapus', 'Hapus').addEventListener('click', function () { remove(t); }); }
    });
    lastIds = data.items.map(function (t) { return t.id; });
  }

  function renderPager() {
    App.Table.pager($('#pager'), {
      page: data.page, pages: data.pages, total: data.total, perPage: state.per_page, perPageOptions: [10, 25, 50], noun: 'tagihan',
      onPage: function (p) { state.page = p; load(); },
      onPerPage: function (n) { state.per_page = n; state.page = 1; load(); }
    });
  }
  function render() { options = data.options; fillYears(); updateFilterCount(); renderSummary(); renderRows(); renderPager(); }

  function load(opts) {
    opts = opts || {};
    if (ctrl) { ctrl.abort(); }
    ctrl = new AbortController(); var mine = ++seq;
    wrap.classList.add('is-refreshing');
    var qs = queryString();
    history.replaceState(null, '', location.pathname + (qs ? '?' + qs : ''));
    var api = new URLSearchParams(qs); api.set('sort', state.sort); api.set('dir', state.dir);
    return App.api('api/invoices/list?' + api.toString(), { signal: ctrl.signal, headers: opts.background ? { 'X-Background-Poll': '1' } : {} })
      .then(function (res) { if (mine !== seq) { return; } data = res.data; state.page = data.page; render(); })
      .catch(function (e) { if (e && e.name === 'AbortError') { return; } if (mine === seq) { App.toast('error', e.message); } })
      .then(function () { if (mine === seq) { wrap.classList.remove('is-refreshing'); } });
  }

  function remove(t) {
    if (t.paid > 0) {
      App.toast('warning', 'Tagihan ini sudah dibayar ' + App.rupiah(t.paid) + '. Batalkan dahulu transaksi pembayarannya di menu Pembayaran.', { duration: 9000 }); return;
    }
    App.confirm({
      title: 'Hapus tagihan?',
      message: 'Tagihan dihapus dari daftar dan tidak lagi dapat dibayar. Tindakan ini tercatat di Audit Log.',
      details: [
        { label: 'Nomor', value: t.code }, { label: 'Santri', value: t.student }, { label: 'Tagihan', value: t.label },
        { label: 'Nominal', value: App.rupiah(t.due), total: true }
      ],
      confirmText: 'Hapus', tone: 'danger'
    }).then(function (yes) {
      if (!yes) { return; }
      return App.api('api/invoices/' + t.id, { method: 'DELETE' })
        .then(function (res) { App.toast('success', res.message); return load(); })
        .catch(function (e) { App.toast('error', e.message, { duration: 9000 }); if (e.status === 404) { load(); } });
    });
  }

  var sorter = App.Table.sortHeaders($('#thead'), state, function () { state.page = 1; load(); });
  syncControls(); render();

  function bind(c, key, num) { c.addEventListener('change', function () { state[key] = num ? (parseInt(c.value, 10) || 0) : c.value; state.page = 1; load(); }); }
  /* Kolom Cari berupa dropdown santri: klik/ketik, pilih santri → daftar langsung difilter ke santri itu (student_id).
   * Mengetik bebas tanpa memilih tetap mencari berdasarkan potongan teks (nama, NIS, atau nomor tagihan) seperti sebelumnya. */
  var studentCombo = App.Combobox(ctl.q, {
    fetch: function (q, signal) { return App.api('api/students/search?status=semua&limit=10&q=' + encodeURIComponent(q), { signal: signal }).then(function (r) { return r.data.items; }); },
    render: function (s) {
      var kelas = (s.jenjang + ' ' + s.kelas).trim();
      return { title: s.name, sub: (kelas ? kelas + ' • ' : '') + 'NIS ' + (s.nis || s.code) + (s.status === 'nonaktif' ? ' • nonaktif' : '') };
    },
    display: function (s) { return s.name; },
    emptyText: 'Tidak ada santri yang cocok.',
    onSelect: function (s) { state.student_id = s.id; state.q = ''; state.page = 1; load(); },
    onClear: function () {
      state.student_id = 0;
      if (ctl.q.value.trim() === '') { state.q = ''; state.page = 1; load(); } // tombol hapus; bila sedang mengetik, pencarian teks di bawah yang memuat ulang
    }
  });
  if (raw.student) { studentCombo.setValue(raw.student); }
  ctl.q.addEventListener('input', App.debounce(function () { if (studentCombo.value) { return; } state.q = ctl.q.value.trim(); state.page = 1; load(); }, 260));
  $('#filters').addEventListener('submit', function (e) { e.preventDefault(); });
  bind(ctl.category, 'category'); bind(ctl.status, 'status'); bind(ctl.month, 'month', true); bind(ctl.year, 'year', true);
  bind(ctl.from, 'from'); bind(ctl.to, 'to');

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
    state.q = ''; state.student_id = 0; studentCombo.clear(); state.category = ''; state.status = ''; state.month = 0; state.year = 0; state.from = ''; state.to = '';
    state.sort = 'date'; state.dir = 'desc'; state.page = 1;
    syncControls(); sorter.paint(); load();
  });

  App.watch(['payments', 'students'], function () { return load({ background: true }); }, data.rev);
})();
