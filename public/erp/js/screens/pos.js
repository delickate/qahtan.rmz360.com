/* Point of Sale - fast retail screen built on the voucher engine */
const POS = {
  open() {
    App.openTab('pos', 'Point of Sale', async (el, tab) => {
      const vt = Vouchers.type('POS');
      const ed = new VoucherEditor(vt, h('div'), tab);
      const reset = async () => {
        const walkin = (await Refs.get('ref:customers')).find(c => c.is_walkin);
        ed.v = { voucher_type: 'POS', voucher_date: fmt.today(), branch_id: App.session.branch.id, currency: 'AED', exchange_rate: 1, status: 'draft', extra: { tourist: {} }, party_id: walkin ? walkin.value : null };
        ed.lines = []; ed.payments = []; ed.allocations = []; ed.ro = false;
        ed.methods = await Refs.get('ref:payment_methods'); ed.purities = await Refs.get('ref:purities'); ed.metals = await Refs.get('ref:metal_types'); ed.taxCats = await Refs.get('ref:tax_categories');
        await ed.loadParty(ed.v.party_id, true);
        party.value = ed.v.party_id; walkName.value = ''; walkPhone.value = ''; tourist.checked = false; touristBox.classList.add('hidden');
        draw();
      };
      const scan = UI.input({ placeholder: 'Scan barcode or type product code ⏎   (F4 search)', autocomplete: 'off' });
      const party = UI.combo({ source: 'ref:customers', placeholder: 'Customer', onChange: async v => { ed.v.party_id = v; await ed.loadParty(v, true); draw(); } });
      const sp = UI.combo({ source: 'ref:employees', allowEmpty: true, placeholder: 'Salesperson', onChange: v => { ed.v.salesperson_id = v; } });
      const walkName = UI.input({ placeholder: 'Walk-in customer name', oninput: e => { ed.v.party_name = e.target.value; } });
      const walkPhone = UI.input({ placeholder: 'Mobile', oninput: e => { ed.v.party_phone = e.target.value; } });
      const tourist = h('input', { type: 'checkbox', onchange: e => { ed.v.extra.tourist.enabled = e.target.checked; touristBox.classList.toggle('hidden', !e.target.checked); } });
      const touristBox = h('div.flex.hidden', null, ['passport', 'nationality', 'tag'].map(k => UI.input({ placeholder: { passport: 'Passport no', nationality: 'Nationality', tag: 'Tax-free tag no' }[k], oninput: e => { ed.v.extra.tourist[k] = e.target.value; } })));
      const banner = h('div'), cart = h('div.pos-cart'), totals = h('div.col'), pays = h('div.col');
      const draw = () => {
        ed.compute();
        const t = ed.tot;
        banner.innerHTML = '';
        if (ed.partyBal && !(ed.party && ed.party.is_walkin) && Math.abs(ed.partyBal.balance) > 0.009) banner.append(h('div.banner.warn', null, h('b', null, `Outstanding dues: AED ${fmt.money(ed.partyBal.balance)}`), ed.partyBal.overdue > 0 ? h('b', null, `Overdue ${fmt.money(ed.partyBal.overdue)}`) : null));
        cart.innerHTML = '';
        const tb = h('tbody');
        ed.lines.forEach((l, i) => tb.append(h('tr', null,
          h('td', null, l._product && l._product.picture_resolved ? h('img.thumb', { src: picUrl(l._product.picture_resolved), style: { width: '40px', height: '40px' } }) : ''),
          h('td', null, h('b.mono', null, l._product ? l._product.code : l.line_kind === 'metal' ? (ed.metals.find(m => String(m.value) === String(l.metal_type_id)) || {}).label : 'Service'), h('div.muted', null, l.description || '')),
          h('td.ro', null, l.line_kind === 'metal' ? fmt.wt(l.gross_wt) + ' g' : fmt.num(l.pcs)),
          h('td', { style: { width: '120px' } }, h('input', { type: 'number', value: l.rate_basis === 'lump' ? l.entry_amount : l.rate, oninput: e => { if (l.rate_basis === 'lump') l.entry_amount = Number(e.target.value) || 0; else l.rate = Number(e.target.value) || 0; drawTotals(); } })),
          h('td', { style: { width: '90px' } }, h('input', { type: 'number', value: l.discount || '', placeholder: 'Disc', oninput: e => { l.discount = Number(e.target.value) || 0; drawTotals(); } })),
          h('td.ro', null, h('span.badge', null, l.tax_code || '-')), h('td.ro', { 'data-tot': i }, fmt.money(l.total)),
          h('td.del', null, h('button.del-btn', { onclick: () => { ed.lines.splice(i, 1); draw(); } }, '✕')))));
        cart.append(ed.lines.length ? h('table.lines', null, h('thead', null, h('tr', null, ['', 'Item', 'Qty', 'Price', 'Discount', 'VAT', 'Total', ''].map(x => h('th', null, x)))), tb) : h('div.empty-state', null, 'Scan an item to begin'));
        drawTotals();
      };
      const drawTotals = () => {
        ed.compute(); const t = ed.tot;
        cart.querySelectorAll('[data-tot]').forEach(c => { c.textContent = fmt.money(ed.lines[c.dataset.tot].total); });
        totals.innerHTML = '';
        totals.append(h('div.pos-total', null, h('div.flex', null, h('span', null, 'Items'), h('b', { style: { marginLeft: 'auto' } }, ed.lines.length)),
          h('div.flex', null, h('span', null, 'Taxable'), h('b', { style: { marginLeft: 'auto' } }, fmt.money(t.taxable))), h('div.flex', null, h('span', null, 'VAT'), h('b', { style: { marginLeft: 'auto' } }, fmt.money(t.vat))),
          h('div', { style: { marginTop: '6px' } }, 'TOTAL AED'), h('div.big', null, fmt.money(t.net)),
          h('div.flex', null, h('span', null, 'Paid'), h('b', { style: { marginLeft: 'auto' } }, fmt.money(t.paid))),
          h('div.flex', { style: { color: t.net - t.paid > 0.009 ? '#ffcf70' : '#8fe0b0' } }, h('span', null, t.net - t.paid >= 0 ? 'Balance due' : 'Change'), h('b', { style: { marginLeft: 'auto', fontSize: '18px' } }, fmt.money(Math.abs(r2(t.net - t.paid)))))));
        pays.innerHTML = '';
        ed.payments.forEach((p, i) => { const m = ed.methods.find(x => String(x.value) === String(p.method_id)) || {};
          pays.append(h('div.flex', null, h('span', { style: { width: '120px' } }, m.label), h('input', { type: 'number', value: p.amount, oninput: e => { p.amount = Number(e.target.value) || 0; drawTotals(); } }),
            ['card', 'cheque', 'pdc'].includes(m.kind) ? h('input', { placeholder: m.kind === 'card' ? 'Approval' : 'Cheque no', value: p.cheque_no || '', oninput: e => { p.cheque_no = e.target.value; } }) : null,
            m.kind === 'pdc' ? h('input', { type: 'date', value: p.cheque_date || '', onchange: e => { p.cheque_date = e.target.value; } }) : null,
            h('button.del-btn', { onclick: () => { ed.payments.splice(i, 1); drawTotals(); } }, '✕'))); });
      };
      const addCode = async (code) => {
        const p = await apiT('products.find', code);
        if (!p) return UI.toast(`Code ${code} not found`, 'warn');
        if (ed.lines.some(l => l.product_id === p.id)) return UI.toast('Already in cart', 'warn');
        const l = ed.newLine('product'); ed.applyProduct(l, p); ed.lines.push(l); draw();
      };
      scan.addEventListener('keydown', async e => { if (e.key === 'Enter' && scan.value.trim()) { const c = scan.value.trim(); scan.value = ''; await addCode(c); } if (e.key === 'F4') { e.preventDefault(); find(); } });
      const find = () => { ed.linesBody = h('tbody'); ed.renderLinesInto = () => draw(); ed.searchProducts(); };
      const addMetal = () => {
        const l = ed.newLine('metal'); const f = UI.form([{ name: 'metal_type_id', label: 'Metal', type: 'select', options: 'ref:metal_types', required: true }, { name: 'purity_id', label: 'Purity', type: 'select', options: 'ref:purities' },
          { name: 'metal_form', label: 'Form', type: 'select', options: METAL_FORMS }, { name: 'gross_wt', label: 'Weight (g)', type: 'number' }, { name: 'rate', label: 'Rate per pure g', type: 'number' }, { name: 'making_rate', label: 'Making per g', type: 'number' }],
          { metal_type_id: l.metal_type_id, metal_form: 'jewellery', rate: (ed.metals[0] || {}).current_rate }, { cols: 2 });
        UI.modal({ title: 'Sell metal by weight', width: 520, body: f.el, buttons: [{ label: 'Cancel' }, { label: 'Add', cls: 'primary', onClick: () => { const d = f.get(); const pu = ed.purities.find(x => String(x.value) === String(d.purity_id)); Object.assign(l, d, { purity: pu ? pu.std_purity : 999.9, rate_basis: 'pure', description: pu ? pu.label : '' }); ed.lines.push(l); draw(); } }] });
      };
      const addService = () => {
        const s = UI.combo({ source: 'ref:services' }), amt = UI.num(), d = UI.input();
        UI.modal({ title: 'Add service', width: 460, body: h('div.col', null, UI.field('Service', s), UI.field('Description', d), UI.field('Amount', amt)), buttons: [{ label: 'Cancel' }, { label: 'Add', cls: 'primary', onClick: () => { const o = s.option(); if (!o) return false; const l = ed.newLine('service'); Object.assign(l, { service_id: s.value, description: d.value || o.name, entry_amount: Number(amt.value) || Number(o.default_rate) || 0 }); ed.lines.push(l); draw(); } }] });
      };
      const pay = (m) => { ed.compute(); const due = r2(ed.tot.net - ed.tot.paid); ed.payments.push({ method_id: m.value, amount: Math.max(0, due), currency: 'AED', exchange_rate: 1 }); drawTotals(); };
      const complete = async () => {
        if (!ed.lines.length) return UI.toast('Cart is empty', 'warn');
        ed.v.voucher_date = fmt.today();
        const p = ed.payload(true);
        try {
          const r = await withStockConfirm((c, authorizer) => api('vouchers.save', { ...p, confirm_negative: c, authorizer }));
          if (!r) return;
          UI.toast(`Sale ${r.voucher_no} completed`, 'ok');
          const v = await api('vouchers.get', r.id);
          const html = await Print.voucher(v, { copies: ['Customer Copy'], tag: true, paper: 'A5' }, 'file');
          if (await UI.confirm(`Sale ${r.voucher_no} posted.\nPrint receipt / tax invoice?`, { ok: 'Print' })) Print.print(html);
          Refs.clear('ref:customers');
          await reset();
          scan.focus();
        } catch (e) { UI.toast(e.message, 'error'); }
      };
      el.append(h('div.pos', null,
        h('div.pos-left', null,
          h('div.flex', null, h('h2', { style: { color: 'var(--navy)' } }, 'Point of Sale'), h('span.muted', null, App.session.branch.name), h('div', { style: { marginLeft: 'auto', display: 'flex', gap: '6px' } },
            h('button.btn', { onclick: find }, '🔍 Find (F4)'), h('button.btn', { onclick: addMetal }, '+ Metal'), h('button.btn', { onclick: addService }, '+ Service / Repair'),
            h('button.btn', { onclick: () => Vouchers.edit('SRT') }, '↩ Refund / Return'), h('button.btn.danger', { onclick: async () => { if (await UI.confirm('Clear the current sale?')) reset(); } }, 'Clear'))),
          h('div.pos-scan', null, scan), banner, cart),
        h('div.pos-right', null,
          UI.field('Customer', party), h('div.flex', null, walkName, walkPhone), UI.field('Salesperson', sp),
          h('label.flex', null, tourist, 'Tourist VAT refund'), touristBox,
          totals, h('div.section-t', null, 'Payment'), h('div.pay-btns', null, (POS._methods = []), ...[]), pays,
          h('button.btn.gold.lg', { onclick: complete }, '✔ Complete Sale  (F10)'))));
      const payBtns = el.querySelector('.pay-btns');
      (await Refs.get('ref:payment_methods')).forEach(m => payBtns.append(h('button.btn', { onclick: () => pay(m) }, m.label)));
      el.addEventListener('keydown', e => { if (e.key === 'F10') { e.preventDefault(); complete(); } });
      tab.onActivate = () => setTimeout(() => scan.focus(), 30);
      await reset();
      scan.focus();
    });
  }
};
