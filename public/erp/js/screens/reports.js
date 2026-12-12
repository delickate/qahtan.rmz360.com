/* Reports: catalogue, parameter forms, results, export */
const Reports = {
  cat: null,
  async catalogueData() { if (!this.cat) this.cat = await api('reports.catalogue'); return this.cat; },

  catalogue() {
    App.openTab('reports', 'Reports', async (el) => {
      const list = await Reports.catalogueData();
      const groups = {};
      list.forEach(r => { (groups[r.group] = groups[r.group] || []).push(r); });
      el.append(h('div.page', null, h('div.page-h', null, h('h2', null, 'Reports'), h('span.sub', null, 'All reports export to Excel, CSV and PDF')),
        h('div.dash-grid', null, Object.entries(groups).map(([g, rs]) => h('div.card', null, h('h3', null, g), h('div.col', { style: { gap: '4px' } }, rs.map(r => h('a', { href: '#', onclick: e => { e.preventDefault(); Reports.open(r.key); } }, r.title))))))));
    });
  },

  async open(key, preset = {}) {
    const list = await Reports.catalogueData();
    const def = list.find(r => r.key === key);
    if (!def) return UI.toast('Report not available for your role', 'warn');
    App.openTab('rep:' + key, def.title, async (el, tab) => {
      const fy = App.session.fy || {};
      const defVal = p => preset[p.name] !== undefined ? preset[p.name] : p.default === 'fy_start' ? (fy.start_date || fmt.today().slice(0, 4) + '-01-01') : p.default === 'today' ? fmt.today() : p.default === 'year_end' ? (fy.end_date || fmt.today()) : '';
      const ctrls = {};
      const fields = def.params.map(p => {
        let c;
        if (p.type === 'date') c = h('input', { type: 'date', value: String(defVal(p)).slice(0, 10) });
        else if (p.type === 'check') { c = h('input', { type: 'checkbox', checked: !!preset[p.name] }); return h('label.field.check', null, (ctrls[p.name] = c), p.label); }
        else if (p.type === 'branches') {
          c = h('div.flex.wrap');
          App.session.branches.forEach(b => c.append(h('label.flex', null, h('input', { type: 'checkbox', value: b.id, checked: !App.session.user.all_branches || false }), b.code)));
          c.getValue = () => [...c.querySelectorAll('input:checked')].map(i => Number(i.value));
        } else if (p.type === 'select') c = UI.combo({ source: p.options, value: preset[p.name] ?? '', allowEmpty: p.blank !== null && !p.required, emptyLabel: p.blank || 'All' });
        else c = UI.input({ value: preset[p.name] || '' });
        ctrls[p.name] = c;
        return h('label.field', { style: { minWidth: p.type === 'select' ? '240px' : '140px' } }, p.label + (p.type === 'branches' ? ' (none = all permitted)' : ''), c);
      });
      const result = h('div');
      let last = null;
      const getParams = () => { const o = {}; def.params.forEach(p => { const c = ctrls[p.name]; o[p.name] = p.type === 'check' ? c.checked : p.type === 'branches' ? c.getValue() : c.value; }); return o; };
      const run = async () => {
        UI.loading(el, true);
        try {
          const r = await api('reports.run', key, getParams());
          r.branchLabel = (r.params.branch_ids || []).map(id => (App.session.branches.find(b => b.id === id) || {}).code).join(', ') || 'All';
          last = r;
          result.innerHTML = '';
          if (r.subtitle) result.append(h('div.banner.info', { style: { marginBottom: '8px' } }, r.subtitle));
          result.append(UI.grid({ columns: r.columns, rows: r.rows, totals: r.totals, height: 'calc(100vh - 300px)',
            onOpen: r.drill === 'voucher_id' ? (x => x.voucher_id && Vouchers.edit(x.voucher_type || null, x.voucher_id)) : r.drill === 'product_code' ? (x => Products.enquiry(x.code)) : (x => x.voucher_id && Vouchers.edit(x.voucher_type, x.voucher_id)) }));
        } catch (e) { UI.toast(e.message, 'error'); }
        UI.loading(el, false);
      };
      const html = () => key === 'soa' && last.layout === 'soa' ? Print.soa(last) : Print.report(last, 'file');
      el.append(h('div.page', { style: { position: 'relative' } },
        h('div.page-h', null, h('h2', null, def.title), h('div.actions', null,
          h('button.btn.primary', { onclick: run }, '▶ Run'),
          h('button.btn', { onclick: () => last && Reports.exportRows(def.title, last.columns, last.rows, 'xlsx', last) }, 'Excel'),
          h('button.btn', { onclick: () => last && Reports.exportRows(def.title, last.columns, last.rows, 'csv', last) }, 'CSV'),
          h('button.btn', { onclick: () => last && Print.pdf(html(), def.title, { landscape: last.columns.length > 9 }) }, 'PDF'),
          h('button.btn', { onclick: () => last && Print.preview(html()) }, 'Preview / Print'))),
        h('div.toolbar', null, fields), result));
      if (preset.autorun !== false && (def.params.every(p => !p.required) || preset.party_id || preset.account_id)) await run();
    });
  },

  async exportRows(title, columns, rows, kind, full) {
    const rep = { title, subtitle: full && full.subtitle, columns: (columns || []).filter(c => c.type !== 'image' && !c.render || c.key), rows: rows || [] };
    const r = await apiT('output.save', kind, rep, title);
    if (r) UI.toast('Exported ' + r, 'ok');
  }
};
