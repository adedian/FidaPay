/* Master Data: tab Kas & Rekening (Super Admin) — sumber dana pembayaran, saldo awal, dan Atur Saldo.
   Memakai pembantu dari master.js (App.MasterUi). Teks selalu lewat textContent. */
(function () {
  'use strict';

  var U = window.App && App.MasterUi;
  if (!U) { return; }
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var el = U.el;

  var snap = U.raw.accounts || { ready: false, items: [] };
  var items = snap.items || [];

  function take(s) { snap = s; items = s.items || []; render(); }

  var tbody = $('#ac-tbody');
  function render() {
    tbody.textContent = '';
    items.forEach(function (a) {
      var tr = el('tr', a.is_active ? '' : 'is-muted', null, tbody);
      el('div', 'cell-main', a.name, el('td', null, null, tr));
      el('span', 'badge ' + (a.type === 'kas' ? 'badge-gold' : 'badge-info'), a.type === 'kas' ? 'Kas' : 'Bank', el('td', null, null, tr));
      var bn = el('td', null, null, tr);
      if (a.type === 'kas') { el('span', 'muted', 'Uang tunai', bn); }
      else if (a.bank_name || a.account_number) {
        if (a.bank_name) { el('div', 'cell-main', a.bank_name, bn); }
        if (a.account_number) { el('div', 'cell-sub tabular', a.account_number, bn); }
      } else { el('span', 'muted', 'Belum diisi', bn); }
      var ho = el('td', null, null, tr);
      if (a.account_holder) { ho.textContent = a.account_holder; } else { el('span', 'muted', '—', ho); }
      var op = el('td', 'num tabular', null, tr);
      if (a.opening) { op.textContent = App.rupiah(a.opening); if (a.opening_date) { el('div', 'cell-sub', 'per ' + a.opening_date.split('-').reverse().join('/'), op); } } else { el('span', 'muted', '—', op); }
      el('td', 'num amt', App.rupiah(a.saldo || 0), tr);
      el('span', 'badge ' + (a.is_active ? 'badge-success' : 'badge-muted'), a.is_active ? 'Aktif' : 'Nonaktif', el('td', null, null, tr));
      var ac = el('td', 'col-actions', null, tr);
      if (App.AccountAdjust) { U.actionBtn(ac, 'wallet', 'Atur saldo ' + a.name, 'Atur Saldo', function () { App.AccountAdjust.open(a, function (d) { take(d.snapshot); }); }); }
      U.actionBtn(ac, 'pencil', 'Ubah rekening ' + a.name, 'Ubah', function () { open(a); });
      U.actionBtn(ac, 'trash', 'Hapus rekening ' + a.name, 'Hapus', function () { remove(a); }, 'btn-danger-ghost');
    });
    if (!items.length) {
      var r = el('tr', null, null, tbody), td = el('td', 'muted', 'Belum ada kas/rekening. Tambahkan agar dapat dipilih sebagai sumber dana di menu Pembayaran.', r); td.colSpan = 8;
    }
  }

  var dlg = $('#ac-dialog'), form = $('#ac-form'), errBox = $('#acd-error'), editing = null;
  function open(a) {
    editing = a || null; U.clearErrors(form, errBox); form.reset();
    $('#acd-title').textContent = a ? 'Ubah Kas / Rekening' : 'Tambah Kas / Rekening';
    $('.modal-icon', dlg).replaceChildren(App.icon(a ? 'pencil' : 'plus'));
    $('#acd-type').value = a && a.type === 'kas' ? 'kas' : 'bank'; syncType();
    $('#acd-name').value = a ? a.name : '';
    $('#acd-bank').value = a && a.bank_name ? a.bank_name : '';
    $('#acd-number').value = a && a.account_number ? a.account_number : '';
    $('#acd-holder').value = a && a.account_holder ? a.account_holder : '';
    $('#acd-opening').value = a && a.opening ? App.formatMoney(a.opening) : '';
    $('#acd-opening-date').value = a && a.opening_date ? a.opening_date : '';
    $('#acd-status').value = !a || a.is_active ? '1' : '0';
    dlg.showModal(); $('#acd-name').focus();
  }
  // Tipe Kas: kolom bank & no. rekening tidak relevan, jadi disembunyikan
  function syncType() {
    var kas = $('#acd-type').value === 'kas';
    form.querySelectorAll('[data-bank-only]').forEach(function (f) { f.hidden = kas; });
    $('#acd-name').placeholder = kas ? 'Mis. Kas Tata Usaha' : 'Mis. BSI Operasional';
  }
  $('#acd-type').addEventListener('change', syncType);
  $('#ac-add').addEventListener('click', function () { open(null); });
  $('#acd-cancel').addEventListener('click', function () { dlg.close(); });

  form.addEventListener('submit', function (e) {
    e.preventDefault(); U.clearErrors(form, errBox);
    var btn = $('#acd-save');
    var body = { type: $('#acd-type').value, name: $('#acd-name').value, bank_name: $('#acd-bank').value, account_number: $('#acd-number').value, account_holder: $('#acd-holder').value, is_active: $('#acd-status').value === '1',
      opening_balance: App.parseMoney($('#acd-opening').value), opening_date: $('#acd-opening-date').value };
    App.setLoading(btn, true, 'Menyimpan...');
    App.api(editing ? 'api/master/accounts/' + editing.id : 'api/master/accounts', { method: editing ? 'PUT' : 'POST', data: body })
      .then(function (res) { dlg.close(); App.toast('success', res.message); take(res.data); })
      .catch(function (err) { U.showErrors(form, errBox, 'acd-err-', err.status === 422 ? err.errors : {}, err.message); })
      .then(function () { App.setLoading(btn, false); });
  });

  function deactivate(a) {
    var body = { type: a.type, name: a.name, bank_name: a.bank_name || '', account_number: a.account_number || '', account_holder: a.account_holder || '', is_active: false, opening_balance: a.opening || 0, opening_date: a.opening_date || '' };
    return App.api('api/master/accounts/' + a.id, { method: 'PUT', data: body })
      .then(function (res) { App.toast('success', (a.type === 'kas' ? 'Kas' : 'Rekening') + ' dinonaktifkan. Riwayat pembayaran tetap tersimpan.'); take(res.data); })
      .catch(function (err) { App.toast('error', err.message); });
  }
  function remove(a) {
    U.removeFlow({
      title: a.type === 'kas' ? 'Hapus kas?' : 'Hapus rekening?', message: 'Sumber dana ini belum pernah dipakai pada pembayaran. Penghapusan tidak dapat dibatalkan.',
      details: [{ label: a.type === 'kas' ? 'Kas' : 'Rekening', value: a.name }, { label: 'Bank', value: [a.bank_name, a.account_number].filter(Boolean).join(' · ') || '–' }, { label: 'Pembayaran tercatat', value: String(a.used_ever) }],
      blocked: a.used_ever > 0 ? 'Sumber dana ini sudah tercatat pada ' + a.used_ever + ' pembayaran, jadi tidak dapat dihapus agar riwayat tetap utuh.' : null,
      deactivate: a.is_active ? function () { return deactivate(a); } : null,
      request: function () { return App.api('api/master/accounts/' + a.id, { method: 'DELETE' }); },
      done: function (res) { take(res.data); }
    });
  }

  if (!snap.ready) { $('#ac-notready').hidden = false; $('#ac-add').disabled = true; }
  render();
})();
