const Dashboard = {
  open() {
    App.openTab('dashboard', 'Dashboard', async (el, tab) => {
      const load = async () => {
        el.innerHTML = '';
        const d = await apiT('dashboard.get');
        if (!d) return;
        const s = App.session;
        const max = Math.max(1, ...d.trend.map(t => Number(t.amt)));
        const rateInputs = d.rates.map(r => {
          const inp = UI.num({ value: r.current_rate, style: { width: '110px' } });
          return h('div.flex', null, h('span', { style: { width: '90px' } }, r.name), inp, can('master.edit') ? h('button.btn.sm', { onclick: async () => { if (await apiT('metal.setRate', r.id, Number(inp.value)) !== undefined) { UI.toast(r.name + ' rate updated', 'ok'); Refs.clear('metal'); } } }, 'Set') : null);
        });
        el.append(h('div.page', null,
          h('div.page-h', null, h('h2', null, 'Dashboard'), h('span.sub', null, `${s.branch.name} · ${new Date().toLocaleDateString('en-GB')}`),
            h('div.actions', null, h('button.btn', { onclick: load }, '↻ Refresh'))),
          h('div.kpis', null,
            kpi("Today's Sales", 'AED ' + fmt.money(d.todaySales.amt), `${d.todaySales.n} invoices`),
            kpi('Month to Date', 'AED ' + fmt.money(d.monthSales.amt), `${d.monthSales.n} invoices`),
            kpi('Receivables', 'AED ' + fmt.money(d.receivable), 'all branches'),
            kpi('Payables', 'AED ' + fmt.money(d.payable), 'suppliers & workers'),
            kpi('Open Job Cards', d.jobs, 'draft / in progress'),
            kpi('Gold Stock (branch)', fmt.wt((d.metal.find(m => m.name === 'Gold') || {}).gross || 0) + ' g', 'pure ' + fmt.wt((d.metal.find(m => m.name === 'Gold') || {}).pure || 0) + ' g')),
          h('div.dash-grid', null,
            h('div.card', null, h('h3', null, 'Sales - last 12 months'), d.trend.length ? h('div.bars', null, d.trend.map(t => h('div.b', { title: 'AED ' + fmt.money(t.amt) }, h('i', { style: { height: (Number(t.amt) / max * 100) + '%' } }), h('span', null, t.m.slice(2))))) : h('div.muted', null, 'No sales yet')),
            h('div.card', null, h('h3', null, 'Stock by division (this branch)'), UI.grid({ height: '220px', columns: [{ key: 'name', label: 'Division' }, { key: 'codes', label: 'Codes', type: 'num' }, { key: 'cost', label: 'Cost (AED)', type: 'money' }], rows: d.stock, totals: true })),
            h('div.card', null, h('h3', null, 'Metal stock (this branch)'), UI.grid({ height: '180px', columns: [{ key: 'name', label: 'Metal' }, { key: 'gross', label: 'Gross (g)', type: 'wt' }, { key: 'pure', label: 'Pure (g)', type: 'wt' }], rows: d.metal }),
              h('h3', { style: { marginTop: '12px' } }, 'Metal rates (AED / pure g)'), h('div.col', null, rateInputs)),
            h('div.card', null, h('h3', null, 'Cheques due within 7 days'), UI.grid({ height: '200px', empty: 'No PDCs due', columns: [{ key: 'cheque_date', label: 'Date', type: 'date' }, { key: 'direction', label: 'Type' }, { key: 'cheque_no', label: 'Cheque' }, { key: 'party', label: 'Party' }, { key: 'amount', label: 'Amount', type: 'money' }], rows: d.pdcDue, onOpen: () => Admin.pdc() })),
            d.transfers.length ? h('div.card', null, h('h3', null, 'Incoming branch transfers'), UI.grid({ height: '180px', columns: [{ key: 'voucher_no', label: 'Transfer' }, { key: 'voucher_date', label: 'Date', type: 'date' }, { key: 'from_branch', label: 'From' }], rows: d.transfers, onOpen: r => Vouchers.edit('BTO', r.id) })) : null,
            d.pending.length ? h('div.card', null, h('h3', null, 'Pending approvals'), UI.grid({ height: '180px', columns: [{ key: 'voucher_no', label: 'Doc' }, { key: 'voucher_date', label: 'Date', type: 'date' }, { key: 'party_name', label: 'Party' }, { key: 'base_net_total', label: 'Amount', type: 'money' }], rows: d.pending, onOpen: r => Vouchers.edit(r.voucher_type, r.id) })) : null,
            d.expiring.length ? h('div.card', null, h('h3', null, 'Employee documents expiring (60 days)'), UI.grid({ height: '180px', columns: [{ key: 'full_name', label: 'Employee' }, { key: 'doc', label: 'Document' }, { key: 'exp', label: 'Expiry', type: 'date' }], rows: d.expiring })) : null)));
      };
      tab.onActivate = () => {};
      await load();
    });
    function kpi(l, v, s) { return h('div.kpi', null, h('div.l', null, l), h('div.v', null, v), h('div.s', null, s)); }
  }
};
