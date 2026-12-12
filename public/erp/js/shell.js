/* Shell: login, DB setup, menu, tabs, status bar */
App.tabs = [];
App.loginAt = null;

App.boot = async function () {
  let st;
  try { st = await api('app.status'); } catch (e) { st = { dbReady: false, dbError: e.message }; }
  if (!st.dbReady) return App.showDbSetup(st.dbError);
  if (st.session) { App.session = st.session; return App.showShell(); }
  App.showLogin();
};

App.showDbSetup = async function (error) {
  if (window.qj.web) { $('#root').innerHTML = ''; $('#root').append(h('div.empty-state', null, h('h2', null, 'Database not available'), h('p', null, error || 'The database connection is configured on the server (.env).'))); return; }
  const cfg = await api('db.getConfig').catch(() => ({}));
  const f = UI.form([{ name: 'host', label: 'MySQL Host', required: true }, { name: 'port', label: 'Port', type: 'number' }, { name: 'user', label: 'User', required: true },
    { name: 'password', label: 'Password', type: 'password' }, { name: 'database', label: 'Database', required: true }], cfg, { cols: 1 });
  const err = h('div.err', null, error || '');
  if (!error) err.classList.add('hidden');
  const root = $('#root'); root.innerHTML = '';
  root.append(h('div.login-wrap', null, artPanel(), h('div.login-panel', null, h('div.login-card', null,
    h('h2', null, 'Database Connection'), h('div.muted', null, 'Connect to the central MySQL server. The database and tables are created automatically.'), err, f.el,
    h('div.flex', null,
      h('button.btn', { onclick: async () => { try { await api('db.test', f.get()); UI.toast('Connection successful', 'ok'); } catch (e) { UI.toast(e.message, 'error'); } } }, 'Test'),
      h('button.btn.primary.grow', { onclick: async () => { try { await api('db.saveConfig', f.get()); UI.toast('Connected - database ready', 'ok'); App.boot(); } catch (e) { err.textContent = e.message; err.classList.remove('hidden'); } } }, 'Save & Connect'))))));
};

function artPanel() {
  return h('div.login-art', null, h('div', null,
    h('div.brand', null, 'QAHTAN ', h('span', null, 'JEWELLERY'), ' ERP'),
    h('div.tag', null, 'Integrated jewellery trading & manufacturing system — inventory by code, metal by purity, POS, manufacturing, UAE VAT and accounting in one place.'),
    h('ul', null, h('li', null, 'Divisions D · M · W · C · L · X with full code life-cycle'), h('li', null, 'Metal stock by purity & form, fixing register'),
      h('li', null, 'UAE VAT engine: Standard, Zero, Exempt, RCM, Import'), h('li', null, 'Multi-branch, multi-currency, audit trail'))),
    h('div.muted', { style: { color: '#8ea0bf' } }, window.qj.web ? 'Version 1.0 · Web' : 'Version 1.0 · Desktop'), h('div.gem'));
}

App.showLogin = async function () {
  App.closeAllTabs && App.closeAllTabs();
  const branches = await api('auth.branches').catch(() => []);
  const u = UI.input({ placeholder: 'Username', autofocus: true }), p = h('input', { type: 'password', placeholder: 'Password' });
  const b = h('select', null, h('option', { value: '' }, 'Default branch'), branches.map(x => h('option', { value: x.id }, `${x.code} - ${x.name}`)));
  const err = h('div.err.hidden');
  const go = async () => {
    err.classList.add('hidden');
    try {
      App.session = await api('auth.login', { username: u.value, password: p.value, branch_id: b.value || null });
      App.loginAt = new Date();
      App.showShell();
      if (App.session.user.must_change_password) Admin.changePassword(true);
    } catch (e) { err.textContent = e.message; err.classList.remove('hidden'); p.select(); }
  };
  [u, p].forEach(i => i.addEventListener('keydown', e => { if (e.key === 'Enter') go(); }));
  const root = $('#root'); root.innerHTML = '';
  root.append(h('div.login-wrap', null, artPanel(), h('div.login-panel', null, h('div.login-card', null,
    h('h2', null, 'Sign in'), h('div.muted', null, 'Use your ERP user account'), err,
    UI.field('Username', u), UI.field('Password', p), UI.field('Branch', b),
    h('button.btn.primary.lg', { onclick: go }, 'Login'),
    h('div.flex', null, h('a', { href: '#', onclick: e => { e.preventDefault(); App.forgotPassword(u.value); } }, 'Forgot password?'),
      window.qj.web ? null : h('a', { href: '#', style: { marginLeft: 'auto' }, onclick: e => { e.preventDefault(); App.showDbSetup(); } }, 'Database settings'))))));
  setTimeout(() => u.focus(), 50);
};

App.forgotPassword = async function (username) {
  const user = await UI.prompt('Password recovery', 'Username', { value: username });
  if (!user) return;
  let q; try { q = await api('auth.recoveryQuestion', user); } catch (e) { return UI.toast(e.message, 'error'); }
  const a = UI.input(), np = h('input', { type: 'password' });
  UI.modal({ title: 'Password recovery', width: 420, body: h('div.col', null, h('div', null, h('b', null, 'Security question: '), q), UI.field('Your answer', a), UI.field('New password', np)),
    buttons: [{ label: 'Cancel' }, { label: 'Reset password', cls: 'primary', onClick: async () => { try { await api('auth.recoverPassword', { username: user, answer: a.value, new_password: np.value }); UI.toast('Password changed - please log in', 'ok'); } catch (e) { UI.toast(e.message, 'error'); return false; } } }] });
};

// ---------------------------------------------------------------- menu
function V(code, label) { return { label: label || null, voucher: code }; }
App.menu = () => [
  { title: 'Dashboard', icon: '◆', items: [{ label: 'Dashboard', perm: 'dashboard.view', open: () => Dashboard.open() }] },
  { title: 'Master', icon: '▣', items: [
    { sub: 'Organisation' }, { label: 'Company', crud: 'companies' }, { label: 'Branches', crud: 'branches' }, { label: 'Stock Locations', crud: 'locations' }, { label: 'Financial Years', perm: 'master.view', open: () => Admin.financialYears() },
    { sub: 'Accounts & Parties' }, { label: 'Chart of Accounts', crud: 'accounts' }, { label: 'Customers', crud: 'customers' }, { label: 'Suppliers', crud: 'suppliers' }, { label: 'Goldsmiths & Setters', crud: 'workers' },
    { label: 'Cost Centres', crud: 'cost_centres' }, { label: 'Currencies & Rates', crud: 'currencies' }, { label: 'Payment Methods', crud: 'payment_methods' },
    { sub: 'Metal & Products' }, { label: 'Metal Types & Rates', crud: 'metal_types' }, { label: 'Metal Purities', crud: 'metal_purities' }, { label: 'Services (Division X)', crud: 'services' },
    { label: 'Lists (Category, Brand, Grading…)', crud: 'lookups' }, { label: 'Custom Product Fields', crud: 'custom_fields' }] },
  { title: 'Catalogue', icon: '◈', items: [
    { label: 'Jewellery (D)', perm: 'products.view', open: () => Products.list('D') }, { label: 'Manufactured (M)', perm: 'products.view', open: () => Products.list('M') },
    { label: 'Watches (W)', perm: 'products.view', open: () => Products.list('W') }, { label: 'Color Stones (C)', perm: 'products.view', open: () => Products.list('C') },
    { label: 'Diamonds / Loose Stones (L)', perm: 'products.view', open: () => Products.list('L') }, { label: 'Catalogue Viewer', perm: 'products.view', open: () => Products.viewer() },
    { label: 'Code Status Enquiry', perm: 'products.view', open: () => Products.enquiry(), sc: 'F3' }, { label: 'Barcode / Tag Printing', perm: 'products.view', open: () => Products.labels() }] },
  { title: 'Sales', icon: '◉', items: [
    { label: 'Point of Sale (POS)', perm: 'pos.use', open: () => POS.open(), sc: 'F2' }, { sub: 'Tax Invoices' }, V('SAL'), V('SRT'), V('RSL'), V('BRC'), V('BRR'),
    { sub: 'Export & Other' }, V('EXS'), V('EXR'), V('OSS'), V('OSR'), V('PRF'), { sub: 'Consignment' }, V('CNS'), V('CNR')] },
  { title: 'Purchases', icon: '◍', items: [V('PUR'), V('SHP'), V('PRT'), { sub: 'Import / Out of scope' }, V('IMP'), V('IMR'), V('OSP'), V('OPR'), { sub: 'Consignment In' }, V('CPU'), V('CPR')] },
  { title: 'Branch Transfer', icon: '⇄', items: [V('BTO'), { label: 'Pending Receipts at my Branch', perm: 'transfers.view', open: () => Vouchers.list('BTO', { incoming: true }) }, V('BTI', 'Transfer Receipts (BTI)'), V('BTR')] },
  { title: 'Accounts', icon: '▤', items: [
    { sub: 'Receipts & Payments' }, V('REC'), V('PAY'), V('PCV'), { sub: 'Journals & Notes' }, V('JV'), V('CRN'), V('DBN'),
    { sub: 'Cheques' }, { label: 'Post Dated Cheques', perm: 'accounting.view', open: () => Admin.pdc() },
    { sub: 'Opening Balances' }, V('AOB'), V('OPM'), V('OPS', 'Opening Stock (Codes)'),
    { sub: 'Control' }, { label: 'Approvals Pending', perm: 'approve.vouchers', open: () => Vouchers.approvals() }, { label: 'All Documents', perm: 'accounting.view', open: () => Vouchers.list(null) }] },
  { title: 'Metal & Stock', icon: '◒', items: [V('MRC'), V('MPY'), { sub: 'Gold Fixing' }, V('FXP'), V('FXS'), { label: 'Fixing Register', perm: 'reports.financial', open: () => Reports.open('fixing_register') },
    { sub: 'Stock Control' }, V('SAJ'), { label: 'Stock Verification', perm: 'inventory.create', open: () => Products.verification() }] },
  { title: 'Manufacturing', icon: '⚒', items: [{ label: 'Job Cards', perm: 'manufacturing.view', open: () => Mfg.list() }, { label: 'New Job Card', perm: 'manufacturing.create', open: () => Mfg.edit() },
    { label: 'Dismantling', perm: 'manufacturing.dismantle', open: () => Mfg.dismantle() }, { label: 'Dismantling Register', perm: 'reports.manufacturing', open: () => Reports.open('dismantle_register') }] },
  { title: 'Reports', icon: '▥', items: [{ label: 'All Reports', open: () => Reports.catalogue() }, { sub: 'Frequently used' },
    { label: 'Statement of Account', perm: 'reports.financial', open: () => Reports.open('soa') }, { label: 'Trial Balance', perm: 'reports.financial', open: () => Reports.open('trial_balance') },
    { label: 'Profit & Loss', perm: 'reports.financial', open: () => Reports.open('profit_loss') }, { label: 'Balance Sheet', perm: 'reports.financial', open: () => Reports.open('balance_sheet') },
    { label: 'Sales Analysis', perm: 'reports.sales', open: () => Reports.open('sales_register') }, { label: 'VAT Return Summary', perm: 'reports.vat', open: () => Reports.open('vat_return') },
    { label: 'Current Stock', perm: 'reports.inventory', open: () => Reports.open('current_stock') }, { label: 'Metal Stock', perm: 'reports.inventory', open: () => Reports.open('metal_stock') }] },
  { title: 'HR', icon: '☺', items: [{ label: 'Employees / Salespersons', crud: 'employees' }] },
  { title: 'Utilities', icon: '⚙', items: [
    { sub: 'Security' }, { label: 'Users', crud: 'users' }, { label: 'Roles & Permissions', perm: 'roles.manage', open: () => Admin.roles() }, { label: 'Audit Trail', perm: 'audit.view', open: () => Admin.audit() },
    { label: 'Change My Password', open: () => Admin.changePassword() },
    { sub: 'Configuration' }, { label: 'System Settings', perm: 'settings.manage', open: () => Admin.settings() }, { label: 'Voucher Types & Numbering', crud: 'voucher_types' },
    { label: 'VAT Categories', crud: 'tax_categories' }, { label: 'VAT Rules Engine', crud: 'tax_rules' },
    { sub: 'Data' }, { label: 'Import (Excel / CSV)', perm: 'import.data', open: () => Admin.importer() }, { label: 'Backup & Restore', perm: 'backup.manage', open: () => Admin.backup() },
    { label: 'Year End Closing', perm: 'fy.manage', open: () => Admin.financialYears() }, { label: 'UAE e-Invoicing', open: () => Admin.einvoice() }] }
];

App.quick = () => [
  ['POS', '◉', () => POS.open(), 'pos.use'], ['Code Enquiry', '⌕', () => Products.enquiry(), 'products.view'], ['VAT Sale', '＋', () => Vouchers.edit('SAL'), 'sales.create'],
  ['Purchase', '＋', () => Vouchers.edit('PUR'), 'purchases.create'], ['Receipt', '↓', () => Vouchers.edit('REC'), 'accounting.create'], ['Payment', '↑', () => Vouchers.edit('PAY'), 'accounting.create'],
  ['Job Card', '⚒', () => Mfg.edit(), 'manufacturing.create'], ['SOA', '▤', () => Reports.open('soa'), 'reports.financial']
];

App.showShell = function () {
  const s = App.session;
  App.tabs = [];
  const root = $('#root'); root.innerHTML = '';
  const branchSel = h('select', { title: 'Switch branch', onchange: async e => { const r = await apiT('auth.switchBranch', Number(e.target.value)); if (r) { App.session = r; Refs.clear(); App.closeAllTabs(); App.showShell(); UI.toast('Switched to ' + r.branch.name, 'ok'); } } },
    s.branches.map(b => h('option', { value: b.id, selected: b.id === s.branch.id }, `${b.code} - ${b.name}`)));
  const search = UI.input({ placeholder: 'Search code / barcode / certificate…  (F3)', onkeydown: e => { if (e.key === 'Enter' && e.target.value.trim()) { Products.enquiry(e.target.value.trim()); e.target.value = ''; } } });
  const sidebar = h('div.sidebar');
  const qa = h('div.qa');
  App.quick().filter(q => can(q[3])).forEach(q => qa.append(h('div', { onclick: q[2] }, h('span', { style: { color: 'var(--gold)' } }, q[1]), q[0])));
  sidebar.append(h('div.quick', null, h('h4', null, 'Quick Access'), qa));
  for (const g of App.menu()) {
    const items = h('div.items');
    let count = 0, pendingSub = null;
    for (const it of g.items) {
      if (it.sub) { pendingSub = h('div.sub', null, it.sub); continue; }
      const resolved = App.resolveItem(it);
      if (!resolved) continue;
      if (pendingSub) { items.append(pendingSub); pendingSub = null; }
      items.append(h('div.item', { onclick: resolved.open, title: resolved.label }, resolved.label, it.sc ? h('span.sc', null, it.sc) : null));
      count++;
    }
    if (!count) continue;
    const grp = h('div.grp' + (g.title === 'Sales' ? '.open' : ''), null, h('div.grp-h', { onclick: () => grp.classList.toggle('open') }, h('span.ico', null, g.icon), g.title, h('span.arr', null, '▶')), items);
    sidebar.append(grp);
  }
  const shell = h('div.shell', null,
    h('div.topbar', null,
      h('button.btn.icon', { title: 'Toggle menu', onclick: () => shell.classList.toggle('collapsed') }, '☰'),
      h('div.logo', null, 'QAHTAN ', h('span', null, 'ERP')),
      h('span.pill', null, s.company ? s.company.name : ''), branchSel,
      h('span.pill', null, 'FY ', s.fy ? `${s.fy.name} (${fmt.date(s.fy.start_date)} – ${fmt.date(s.fy.end_date)})` : '-'),
      h('div.search', { style: { marginLeft: 'auto' } }, search),
      h('span.pill', null, '👤 ', s.user.full_name || s.user.username, ' · ', s.user.role_name),
      h('button.btn', { onclick: async () => { if (await UI.confirm('Log out?')) { await apiT('auth.logout'); App.session = null; Refs.clear(); App.showLogin(); } } }, 'Logout')),
    sidebar,
    h('div.main', null, h('div.tabs', { id: 'tabs' }), h('div.views', { id: 'views' })),
    h('div.statusbar', null, h('span', null, '🏢 Company: ', h('b', null, s.company ? s.company.name : '')), h('span', null, 'Branch: ', h('b', null, s.branch.code)),
      h('span', null, '💻 PC: ', h('b', null, s.pcName)), h('span', null, 'User: ', h('b', null, s.user.username.toUpperCase())),
      h('span', null, 'Logged: ', h('b', null, (App.loginAt || new Date()).toLocaleTimeString())), h('span', { style: { marginLeft: 'auto' } }, h('b', null, new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })))));
  root.append(shell);
  TaxData.load();
  if (can('dashboard.view')) Dashboard.open(); else App.openTab('welcome', 'Welcome', el => el.append(h('div.empty-state', null, h('h2', null, 'Welcome, ' + (s.user.full_name || s.user.username)), h('p', null, 'Use the menu on the left to begin.'))));
};

App.resolveItem = function (it) {
  if (it.voucher) {
    const vt = (App.voucherTypes || []).find(v => v.code === it.voucher);
    const cat = vt ? vt.category : null;
    const perm = Vouchers.permFor(cat) + '.view';
    if (!can(perm) && !can(Vouchers.permFor(cat) + '.create')) return null;
    if (it.voucher === 'OPS') return { label: it.label, open: () => Products.list('D', { status: 'draft', hint: 'Select draft codes and use "Add to Opening Stock"' }) };
    return { label: it.label || (vt ? vt.name : it.voucher), open: () => Vouchers.list(it.voucher) };
  }
  if (it.crud) {
    const perms = { companies: 'master.view', branches: 'master.view', users: 'users.manage', roles: 'roles.manage', employees: 'hr.view', tax_rules: 'master.view', tax_categories: 'master.view', voucher_types: 'master.view' };
    if (!can(perms[it.crud] || 'master.view')) return null;
    return { label: it.label, open: () => Crud.open(it.crud) };
  }
  if (it.perm && !can(it.perm)) return null;
  return it;
};

// ---------------------------------------------------------------- tabs
App.openTab = function (key, title, build) {
  const existing = App.tabs.find(t => t.key === key);
  if (existing) { App.activate(existing); return existing; }
  const view = h('div.view');
  const tab = { key, title, view };
  tab.tabEl = h('div.tab', { title, onclick: () => App.activate(tab), onauxclick: e => { if (e.button === 1) App.closeTab(tab); } }, h('span.t', null, title), h('button.x', { onclick: e => { e.stopPropagation(); App.closeTab(tab); } }, '×'));
  tab.setTitle = t => { tab.title = t; tab.tabEl.querySelector('.t').textContent = t; tab.tabEl.title = t; };
  tab.close = () => App.closeTab(tab);
  $('#tabs').append(tab.tabEl); $('#views').append(view);
  App.tabs.push(tab);
  App.activate(tab);
  try { const r = build(view, tab); if (r && r.catch) r.catch(e => { console.error(e); view.append(h('div.banner.bad', null, e.message)); }); }
  catch (e) { console.error(e); view.append(h('div.banner.bad', null, e.message)); }
  return tab;
};
App.activate = function (tab) {
  App.tabs.forEach(t => { t.view.classList.toggle('active', t === tab); t.tabEl.classList.toggle('active', t === tab); });
  App.active = tab; tab.tabEl.scrollIntoView({ inline: 'nearest' });
  tab.onActivate && tab.onActivate();
};
App.closeTab = function (tab) {
  if (tab.dirty && !confirm('Discard unsaved changes in "' + tab.title + '"?')) return;
  const i = App.tabs.indexOf(tab);
  tab.tabEl.remove(); tab.view.remove(); App.tabs.splice(i, 1);
  tab.onClose && tab.onClose();
  if (App.active === tab && App.tabs.length) App.activate(App.tabs[Math.max(0, i - 1)]);
};
App.closeAllTabs = function () { (App.tabs || []).slice().forEach(t => { t.dirty = false; App.closeTab(t); }); };
App.uid = () => Math.random().toString(36).slice(2, 9);

// ---------------------------------------------------------------- tax data cache for live preview
const TaxData = {
  data: null,
  async load() {
    try { this.data = await api('tax.data'); App.voucherTypes = await api('vouchers.types'); } catch (e) { /* ignore */ }
    try { App.settings = await api('settings.get'); } catch (e) { App.settings = {}; }
  }
};

// keyboard shortcuts (Suntech-like)
document.addEventListener('keydown', e => {
  if (!App.session) return;
  const k = (e.ctrlKey ? 'Ctrl+' : '') + e.key.toUpperCase();
  const map = { 'F2': () => can('pos.use') && POS.open(), 'F3': () => Products.enquiry(), 'CTRL+I': () => Vouchers.edit('REC'), 'CTRL+Y': () => Vouchers.edit('PAY'),
    'CTRL+H': () => Vouchers.edit('PUR'), 'F1': () => Vouchers.edit('PCV'), 'CTRL+W': () => App.active && App.closeTab(App.active) };
  if (map[k]) { e.preventDefault(); map[k](); }
});
