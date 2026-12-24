/* Lonceng notifikasi admin: pesanan baru dari pelanggan (cek tiap 8 detik + toast). */
(function () {
  const wrap = document.getElementById('anotif');
  if (!wrap) return;
  const btn = document.getElementById('anotifBtn'), panel = document.getElementById('anotifPanel'),
    list = document.getElementById('anotifList'), dot = document.getElementById('anotifDot'), mark = document.getElementById('anotifRead');
  const api = a => 'notif_api.php?action=' + a;
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = d => { try { return new Date(d.replace(' ', 'T')).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); } catch (e) { return d; } };
  let last = null;
  function setDot(n) { if (!dot) return; dot.textContent = n > 99 ? '99+' : n; dot.hidden = !(n > 0); }
  function render() {
    fetch(api('list'), { credentials: 'same-origin' }).then(r => r.json()).then(d => {
      if (!d.items || !d.items.length) { list.innerHTML = '<div class="anotif-empty">Belum ada pesanan baru.</div>'; return; }
      list.innerHTML = d.items.map(n => '<a class="anotif-item ' + (n.dibaca == 0 ? 'unread' : '') + '" href="' + esc(n.link || 'pesanan.php') + '" data-nav><b>' + esc(n.judul) + '</b><span>' + esc(n.pesan) + '</span><small>' + esc(fmt(n.created_at)) + '</small></a>').join('');
    }).catch(() => {});
  }
  function toggle(open) {
    panel.hidden = !open; btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) render();
  }
  btn.addEventListener('click', e => { e.stopPropagation(); toggle(panel.hidden); });
  document.addEventListener('click', e => { if (!wrap.contains(e.target)) toggle(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') toggle(false); });
  if (mark) mark.addEventListener('click', () => fetch(api('read'), { method: 'POST', credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(() => { setDot(0); render(); }));
  list.addEventListener('click', e => { if (e.target.closest('a')) toggle(false); });
  function poll() {
    fetch(api('poll') + (last === null ? '' : '&after=' + last), { credentials: 'same-origin' }).then(r => r.ok ? r.json() : null).then(d => {
      if (!d) return;
      setDot(d.unread);
      (d.items || []).forEach(n => { if (window.adminToast) window.adminToast('success', n.judul + ' — ' + n.pesan); });
      if (d.items && d.items.length && !panel.hidden) render();
      last = d.last;
    }).catch(() => {});
  }
  poll(); setInterval(poll, 8000);
})();
