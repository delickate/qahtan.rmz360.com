/* Navigation pane: accordion groups + Quick Access list, laid out like the desktop application.
   Every menu entry is one of:
     C(entity, label)   generic master list (crud)
     V(code, label)     voucher list of a voucher type
     R(report, label)   report
     F(label, fn, perm) custom screen
     P(label, alt)      screen not built yet - opens a placeholder that offers the closest existing screen
     '-'                separator row (as in the desktop Quick Access list)                                   */
const C = (crud, label) => ({ label, crud });
const V = (voucher, label) => ({ label, voucher });
const R = (report, label, preset) => ({ label, report, preset });
const F = (label, open, perm, icon) => ({ label, open, perm, icon });
const P = (label, alt) => ({ label, pending: true, alt });

const Nav = {
  groups() {
    return [
      { title: 'Master', items: [
        { sub: 'General' }, F('General', () => Masters.general(), 'master.view'), C('locations', 'Location'), C('currencies', 'Currency'), F('Chart Of Accounts', () => Masters.chartOfAccounts(), 'master.view'),
        C('companies', 'Company'), C('branches', 'Branch'), F('Financial Year', () => Admin.financialYears(), 'master.view'), C('cost_centres', 'Cost Centre'),
        { sub: 'Accounts / Parties' }, C('customers', 'TRADE DEBTOR'), C('suppliers', 'TRADE CREDITOR'), C('employees', 'STAFF ADVANCES'), C('workers', 'Worker Master'), C('employees', 'Sales Persons'),
        { sub: 'Stock' }, C('metal_types', 'Metal'), P('Rate Type', 'Metal'), C('metal_purities', 'Karat'), F('Division', () => Masters.divisions(), 'master.view'), C('voucher_types', 'Prefix'),
        P('Design', 'Jewellery'), F('Jewellery', () => Products.list('D'), 'products.view'), F('Loose Stone', () => Products.list('L'), 'products.view'), F('Pearl', () => Products.list('P'), 'products.view'),
        F('Watch', () => Products.list('W'), 'products.view'), F('Color Stone', () => Products.list('C'), 'products.view'), F('Manufactured Items', () => Products.list('M'), 'products.view'),
        P('Consumable'), C('services', 'Service Master'), P('Quality Master', 'General'), C('custom_fields', 'Custom Product Fields'),
        { sub: 'Pricing' }, C('metal_types', 'Daily Rate Master'), C('metal_purities', 'Daily Karat Master'), P('Price List'), P('Price Scheme Master'), P('Additional Amount'),
        { sub: 'Tax & Payment' }, C('tax_categories', 'Vat Master'), C('tax_rules', 'VAT Rules Engine'), C('payment_methods', 'Receipt Modes')] },
      { title: 'Transaction', items: [
        { sub: 'Purchase' }, V('PUR', 'Metal Purchase'), V('FXP', 'Metal Purchase Fixing'), V('PRT', 'Metal Purchase Return'), V('SHP', 'Second Hand Purchase'),
        P('Precious Stone Purchase Return', 'Metal Purchase Return'), V('CPU', 'Precious Stone Consignment Purchase'), V('CPR', 'Precious Stone Consignment Return'),
        P('REPAIR PURCHASE (RPU)', 'Second Hand Purchase'), P('Other Metal Purchase (OMP)', 'Metal Purchase'), V('IMP', 'IMPORT METAL PURCHASE (IMP)'), V('IMR', 'IMPORT METAL PURCHASE RETURN (IMR)'),
        V('OSP', 'OUT OF SCOPE PURCHASE'), V('OPR', 'OUT OF SCOPE PURCHASE RETURN'),
        { sub: 'Sales' }, V('SAL', 'Metal Sales'), V('SRT'), V('RSL'), V('BRC'), V('BRR'), V('EXS'), V('EXR'), V('OSS'), V('OSR'), V('PRF'), V('CNS'), V('CNR'),
        { sub: 'Metal' }, V('MRC'), V('MPY'), V('FXS'), F('Metal Barcode Generation', () => Products.labels(), 'products.view'),
        { sub: 'Branch Transfer' }, V('BTO'), F('Pending Receipts at my Branch', () => Vouchers.list('BTO', { incoming: true }), 'transfers.view'), V('BTI', 'Transfer Receipts (BTI)'), V('BTR'),
        { sub: 'Accounts' }, V('REC', 'Currency Receipt'), V('PAY', 'Currency Payment'), V('PCV'), V('JV'), V('CRN'), V('DBN'), F('Post Dated Cheques', () => Admin.pdc(), 'accounting.view'),
        { sub: 'Opening' }, V('AOB'), V('OPM'), V('OPS', 'Opening Stock (Codes)'),
        { sub: 'Control' }, V('SAJ'), F('Stock Verification', () => Products.verification(), 'inventory.create'), F('Approvals Pending', () => Vouchers.approvals(), 'approve.vouchers'), F('All Documents', () => Vouchers.list(null), 'accounting.view')] },
      { title: 'Metal Manufacture', items: [
        F('Job Card', () => Mfg.list(), 'manufacturing.view'), P('Initial Metal Issue', 'Job Card'), P('Stone Issue', 'Job Card'), P('Stone Return', 'Job Card'), P('Process Transfer', 'Job Card'), P('Final Process', 'Job Card'),
        { sub: 'Reports' }, P('Metal Job Ledger', 'Metal Consumption'), P('Metal Stock Balance (w I p)', 'Metal Stock Balance'), P('Loss Register', 'Metal Consumption'), R('metal_consumption', 'Metal Consumption')] },
      { title: 'Diamond Manufacture', items: [
        { sub: 'Masters' }, P('Design Master (mfg)', 'Jewellery'), P('Process Master'), P('Sequance Master'), P('Stone Pricing Master'), P('Labour Charge Master'),
        { sub: 'Transactions' }, F('Job Card', () => Mfg.list(), 'manufacturing.view'), F('New Job Card', () => Mfg.edit(), 'manufacturing.create'), P('Metal Issue', 'Job Card'), P('Stone Issue', 'Job Card'), P('Metal Return', 'Job Card'),
        P('Stone Return', 'Job Card'), P('Process Transfer', 'Job Card'), P('Production', 'Job Card'), F('Dismantling', () => Mfg.dismantle(), 'manufacturing.dismantle'),
        { sub: 'Reports' }, R('job_register', 'Diamond Job Register'), P('Diamond Job Ledger', 'Diamond Job Register'), P('Customer Wise Product Details', 'Diamond Job Register'), R('worker_summary', 'Worker Performance Analysis'),
        P('Customerwise Stone/labour Costing', 'Diamond Job Register'), P('Diamond Sales Order Register', 'Sales Analysis'), P('Wip Stock Balance (stones)', 'Diamond Consumption'), P('Job Ledger (diamond Jewellery)', 'Diamond Job Register'),
        P('Wip Stock Balance (metal)', 'Metal Consumption'), R('diamond_consumption', 'Diamond Consumption'), R('stone_consumption', 'Color Stone Consumption'), R('dismantle_register', 'Dismantling Register')] },
      { title: 'PoS', items: [
        V('PRF', 'Sales Estimation'), V('POS', 'Point Of Sales'), F('POS Counter (cashier)', () => POS.open(), 'pos.use', 'money'), C('customers', 'P O S Walk In Customers'), V('SRT', 'POINT OF SALES RETURN'),
        P('Pos Purchase Auto', 'Second Hand Purchase'), P('Gold Exchange', 'Second Hand Purchase'), P('Repair Metal Purchase', 'Second Hand Purchase'), P('Repair Diamond Purchase', 'Second Hand Purchase'),
        V('REC', 'Advance Receipt'), P('Advance Return', 'Currency Payment'), C('customers', 'Customer Master'), P('Point Of Sales Order (oso)', 'Sales Estimation'),
        P('Point Of Sale Currency Receipt (cur)', 'Advance Receipt'), P('Order Lock / Unlock'),
        { sub: 'Reports' }, F('Pos Dashboard', () => Dashboard.open(), 'dashboard.view', 'chart'), R('day_book', 'P O S Daybook'), R('sales_register', 'Pos Summary'), P('Pos Collections', 'Pos Summary'), P('Pos Commission', 'Pos Summary'),
        P('Pos Salesman Commission', 'Pos Summary'), P('Salesman Wise Profit', 'Pos Summary'), P('Daily Closing Summary', 'P O S Daybook'), P('Sales & Stock Comparison', 'Pos Summary'),
        P('Retail Advance Receipt Register', 'Document Register'), P('Sales Order Register', 'Pos Summary'), P('Time Wise Sales Analysis', 'Pos Summary'), P('Customer Enquiry', 'Statement Of Accounts')] },
      { title: 'Catalogue', items: [
        P('Catalogue Master', 'Catalogue Viewer'), F('Catalogue Viewer', () => Products.viewer(), 'products.view', 'gem'), P('Catalogue Report', 'Catalogue Viewer'), P('Transactionwise Catalogue', 'Catalogue Viewer'),
        P('Metal Catalogue Master', 'Catalogue Viewer'), P('Metal Catalogue Viewer', 'Catalogue Viewer'), P('Metal Catalogue Report', 'Catalogue Viewer'), F('Sales Catalogue', () => Products.viewer(), 'products.view', 'gem'),
        P('Metal Sales Catalogue', 'Catalogue Viewer'), P('Design List', 'Jewellery'), P('DesigN-Wise Sales  Stock', 'Stock Balance'), P('DesigN-Wise Sales Stock List', 'Stock Balance'),
        F('Code Status Enquiry', () => Products.enquiry(), 'products.view', 'search'), F('Barcode / Tag Printing', () => Products.labels(), 'products.view', 'barcode')] },
      { title: 'Inventory Reports', items: [
        R('current_stock', 'Stock Balance'), R('stock_valuation', 'Stock Valuation'), R('consignment_stock', 'Consignment Stock'), R('items_out', 'Items Out for Repair / Certification'),
        { sub: 'Metal' }, R('metal_ledger', 'Metal Stock Movement'), P('Metal Transaction Summary', 'Metal Stock Movement'), R('metal_stock', 'Metal Stock Balance'), P('Metal Sales Analysis', 'Sales Analysis'),
        R('metal_stock', 'Metal Stock Analysis'), P('Metal Sales Comparison', 'Sales Analysis'), R('fixing_register', 'Metal Own Stock'), R('fixing_list', 'Fixing Transactions'),
        { sub: 'Diamond' }, R('inventory_ledger', 'Diamond Stock Ledger'), R('stock_movement', 'Diamond Stock Movement'), P('Diamond Transaction Summary', 'Diamond Stock Movement'), R('current_stock', 'Diamond Stock Balance (detail)'),
        R('stock_ageing', 'Diamond Stock Balance (slow Moving)'), R('current_stock', 'Loose Stones Stock Balance'), R('sales_register', 'Diamond Sales Analysis'), R('sales_register', 'Sales Analysis'), R('purchase_register', 'Purchase Analysis')] },
      { title: 'Financial Reports', items: [
        R('soa', 'Statement Of Accounts'), R('soa', 'Statement Of Accounts - Bal Sheet'), R('soa', 'Statement Of Accounts - Banks'), R('soa', 'Statement Of Accounts - Income Exp'),
        R('soa', 'Statement Of Accounts - Payables'), R('soa', 'Statement Of Accounts - Receivables'), R('general_ledger', 'General Ledger / Cash & Bank Book'),
        { sub: 'Balances' }, R('trial_balance', 'Account Balance'), P('Account Comparison', 'Account Balance'), R('receivables', 'Outstanding Balances'), P('Allocation Register', 'Outstanding Balances'),
        R('receivables', 'Accounts Age Analysis'), R('payables', 'Payables & Ageing'), P('Account Position', 'Account Balance'), P('Outstanding Collection Analysis', 'Outstanding Balances'),
        { sub: 'Final Accounts' }, R('trial_balance', 'Trial Balance'), R('balance_sheet', 'Balance Sheet'), R('profit_loss', 'Profit  Loss'),
        { sub: 'VAT' }, R('vat_return', 'Vat Summary New'), R('vat_sales', 'VAT Sales Register'), R('vat_purchases', 'VAT Purchase Register'), R('rcm_register', 'RCM Register'), R('exempt_zero', 'Exempt / Zero-rated Supplies'),
        R('vat_notes', 'VAT Credit / Debit Notes'), R('tax_overrides', 'VAT Override Audit'),
        { sub: 'Registers' }, R('document_register', 'Document Register'), R('day_book', 'Day Book'), R('pdc_register', 'PDC Register'), F('All Reports', () => Reports.catalogue(), null, 'chart')] },
      { title: 'Utilities', items: [
        { sub: 'Security' }, C('users', 'Users'), F('Roles & Permissions', () => Admin.roles(), 'roles.manage', 'user'), F('Audit Trail', () => Admin.audit(), 'audit.view', 'audit'), F('Change My Password', () => Admin.changePassword(), null, 'lock'),
        { sub: 'Configuration' }, F('System Settings', () => Admin.settings(), 'settings.manage', 'settings'), C('voucher_types', 'Voucher Types & Numbering'), F('UAE e-Invoicing', () => Admin.einvoice(), null, 'settings'),
        { sub: 'Data' }, F('Import (Excel / CSV)', () => Admin.importer(), 'import.data', 'export'), F('Backup & Restore', () => Admin.backup(), 'backup.manage', 'save'), F('Year End Closing', () => Admin.financialYears(), 'fy.manage', 'calendar')] },
      { title: 'Support', items: [F('Contact Support', () => Nav.support(), null, 'support'), F('Keyboard Shortcuts', () => Nav.shortcuts(), null, 'support'), F('About', () => Nav.about(), null, 'app')] }
    ];
  },

  // default Quick Access list: the order used in the desktop application (users can add/remove entries with right-click)
  defaultQuick: ['Catalogue Viewer', 'Catalogue Report', 'Transactionwise Catalogue', 'Stock Balance', 'DesigN-Wise Sales  Stock', 'Metal Catalogue Master', 'Metal Catalogue Viewer', 'Metal Catalogue Report',
    'Sales Catalogue', 'Design List', 'Stock Balance', 'Metal Sales Catalogue', 'DesigN-Wise Sales Stock List', 'General', '-', 'Location', '-', 'Currency', 'Chart Of Accounts', '-', 'TRADE DEBTOR', 'TRADE CREDITOR',
    'STAFF ADVANCES', 'Cost Centre', '-', 'Metal', 'Rate Type', 'Karat', 'Division', 'Prefix', 'Design', 'Jewellery', 'Loose Stone', 'Pearl', 'Watch', 'Color Stone', 'Manufactured Items', 'Consumable', '-',
    'Price List', 'Additional Amount', 'Daily Rate Master', 'Daily Karat Master', 'Vat Master', 'Receipt Modes', 'Sales Persons', 'Service Master', 'Worker Master', 'Quality Master', 'Price Scheme Master', '-',
    'Design Master (mfg)', 'Process Master', 'Sequance Master', 'Stone Pricing Master', 'Job Card', 'Metal Issue', 'Stone Issue', 'Metal Return', 'Stone Return', 'Process Transfer', 'Production',
    'Diamond Job Register', 'Diamond Job Ledger', 'Customer Wise Product Details', 'Worker Performance Analysis', 'Customerwise Stone/labour Costing', 'Labour Charge Master', 'Diamond Sales Order Register',
    'Wip Stock Balance (stones)', 'Job Ledger (diamond Jewellery)', 'Wip Stock Balance (metal)', '-', 'Initial Metal Issue', 'Stone Issue', 'Stone Return', '-', 'Process Transfer', 'Final Process', '-',
    'Metal Job Ledger', 'Metal Stock Balance (w I p)', 'Loss Register', 'Sales Estimation', 'Point Of Sales', 'P O S Walk In Customers', 'POINT OF SALES RETURN', 'Pos Purchase Auto', 'Gold Exchange',
    'Repair Metal Purchase', 'Repair Diamond Purchase', 'Advance Receipt', 'Advance Return', 'Customer Master', 'Point Of Sales Order (oso)', 'Point Of Sale Currency Receipt (cur)', '-',
    'Metal Purchase', 'Metal Purchase Fixing', 'Metal Purchase Return', '-', 'Precious Stone Purchase Return', 'Precious Stone Consignment Purchase', 'Precious Stone Consignment Return', '-',
    'REPAIR PURCHASE (RPU)', 'Other Metal Purchase (OMP)', 'IMPORT METAL PURCHASE (IMP)', 'IMPORT METAL PURCHASE RETURN (IMR)', 'OUT OF SCOPE PURCHASE', 'OUT OF SCOPE PURCHASE RETURN',
    'Metal Barcode Generation', 'Metal Sales', '-', 'P O S Daybook', 'Pos Dashboard', 'Pos Summary', 'Pos Collections', 'Pos Commission', 'Pos Salesman Commission', 'Salesman Wise Profit',
    'Daily Closing Summary', 'Sales & Stock Comparison', 'Order Lock / Unlock', 'Retail Advance Receipt Register', 'Sales Order Register', 'Time Wise Sales Analysis', 'Customer Enquiry', '-',
    'Metal Stock Movement', 'Metal Transaction Summary', 'Metal Stock Balance', 'Metal Sales Analysis', 'Metal Stock Analysis', 'Metal Sales Comparison', 'Metal Own Stock', '-',
    'Diamond Stock Ledger', 'Diamond Stock Movement', 'Diamond Transaction Summary', 'Diamond Stock Balance (detail)', 'Diamond Stock Balance (slow Moving)', 'Loose Stones Stock Balance', 'Diamond Sales Analysis', '-',
    'Statement Of Accounts', 'Statement Of Accounts - Bal Sheet', 'Statement Of Accounts - Banks', 'Statement Of Accounts - Income Exp', 'Statement Of Accounts - Payables', 'Statement Of Accounts - Receivables',
    'Account Balance', 'Account Comparison', 'Outstanding Balances', 'Allocation Register', 'Accounts Age Analysis', 'Account Position', 'Outstanding Collection Analysis', '-',
    'Trial Balance', 'Balance Sheet', 'Profit  Loss', '-', 'Vat Summary New', 'Document Register', 'Audit Trail'],

  // label -> resolved item (first definition wins)
  index() {
    const idx = {};
    for (const g of this.groups()) for (const it of g.items) if (it.label && !idx[it.label]) idx[it.label] = { ...it, group: g.title };
    return idx;
  },

  resolve(it) {
    if (!it || it.sub) return null;
    if (it.pending) return { label: it.label, icon: 'folder', pending: true, open: () => Pending.open(it.label, it.alt) };
    if (it.voucher) {
      const vt = (App.voucherTypes || []).find(v => v.code === it.voucher);
      const cat = vt ? vt.category : null;
      if (!can(Vouchers.permFor(cat) + '.view') && !can(Vouchers.permFor(cat) + '.create')) return null;
      const label = it.label || (vt ? vt.name : it.voucher);
      if (it.voucher === 'OPS') return { label, open: () => Products.list('D', { status: 'draft', hint: 'Select draft codes and use "Add to Opening Stock"' }) };
      return { label, key: 'vlist:' + it.voucher, open: () => Vouchers.list(it.voucher) };
    }
    if (it.crud) {
      const perms = { companies: 'master.view', branches: 'master.view', users: 'users.manage', roles: 'roles.manage', employees: 'hr.view', tax_rules: 'master.view', tax_categories: 'master.view', voucher_types: 'master.view' };
      if (!can(perms[it.crud] || 'master.view')) return null;
      return { label: it.label, key: 'crud:' + it.crud, open: () => Crud.open(it.crud) };
    }
    if (it.report) return { label: it.label, key: 'rep:' + it.report, open: () => Reports.open(it.report, it.preset || {}) };
    if (it.perm && !can(it.perm)) return null;
    return { label: it.label, open: it.open };
  },

  quickList() { const q = Prefs.get('quick', null); return Array.isArray(q) && q.length ? q : this.defaultQuick; },

  build() {
    const pane = h('div.nav-pane');
    const title = h('div.nav-title', null, 'Quick Access');
    const list = h('div.nav-list');
    const grpBox = h('div.nav-groups');
    const themeSel = h('select', { onchange: e => { if (App.applyTheme(e.target.value)) location.reload(); } }, Object.keys(App.themes).map(t => h('option', { value: t, selected: t === App.themeName() }, t)));
    const idx = this.index();
    this.list = list;
    const item = (label, r, inQuick) => {
      const el = h('div.nav-item', { title: label + (r.pending ? ' (not built yet)' : ''), dataset: { key: r.key || '' } }, Icons.svg(r.pending ? 'folder' : Icons.forNav(label, r.key), 16), h('span.t', null, label));
      el.addEventListener('click', () => {
        list.querySelectorAll('.nav-item.sel').forEach(x => x.classList.remove('sel')); el.classList.add('sel');
        if (r.key) { App.captions[r.key] = label; const open = App.tabs.find(t => t.key === r.key); if (open) open.setTitle(label); }
        r.open();
      });
      el.addEventListener('contextmenu', e => { e.preventDefault(); this.quickMenu(e, label, inQuick); });
      return el;
    };
    const showQuick = () => {
      title.textContent = 'Quick Access'; list.innerHTML = '';
      for (const label of this.quickList()) {
        if (label === '-') { list.append(h('div.nav-item.nav-sep', { style: { cursor: 'default' } }, Icons.svg('folder', 16), h('span.t', null, '-'))); continue; }
        const r = this.resolve(idx[label]);
        if (r) list.append(item(label, r, true));
      }
    };
    const showGroup = (g) => {
      title.textContent = g.title; list.innerHTML = '';
      let pendingSub = null;
      for (const it of g.items) {
        if (it.sub) { pendingSub = h('div.nav-sub', null, it.sub); continue; }
        const r = this.resolve(it);
        if (!r) continue;
        if (pendingSub) { list.append(pendingSub); pendingSub = null; }
        list.append(item(r.label, r, false));
      }
    };
    const heads = [];
    // the open group is shown as the pane title; its header is hidden from the stack below (as in the desktop navigation pane)
    const select = (el, fn) => { heads.forEach(x => x.classList.remove('active', 'hidden')); el.classList.add('active', 'hidden'); fn(); Prefs.set('navGroup', el.textContent); };
    const qh = h('div.nav-grp', null, Icons.svg(Icons.groups['Quick Access'], 16), 'Quick Access');
    qh.addEventListener('click', () => select(qh, showQuick));
    heads.push(qh);
    for (const g of this.groups()) {
      if (!g.items.some(it => this.resolve(it))) continue;
      const gh = h('div.nav-grp', null, Icons.svg(Icons.groups[g.title] || 'folder', 16), g.title);
      gh.addEventListener('click', () => select(gh, () => showGroup(g)));
      heads.push(gh); grpBox.append(gh);
    }
    this.showQuick = showQuick;
    const start = heads.find(x => x.textContent === Prefs.get('navGroup', 'Quick Access')) || qh;
    start.click();
    pane.append(h('div.nav-toggle', { title: 'Show / hide the menu', onclick: () => { const sh = pane.closest('.shell'); if (matchMedia('(max-width: 900px)').matches) { sh.classList.remove('collapsed'); sh.classList.toggle('nav-open'); } else { sh.classList.toggle('collapsed'); Prefs.set('navCollapsed', sh.classList.contains('collapsed')); } } }, h('span', null, '≡')),
      title, list, h('div.nav-groups', null, qh, ...grpBox.children), h('div.nav-theme', null, h('b', null, 'Theme'), themeSel));
    return pane;
  },

  quickMenu(e, label, inQuick) {
    document.querySelectorAll('.combo-list.ctx').forEach(x => x.remove());
    const q = this.quickList().slice();
    const m = h('div.combo-list.ctx', { style: { left: e.clientX + 'px', top: e.clientY + 'px' } },
      inQuick ? h('div', { onmousedown: () => { const i = q.indexOf(label); if (i >= 0) q.splice(i, 1); Prefs.set('quick', q); this.showQuick(); } }, 'Remove from Quick Access')
        : h('div', { onmousedown: () => { if (!q.includes(label)) q.push(label); Prefs.set('quick', q); UI.toast(`"${label}" added to Quick Access`, 'ok'); } }, 'Add to Quick Access'),
      h('div', { onmousedown: () => { Prefs.set('quick', null); this.showQuick(); UI.toast('Quick Access reset to default', 'ok'); } }, 'Reset Quick Access'));
    document.body.append(m);
    setTimeout(() => document.addEventListener('mousedown', () => m.remove(), { once: true }), 0);
  },

  // highlight the menu entry of the active window
  mark(key) { if (!this.list) return; this.list.querySelectorAll('.nav-item').forEach(x => x.classList.toggle('sel', !!key && x.dataset.key === key)); },

  support() {
    UI.modal({ title: 'Support', width: 420, body: h('div.col', null, h('div', null, 'For help with the ERP contact your system administrator.'),
      h('div.kv', null, h('div', null, 'Company'), h('div', null, App.session.company ? App.session.company.name : ''), h('div', null, 'Branch'), h('div', null, App.session.branch.name),
        h('div', null, 'User'), h('div', null, App.session.user.username), h('div', null, 'Version'), h('div', null, App.version))) });
  },
  shortcuts() {
    const rows = [['F2', 'Point of Sale counter'], ['F3', 'Code status enquiry'], ['F1', 'Petty cash voucher'], ['Ctrl+I', 'Currency receipt'], ['Ctrl+Y', 'Currency payment'], ['Ctrl+H', 'Purchase'], ['Ctrl+W', 'Close active window'], ['F10', 'Complete sale (POS)']];
    UI.modal({ title: 'Keyboard Shortcuts', width: 380, body: h('div.kv', null, rows.flat().map(t => h('div', null, t))) });
  },
  about() { UI.modal({ title: 'About', width: 360, body: h('div.col', null, App.brandMark(), h('div', null, 'Qahtan Jewellery ERP - version ' + App.version)) }); }
};

/* Placeholder for screens from the reference design that are not built yet. */
const Pending = {
  open(label, alt) {
    App.openTab('pending:' + label, label, (el, tab) => {
      const idx = Nav.index();
      const altItem = alt ? Nav.resolve(idx[alt]) : null;
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, label), h('div.actions', null, altItem && !altItem.pending ? h('button.btn', { onclick: () => altItem.open() }, 'Open ' + alt) : null)),
        h('div.card', null, h('h3', null, 'Detail'),
          h('div.banner.warn', null, `"${label}" is part of the required design but has not been built yet.`),
          altItem && !altItem.pending ? h('p', null, 'Until it is available, the closest existing screen is ', h('b', null, alt), '.') : null)));
    }, { icon: 'folder' });
  }
};
