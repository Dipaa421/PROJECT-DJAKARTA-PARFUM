/* Djakarta Parfum — modal "Pilih Varian".
   Dipakai oleh: kartu produk (Tambah ke Keranjang / Beli Sekarang), halaman detail, dan "Ubah Varian" di keranjang.
   Harga & stok yang tampil berasal dari database (cart_action.php?action=picker); server MENGVALIDASI ULANG saat
   menambah ke keranjang dan saat checkout — tampilan ini hanya membantu pelanggan memilih. */
(function () {
  'use strict';
  var BASE = document.body.dataset.base || '', money = function (n) { return window.DP.money(n); };
  var root, st = null;

  function el(tag, cls, txt) { var n = document.createElement(tag); if (cls) n.className = cls; if (txt != null) n.textContent = txt; return n; }

  function build() {
    if (root) return;
    root = el('div', 'dpm-backdrop'); root.id = 'dpPicker'; root.hidden = true;
    root.innerHTML =
      '<div class="dpm" role="dialog" aria-modal="true" aria-labelledby="dpmTitle">' +
      '<button type="button" class="dpm-x" aria-label="Tutup">&times;</button>' +
      '<div class="dpm-head"><img alt="" id="dpmImg"><div><small id="dpmBrand"></small><h3 id="dpmTitle"></h3><small id="dpmMeta"></small></div></div>' +
      '<div class="dpm-body"><div id="dpmDemo" class="dpm-demo" hidden>DATA DEMO — harga &amp; stok contoh, dapat diubah pemilik toko.</div>' +
      '<div id="dpmGroups"></div>' +
      '<div class="dpm-row"><b>Jumlah</b><div class="dp-qty"><button type="button" id="dpmMinus" aria-label="Kurangi">&minus;</button><input id="dpmQty" type="number" min="1" value="1" aria-label="Jumlah"><button type="button" id="dpmPlus" aria-label="Tambah">+</button></div></div>' +
      '<dl class="dpm-sum"><dt>Stok tersedia</dt><dd id="dpmStock">—</dd><dt>Harga</dt><dd id="dpmPrice">—</dd><dt class="tot">Subtotal</dt><dd class="tot" id="dpmSub">—</dd></dl>' +
      '<div class="dpm-err" id="dpmErr" role="alert" hidden></div></div>' +
      '<div class="dpm-foot" id="dpmFoot"></div></div>';
    document.body.appendChild(root);
    root.addEventListener('click', function (e) { if (e.target === root || e.target.closest('.dpm-x')) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !root.hidden) close(); });
    root.querySelector('#dpmMinus').addEventListener('click', function () { setQty(qty() - 1); });
    root.querySelector('#dpmPlus').addEventListener('click', function () { setQty(qty() + 1); });
    root.querySelector('#dpmQty').addEventListener('change', function () { setQty(qty()); });
  }
  function $(s) { return root.querySelector(s); }
  function qty() { return Math.max(1, parseInt($('#dpmQty').value || '1', 10) || 1); }
  function maxUnits() {
    var v = current();
    if (v) return Math.max(0, v.units);
    return st.p.plain_stock != null ? st.p.plain_stock : 0;
  }
  function setQty(n) {
    var m = maxUnits(); n = Math.max(1, n); if (m > 0) n = Math.min(n, m);
    $('#dpmQty').value = n; $('#dpmQty').max = Math.max(1, m); render();
  }

  function fields() { return st.p.groups.map(function (g) { return g.field; }); }
  function matches(sel) {
    return st.p.variants.filter(function (v) {
      return fields().every(function (f) { return sel[f] == null || String(v[f] == null ? '' : v[f]) === String(sel[f]); });
    });
  }
  function current() {
    if (!st.p.variants.length) return null;
    var need = fields().some(function (f) { return st.sel[f] == null; });
    if (need) return null;
    return matches(st.sel)[0] || null;
  }
  function showErr(msg) { var e = $('#dpmErr'); e.textContent = msg || ''; e.hidden = !msg; }

  function renderGroups() {
    var box = $('#dpmGroups'); box.innerHTML = '';
    st.p.groups.forEach(function (g) {
      var wrap = el('div', 'dpm-group'), b = el('b', '', g.label === 'Ukuran' ? 'Pilih ukuran:' : 'Pilih ' + g.label.toLowerCase() + ':');
      wrap.appendChild(b);
      var row = el('div', 'dpm-chips'); row.setAttribute('role', 'radiogroup'); row.setAttribute('aria-label', g.label);
      Object.keys(g.values).forEach(function (val) {
        var id = 'dpm_' + g.field + '_' + val.replace(/\W/g, '');
        var lab = el('label', 'dpm-chip'); lab.htmlFor = id;
        var inp = el('input'); inp.type = 'radio'; inp.name = 'dpm_' + g.field; inp.id = id; inp.value = val;
        inp.checked = st.sel[g.field] != null && String(st.sel[g.field]) === String(val);
        inp.addEventListener('change', function () { pickValue(g.field, val); });
        lab.appendChild(inp); lab.appendChild(el('span', '', g.values[val]));
        row.appendChild(lab);
      });
      wrap.appendChild(row); box.appendChild(wrap);
    });
  }
  function pickValue(field, val) {
    st.sel[field] = val;
    // Bila kombinasi dengan pilihan lain tidak ada, lepas pilihan lain (kecuali yang baru dipilih / yang tunggal).
    if (!matches(st.sel).length) {
      fields().forEach(function (f) { if (f !== field && !isFixed(f)) st.sel[f] = null; });
    }
    renderGroups(); setQty(qty());
  }
  function isFixed(f) { var g = st.p.groups.filter(function (x) { return x.field === f; })[0]; return g && g.fixed; }

  function render() {
    var v = current(), foot = $('#dpmFoot'), units = maxUnits();
    var priceEl = $('#dpmPrice'), subEl = $('#dpmSub'), stockEl = $('#dpmStock');
    // tandai chip yang tidak cocok dengan pilihan lain
    root.querySelectorAll('.dpm-chip').forEach(function (lab) {
      var i = lab.querySelector('input'), f = i.name.replace('dpm_', ''), t = Object.assign({}, st.sel); t[f] = i.value;
      var ms = matches(t); lab.classList.toggle('na', !ms.length); lab.classList.toggle('oos', ms.length > 0 && ms.every(function (x) { return x.units <= 0; }));
    });
    if (st.p.variants.length && !v) {
      priceEl.textContent = '—'; subEl.textContent = '—'; stockEl.textContent = 'Pilih varian terlebih dahulu';
      showErr(st.touched ? 'Pilih varian terlebih dahulu.' : '');
    } else {
      var price = v ? v.price : st.p.plain_price;
      priceEl.innerHTML = (v && v.old ? '<s>' + money(v.old) + '</s> ' : '') + money(price);
      subEl.textContent = money(price * qty());
      stockEl.textContent = units > 0 ? units + (v && v.unit === 'ml' ? ' (siap racik)' : '') : 'Stok habis';
      stockEl.className = units > 0 ? 'ok' : 'no';
      showErr(units <= 0 ? 'Stok varian ini habis. Pilih varian lain.' : '');
    }
    var disabled = (st.p.variants.length && !v) || units <= 0;
    foot.querySelectorAll('button').forEach(function (b) { b.disabled = !!disabled; });
    $('#dpmMinus').disabled = qty() <= 1; $('#dpmPlus').disabled = units <= 0 || qty() >= units;
  }

  function footer() {
    var foot = $('#dpmFoot'); foot.innerHTML = '';
    if (st.mode === 'change') {
      var s = el('button', 'dp-btn dp-btn-dark dp-btn-block', 'Simpan Varian'); s.type = 'button'; s.addEventListener('click', function () { submit('change'); }); foot.appendChild(s); return;
    }
    var c = el('button', 'dp-btn dp-btn-line', 'Tambah ke Keranjang'); c.type = 'button'; c.addEventListener('click', function () { submit('cart'); });
    var n = el('button', 'dp-btn dp-btn-dark', 'Beli Sekarang'); n.type = 'button'; n.addEventListener('click', function () { submit('now'); });
    foot.appendChild(c); foot.appendChild(n);
  }

  function submit(kind) {
    var v = current(); st.touched = true;
    if (st.p.variants.length && !v) { render(); return; }
    var q = qty(), vid = v ? v.id : '';
    if (kind === 'now') { location.href = BASE + 'checkout.php?beli=' + st.p.id + (vid ? '&varian=' + vid : '') + '&qty=' + q; return; }
    var btns = $('#dpmFoot').querySelectorAll('button'); btns.forEach(function (b) { b.classList.add('loading'); });
    var data = kind === 'change' ? { action: 'change_variant', key: st.lineKey, variant_id: vid, qty: q } : { action: 'add', product_id: st.p.id, qty: q, variant_id: vid };
    window.DP.post('cart_action.php', data).then(function (r) {
      btns.forEach(function (b) { b.classList.remove('loading'); });
      if (!r.ok) { showErr(r.message || 'Gagal memproses.'); return; }
      var cnt = document.getElementById('dpCartCount'); if (cnt) { cnt.hidden = false; cnt.textContent = r.count; }
      close();
      if (kind === 'change') { window.DP.toast('Varian diperbarui'); setTimeout(function () { location.reload(); }, 350); return; }
      window.DP.toast('Ditambahkan ke keranjang — ' + st.p.nama + ' (' + (v ? v.label : '') + ') × ' + q);
      if (st.onAdded) st.onAdded(r);
    }).catch(function () { btns.forEach(function (b) { b.classList.remove('loading'); }); showErr('Koneksi bermasalah. Coba lagi.'); });
  }

  function close() { if (!root) return; root.hidden = true; document.body.classList.remove('dpm-open'); if (st && st.opener) try { st.opener.focus(); } catch (e) {} }

  /** opts: {productId, mode:'cart'|'change', lineKey, qty, variantId, opener, onAdded} */
  function open(opts) {
    build();
    window.DP.post('cart_action.php', { action: 'picker', product_id: opts.productId }).then(function (r) {
      if (!r.ok) { window.DP.toast(r.message || 'Produk tidak tersedia', 1); return; }
      var p = r.product;
      st = { p: p, sel: {}, mode: opts.mode || 'cart', lineKey: opts.lineKey || '', touched: false, opener: opts.opener || null, onAdded: opts.onAdded || null };
      // pilih otomatis bila hanya ada satu varian, atau varian awal (ubah varian)
      var pre = null;
      if (opts.variantId) pre = p.variants.filter(function (v) { return v.id === opts.variantId; })[0];
      else if (p.variants.length === 1) pre = p.variants[0];
      p.groups.forEach(function (g) { if (g.fixed) st.sel[g.field] = Object.keys(g.values)[0]; });
      if (pre) fields().forEach(function (f) { st.sel[f] = pre[f] == null ? null : String(pre[f]); });
      if (opts.preselect) Object.keys(opts.preselect).forEach(function (f) { if (opts.preselect[f] != null) st.sel[f] = opts.preselect[f]; });
      $('#dpmImg').src = p.gambar; $('#dpmBrand').textContent = p.brand; $('#dpmTitle').textContent = p.nama.toUpperCase();
      $('#dpmMeta').textContent = [p.format, p.kategori].filter(Boolean).join(' · ');
      $('#dpmDemo').hidden = true;
      $('#dpmQty').value = Math.max(1, opts.qty || 1);
      renderGroups(); footer(); setQty(qty());
      root.hidden = false; document.body.classList.add('dpm-open');
      var f = root.querySelector('.dpm-chip input, #dpmQty'); if (f) f.focus();
    }).catch(function () { window.DP.toast('Koneksi bermasalah', 1); });
  }
  window.DP.openPicker = open;

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-pick]'); if (!b || b.disabled) return;
    e.preventDefault();
    open({ productId: parseInt(b.dataset.pick, 10), mode: 'cart', opener: b });
  });
})();
