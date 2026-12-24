/* Admin panel — sidebar state, navigasi halus, toast, dan dialog konfirmasi. */
(() => {
  const KEYS = {
    collapsed: 'djakartaparfum-admin-sidebar-collapsed',
    scroll: 'djakartaparfum-admin-sidebar-scroll',
    groups: 'djakartaparfum-admin-sidebar-groups',
    pageScroll: 'djakartaparfum-admin-window-scroll:',
  };
  const store = {
    get(k, area = localStorage) { try { return area.getItem(k); } catch (_) { return null; } },
    set(k, v, area = localStorage) { try { area.setItem(k, v); } catch (_) {} },
  };
  const isMobile = () => window.innerWidth <= 820;

  /* ------------------ Konteks scroll aksi di dalam modul ------------------
   * Edit/Tambah/Batal/Simpan/Hapus/filter TIDAK boleh melempar admin ke puncak halaman.
   *  - kind 'return': dicatat saat membuka editor dari daftar; dipakai saat kembali ke daftar (Batal / setelah Simpan).
   *  - kind 'reload': dicatat sebelum form di halaman yang sama dikirim (hapus, batalkan promo, filter, ubah status);
   *    dipakai sekali ketika halaman yang sama dimuat ulang oleh server.
   * Navigasi sidebar menghapus semua konteks sehingga modul baru mulai dari atas (aturan resmi). */
  const CTX_KEY = 'djakartaparfum-admin-ctx';
  const readCtx = () => { try { return JSON.parse(sessionStorage.getItem(CTX_KEY) || '{}') || {}; } catch (_) { return {}; } };
  const writeCtx = (o) => { try { sessionStorage.setItem(CTX_KEY, JSON.stringify(o)); } catch (_) {} };
  const clearCtx = () => { try { sessionStorage.removeItem(CTX_KEY); } catch (_) {} };
  const rememberCtx = (kind, rowId) => {
    const all = readCtx();
    all[location.pathname] = { kind, y: window.scrollY, rowId: rowId || '', t: Date.now() };
    writeCtx(all);
  };
  const consumeCtx = (url, allowKinds) => {
    const all = readCtx();
    const path = new URL(url, location.href).pathname;
    const c = all[path];
    if (!c || !allowKinds.includes(c.kind)) return null;
    delete all[path]; writeCtx(all);
    const ttl = c.kind === 'return' ? 30 * 60 * 1000 : 60 * 1000;
    return Date.now() - c.t > ttl ? null : c;
  };
  const applyCtx = (c) => {
    if (!c) return false;
    window.scrollTo({ top: Math.max(0, c.y || 0), behavior: 'auto' });
    if (c.rowId) {
      const row = document.querySelector('[data-row-id="' + String(c.rowId).replace(/"/g, '') + '"]');
      if (row) { row.classList.add('row-flash'); setTimeout(() => row.classList.remove('row-flash'), 2400); }
    }
    return true;
  };

  /* ------------------------------ Toast ------------------------------ */
  const ICONS = {
    success: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>',
    error: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>',
  };
  window.adminToast = (type, message) => {
    const stack = document.getElementById('toastStack');
    if (!stack || !message) return;
    const kind = type === 'error' ? 'error' : 'success';
    const el = document.createElement('div');
    el.className = `toast toast-${kind}`;
    el.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    el.innerHTML = `<span class="toast-icon">${ICONS[kind]}</span><span class="toast-text"></span><button type="button" class="toast-close" aria-label="Tutup">×</button>`;
    el.querySelector('.toast-text').textContent = message;
    const remove = () => { el.classList.add('leaving'); setTimeout(() => el.remove(), 220); };
    el.querySelector('.toast-close').addEventListener('click', remove);
    stack.appendChild(el);
    requestAnimationFrame(() => el.classList.add('show'));
    setTimeout(remove, kind === 'error' ? 7000 : 4200);
  };
  const processFlash = (root = document) => {
    root.querySelectorAll('[data-flash]').forEach(node => {
      try { JSON.parse(node.dataset.flash).forEach(f => window.adminToast(f.type, f.message)); } catch (_) {}
      node.remove();
    });
  };

  /* ------------------------- Dialog konfirmasi ------------------------- */
  const modal = document.getElementById('confirmModal');
  let modalResolve = null;
  const closeModal = (result) => {
    if (!modal || modal.hidden) return;
    modal.classList.remove('show');
    setTimeout(() => { modal.hidden = true; }, 160);
    document.body.classList.remove('modal-open');
    const r = modalResolve; modalResolve = null;
    if (r) r(result);
  };
  window.adminConfirm = ({ title = 'Konfirmasi', text = '', ok = 'Ya, lanjutkan', danger = false } = {}) => new Promise(resolve => {
    if (!modal) { resolve(window.confirm(text || title)); return; }
    modal.querySelector('#confirmTitle').textContent = title;
    modal.querySelector('#confirmText').textContent = text;
    const okBtn = modal.querySelector('#confirmOk');
    okBtn.textContent = ok;
    okBtn.classList.toggle('btn-danger-solid', !!danger);
    okBtn.classList.toggle('btn-primary', !danger);
    modal.querySelector('#confirmIcon').classList.toggle('danger', !!danger);
    modalResolve = resolve;
    modal.hidden = false;
    document.body.classList.add('modal-open');
    requestAnimationFrame(() => { modal.classList.add('show'); okBtn.focus(); });
  });
  document.getElementById('confirmCancel')?.addEventListener('click', () => closeModal(false));
  document.getElementById('confirmOk')?.addEventListener('click', () => closeModal(true));
  modal?.addEventListener('click', e => { if (e.target === modal) closeModal(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(false); });

  const FLOW = ['Menunggu', 'Diproses', 'Dikirim', 'Selesai'];
  const isRevert = (from, to) => {
    if (!from || from === to) return false;
    if (from === 'Selesai' || from === 'Dibatalkan') return true;
    const a = FLOW.indexOf(from), b = FLOW.indexOf(to);
    return a > -1 && b > -1 && b < a;
  };

  // Semua form dengan data-confirm meminta konfirmasi dulu (event delegation: aman untuk konten hasil navigasi halus).
  document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.dataset.confirmed === '1') return;
    if (form.closest('#pageContent') && !form.hasAttribute('data-no-keep')) rememberCtx('reload', form.closest('[data-row-id]')?.dataset.rowId);

    let message = form.dataset.confirm || '';
    let title = form.dataset.confirmTitle || 'Konfirmasi';
    let ok = form.dataset.confirmOk || 'Ya, lanjutkan';
    let danger = form.dataset.confirmDanger === '1';
    let markRevert = false;

    const statusSelect = form.querySelector('select[data-current-status]');
    if (statusSelect && isRevert(statusSelect.dataset.currentStatus, statusSelect.value)) {
      message = `Status pesanan akan diubah dari "${statusSelect.dataset.currentStatus}" menjadi "${statusSelect.value}". Alur ini tidak biasanya dibalik. Lanjutkan?`;
      title = 'Ubah Status Pesanan'; ok = 'Ya, ubah status'; markRevert = true;
    }
    if (!message) return;

    event.preventDefault();
    const accepted = await window.adminConfirm({ title, text: message, ok, danger });
    if (!accepted) {
      // kembalikan checkbox "selesai" bila dibatalkan
      form.querySelectorAll('input[type=checkbox][data-revert-on-cancel]').forEach(c => { c.checked = false; });
      return;
    }
    if (markRevert) {
      let h = form.querySelector('input[name=confirm_revert]');
      if (!h) { h = document.createElement('input'); h.type = 'hidden'; h.name = 'confirm_revert'; form.appendChild(h); }
      h.value = '1';
    }
    form.dataset.confirmed = '1';
    if (form.closest('#pageContent') && !form.hasAttribute('data-no-keep')) rememberCtx('reload', form.closest('[data-row-id]')?.dataset.rowId);
    form.submit();
  }, true);

  // Tombol Cetak laporan.
  document.addEventListener('click', (e) => {
    const b = e.target instanceof Element ? e.target.closest('[data-print]') : null;
    if (b) { e.preventDefault(); window.print(); }
  });

  // Filter yang langsung menerapkan saat dropdown diganti.
  document.addEventListener('change', (e) => {
    const t = e.target;
    if (t instanceof HTMLSelectElement && t.closest('form[data-autosubmit]')) { rememberCtx('reload'); t.closest('form').submit(); }
  });

  /* ---------------------------- Sidebar ---------------------------- */
  const app = document.getElementById('app');
  const sidebar = document.getElementById('sidebar');
  const sidebarScroll = document.getElementById('sidebarScroll');
  const toggle = document.getElementById('menuToggle');
  const closeBtn = document.getElementById('sidebarClose');
  const backdrop = document.getElementById('sidebarBackdrop');
  const pageContent = document.getElementById('pageContent');

  let groupState = {};
  try { groupState = JSON.parse(store.get(KEYS.groups) || '{}') || {}; } catch (_) {}
  const saveGroups = () => store.set(KEYS.groups, JSON.stringify(groupState));

  document.querySelectorAll('[data-nav-group]').forEach(group => {
    const key = group.dataset.navGroup;
    const hasActive = !!group.querySelector('.nav-item.active');
    const btn = group.querySelector('[data-group-toggle]');
    const open = hasActive ? true : groupState[key] !== false;
    group.classList.toggle('is-open', open);
    btn?.setAttribute('aria-expanded', open ? 'true' : 'false');
    btn?.addEventListener('click', () => {
      group.classList.toggle('is-open');
      const isOpen = group.classList.contains('is-open');
      groupState[key] = isOpen;
      btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      saveGroups();
    });
  });

  const setMobile = (open) => {
    sidebar?.classList.toggle('open', open);
    backdrop?.classList.toggle('show', open);
    toggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
  };
  const setDesktopCollapsed = (collapsed) => {
    if (isMobile()) return;
    app?.classList.toggle('nav-collapsed', collapsed);
    document.documentElement.classList.toggle('pre-collapsed', collapsed);
    store.set(KEYS.collapsed, collapsed ? '1' : '0');
  };
  if (!isMobile()) app?.classList.toggle('nav-collapsed', store.get(KEYS.collapsed) === '1');

  if (sidebarScroll) {
    const stored = Number(store.get(KEYS.scroll, sessionStorage) || 0);
    if (stored) sidebarScroll.scrollTop = stored;
    sidebarScroll.addEventListener('scroll', () => store.set(KEYS.scroll, String(sidebarScroll.scrollTop), sessionStorage), { passive: true });
  }
  toggle?.addEventListener('click', () => isMobile() ? setMobile(!sidebar?.classList.contains('open')) : setDesktopCollapsed(!app?.classList.contains('nav-collapsed')));
  closeBtn?.addEventListener('click', () => setMobile(false));
  backdrop?.addEventListener('click', () => setMobile(false));

  /* ----------------- Navigasi halus (tanpa reload penuh) ----------------- */
  const saveWindowScroll = () => store.set(KEYS.pageScroll + window.location.href, String(window.scrollY), sessionStorage);
  const aliases = { 'produk_form.php': 'produk.php', 'produk_from.php': 'produk.php', 'pesanan_detail.php': 'pesanan.php' };

  const enhanceLinks = (root = document) => {
    root.querySelectorAll('[data-nav]').forEach(link => {
      if (link.dataset.enhanced === '1') return;
      link.dataset.enhanced = '1';
      link.addEventListener('click', async (event) => {
        if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target === '_blank') return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin || url.pathname.includes('/logout.php')) return;
        event.preventDefault();
        store.set(KEYS.scroll, String(sidebarScroll?.scrollTop || 0), sessionStorage);
        saveWindowScroll();
        const fromSidebar = !!link.closest('.sidebar');
        if (fromSidebar) clearCtx();                              // modul baru: mulai dari atas
        else if (link.hasAttribute('data-keep-ctx')) rememberCtx('return', link.dataset.rowId); // buka editor: ingat posisi daftar
        const keepScroll = !fromSidebar && url.pathname === location.pathname; // filter/pagination/chip di halaman yang sama
        if (isMobile()) setMobile(false);
        await navigate(url.href, true, { keepScroll });
      });
    });
  };

  const executeIncomingScripts = (root) => {
    root.querySelectorAll('script').forEach(oldScript => {
      const script = document.createElement('script');
      for (const attr of oldScript.attributes) script.setAttribute(attr.name, attr.value);
      script.textContent = oldScript.textContent;
      document.body.appendChild(script);
      script.remove();
    });
  };

  const markActive = (url) => {
    document.querySelectorAll('.nav-item.active').forEach(el => { el.classList.remove('active'); el.removeAttribute('aria-current'); });
    document.querySelectorAll('.nav-current').forEach(el => el.remove());
    const target = new URL(url, location.href);
    const file = target.pathname.split('/').pop() || '';
    const effective = aliases[file] || file;
    const links = [...document.querySelectorAll('.sidebar [data-nav]')];
    const activeLink = links.find(a => new URL(a.href, location.href).href === target.href)
      || links.find(a => { const u = new URL(a.href, location.href); return u.pathname.split('/').pop() === effective && (!u.search || u.search === target.search); });
    if (!activeLink) return;
    activeLink.classList.add('active');
    activeLink.setAttribute('aria-current', 'page');
    const mark = document.createElement('span'); mark.className = 'nav-current'; activeLink.appendChild(mark);
    const group = activeLink.closest('[data-nav-group]');
    if (group && !group.classList.contains('is-open')) {
      group.classList.add('is-open');
      group.querySelector('[data-group-toggle]')?.setAttribute('aria-expanded', 'true');
      groupState[group.dataset.navGroup] = true; saveGroups();
    }
  };

  async function navigate(url, push = false, opts = {}) {
    document.body.classList.add('page-exit');
    try {
      const response = await fetch(url, { headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' });
      if (!response.ok || response.redirected && !response.url.includes('/admin/')) throw new Error('redirect');
      const html = await response.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const incoming = doc.querySelector('#pageContent');
      if (!incoming || !pageContent) throw new Error('Content not found');
      pageContent.innerHTML = incoming.innerHTML;
      document.title = doc.querySelector('title')?.textContent || document.title;
      if (push) history.pushState({ url }, '', url);
      markActive(url);
      executeIncomingScripts(pageContent);
      enhanceLinks(pageContent);
      processFlash(pageContent);
      requestAnimationFrame(() => {
        document.body.classList.remove('page-exit');
        const stored = store.get(KEYS.pageScroll + url, sessionStorage);
        if (push) {
          // Kembali ke daftar dari editor -> pulihkan posisi/baris; pindah modul -> atas; filter di halaman sama -> tetap.
          if (applyCtx(consumeCtx(url, ['return']))) return;
          if (opts.keepScroll) return;
          window.scrollTo({ top: 0, behavior: 'auto' });
        } else {
          window.scrollTo({ top: Math.max(0, Number(stored) || 0), behavior: 'auto' });
        }
      });
    } catch (error) {
      window.location.href = url;
    }
  }

  enhanceLinks();
  processFlash();
  try {
    const navType = performance.getEntriesByType('navigation')[0]?.type;
    if (navType === 'navigate') applyCtx(consumeCtx(location.href, ['return', 'reload']));
  } catch (_) {}
  /* Kesalahan validasi server: arahkan ke field bermasalah (bukan asal di atas). Menang atas pemulihan posisi lama. */
  try {
    const firstErr = document.querySelector('#pageContent .form-error');
    if (firstErr) {
      const grp = firstErr.closest('.form-group') || firstErr.parentElement;
      const field = grp && grp.querySelector('input:not([type=hidden]):not([type=checkbox]),textarea,select');
      if (field) field.setAttribute('aria-invalid', 'true');
      const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      (field || firstErr).scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
      if (field) field.focus({ preventScroll: true });
    }
  } catch (_) {}
  window.addEventListener('popstate', () => navigate(window.location.href, false));
  window.addEventListener('beforeunload', () => { saveWindowScroll(); store.set(KEYS.scroll, String(sidebarScroll?.scrollTop || 0), sessionStorage); });
  window.addEventListener('resize', () => {
    if (isMobile()) { app?.classList.remove('nav-collapsed'); setMobile(false); }
    else app?.classList.toggle('nav-collapsed', store.get(KEYS.collapsed) === '1');
  });
  // Cegah halaman admin lama muncul dari cache back/forward setelah logout.
  window.addEventListener('pageshow', (e) => { if (e.persisted) window.location.reload(); });
})();
