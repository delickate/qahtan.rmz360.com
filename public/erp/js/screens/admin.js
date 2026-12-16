/* Administration: settings, roles, FY, PDC, backup, import, audit, password, e-invoicing */
const Admin = {
  settings() {
    App.openTab('settings', 'System Settings', async (el) => {
      const s = await api('settings.get');
      const f = UI.form([
        { name: 'picture_drive', label: 'Pictures drive / folder (pictures named by product code)', wide: true },
        { name: 'attachments_dir', label: 'Attachments folder (certificates are copied here; blank = keep original path)', wide: true },
        { name: 'negative_stock', label: 'Negative / unavailable stock policy', type: 'select', options: [{ value: 'warn', label: 'Warn with popup, allow save (BRD 8.1)' }, { value: 'authorize', label: 'Require "Authorize negative stock" permission' }, { value: 'block', label: 'Block unless a head accountant / admin / manager approves' }] },
        { name: 'backdate_requires_approval', label: 'Backdated entries need a manager\'s approval', type: 'select', options: [{ value: '1', label: 'Yes' }, { value: '0', label: 'No' }] },
        { name: 'walkin_sale_limit', label: 'Walk-in sale limit (AED) - above it a customer account is required', type: 'number' },
        { name: 'aml_cash_threshold', label: 'AML cash threshold per customer per year (AED)', type: 'number' },
        { name: 'kyc_retention_years', label: 'Keep KYC documents for (years)', type: 'number' },
        { name: 'discount_on_making_only', label: 'Discounts apply to making charges only', type: 'select', options: [{ value: '1', label: 'Yes' }, { value: '0', label: 'No' }] },
        { name: 'charge_allocation', label: 'Share import charges (freight, customs, certification)', type: 'select', options: [{ value: 'pcs', label: 'Per piece' }, { value: 'value', label: 'By value' }] },
        { name: 'bank_change_approval', label: 'Supplier bank detail changes need a second person\'s approval', type: 'select', options: [{ value: '1', label: 'Yes' }, { value: '0', label: 'No' }] },
        { name: 'dismantle_new_code_after_days', label: 'Dismantled stones get new codes after (days)', type: 'number' },
        { name: 'dismantle_metal_valuation', label: 'Metal recovered on dismantling is valued at', type: 'select', options: [{ value: 'current_rate', label: 'Current rate' }, { value: 'average', label: 'Weighted average cost' }] },
        { name: 'std_vat_rate', label: 'Standard VAT rate %', type: 'number' },
        { name: 'rcm_making_standard', label: 'Making charges taxed at standard rate on RCM lines', type: 'select', options: [{ value: '1', label: 'Yes' }, { value: '0', label: 'No' }] },
        { name: 'rcm_wording', label: 'RCM invoice wording', wide: true }, { name: 'invoice_footer', label: 'Invoice footer', wide: true },
        { name: 'valuation_method', label: 'Inventory valuation', type: 'select', options: [{ value: 'specific_identification_codes_weighted_average_metal', label: 'Codes: actual cost · Metal: weighted average' }] },
        { name: 'mysql_bin', label: 'MySQL bin folder (for backup; blank = auto-detect WAMP)', wide: true },
        { name: 'tourist_refund_operator', label: 'Tourist refund operator' }], s, { cols: 2 });
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'System Settings'), h('div.actions', null, h('button.btn.primary', { onclick: async () => { if (await apiT('settings.save', f.get()) !== undefined) { App.settings = await api('settings.get'); UI.toast('Settings saved', 'ok'); } } }, 'Save'))),
        h('div.card', null, f.el),
        h('div.card', null, h('h3', null, 'Company & branches'), h('div.flex', null, h('button.btn', { onclick: () => Crud.open('companies') }, 'Company details'), h('button.btn', { onclick: () => Crud.open('branches') }, 'Branches'), h('button.btn', { onclick: () => Crud.open('voucher_types') }, 'Voucher numbering'), window.qj.web ? null : h('button.btn', { onclick: () => App.showDbSetup() }, 'Database connection…')))));
    });
  },

  roles() {
    App.openTab('roles', 'Roles & Permissions', async (el) => {
      const grid = UI.grid({ columns: [{ key: 'name', label: 'Role', width: 200 }, { key: 'description', label: 'Description', width: 300 }, { key: 'approval_limit', label: 'Approval limit', type: 'money' }], rows: [], onOpen: r => Admin.rolePermissions(r.id, r.name) });
      const load = async () => grid.setRows(await apiT('crud.list', 'roles') || []);
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Roles & Permissions'), h('div.actions', null, h('button.btn', { onclick: async () => Crud.edit('roles', await api('crud.meta', 'roles'), null, load) }, '+ New Role'),
        h('button.btn', { onclick: async () => { const r = grid.selected()[0]; if (!r) return UI.toast('Double-click a role to edit permissions', 'warn'); } }, 'Help'))),
        h('div.banner.info', null, 'Double-click a role to configure its permissions. Approval limit: postings above this amount (AED) are routed for approval.'), grid));
      await load();
    });
  },

  async rolePermissions(roleId, name) {
    const d = await api('roles.permissions', roleId);
    const groups = {};
    d.catalogue.forEach(p => { (groups[p.group] = groups[p.group] || []).push(p); });
    const set = new Set(d.granted);
    const body = h('div.perm-grid', null, Object.entries(groups).map(([g, ps]) => h('div.card', null, h('h3', null, g), ps.map(p => h('label', null, h('input', { type: 'checkbox', checked: set.has(p.key), onchange: e => e.target.checked ? set.add(p.key) : set.delete(p.key) }), p.label, h('span.muted', { style: { marginLeft: 'auto', fontSize: '10.5px' } }, p.key))))));
    UI.modal({ title: 'Permissions - ' + name, width: 1100, body, buttons: [{ label: 'Cancel' }, { label: 'Save', cls: 'primary', onClick: async () => { if (await apiT('roles.savePermissions', roleId, [...set]) === undefined) return false; UI.toast('Permissions saved (users get them at next login)', 'ok'); } }] });
  },

  financialYears() {
    App.openTab('fy', 'Financial Years', async (el, tab) => {
      const grid = UI.grid({ selectable: true, columns: [{ key: 'name', label: 'Year' }, { key: 'start_date', label: 'Start', type: 'date' }, { key: 'end_date', label: 'End', type: 'date' }, { key: 'status', label: 'Status', type: 'badge' }], rows: [] });
      const load = async () => grid.setRows(await apiT('crud.list', 'financial_years') || []);
      const sel = () => { const r = grid.selected()[0]; if (!r) UI.toast('Tick a year first', 'warn'); return r; };
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Financial Years'), h('div.actions', null,
        can('fy.manage') ? h('button.btn', { onclick: async () => Crud.edit('financial_years', await api('crud.meta', 'financial_years'), null, load) }, '+ New Year') : null,
        can('fy.manage') ? h('button.btn.primary', { onclick: async () => { const r = sel(); if (!r) return; if (!await UI.confirm(`Close financial year ${r.name}?\n\n• Income & expense balances are transferred to Retained Earnings\n• No further postings will be allowed in ${r.name}\n• Balance sheet balances, stock and metal carry forward automatically\n• Historical transactions are never modified`)) return; const x = await apiT('fy.close', r.id); if (x) { UI.toast(`Closed. Net result ${fmt.money(x.profit)} transferred (${x.voucher_no})`, 'ok'); load(); } } }, 'Close Year') : null,
        can('fy.manage') ? h('button.btn.danger', { onclick: async () => { const r = sel(); if (!r) return; const reason = await UI.prompt('Re-open ' + r.name, 'Reason (audited)'); if (reason && await apiT('fy.reopen', r.id, reason) !== undefined) { UI.toast('Re-opened', 'ok'); load(); } } }, 'Re-open Year') : null)),
        h('div.banner.info', null, 'Opening balances for a new year are not copied: reports compute them from all prior posted entries, so closing stock, customer, supplier, cash, bank and metal balances flow into the next year automatically and stay consistent with history.'),
        grid));
      await load();
    });
  },

  pdc() {
    App.openTab('pdc', 'Post Dated Cheques', async (el, tab) => {
      const status = h('select', null, ['pending', 'deposited', 'cleared', 'bounced', 'returned', 'cancelled', ''].map(s => h('option', { value: s }, s || 'All')));
      const dir = h('select', null, [['', 'Received & issued'], ['receipt', 'Received (from customers)'], ['issue', 'Issued (to suppliers)']].map(([v, l]) => h('option', { value: v }, l)));
      let grid = h('div');
      const holder = h('div');
      const load = async () => {
        const rows = await apiT('pdc.list', { status: status.value, direction: dir.value }) || [];
        grid = UI.grid({ selectable: true, columns: [{ key: 'cheque_date', label: 'Cheque Date', type: 'date' }, { key: 'direction', label: 'Type' }, { key: 'cheque_no', label: 'Cheque No' }, { key: 'bank_name', label: 'Bank' },
          { key: 'party_name', label: 'Party', width: 220 }, { key: 'amount', label: 'Amount', type: 'money', total: true }, { key: 'status', label: 'Status', type: 'badge' }, { key: 'voucher_no', label: 'Voucher' }, { key: 'settle_no', label: 'Settlement' }, { key: 'branch_code', label: 'Branch' }],
          rows, rowClass: r => r.status === 'pending' && r.cheque_date <= fmt.today() ? 'bold' : '', onOpen: r => Vouchers.edit(null, r.voucher_id) });
        holder.innerHTML = ''; holder.append(grid);
      };
      const act = async (action) => {
        const rows = grid.selected(); if (!rows.length) return UI.toast('Select cheques first', 'warn');
        const date = await UI.prompt(fmt.label(action) + ' ' + rows.length + ' cheque(s)', 'Date', { type: 'date', value: fmt.today() }); if (!date) return;
        let bank = null;
        if (action === 'clear') { const c = UI.combo({ source: 'ref:bank_accounts' }); bank = await new Promise(res => UI.modal({ title: 'Bank account', width: 420, body: c, buttons: [{ label: 'Default bank', onClick: () => res(null) }, { label: 'Use selected', cls: 'primary', onClick: () => res(c.value || null) }] })); }
        for (const r of rows) { const x = await apiT('pdc.action', r.id, { action, date, bank_account_id: bank }); if (x) UI.toast(`${r.cheque_no}: ${action}${x.voucher_no ? ' ' + x.voucher_no : ''}`, 'ok'); }
        load();
      };
      [status, dir].forEach(x => x.addEventListener('change', load));
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Post Dated Cheques'), h('div.actions', null, ...(can('accounting.pdc') ? [h('button.btn', { onclick: () => act('deposit') }, 'Mark Deposited'), h('button.btn.ok', { onclick: () => act('clear') }, 'Cleared (Matured)'), h('button.btn.danger', { onclick: () => act('bounce') }, 'Bounced'), h('button.btn', { onclick: () => act('return') }, 'Returned / Cancelled')] : []),
        h('button.btn', { onclick: () => Reports.open('pdc_register') }, 'PDC Register'))),
        h('div.toolbar', null, UI.field('Status', status), UI.field('Type', dir), h('button.btn', { onclick: load }, 'Refresh')), holder));
      tab.onActivate = load;
      await load();
    });
  },

  backup() {
    App.openTab('backup', 'Backup & Restore', async (el) => {
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Backup & Restore')),
        h('div.dash-grid', null,
          h('div.card', null, h('h3', null, 'Backup'), h('p.muted', null, 'Creates a complete SQL dump of the database (all companies, branches, transactions, settings). Store copies off-site regularly.'),
            h('button.btn.primary', { onclick: async () => { const r = await apiT('backup.run'); if (r) UI.toast(`Backup saved: ${r.file} (${Math.round(r.size / 1024)} KB)`, 'ok'); } }, 'Create Backup…')),
          h('div.card', null, h('h3', null, 'Restore'), h('div.banner.bad', null, 'Restoring replaces ALL current data with the backup. Make a fresh backup first. All users should be logged out.'),
            h('button.btn.danger', { style: { marginTop: '10px' }, onclick: async () => { if (!await UI.confirm('Restore will overwrite the entire database. Continue?', { ok: 'Restore', cls: 'danger' })) return; const r = await apiT('backup.restore'); if (r) { UI.toast('Restore completed. Please log in again.', 'ok'); await apiT('auth.logout'); App.showLogin(); } } }, 'Restore from Backup…')))));
    });
  },

  importer() {
    App.openTab('import', 'Import Data', async (el) => {
      const kind = h('select', null, [['products', 'Product codes (D / M / W / C / L) - optionally into opening stock'], ['customers', 'Customers'], ['suppliers', 'Suppliers'], ['opening_balances', 'Account opening balances (incl. party metal balances)'], ['opening_metal', 'Opening metal stock']].map(([v, l]) => h('option', { value: v }, l)));
      const div = h('select', null, h('option', { value: '' }, 'Division from file column'), Object.entries(DIV_NAMES).map(([k, v]) => h('option', { value: k }, k + ' - ' + v)));
      const date = UI.date((App.session.fy || {}).start_date);
      const opening = h('input', { type: 'checkbox' });
      const file = UI.input({ readonly: true, placeholder: 'Choose an .xlsx / .xls / .csv file' });
      const out = h('div');
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Import from Excel / CSV (Suntech migration)')),
        h('div.banner.info', null, 'Download the template, paste data exported from Suntech (column names are matched case-insensitively), then import. Existing product codes are preserved; duplicates are rejected and reported row by row.'),
        h('div.card', null, h('div.form-grid', { style: { '--cols': 2 } }, UI.field('What to import', kind), UI.field('Division (products)', div), UI.field('Opening / posting date', date), h('label.field.check', null, opening, 'Put imported codes into opening stock (posts OPS at cost)'),
          h('label.field.wide', null, 'File', h('div.flex', null, file, h('button.btn', { onclick: async () => { const f = await api('dialog.openFile', [{ name: 'Spreadsheet', extensions: ['xlsx', 'xls', 'csv'] }]); if (f) file.value = f; } }, 'Browse…')))),
          h('div.flex', { style: { marginTop: '12px' } }, h('button.btn', { onclick: () => apiT('import.template', kind.value) }, 'Download Template'), h('button.btn.primary', { onclick: async () => {
            if (!file.value) return UI.toast('Choose a file', 'warn');
            UI.loading(el, true);
            const r = await apiT('import.run', kind.value, file.value, { division: div.value || undefined, date: date.value, opening_stock: opening.checked ? 'yes' : '' });
            UI.loading(el, false);
            if (!r) return;
            out.innerHTML = '';
            out.append(h('div.banner.' + (r.errors.length ? 'warn' : 'ok'), null, `Imported ${r.ok} of ${r.total} rows${r.voucher_no ? ' · posted ' + r.voucher_no : ''}${r.opening ? ' · opening stock ' + r.opening.join(', ') : ''}`),
              r.errors.length ? h('pre', { style: { background: '#fff6f5', padding: '10px', maxHeight: '300px', overflow: 'auto' } }, r.errors.join('\n')) : null);
            Refs.clear();
          } }, 'Import'))), out));
    });
  },

  audit(preset = {}) {
    App.openTab('audit', 'Audit Trail', async (el) => {
      const from = UI.date(preset.entity_id ? '2000-01-01' : fmt.today()), to = UI.date(fmt.today()), user = UI.input({ placeholder: 'username' }), ent = UI.input({ value: preset.entity || '', placeholder: 'entity e.g. voucher, product' }), act = UI.input({ placeholder: 'action' });
      const grid = UI.grid({ columns: [{ key: 'created_at', label: 'When', render: r => fmt.dt(r.created_at) }, { key: 'username', label: 'User' }, { key: 'action', label: 'Action' }, { key: 'entity', label: 'Entity' }, { key: 'entity_id', label: 'ID' },
        { key: 'branch', label: 'Branch' }, { key: 'pc_name', label: 'PC' }, { key: 'details', label: 'Details', width: 420 }], rows: [], onOpen: r => UI.modal({ title: 'Audit entry #' + r.id, width: 700, body: h('pre', { style: { whiteSpace: 'pre-wrap' } }, JSON.stringify(JSON.parse(r.details || 'null'), null, 2)) }) });
      const load = async () => { let rows = await apiT('audit.list', { from: from.value, to: to.value, username: user.value, entity: ent.value || undefined, action: act.value }) || []; if (preset.entity_id) rows = rows.filter(r => String(r.entity_id) === String(preset.entity_id)); grid.setRows(rows); };
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Audit Trail'), h('span.sub', null, 'Logins, creations, edits, postings, cancellations, overrides, imports, backups')),
        h('div.toolbar', null, UI.field('From', from), UI.field('To', to), UI.field('User', user), UI.field('Entity', ent), UI.field('Action', act), h('button.btn.primary', { onclick: load }, 'Search')), grid));
      await load();
    });
  },

  changePassword(forced) {
    const o = h('input', { type: 'password' }), n = h('input', { type: 'password' }), c = h('input', { type: 'password' }), q = UI.input({ placeholder: 'e.g. Name of first school' }), a = UI.input();
    UI.modal({ title: forced ? 'Please change your password' : 'Change password', width: 440, body: h('div.col', null, UI.field('Current password', o), UI.field('New password (min 8, letters & numbers)', n), UI.field('Confirm new password', c),
      h('div.section-t', null, 'Password recovery (optional)'), UI.field('Security question', q), UI.field('Answer', a)),
      buttons: [{ label: 'Cancel' }, { label: 'Change', cls: 'primary', onClick: async () => { if (n.value !== c.value) { UI.toast('Passwords do not match', 'warn'); return false; } if (await apiT('auth.changePassword', { old_password: o.value, new_password: n.value, security_question: q.value, security_answer: a.value }) === undefined) return false; UI.toast('Password changed', 'ok'); } }] });
  },

  einvoice() {
    App.openTab('einv', 'UAE e-Invoicing', async (el) => {
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'UAE e-Invoicing (PINT-AE via Accredited Service Provider)')),
        h('div.banner.warn', null, 'Phase 2 module. The database already records e-invoice status, identifiers and an e-invoice transmission log per document; structured invoice data (not PDFs) will be generated and sent through the ASP API once the company selects its Accredited Service Provider.'),
        h('div.card', null, h('h3', null, 'Prepared in Phase 1'), h('ul', null, h('li', null, 'Every tax document carries seller / buyer TRN, line-level VAT category, rate, taxable amount and RCM wording'),
          h('li', null, 'vouchers.einv_status and einv_id fields, einvoice_log table for transmissions, rejections and resubmissions'), h('li', null, 'Credit notes are linked to original invoices'),
          h('li', null, 'ASP endpoint & API key settings reserved (einv_asp_url, einv_api_key)')))));
    });
  }
};
