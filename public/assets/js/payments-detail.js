/* Detail Pembayaran (transaksi): identitas, rincian tagihan + sisa setelah bayar, pembatalan (pembalikan) dengan alasan.
   Pembatalan tidak menghapus catatan; sisa tagihan dikembalikan oleh server. Semua teks lewat textContent. */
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
  try { raw = JSON.parse($('#pay-detail-data').textContent); } catch (e) { return; }
  var Pay = App.Pay; Pay.setCategories(raw.category_meta);
  var rc = raw.receipt, rev = raw.rev;

  function fmtDateTime(s) { var d = String(s || '').replace('T', ' '); return Pay.fmtDate(d.slice(0, 10)) + ' ' + d.slice(11, 16); }

  // Navigasi Detail: Geser Kiri/Kanan pada rincian; Tambah = catat pembayaran baru untuk santri yang sama.
  var nav = App.DetailNav.attach($('#det-card'), {
    scroller: $('#det-scroll'), label: 'Rincian tagihan yang dibayar (dapat digeser)', addLabel: 'Pembayaran Baru', addAria: 'Catat pembayaran baru untuk santri ini',
    addHref: App.url('pembayaran/tambah') + '?student_id=' + rc.student.id
  });
  function render() {
    var voided = rc.status === 'batal';
    if (nav) { nav.setAdd(!!raw.can_create && rc.student.status !== 'nonaktif'); }
    $('#d-code').textContent = rc.code;
    $('#d-date').textContent = Pay.fmtDate(rc.date);
    var st = $('#d-student'); st.textContent = ''; st.appendChild(App.studentLink(rc.student.id, rc.student.name));
    $('#d-nis').textContent = rc.student.nis || rc.student.code || '—';
    $('#d-kelas').textContent = rc.jenjang + ' ' + rc.kelas;
    var bk = $('#d-bank');
    if (rc.bank) { bk.textContent = (rc.bank.type === 'kas' ? 'Kas — ' : 'Rekening — ') + rc.bank.name + [rc.bank.bank, rc.bank.number].filter(Boolean).map(function (x) { return ' • ' + x; }).join('') + (rc.bank.holder ? ' • a.n. ' + rc.bank.holder : ''); } else { bk.textContent = '—'; }
    $('#d-notes').textContent = rc.notes || '—';
    $('#d-created').textContent = 'Dicatat ' + fmtDateTime(rc.created_at) + (rc.created_by ? ' oleh ' + rc.created_by : '');
    var b = $('#d-status'); b.textContent = '';
    el('span', 'badge ' + (voided ? 'badge-muted' : 'badge-success'), voided ? 'Dibatalkan' : 'Berhasil', b);
    var tot = $('#d-total'); tot.textContent = App.rupiah(rc.total); tot.className = 'stat-value ' + (voided ? 'is-strike' : 'is-masuk');
    $('#d-total-note').textContent = rc.details.length + ' tagihan dibayar';

    var banner = $('#void-banner'); banner.hidden = !voided;
    if (voided) { $('#void-text').textContent = 'Pembayaran ini dibatalkan pada ' + fmtDateTime(rc.voided_at) + (rc.voided_by ? ' oleh ' + rc.voided_by : '') + '. Alasan: ' + (rc.void_reason || '—') + '. Sisa tagihan sudah dikembalikan.'; }
    var vb = $('#act-void'); if (vb) { vb.hidden = voided; }

    var body = $('#det-body'); body.textContent = '';
    rc.details.forEach(function (d) {
      var tr = el('tr', voided ? 'is-muted' : '', null, body);
      var n = el('td', 'nowrap', null, tr);
      if (d.item_deleted) { n.textContent = d.invoice_code + ' (dihapus)'; } else { var a = el('a', 'cell-link', d.invoice_code, n); a.href = App.url('tagihan/' + d.item_id); }
      el('td', null, null, tr).appendChild(Pay.catBadge(d.category));
      el('td', 'cell-desc', d.detail || '—', tr);
      el('td', 'num amt', App.rupiah(d.due), tr);
      el('td', 'num', null, tr).appendChild(el('span', 'amt' + (voided ? ' is-strike' : ''), App.rupiah(d.amount)));
      var sa = el('td', 'num', null, tr);
      if (voided) { sa.textContent = '—'; } else { el('span', 'amt' + (d.sisa_after > 0 ? ' is-keluar' : ' is-masuk'), App.rupiah(d.sisa_after), sa); }
      var s = el('td', null, null, tr);
      if (voided) { el('span', 'badge badge-muted', 'Dibatalkan', s); } else { s.appendChild(Pay.statusBadge(Pay.status(d.due, d.due - d.sisa_after))); }
    });
    if (nav) { nav.refresh(); }
  }

  /* ---------- Pembatalan ---------- */
  var dlg = $('#void-dialog'), form = $('#void-form'), busy = false;
  var vb = $('#act-void');
  if (vb) {
    vb.addEventListener('click', function () {
      $('#void-error').hidden = true; $('#err-reason').textContent = ''; $('#void-reason').value = ''; $('#void-reason').removeAttribute('aria-invalid');
      dlg.showModal(); $('#void-reason').focus();
    });
  }
  $('#void-cancel').addEventListener('click', function () { dlg.close(); });
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (busy) { return; }
    var reason = $('#void-reason').value.trim().replace(/\s+/g, ' '), err = $('#err-reason');
    if (reason.length < 3) { err.textContent = 'Alasan pembatalan wajib diisi (minimal 3 karakter).'; $('#void-reason').setAttribute('aria-invalid', 'true'); $('#void-reason').focus(); return; }
    busy = true; var btn = $('#void-save'); App.setLoading(btn, true, 'Membatalkan...');
    App.api('api/payments/' + rc.id + '/void', { method: 'POST', data: { reason: reason } }).then(function (res) {
      rc = res.data.receipt; dlg.close(); App.toast('success', res.message); render();
    }).catch(function (e) {
      var box = $('#void-error'); $('div', box).textContent = (e.errors && e.errors.reason) || e.message; box.hidden = false;
      if (e.status === 422) { reload(); }
    }).then(function () { busy = false; App.setLoading(btn, false); });
  });

  /* ---------- Hapus transaksi ---------- */
  var db = $('#act-delete');
  if (db) {
    db.addEventListener('click', function () {
      App.confirm({
        title: 'Hapus transaksi pembayaran?',
        message: 'Transaksi dihapus dari daftar. Nominalnya dikembalikan ke sisa tagihan terkait dan status tagihan dihitung ulang. Tindakan ini tercatat di Audit Log.',
        details: [
          { label: 'No. Transaksi', value: rc.code }, { label: 'Nama Santri', value: rc.student.name }, { label: 'Tanggal', value: Pay.fmtDate(rc.date) },
          { label: 'Total Nominal', value: App.rupiah(rc.total), total: true }
        ],
        confirmText: 'Hapus Transaksi', tone: 'danger'
      }).then(function (yes) {
        if (!yes) { return; }
        App.setLoading(db, true, 'Menghapus...');
        return App.api('api/payments/' + rc.id, { method: 'DELETE' })
          .then(function () { location.href = App.url('pembayaran') + '?deleted=' + encodeURIComponent(rc.code); })
          .catch(function (e) { App.setLoading(db, false); App.toast('error', e.message, { duration: 9000 }); if (e.status === 404) { location.href = App.url('pembayaran'); } });
      });
    });
  }

  function reload() {
    return App.api('api/payments/' + rc.id, { headers: { 'X-Background-Poll': '1' } })
      .then(function (res) { rc = res.data.receipt; render(); }).catch(function () { /* polling berikutnya akan mencoba lagi */ });
  }

  render();
  var q = new URLSearchParams(location.search).get('saved');
  if (q) { App.toast('success', 'Pembayaran berhasil disimpan'); history.replaceState(null, '', location.pathname); }
  App.watch(['payments'], reload, rev);
})();
