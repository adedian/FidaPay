/* Atur saldo Kas / Rekening: App.AccountAdjust.open(account, onDone).
   Saldo = pembayaran diterima + penyesuaian. Setiap pengaturan disimpan sebagai penyesuaian bertanda (riwayat tidak dihapus). Teks lewat textContent. */
(function () {
  'use strict';

  var dlg = document.getElementById('aj-dialog');
  if (!dlg) { return; }
  var $ = function (s, r) { return (r || document).querySelector(s); };
  function el(tag, cls, text, parent) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text != null) { e.textContent = text; }
    if (parent) { parent.appendChild(e); }
    return e;
  }
  var MON = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  function fmtDate(iso) { var p = String(iso).split('-'); return p.length === 3 ? parseInt(p[2], 10) + ' ' + MON[parseInt(p[1], 10) - 1] + ' ' + p[0] : iso; }
  var form = $('#aj-form'), errBox = $('#aj-error'), account = null, saldo = 0, done = null;

  function clearErrors() {
    errBox.hidden = true;
    form.querySelectorAll('.field.has-error').forEach(function (f) { f.classList.remove('has-error'); });
    form.querySelectorAll('.field-error').forEach(function (e) { e.textContent = ''; });
  }
  function showErrors(errors, message) {
    var shown = false;
    Object.keys(errors || {}).forEach(function (k) {
      var e = document.getElementById('aj-err-' + k), f = form.querySelector('[data-field="' + k + '"]');
      if (e && f) { e.textContent = errors[k]; f.classList.add('has-error'); shown = true; }
    });
    if (!shown) { $('div', errBox).textContent = message || 'Gagal menyimpan.'; errBox.hidden = false; }
  }

  function preview() {
    var mode = $('#aj-mode').value, v = App.parseMoney($('#aj-amount').value), after;
    $('#aj-amount-label').firstChild.textContent = mode === 'atur' ? 'Saldo baru ' : 'Nominal ';
    if ($('#aj-amount').value === '') { $('#aj-preview').textContent = ''; return; }
    after = mode === 'atur' ? v : mode === 'tambah' ? saldo + v : saldo - v;
    var d = after - saldo;
    $('#aj-preview').textContent = 'Saldo menjadi ' + App.rupiah(after) + (d === 0 ? ' (tidak berubah)' : ' (' + (d > 0 ? '+' : '−') + App.rupiah(Math.abs(d)) + ')');
    $('#aj-preview').className = 'hint' + (after < 0 ? ' is-keluar' : '');
  }

  function renderHistory(items) {
    var list = $('#aj-hist-list'); list.textContent = '';
    $('#aj-hist').hidden = !items.length;
    items.forEach(function (h) {
      var li = el('li', null, null, list), top = el('div', 'aj-hist-top', null, li);
      el('span', 'aj-hist-amt ' + (h.amount > 0 ? 'is-masuk' : 'is-keluar'), (h.amount > 0 ? '+' : '−') + App.rupiah(Math.abs(h.amount)), top);
      el('span', 'muted', fmtDate(h.date), top);
      el('small', 'muted', [({ atur: 'Atur saldo', tambah: 'Tambah', kurang: 'Kurangi' })[h.kind] || '', h.note, h.by ? 'oleh ' + h.by : ''].filter(Boolean).join(' • '), li);
    });
  }

  function paint(o) {
    account = o.account; saldo = o.account.saldo;
    $('#aj-title').textContent = 'Atur Saldo ' + (account.type === 'kas' ? 'Kas' : 'Rekening');
    $('#aj-name').textContent = account.name + ' — saldo saat ini';
    $('#aj-saldo').textContent = App.rupiah(saldo);
    renderHistory(o.items || []);
    preview();
  }

  function open(acc, onDone) {
    done = onDone || null; clearErrors(); form.reset();
    var t = new Date(); $('#aj-date').value = t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0');
    $('#aj-date').max = $('#aj-date').value;
    paint({ account: acc, items: [] });
    dlg.showModal(); $('#aj-amount').focus();
    App.api('api/master/accounts/' + acc.id + '/adjustments').then(function (res) { paint(res.data); }).catch(function (e) { App.toast('error', e.message); });
  }

  $('#aj-mode').addEventListener('change', preview);
  $('#aj-amount').addEventListener('input', preview);
  $('#aj-cancel').addEventListener('click', function () { dlg.close(); });

  form.addEventListener('submit', function (e) {
    e.preventDefault(); clearErrors();
    var btn = $('#aj-save');
    var body = { mode: $('#aj-mode').value, amount: App.parseMoney($('#aj-amount').value), date: $('#aj-date').value, note: $('#aj-note').value };
    if ($('#aj-amount').value === '') { showErrors({ amount: 'Nominal wajib diisi.' }); return; }
    App.setLoading(btn, true, 'Menyimpan...');
    App.api('api/master/accounts/' + account.id + '/adjust', { method: 'POST', data: body })
      .then(function (res) {
        App.toast('success', 'Saldo ' + account.name + ' sekarang ' + App.rupiah(res.data.overview.account.saldo) + '.');
        dlg.close(); if (done) { done(res.data); }
      })
      .catch(function (err) { showErrors(err.status === 422 ? err.errors : {}, err.message); })
      .then(function () { App.setLoading(btn, false); });
  });

  App.AccountAdjust = { open: open };
})();
