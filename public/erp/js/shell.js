/* Shell: login, DB setup, navigation pane, MDI windows, ribbon, status bar (Office 2010 style) */
App.tabs = [];
App.loginAt = null;
App.version = '2.0.0';

App.boot = async function () {
  App.applyTheme(App.themeName());
  let st;
  try { st = await api('app.status'); } catch (e) { st = { dbReady: false, dbError: e.message }; }
  if (!st.dbReady) return App.showDbSetup(st.dbError);
  if (st.session) { App.session = st.session; return App.showShell(); }
  App.showLogin();
};

// ---------------------------------------------------------------- per-browser preferences (try/catch: storage may be blocked)
const Prefs = {
  get(k, d) { try { const v = localStorage.getItem('qj.' + k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
  set(k, v) { try { localStorage.setItem('qj.' + k, JSON.stringify(v)); } catch (e) { /* ignore */ } }
};

// ---------------------------------------------------------------- themes
// Corporate is the default; the Office 2010 themes reproduce the old desktop application. 'skin' replaces the
// older 'theme' preference so every user starts on the corporate design once.
App.themes = { Corporate: 'corporate', 'Office 2010 Blue': '', 'Office 2010 Silver': 'silver', 'Office 2010 Black': 'black' };
App.themeName = () => { const t = Prefs.get('skin', 'Corporate'); return t in App.themes ? t : 'Corporate'; };
App.applyTheme = function (name) {
  const v = App.themes[name] ?? '';
  const changed = (document.documentElement.getAttribute('data-skin') || '') !== v;
  if (v) document.documentElement.setAttribute('data-skin', v); else document.documentElement.removeAttribute('data-skin');
  Prefs.set('skin', name);
  return changed;
};

App.showDbSetup = async function (error) {
  $('#root').innerHTML = '';
  $('#root').append(h('div.login2', null, h('div.lp', null, App.brandMark(),
    h('div.err', null, 'Database not available'), h('div', { style: { fontSize: '11px', marginTop: '6px' } }, error || 'The database connection is configured on the server (.env).')), h('div.lr')));
};

App.brandMark = () => h('div.brandmark', null, Icons.svg('app', 34), h('div', null, h('div.bm-t', null, 'QAHTAN'), h('div.bm-s', null, 'Jewellery ERP')));

// ---------------------------------------------------------------- login (side panel, as in the desktop app)
App.showLogin = async function () {
  App.closeAllTabs && App.closeAllTabs();
  const [branches, years] = await Promise.all([api('auth.branches').catch(() => []), api('auth.financialYears').catch(() => [])]);
  const lastUser = Prefs.get('lastUser', '');
  const u = h('input', { type: 'text', value: lastUser, autocomplete: 'username' });
  const p = h('input', { type: 'password', autocomplete: 'current-password' });
  const b = h('select', null, h('option', { value: '' }, ''), branches.map(x => h('option', { value: x.id, selected: String(x.id) === String(Prefs.get('lastBranch', '')) }, x.code + ' - ' + x.name)));
  const fy = h('select', null, years.map(x => h('option', { value: x.id, selected: Number(x.is_current) === 1 }, `${x.name} (${fmt.date(x.start_date)} - ${fmt.date(x.end_date)})`)));
  const err = h('div.err.hidden');
  const go = async () => {
    err.classList.add('hidden');
    try {
      App.session = await api('auth.login', { username: u.value, password: p.value, branch_id: b.value || null, fy_id: fy.value || null });
      Prefs.set('lastUser', u.value); Prefs.set('lastBranch', b.value);
      App.loginAt = new Date();
      App.showShell();
      if (App.session.user.must_change_password) Admin.changePassword(true);
    } catch (e) { err.textContent = e.message; err.classList.remove('hidden'); p.select(); }
  };
  [u, p, b, fy].forEach(i => i.addEventListener('keydown', e => { if (e.key === 'Enter') go(); }));
  const fld = (label, ctrl, icon) => [h('label', null, label), h('div.ifield', null, ctrl, h('i', null, Icons.svg(icon, 14)))];
  const root = $('#root'); root.innerHTML = '';
  root.append(h('div.login2', null, h('div.lp', null, App.brandMark(), err,
    fld('Username', u, 'user'), fld('Password', p, 'lock'), fld('Branch Code', b, 'home'), fld('Financial Year', fy, 'calendar'),
    h('button.signin', { onclick: go }, 'Sign In'),
    h('div.links', null, h('a', { href: '#', onclick: e => { e.preventDefault(); App.forgotPassword(u.value); } }, 'Forgot password?'))),
  // brand panel beside the sign-in form (shown by the Corporate theme)
  h('div.lr', null, h('div.hero', null, h('div.hero-mark', null, Icons.svg('diamond', 40)), h('div.hero-t', null, 'Qahtan Jewellery'),
    h('div.hero-s', null, 'Enterprise Resource Planning'),
    h('div.hero-l', null, ['Sales, POS and customers', 'Stock, metal and manufacturing', 'Accounts, VAT and reporting'].map(t => h('div', null, Icons.svg('approve', 16), t)))))));
  setTimeout(() => (lastUser ? p : u).focus(), 50);
};

App.forgotPassword = async function (username) {
  const user = await UI.prompt('Password recovery', 'Username', { value: username });
  if (!user) return;
  let q; try { q = await api('auth.recoveryQuestion', user); } catch (e) { return UI.toast(e.message, 'error'); }
  const a = UI.input(), np = h('input', { type: 'password' });
  UI.modal({ title: 'Password recovery', width: 420, body: h('div.col', null, h('div', null, h('b', null, 'Security question: '), q), UI.field('Your answer', a), UI.field('New password', np)),
    buttons: [{ label: 'Cancel' }, { label: 'Reset password', cls: 'primary', onClick: async () => { try { await api('auth.recoverPassword', { username: user, answer: a.value, new_password: np.value }); UI.toast('Password changed - please log in', 'ok'); } catch (e) { UI.toast(e.message, 'error'); return false; } } }] });
};

// ---------------------------------------------------------------- shell
App.showShell = function () {
  const s = App.session;
  App.tabs = [];
  const root = $('#root'); root.innerHTML = '';
  const fyText = s.fy ? `Financial Year ${s.fy.name} (${fmt.date(s.fy.start_date)} - ${fmt.date(s.fy.end_date)})` : '';
  const branchSel = h('select', { title: 'Switch branch', onchange: async e => { const r = await apiT('auth.switchBranch', Number(e.target.value)); if (r) { App.session = r; Refs.clear(); App.closeAllTabs(); App.showShell(); UI.toast('Switched to ' + r.branch.name, 'ok'); } else e.target.value = s.branch.id; } },
    s.branches.map(b => h('option', { value: b.id, selected: b.id === s.branch.id }, b.code)));
  const search = h('input', { type: 'search', placeholder: 'Code / barcode / certificate (F3)', onkeydown: e => { if (e.key === 'Enter' && e.target.value.trim()) { Products.enquiry(e.target.value.trim()); e.target.value = ''; } } });
  const titlebar = h('div.titlebar', null, Icons.svg('app', 16),
    h('span', null, 'Qahtan Jewellery ERP'), h('span', null, '-'),
    h('span', null, `Branch : ${s.branch.code} [${s.company ? s.company.name : ''}] ${fyText}`), h('span.tb-sep'), h('span', null, 'Version ' + App.version),
    h('div.tb-right', null, search, s.branches.length > 1 ? branchSel : null,
      h('button.btn.tb-btn', { onclick: async () => { if (await UI.confirm('Log out?')) { await apiT('auth.logout'); App.session = null; Refs.clear(); App.showLogin(); } } }, 'Log Out')));
  const nav = Nav.build();
  const mdi = h('div.mdi', { id: 'mdi' });
  const winbar = h('div.winbar', { id: 'winbar' });
  const workspace = h('div.workspace', null, mdi, winbar);
  const logged = (App.loginAt || (s.loginAt ? new Date(s.loginAt) : new Date())).toLocaleTimeString('en-US');
  const status = h('div.statusbar', null,
    h('span', null, Icons.svg('building', 13), 'Company : ', h('b', null, s.company ? s.company.name : '')),
    h('span.grow', null, h('a', { onclick: () => Nav.support() }, 'Need Help? Click here for Support')),
    h('span', null, Icons.svg('computer', 13), 'PC Name : ', h('b', null, s.pcName || '')),
    h('span', null, Icons.svg('user', 13), 'User : ', h('b', null, s.user.username.toUpperCase())),
    h('span', null, Icons.svg('clock', 13), 'Logged Time : ', h('b', null, logged)));
  const shell = h('div.shell' + (Prefs.get('navCollapsed', false) ? '.collapsed' : ''), null, titlebar, nav, workspace, status);
  root.append(shell);
  TaxData.load();
  if (can('dashboard.view')) Dashboard.open();
};

// ---------------------------------------------------------------- MDI windows (keeps the old tab API: openTab/setTitle/close/dirty/onActivate/onClose)
App.openTab = function (key, title, build, opts = {}) {
  const existing = App.tabs.find(t => t.key === key);
  if (existing) { App.activate(existing); return existing; }
  const view = h('div.view');
  const tab = { key, title, view, icon: opts.icon || 'window' };
  const titleEl = h('span.wt', null, title);
  const btnMin = h('button.wbtn', { title: 'Minimize', onclick: e => { e.stopPropagation(); App.minimize(tab); } }, '_');
  const btnMax = h('button.wbtn', { title: 'Restore', onclick: e => { e.stopPropagation(); App.toggleMax(tab); } }, '❐');
  const head = h('div.win-h', { ondblclick: () => App.toggleMax(tab) }, Icons.svg(tab.icon, 15), titleEl, btnMin, btnMax,
    h('button.wbtn.x', { title: 'Close', onclick: e => { e.stopPropagation(); App.closeTab(tab); } }, '✕'));
  const body = h('div.win-b', null, view);
  const rs = h('div.win-rs');
  const win = h('div.win.max', { onmousedown: () => { if (App.active !== tab) App.activate(tab); } }, head, body, rs);
  tab.win = win; tab.btnMax = btnMax;
  tab.tabEl = h('div.wb', { title, onclick: () => App.activate(tab), onauxclick: e => { if (e.button === 1) App.closeTab(tab); } }, h('span', null, title), h('b', { onclick: e => { e.stopPropagation(); App.closeTab(tab); } }, '×'));
  // a window opened from the menu keeps the menu caption (e.g. "TRADE DEBTOR") instead of the screen's generic title
  tab.setTitle = t => { if (App.captions[key] && !/ - /.test(t)) t = App.captions[key]; tab.title = t; titleEl.textContent = t; tab.tabEl.querySelector('span').textContent = t; tab.tabEl.title = t; };
  tab.setTitle(title);
  tab.close = () => App.closeTab(tab);
  App.dragWin(tab, head, rs);
  $('#mdi').append(win); $('#winbar').append(tab.tabEl);
  App.tabs.push(tab);
  App.activate(tab);
  Ribbonize.watch(tab);
  try { const r = build(view, tab); if (r && r.catch) r.catch(e => { console.error(e); view.append(h('div.banner.bad', null, e.message)); }); }
  catch (e) { console.error(e); view.append(h('div.banner.bad', null, e.message)); }
  return tab;
};
App.activate = function (tab) {
  if (!tab) return;
  App.tabs.forEach(t => { const on = t === tab; t.win.classList.toggle('focused', on); t.tabEl.classList.toggle('active', on); if (t.win.classList.contains('max')) t.win.classList.toggle('active', on); });
  tab.win.classList.remove('min'); tab.tabEl.classList.remove('min');
  tab.win.classList.add('active');
  if (!tab.win.classList.contains('max')) { tab.win.classList.add('shown'); tab.win.style.zIndex = ++App.z; } else tab.win.style.zIndex = ++App.z;
  App.active = tab; tab.tabEl.scrollIntoView({ inline: 'nearest' });
  Nav.mark(tab.key);
  tab.onActivate && tab.onActivate();
};
App.z = 10;
App.captions = {};
App.minimize = function (tab) {
  tab.win.classList.add('min'); tab.tabEl.classList.add('min'); tab.tabEl.classList.remove('active');
  const next = App.tabs.filter(t => t !== tab && !t.win.classList.contains('min')).pop();
  if (next) App.activate(next); else App.active = null;
};
App.toggleMax = function (tab) {
  const w = tab.win, mdi = $('#mdi');
  if (w.classList.contains('max')) {
    const W = mdi.clientWidth, H = mdi.clientHeight;
    const n = App.tabs.filter(t => !t.win.classList.contains('max')).length;
    Object.assign(w.style, { left: (20 + n * 22) % Math.max(40, W / 3) + 'px', top: (12 + n * 22) % Math.max(40, H / 3) + 'px', width: Math.round(W * 0.8) + 'px', height: Math.round(H * 0.85) + 'px' });
    w.classList.remove('max'); w.classList.add('shown'); tab.btnMax.textContent = '☐'; tab.btnMax.title = 'Maximize';
  } else {
    w.classList.add('max'); w.style.left = w.style.top = w.style.width = w.style.height = ''; tab.btnMax.textContent = '❐'; tab.btnMax.title = 'Restore';
  }
  App.activate(tab);
};
App.dragWin = function (tab, head, rs) {
  const drag = (e, mode) => {
    if (tab.win.classList.contains('max') || e.button !== 0 || e.target.closest('.wbtn')) return;
    e.preventDefault();
    const w = tab.win, sx = e.clientX, sy = e.clientY, r = { l: w.offsetLeft, t: w.offsetTop, w: w.offsetWidth, h: w.offsetHeight };
    const move = ev => {
      const dx = ev.clientX - sx, dy = ev.clientY - sy;
      if (mode === 'move') { w.style.left = Math.max(-r.w + 80, r.l + dx) + 'px'; w.style.top = Math.max(0, r.t + dy) + 'px'; }
      else { w.style.width = Math.max(320, r.w + dx) + 'px'; w.style.height = Math.max(160, r.h + dy) + 'px'; }
    };
    const up = () => { document.removeEventListener('mousemove', move); document.removeEventListener('mouseup', up); };
    document.addEventListener('mousemove', move); document.addEventListener('mouseup', up);
  };
  head.addEventListener('mousedown', e => drag(e, 'move'));
  rs.addEventListener('mousedown', e => drag(e, 'size'));
};
App.closeTab = function (tab) {
  if (tab.dirty && !confirm('Discard unsaved changes in "' + tab.title + '"?')) return;
  const i = App.tabs.indexOf(tab);
  if (i < 0) return;
  tab.tabEl.remove(); tab.win.remove(); App.tabs.splice(i, 1);
  tab.onClose && tab.onClose();
  if (App.active === tab) {
    App.active = null;
    const next = App.tabs.filter(t => !t.win.classList.contains('min')).sort((a, b) => Number(b.win.style.zIndex) - Number(a.win.style.zIndex))[0];
    if (next) App.activate(next); else Nav.mark(null);
  }
};
App.closeAllTabs = function () { (App.tabs || []).slice().forEach(t => { t.dirty = false; App.closeTab(t); }); };
App.uid = () => Math.random().toString(36).slice(2, 9);

// ---------------------------------------------------------------- ribbon
/* UI.ribbon({ tabs: [{ name: 'Home', groups: [[{ label, icon, onClick, disabled, title }]] }], flat: bool })
   Returns the ribbon element; ribbon.btn(label) finds a button, ribbon.enable(label, on) toggles it. */
UI.ribbon = function ({ tabs, flat }) {
  const el = h('div.ribbon' + (flat ? '.flat' : ''));
  const body = h('div.ribbon-body');
  const btns = {};
  const show = (t) => {
    body.innerHTML = '';
    for (const grp of t.groups) {
      const g = h('div.rgroup');
      for (const b of grp.filter(Boolean)) {
        const bt = h('button.rbtn', { title: b.title || b.label, disabled: b.disabled, onclick: () => b.onClick && b.onClick() }, Icons.svg(b.icon || Icons.forLabel(b.label) || 'window', flat ? 24 : 32), h('span', null, b.label));
        btns[b.label] = bt;
        g.append(bt);
      }
      body.append(g);
    }
  };
  if (!flat) {
    const strip = h('div.ribbon-tabs', null, h('div.app-tab', { title: 'Application menu' }, '▤'));
    tabs.forEach((t, i) => {
      const te = h('div.rtab' + (i === 0 ? '.active' : ''), { onclick: () => { strip.querySelectorAll('.rtab').forEach(x => x.classList.remove('active')); te.classList.add('active'); show(t); el.classList.remove('collapsed'); } }, t.name);
      strip.append(te);
    });
    strip.append(h('span.rcollapse', { title: 'Minimize the ribbon', onclick: () => el.classList.toggle('collapsed') }, '⌃'));
    el.append(strip);
  }
  el.append(body);
  show(tabs[0]);
  el.btn = l => btns[l];
  el.enable = (l, on) => { if (btns[l]) btns[l].disabled = !on; };
  return el;
};
/* Standard Home ribbon of entry windows. handlers: { new, edit, delete, refresh, search, first, prev, next, last, print, certificate, audit, post, attach, log, copy, exit } */
UI.entryRibbon = function (handlers, { settings } = {}) {
  const b = (label, icon, key) => handlers[key] === undefined ? null : { label, icon, onClick: handlers[key] || null, disabled: !handlers[key] };
  const groups = [[b('New', 'new', 'new'), b('Edit', 'edit', 'edit'), b('Delete', 'delete', 'delete'), b('Refresh', 'refresh', 'refresh')],
    [b('Search', 'search', 'search'), b('First', 'first', 'first'), b('Previous', 'prev', 'prev'), b('Next', 'next', 'next'), b('Last', 'last', 'last')],
    [b('Print', 'print', 'print'), b('Certificate Print', 'certificate', 'certificate')],
    [b('Audit Trial', 'audit', 'audit'), b('Post', 'post', 'post')],
    [b('Attachment', 'attach', 'attach'), b('Log', 'log', 'log'), b('Copy', 'copy', 'copy')],
    [b('Exit', 'exit', 'exit')]].map(g => g.filter(Boolean)).filter(g => g.length);
  return UI.ribbon({ tabs: [{ name: 'Home', groups }, { name: 'Settings', groups: [[{ label: 'Grid Setting', icon: 'layout', onClick: settings || (() => UI.toast('Grid settings: drag column headers to the group panel to group; use the filter row to filter.', 'info')) }]] }] });
};
UI.modeBar = (mode, desc) => { const m = h('span', null, 'Mode := ' + (mode || '')); const d = h('span', null, desc || 'Field Description'); const el = h('div.mode-bar', null, m, d); el.set = (a, b) => { m.textContent = 'Mode := ' + (a || ''); if (b !== undefined) d.textContent = b; }; return el; };

/* Turns a screen's ".page-h .actions" buttons into a flat Office-style toolbar with icons and adds Exit.
   Screens keep building their pages as before; this runs whenever a .page-h appears in a window. */
const Ribbonize = {
  watch(tab) {
    const run = () => tab.view.querySelectorAll('.page-h:not(.ribbonized)').forEach(ph => this.apply(ph, tab));
    new MutationObserver(run).observe(tab.view, { childList: true, subtree: true });
  },
  apply(ph, tab) {
    ph.classList.add('ribbonized');
    const actions = ph.querySelector(':scope > .actions');
    const group = [];
    if (actions) [...actions.children].forEach(b => {
      if (b.tagName !== 'BUTTON') return;
      const label = b.textContent.replace(/[+↻✔↩▶☰]/g, '').replace(/\s*\(F\d+\)/, '').trim() || 'Refresh';
      b.className = 'rbtn'; b.textContent = '';
      b.append(Icons.svg(Icons.forLabel(label) || 'window', 24), h('span', null, label));
      group.push(b);
    });
    const rb = h('div.ribbon.flat', null, h('div.ribbon-body', null, group.length ? h('div.rgroup', null, group) : null,
      h('div.rgroup', null, h('button.rbtn', { onclick: () => tab.close() }, Icons.svg('exit', 24), h('span', null, 'Exit')))));
    const tools = h('div.page-tools');
    [...ph.children].forEach(c => { if (c !== actions && c.tagName !== 'H2') tools.append(c); });
    if (actions) actions.remove();
    ph.prepend(rb); ph.append(tools);
  }
};

// ---------------------------------------------------------------- tax data cache for live preview
const TaxData = {
  data: null,
  async load() {
    try { this.data = await api('tax.data'); App.voucherTypes = await api('vouchers.types'); } catch (e) { /* ignore */ }
    try { App.settings = await api('settings.get'); } catch (e) { App.settings = {}; }
  }
};

// keyboard shortcuts
document.addEventListener('keydown', e => {
  if (!App.session) return;
  const k = (e.ctrlKey ? 'Ctrl+' : '') + e.key.toUpperCase();
  const map = { 'F2': () => can('pos.use') && POS.open(), 'F3': () => Products.enquiry(), 'CTRL+I': () => Vouchers.edit('REC'), 'CTRL+Y': () => Vouchers.edit('PAY'),
    'CTRL+H': () => Vouchers.edit('PUR'), 'F1': () => Vouchers.edit('PCV'), 'CTRL+W': () => App.active && App.closeTab(App.active) };
  if (App.active && App.active.onKey) { App.active.onKey(e); if (e.defaultPrevented) return; }
  if (map[k]) { e.preventDefault(); map[k](); }
});
