/* Product catalogue: division masters, viewer, enquiry, labels, stock verification */
const DIV_NAMES = { D: 'Jewellery', M: 'Manufactured Jewellery', W: 'Watches', C: 'Color Stones', L: 'Diamonds / Loose Stones', P: 'Pearls' };
const STATUSES = ['', 'draft', 'available', 'reserved', 'sold', 'consignment', 'in_manufacturing', 'in_transit', 'returned', 'damaged', 'dismantled', 'consumed'];

const Products = {
  list(div, opts = {}) {
    App.openTab('plist:' + div, DIV_NAMES[div] + ' (' + div + ')', async (el, tab) => {
      const search = UI.input({ type: 'search', placeholder: 'Code, barcode, description, certificate, serial, brand…' });
      const status = h('select', null, STATUSES.map(s => h('option', { value: s, selected: s === (opts.status || '') }, s ? fmt.label(s) : 'All statuses')));
      const branch = UI.combo({ source: 'ref:branches', allowEmpty: true, emptyLabel: 'All branches' });
      const pics = h('input', { type: 'checkbox', checked: true });
      const cols = () => [...(pics.checked ? [{ key: 'picture_path', label: '', type: 'image' }] : []), { key: 'code', label: 'Code', width: 100 }, { key: 'description', label: 'Description', width: 240 },
        { key: 'category', label: 'Category' }, ...(div === 'W' ? [{ key: 'brand', label: 'Brand' }, { key: 'model_no', label: 'Model' }, { key: 'serial_no', label: 'Serial' }] : []),
        ...(['C', 'L'].includes(div) ? [{ key: 'carat_wt', label: 'Carat', type: 'wt' }, { key: 'laboratory', label: 'Lab' }, { key: 'certificate_no', label: 'Certificate' }, { key: 'color', label: 'Color', render: r => r.attrs.color || '' }, { key: 'clarity', label: 'Clarity', render: r => r.attrs.clarity || '' }, { key: 'shape', label: 'Shape', render: r => r.attrs.shape || '' }] : []),
        ...(['D', 'M'].includes(div) ? [{ key: 'metal_name', label: 'Metal' }, { key: 'purity', label: 'Purity', type: 'num' }, { key: 'gross_wt', label: 'Gross Wt', type: 'wt' }, { key: 'item_condition', label: 'Condition' }] : []),
        { key: 'status', label: 'Status', type: 'badge' }, { key: 'branch_code', label: 'Branch' }, { key: 'location_name', label: 'Location' }, { key: 'consignee_name', label: 'Consignee' },
        { key: 'supplier_name', label: 'Supplier' }, { key: 'purchase_date', label: 'Purchased', type: 'date' }, { key: 'cost', label: 'Cost', type: 'money', total: true }, { key: 'tag_price', label: 'Tag Price', type: 'money', total: true }];
      let grid;
      const holder = h('div');
      const reload = async () => {
        const rows = await apiT('products.list', { division: div, search: search.value, status: status.value || undefined, branch_id: branch.value || undefined, limit: 5000 });
        if (!rows) return;
        grid = UI.grid({ columns: cols(), rows, selectable: true, onOpen: r => Products.form(div, r.id), height: 'calc(100vh - 250px)' });
        holder.innerHTML = ''; holder.append(grid);
      };
      search.addEventListener('keydown', e => { if (e.key === 'Enter') reload(); });
      [status, pics].forEach(x => x.addEventListener('change', reload));
      const sel = () => grid ? grid.selected() : [];
      el.append(h('div.page', null,
        h('div.page-h', null, h('h2', null, DIV_NAMES[div] + ' Master'), h('span.sub', null, 'Division ' + div),
          h('div.actions', null,
            can('products.edit') ? h('button.btn.primary', { onclick: () => Products.form(div, null, { onSaved: reload }) }, '+ New Code') : null,
            can('inventory.create') ? h('button.btn', { onclick: async () => { const ids = sel().filter(r => r.status === 'draft').map(r => r.id); if (!ids.length) return UI.toast('Select draft codes (not yet in stock)', 'warn'); const d = await UI.prompt('Opening stock', 'Opening stock date', { type: 'date', value: (App.session.fy || {}).start_date || fmt.today() }); if (!d) return; const r = await apiT('products.openingStock', ids, d, App.session.branch.id); if (r) { UI.toast('Opening stock posted ' + r.voucher_no, 'ok'); reload(); } } }, 'Add to Opening Stock') : null,
            h('button.btn', { onclick: () => { const s = sel(); if (!s.length) return UI.toast('Select codes first', 'warn'); Products.printLabels(s); } }, 'Print Tags'),
            h('button.btn', { onclick: () => Reports.exportRows(DIV_NAMES[div], cols().filter(c => c.type !== 'image'), grid ? grid.rows() : [], 'xlsx') }, 'Excel'))),
        opts.hint ? h('div.banner.info', null, opts.hint) : null,
        h('div.toolbar', null, h('label.field.grow', null, 'Search', search), UI.field('Status', status), UI.field('Branch', branch), h('label.field.check', null, pics, 'Pictures'), h('button.btn', { onclick: reload }, 'Search')),
        holder));
      branch.input.addEventListener('blur', () => setTimeout(reload, 150));
      tab.onActivate = () => {};
      await reload();
    });
  },

  async form(div, id, opts = {}) {
    const meta = await api('products.meta', div);
    let p = id ? await api('products.get', id) : { division_code: div, code: opts.code || '', pcs: 1, item_condition: 'new', branch_id: App.session.branch.id, attrs: {} };
    const data = { ...p, ...(p.attrs || {}) };
    const inStock = p.status && p.status !== 'draft';
    const forms = meta.sections.map(s => ({ title: s.title, f: UI.form(s.fields.map(f => ({ ...f, readonly: !can('products.edit') || (inStock && (f.stockLocked || f.name === 'code')) })), data, { cols: 4 }) }));
    const picPath = h('input', { value: p.picture_path || '', placeholder: 'auto from Pictures drive by code', readonly: !can('products.edit') });
    const picBox = h('div.pic-box');
    const showPic = (src) => { picBox.innerHTML = ''; picBox.append(src ? h('img', { src: picUrl(src), onerror: () => { picBox.innerHTML = '<span class="muted">Picture not found</span>'; } }) : h('span.muted', null, 'No picture')); };
    showPic(p.picture_resolved || p.picture_path);
    const attList = h('div.col');
    const renderAtt = () => { attList.innerHTML = ''; (p.attachments || []).forEach(a => attList.append(h('div.flex', null, h('a', { href: '#', onclick: e => { e.preventDefault(); api('shell.open', a.file_path); } }, '📎 ' + (a.title || a.kind)), h('span.muted', null, a.kind),
      can('products.edit') ? h('button.del-btn', { onclick: async () => { await apiT('products.removeAttachment', a.id); p.attachments = p.attachments.filter(x => x !== a); renderAtt(); } }, '✕') : null))); };
    renderAtt();
    const side = h('div.col', null, h('div.section-t', null, 'Picture'), picBox, picPath,
      can('products.edit') ? h('div.flex', null, h('button.btn.sm', { onclick: async () => { const f = await api('dialog.openFile', [{ name: 'Images', extensions: ['jpg', 'jpeg', 'png', 'bmp', 'webp'] }], 'Select picture'); if (f) { picPath.value = f; showPic(f); } } }, 'Browse…'), h('button.btn.sm', { onclick: () => { picPath.value = ''; showPic(null); } }, 'Clear')) : null,
      h('div.section-t', { style: { marginTop: '10px' } }, 'Certificates & Attachments'), attList,
      id && can('products.edit') ? h('button.btn.sm', { onclick: async () => { const f = await api('dialog.openFile', [{ name: 'Documents', extensions: ['pdf', 'jpg', 'jpeg', 'png'] }], 'Attach certificate / image'); if (!f) return; const aid = await apiT('products.addAttachment', id, f, /\.pdf$/i.test(f) ? 'certificate' : 'image'); if (aid) { p = await api('products.get', id); renderAtt(); } } }, '+ Attach file') : h('div.muted', null, 'Save the code first to attach certificates'),
      p.id ? h('div.kv', { style: { marginTop: '10px' } }, h('div', null, 'Status'), h('div', null, UI.badge(p.status)), h('div', null, 'Ownership'), h('div', null, p.ownership), h('div', null, 'Origin'), h('div', null, p.origin),
        h('div', null, 'Barcode'), h('div.mono', null, p.barcode)) : null);
    const body = h('div.prod-layout', null, h('div.col', null, forms.map(x => h('div', null, h('div.section-t', null, x.title), x.f.el))), side);
    const save = async () => {
      const d = { id: p.id, division_code: div };
      forms.forEach(x => Object.assign(d, x.f.get()));
      d.picture_path = picPath.value || null;
      try {
        let r;
        try { r = await api('products.save', d); }
        catch (e) { if (e.code === 'DUPLICATE_SERIAL' && await UI.confirm(e.message + '\n\nSave anyway?')) r = await api('products.save', { ...d, allow_duplicate_serial: true }); else throw e; }
        UI.toast('Saved ' + r.code, 'ok');
        opts.onSaved && opts.onSaved(r);
        return r;
      } catch (e) { UI.toast(e.message, 'error'); return null; }
    };
    const title = (id ? p.code + ' - ' : 'New ') + meta.title;
    const extraBtns = id ? [
      { label: 'Enquiry', onClick: () => { Products.enquiry(p.code); } },
      { label: 'Print Tag', onClick: () => { Products.printLabels([p]); return false; } },
      ...(p.status === 'draft' && can('products.delete') ? [{ label: 'Delete', cls: 'danger', onClick: async () => { if (!await UI.confirm('Delete draft code ' + p.code + '?')) return false; if (await apiT('products.delete', id) === undefined) return false; opts.onSaved && opts.onSaved(); } }] : [])] : [];
    UI.modal({ title, width: 1180, body, buttons: [{ label: 'Close' }, ...extraBtns, ...(can('products.edit') ? [{ label: 'Save', cls: 'primary', onClick: async () => (await save()) ? undefined : false }] : [])] });
  },

  viewer() {
    App.openTab('catalogue', 'Catalogue Viewer', async (el) => {
      const search = UI.input({ type: 'search', placeholder: 'Search…' });
      const div = h('select', null, h('option', { value: '' }, 'All divisions'), Object.entries(DIV_NAMES).map(([k, v]) => h('option', { value: k }, v)));
      const status = h('select', null, STATUSES.map(s => h('option', { value: s, selected: s === 'available' }, s ? fmt.label(s) : 'All')));
      const gridEl = h('div.cat-grid');
      const load = async () => {
        const rows = await apiT('products.list', { search: search.value, division: div.value || undefined, status: status.value || undefined, limit: 600 }) || [];
        gridEl.innerHTML = '';
        if (!rows.length) gridEl.append(h('div.empty-state', null, 'No items'));
        rows.forEach(r => gridEl.append(h('div.cat-card', { onclick: () => Products.form(r.division_code, r.id) },
          h('div.im', null, r.picture_path ? h('img', { src: picUrl(r.picture_path), onerror: e => { e.target.replaceWith('◈'); } }) : '◈'),
          h('div.bd', null, h('div.flex', null, h('span.cd', null, r.code), h('span', { style: { marginLeft: 'auto' } }, UI.badge(r.status))), h('div.muted', { style: { fontSize: '12px', height: '32px', overflow: 'hidden' } }, r.description || ''),
            h('div.flex', null, h('span.muted', null, r.branch_code || ''), h('span', { style: { marginLeft: 'auto' }, class: 'pr' }, r.tag_price ? 'AED ' + fmt.money(r.tag_price, 0) : ''))))));
      };
      search.addEventListener('keydown', e => { if (e.key === 'Enter') load(); });
      [div, status].forEach(x => x.addEventListener('change', load));
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Catalogue Viewer'), h('span.sub', null, 'Pictures are pulled from the Pictures drive by product code')),
        h('div.toolbar', null, h('label.field.grow', null, 'Search', search), UI.field('Division', div), UI.field('Status', status), h('button.btn', { onclick: load }, 'Search')), gridEl));
      await load();
    });
  },

  enquiry(code) {
    const existed = App.tabs.find(t => t.key === 'enquiry');
    const tab = App.openTab('enquiry', 'Code Enquiry', async (el, t) => {
      const inp = UI.input({ placeholder: 'Enter / scan product code, barcode, serial or certificate no and press Enter', class: 'mono', style: { fontSize: '16px', height: '38px' } });
      const out = h('div.col');
      t.run = async (c) => {
        inp.value = c;
        out.innerHTML = '';
        let r; try { r = await api('products.enquiry', c); } catch (e) { out.append(h('div.banner.bad', null, e.message)); return; }
        const p = r.product;
        out.append(h('div', { style: { display: 'grid', gridTemplateColumns: '220px 1fr 1fr', gap: '14px' } },
          h('div.pic-box', { style: { height: '200px' } }, p.picture_resolved ? h('img', { src: picUrl(p.picture_resolved) }) : h('span.muted', null, 'No picture')),
          h('div.card', null, h('h3', null, p.code + ' · ' + (DIV_NAMES[p.division_code] || p.division_code)), h('div.kv', null,
            h('div', null, 'Description'), h('div', null, p.description || ''), h('div', null, 'Status'), h('div', null, UI.badge(p.status), ' ', p.ownership === 'consignment_in' ? UI.badge('consignment') : ''),
            h('div', null, 'Branch'), h('div', null, p.branch_code || ''), h('div', null, 'Supplier'), h('div', null, r.supplier ? `${r.supplier.code} - ${r.supplier.name}` : ''),
            h('div', null, 'Purchase invoice'), h('div', null, p.purchase_invoice_no || ''), h('div', null, 'Purchase date'), h('div', null, fmt.date(p.purchase_date)),
            h('div', null, 'Original cost'), h('div', null, fmt.money(p.cost)), h('div', null, 'Tag / Selling'), h('div', null, `${fmt.money(p.tag_price)} / ${fmt.money(p.selling_amount)}`),
            p.certificate_no ? h('div', null, 'Certificate') : null, p.certificate_no ? h('div', null, `${p.laboratory || ''} ${p.certificate_no}`) : null,
            p.serial_no ? h('div', null, 'Serial') : null, p.serial_no ? h('div', null, p.serial_no) : null)),
          h('div.card', null, h('h3', null, 'Closing balance'), h('div.kv', null, h('div', null, 'Pieces'), h('div', null, fmt.num(r.closing.pcs)), h('div', null, 'Carat'), h('div', null, fmt.wt(r.closing.carat)),
            h('div', null, 'Cost in stock'), h('div', null, fmt.money(r.closing.cost)), h('div', null, 'Status'), h('div', null, UI.badge(r.closing.status))),
            r.jobs.length ? h('div', { style: { marginTop: '8px' } }, h('b', null, 'Manufacturing: '), r.jobs.map(j => `${j.job_no} (${j.role}, ${j.status})`).join(', ')) : null,
            r.dismantles.length ? h('div', null, h('b', null, 'Dismantled: '), r.dismantles.map(d => `${d.doc_no} ${fmt.date(d.doc_date)}`).join(', ')) : null,
            h('div.flex', { style: { marginTop: '10px' } }, h('button.btn.sm', { onclick: () => Products.form(p.division_code, p.id) }, 'Open master'), h('button.btn.sm', { onclick: () => Products.printLabels([p]) }, 'Print tag')))),
          h('div.section-t', null, 'Transaction history (life cycle)'),
          UI.grid({ height: '45vh', columns: [{ key: 'move_date', label: 'Date', type: 'date' }, { key: 'voucher_no', label: 'Document' }, { key: 'type_name', label: 'Transaction', render: x => x.type_name || fmt.label(x.movement_type) },
            { key: 'movement_type', label: 'Movement' }, { key: 'party', label: 'Party', width: 200 }, { key: 'branch_code', label: 'Branch' }, { key: 'job_no', label: 'Job' },
            { key: 'pcs', label: 'Pcs', render: x => (x.direction > 0 ? '+' : x.direction < 0 ? '-' : '') + fmt.num(x.pcs) }, { key: 'carat', label: 'Carat', type: 'wt' },
            { key: 'line_amount', label: 'Amount', type: 'money' }, { key: 'cost', label: 'Cost', type: 'money' }, { key: 'bal_pcs', label: 'Bal Pcs', type: 'num' }, { key: 'status_after', label: 'Status after', type: 'badge' },
            { key: 'reversed', label: 'Cancelled', type: 'bool' }], rows: r.movements, onOpen: x => x.voucher_id && Vouchers.edit(x.voucher_type, x.voucher_id), rowClass: x => x.reversed ? 'muted' : '' }));
      };
      inp.addEventListener('keydown', e => { if (e.key === 'Enter' && inp.value.trim()) t.run(inp.value.trim()); });
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Code Status Enquiry'), h('span.sub', null, 'Purchase, sale, returns, consignment, transfers, manufacturing, dismantling — with closing balance')), inp, out));
      setTimeout(() => inp.focus(), 50);
      if (code) await t.run(code);
    });
    if (existed && code && tab.run) tab.run(code);
  },

  labels() {
    App.openTab('labels', 'Barcode / Tag Printing', async (el) => {
      const items = [];
      const inp = UI.input({ placeholder: 'Scan / type code and press Enter', class: 'mono' });
      const price = h('input', { type: 'checkbox', checked: true });
      const cols = h('select', null, [3, 4, 5].map(n => h('option', { selected: n === 4 }, n)));
      const grid = UI.grid({ columns: [{ key: 'code', label: 'Code' }, { key: 'description', label: 'Description', width: 260 }, { key: 'gross_wt', label: 'Gross', type: 'wt' }, { key: 'carat_wt', label: 'Carat', type: 'wt' }, { key: 'tag_price', label: 'Tag Price', type: 'money' }], rows: items, height: '50vh' });
      inp.addEventListener('keydown', async e => { if (e.key !== 'Enter' || !inp.value.trim()) return; const p = await apiT('products.find', inp.value.trim()); if (p) { items.push(p); grid.setRows(items); } else UI.toast('Not found', 'warn'); inp.value = ''; });
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Barcode / Tag Printing'), h('div.actions', null, h('button.btn', { onclick: () => { items.length = 0; grid.setRows(items); } }, 'Clear'),
        h('button.btn.primary', { onclick: () => items.length && Products.printLabels(items, { price: price.checked, cols: Number(cols.value) }) }, 'Print'))),
        h('div.toolbar', null, h('label.field.grow', null, 'Code', inp), h('label.field.check', null, price, 'Show price'), UI.field('Labels per row', cols)), grid));
    });
  },
  printLabels(items, o = { price: true }) { Print.preview(Print.labels(items, o)); },

  verification() {
    App.openTab('verify', 'Stock Verification', async (el) => {
      const div = h('select', null, h('option', { value: '' }, 'All divisions'), Object.entries(DIV_NAMES).map(([k, v]) => h('option', { value: k }, v)));
      const inp = UI.input({ placeholder: 'Scan codes / barcodes here…', class: 'mono', style: { fontSize: '16px', height: '38px' } });
      let expected = [], scanned = new Map(), unknown = [];
      const sum = h('div.flex');
      const holder = h('div');
      const render = () => {
        const found = expected.filter(p => scanned.has(p.code)), missing = expected.filter(p => !scanned.has(p.code));
        const extra = [...scanned.values()].filter(x => !expected.some(p => p.code === x.code));
        sum.innerHTML = '';
        sum.append(h('span.badge.available', null, `Expected ${expected.length}`), h('span.badge.posted', null, `Found ${found.length}`), h('span.badge.cancelled', null, `Missing ${missing.length}`), h('span.badge.pending', null, `Not expected / other branch ${extra.length}`), h('span.badge', null, `Unknown ${unknown.length}`));
        const rows = [...missing.map(p => ({ ...p, result: 'MISSING' })), ...extra.map(p => ({ ...p, result: 'NOT EXPECTED (' + p.status + ' @ ' + (p.branch_code || '') + ')' })), ...unknown.map(c => ({ code: c, result: 'UNKNOWN CODE' })), ...found.map(p => ({ ...p, result: 'OK' }))];
        holder.innerHTML = '';
        holder.append(UI.grid({ height: 'calc(100vh - 330px)', columns: [{ key: 'result', label: 'Result' }, { key: 'code', label: 'Code' }, { key: 'division_code', label: 'Div' }, { key: 'description', label: 'Description', width: 260 }, { key: 'status', label: 'Status', type: 'badge' }, { key: 'cost', label: 'Cost', type: 'money', total: true }], rows }));
        holder._rows = rows;
      };
      const start = async () => { expected = await apiT('products.list', { division: div.value || undefined, status: ['available', 'reserved'], branch_id: App.session.branch.id, limit: 20000 }) || []; scanned = new Map(); unknown = []; render(); inp.focus(); };
      inp.addEventListener('keydown', async e => {
        if (e.key !== 'Enter' || !inp.value.trim()) return;
        const c = inp.value.trim(); inp.value = '';
        const local = expected.find(p => p.code === c || p.barcode === c);
        if (local) { scanned.set(local.code, local); render(); return; }
        const p = await apiT('products.find', c);
        if (p) { scanned.set(p.code, p); } else unknown.push(c);
        render();
      });
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Physical Stock Verification'), h('span.sub', null, App.session.branch.name),
        h('div.actions', null, h('button.btn', { onclick: () => Reports.exportRows('Stock verification ' + fmt.today(), [{ key: 'result', label: 'Result' }, { key: 'code', label: 'Code' }, { key: 'description', label: 'Description' }, { key: 'status', label: 'Status' }, { key: 'cost', label: 'Cost', type: 'money' }], holder._rows || [], 'xlsx') }, 'Export reconciliation'))),
        h('div.toolbar', null, UI.field('Division', div), h('button.btn.primary', { onclick: start }, 'Start / Reset count'), h('label.field.grow', null, 'Scan', inp)), sum, holder,
        h('div.banner.info', null, 'Write-offs or found items are posted through Stock Adjustment (SAJ) after review.')));
      await start();
    });
  }
};
