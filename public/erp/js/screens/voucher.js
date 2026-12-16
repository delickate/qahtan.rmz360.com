/* Generic voucher list & editor for all transaction types */
const CAT_PERM = { sales: 'sales', sales_return: 'sales', proforma: 'sales', consignment_out: 'sales', consignment_return: 'sales', purchase: 'purchases', purchase_return: 'purchases',
  consignment_in: 'purchases', consignment_in_return: 'purchases', transfer_out: 'transfers', transfer_in: 'transfers', transfer_return: 'transfers', receipt: 'accounting', payment: 'accounting',
  journal: 'accounting', opening: 'accounting', credit_note: 'accounting', debit_note: 'accounting', pdc: 'accounting', closing: 'accounting', metal_receipt: 'metal', metal_payment: 'metal',
  fixing_purchase: 'metal', fixing_sale: 'metal', opening_metal: 'metal', adjustment: 'inventory', opening_stock: 'inventory', manufacturing: 'manufacturing', dismantle: 'manufacturing' };
const ACC_CATS = ['receipt', 'payment', 'journal', 'opening', 'credit_note', 'debit_note', 'pdc', 'closing'];
const PAY_CATS = ['sales', 'sales_return', 'purchase', 'purchase_return', 'receipt', 'payment'];
const METAL_FORMS = ['jewellery', 'scrap', 'bullion', 'coin', 'rough'];

const Vouchers = {
  permFor(cat) { return CAT_PERM[cat] || 'accounting'; },
  type(code) { return (App.voucherTypes || []).find(v => v.code === code); },

  list(code, opts = {}) {
    const vt = code ? Vouchers.type(code) : null;
    const key = 'vlist:' + (code || 'all') + (opts.incoming ? ':in' : '');
    App.openTab(key, vt ? vt.name : 'All Documents', async (el, tab) => {
      if (opts.incoming) tab.setTitle('Incoming Transfers');
      const from = UI.date(fmt.today().slice(0, 4) + '-01-01'), to = UI.date(fmt.today());
      const search = UI.input({ type: 'search', placeholder: 'Doc no, party, reference…' });
      const status = h('select', null, ['', 'draft', 'posted', 'cancelled'].map(s => h('option', { value: s }, s || 'All statuses')));
      const typeSel = code ? null : UI.combo({ source: 'ref:voucher_types', allowEmpty: true, emptyLabel: 'All types' });
      const grid = UI.grid({ columns: [{ key: 'voucher_date', label: 'Date', type: 'date' }, { key: 'voucher_no', label: 'Doc No', width: 110 }, ...(code ? [] : [{ key: 'voucher_type', label: 'Type' }]),
        { key: 'party_name', label: 'Party', width: 240 }, { key: 'branch', label: 'Branch' }, ...(vt && /transfer/.test(vt.category) ? [{ key: 'to_branch', label: 'To Branch' }, { key: 'transfer_status', label: 'Transfer', type: 'badge' }] : []),
        { key: 'reference', label: 'Reference' }, { key: 'currency', label: 'Cur' }, { key: 'net_total', label: 'Amount', type: 'money' }, { key: 'vat_total', label: 'VAT', type: 'money' },
        { key: 'base_net_total', label: 'AED', type: 'money', total: true }, { key: 'status', label: 'Status', type: 'badge' }, { key: 'approval_status', label: 'Approval', render: r => r.approval_status !== 'none' ? UI.badge(r.approval_status) : '' },
        { key: 'created_by_name', label: 'User' }], rows: [], onOpen: r => Vouchers.edit(r.voucher_type, r.id), height: '100%' });
      const reload = async () => {
        const f = { from: from.value, to: to.value, search: search.value, status: status.value, types: code ? [code] : (typeSel.value ? [typeSel.value] : null) };
        if (opts.incoming) { f.transfer_status = 'in_transit'; f.from = '2000-01-01'; }
        const rows = await apiT('vouchers.list', f);
        if (rows) grid.setRows(opts.incoming ? rows.filter(r => r.to_branch === App.session.branch.code) : rows);
      };
      [from, to, status].forEach(i => i.addEventListener('change', reload));
      search.addEventListener('keydown', e => { if (e.key === 'Enter') reload(); });
      const perm = vt ? Vouchers.permFor(vt.category) : 'accounting';
      const canAdd = vt && can(perm + '.create') && !['transfer_in'].includes(vt.category);
      const filters = h('div.page-tools', null, UI.field('From', from), UI.field('To', to), typeSel ? UI.field('Type', typeSel) : null, UI.field('Status', status), h('label.field.grow', null, 'Search', search),
        h('button.btn', { onclick: reload }, 'Find'), vt ? h('span.muted', { style: { marginLeft: 'auto' } }, vt.code + ' · ' + fmt.label(vt.category)) : null);
      const openSel = () => { const r = grid.focused(); if (r) Vouchers.edit(r.voucher_type, r.id); else UI.toast('Select a document first', 'warn'); };
      el.append(h('div.listwin', null,
        UI.ribbon({ flat: true, tabs: [{ name: 'Home', groups: [[
          { label: 'Add', icon: 'add', onClick: () => Vouchers.edit(code), disabled: !canAdd },
          { label: 'Edit', icon: 'edit', onClick: openSel },
          { label: 'Refresh', icon: 'refresh', onClick: reload },
          { label: 'Export', icon: 'export', onClick: () => Reports.exportRows(tab.title, grid._cols || [], grid.view(), 'xlsx') },
          { label: 'Full Search', icon: 'fullsearch', onClick: () => { filters.classList.toggle('hidden'); if (!filters.classList.contains('hidden')) search.focus(); } },
          { label: 'Quick Filter', icon: 'filter', onClick: () => grid.toggleFilterRow() },
          { label: 'Advanced Filter', icon: 'advfilter', onClick: () => grid.advancedFilter() },
          { label: 'Layout', icon: 'layout', onClick: () => grid.layoutDialog() }], [{ label: 'Exit', icon: 'exit', onClick: () => tab.close() }]] }] }),
        filters,
        opts.incoming ? h('div.banner.info', null, 'Transfers sent to this branch awaiting confirmation. Open a transfer and click "Approve & Receive".') : null,
        h('div.listwin-grid', null, grid), UI.modeBar('', 'Field Description')));
      grid._cols = [{ key: 'voucher_date', label: 'Date', type: 'date' }, { key: 'voucher_no', label: 'Doc No' }, { key: 'voucher_type', label: 'Type' }, { key: 'party_name', label: 'Party' }, { key: 'branch', label: 'Branch' },
        { key: 'net_total', label: 'Amount', type: 'money' }, { key: 'base_net_total', label: 'AED', type: 'money' }, { key: 'status', label: 'Status' }];
      tab.onActivate = reload;
      if (typeSel) typeSel.input.addEventListener('blur', () => setTimeout(reload, 150));
      await reload();
    });
  },

  approvals() {
    App.openTab('approvals', 'Approvals Pending', async (el) => {
      const grid = UI.grid({ columns: [{ key: 'voucher_date', label: 'Date', type: 'date' }, { key: 'voucher_type', label: 'Type' }, { key: 'voucher_no', label: 'Doc No' }, { key: 'party_name', label: 'Party', width: 220 },
        { key: 'base_net_total', label: 'AED', type: 'money' }, { key: 'created_by_name', label: 'Requested by' }], rows: [], onOpen: r => Vouchers.edit(r.voucher_type, r.id) });
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Approvals Pending'), h('div.actions', null, h('button.btn', { onclick: async () => grid.setRows(await apiT('vouchers.list', { approval: 'pending', status: 'draft', from: '2000-01-01' })) }, 'Refresh'))), grid));
      grid.setRows(await apiT('vouchers.list', { approval: 'pending', status: 'draft', from: '2000-01-01' }) || []);
    });
  },

  // ------------------------------------------------------------------ editor
  edit(code, id, preset) {
    const vt = Vouchers.type(code);
    if (!vt) return UI.toast('Unknown voucher type ' + code, 'error');
    const key = id ? 'v:' + id : 'vnew:' + code + ':' + App.uid();
    App.openTab(key, id ? '…' : 'New ' + vt.name, async (el, tab) => {
      const ed = new VoucherEditor(vt, el, tab);
      tab.editor = ed;
      await ed.init(id, preset);
    });
  }
};

class VoucherEditor {
  constructor(vt, el, tab) {
    this.vt = vt; this.el = el; this.tab = tab; this.cat = vt.category;
    this.kinds = (vt.allowed_lines || '').split(',');
    this.isAcc = ACC_CATS.includes(this.cat);
    this.isJournal = ['journal', 'opening', 'closing', 'pdc'].includes(this.cat);
    this.hasPay = PAY_CATS.includes(this.cat);
    this.isFixing = this.cat.startsWith('fixing');
    this.taxed = vt.tax_scope !== 'none' && !['consignment_out', 'consignment_return', 'consignment_in', 'consignment_in_return'].includes(this.cat);
    this.partyKind = vt.party_kind;
  }

  async init(id, preset) {
    if (id) {
      this.v = await api('vouchers.get', id);
      this.tab.setTitle(this.vt.name + ' - ' + this.v.voucher_no);
    } else {
      const walkin = (await Refs.get('ref:customers')).find(c => c.is_walkin);
      this.v = { voucher_type: this.vt.code, voucher_date: fmt.today(), branch_id: App.session.branch.id, currency: 'AED', exchange_rate: 1, status: 'draft', lines: [], payments: [], allocations: [], extra: {},
        party_id: ['POS', 'SAL', 'RSL'].includes(this.vt.code) && walkin ? walkin.value : null, ...(preset || {}) };
      if (this.isFixing && !this.v.lines.length) this.v.lines = [this.newLine('metal')];
    }
    this.v.extra = this.v.extra || {};
    this.lines = (this.v.lines || []).map(l => this.fromServerLine(l));
    this.payments = (this.v.payments || []).map(p => ({ ...p }));
    this.allocations = (this.v.allocations || []).map(a => ({ ...a }));
    this.ro = this.v.status !== 'draft';
    this.methods = await Refs.get('ref:payment_methods');
    this.purities = await Refs.get('ref:purities');
    this.metals = await Refs.get('ref:metal_types');
    this.taxCats = await Refs.get('ref:tax_categories');
    if (this.v.party_id) await this.loadParty(this.v.party_id, true);
    this.render();
  }

  fromServerLine(l) {
    const x = { ...l, _id: App.uid() };
    if (l.line_kind === 'charge' || l.line_kind === 'account') x.entry_amount = Number(l.amount) || 0;
    else if (x.rate_basis === 'lump' || !x.rate_basis) x.entry_amount = Number(l.metal_amount ?? l.amount) || 0;
    if (!x.description) x.description = l.product_description || '';
    if (l.product_code) x._product = { id: l.product_id, code: l.product_code, picture_resolved: l.picture_path, description: l.product_description, division_code: l.division_code };
    x.extra = l.extra || {};
    return x;
  }

  newLine(kind) {
    const base = { _id: App.uid(), line_kind: kind, pcs: kind === 'product' ? 1 : 0, rate_basis: 'lump', entry_amount: 0, discount: 0, extra: {} };
    if (kind === 'metal') Object.assign(base, { metal_type_id: this.metals[0] && this.metals[0].value, metal_form: this.isFixing ? 'bullion' : 'jewellery', rate_basis: this.isFixing ? 'pure' : (['metal_receipt', 'metal_payment', 'transfer_out', 'transfer_return', 'adjustment', 'consignment_out', 'consignment_return'].includes(this.cat) ? 'lump' : 'pure'),
      purity: this.isFixing ? 1000 : null, rate: this.isFixing ? Number((this.metals[0] || {}).current_rate) || 0 : 0 });
    if (kind === 'account') Object.assign(base, { debit: 0, credit: 0, amount: 0, tax_code: this.cat === 'payment' || this.cat === 'credit_note' || this.cat === 'debit_note' ? '' : '' });
    if (this.cat === 'adjustment') base.extra.adjust = kind === 'metal' ? 'loss' : 'write_off';
    return base;
  }

  async loadParty(id, silent) {
    this.party = null; this.partyBal = null;
    if (!id) return;
    const list = await Refs.get(this.partySource());
    this.party = list.find(p => String(p.value) === String(id)) || null;
    try { this.partyBal = await api('vouchers.partyBalance', id); } catch (e) { /* ignore */ }
    if (!silent) this.renderBanner();
  }
  partySource() { return this.partyKind === 'customer' ? 'ref:customers' : this.partyKind === 'supplier' ? 'ref:suppliers' : 'ref:parties'; }

  // ---------------- computation (mirrors server) ----------------
  compute() {
    const T = TaxData.data || { categories: [], rules: [] };
    const reg = this.party ? !!Number(this.party.vat_registered) : false;
    let tot = { gross: 0, disc: 0, taxable: 0, vat: 0, rcm: 0, charges: 0, net: 0, dr: 0, cr: 0 };
    const stdRate = Number((App.settings || {}).std_vat_rate || 5), rcmMaking = (App.settings || {}).rcm_making_standard !== '0';
    const makingOnly = (App.settings || {}).discount_on_making_only === '1';
    for (const l of this.lines) {
      if (l.line_kind === 'charge') { l.amount = r2(l.entry_amount); l.total = l.amount; tot.charges += l.amount; continue; }
      if (l.line_kind === 'account') {
        if (this.isJournal) { tot.dr += Number(l.debit) || 0; tot.cr += Number(l.credit) || 0; continue; }
        l.taxable = r2(l.amount); const c = this.taxCats.find(x => x.value === l.tax_code); l.vat_amount = c && c.kind === 'standard' ? r2(l.taxable * c.rate / 100) : 0; l.total = r2(l.taxable + l.vat_amount);
        tot.taxable += l.taxable; tot.vat += l.vat_amount; tot.net += l.total; continue;
      }
      let cat = null;
      if (this.taxed) {
        if (l._srcTax) cat = TaxEngine.findCategory(T.categories, l._srcTax, this.v.voucher_date);
        else if (Number(l.tax_overridden) && l.tax_code) cat = TaxEngine.findCategory(T.categories, l.tax_code, this.v.voucher_date);
        else {
          const division = l.line_kind === 'service' ? 'X' : (l._product ? (l._product.is_object_of_art ? 'A' : l._product.division_code) : l.division_code);
          cat = TaxEngine.resolve(T.rules, T.categories, { scope: this.vt.tax_scope, date: this.v.voucher_date, line_kind: l.line_kind, division, metal_form: l.metal_form, purity: TaxEngine.normPurity(l.purity), party_registered: reg, party_foreign: this.party ? false : false }).category;
        }
      }
      const input = { ...l, metal_amount: l.rate_basis === 'lump' ? Number(l.entry_amount) || 0 : undefined, making_amount: 0 };
      const c = TaxEngine.computeLine(input, cat, { stdRate, rcmMakingStandard: rcmMaking, discountOnMakingOnly: makingOnly });
      if (!cat) { c.tax_code = null; c.vat_amount = 0; c.rcm_amount = 0; c.total = c.taxable; }
      Object.assign(l, { pure_wt: c.pure_wt, metal_amount: c.metal_amount, making_amount: c.making_amount, amount: c.amount, taxable: c.taxable, tax_code: c.tax_code, tax_kind: c.tax_kind, vat_rate: c.vat_rate, vat_amount: c.vat_amount, rcm_amount: c.rcm_amount, total: c.total });
      tot.gross += c.amount; tot.disc += c.discount; tot.taxable += c.taxable; tot.vat += c.vat_amount; tot.rcm += c.rcm_amount; tot.net += c.total;
    }
    tot.net = r2(tot.net + (Number(this.v.round_off) || 0));
    const rate = Number(this.v.exchange_rate) || 1;
    tot.paid = r2(this.payments.reduce((a, p) => a + (Number(p.amount) || 0) * (Number(p.exchange_rate) || rate), 0));
    if (['receipt', 'payment'].includes(this.cat) && !this.lines.length) tot.net = r2(tot.paid / rate);
    tot.base = r2(tot.net * rate);
    this.tot = tot;
    return tot;
  }

  // ---------------- render ----------------
  render() {
    const v = this.v, vt = this.vt;
    this.el.innerHTML = '';
    const status = h('span', null, UI.badge(v.status), v.approval_status && v.approval_status !== 'none' ? ' ' : '', v.approval_status && v.approval_status !== 'none' ? UI.badge(v.approval_status) : '',
      v.transfer_status && v.transfer_status !== 'none' ? h('span', null, ' ', UI.badge(v.transfer_status)) : '');
    const perm = Vouchers.permFor(this.cat);
    const canCreate = can(perm + '.create');
    const ok = (fn, show) => show ? fn : null; // null = button shown disabled (as in the desktop ribbon)
    const isSale = ['sales', 'sales_return'].includes(this.cat);
    const ribbon = UI.entryRibbon({
      new: ok(() => Vouchers.edit(vt.code), canCreate && this.cat !== 'transfer_in'),
      edit: null,
      delete: ok(() => this.cancelDoc(), v.id && (v.status === 'posted' && can(perm + '.cancel') || v.status === 'draft')),
      refresh: ok(() => this.init(v.id), !!v.id),
      search: () => Vouchers.list(vt.code),
      first: () => this.navigate('first'), prev: () => this.navigate('prev'), next: () => this.navigate('next'), last: () => this.navigate('last'),
      print: ok(() => this.printDialog(), !!v.id),
      ...(isSale ? { certificate: ok(() => this.printDialog(), !!v.id) } : {}),
      audit: ok(() => Admin.audit({ entity: 'voucher', entity_id: v.id }), !!v.id && can('audit.view')),
      post: ok(() => this.save(true), !this.ro && canCreate),
      attach: null,
      log: ok(() => this.showGl(), !!v.id && v.status !== 'draft'),
      copy: ok(() => this.copy(), !!v.id && canCreate),
      exit: () => this.tab.close()
    });
    ribbon.btn('Delete') && (ribbon.btn('Delete').title = 'Cancel document');
    ribbon.btn('Log') && (ribbon.btn('Log').title = 'Accounting entries (GL)');
    ribbon.btn('Post') && (ribbon.btn('Post').title = 'Save & Post (F9)');
    // workflow actions that only apply to some documents
    const wf = [
      [v.id && v.status === 'draft' && v.approval_status === 'pending' && can('approve.vouchers'), 'Approve & Post', 'approve', () => this.approve()],
      [v.id && v.status === 'draft' && v.approval_status === 'pending' && can('approve.vouchers'), 'Reject', 'cancel', () => this.reject()],
      [v.voucher_type === 'BTO' && v.transfer_status === 'in_transit' && can('transfers.receive') && App.session.user.branches.includes(v.to_branch_id), 'Approve & Receive', 'approve', () => this.receive()],
      [v.voucher_type === 'PRF' && v.id && !v.converted_voucher_id && v.status !== 'cancelled', 'Convert to Invoice', 'post', () => this.convert()]].filter(x => x[0]);
    if (wf.length) {
      const g = h('div.rgroup');
      wf.forEach(([, label, icon, fn]) => g.append(h('button.rbtn', { onclick: fn }, Icons.svg(icon, 32), h('span', null, label))));
      const body = ribbon.querySelector('.ribbon-body'); body.insertBefore(g, body.lastElementChild);
    }
    this.banner = h('div');
    const saveBtn = (label, cls, fn) => h('button.btn' + (cls ? '.' + cls : ''), { onclick: fn, disabled: this.ro || !canCreate }, label);
    this.el.append(h('div.entrywin', null, ribbon,
      h('div.entry-body', null,
        h('div.v-title', null, h('b', null, vt.name), h('span.no', null, v.voucher_no || 'NEW'), status),
        v.status === 'cancelled' && v.extra && v.extra.cancel_reason ? h('div.banner.bad', null, `Cancelled by ${v.extra.cancelled_by || ''}: ${v.extra.cancel_reason}`) : null,
        v.converted_no ? h('div.banner.ok', null, 'Converted to invoice ', h('b', null, v.converted_no)) : null,
        this.banner,
        h('div.card', null, h('h3', null, this.isAcc ? 'Voucher Details' : 'Invoice Details'), this.renderHeader()),
        (() => { const c = this.isAcc ? this.renderAccountLines() : this.renderItemLines(); c.prepend(h('h3', null, this.isAcc ? 'Account Lines' : 'Line Items')); return c; })(),
        h('div.v-foot', null, h('div.col', null, this.hasPay ? this.renderPayments() : null, this.renderAllocations(), this.renderNarration()), this.totalsEl = h('div.totals'))),
      h('div.entry-foot', null, h('div.grow'),
        saveBtn('Save & New', '', async () => { if (await this.save(false)) Vouchers.edit(vt.code); }),
        saveBtn('Save', 'primary', () => this.save(false)),
        h('button.btn', { onclick: () => this.tab.close() }, 'Cancel')),
      UI.modeBar(this.ro ? 'View' : (v.id ? 'Edit' : 'New'), this.ro ? 'Posted documents are read-only - use Delete to cancel' : 'Save keeps a draft - Post (F9) updates stock and accounts')));
    this.renderBanner();
    this.refreshTotals();
    this.el.onkeydown = e => { if (e.key === 'F9' && !this.ro) { e.preventDefault(); this.save(true); } };
  }

  renderBanner() {
    if (!this.banner) return;
    this.banner.innerHTML = '';
    const b = this.partyBal;
    if (b && !(this.party && this.party.is_walkin)) {
      const over = Number(b.credit_limit) > 0 && b.balance > Number(b.credit_limit);
      this.banner.append(h('div.banner.' + (over || b.overdue > 0 ? 'warn' : 'info'), null, h('b', null, b.code + ' - ' + b.name), 'Balance: ', h('b', null, fmt.money(Math.abs(b.balance)) + (b.balance >= 0 ? ' DR' : ' CR')),
        Number(b.credit_limit) ? h('span', null, 'Credit limit: ' + fmt.money(b.credit_limit)) : null, b.overdue > 0 ? h('b', null, '⚠ Overdue: ' + fmt.money(b.overdue)) : null, over ? h('b', null, '⚠ Over credit limit') : null,
        b.metals.length ? h('span', null, 'Metal: ' + b.metals.map(m => `${m.name} ${fmt.wt(Math.abs(m.bal))} g ${m.bal > 0 ? 'DR (party owes)' : 'CR (we owe)'}`).join(' · ')) : null,
        this.party && Number(this.party.vat_registered) ? h('span', null, 'VAT registered · TRN ' + (this.party.trn || '—')) : h('span', null, 'Not VAT registered')));
    }
    if (this.vt.code === 'BRC' && this.party && !Number(this.party.vat_registered)) this.banner.append(h('div.banner.bad', null, 'B2B (RCM) sales require a VAT-registered customer with TRN.'));
    if (this.vt.code === 'EXS' && !this.v.extra.export_evidence) this.banner.append(h('div.banner.warn', null, 'Zero-rating requires export evidence (exit / customs documents). Record it below or override the VAT treatment.'));
  }

  renderHeader() {
    const v = this.v, ro = this.ro;
    const f = [];
    const set = (k) => (val) => { v[k] = val; this.tab.dirty = true; };
    f.push(UI.field('Voucher No', h('input', { value: v.voucher_no || '(auto)', readonly: true })));
    const date = h('input', { type: 'date', value: String(v.voucher_date).slice(0, 10), readonly: ro, onchange: e => { v.voucher_date = e.target.value; this.refreshTotals(); } });
    f.push(UI.field('Date', date));
    f.push(UI.field('Branch', h('input', { value: v.branch_code || App.session.branch.code, readonly: true })));
    if (!['journal', 'opening', 'transfer_out', 'transfer_in', 'transfer_return', 'adjustment', 'opening_metal', 'opening_stock', 'pdc', 'closing', 'manufacturing', 'dismantle'].includes(this.cat)) {
      const pc = UI.combo({ source: this.partySource(), value: v.party_id, disabled: ro, placeholder: 'Select party (type to search)…', onChange: async (val, o) => {
        v.party_id = val || null; v.party_name = o ? o.label.replace(/^[^-]+ - /, '') : ''; await this.loadParty(val); this.refreshTotals(); this.renderAllocationsInto();
      } });
      f.push(h('label.field.span2', null, (this.partyKind === 'supplier' ? 'Supplier' : this.partyKind === 'customer' ? 'Customer' : 'Party') + ' *', h('div.flex', null, h('div.grow', null, pc),
        !ro && can('parties.edit') ? h('button.btn.sm', { title: 'New party', onclick: () => this.quickParty() }, '+') : null)));
      if (['POS', 'SAL', 'RSL', 'SRT', 'SHP', 'PRF'].includes(this.vt.code)) {
        f.push(UI.field('Walk-in name', h('input', { value: v.party_name || '', readonly: ro, oninput: e => { v.party_name = e.target.value; } })));
        f.push(UI.field('Phone', h('input', { value: v.party_phone || '', readonly: ro, oninput: e => { v.party_phone = e.target.value; } })));
      }
    }
    if (['transfer_out', 'transfer_return'].includes(this.cat) || this.vt.code === 'BTI') {
      f.push(h('label.field.span2', null, this.cat === 'transfer_return' ? 'Return to (original) branch *' : 'To Branch *', UI.combo({ source: 'ref:branches', value: v.to_branch_id, disabled: ro, onChange: set('to_branch_id') })));
    }
    if (!['transfer_out', 'transfer_in', 'transfer_return', 'adjustment', 'opening_stock', 'opening_metal', 'metal_receipt', 'metal_payment', 'consignment_out', 'consignment_return'].includes(this.cat)) {
      const rate = h('input', { type: 'number', value: v.exchange_rate, readonly: ro, oninput: e => { v.exchange_rate = Number(e.target.value) || 1; this.refreshTotals(); } });
      f.push(UI.field('Currency', UI.combo({ source: 'ref:currencies', value: v.currency, disabled: ro, onChange: (val, o) => { v.currency = val || 'AED'; v.exchange_rate = o ? Number(o.rate) : 1; rate.value = v.exchange_rate; this.refreshTotals(); } })));
      f.push(UI.field('Exchange Rate', rate));
    }
    if (['sales', 'proforma', 'consignment_out', 'sales_return'].includes(this.cat)) f.push(UI.field('Salesperson', UI.combo({ source: 'ref:employees', value: v.salesperson_id, allowEmpty: true, disabled: ro, onChange: set('salesperson_id') })));
    if (['purchase', 'consignment_in', 'purchase_return'].includes(this.cat)) {
      f.push(UI.field('Supplier Invoice No', h('input', { value: v.supplier_invoice_no || '', readonly: ro, oninput: e => { v.supplier_invoice_no = e.target.value; } })));
      f.push(UI.field('Supplier Inv. Date', h('input', { type: 'date', value: String(v.supplier_invoice_date || '').slice(0, 10), readonly: ro, onchange: e => { v.supplier_invoice_date = e.target.value; } })));
    }
    if (['sales', 'purchase'].includes(this.cat)) f.push(UI.field('Credit Days', h('input', { type: 'number', value: v.payment_terms || '', readonly: ro, oninput: e => { v.payment_terms = Number(e.target.value) || 0; } })));
    f.push(UI.field('Reference', h('input', { value: v.reference || '', readonly: ro, oninput: e => { v.reference = e.target.value; } })));
    f.push(UI.field('Cost Centre', UI.combo({ source: 'ref:cost_centres', value: v.cost_centre_id, allowEmpty: true, disabled: ro, onChange: set('cost_centre_id') })));
    if (v.linked_no || this.vt.is_return || ['credit_note', 'debit_note'].includes(this.cat)) {
      f.push(h('label.field.span2', null, 'Against original document', h('div.flex', null, h('input', { value: v.linked_no || '', readonly: true, placeholder: 'none' }),
        !ro && this.vt.return_of ? h('button.btn.sm', { onclick: () => this.loadOriginal() }, 'Load original…') : null)));
    }
    // extra fields
    const X = v.extra;
    const ex = (label, key, wide) => { const i = h('input', { value: X[key] || '', readonly: ro, oninput: e => { X[key] = e.target.value; if (key === 'export_evidence') this.renderBanner(); } }); return h('label.field' + (wide ? '.span2' : ''), null, label, i); };
    if (['EXS', 'EXR'].includes(this.vt.code)) f.push(ex('Shipping details (AWB / carrier)', 'shipping', true), ex('Export evidence', 'export_evidence', true), ex('Customs / exit document', 'customs_doc', true));
    if (['IMP', 'IMR', 'PUR', 'OSP'].includes(this.vt.code)) f.push(ex('Customs declaration no', 'customs_declaration', true), ex('Bill of entry / AWB', 'bill_of_entry', true), ex('Country of origin', 'origin_country'), ex('Customs declaration date', 'customs_date'));
    if (this.cat === 'metal_receipt') {
      const s = h('select', { disabled: ro, onchange: e => { X.purpose = e.target.value; } }, ['from customer', 'from supplier', 'for manufacturing', 'against exchange', 'for repair', 'on consignment', 'other'].map(o => h('option', { selected: X.purpose === o }, o)));
      if (!X.purpose) X.purpose = 'from customer';
      f.push(h('label.field.span2', null, 'Purpose', s));
    }
    if (['POS', 'SAL'].includes(this.vt.code)) {
      X.tourist = X.tourist || {};
      const t = X.tourist;
      const chk = h('input', { type: 'checkbox', checked: !!t.enabled, disabled: ro, onchange: e => { t.enabled = e.target.checked; tf.classList.toggle('hidden', !t.enabled); } });
      const tf = h('div.flex' + (t.enabled ? '' : '.hidden'), null, ...['passport', 'nationality', 'tag'].map(k => h('input', { placeholder: { passport: 'Passport no', nationality: 'Nationality', tag: 'Refund tag no' }[k], value: t[k] || '', readonly: ro, oninput: e => { t[k] = e.target.value; } })));
      f.push(h('label.field.span3', null, h('span.flex', null, chk, 'Tourist VAT refund (Planet / Tax-free)'), tf));
    }
    if (this.cat === 'opening') {
      const c = h('input', { type: 'checkbox', checked: X.auto_balance !== false, disabled: ro, onchange: e => { X.auto_balance = e.target.checked; } });
      X.auto_balance = X.auto_balance !== false;
      f.push(h('label.field.check.span2', null, c, 'Auto-balance difference to Opening Balance Equity'));
    }
    return h('div.v-head', null, f);
  }

  quickParty() { Crud.open(this.partyKind === 'supplier' ? 'suppliers' : 'customers'); }

  // ---------------- item lines ----------------
  renderItemLines() {
    const wrap = h('div.card');
    const add = k => { this.lines.push(this.newLine(k)); this.renderLinesInto(); setTimeout(() => { const r = this.linesBody.lastElementChild; r && r.querySelector('input:not([readonly]), .combo input') && r.querySelector('input:not([readonly]), .combo input').focus(); }, 30); };
    const kindBtns = this.ro ? [] : [
      this.kinds.includes('product') ? h('button.btn.sm', { onclick: () => add('product') }, '+ Code') : null,
      this.kinds.includes('product') ? h('button.btn.sm', { onclick: () => this.searchProducts() }, '🔍 Find codes') : null,
      this.kinds.includes('metal') ? h('button.btn.sm', { onclick: () => add('metal') }, '+ Metal') : null,
      this.kinds.includes('service') ? h('button.btn.sm', { onclick: () => add('service') }, '+ Service') : null,
      this.kinds.includes('charge') ? h('button.btn.sm', { onclick: () => add('charge') }, '+ Import charge') : null,
      ['sales'].includes(this.cat) && this.kinds.includes('product') ? h('button.btn.sm', { onclick: () => this.addConsignmentItems() }, 'Consignment items of party') : null,
      ['purchase', 'consignment_in', 'opening_stock'].includes(this.cat) ? h('button.btn.sm.gold', { onclick: () => this.createCode() }, '+ New product code') : null];
    wrap.append(h('div.section-t', null, 'Item Details', h('span', { style: { marginLeft: 'auto', display: 'flex', gap: '6px' } }, kindBtns)));
    const cols = this.lineCols();
    this.linesHead = h('tr', null, cols.map(c => h('th', { class: c.num ? 'num' : '', style: c.w ? { minWidth: c.w + 'px' } : null }, c.label)));
    this.linesBody = h('tbody');
    wrap.append(h('div', { style: { overflowX: 'auto' } }, h('table.lines', null, h('thead', null, this.linesHead), this.linesBody)));
    this.renderLinesInto();
    return wrap;
  }

  lineCols() {
    const fx = this.isFixing;
    const C = [{ k: 'idx', label: '#', w: 28 }, { k: 'pic', label: '', w: 36 }, { k: 'item', label: 'Code / Item', w: 210 }, { k: 'desc', label: 'Description', w: 240 }];
    if (this.cat === 'adjustment') C.push({ k: 'adjust', label: 'Action', w: 120 });
    if (!fx) C.push({ k: 'pcs', label: 'Pcs', num: 1, w: 55 }, { k: 'gross_wt', label: 'Gross Wt', num: 1, w: 85 }, { k: 'purity', label: 'Purity ‰', num: 1, w: 70 });
    C.push({ k: 'pure_wt', label: fx ? 'Fix Weight (pure g)' : 'Pure Wt', num: 1, w: 90 });
    if (!fx) C.push({ k: 'carat', label: 'Carat', num: 1, w: 70 });
    if (!['transfer_out', 'transfer_return', 'consignment_return', 'consignment_in_return'].includes(this.cat)) {
      if (!fx) C.push({ k: 'basis', label: 'Rate on', w: 80 });
      C.push({ k: 'rate', label: 'Rate', num: 1, w: 90 });
      if (!fx && ['sales', 'proforma', 'sales_return', 'purchase', 'purchase_return'].includes(this.cat)) C.push({ k: 'making', label: 'Making/g', num: 1, w: 75 });
      C.push({ k: 'amount', label: 'Amount', num: 1, w: 105 });
      if (['sales', 'proforma', 'purchase'].includes(this.cat)) C.push({ k: 'disc', label: 'Disc', num: 1, w: 75 });
      if (this.taxed) C.push({ k: 'vat', label: 'VAT', w: 60 }, { k: 'vat_amt', label: 'VAT Amt', num: 1, w: 85 });
      C.push({ k: 'total', label: 'Total', num: 1, w: 105 });
    }
    C.push({ k: 'del', label: '', w: 28 });
    return C;
  }

  renderLinesInto() {
    this.compute();
    const body = this.linesBody; body.innerHTML = '';
    const cols = this.lineCols();
    this.lines.forEach((l, i) => body.append(this.lineRow(l, i, cols)));
    if (!this.lines.length) body.append(h('tr', null, h('td', { colspan: cols.length, class: 'center muted', style: { padding: '18px' } }, this.ro ? 'No lines' : 'Add lines using the buttons above — scan / type a product code and press Enter')));
    this.refreshTotals(true);
  }

  lineRow(l, i, cols) {
    const ro = this.ro;
    const tr = h('tr');
    const upd = (k, isNum) => e => { l[k] = isNum ? (e.target.value === '' ? null : Number(e.target.value)) : e.target.value; this.recalcRow(); };
    const numIn = (k, opts = {}) => h('input', { type: 'number', value: l[k] ?? '', readonly: ro || opts.ro, step: 'any', oninput: upd(k, true), onkeydown: e => this.gridKey(e, l) });
    const cell = {
      idx: () => h('td.idx', null, i + 1),
      pic: () => h('td', null, l._product && l._product.picture_resolved ? h('img.thumb', { src: picUrl(l._product.picture_resolved), onerror: e => e.target.remove() }) : ''),
      item: () => {
        if (l.line_kind === 'product') {
          const inp = h('input', { value: l._product ? l._product.code : (l.code_input || ''), readonly: ro || (l._product && l.source_line_id), placeholder: 'Code / barcode ⏎', class: 'mono',
            onkeydown: async e => { if (e.key === 'Enter') { e.preventDefault(); await this.lookupCode(l, inp.value); } if (e.key === 'F2') { e.preventDefault(); this.searchProducts(l); } } , onblur: async () => { if (inp.value && (!l._product || l._product.code !== inp.value)) await this.lookupCode(l, inp.value); } });
          return h('td', null, inp);
        }
        if (l.line_kind === 'metal') {
          const ms = h('select', { disabled: ro, style: { width: '82px' }, onchange: e => { l.metal_type_id = Number(e.target.value); l.purity_id = null; this.renderLinesInto(); } }, this.metals.map(m => h('option', { value: m.value, selected: String(m.value) === String(l.metal_type_id) }, m.label)));
          if (this.isFixing) return h('td', null, ms);
          const ps = h('select', { disabled: ro, style: { width: '118px' }, onchange: e => { l.purity_id = Number(e.target.value) || null; const p = this.purities.find(x => String(x.value) === e.target.value); if (p && !l.purity) l.purity = p.std_purity; else if (p) l.purity = p.std_purity; this.renderLinesInto(); } },
            h('option', { value: '' }, 'Purity…'), this.purities.filter(p => String(p.metal_type_id) === String(l.metal_type_id)).map(p => h('option', { value: p.value, selected: String(p.value) === String(l.purity_id) }, p.label)));
          return h('td', null, h('div.flex', { style: { gap: '2px' } }, ms, ps));
        }
        if (l.line_kind === 'service') return h('td', null, UI.combo({ source: 'ref:services', value: l.service_id, disabled: ro, onChange: (val, o) => { l.service_id = val; if (o) { l.description = l.description || o.name; if (!l.entry_amount) l.entry_amount = Number(o.default_rate) || 0; } this.renderLinesInto(); } }));
        if (l.line_kind === 'charge') return h('td', null, UI.combo({ source: 'ref:accounts', value: l.account_id, disabled: ro, placeholder: 'Credit account (payable)', onChange: val => { l.account_id = val; } }));
        return h('td');
      },
      desc: () => {
        if (l.line_kind === 'metal' && !this.isFixing) return h('td', null, h('div.flex', { style: { gap: '2px' } }, h('select', { disabled: ro, style: { width: '92px' }, onchange: e => { l.metal_form = e.target.value; this.recalcRow(); } }, METAL_FORMS.map(f => h('option', { selected: l.metal_form === f }, f))),
          h('input', { value: l.description || '', readonly: ro, placeholder: 'Description', oninput: e => { l.description = e.target.value; } })));
        if (l.line_kind === 'metal' && this.isFixing) return h('td', null, h('div.flex', { style: { gap: '2px' } }, h('select', { disabled: ro, style: { width: '92px' }, onchange: e => { l.metal_form = e.target.value; this.recalcRow(); } }, METAL_FORMS.map(f => h('option', { selected: l.metal_form === f }, f))), h('input', { value: l.description || '', readonly: ro, placeholder: 'Description', oninput: e => { l.description = e.target.value; } })));
        return h('td', null, h('input', { value: l.description || '', readonly: ro, oninput: e => { l.description = e.target.value; } }));
      },
      adjust: () => h('td', null, h('select', { disabled: ro, onchange: e => { l.extra.adjust = e.target.value; } }, (l.line_kind === 'metal' ? ['loss', 'gain'] : ['write_off', 'damaged', 'restore', 'found', 'location']).map(a => h('option', { selected: l.extra.adjust === a, value: a }, fmt.label(a))))),
      pcs: () => h('td', null, l.line_kind === 'metal' || l.line_kind === 'charge' ? '' : numIn('pcs')),
      gross_wt: () => h('td', null, l.line_kind === 'product' || l.line_kind === 'metal' ? numIn('gross_wt') : ''),
      purity: () => h('td', null, l.line_kind === 'metal' ? numIn('purity') : ''),
      pure_wt: () => this.isFixing ? h('td', null, h('input', { type: 'number', value: l.gross_wt ?? '', readonly: ro, oninput: e => { l.gross_wt = Number(e.target.value) || 0; l.purity = 1000; this.recalcRow(); } })) : h('td.ro', null, l.line_kind === 'metal' ? fmt.wt(l.pure_wt) : ''),
      carat: () => h('td', null, l.line_kind === 'product' ? numIn('carat') : ''),
      basis: () => h('td', null, ['charge', 'service'].includes(l.line_kind) ? '' : h('select', { disabled: ro, onchange: e => { l.rate_basis = e.target.value; if (l.rate_basis === 'lump') l.entry_amount = l.amount; this.renderLinesInto(); } },
        (l.line_kind === 'metal' ? ['pure', 'gram', 'lump'] : ['lump', 'pcs', 'carat', 'gram']).map(b => h('option', { value: b, selected: l.rate_basis === b }, { lump: 'Lump sum', pcs: 'per pc', carat: 'per ct', gram: 'per g', pure: 'per pure g' }[b])))),
      rate: () => h('td', null, l.rate_basis === 'lump' || ['charge', 'service'].includes(l.line_kind) ? '' : numIn('rate')),
      making: () => h('td', null, l.line_kind === 'metal' || (l.line_kind === 'product' && l.rate_basis === 'gram') ? numIn('making_rate') : ''),
      amount: () => (l.rate_basis === 'lump' || ['charge', 'service'].includes(l.line_kind)) ? h('td', null, h('input', { type: 'number', value: l.entry_amount ?? '', readonly: ro, oninput: e => { l.entry_amount = Number(e.target.value) || 0; this.recalcRow(); }, onkeydown: e => this.gridKey(e, l) })) : h('td.ro', { 'data-k': 'amount' }, fmt.money(l.amount)),
      disc: () => h('td', null, l.line_kind === 'charge' ? '' : numIn('discount')),
      vat: () => h('td', { style: { cursor: !ro && can('tax.override') ? 'pointer' : 'default', textAlign: 'center' }, title: 'Click to override VAT treatment', onclick: () => !ro && l.line_kind !== 'charge' && this.overrideTax(l) },
        l.line_kind === 'charge' ? '' : h('span.badge', { 'data-k': 'tax_code', style: Number(l.tax_overridden) ? { background: '#fde3c2' } : null }, l.tax_code || '—')),
      vat_amt: () => h('td.ro', { 'data-k': 'vat_amount' }, l.line_kind === 'charge' ? '' : Number(l.vat_amount) || !l.rcm_amount ? fmt.money(l.vat_amount) : 'RCM ' + fmt.money(l.rcm_amount)),
      total: () => h('td.ro', { 'data-k': 'total' }, fmt.money(l.total)),
      del: () => h('td.del', null, ro ? '' : h('button.del-btn', { title: 'Remove line', onclick: () => { this.lines.splice(this.lines.indexOf(l), 1); this.renderLinesInto(); } }, '✕'))
    };
    cols.forEach(c => tr.append(cell[c.k]()));
    l._tr = tr;
    return tr;
  }

  gridKey(e, l) {
    if (e.key === 'Enter' && !e.shiftKey) {
      const inputs = [...this.linesBody.querySelectorAll('input:not([readonly]), select:not([disabled])')];
      const i = inputs.indexOf(e.target);
      if (i >= 0 && inputs[i + 1]) { e.preventDefault(); inputs[i + 1].focus(); inputs[i + 1].select && inputs[i + 1].select(); }
    }
  }

  recalcRow() {
    this.compute();
    for (const l of this.lines) {
      if (!l._tr) continue;
      const set = (k, v) => { const c = l._tr.querySelector(`[data-k="${k}"]`); if (c) c.textContent = v; };
      set('amount', fmt.money(l.amount)); set('total', fmt.money(l.total)); set('tax_code', l.tax_code || '—');
      set('vat_amount', Number(l.vat_amount) || !l.rcm_amount ? fmt.money(l.vat_amount) : 'RCM ' + fmt.money(l.rcm_amount));
      const pw = l._tr.querySelector('td.ro'); if (l.line_kind === 'metal' && pw && !this.isFixing) pw.textContent = fmt.wt(l.pure_wt);
    }
    this.tab.dirty = true;
    this.refreshTotals(true);
  }

  async lookupCode(l, code) {
    code = String(code || '').trim();
    if (!code) return;
    const p = await apiT('products.find', code);
    if (!p) {
      if (['purchase', 'consignment_in', 'opening_stock'].includes(this.cat) && await UI.confirm(`Code ${code} does not exist. Create it now?`)) return this.createCode(code, l);
      return UI.toast(`Code ${code} not found`, 'warn');
    }
    if (this.lines.some(x => x !== l && x._product && x._product.id === p.id)) return UI.toast(`${p.code} is already on this document`, 'warn');
    this.applyProduct(l, p);
    this.renderLinesInto();
    if (!this.ro && l === this.lines[this.lines.length - 1] && !['purchase'].includes(this.cat)) { this.lines.push(this.newLine('product')); this.renderLinesInto(); setTimeout(() => { const r = this.linesBody.lastElementChild; r && r.querySelector('input.mono') && r.querySelector('input.mono').focus(); }, 20); }
  }

  applyProduct(l, p) {
    l._product = p; l.product_id = p.id; l.division_code = p.division_code;
    l.description = l.description || p.description;
    const bal = p.balance || {};
    l.pcs = Number(bal.pcs) > 0 ? bal.pcs : (p.pcs || 1);
    l.gross_wt = Number(p.gross_wt) || 0; l.carat = Number(bal.carat) > 0 ? bal.carat : (Number(p.carat_wt) || 0);
    l.rate_basis = 'lump';
    const sale = ['sales', 'proforma', 'consignment_out', 'sales_return'].includes(this.cat);
    l.entry_amount = sale ? (Number(p.selling_amount) || Number(p.tag_price) || 0) : (['purchase', 'opening_stock', 'consignment_in'].includes(this.cat) ? Number(p.cost) || 0 : Number(p.cost) || 0);
    const warn = [];
    if (sale && !['available', 'reserved', 'consignment'].includes(p.status)) warn.push(`status is ${p.status}`);
    if (this.cat === 'purchase' && p.status !== 'draft' && p.ownership !== 'consignment_in') warn.push('already in stock');
    if (sale && p.branch_id && p.branch_id !== App.session.branch.id) warn.push('at branch ' + p.branch_code);
    if (warn.length) UI.toast(`${p.code}: ${warn.join(', ')}`, 'warn');
  }

  async searchProducts(targetLine) {
    const statusFor = { sales: ['available', 'reserved', 'consignment'], proforma: ['available', 'reserved'], consignment_out: ['available'], transfer_out: ['available'], transfer_return: ['available'], purchase: ['draft'],
      purchase_return: ['available'], consignment_in: ['draft'], consignment_in_return: ['available'], opening_stock: ['draft'], sales_return: ['sold'], consignment_return: ['consignment'], adjustment: null };
    const st = statusFor[this.cat];
    const search = UI.input({ type: 'search', placeholder: 'Code, description, certificate, serial…' });
    const div = h('select', null, h('option', { value: '' }, 'All divisions'), Object.entries(DIV_NAMES).map(([d, n]) => h('option', { value: d }, d + ' - ' + n)));
    const grid = UI.grid({ selectable: true, height: '55vh', columns: [{ key: 'picture_path', label: '', type: 'image' }, { key: 'code', label: 'Code' }, { key: 'division_code', label: 'Div' }, { key: 'description', label: 'Description', width: 240 },
      { key: 'status', label: 'Status', type: 'badge' }, { key: 'branch_code', label: 'Branch' }, { key: 'gross_wt', label: 'Gross', type: 'wt' }, { key: 'carat_wt', label: 'Carat', type: 'wt' }, { key: 'certificate_no', label: 'Cert' },
      { key: 'tag_price', label: 'Tag Price', type: 'money' }, { key: 'cost', label: 'Cost', type: 'money' }], rows: [] });
    const load = async () => grid.setRows(await apiT('products.list', { search: search.value, division: div.value || undefined, status: st || undefined, branch_id: ['sales', 'consignment_out', 'transfer_out', 'purchase_return'].includes(this.cat) ? App.session.branch.id : undefined, limit: 500 }) || []);
    search.addEventListener('keydown', e => { if (e.key === 'Enter') load(); });
    div.addEventListener('change', load);
    UI.modal({ title: 'Find product codes', width: 1100, body: h('div.col', null, h('div.flex', null, search, div, h('button.btn', { onclick: load }, 'Search')), grid),
      buttons: [{ label: 'Cancel' }, { label: 'Add selected', cls: 'primary', onClick: async () => {
        const sel = grid.selected();
        for (const r of sel) {
          if (this.lines.some(x => x._product && x._product.id === r.id)) continue;
          const p = await api('products.find', r.code);
          let l = targetLine && !targetLine.product_id ? targetLine : null;
          if (!l) { l = this.lines.find(x => x.line_kind === 'product' && !x.product_id); }
          if (!l) { l = this.newLine('product'); this.lines.push(l); }
          this.applyProduct(l, p); targetLine = null;
        }
        this.renderLinesInto();
      } }] });
    load();
  }

  async addConsignmentItems() {
    if (!this.v.party_id) return UI.toast('Select the consignee (customer) first', 'warn');
    const rows = await apiT('products.list', { status: 'consignment', consignee_id: this.v.party_id });
    if (!rows || !rows.length) return UI.toast('No items on consignment with this party', 'warn');
    for (const r of rows) { if (this.lines.some(x => x.product_id === r.id)) continue; const p = await api('products.find', r.code); const l = this.newLine('product'); this.applyProduct(l, p); this.lines.push(l); }
    this.lines = this.lines.filter(l => !(l.line_kind === 'product' && !l.product_id));
    this.renderLinesInto();
  }

  async createCode(code, line) {
    const div = await new Promise(res => {
      let done = false;
      UI.modal({ title: 'New product code - choose division', width: 420, onClose: () => !done && res(null), body: h('div.col', null, ['D Jewellery', 'W Watches', 'L Diamonds / Loose stones', 'C Color stones', 'P Pearls', 'M Manufactured'].map(d => h('button.btn', { onclick: e => { done = true; res(d[0]); e.target.closest('.modal-back').remove(); } }, d))), buttons: [{ label: 'Cancel' }] });
    });
    if (!div) return;
    Products.form(div, null, { code, modal: true, onSaved: async (saved) => {
      const p = await api('products.find', saved.code);
      let l = line || this.lines.find(x => x.line_kind === 'product' && !x.product_id);
      if (!l) { l = this.newLine('product'); this.lines.push(l); }
      this.applyProduct(l, p); this.renderLinesInto();
    } });
  }

  async overrideTax(l) {
    if (!can('tax.override')) return UI.toast('You are not permitted to override VAT', 'warn');
    const sel = UI.combo({ source: 'ref:tax_categories', value: l.tax_code });
    const reason = UI.input({ value: l.override_reason || '' });
    UI.modal({ title: 'Override VAT treatment', width: 460, body: h('div.col', null, h('div.muted', null, `Current: ${l.tax_code || '-'}${Number(l.tax_overridden) ? ' (overridden)' : ' (from rules)'}`), UI.field('VAT category', sel), UI.field('Reason (mandatory, audited)', reason)),
      buttons: [{ label: 'Cancel' }, { label: 'Use rule (remove override)', onClick: () => { l.tax_overridden = 0; l.override_reason = null; this.renderLinesInto(); } },
        { label: 'Apply override', cls: 'primary', onClick: () => { if (!reason.value.trim()) { UI.toast('Reason is required', 'warn'); return false; } l.tax_code = sel.value; l.tax_overridden = 1; l.override_reason = reason.value.trim(); this.renderLinesInto(); } }] });
  }

  async loadOriginal() {
    const types = (this.vt.return_of || '').split(',');
    const list = await apiT('vouchers.list', { types, status: 'posted', party_id: this.v.party_id || undefined, from: '2000-01-01', limit: 300 });
    if (!list) return;
    const grid = UI.grid({ height: '50vh', columns: [{ key: 'voucher_date', label: 'Date', type: 'date' }, { key: 'voucher_no', label: 'Doc No' }, { key: 'party_name', label: 'Party', width: 220 }, { key: 'to_branch', label: 'To' }, { key: 'net_total', label: 'Amount', type: 'money' }],
      rows: this.cat === 'transfer_return' ? list.filter(r => r.transfer_status === 'received' && r.to_branch === App.session.branch.code) : list,
      onOpen: async r => { m.close(); await this.pickReturnLines(r.id); } });
    const m = UI.modal({ title: 'Select original document (double-click)', width: 800, body: grid });
  }

  async pickReturnLines(id) {
    const o = await api('vouchers.returnable', id);
    const rows = o.lines.map(l => ({ ...l, _sel: true, _pcs: l.line_kind === 'product' ? (l.remaining_pcs || 0) : 0, _wt: l.line_kind === 'metal' ? l.remaining_wt : 0 }));
    const tbl = h('table.lines', null, h('thead', null, h('tr', null, ['', 'Item', 'Description', 'Sold pcs', 'Returnable pcs', 'Return pcs', 'Returnable wt', 'Return wt', 'Amount'].map(x => h('th', null, x)))),
      h('tbody', null, rows.map(r => h('tr', null, h('td', null, h('input', { type: 'checkbox', checked: true, onchange: e => { r._sel = e.target.checked; } })), h('td', null, r.product_code || r.metal_name || r.service_code), h('td', null, r.description || ''),
        h('td.ro', null, fmt.num(r.pcs)), h('td.ro', null, fmt.num(r.remaining_pcs)), h('td', null, r.line_kind === 'product' ? h('input', { type: 'number', value: r._pcs, oninput: e => { r._pcs = Number(e.target.value); } }) : ''),
        h('td.ro', null, r.line_kind === 'metal' ? fmt.wt(r.remaining_wt) : ''), h('td', null, r.line_kind === 'metal' ? h('input', { type: 'number', value: r._wt, oninput: e => { r._wt = Number(e.target.value); } }) : ''), h('td.ro', null, fmt.money(r.taxable))))));
    UI.modal({ title: `Return against ${o.voucher_no}`, width: 900, body: tbl, buttons: [{ label: 'Cancel' }, { label: 'Add to return', cls: 'primary', onClick: () => {
      this.v.linked_voucher_id = o.id; this.v.linked_no = o.voucher_no;
      if (!this.v.party_id && o.party_id) { this.v.party_id = o.party_id; this.loadParty(o.party_id); }
      if (this.cat === 'transfer_return') this.v.to_branch_id = o.branch_id;
      this.v.currency = o.currency; this.v.exchange_rate = o.exchange_rate;
      this.lines = this.lines.filter(l => l.product_id || l.metal_type_id || l.service_id);
      for (const r of rows.filter(x => x._sel)) {
        const ratio = r.line_kind === 'metal' ? (Number(r.gross_wt) ? r._wt / Number(r.gross_wt) : 1) : (Number(r.pcs) ? r._pcs / Number(r.pcs) : 1);
        const l = { _id: App.uid(), line_kind: r.line_kind, product_id: r.product_id, division_code: r.division_code, metal_type_id: r.metal_type_id, purity_id: r.purity_id, purity: r.purity, metal_form: r.metal_form,
          service_id: r.service_id, description: r.description, pcs: r.line_kind === 'product' ? r._pcs : 0, gross_wt: r.line_kind === 'metal' ? r._wt : r.gross_wt, carat: r.carat, rate_basis: 'lump',
          entry_amount: r2(Number(r.taxable) * ratio), discount: 0, source_line_id: r.id, extra: {}, tax_code: r.tax_code, tax_overridden: 0, _srcTax: r.tax_code,
          _product: r.product_code ? { id: r.product_id, code: r.product_code, picture_resolved: r.picture_path, division_code: r.division_code } : null };
        this.lines.push(l);
      }
      this.render();
    } }] });
  }

  // ---------------- account lines ----------------
  renderAccountLines() {
    const wrap = h('div.card');
    const isJ = this.isJournal;
    const optional = ['receipt', 'payment'].includes(this.cat);
    wrap.append(h('div.section-t', null, isJ ? 'Journal Lines' : optional ? 'Account Lines (optional - leave empty to post the full amount to the selected party)' : 'Lines',
      this.ro ? null : h('button.btn.sm', { style: { marginLeft: 'auto' }, onclick: () => { this.lines.push(this.newLine('account')); this.renderAccLinesInto(); } }, '+ Line')));
    this.accBody = h('tbody');
    const head = isJ ? ['#', 'Account', 'Description / Narration', 'Cost Centre', 'Debit', 'Credit', ''] : ['#', 'Account', 'Description', 'Cost Centre', 'Amount', 'VAT', 'VAT Amt', 'Total', ''];
    wrap.append(h('table.lines', null, h('thead', null, h('tr', null, head.map((x, i) => h('th', { class: i >= 4 && i < head.length - 1 ? 'num' : '' }, x)))), this.accBody));
    if (isJ && !this.lines.length && !this.ro) { this.lines.push(this.newLine('account'), this.newLine('account')); }
    this.renderAccLinesInto();
    return wrap;
  }

  renderAccLinesInto() {
    const ro = this.ro, isJ = this.isJournal;
    this.accBody.innerHTML = '';
    this.compute();
    this.lines.forEach((l, i) => {
      const up = (k) => e => { l[k] = Number(e.target.value) || 0; this.compute(); this.refreshTotals(true); totalCell && (totalCell.textContent = fmt.money(l.total)); vatCell && (vatCell.textContent = fmt.money(l.vat_amount)); };
      let totalCell = null, vatCell = null;
      const tr = h('tr', null, h('td.idx', null, i + 1),
        h('td', { style: { minWidth: '280px' } }, UI.combo({ source: 'ref:accounts', value: l.account_id, disabled: ro, onChange: v => { l.account_id = v; } })),
        h('td', null, h('input', { value: l.description || '', readonly: ro, oninput: e => { l.description = e.target.value; } })),
        h('td', { style: { width: '170px' } }, UI.combo({ source: 'ref:cost_centres', value: l.cost_centre_id, allowEmpty: true, disabled: ro, onChange: v => { l.cost_centre_id = v || null; } })),
        ...(isJ ? [h('td', { style: { width: '130px' } }, h('input', { type: 'number', value: l.debit || '', readonly: ro, oninput: up('debit') })), h('td', { style: { width: '130px' } }, h('input', { type: 'number', value: l.credit || '', readonly: ro, oninput: up('credit') }))]
          : [h('td', { style: { width: '130px' } }, h('input', { type: 'number', value: l.amount || '', readonly: ro, oninput: up('amount') })),
            h('td', { style: { width: '120px' } }, h('select', { disabled: ro, onchange: e => { l.tax_code = e.target.value; this.renderAccLinesInto(); } }, h('option', { value: '' }, 'No VAT'), this.taxCats.filter(c => c.kind === 'standard' || c.kind === 'zero' || c.kind === 'exempt').map(c => h('option', { value: c.value, selected: l.tax_code === c.value }, c.value)))),
            vatCell = h('td.ro', null, fmt.money(l.vat_amount)), totalCell = h('td.ro', null, fmt.money(l.total))]),
        h('td.del', null, ro ? '' : h('button.del-btn', { onclick: () => { this.lines.splice(i, 1); this.renderAccLinesInto(); } }, '✕')));
      this.accBody.append(tr);
    });
    this.refreshTotals(true);
  }

  // ---------------- payments ----------------
  renderPayments() {
    const wrap = h('div.card');
    const title = ['sales_return', 'purchase'].includes(this.cat) || this.cat === 'payment' ? (this.cat === 'sales_return' ? 'Refund' : 'Payment') : 'Payment received';
    wrap.append(h('div.section-t', null, title + ' (multi-currency, cash / bank / card / cheque / PDC)', this.ro ? null : h('span', { style: { marginLeft: 'auto', display: 'flex', gap: '4px' } },
      this.methods.map(m => h('button.btn.sm', { onclick: () => { const due = r2((this.tot.base || 0) - (this.tot.paid || 0)); this.payments.push({ method_id: m.value, amount: ['receipt', 'payment'].includes(this.cat) && this.lines.length === 0 ? '' : Math.max(0, r2(due / (Number(this.v.exchange_rate) || 1))), currency: this.v.currency, exchange_rate: this.v.exchange_rate, cheque_date: m.kind === 'pdc' ? '' : null }); this.renderPaymentsInto(); } }, '+ ' + m.label)))));
    this.payBody = h('tbody');
    wrap.append(h('table.lines', null, h('thead', null, h('tr', null, ['Method', 'Amount', 'Currency', 'Rate', 'Bank / Account', 'Cheque No / Approval', 'Cheque Date', 'Drawn on / Ref', 'Card Commission', ''].map(x => h('th', null, x)))), this.payBody));
    this.renderPaymentsInto();
    return wrap;
  }

  renderPaymentsInto() {
    if (!this.payBody) return;
    const ro = this.ro;
    this.payBody.innerHTML = '';
    if (!this.payments.length) this.payBody.append(h('tr', null, h('td', { colspan: 10, class: 'center muted', style: { padding: '8px' } }, ['sales', 'purchase'].includes(this.cat) ? 'No payment - full amount on credit to the party account' : 'Add a payment method')));
    this.payments.forEach((p, i) => {
      const m = this.methods.find(x => String(x.value) === String(p.method_id)) || {};
      const ch = ['cheque', 'pdc'].includes(m.kind);
      this.payBody.append(h('tr', null, h('td', null, m.label),
        h('td', { style: { width: '120px' } }, h('input', { type: 'number', value: p.amount, readonly: ro, oninput: e => { p.amount = Number(e.target.value) || 0; this.refreshTotals(true); } })),
        h('td', { style: { width: '80px' } }, h('input', { value: p.currency || 'AED', readonly: true })),
        h('td', { style: { width: '90px' } }, h('input', { type: 'number', value: p.exchange_rate || 1, readonly: ro, oninput: e => { p.exchange_rate = Number(e.target.value) || 1; this.refreshTotals(true); } })),
        h('td', { style: { width: '220px' } }, ['bank', 'cheque', 'card', 'other'].includes(m.kind) ? UI.combo({ source: 'ref:bank_accounts', value: p.account_id || m.account_id, disabled: ro, onChange: v => { p.account_id = v; } }) : h('span.muted', null, m.kind === 'pdc' ? 'PDC account' : 'Branch cash')),
        h('td', null, ch || m.kind === 'card' ? h('input', { value: p.cheque_no || '', readonly: ro, placeholder: m.kind === 'card' ? 'Approval code' : '', oninput: e => { p.cheque_no = e.target.value; } }) : ''),
        h('td', null, ch ? h('input', { type: 'date', value: String(p.cheque_date || '').slice(0, 10), readonly: ro, onchange: e => { p.cheque_date = e.target.value; } }) : ''),
        h('td', null, h('input', { value: p.bank_name || p.reference || '', readonly: ro, oninput: e => { if (ch) p.bank_name = e.target.value; else p.reference = e.target.value; } })),
        h('td', { style: { width: '110px' } }, m.kind === 'card' ? h('input', { type: 'number', step: 'any', readonly: ro, title: 'Calculated from the card rate - type a different amount if this card has another rate',
          value: p.commission ?? r2((Number(p.amount) || 0) * (Number(p.exchange_rate) || 1) * (Number(m.commission_pct) || 0) / 100), oninput: e => { p.commission = e.target.value === '' ? null : Number(e.target.value); } }) : ''),
        h('td.del', null, ro ? '' : h('button.del-btn', { onclick: () => { this.payments.splice(i, 1); this.renderPaymentsInto(); this.refreshTotals(true); } }, '✕'))));
    });
    this.refreshTotals(true);
  }

  // ---------------- allocations ----------------
  renderAllocations() {
    this.allocWrap = h('div');
    if (['receipt', 'payment'].includes(this.cat)) this.renderAllocationsInto();
    return this.allocWrap;
  }
  async renderAllocationsInto() {
    if (!this.allocWrap || !['receipt', 'payment'].includes(this.cat)) return;
    this.allocWrap.innerHTML = '';
    if (!this.v.party_id) return;
    const card = h('div.card', null, h('div.section-t', null, 'Invoice Allocation'));
    this.allocWrap.append(card);
    if (this.ro) {
      card.append(this.allocations.length ? UI.grid({ height: '200px', columns: [{ key: 'voucher_no', label: 'Invoice' }, { key: 'voucher_date', label: 'Date', type: 'date' }, { key: 'amount', label: 'Allocated', type: 'money' }], rows: this.allocations }) : h('div.muted', null, 'Unallocated (on account)'));
      return;
    }
    const inv = await apiT('vouchers.openInvoices', this.v.party_id) || [];
    if (!inv.length) { card.append(h('div.muted', null, 'No open invoices - receipt will be on account / advance.')); return; }
    const rows = inv.map(i => { const a = this.allocations.find(x => x.against_voucher_id === i.id); return { ...i, outstanding: r2(i.base_net_total - i.paid_total - i.allocated), alloc: a ? a.amount : 0 }; });
    const tb = h('tbody', null, rows.map(r => { const inp = h('input', { type: 'number', value: r.alloc || '', oninput: e => { r.alloc = Number(e.target.value) || 0; sync(); } }); r._inp = inp;
      return h('tr', null, h('td', null, r.voucher_no), h('td', null, fmt.date(r.voucher_date)), h('td', null, fmt.date(r.due_date)), h('td.ro', null, fmt.money(r.base_net_total)), h('td.ro', null, fmt.money(r.outstanding)), h('td', { style: { width: '130px' } }, inp)); }));
    const sync = () => { this.allocations = rows.filter(r => r.alloc > 0).map(r => ({ against_voucher_id: r.id, amount: r.alloc })); };
    card.append(h('table.lines', null, h('thead', null, h('tr', null, ['Invoice', 'Date', 'Due', 'Amount', 'Outstanding', 'Allocate'].map(x => h('th', null, x)))), tb),
      h('div.flex', { style: { marginTop: '6px' } }, h('button.btn.sm', { onclick: () => { let left = this.tot.paid || 0; rows.forEach(r => { r.alloc = Math.max(0, Math.min(left, r.outstanding)); left = r2(left - r.alloc); r._inp.value = r.alloc || ''; }); sync(); } }, 'Auto allocate (oldest first)'),
        h('span.muted', null, 'Unallocated amounts remain on account.')));
  }

  renderNarration() {
    return h('div.card', null, h('label.field', null, 'Narration / Remarks', h('textarea', { value: this.v.narration || '', readonly: this.ro, oninput: e => { this.v.narration = e.target.value; } })),
      this.v.footer_wording || this.vt.footer_wording ? h('div.banner.info', { style: { marginTop: '8px' } }, 'Document wording: ', h('b', null, this.v.footer_wording || this.vt.footer_wording)) : null,
      this.v.id ? h('div.muted', { style: { marginTop: '6px', fontSize: '11.5px' } }, `Created by ${this.v.created_by_name || '-'} ${fmt.dt(this.v.created_at)}${this.v.posted_by_name ? ` · Posted by ${this.v.posted_by_name} ${fmt.dt(this.v.posted_at)}` : ''}`) : null);
  }

  refreshTotals(skipCompute) {
    if (!skipCompute) this.compute();
    else this.compute();
    const t = this.tot, el = this.totalsEl;
    if (!el) return;
    el.innerHTML = '';
    const cur = this.v.currency || 'AED';
    const row = (l, v, cls) => el.append(h('div' + (cls ? '.' + cls : ''), null, h('span', null, l), h('b', null, v)));
    if (this.isJournal) {
      row('Total Debit', fmt.money(t.dr)); row('Total Credit', fmt.money(t.cr));
      row('Difference', fmt.money(r2(t.dr - t.cr)), Math.abs(t.dr - t.cr) > 0.005 ? 'due' : '');
      return;
    }
    if (!this.isAcc) {
      row('Gross Total', fmt.money(t.gross));
      if (t.disc) row('Discount', '-' + fmt.money(t.disc));
      row('Taxable', fmt.money(t.taxable));
      row('VAT', fmt.money(t.vat));
      if (t.rcm) row('RCM VAT (memo - recipient accounts)', fmt.money(t.rcm));
      if (t.charges) row('Import charges (capitalised)', fmt.money(t.charges));
      if (!this.ro) {
        const ro = h('input', { type: 'number', value: this.v.round_off || '', style: { width: '110px', height: '24px' }, oninput: e => { this.v.round_off = Number(e.target.value) || 0; this.compute(); const g = el.querySelector('.grand b'); if (g) g.textContent = cur + ' ' + fmt.money(this.tot.net); } });
        el.append(h('div', null, h('span', null, 'Round off'), ro));
      } else if (Number(this.v.round_off)) row('Round off', fmt.money(this.v.round_off));
    } else if (t.vat) { row('Amount', fmt.money(t.taxable)); row('VAT', fmt.money(t.vat)); }
    row('Net Amount', cur + ' ' + fmt.money(t.net), 'grand');
    if (cur !== 'AED') row('Net in AED', fmt.money(t.base));
    if (this.hasPay) { row('Paid / Received (AED)', fmt.money(t.paid)); if (!['receipt', 'payment'].includes(this.cat)) row('Balance Due (AED)', fmt.money(r2(t.base - t.paid)), Math.abs(t.base - t.paid) > 0.009 ? 'due' : ''); }
  }

  // ---------------- actions ----------------
  payload(post) {
    const v = this.v;
    const lines = this.lines.filter(l => l.product_id || l.metal_type_id || l.service_id || l.account_id || l.line_kind === 'charge').map(l => {
      const o = { line_kind: l.line_kind, product_id: l.product_id, division_code: l.division_code, metal_type_id: l.metal_type_id, purity_id: l.purity_id, purity: l.purity, metal_form: l.metal_form, service_id: l.service_id,
        account_id: l.account_id, description: l.description, pcs: l.pcs, gross_wt: l.gross_wt, net_wt: l.net_wt, carat: l.carat, rate_basis: l.rate_basis, rate: l.rate, making_rate: l.making_rate,
        discount: l.discount, tax_code: l.tax_code, tax_overridden: l.tax_overridden, override_reason: l.override_reason, debit: l.debit, credit: l.credit, cost_centre_id: l.cost_centre_id,
        source_line_id: l.source_line_id, extra: l.extra };
      if (l.line_kind === 'charge') o.amount = l.entry_amount;
      else if (l.line_kind === 'account') o.amount = l.amount;
      else if (l.rate_basis === 'lump' || l.line_kind === 'service') { o.metal_amount = Number(l.entry_amount) || 0; o.rate_basis = 'lump'; }
      if (this.isFixing) { o.purity = 1000; o.rate_basis = 'pure'; }
      return o;
    });
    return { id: v.id, voucher_type: v.voucher_type, voucher_date: v.voucher_date, branch_id: v.branch_id || App.session.branch.id, to_branch_id: v.to_branch_id, party_id: v.party_id, party_name: v.party_name,
      party_phone: v.party_phone, currency: v.currency, exchange_rate: v.exchange_rate, salesperson_id: v.salesperson_id, cost_centre_id: v.cost_centre_id, reference: v.reference,
      supplier_invoice_no: v.supplier_invoice_no, supplier_invoice_date: v.supplier_invoice_date || null, payment_terms: v.payment_terms, narration: v.narration, round_off: v.round_off,
      linked_voucher_id: v.linked_voucher_id, extra: v.extra, lines, payments: this.payments.filter(p => Number(p.amount)), allocations: this.allocations, post };
  }

  async save(post) {
    const p = this.payload(post);
    if (post && !await UI.confirm(`Post ${this.vt.name}? Posted documents update stock and accounts and cannot be edited (only cancelled / returned).`, { ok: 'Post' })) return false;
    try {
      const r = await withStockConfirm(async (confirm, authorizer) => api('vouchers.save', { ...p, confirm_negative: confirm, authorizer }));
      if (!r) return false;
      this.tab.dirty = false;
      UI.toast(r.message || `${r.voucher_no} ${r.status === 'posted' ? 'posted' : 'saved as draft'}`, r.message ? 'warn' : 'ok');
      await this.init(r.id);
      if (r.status === 'posted' && ['sales', 'sales_return'].includes(this.cat)) this.printDialog();
      return true;
    } catch (e) { UI.toast(e.message, 'error'); return false; }
  }

  // First / Previous / Next / Last over documents of this voucher type (by document number)
  async navigate(where) {
    if (this.tab.dirty && !confirm('Discard unsaved changes?')) return;
    const list = (await apiT('vouchers.list', { types: [this.vt.code], from: '2000-01-01' }) || []).slice().sort((a, b) => String(a.voucher_no).localeCompare(String(b.voucher_no), undefined, { numeric: true }));
    if (!list.length) return UI.toast('No documents yet', 'info');
    const i = this.v.id ? list.findIndex(r => r.id === this.v.id) : -1;
    const j = where === 'first' ? 0 : where === 'last' ? list.length - 1 : where === 'next' ? (i < 0 ? list.length - 1 : Math.min(list.length - 1, i + 1)) : (i < 0 ? list.length - 1 : Math.max(0, i - 1));
    if (list[j].id === this.v.id) return UI.toast(where === 'next' || where === 'last' ? 'This is the last document' : 'This is the first document', 'info');
    this.tab.dirty = false;
    await this.init(list[j].id);
  }

  async approve() {
    try { const r = await withStockConfirm((c, authorizer) => api('vouchers.approve', this.v.id, { confirm_negative: c, authorizer })); if (r) { UI.toast('Approved and posted', 'ok'); await this.init(this.v.id); } } catch (e) { UI.toast(e.message, 'error'); }
  }
  async reject() { const r = await UI.prompt('Reject', 'Reason'); if (r && await apiT('vouchers.reject', this.v.id, r) !== undefined) { UI.toast('Rejected', 'ok'); await this.init(this.v.id); } }
  async receive() { if (!await UI.confirm('Confirm receipt of all items in this transfer at ' + App.session.branch.name + '?')) return; const r = await apiT('vouchers.receiveTransfer', this.v.id); if (r) { UI.toast('Received - ' + r.voucher_no, 'ok'); await this.init(this.v.id); } }
  async convert() {
    const t = await new Promise(res => UI.modal({ title: 'Convert proforma to', width: 380, body: h('div.muted', null, 'Creates a draft invoice with the same lines. Stock, VAT and revenue are recorded only when that invoice is posted.'),
      buttons: [{ label: 'VAT Sales', cls: 'primary', onClick: () => res('SAL') }, { label: 'B2B (RCM)', onClick: () => res('BRC') }, { label: 'Export', onClick: () => res('EXS') }, { label: 'Cancel', onClick: () => res(null) }] }));
    if (!t) return;
    const r = await apiT('vouchers.convertProforma', this.v.id, t);
    if (r) { UI.toast('Created ' + r.voucher_no, 'ok'); Vouchers.edit(t, r.id); }
  }
  async copy() { const c = await apiT('vouchers.clone', this.v.id); if (c) Vouchers.edit(this.vt.code, null, { ...c, voucher_date: fmt.today() }); }
  async cancelDoc() {
    const reason = await UI.prompt('Cancel ' + (this.v.voucher_no || ''), this.v.status === 'posted' ? 'Reason for cancellation (stock and accounting entries will be reversed)' : 'Reason');
    if (!reason) return;
    if (await apiT('vouchers.cancel', this.v.id, reason) !== undefined) { UI.toast('Cancelled', 'ok'); await this.init(this.v.id); }
  }
  showGl() {
    const g = this.v.gl || [];
    UI.modal({ title: 'Accounting entries - ' + this.v.voucher_no, width: 1000, body: UI.grid({ height: '60vh', totals: true, columns: [{ key: 'account_code', label: 'A/C' }, { key: 'account_name', label: 'Account', width: 240 },
      { key: 'branch_code', label: 'Branch' }, { key: 'narration', label: 'Narration', width: 220 }, { key: 'debit', label: 'Debit', type: 'money' }, { key: 'credit', label: 'Credit', type: 'money' },
      { key: 'metal_debit', label: 'Metal Dr', type: 'wt' }, { key: 'metal_credit', label: 'Metal Cr', type: 'wt' }, { key: 'cancelled', label: 'Cancelled', type: 'bool' }], rows: g }) });
  }
  printDialog() {
    const o = { copies: [], tag: true, pictures: false, paper: 'A4' };
    const cb = (label, fn, checked) => h('label.flex', null, h('input', { type: 'checkbox', checked, onchange: e => fn(e.target.checked) }), label);
    const copies = { 'Party Copy': true, 'Account Copy': false, 'Control Copy': false };
    const paper = h('select', null, ['A4', 'A5'].map(p => h('option', null, p)));
    const go = async (mode) => {
      o.copies = Object.entries(copies).filter(([, v]) => v).map(([k]) => k); o.paper = paper.value;
      const html = await Print.voucher(this.v, o, 'file');
      if (mode === 'preview') Print.preview(html); else if (mode === 'pdf') Print.pdf(html, this.v.voucher_no, { pageSize: o.paper }); else Print.print(html);
    };
    UI.modal({ title: 'Print Option', width: 480, body: h('div', { style: { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '14px' } },
      h('div.col', null, h('b', null, 'No of Copies'), ...Object.keys(copies).map(k => cb(k, v => { copies[k] = v; }, copies[k]))),
      h('div.col', null, h('b', null, 'Options'), cb('Show Tag Details', v => { o.tag = v; }, true), cb('Show Picture', v => { o.pictures = v; }, false), UI.field('Paper Size', paper))),
      buttons: [{ label: 'Cancel' }, { label: 'Preview', onClick: () => go('preview') }, { label: 'PDF', onClick: () => go('pdf') }, { label: 'Print', cls: 'primary', onClick: () => go('print') }] });
  }
}
