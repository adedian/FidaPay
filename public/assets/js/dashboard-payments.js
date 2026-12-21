/* Dashboard Pembayaran: kartu ringkasan, grafik, per kategori, distribusi, ringkasan tagihan, dan riwayat pembayaran terbaru.
   Semua angka berasal dari /api/dashboard/payments (DB nyata). Filter periode: bulan, tahun, rentang tanggal, semua.
   Diperbarui otomatis lewat polling revisi (App.watch) tanpa memuat ulang halaman. Teks selalu lewat textContent.
   Juga: tab Pembayaran/Tabungan (bila menu Tabungan aktif) dan muat ulang halaman bila pengaturan Tabungan berubah. */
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
  try { raw = JSON.parse($('#dash-data').textContent); } catch (e) { return; }
  var data = raw.pembayaran;
  if (!data || !$('#pd-root')) { return; }

  var NOW = new Date();
  var state = { data: data, seq: 0, tab: 'terbaru', busy: false };
  var chart1, chart2;
  var SERIES1 = [{ key: 'cash', name: 'Uang masuk', cls: 's1' }];
  var SERIES2 = [{ key: 'due', name: 'Tagihan', cls: 's2' }, { key: 'paid', name: 'Terbayar', cls: 's1' }];

  /* ---------- Filter periode ---------- */
  var f = { period: $('#pf-period'), month: $('#pf-month'), year: $('#pf-year'), from: $('#pf-from'), to: $('#pf-to') };
  function syncFields() {
    var mode = f.period.value;
    $$('#pd-filter [data-for]').forEach(function (n) { n.hidden = n.getAttribute('data-for').split(' ').indexOf(mode) < 0; });
  }
  function setFilter(per) {
    f.period.value = per.mode; f.month.value = String(per.month); f.year.value = String(per.year);
    f.from.value = per.mode === 'range' ? (per.from || '') : ''; f.to.value = per.mode === 'range' ? (per.to || '') : '';
    syncFields();
  }
  function queryString() {
    var q = ['period=' + encodeURIComponent(f.period.value)];
    if (f.period.value === 'month') { q.push('month=' + f.month.value, 'year=' + f.year.value); }
    if (f.period.value === 'year') { q.push('year=' + f.year.value); }
    if (f.period.value === 'range') { q.push('from=' + encodeURIComponent(f.from.value), 'to=' + encodeURIComponent(f.to.value)); }
    return q.join('&');
  }
  f.period.addEventListener('change', syncFields);

  /* ---------- Angka ---------- */
  function money(node, n) {
    node.textContent = '';
    el('span', 'cur', 'Rp', node);
    node.appendChild(document.createTextNode(' ' + App.formatMoney(Math.max(0, n))));
  }
  function setCard(key, value, isMoney, note) {
    var node = $('[data-pd="' + key + '"]'); if (!node) { return; }
    var changed = node.dataset.v !== undefined && node.dataset.v !== String(value);
    if (isMoney) { money(node, value); } else { node.textContent = App.formatMoney(value); }
    node.dataset.v = String(value);
    var n = $('[data-pd-note="' + key + '"]'); if (n) { n.textContent = note || '\u00a0'; }
    if (changed) { var card = node.closest('.stat'); card.classList.remove('is-updated'); void card.offsetWidth; card.classList.add('is-updated'); }
  }
  function renderCards(d) {
    var c = d.cards, pct = c.persen + '% dari total tagihan';
    setCard('tagihan', c.tagihan, true, App.formatMoney(c.jumlah_item) + ' tagihan');
    setCard('diterima', c.diterima, true, c.tagihan > 0 ? pct : 'Belum ada tagihan');
    setCard('sisa', c.sisa, true, c.sisa > 0 ? 'Belum tertagih' : (c.tagihan > 0 ? 'Semua tertagih' : ''));
    setCard('santri', c.santri, false, 'Santri aktif');
    setCard('belum_bayar', c.belum_bayar, false, d.sisa_status.belum_bayar > 0 ? 'Sisa ' + App.rupiah(d.sisa_status.belum_bayar) : 'tagihan');
    setCard('belum_lunas', c.belum_lunas, false, d.sisa_status.belum_lunas > 0 ? 'Sisa ' + App.rupiah(d.sisa_status.belum_lunas) : 'tagihan');
    setCard('lunas', c.lunas, false, 'tagihan');
  }

  /* ---------- Grafik ---------- */
  function renderCharts(d) {
    var m = d.monthly;
    var unit = m.unit === 'hari' ? 'harian' : 'bulanan';
    $('#pc1-sub').textContent = 'Uang diterima per ' + m.unit + ' menurut tanggal pembayaran • total ' + App.rupiah(m.totals.cash);
    $('#pc2-sub').textContent = 'Tagihan dan yang terbayar per ' + m.unit + ' tagihan (' + unit + ') • ' + App.rupiah(m.totals.paid) + ' dari ' + App.rupiah(m.totals.due);
    chart1.update(m.buckets);
    chart2.update(m.buckets);
    var l1 = $('#pc1-legend [data-legend-val="cash"]'); if (l1) { l1.textContent = App.rupiah(m.totals.cash); }
    var lg = $('#pc2-legend');
    SERIES2.forEach(function (s) { var v = $('[data-legend-val="' + s.key + '"]', lg); if (v) { v.textContent = App.rupiah(m.totals[s.key]); } });
  }

  /* ---------- Per kategori & distribusi ---------- */
  function bar(parent, pct, cls) {
    var meter = el('div', 'meter' + (cls ? ' ' + cls : ''), null, parent);
    meter.setAttribute('role', 'img');
    var fill = el('span', null, null, meter); fill.style.width = Math.max(0, Math.min(100, pct)) + '%';
    return meter;
  }
  function renderCats(d) {
    var host = $('#pd-cats'); host.textContent = '';
    var has = d.categories.some(function (c) { return c.items > 0; });
    if (!has) { el('p', 'muted', 'Belum ada tagihan pada periode ini.', host); return; }
    d.categories.forEach(function (c) {
      if (c.items === 0) { return; }
      var row = el('div', 'jenjang-row', null, host), meta = el('div', 'meta', null, row);
      var left = el('div', 'cluster', null, meta);
      el('span', 'badge badge-outline', c.name, left);
      el('span', 'muted small', App.formatMoney(c.items) + ' tagihan', left);
      el('span', 'amount', App.rupiah(c.paid) + ' / ' + App.rupiah(c.due), meta);
      var m = bar(row, c.percent); m.setAttribute('aria-label', c.name + ': ' + c.percent + '% terbayar');
      el('div', 'cell-sub', c.percent + '% terbayar • sisa ' + App.rupiah(c.sisa), row).style.marginTop = '6px';
    });
  }
  var PALETTE = ['var(--chart-1)', 'var(--gold-500)', 'var(--info-700)', 'var(--emerald-600)', 'var(--danger-700)', 'var(--green-800)'];
  function stacked(parent, items) {
    var track = el('div', 'pd-stack', null, parent);
    track.setAttribute('role', 'img');
    track.setAttribute('aria-label', items.map(function (i) { return i.name + ' ' + i.share + '%'; }).join(', '));
    items.forEach(function (it, i) {
      if (it.share <= 0) { return; }
      var seg = el('span', null, null, track); seg.style.width = it.share + '%'; seg.style.background = PALETTE[i % PALETTE.length]; seg.title = it.name + ' — ' + it.share + '%';
    });
    var ul = el('ul', 'pd-dist-list', null, parent);
    items.forEach(function (it, i) {
      var li = el('li', null, null, ul);
      var sw = el('span', 'chart-swatch', null, li); sw.style.background = PALETTE[i % PALETTE.length];
      el('span', 'pd-dist-name', it.name, li);
      el('span', 'pd-dist-val', App.rupiah(it.total) + ' • ' + String(it.share).replace('.', ',') + '%', li);
    });
  }
  function renderDist(d) {
    var host = $('#pd-dist'); host.textContent = '';
    var cats = d.categories.filter(function (c) { return c.paid > 0; }).map(function (c) { return { name: c.name, total: c.paid, share: c.share }; });
    if (!cats.length) { el('p', 'muted', 'Belum ada pembayaran yang diterima pada periode ini.', host); return; }
    el('h3', 'pd-sub', 'Menurut kategori', host); stacked(host, cats);
    el('h3', 'pd-sub', 'Menurut rekening sumber', host);
    stacked(host, d.accounts.map(function (a) { return { name: a.name, total: a.total, share: a.share }; }));
  }

  /* ---------- Tabel ---------- */
  function fmtDate(iso) { return App.Pay.fmtDate(iso); }
  function renderInvoices(d) {
    var list = state.tab === 'terbaru' ? mergeLatest(d.invoices) : (d.invoices[state.tab] || []);
    var body = $('#pinv-body'); body.textContent = '';
    $('#pinv-empty').hidden = list.length > 0; $('#pinv-body').closest('.table-wrap').hidden = list.length === 0;
    list.forEach(function (r) {
      var tr = el('tr', null, null, body);
      el('td', 'nowrap tabular', fmtDate(r.date), tr);
      var sc = el('td', null, null, tr), a = el('a', 'cell-link cell-main', r.student, sc); a.href = App.url('tagihan/' + r.id);
      var tc = el('td', null, null, tr); App.Pay.catBadge(r.category); tc.appendChild(App.Pay.catBadge(r.category));
      if (r.detail) { tc.appendChild(document.createTextNode(' ')); el('span', 'cell-sub', r.detail, tc); }
      el('td', 'num tabular', App.rupiah(r.due), tr);
      el('td', 'num tabular', App.rupiah(r.paid), tr);
      el('td', 'num tabular', App.rupiah(r.sisa), tr);
      el('td', null, null, tr).appendChild(App.Pay.statusBadge(r.status));
    });
    App.Table.stack($('#pinv-body').closest('table'));
    var more = $('#pinv-more'), st = state.tab === 'terbaru' ? '' : '?status=' + state.tab;
    more.href = App.url('tagihan') + st;
    more.hidden = false;
  }
  /** "Terbaru" = lima tagihan terbaru dari seluruh status. */
  function mergeLatest(inv) {
    var all = [].concat(inv.belum_bayar, inv.belum_lunas, inv.lunas);
    all.sort(function (a, b) { return a.date < b.date ? 1 : a.date > b.date ? -1 : b.id - a.id; });
    return all.slice(0, 5);
  }
  function renderRecent(d) {
    var body = $('#prec-body'); body.textContent = '';
    var has = d.recent.length > 0;
    $('#prec-empty').hidden = has; $('#prec-body').closest('.table-wrap').hidden = !has;
    d.recent.forEach(function (r) {
      var tr = el('tr', null, null, body);
      el('td', 'nowrap tabular', fmtDate(r.date), tr);
      var sc = el('td', null, null, tr), a = el('a', 'cell-link cell-main', r.student, sc); a.href = App.url('pembayaran/' + r.id);
      el('div', 'cell-sub', r.code, sc);
      el('td', null, r.categories || '–', tr);
      el('td', 'num tabular', App.rupiah(r.amount), tr);
      el('td', 'cell-sub', r.account || 'Tidak dicatat', tr);
      var ac = el('td', 'col-actions', null, tr), v = el('a', 'btn btn-ghost btn-icon btn-sm', null, ac);
      v.href = App.url('pembayaran/' + r.id); v.title = 'Lihat detail'; v.setAttribute('aria-label', 'Lihat detail pembayaran ' + r.code); v.dataset.short = 'Detail';
      v.appendChild(App.icon('eye'));
    });
    App.Table.stack($('#prec-body').closest('table'));
  }

  /* ---------- Rekening & saldo ---------- */
  function renderBalances(d) {
    var b = d.balances, list = $('#pacc-list'); list.textContent = '';
    money($('#pacc-total'), b.total);
    $('#pacc-note').textContent = b.accounts.length ? b.accounts.length + ' kas/rekening • bulan ini +' + App.rupiah(b.month) + ' • ' + App.formatMoney(b.trx) + ' transaksi' : 'Belum ada kas/rekening';
    if (!b.accounts.length) { el('p', 'muted', 'Belum ada kas/rekening. Tambahkan di Master Data → Kas & Rekening.', list); return; }
    b.accounts.forEach(function (a) {
      var c = el('div', 'pd-acc-card' + (a.active ? '' : ' is-muted'), null, list), top = el('div', 'pd-acc-top', null, c);
      el('span', 'pd-acc-ico', null, top).appendChild(App.icon(a.type === 'kas' ? 'wallet' : 'banknote'));
      var nm = el('div', 'pd-acc-name', null, top); el('b', null, a.name + (a.active ? '' : ' (nonaktif)'), nm);
      if (a.type === 'kas' || a.type === 'bank') { el('span', 'badge ' + (a.type === 'kas' ? 'badge-gold' : 'badge-info') + ' pd-acc-type', a.type === 'kas' ? 'Kas' : 'Bank', top); }
      var sub = a.type === 'kas' ? (a.holder || 'Uang tunai') : [a.bank, a.number].filter(Boolean).join(' · ') || a.holder; if (sub) { el('small', null, sub, nm); }
      money(el('div', 'pd-acc-saldo', null, c), a.saldo);
      var m = el('div', 'pd-acc-meta', null, c);
      el('span', 'is-masuk', '+' + App.rupiah(a.month) + ' bulan ini', m);
      el('span', null, App.formatMoney(a.trx) + ' transaksi' + (a.last ? ' • terakhir ' + fmtDate(a.last) : ''), m);
      if (b.can_adjust && a.id > 0 && App.AccountAdjust) {
        var ab = el('button', 'btn btn-ghost btn-sm pd-acc-adjust', null, c); ab.type = 'button'; ab.appendChild(App.icon('wallet')); el('span', null, 'Atur Saldo', ab);
        ab.setAttribute('aria-label', 'Atur saldo ' + a.name);
        ab.addEventListener('click', function () { App.AccountAdjust.open({ id: a.id, name: a.name, type: a.type, saldo: a.saldo }, function () { load(); }); });
      }
    });
  }

  function renderAll(d) {
    state.data = d;
    var meta = {};
    d.categories.forEach(function (c) { meta[c.code] = { name: c.name, type: c.type }; });
    App.Pay.setCategories(meta);   // nama & warna kategori dari Master Data (termasuk kategori buatan sendiri)
    $('#pd-period').textContent = 'Periode tagihan: ' + d.period.label + (d.period.mode === 'all' ? '' : ' (menurut tanggal tagihan)');
    renderBalances(d); renderCards(d); renderCharts(d); renderCats(d); renderDist(d); renderInvoices(d); renderRecent(d);
  }

  /* ---------- Muat data ---------- */
  function load(background) {
    var seq = ++state.seq, stats = $('#pd-stats');
    if (!background) { stats.setAttribute('aria-busy', 'true'); stats.classList.add('is-refreshing'); }
    $('#pd-error').hidden = true;
    return App.api('api/dashboard/payments?' + queryString(), { headers: background ? { 'X-Background-Poll': '1' } : {} })
      .then(function (res) { if (seq === state.seq) { renderAll(res.data); } return res.data; })
      .catch(function (e) {
        if (seq !== state.seq) { return; }
        var box = $('#pd-error'); $('div', box).textContent = e.message || 'Gagal memuat data.'; box.hidden = false;
      })
      .then(function () { if (seq === state.seq) { stats.setAttribute('aria-busy', 'false'); stats.classList.remove('is-refreshing'); } });
  }

  $('#pd-filter').addEventListener('submit', function (e) {
    e.preventDefault();
    if (f.period.value === 'range' && f.from.value && f.to.value && f.from.value > f.to.value) {
      var t = f.from.value; f.from.value = f.to.value; f.to.value = t;   // rentang terbalik: tukar saja
    }
    if (f.period.value === 'range' && !f.from.value && !f.to.value) { if (!e.target.dataset.auto) { App.toast('warning', 'Isi tanggal awal atau akhir rentang.'); } return; }
    load(false);
  });
  $('#pf-reset').addEventListener('click', function () {
    setFilter({ mode: 'year', month: NOW.getMonth() + 1, year: NOW.getFullYear(), from: '', to: '' });
    load(false);
  });

  /* ---------- Ringkasan tagihan: pilihan status ---------- */
  $$('#pinv-switch button').forEach(function (b) {
    b.addEventListener('click', function () {
      state.tab = b.dataset.st;
      $$('#pinv-switch button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
      renderInvoices(state.data);
    });
  });

  /* ---------- Mulai ---------- */
  chart1 = App.Chart.columns($('#pc1'), { series: SERIES1, format: App.rupiah, height: 260, label: 'Pembayaran per bulan', emptyText: 'Belum ada pembayaran pada periode ini.' });
  chart2 = App.Chart.columns($('#pc2'), { series: SERIES2, format: App.rupiah, height: 260, label: 'Tagihan dan pembayaran', emptyText: 'Belum ada tagihan pada periode ini.' });
  App.Chart.legend($('#pc1-legend'), SERIES1);
  App.Chart.legend($('#pc2-legend'), SERIES2);
  setFilter(data.period);
  renderAll(data);

  // Realtime: pembayaran/tagihan/santri/rekening berubah di tempat lain → segarkan angka tanpa memuat ulang halaman.
  App.watch(['payments', 'students', 'accounts', 'master'], function () { return load(true); }, data.rev);
})();
