/* Detail Pembayaran: identitas, komponen (tagihan/dibayar/sisa/status), riwayat pembayaran,
   catat pembayaran/cicilan (modal), hapus catatan, hapus transaksi. Diperbarui otomatis lewat polling. */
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
  try { raw = JSON.parse($('#pay-detail-data').textContent); } catch (e) { return; }
  var Pay = App.Pay; Pay.setCategories(raw.category_meta);
  var MONTHS = raw.months, canCreate = !!raw.can_create, canDelete = !!raw.can_delete;
  var pay = raw.payment, rev = raw.rev;
  var dlg = $('#inst-dialog'), form = $('#inst-form'), activeItem = null, submitting = false;

  function fmtDateTime(s) { var d = String(s || '').replace('T', ' '); return Pay.fmtDate(d.slice(0, 10)) + ' ' + d.slice(11, 16); }

  /* ---------- Render ---------- */
  function renderHead() {
    var t = pay.totals, s = pay.student;
    $('#d-code').textContent = pay.code;
    $('#d-date').textContent = Pay.fmtDate(pay.date);
    var st = $('#d-student'); st.textContent = ''; st.appendChild(App.studentLink(s.id, s.name));
    $('#d-nis').textContent = s.nis || s.code || '—';
    $('#d-kelas').textContent = pay.jenjang + ' ' + pay.kelas;
    var cats = $('#d-cats'); cats.textContent = '';
    var seen = {}; pay.items.forEach(function (i) { if (!seen[i.category]) { seen[i.category] = 1; cats.appendChild(Pay.catBadge(i.category)); cats.appendChild(document.createTextNode(' ')); } });
    $('#d-notes').textContent = pay.notes || '—';
    $('#d-created').textContent = 'Dicatat ' + fmtDateTime(pay.created_at) + (pay.created_by ? ' oleh ' + pay.created_by : '') +
      (pay.updated_by ? ' • diubah oleh ' + pay.updated_by : '');
    var badge = $('#d-status'); badge.textContent = ''; badge.appendChild(Pay.statusBadge(t.status));
    $('#d-due').textContent = App.rupiah(t.due); $('#d-paid').textContent = App.rupiah(t.paid);
    $('#d-sisa').textContent = App.rupiah(t.sisa);
    var pct = t.due > 0 ? Math.min(100, Math.round(t.paid / t.due * 100)) : 0; $('#d-bar').style.width = pct + '%'; $('#d-pct').textContent = pct + '% terbayar';
    $('#d-sisa-note').textContent = t.status === 'lunas' ? 'Seluruh tagihan transaksi ini sudah lunas.' : pay.items.filter(function (i) { return i.sisa > 0; }).length + ' komponen belum lunas';
    var del = $('#act-delete'); if (del) { del.dataset.bound = '1'; }
  }

  function renderItems() {
    var body = $('#items-body'); body.textContent = '';
    pay.items.forEach(function (it) {
      var tr = el('tr', 'row-cat row-' + Pay.typeOf(it.category), null, body);
      var c = el('td', null, null, tr); c.appendChild(Pay.catBadge(it.category));
      var d = el('td', 'cell-desc', it.detail, tr); if (it.notes) { el('div', 'cell-sub', it.notes, d); }
      el('td', 'num amt', App.rupiah(it.due), tr);
      el('td', 'num amt', App.rupiah(it.paid), tr);
      el('td', 'num', null, tr).appendChild(el('span', 'amt' + (it.sisa > 0 ? ' is-keluar' : ''), App.rupiah(it.sisa)));
      el('td', null, null, tr).appendChild(Pay.statusBadge(it.status));
      var ac = el('td', 'col-actions', null, tr);
      if (canCreate && it.sisa > 0) {
        var b = el('button', 'btn btn-primary btn-sm', null, ac); b.type = 'button';
        b.appendChild(App.icon('plus')); b.appendChild(document.createTextNode('Catat Pembayaran'));
        b.setAttribute('aria-label', 'Catat pembayaran ' + it.label);
        b.addEventListener('click', function () { openDialog(it); });
      }
    });
    $('#t-due').textContent = App.rupiah(pay.totals.due); $('#t-paid').textContent = App.rupiah(pay.totals.paid); $('#t-sisa').textContent = App.rupiah(pay.totals.sisa);
  }

  function renderHistory() {
    var body = $('#hist-body'); body.textContent = '';
    var rows = pay.installments.slice().sort(function (a, b) { return a.paid_at === b.paid_at ? a.id - b.id : (a.paid_at < b.paid_at ? -1 : 1); });
    $('#hist-wrap').hidden = rows.length === 0; $('#hist-empty').hidden = rows.length > 0;
    rows.forEach(function (n) {
      var tr = el('tr', null, null, body);
      el('td', 'nowrap tabular', Pay.fmtDate(n.paid_at), tr);
      el('td', 'cell-desc', n.item_label, tr);
      el('td', 'num', null, tr).appendChild(el('span', 'amt is-masuk', '+' + App.rupiah(n.amount)));
      el('td', 'cell-desc', n.note || '—', tr);
      var who = el('td', null, null, tr); el('div', null, n.created_by || '—', who); el('div', 'cell-sub nowrap', fmtDateTime(n.created_at), who);
      var ac = el('td', 'col-actions', null, tr);
      if (canDelete) {
        var db = el('button', 'btn btn-ghost btn-icon btn-sm', null, ac); db.type = 'button'; db.title = 'Hapus catatan pembayaran'; db.dataset.short = 'Hapus';
        db.setAttribute('aria-label', 'Hapus catatan pembayaran ' + App.rupiah(n.amount)); db.appendChild(App.icon('trash'));
        db.addEventListener('click', function () { removeInstallment(n); });
      }
    });
  }

  function render() {
    renderHead(); renderItems(); renderHistory();
    $$('table.table-stack').forEach(function (t) { t.dispatchEvent(new Event('table:restack')); });
  }

  /* ---------- Dialog catat pembayaran ---------- */
  function clearErrors() {
    $$('.field.has-error', form).forEach(function (f) { f.classList.remove('has-error'); });
    $$('.field-error', form).forEach(function (s) { s.textContent = ''; });
    $$('[aria-invalid]', form).forEach(function (i) { i.removeAttribute('aria-invalid'); });
    $('#inst-error').hidden = true;
  }
  function showErrors(errors, message) {
    var first = null;
    Object.keys(errors || {}).forEach(function (k) {
      var field = $('[data-field="' + k + '"]', form), msg = $('#err-' + k, form); if (!field || !msg) { return; }
      field.classList.add('has-error'); msg.textContent = ''; msg.appendChild(App.icon('circle-alert')); msg.appendChild(document.createTextNode(errors[k]));
      var input = $('input', field); if (input) { input.setAttribute('aria-invalid', 'true'); if (!first) { first = input; } }
    });
    if (first) { first.focus(); } else if (message) { var box = $('#inst-error'); $('div', box).textContent = message; box.hidden = false; }
  }
  function amountVal() { return App.parseMoney($('#inst-amount').value); }
  function updateAfter() {
    if (!activeItem) { return; }
    var n = amountVal(), wrap = $('#inst-after'), left = activeItem.sisa - n;
    wrap.hidden = n <= 0; wrap.classList.toggle('is-negative', left < 0);
    $('#inst-after-v').textContent = left < 0 ? 'Melebihi sisa tagihan' : (left === 0 ? 'Lunas' : App.rupiah(left));
  }
  function openDialog(it) {
    activeItem = it; clearErrors();
    $('#inst-sub').textContent = it.label + ' • ' + pay.code;
    $('#inst-sisa').textContent = App.rupiah(it.sisa);
    $('#inst-date').value = raw.today; $('#inst-amount').value = ''; $('#inst-note').value = '';
    updateAfter(); dlg.showModal(); $('#inst-amount').focus();
  }

  function submit(e) {
    e.preventDefault(); if (submitting || !activeItem) { return; }
    clearErrors();
    var n = amountVal(), errs = {};
    if (!$('#inst-date').value) { errs.paid_at = 'Tanggal pembayaran wajib diisi.'; } else if ($('#inst-date').value > raw.today) { errs.paid_at = 'Tanggal pembayaran tidak boleh melewati hari ini.'; }
    if (n < 1) { errs.amount = 'Nominal pembayaran harus lebih dari 0.'; } else if (n > activeItem.sisa) { errs.amount = 'Nominal melebihi sisa tagihan (' + App.rupiah(activeItem.sisa) + ').'; }
    if (Object.keys(errs).length) { showErrors(errs); return; }
    var btn = $('#inst-save'); submitting = true; App.setLoading(btn, true, 'Menyimpan...');
    App.api('api/payments/items/' + activeItem.id + '/installments', { method: 'POST', data: { paid_at: $('#inst-date').value, amount: n, note: $('#inst-note').value.trim() } })
      .then(function (res) { pay = res.data.payment; dlg.close(); App.toast('success', res.message); render(); })
      .catch(function (err) {
        if (err.status === 404) { dlg.close(); App.toast('error', err.message); return reload(); }
        showErrors(err.status === 422 ? err.errors : {}, err.message);
        if (err.status === 422) { reload(); } // sisa mungkin berubah oleh pengguna lain: segarkan tampilan di belakang dialog
      })
      .then(function () { App.setLoading(btn, false); submitting = false; });
  }

  /* ---------- Hapus ---------- */
  function removeInstallment(n) {
    App.confirm({
      title: 'Hapus catatan pembayaran?',
      message: 'Sisa tagihan dan status komponen akan dihitung ulang. Penghapusan tercatat di Audit Log.',
      details: [{ label: 'Komponen', value: n.item_label }, { label: 'Tanggal', value: Pay.fmtDate(n.paid_at) }, { label: 'Nominal', value: App.rupiah(n.amount), total: true }],
      confirmText: 'Hapus', tone: 'danger'
    }).then(function (yes) {
      if (!yes) { return; }
      return App.api('api/payments/installments/' + n.id, { method: 'DELETE' })
        .then(function (res) { pay = res.data.payment; App.toast('success', res.message); render(); })
        .catch(function (e) { App.toast('error', e.message, { duration: 9000 }); reload(); });
    });
  }

  function removePayment() {
    App.confirm({
      title: 'Hapus transaksi pembayaran?',
      message: 'Transaksi dan seluruh komponennya akan dihapus dari daftar dan perhitungan tagihan. Tindakan ini tercatat di Audit Log.',
      details: [
        { label: 'Nomor', value: pay.code }, { label: 'Santri', value: pay.student.name },
        { label: 'Total tagihan', value: App.rupiah(pay.totals.due) }, { label: 'Sudah dibayar', value: App.rupiah(pay.totals.paid), total: true }
      ],
      confirmText: 'Hapus', tone: 'danger'
    }).then(function (yes) {
      if (!yes) { return; }
      return App.api('api/payments/' + pay.id, { method: 'DELETE' })
        .then(function (res) { App.toast('success', res.message); setTimeout(function () { window.location.href = App.url('pembayaran'); }, 700); })
        .catch(function (e) { App.toast('error', e.message, { duration: 9000 }); });
    });
  }

  /* ---------- Muat ulang ---------- */
  function reload(background) {
    return App.api('api/payments/' + pay.id, { headers: background ? { 'X-Background-Poll': '1' } : {} })
      .then(function (res) { pay = res.data.payment; render(); })
      .catch(function (e) {
        if (e && e.status === 404) { $('#gone').hidden = false; setTimeout(function () { window.location.href = App.url('pembayaran'); }, 2200); return; }
        if (!background) { App.toast('error', e.message); }
      });
  }

  /* ---------- Pasang ---------- */
  render();
  var saved = new URLSearchParams(location.search).get('saved');
  if (saved) {
    App.toast('success', saved === 'updated' ? 'Pembayaran berhasil diperbarui' : 'Pembayaran berhasil disimpan');
    history.replaceState(null, '', location.pathname);
  }
  if (dlg) {
    form.addEventListener('submit', submit);
    $('#inst-cancel').addEventListener('click', function () { dlg.close(); });
    $('#inst-amount').addEventListener('input', function () { var f = $('[data-field="amount"]', form); f.classList.remove('has-error'); updateAfter(); });
    $('#inst-full').addEventListener('click', function () { if (activeItem) { $('#inst-amount').value = App.formatMoney(activeItem.sisa); updateAfter(); $('#inst-amount').focus(); } });
  }
  var del = $('#act-delete'); if (del) { del.addEventListener('click', removePayment); }
  App.watch(['payments'], function () { return reload(true); }, rev);
})();
