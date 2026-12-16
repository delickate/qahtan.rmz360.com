/* Manufacturing job cards & dismantling */
const CHARGE_TYPES = ['labour', 'making', 'goldsmith', 'setting', 'polishing', 'laser', 'misc'];
const Mfg = {
  list() {
    App.openTab('jobs', 'Job Cards', async (el, tab) => {
      const status = h('select', null, ['', 'draft', 'in_progress', 'completed', 'cancelled'].map(s => h('option', { value: s }, s ? fmt.label(s) : 'All')));
      const search = UI.input({ type: 'search', placeholder: 'Job no / product code / description' });
      const grid = UI.grid({ columns: [{ key: 'job_no', label: 'Job No' }, { key: 'job_date', label: 'Date', type: 'date' }, { key: 'product_code', label: 'Product Code' }, { key: 'description', label: 'Description', width: 220 },
        { key: 'goldsmith_name', label: 'Goldsmith' }, { key: 'setter_name', label: 'Setter' }, { key: 'customer_name', label: 'Customer' }, { key: 'total_cost', label: 'Total Cost', type: 'money', total: true },
        { key: 'tag_price', label: 'Tag Price', type: 'money' }, { key: 'status', label: 'Status', type: 'badge' }, { key: 'branch_code', label: 'Branch' }], rows: [], onOpen: r => Mfg.edit(r.id) });
      const load = async () => grid.setRows(await apiT('mfg.list', { status: status.value, search: search.value }) || []);
      status.addEventListener('change', load); search.addEventListener('keydown', e => e.key === 'Enter' && load());
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Manufacturing Job Cards'), h('div.actions', null, can('manufacturing.create') ? h('button.btn.primary', { onclick: () => Mfg.edit() }, '+ New Job Card') : null)),
        h('div.toolbar', null, UI.field('Status', status), h('label.field.grow', null, 'Search', search), h('button.btn', { onclick: load }, 'Search')), grid));
      tab.onActivate = load;
      await load();
    });
  },

  edit(id) {
    App.openTab(id ? 'job:' + id : 'jobnew:' + App.uid(), id ? '…' : 'New Job Card', async (el, tab) => {
      let j = id ? await api('mfg.get', id) : { job_date: fmt.today(), status: 'draft', items: [], branch_id: App.session.branch.id };
      if (id) tab.setTitle(j.job_no);
      const purities = await Refs.get('ref:purities'), metals = await Refs.get('ref:metal_types');
      const render = () => {
        const ro = j.status === 'completed' || j.status === 'cancelled' || !can('manufacturing.create');
        const matRo = ro || j.status !== 'draft';
        el.innerHTML = '';
        const hf = UI.form([
          { name: 'job_no', label: 'Job Card No', readonly: true }, { name: 'job_date', label: 'Job Date', type: 'date', required: true, readonly: matRo },
          { name: 'product_code', label: 'Manufacturing Product Code (new)', required: true, readonly: ro }, { name: 'job_type', label: 'Job Type', type: 'select', options: 'lookup:job_type', readonly: ro, allowNew: true },
          { name: 'description', label: 'Product Description', wide: true, readonly: ro }, { name: 'category', label: 'Category', type: 'select', options: 'lookup:category', readonly: ro, allowNew: true },
          { name: 'cost_centre_id', label: 'Cost Centre', type: 'select', options: 'ref:cost_centres', readonly: ro },
          { name: 'goldsmith_id', label: 'Goldsmith', type: 'select', options: 'ref:goldsmiths', readonly: ro }, { name: 'setter_id', label: 'Setter', type: 'select', options: 'ref:setters', readonly: ro },
          { name: 'customer_id', label: 'Customer (if order)', type: 'select', options: 'ref:customers', readonly: ro },
          { name: 'metal_type_id', label: 'Finished Metal', type: 'select', options: 'ref:metal_types', readonly: ro }, { name: 'purity', label: 'Finished Purity ‰', type: 'number', readonly: ro },
          { name: 'finished_gross_wt', label: 'Finished Gross Wt (g)', type: 'number', readonly: ro }, { name: 'finished_net_wt', label: 'Finished Net Wt (g)', type: 'number', readonly: ro },
          { name: 'finished_stone_wt', label: 'Stone Wt', type: 'number', readonly: ro },
          { name: 'tag_description', label: 'Tag Description', wide: true, readonly: ro }, { name: 'tag_amount', label: 'Tag Amount', type: 'number', readonly: ro }, { name: 'tag_price', label: 'Tag Price', type: 'number', readonly: ro },
          { name: 'selling_price', label: 'Selling Price', type: 'number', readonly: ro }, { name: 'picture_path', label: 'Picture file', readonly: ro, wide: true }, { name: 'remarks', label: 'Remarks', type: 'textarea', readonly: ro }], j, { cols: 4 });
        const items = j.items;
        const sec = (title, kind, cols, adder) => {
          const rows = items.filter(i => i.item_kind === kind);
          const tb = h('tbody');
          rows.forEach(i => tb.append(h('tr', null, cols.map(c => h('td', c.ro ? { class: 'ro' } : null, c.cell(i))), h('td.del', null, (kind === 'labour' || kind === 'metal_return' ? ro : matRo) ? '' : h('button.del-btn', { onclick: () => { items.splice(items.indexOf(i), 1); render(); } }, '✕')))));
          if (!rows.length) tb.append(h('tr', null, h('td', { colspan: cols.length + 1, class: 'center muted' }, 'None')));
          return h('div.card', null, h('div.section-t', null, title, adder && !((kind === 'labour' || kind === 'metal_return') ? ro : matRo) ? h('button.btn.sm', { style: { marginLeft: 'auto' }, onclick: adder }, '+ Add') : null),
            h('table.lines', null, h('thead', null, h('tr', null, cols.map(c => h('th', { class: c.num ? 'num' : '' }, c.label)), h('th'))), tb));
        };
        const numCell = (k, roFlag) => i => h('input', { type: 'number', value: i[k] ?? '', readonly: roFlag, oninput: e => { i[k] = Number(e.target.value) || 0; } });
        const metalCols = (roF) => [
          { label: 'Metal', cell: i => h('select', { disabled: roF, onchange: e => { i.metal_type_id = Number(e.target.value); render(); } }, metals.map(m => h('option', { value: m.value, selected: String(m.value) === String(i.metal_type_id) }, m.label))) },
          { label: 'Purity category', cell: i => h('select', { disabled: roF, onchange: e => { i.purity_id = Number(e.target.value) || null; const p = purities.find(x => String(x.value) === e.target.value); if (p) i.purity = p.std_purity; render(); } }, h('option', { value: '' }, '-'), purities.filter(p => String(p.metal_type_id) === String(i.metal_type_id)).map(p => h('option', { value: p.value, selected: String(p.value) === String(i.purity_id) }, p.label))) },
          { label: 'Purity ‰', num: 1, cell: numCell('purity', roF) }, { label: 'Form', cell: i => h('select', { disabled: roF, onchange: e => { i.metal_form = e.target.value; } }, METAL_FORMS.map(f => h('option', { selected: i.metal_form === f }, f))) },
          { label: 'Gross Wt (g)', num: 1, cell: numCell('gross_wt', roF) }, { label: 'Pure Wt', num: 1, ro: 1, cell: i => fmt.wt(i.pure_wt || (Number(i.gross_wt) * TaxEngine.normPurity(i.purity || 0) / 1000)) }, { label: 'Cost', num: 1, ro: 1, cell: i => fmt.money(i.cost) }];
        const addMetal = kind => () => { items.push({ item_kind: kind, metal_type_id: metals[0] && metals[0].value, metal_form: kind === 'metal' ? 'bullion' : 'scrap', gross_wt: 0 }); render(); };
        const addCodes = async () => {
          const s = UI.input({ placeholder: 'Code / certificate' });
          const grid = UI.grid({ selectable: true, height: '50vh', columns: [{ key: 'code', label: 'Code' }, { key: 'division_code', label: 'Div' }, { key: 'description', label: 'Description', width: 240 }, { key: 'carat_wt', label: 'Carat', type: 'wt' }, { key: 'cost', label: 'Cost', type: 'money' }], rows: [] });
          const load = async () => grid.setRows(await apiT('products.list', { search: s.value, status: 'available', branch_id: App.session.branch.id, divisions: ['L', 'C', 'D', 'W', 'M'], limit: 500 }) || []);
          s.addEventListener('keydown', e => e.key === 'Enter' && load());
          UI.modal({ title: 'Add diamonds / stones / codes', width: 900, body: h('div.col', null, s, grid), buttons: [{ label: 'Cancel' }, { label: 'Add', cls: 'primary', onClick: () => { grid.selected().forEach(r => { if (!items.some(i => i.product_id === r.id)) items.push({ item_kind: 'product', product_id: r.id, product_code: r.code, division_code: r.division_code, product_description: r.description, pcs: 1, carat: r.carat_wt, cost: r.cost }); }); render(); } }] });
          load();
        };
        const totals = h('div.totals', null, ...[['Metal cost', j.metal_cost], ['Diamond cost', j.diamond_cost], ['Color stone cost', j.stone_cost], ['Other codes', j.other_cost], ['Labour & charges', j.labour_cost]].map(([l, v]) => h('div', null, h('span', null, l), h('b', null, fmt.money(v)))),
          h('div.grand', null, h('span', null, 'Total Manufacturing Cost'), h('b', null, fmt.money(j.total_cost))));
        const save = async () => {
          const d = { ...hf.get(), id: j.id, branch_id: j.branch_id, items: items.map(i => ({ ...i })) };
          const r = await apiT('mfg.save', d);
          if (r) { UI.toast('Saved', 'ok'); j = await api('mfg.get', r.id); tab.setTitle(j.job_no); render(); }
          return r;
        };
        el.append(h('div.page', null,
          h('div.page-h', null, h('div.v-title', null, h('h2', null, 'Manufacturing Job Card'), h('span.no', null, j.job_no || 'NEW'), UI.badge(j.status)),
            h('div.actions', null,
              !ro ? h('button.btn', { onclick: save }, 'Save') : null,
              j.id && j.status === 'draft' && can('manufacturing.post') ? h('button.btn', { onclick: async () => { if (!await save()) return; if (!await UI.confirm('Issue materials? Metal and codes will move to Work-in-Progress.')) return; try { const r = await withStockConfirm(c => api('mfg.issue', j.id, { confirm_negative: c })); if (r) { UI.toast('Issued ' + r.voucher_no, 'ok'); j = await api('mfg.get', j.id); render(); } } catch (e) { UI.toast(e.message, 'error'); } } }, 'Issue Materials') : null,
              j.id && ['draft', 'in_progress'].includes(j.status) && can('manufacturing.post') ? h('button.btn.primary', { onclick: async () => { if (!await save()) return; if (!await UI.confirm(`Complete job and create finished code ${j.product_code}?`)) return; try { const r = await withStockConfirm(c => api('mfg.complete', j.id, { confirm_negative: c })); if (r) { UI.toast(`Completed - ${j.product_code} created at cost ${fmt.money(r.total_cost)}`, 'ok'); j = await api('mfg.get', j.id); render(); } } catch (e) { UI.toast(e.message, 'error'); } } }, 'Complete & Create Code') : null,
              j.id ? h('button.btn', { onclick: () => Print.preview(Print.jobCard(j)) }, 'Print') : null,
              j.status === 'completed' ? h('button.btn', { onclick: () => Products.enquiry(j.product_code) }, 'Finished code') : null,
              j.id && ['draft', 'in_progress'].includes(j.status) ? h('button.btn.danger', { onclick: async () => { const r = await UI.prompt('Cancel job card', 'Reason'); if (r && await apiT('mfg.cancel', j.id, r) !== undefined) { j = await api('mfg.get', j.id); render(); } } }, 'Cancel Job') : null)),
          j.status === 'in_progress' ? h('div.banner.info', null, 'Materials issued (' + (j.issue_no || '') + '). You can still add labour charges and metal returns before completion.') : null,
          j.status === 'completed' ? h('div.banner.ok', null, `Completed - finished code ${j.product_code} (${j.complete_no || ''})`) : null,
          h('div.card', null, hf.el),
          sec('Metal Issued', 'metal', metalCols(matRo), addMetal('metal')),
          sec('Diamonds, Color Stones & Other Codes Used', 'product', [{ label: 'Code', cell: i => h('b.mono', null, i.product_code) }, { label: 'Div', cell: i => i.division_code }, { label: 'Description', cell: i => i.product_description || '' },
            { label: 'Pcs', num: 1, cell: numCell('pcs', matRo) }, { label: 'Carat', num: 1, cell: numCell('carat', matRo) }, { label: 'Cost', num: 1, ro: 1, cell: i => fmt.money(i.cost) }], addCodes),
          sec('Labour, Making, Setting, Polishing, Laser & Misc. Charges', 'labour', [
            { label: 'Charge type', cell: i => h('select', { disabled: ro, onchange: e => { i.charge_type = e.target.value; } }, CHARGE_TYPES.map(c => h('option', { selected: i.charge_type === c }, c))) },
            { label: 'Goldsmith / Setter (credited)', cell: i => UI.combo({ source: 'ref:workers', value: i.worker_id, allowEmpty: true, disabled: ro, onChange: v => { i.worker_id = v || null; } }) },
            { label: 'Description', cell: i => h('input', { value: i.description || '', readonly: ro, oninput: e => { i.description = e.target.value; } }) },
            { label: 'Amount', num: 1, cell: numCell('cost', ro) }], () => { items.push({ item_kind: 'labour', charge_type: 'making', worker_id: j.goldsmith_id, cost: 0 }); render(); }),
          sec('Metal Returned from Manufacturing (excess / scrap)', 'metal_return', metalCols(ro), addMetal('metal_return')),
          h('div', { style: { display: 'grid', gridTemplateColumns: '1fr 360px', gap: '12px' } }, h('div.muted', null, 'Cost is calculated from actual metal average cost, code costs and charges. Tag price, tag amount and selling price are independent of cost. On completion a new Division M code is created with its own inventory record; labour is credited to the selected worker ledgers.'), totals)));
        el.querySelectorAll('input[type=number]').forEach(i => i.addEventListener('change', () => {}));
      };
      render();
    });
  },

  dismantle() {
    App.openTab('dismantle', 'Dismantling', async (el) => {
      const code = UI.input({ placeholder: 'Product code to dismantle ⏎', class: 'mono' });
      const out = h('div.col');
      const run = async () => {
        out.innerHTML = '';
        const p = await apiT('products.find', code.value.trim());
        if (!p) return UI.toast('Code not found', 'warn');
        const pv = await apiT('mfg.dismantlePreview', p.id);
        if (!pv) return;
        const metals = (pv.metals.length ? pv.metals : [{}]).map(m => ({ metal_type_id: m.metal_type_id, purity_id: m.purity_id, purity: m.purity, gross_wt: r3(m.gross_wt || 0), metal_form: 'scrap', value: '' }));
        const comps = pv.components.map(c => ({ ...c, _sel: true }));
        const metalTypes = await Refs.get('ref:metal_types');
        const date = UI.date(fmt.today()), wWt = UI.num({ value: 0 }), wVal = UI.num({ value: 0 }), chg = UI.num({ value: 0 }), chgParty = UI.combo({ source: 'ref:workers', allowEmpty: true }), rem = UI.input();
        const mtb = h('tbody');
        const drawM = () => { mtb.innerHTML = ''; metals.forEach((m, i) => mtb.append(h('tr', null,
          h('td', null, h('select', { onchange: e => { m.metal_type_id = Number(e.target.value); } }, metalTypes.map(x => h('option', { value: x.value, selected: String(x.value) === String(m.metal_type_id) }, x.label)))),
          h('td', null, h('input', { type: 'number', value: m.purity || '', oninput: e => { m.purity = e.target.value; } })), h('td', null, h('input', { type: 'number', value: m.gross_wt, oninput: e => { m.gross_wt = Number(e.target.value); } })),
          h('td', null, h('input', { type: 'number', value: m.value, placeholder: 'auto (avg cost)', oninput: e => { m.value = e.target.value; } })), h('td.del', null, h('button.del-btn', { onclick: () => { metals.splice(i, 1); drawM(); } }, '✕'))))); };
        drawM();
        out.append(h('div.card', null, h('div.kv', null, h('div', null, 'Product'), h('div', null, h('b', null, p.code), ' - ', p.description || ''), h('div', null, 'Status'), h('div', null, UI.badge(p.status)),
          h('div', null, 'Current cost in stock'), h('div', null, h('b', null, 'AED ' + fmt.money(pv.current_cost))), h('div', null, 'Made by job'), h('div', null, pv.job ? `${pv.job.job_no} (${fmt.date(pv.job.job_date)})` : 'not manufactured in system'))),
          h('div.banner.info', null, 'Dismantling is posted in the current open financial year only. Previous-year closing stock, ledgers and original manufacturing records are never changed — the original code is marked dismantled and recovered materials are taken back at their values with any difference expensed.'),
          h('div.card', null, h('div.section-t', null, 'Metal recovered', h('button.btn.sm', { style: { marginLeft: 'auto' }, onclick: () => { metals.push({ metal_type_id: metalTypes[0].value, purity: 750, gross_wt: 0, value: '' }); drawM(); } }, '+ Metal')),
            h('table.lines', null, h('thead', null, h('tr', null, ['Metal', 'Purity ‰', 'Gross Wt (g)', (App.settings || {}).dismantle_metal_valuation === 'current_rate' ? 'Value (blank = current rate)' : 'Value (blank = avg cost)', ''].map(x => h('th', null, x)))), mtb)),
          h('div.card', null, h('div.section-t', null, 'Stones / codes returned (pieces older than a year get new codes)'), comps.length ? h('table.lines', null, h('thead', null, h('tr', null, ['', 'Code', 'Div', 'Description', 'Status', 'Pcs', 'Carat', 'Cost'].map(x => h('th', null, x)))),
            h('tbody', null, comps.map(c => h('tr', null, h('td', null, h('input', { type: 'checkbox', checked: true, onchange: e => { c._sel = e.target.checked; } })), h('td.mono', null, c.code), h('td', null, c.division_code), h('td', null, c.description), h('td', null, UI.badge(c.status)), h('td.ro', null, fmt.num(c.pcs)), h('td.ro', null, fmt.wt(c.carat)), h('td.ro', null, fmt.money(c.cost)))))) : h('div.muted', null, 'No component codes recorded for this product')),
          h('div.card', null, h('div.form-grid', { style: { '--cols': 6 } }, UI.field('Date', date), UI.field('Wastage (g)', wWt), UI.field('Wastage value', wVal), UI.field('Dismantling charges', chg), UI.field('Charges payable to', chgParty), UI.field('Remarks', rem))),
          h('div.flex', null, h('button.btn.primary', { onclick: async () => {
            if (!await UI.confirm(`Dismantle ${p.code}? This cannot be undone.`)) return;
            try {
              const r = await withStockConfirm((c, authorizer) => api('mfg.dismantle', { authorizer, product_id: p.id, date: date.value, metals: metals.filter(m => Number(m.gross_wt)), components: comps.filter(c => c._sel).map(c => ({ product_id: c.product_id })),
                wastage_wt: Number(wWt.value), wastage_value: Number(wVal.value), charges: Number(chg.value), charges_party_id: chgParty.value || null, remarks: rem.value, confirm_negative: c }));
              if (r) { UI.toast(`Dismantled - ${r.voucher_no}. Recovered ${fmt.money(r.recovered)}, loss ${fmt.money(r.loss)}` + ((r.new_codes || []).length ? `. New codes: ${r.new_codes.join(', ')}` : ''), 'ok'); out.innerHTML = ''; code.value = ''; }
            } catch (e) { UI.toast(e.message, 'error'); }
          } }, 'Post Dismantling')));
      };
      code.addEventListener('keydown', e => e.key === 'Enter' && run());
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Dismantling'), h('div.actions', null, h('button.btn', { onclick: () => Reports.open('dismantle_register') }, 'Register'))),
        h('div.toolbar', null, h('label.field.grow', null, 'Product code', code), h('button.btn', { onclick: run }, 'Load')), out));
    });
  }
};
