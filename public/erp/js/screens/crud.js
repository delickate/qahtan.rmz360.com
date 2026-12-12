/* Generic master-data screens driven by server metadata */
const Crud = {
  open(name) {
    App.openTab('crud:' + name, '…', async (el, tab) => {
      const meta = await api('crud.meta', name);
      tab.setTitle(meta.title);
      const listCols = meta.fields.filter(f => f.list).map(f => ({ key: f.name, label: f.label, width: f.width, type: f.type === 'checkbox' ? 'bool' : f.type === 'number' ? 'num' : f.type === 'date' ? 'date' : (f.name === 'status' ? 'badge' : undefined) }));
      const search = UI.input({ type: 'search', placeholder: 'Search…', style: { width: '260px' } });
      const grid = UI.grid({ columns: listCols, rows: [], onOpen: r => Crud.edit(name, meta, r[meta.pk], reload), height: 'calc(100vh - 190px)' });
      const reload = async () => { const rows = await apiT('crud.list', name, { search: search.value }); if (rows) grid.setRows(rows); };
      search.addEventListener('input', () => { clearTimeout(search._t); search._t = setTimeout(reload, 250); });
      const extra = [];
      if (name === 'customers' || name === 'suppliers') extra.push(h('button.btn', { onclick: () => { const r = grid.selected()[0]; Reports.open('soa', r ? { party_id: r.id } : {}); } }, 'Statement'));
      el.append(h('div.page', null,
        h('div.page-h', null, h('h2', null, meta.title), search,
          h('div.actions', null, ...extra, h('button.btn', { onclick: reload }, '↻'),
            meta.canEdit && !meta.noCreate ? h('button.btn.primary', { onclick: () => Crud.edit(name, meta, null, reload) }, '+ New') : null,
            h('button.btn', { onclick: () => Reports.exportRows(meta.title, listCols, grid.rows(), 'xlsx') }, 'Excel'))),
        name === 'tax_rules' ? h('div.banner.info', null, 'Rules are evaluated by priority (lowest first). The first matching active rule within its effective dates decides the VAT category. Posted documents keep the VAT treatment they were posted with - rule changes never alter history. Have rules validated by your UAE tax consultant.') : null,
        name === 'metal_purities' ? h('div.banner.info', null, 'Purity is per-mille (‰). Users may type 916 or 9160 / 999.9 or 9999 - values above 1000 are divided by 10. Each purity category accepts an actual purity within its range.') : null,
        grid));
      await reload();
    });
  },

  async edit(name, meta, id, after) {
    let data = {};
    if (id !== null && id !== undefined) data = await api('crud.get', name, id);
    const fields = meta.fields.filter(f => !(f.virtual && !['branch_ids', 'new_password'].includes(f.name)));
    const f = UI.form(fields.map(x => ({ ...x, readonly: x.readonly || !meta.canEdit || (meta.pk !== 'id' && x.name === meta.pk && id) })), data, { cols: fields.length > 12 ? 3 : 2 });
    const buttons = [{ label: 'Close' }];
    if (meta.canEdit && id && !meta.noDelete) buttons.unshift({ label: 'Delete', cls: 'danger', onClick: async () => { if (!await UI.confirm('Delete this record?')) return false; if (await apiT('crud.delete', name, id) === undefined) return false; UI.toast('Deleted', 'ok'); Refs.clear(); after && after(); } });
    if (name === 'roles' && id) buttons.unshift({ label: 'Permissions…', onClick: () => { Admin.rolePermissions(id, data.name); } });
    if (meta.canEdit) buttons.push({ label: 'Save', cls: 'primary', onClick: async () => {
      const payload = f.get();
      if (meta.pk === 'id') payload.id = id || undefined; else if (id) payload.__existing = true;
      if (meta.pk !== 'id' && id) payload[meta.pk] = id;
      const r = await apiT('crud.save', name, payload);
      if (r === undefined) return false;
      UI.toast('Saved', 'ok'); Refs.clear(); after && after();
    } });
    UI.modal({ title: (id ? 'Edit ' : 'New ') + meta.title.replace(/s$/, ''), width: fields.length > 12 ? 860 : 620, body: f.el, buttons });
  }
};
