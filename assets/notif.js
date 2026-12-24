/* Notifikasi pelanggan Djakarta Parfum: lonceng navbar (dropdown) + halaman user/notifikasi.php.
   Konfigurasi dari includes/navbar.php: window.HC_NOTIF = {api, page, base, csrf}. Backend: notif_action.php. */
(function () {
  'use strict';
  var C = window.HC_NOTIF;
  if (!C || !C.api) return;
  var ICON = { dibuat: 'bi-receipt', diproses: 'bi-box-seam', siap: 'bi-bag-check', diantar: 'bi-bicycle', dikirim: 'bi-bicycle', selesai: 'bi-check-circle',
    batal: 'bi-x-circle', pembayaran: 'bi-wallet2', pembayaran_gagal: 'bi-exclamation-octagon', pembayaran_bukti: 'bi-cloud-check', promo: 'bi-tag-fill', toko: 'bi-shop', menu: 'bi-cup-straw' };
  var POLL_MS = 30000;
  var lastAt = null, timer = null, pageApi = null;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ago(d) {
    var t = new Date(String(d).replace(' ', 'T')).getTime();
    if (isNaN(t)) return '';
    var m = Math.round((Date.now() - t) / 60000);
    if (m < 1) return 'Baru saja';
    if (m < 60) return m + ' mnt lalu';
    if (m < 1440) return Math.round(m / 60) + ' jam lalu';
    return new Date(t).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
  }
  function full(d) { var t = new Date(String(d).replace(' ', 'T')); return isNaN(t) ? '' : t.toLocaleString('id-ID', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' }); }
  function get(q) { return fetch(C.api + '?' + q, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.json(); }); }
  function post(a, body) {
    return fetch(C.api, { method: 'POST', credentials: 'same-origin', keepalive: true,
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': C.csrf, 'Accept': 'application/json' },
      body: 'action=' + encodeURIComponent(a) + (body ? '&' + body : '') + '&csrf=' + encodeURIComponent(C.csrf) })
      .then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.json(); });
  }
  function href(n) { return n.link ? C.base + n.link : null; }

  function setBadge(n) {
    var b = document.getElementById('notifBadge');
    if (b) { b.textContent = n > 9 ? '9+' : String(n); b.classList.toggle('d-none', !(n > 0)); }
    var c = document.getElementById('notifCount');
    if (c) { c.textContent = n + ' baru'; c.classList.toggle('d-none', !(n > 0)); }
    var ra = document.getElementById('notifReadAll');
    if (ra) ra.disabled = !(n > 0);
    if (pageApi) pageApi.onUnread(n);
  }

  function rowHtml(n) {
    var h = href(n), ic = ICON[n.jenis] || 'bi-bell-fill';
    var inner = '<span class="notif-ico k-' + esc(n.kategori) + '"><i class="bi ' + ic + '" aria-hidden="true"></i></span>' +
      '<span class="notif-body"><b>' + esc(n.judul) + '</b><span class="notif-msg">' + esc(n.pesan) + '</span>' +
      '<span class="notif-meta"><span class="notif-tag">' + esc(n.kategori_label) + '</span><time datetime="' + esc(n.created_at) + '" title="' + esc(full(n.created_at)) + '">' + esc(ago(n.created_at)) + '</time></span></span>';
    return '<div class="notif-row' + (n.dibaca == 0 ? ' unread' : '') + '" data-id="' + n.id + '">' +
      '<a class="notif-item" data-id="' + n.id + '" href="' + esc(h || '#') + '"' + (h ? '' : ' data-nolink="1"') + '>' + inner + '</a>' +
      (n.dibaca == 0 ? '<span class="notif-dot" aria-label="Belum dibaca"></span>' : '') +
      '<button type="button" class="notif-del" data-id="' + n.id + '" aria-label="Hapus notifikasi" title="Hapus"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>';
  }
  var LOADING = '<div class="notif-loading" role="status"><span class="notif-spin"></span><span>Memuat notifikasi…</span></div>';
  var EMPTY = '<div class="notif-empty"><i class="bi bi-bell-slash"></i><span>Belum ada notifikasi.</span><small>Kami mengabari pesanan, pembayaran, promo, info toko, dan update menu di sini.</small></div>';
  var ERROR = '<div class="notif-error"><i class="bi bi-wifi-off"></i><span>Notifikasi belum bisa dimuat.</span><button type="button" class="notif-btn" data-retry>Coba lagi</button></div>';

  /* Klik notifikasi: tandai dibaca (satu), lalu menuju halaman terkait. */
  function onItemClick(e, after) {
    var a = e.target.closest('.notif-item');
    if (!a) return false;
    var id = a.getAttribute('data-id'), row = a.closest('.notif-row');
    var go = a.getAttribute('data-nolink') ? null : a.getAttribute('href');
    if (!go) e.preventDefault();
    if (row && row.classList.contains('unread')) {
      row.classList.remove('unread');
      var d = row.querySelector('.notif-dot'); if (d) d.remove();
      var p = post('read', 'id=' + encodeURIComponent(id)).then(function (r) { setBadge(r.unread || 0); if (after) after(); }).catch(function () {});
      if (go) { e.preventDefault(); Promise.race([p, new Promise(function (r) { setTimeout(r, 400); })]).then(function () { window.location.href = go; }); }
    }
    return true;
  }
  function deleteRow(btn, list, onEmpty) {
    var row = btn.closest('.notif-row'); btn.disabled = true;
    post('delete', 'id=' + encodeURIComponent(btn.getAttribute('data-id'))).then(function (r) {
      setBadge(r.unread || 0);
      row.classList.add('gone');
      setTimeout(function () { row.remove(); if (!list.querySelector('.notif-row')) onEmpty(); }, 200);
    }).catch(function () { btn.disabled = false; });
  }

  /* ---------- Dropdown navbar (custom, tanpa Bootstrap) ---------- */
  function initDropdown() {
    var tg = document.getElementById('notifToggle'), list = document.getElementById('notifList');
    var panel = document.getElementById('notifPanel'), wrap = document.getElementById('dpNotif');
    if (!tg || !list) return;
    function load() {
      list.innerHTML = LOADING;
      get('action=list&limit=8').then(function (d) {
        setBadge(d.unread || 0);
        list.innerHTML = d.items.length ? d.items.map(rowHtml).join('') : EMPTY;
      }).catch(function () { list.innerHTML = ERROR; });
    }
    function open() {
      if (!panel) return;
      panel.hidden = false;
      tg.setAttribute('aria-expanded', 'true');
      load();
    }
    function close() {
      if (!panel) return;
      panel.hidden = true;
      tg.setAttribute('aria-expanded', 'false');
    }
    function toggle(e) {
      e.preventDefault();
      e.stopPropagation();
      if (!panel) return;
      panel.hidden ? open() : close();
    }
    tg.addEventListener('click', toggle);
    document.addEventListener('click', function (e) {
      if (!panel || panel.hidden) return;
      if (wrap && wrap.contains(e.target)) return;
      close();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && panel && !panel.hidden) close();
    });
    list.addEventListener('click', function (e) {
      if (e.target.closest('[data-retry]')) { load(); return; }
      var del = e.target.closest('.notif-del');
      if (del) { e.preventDefault(); e.stopPropagation(); deleteRow(del, list, function () { list.innerHTML = EMPTY; }); return; }
      onItemClick(e);
    });
    var ra = document.getElementById('notifReadAll');
    if (ra) ra.addEventListener('click', function (e) {
      e.preventDefault(); e.stopPropagation(); ra.disabled = true;
      post('read_all').then(function () { setBadge(0); list.querySelectorAll('.notif-row.unread').forEach(function (r) { r.classList.remove('unread'); var d = r.querySelector('.notif-dot'); if (d) d.remove(); }); }).catch(function () { ra.disabled = false; });
    });
  }

  /* ---------- Toast notifikasi baru ---------- */
  function toast(n) {
    var box = document.getElementById('notifToasts');
    if (!box) { box = document.createElement('div'); box.id = 'notifToasts'; box.className = 'notif-toasts'; box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
    var el = document.createElement(href(n) ? 'a' : 'div');
    el.className = 'notif-toast'; if (href(n)) el.href = href(n);
    el.innerHTML = '<span class="notif-ico k-' + esc(n.kategori) + '"><i class="bi ' + (ICON[n.jenis] || 'bi-bell-fill') + '"></i></span><span><b>' + esc(n.judul) + '</b>' + esc(n.pesan) + '</span>';
    box.appendChild(el);
    setTimeout(function () { el.remove(); }, 8000);
  }

  /* ---------- Polling (30 dtk; berhenti saat tab tersembunyi) ---------- */
  function poll() {
    get('action=poll' + (lastAt ? '&since=' + encodeURIComponent(lastAt) : '')).then(function (d) {
      var changed = lastAt !== null && d.last_at !== lastAt;
      setBadge(d.unread || 0);
      (d.items || []).forEach(toast);
      lastAt = d.last_at || '';
      if (changed && pageApi) pageApi.refresh();
    }).catch(function () {});
  }
  function start() { if (!timer) { poll(); timer = setInterval(poll, POLL_MS); } }
  function stop() { if (timer) { clearInterval(timer); timer = null; } }
  document.addEventListener('visibilitychange', function () { document.hidden ? stop() : start(); });

  /* ---------- Halaman user/notifikasi.php ---------- */
  function initPage() {
    var root = document.getElementById('notifPage');
    if (!root) return;
    var list = document.getElementById('notifPageList'), more = document.getElementById('notifMore');
    var st = { kategori: '', status: 'all', offset: 0, busy: false };
    var PAGE = 15;
    function tabs(per) {
      root.querySelectorAll('.notif-tab').forEach(function (t) {
        var k = t.getAttribute('data-k'), n = k ? (per[k] || 0) : Object.keys(per).reduce(function (a, x) { return a + per[x]; }, 0);
        var b = t.querySelector('.n'); if (b) { b.textContent = n; b.classList.toggle('d-none', !(n > 0)); }
      });
    }
    function counts() { get('action=counts').then(function (d) { tabs(d.per_kategori || {}); setBadge(d.unread || 0); }).catch(function () {}); }
    function load(reset) {
      if (st.busy) return; st.busy = true;
      if (reset) { st.offset = 0; list.innerHTML = LOADING; more.classList.add('d-none'); }
      get('action=list&limit=' + PAGE + '&offset=' + st.offset + '&kategori=' + encodeURIComponent(st.kategori) + '&status=' + st.status).then(function (d) {
        if (reset) list.innerHTML = '';
        if (reset && !d.items.length) list.innerHTML = '<div class="notif-empty"><i class="bi bi-bell-slash"></i><span>' + (st.status === 'unread' ? 'Tidak ada notifikasi yang belum dibaca.' : 'Belum ada notifikasi.') + '</span><small>Kami mengabari pesanan, pembayaran, promo, info toko, dan update menu di sini.</small></div>';
        else list.insertAdjacentHTML('beforeend', d.items.map(rowHtml).join(''));
        st.offset += d.items.length; more.classList.toggle('d-none', !d.has_more);
        document.getElementById('notifClearAll').disabled = !list.querySelector('.notif-row');
        counts();
      }).catch(function () { if (reset) list.innerHTML = ERROR; }).then(function () { st.busy = false; });
    }
    pageApi = { onUnread: function () {}, refresh: function () { load(true); } };
    root.addEventListener('click', function (e) {
      var t = e.target.closest('.notif-tab');
      if (t) { root.querySelectorAll('.notif-tab').forEach(function (x) { x.classList.remove('active'); }); t.classList.add('active'); st.kategori = t.getAttribute('data-k') || ''; load(true); return; }
      if (e.target.closest('[data-retry]')) { load(true); return; }
      var del = e.target.closest('.notif-del');
      if (del) { e.preventDefault(); deleteRow(del, list, function () { load(true); }); return; }
      if (e.target.closest('#notifMore')) { load(false); return; }
      var ra = e.target.closest('#notifPageReadAll');
      if (ra) { ra.disabled = true; post('read_all').then(function () { setBadge(0); load(true); }).catch(function () { ra.disabled = false; }); return; }
      var ca = e.target.closest('#notifClearAll');
      if (ca) { if (!window.confirm('Hapus semua notifikasi? Tindakan ini tidak bisa dibatalkan.')) return; ca.disabled = true; post('clear').then(function () { setBadge(0); load(true); }).catch(function () { ca.disabled = false; }); return; }
      if (e.target.closest('.notif-item')) onItemClick(e, counts);
    });
    var f = document.getElementById('notifUnreadOnly');
    if (f) f.addEventListener('change', function () { st.status = f.checked ? 'unread' : 'all'; load(true); });
    load(true);
  }

  document.addEventListener('DOMContentLoaded', function () { initDropdown(); initPage(); start(); });
})();
