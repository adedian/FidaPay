/* Detail Tagihan: identitas, sisa/terbayar/status, riwayat pembayaran (termasuk yang dibatalkan), hapus tagihan.
   Diperbarui otomatis lewat polling. Semua teks lewat textContent. */
(function () {
  'use strict';

  var $ = function (s, r) { return (r || document).querySelector(s); };
  function el(tag, cls, text, parent) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text != null) { e.textContent = text; }
    if (parent) { parent.appendChild(e); }
    return e;
  }

  var raw;
  try { raw = JSON.parse($('#inv-detail-data').textContent); } catch (e) { return; }
  var Pay = App.Pay; Pay.setCategories(raw.category_meta);
  var MONTHS = raw.months, canPay = !!raw.can_create, canDelete = !!raw.can_delete;
  var inv = raw.invoice, rev = raw.rev;

  function fmtDateTime(s) { var d = String(s || '').replace('T', ' '); return Pay.fmtDate(d.slice(0, 10)) + ' ' + d.slice(11, 16); }

  function renderHead() {
    $('#d-code').textContent = inv.code;
    $('#d-date').textContent = Pay.fmtDate(inv.date);
    var due = $('#d-dued'); due.textContent = inv.due_date ? Pay.fmtDate(inv.due_date) : '—';
    if (inv.overdue) { due.appendChild(document.createTextNode(' ')); due.appendChild(el('span', 'badge badge-keluar', 'Lewat jatuh tempo')); }
    var st = $('#d-student'); st.textContent = ''; st.appendChild(App.studentLink(inv.student_id, inv.student));
    $('#d-nis').textContent = inv.nis || inv.student_code || '—';
    $('#d-kelas').textContent = inv.jenjang + ' ' + inv.kelas;
    var c = $('#d-cat'); c.textContent = ''; c.appendChild(Pay.catBadge(inv.category));
    $('#d-detail').textContent = inv.detail || '—';
    $('#d-notes').textContent = inv.notes || '—';
    $('#d-created').textContent = 'Dibuat ' + fmtDateTime(inv.created_at) + (inv.created_by ? ' oleh ' + inv.created_by : '') + (inv.updated_by ? ' • diubah oleh ' + inv.updated_by : '');
    var badge = $('#d-status'); badge.textContent = ''; badge.appendChild(Pay.statusBadge(inv.status));
    $('#d-due').textContent = App.rupiah(inv.due); $('#d-paid').textContent = App.rupiah(inv.paid);
    var sisa = $('#d-sisa'); sisa.textContent = App.rupiah(inv.sisa); sisa.className = 'stat-value' + (inv.sisa > 0 ? ' is-keluar' : ' is-masuk');
    $('#d-sisa-note').textContent = inv.sisa > 0 ? 'Belum lunas' : 'Tagihan sudah lunas';
    var pct = inv.due > 0 ? Math.min(100, Math.round(inv.paid / inv.due * 100)) : 0;
    $('#d-bar').style.width = pct + '%'; $('#d-pct').textContent = pct + '% terbayar';
    var pay = $('#act-pay'); if (pay) { pay.hidden = !(canPay && inv.sisa > 0 && inv.student_status !== 'nonaktif'); }
  }

  function renderHistory() {
    var body = $('#hist-body'); body.textContent = '';
    $('#hist-wrap').hidden = !inv.history.length; $('#hist-empty').hidden = inv.history.length > 0;
    inv.history.forEach(function (h) {
      var tr = el('tr', h.voided ? 'is-muted' : '', null, body);
      el('td', 'nowrap tabular', Pay.fmtDate(h.paid_at), tr);
      var c = el('td', 'nowrap', null, tr);
      if (h.receipt_id) { var a = el('a', 'cell-link', h.receipt_code, c); a.href = App.url('pembayaran/' + h.receipt_id); } else { c.textContent = '—'; }
      el('td', null, h.bank || '—', tr);
      el('td', 'num amt', App.rupiah(h.amount), tr);
      var s = el('td', null, null, tr);
      if (h.voided) { var b = el('span', 'badge badge-muted', 'Dibatalkan', s); if (h.void_reason) { b.title = h.void_reason; } }
      else { el('span', 'badge badge-success', 'Berhasil', s); }
    });
  }
  // Navigasi Detail: Geser Kiri/Kanan pada riwayat; Tambah = catat pembayaran baru untuk tagihan ini (hanya bila masih ada sisa).
  var nav = App.DetailNav.attach($('#hist-card'), {
    scroller: $('#hist-wrap'), label: 'Riwayat pembayaran tagihan (dapat digeser)', addLabel: 'Tambah Pembayaran', addAria: 'Tambah pembayaran untuk tagihan ini',
    addHref: App.url('pembayaran/tambah') + '?student_id=' + inv.student_id + '&item=' + inv.id
  });
  function render() {
    renderHead(); renderHistory();
    if (nav) { nav.setAdd(canPay && inv.sisa > 0 && inv.student_status !== 'nonaktif'); nav.refresh(); }
  }

  var del = $('#act-delete');
  if (del) {
    del.addEventListener('click', function () {
      if (inv.paid > 0) { App.toast('warning', 'Tagihan ini sudah dibayar ' + App.rupiah(inv.paid) + '. Batalkan dahulu transaksi pembayarannya di menu Pembayaran.', { duration: 9000 }); return; }
      App.confirm({
        title: 'Hapus tagihan?', message: 'Tagihan dihapus dari daftar dan tidak lagi dapat dibayar. Tindakan ini tercatat di Audit Log.',
        details: [{ label: 'Nomor', value: inv.code }, { label: 'Santri', value: inv.student }, { label: 'Tagihan', value: inv.label }, { label: 'Nominal', value: App.rupiah(inv.due), total: true }],
        confirmText: 'Hapus', tone: 'danger'
      }).then(function (yes) {
        if (!yes) { return; }
        App.api('api/invoices/' + inv.id, { method: 'DELETE' })
          .then(function (res) { App.toast('success', res.message); setTimeout(function () { window.location.href = App.url('tagihan'); }, 700); })
          .catch(function (e) { App.toast('error', e.message, { duration: 9000 }); });
      });
    });
  }

  function reload() {
    return App.api('api/invoices/' + inv.id, { headers: { 'X-Background-Poll': '1' } })
      .then(function (res) { inv = res.data.invoice; render(); })
      .catch(function (e) {
        if (e && e.status === 404) { $('#gone').hidden = false; $('#detail-top').hidden = true; setTimeout(function () { window.location.href = App.url('tagihan'); }, 2200); }
        else { throw e; }
      });
  }

  render();
  var q = new URLSearchParams(location.search).get('saved');
  if (q) { App.toast('success', q === 'created' ? 'Tagihan berhasil dibuat' : 'Tagihan berhasil diperbarui'); history.replaceState(null, '', location.pathname); }
  App.watch(['payments', 'students'], reload, rev);
})();
