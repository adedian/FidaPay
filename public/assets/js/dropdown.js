/* Dropdown FidaPay: semua <select> dan kolom bersaran (<input list="...">) tampil sebagai daftar kartu yang rapi
 * (gaya sistem Cashflow), tanpa pustaka luar.
 *  - <select>: select asli tetap ada (tersembunyi) sehingga nilai, event 'change', validasi, dan form tetap bekerja.
 *    Bila pilihannya banyak (> 7), kolom bisa diketik untuk mencari. Kecualikan dengan atribut data-no-dropdown.
 *  - <input list="id">: tetap teks bebas; daftar saran tampil sebagai kartu yang sama dan menyaring saat mengetik.
 *  - Daftar memakai posisi 'fixed' (tidak terpotong dialog/tabel) dan naik ke atas bila ruang bawah sempit.
 *  - Select/datalist yang dibuat belakangan (JavaScript) otomatis ikut; nilai yang diisi lewat kode ikut tersinkron.
 */
(function () {
  'use strict';
  var uid = 0;
  var SEARCH_MIN = 8; // jumlah pilihan mulai dari mana kolom bisa diketik untuk mencari
  var valueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
  var indexDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
  var selectedDesc = Object.getOwnPropertyDescriptor(HTMLOptionElement.prototype, 'selected');

  /* Daftar yang sedang terbuka + semua popup yang pernah dibuat. Pendengar global dipasang SEKALI saja (bukan satu per dropdown),
     sehingga halaman yang menggambar ulang banyak dropdown (grid tarif, pager, konten AJAX) tidak menumpuk pendengar. */
  var openPops = [];
  var allPops = [];
  function repositionAll() { openPops.forEach(function (p) { p.reposition(); }); }
  window.addEventListener('scroll', repositionAll, true);
  window.addEventListener('resize', repositionAll);
  // pointerdown mencakup mouse, sentuh, dan pena; mousedown dipertahankan untuk peramban lama.
  var outsideHandler = function (e) {
    openPops.slice().forEach(function (p) { if (!p.contains(e.target)) { p.close(); } });
  };
  document.addEventListener('pointerdown', outsideHandler, true);
  document.addEventListener('mousedown', outsideHandler, true);
  // Dropdown yang elemennya sudah dilepas dari halaman: tutup & buang agar tidak ada yang tersisa.
  function sweep() {
    allPops = allPops.filter(function (p) {
      if (p.connected()) { return true; }
      p.close(); return false;
    });
  }

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) { n.className = cls; }
    if (text != null) { n.textContent = text; }
    return n;
  }

  function build(placeholder, ariaLabel) {
    var id = 'dd-list-' + (++uid);
    var wrap = el('div', 'dd');
    var input = el('input', 'input dd-input');
    input.type = 'text';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', id);
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('autocomplete', 'off');
    if (placeholder) { input.placeholder = placeholder; }
    if (ariaLabel) { input.setAttribute('aria-label', ariaLabel); }
    var chev = el('span', 'dd-chev');
    chev.setAttribute('aria-hidden', 'true');
    var list = el('ul', 'dd-list');
    list.id = id;
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    wrap.appendChild(input); wrap.appendChild(chev); wrap.appendChild(list);
    return { wrap: wrap, input: input, list: list };
  }

  /**
   * Daftar fixed di bawah kolom (atau di atas bila ruang bawah sempit).
   * Leluhur yang ber-transform (animasi halaman/panel) menjadi acuan 'fixed' sehingga daftar bergeser dari kolomnya;
   * karena itu asal koordinat acuan diukur dulu lalu dikurangkan.
   */
  function place(ui) {
    var r = ui.input.getBoundingClientRect();
    var vh = window.innerHeight, vw = window.innerWidth;
    var below = vh - r.bottom - 10, above = r.top - 10;
    var up = below < 190 && above > below;
    var s = ui.list.style;
    s.position = 'fixed'; s.right = 'auto'; s.bottom = 'auto'; s.left = '0px'; s.top = '0px';
    var origin = ui.list.getBoundingClientRect();   // posisi layar bila left/top = 0 → asal koordinat acuan 'fixed'
    var w = Math.min(Math.max(r.width, 180), vw - 16);
    var left = Math.min(Math.max(8, r.left), vw - 8 - w);
    s.width = w + 'px';
    s.maxHeight = Math.max(120, Math.min(300, up ? above : below)) + 'px';
    var top = up ? r.top - 4 - ui.list.offsetHeight : r.bottom + 4;
    s.left = (left - origin.left) + 'px';
    s.top = (top - origin.top) + 'px';
  }

  /**
   * Perilaku popup: buka/tutup dan papan ketik.
   * hooks: onOpen(), onQuery(text), onClose(), enterPicksFirst (Enter tanpa sorotan memilih satu-satunya hasil)
   */
  function popup(ui, hooks) {
    var active = -1;
    function items() { return ui.list.querySelectorAll('li[role=option]:not(.dis)'); }
    function setActive(i) {
      var it = items();
      if (!it.length) { active = -1; return; }
      active = (i + it.length) % it.length;
      Array.prototype.forEach.call(it, function (n, k) { n.classList.toggle('on', k === active); n.setAttribute('aria-selected', k === active ? 'true' : 'false'); });
      it[active].scrollIntoView({ block: 'nearest' });
    }
    function open() {
      if (!ui.list.hidden || ui.input.disabled) { return; }
      ui.list.hidden = false;
      ui.input.setAttribute('aria-expanded', 'true');
      hooks.onOpen();
      place(ui);
      setTimeout(function () { if (!ui.list.hidden) { place(ui); } }, 150); // dialog yang sedang beranimasi: letakkan ulang setelah berhenti
      var sel = ui.list.querySelector('li.sel'); // sorot & tampilkan pilihan saat ini
      if (sel) { sel.scrollIntoView({ block: 'nearest' }); }
      if (openPops.indexOf(api) < 0) { openPops.push(api); }
    }
    function close() {
      if (ui.list.hidden) { return; }
      ui.list.hidden = true;
      ui.input.setAttribute('aria-expanded', 'false');
      active = -1;
      var at = openPops.indexOf(api); if (at >= 0) { openPops.splice(at, 1); }
      if (hooks.onClose) { hooks.onClose(); }
    }
    ui.input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); open(); setActive(active + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); open(); setActive(active - 1); }
      else if (e.key === 'Enter') {
        if (!ui.list.hidden) {
          var it = items();
          var pick = active >= 0 ? it[active] : (hooks.enterPicksFirst && it.length === 1 ? it[0] : null);
          if (pick) { e.preventDefault(); pick.click(); }
          else if (hooks.blockEnter) { e.preventDefault(); }
        }
      } else if (e.key === 'Escape') { if (!ui.list.hidden) { e.preventDefault(); e.stopPropagation(); close(); } }
      else if (e.key === 'Tab') { close(); }
      else if (e.key === ' ' && ui.input.readOnly) { e.preventDefault(); open(); }
    });
    ui.list.addEventListener('mousedown', function (e) { e.preventDefault(); }); // jaga fokus kolom
    var api = {
      open: open, close: close, setActive: setActive, isOpen: function () { return !ui.list.hidden; },
      reposition: function () { if (!ui.list.hidden) { place(ui); } },
      contains: function (n) { return ui.wrap.contains(n); },
      connected: function () { return ui.wrap.isConnected; }
    };
    allPops.push(api);
    return api;
  }

  /* ---------- <select> ---------- */
  function enhanceSelect(sel) {
    if (sel.__dd || sel.multiple || sel.size > 1 || sel.hasAttribute('data-no-dropdown') || !sel.parentNode) { return; }
    sel.__dd = true;
    var labelEl = sel.id ? document.querySelector('label[for="' + sel.id + '"]') : null;
    var ariaLabel = sel.getAttribute('aria-label') || (labelEl ? labelEl.textContent.replace('*', '').trim() : '');
    var ui = build('', ariaLabel);
    if (sel.style.cssText) { ui.wrap.style.cssText = sel.style.cssText; }
    sel.parentNode.insertBefore(ui.wrap, sel);
    ui.wrap.appendChild(sel);
    sel.classList.add('dd-native');
    sel.setAttribute('tabindex', '-1'); sel.setAttribute('aria-hidden', 'true');
    sel.addEventListener('focus', function () { ui.input.focus(); });   // klik <label for> / fokus lewat kode
    sel.addEventListener('invalid', function () { ui.input.focus(); }); // validasi 'required' bawaan browser

    function options() {
      var out = [];
      Array.prototype.forEach.call(sel.children, function (c) {
        if (c.tagName === 'OPTGROUP') {
          out.push({ group: c.label });
          Array.prototype.forEach.call(c.children, function (o) { out.push({ value: o.value, text: o.textContent.trim(), disabled: o.disabled || c.disabled }); });
        } else if (c.tagName === 'OPTION') {
          out.push({ value: c.value, text: c.textContent.trim(), disabled: c.disabled });
        }
      });
      return out;
    }
    function isPlaceholder(o) { return o.value === '' && (sel.required || /^(pilih|—|-{1,2}\s)/i.test(o.text)); }
    function realCount() { return options().filter(function (o) { return o.group === undefined && !isPlaceholder(o); }).length; }
    function sync() {
      var o = sel.options[sel.selectedIndex];
      var text = o ? o.textContent.trim() : '';
      var ph = o && isPlaceholder({ value: o.value, text: text });
      ui.input.value = ph ? '' : text;
      ui.input.placeholder = ph ? text : '';
      ui.input.disabled = sel.disabled;
      ui.input.readOnly = realCount() < SEARCH_MIN;
      ui.wrap.classList.toggle('is-disabled', sel.disabled);
    }
    function choose(value) {
      if (valueDesc.get.call(sel) !== value) {
        valueDesc.set.call(sel, value);
        sync();
        sel.dispatchEvent(new Event('change', { bubbles: true }));
      }
      pop.close(); sync();
    }
    function render(q) {
      q = (q || '').toLowerCase().trim();
      ui.list.textContent = '';
      var n = 0, group = null;
      options().forEach(function (o) {
        if (o.group !== undefined) { group = o.group; return; }
        if (q && (o.value === '' || o.text.toLowerCase().indexOf(q) < 0)) { return; }
        if (group !== null) { var g = el('li', 'dd-group', group); g.setAttribute('role', 'presentation'); ui.list.appendChild(g); group = null; }
        var li = el('li', 'dd-opt' + (o.value === valueDesc.get.call(sel) ? ' sel' : '') + (isPlaceholder(o) ? ' dd-none' : ''));
        li.setAttribute('role', 'option');
        li.textContent = o.text || '—';
        if (o.disabled) { li.classList.add('dis'); } else { li.addEventListener('click', function () { choose(o.value); }); }
        ui.list.appendChild(li);
        n++;
      });
      if (!n) { ui.list.appendChild(el('li', 'dd-empty', q ? 'Tidak ada yang cocok dengan “' + ui.input.value.trim() + '”.' : 'Daftar kosong.')); }
      place(ui);
    }
    var pop = popup(ui, {
      onOpen: function () { render(''); },
      onClose: sync,
      enterPicksFirst: true,
      blockEnter: true
    });
    ui.input.addEventListener('focus', function () { if (!ui.input.readOnly) { ui.input.select(); } });
    ui.input.addEventListener('click', function () { if (pop.isOpen() && ui.input.readOnly) { pop.close(); } else { pop.open(); } });
    ui.input.addEventListener('input', function () { pop.open(); render(ui.input.value); pop.setActive(-1); });

    // nilai/pilihan yang diubah lewat kode ikut tersinkron
    Object.defineProperty(sel, 'value', { configurable: true, get: function () { return valueDesc.get.call(this); }, set: function (v) { valueDesc.set.call(this, v); sync(); } });
    Object.defineProperty(sel, 'selectedIndex', { configurable: true, get: function () { return indexDesc.get.call(this); }, set: function (v) { indexDesc.set.call(this, v); sync(); } });
    sel.__ddSync = sync;
    sel.addEventListener('change', sync);
    new MutationObserver(function () { sync(); if (pop.isOpen()) { render(''); } }).observe(sel, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['disabled', 'selected', 'label'] });
    if (sel.form) { sel.form.addEventListener('reset', function () { setTimeout(sync, 0); }); }
    sync();
  }

  /* ---------- <input list="..."> (teks bebas + saran) ---------- */
  function enhanceDatalist(input) {
    var id = input.getAttribute('list');
    if (input.__ddl) { // halaman mengganti daftar saran: arahkan ke daftar baru, matikan popup bawaan browser lagi
      if (id) { input.setAttribute('data-dd-list', id); input.removeAttribute('list'); input.__ddlWatch(id); }
      return;
    }
    if (!id) { return; }
    input.__ddl = true;
    input.setAttribute('data-dd-list', id);
    input.removeAttribute('list');                 // matikan popup bawaan browser
    var ui = { wrap: el('div', 'dd dd-text'), input: input, list: el('ul', 'dd-list') };
    ui.list.id = 'dd-list-' + (++uid);
    ui.list.setAttribute('role', 'listbox');
    ui.list.hidden = true;
    var chev = el('span', 'dd-chev'); chev.setAttribute('aria-hidden', 'true');
    input.parentNode.insertBefore(ui.wrap, input);
    ui.wrap.appendChild(input); ui.wrap.appendChild(chev); ui.wrap.appendChild(ui.list);
    input.classList.add('dd-input', 'dd-input--text');
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', ui.list.id);
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('autocomplete', 'off');

    var filtering = false;
    function source() {
      var dl = document.getElementById(input.getAttribute('data-dd-list'));
      return dl ? Array.prototype.map.call(dl.options, function (o) { return { value: o.value, text: o.label || o.value }; }) : [];
    }
    function render() {
      var q = filtering ? input.value.toLowerCase().trim() : '';
      ui.list.textContent = '';
      var n = 0;
      source().forEach(function (o) {
        if (q && (o.value + ' ' + o.text).toLowerCase().indexOf(q) < 0) { return; }
        var li = el('li', 'dd-opt' + (o.value.toLowerCase() === input.value.toLowerCase().trim() ? ' sel' : ''), o.text);
        li.setAttribute('role', 'option');
        li.addEventListener('click', function () {
          input.value = o.value;
          input.dispatchEvent(new Event('input', { bubbles: true }));
          input.dispatchEvent(new Event('change', { bubbles: true }));
          pop.close();
        });
        ui.list.appendChild(li);
        n++;
      });
      if (!n) { pop.close(); return; }
      place(ui);
    }
    var pop = popup(ui, { onOpen: render, enterPicksFirst: false, blockEnter: false });
    function openIfAny() { filtering = false; if (source().length) { pop.open(); render(); } }
    input.addEventListener('focus', openIfAny);
    input.addEventListener('click', function () { if (!pop.isOpen()) { openIfAny(); } });
    input.addEventListener('input', function () { filtering = true; if (!pop.isOpen()) { pop.open(); } render(); pop.setActive(-1); });
    // daftar saran diisi ulang oleh halaman (mis. setelah jenjang diganti): segarkan bila sedang terbuka
    var watcher = new MutationObserver(function () { if (pop.isOpen()) { render(); } });
    input.__ddlWatch = function (listId) {
      watcher.disconnect();
      var node = document.getElementById(listId);
      if (node) { watcher.observe(node, { childList: true, subtree: true, attributes: true, attributeFilter: ['label', 'value'] }); }
      if (pop.isOpen()) { render(); }
    };
    input.__ddlWatch(id);
  }

  function scan(root) {
    root = root || document;
    Array.prototype.forEach.call(root.querySelectorAll('select'), enhanceSelect);
    Array.prototype.forEach.call(root.querySelectorAll('input[list]'), enhanceDatalist);
  }

  function start() {
    scan(document);
    // elemen yang dibuat belakangan oleh JavaScript halaman
    var queued = false;
    new MutationObserver(function (muts) {
      if (muts.some(function (m) { return m.removedNodes.length > 0; })) { setTimeout(sweep, 0); }
      var need = muts.some(function (m) {
        if (m.target.closest && m.target.closest('.dd-list')) { return false; }   // abaikan isi daftar kita sendiri
        return m.type === 'attributes' || m.addedNodes.length > 0;
      });
      if (!need || queued) { return; }
      queued = true;
      setTimeout(function () { queued = false; scan(document); }, 0);
    }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['list'] });
  }

  // <option>.selected = true lewat kode juga menyegarkan tampilan dropdown-nya.
  if (selectedDesc && selectedDesc.set) {
    Object.defineProperty(HTMLOptionElement.prototype, 'selected', {
      configurable: true, enumerable: selectedDesc.enumerable, get: selectedDesc.get,
      set: function (v) {
        selectedDesc.set.call(this, v);
        var sel = this.parentNode && (this.parentNode.__ddSync ? this.parentNode : (this.parentNode.parentNode && this.parentNode.parentNode.__ddSync ? this.parentNode.parentNode : null));
        if (sel) { sel.__ddSync(); }
      }
    });
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
  window.FidaDropdown = { scan: scan };
})();
