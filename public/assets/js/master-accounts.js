/* Master Data: tab Rekening (Super Admin) — rekening sumber pembayaran. Hanya data acuan: tanpa saldo, tanpa mutasi.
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
      var bn = el('td', null, null, tr);
      if (a.bank_name || a.account_number) {
        if (a.bank_name) { el('div', 'cell-main', a.bank_name, bn); }
        if (a.account_number) { el('div', 'cell-sub tabular', a.account_number, bn); }
      } else { el('span', 'muted', 'Belum diisi', bn); }
      var ho = el('td', null, null, tr);
      if (a.account_holder) { ho.textContent = a.account_holder; } else { el('span', 'muted', '—', ho); }
      el('td', 'num tabular', String(a.used), tr);
      el('span', 'badge ' + (a.is_active ? 'badge-success' : 'badge-muted'), a.is_active ? 'Aktif' : 'Nonaktif', el('td', null, null, tr));
      var ac = el('td', 'col-actions', null, tr);
      U.actionBtn(ac, 'pencil', 'Ubah rekening ' + a.name, 'Ubah', function () { open(a); });
      if (a.used_ever === 0) { U.actionBtn(ac, 'trash', 'Hapus rekening ' + a.name, 'Hapus', function () { remove(a); }, 'btn-danger-ghost'); }
    });
    if (!items.length) {
      var r = el('tr', null, null, tbody), td = el('td', 'muted', 'Belum ada rekening. Tambahkan rekening agar dapat dipilih sebagai Rekening Sumber di menu Pembayaran.', r); td.colSpan = 6;
    }
  }

  var dlg = $('#ac-dialog'), form = $('#ac-form'), errBox = $('#acd-error'), editing = null;
  function open(a) {
    editing = a || null; U.clearErrors(form, errBox); form.reset();
    $('#acd-title').textContent = a ? 'Ubah Rekening' : 'Tambah Rekening';
    $('.modal-icon', dlg).replaceChildren(App.icon(a ? 'pencil' : 'plus'));
    $('#acd-name').value = a ? a.name : '';
    $('#acd-bank').value = a && a.bank_name ? a.bank_name : '';
    $('#acd-number').value = a && a.account_number ? a.account_number : '';
    $('#acd-holder').value = a && a.account_holder ? a.account_holder : '';
    $('#acd-status').value = !a || a.is_active ? '1' : '0';
    dlg.showModal(); $('#acd-name').focus();
  }
  $('#ac-add').addEventListener('click', function () { open(null); });
  $('#acd-cancel').addEventListener('click', function () { dlg.close(); });

  form.addEventListener('submit', function (e) {
    e.preventDefault(); U.clearErrors(form, errBox);
    var btn = $('#acd-save');
    var body = { name: $('#acd-name').value, bank_name: $('#acd-bank').value, account_number: $('#acd-number').value, account_holder: $('#acd-holder').value, is_active: $('#acd-status').value === '1' };
    App.setLoading(btn, true, 'Menyimpan...');
    App.api(editing ? 'api/master/accounts/' + editing.id : 'api/master/accounts', { method: editing ? 'PUT' : 'POST', data: body })
      .then(function (res) { dlg.close(); App.toast('success', res.message); take(res.data); })
      .catch(function (err) { U.showErrors(form, errBox, 'acd-err-', err.status === 422 ? err.errors : {}, err.message); })
      .then(function () { App.setLoading(btn, false); });
  });

  function remove(a) {
    App.confirm({ title: 'Hapus rekening?', message: 'Rekening ini belum pernah dipakai pada pembayaran. Penghapusan tidak dapat dibatalkan.', details: [{ label: 'Rekening', value: a.name }], confirmText: 'Hapus', tone: 'danger' })
      .then(function (yes) {
        if (!yes) { return; }
        App.api('api/master/accounts/' + a.id, { method: 'DELETE' })
          .then(function (res) { App.toast('success', res.message); take(res.data); })
          .catch(function (err) { App.toast('error', err.message, { duration: 9000 }); });
      });
  }

  if (!snap.ready) { $('#ac-notready').hidden = false; $('#ac-add').disabled = true; }
  render();
})();
