/* Generic master-data screens driven by server metadata.
   List window: Add / Edit / Refresh / Export / Full Search / Quick Filter / Advanced Filter / Layout toolbar over a filter-row grid.
   Entry window: Home ribbon (New, Edit, Delete, Refresh | Search, First..Last | Log | Exit), "Header" panel, Save / Cancel. */
const Crud = {
  open(name) {
    App.openTab('crud:' + name, '…', async (el, tab) => {
      const meta = await api('crud.meta', name);
      tab.setTitle(meta.title);
      const listCols = meta.fields.filter(f => f.list).map(f => ({ key: f.name, label: f.label, width: f.width, type: f.type === 'checkbox' ? 'bool' : f.type === 'number' ? 'num' : f.type === 'date' ? 'date' : (f.name === 'status' ? 'badge' : undefined) }));
      const search = h('input', { type: 'search', placeholder: 'Full search…', style: { width: '260px' } });
      const searchBar = h('div.page-tools.hidden', null, h('b', null, 'Full Search'), search, h('button.btn', { onclick: () => reload() }, 'Find'), h('button.btn', { onclick: () => { search.value = ''; reload(); } }, 'Clear'));
      const openRow = r => r && Crud.edit(name, meta, r[meta.pk], reload, grid.view());
      const grid = UI.grid({ columns: listCols, rows: [], onOpen: openRow, height: 'calc(100% - 4px)', focusable: true });
      const reload = async () => { const rows = await apiT('crud.list', name, { search: search.value }); if (rows) grid.setRows(rows); };
      search.addEventListener('keydown', e => { if (e.key === 'Enter') reload(); });
      const canNew = meta.canEdit && !meta.noCreate;
      const groups = [[
        { label: 'Add', icon: 'add', onClick: () => Crud.edit(name, meta, null, reload, grid.view()), disabled: !canNew },
        { label: 'Edit', icon: 'edit', onClick: () => { const r = grid.focused(); if (r) openRow(r); else UI.toast('Select a record first', 'warn'); } },
        { label: 'Refresh', icon: 'refresh', onClick: reload },
        { label: 'Export', icon: 'export', onClick: () => Reports.exportRows(meta.title, listCols, grid.view(), 'xlsx') },
        { label: 'Full Search', icon: 'fullsearch', onClick: () => { searchBar.classList.toggle('hidden'); search.focus(); } },
        { label: 'Quick Filter', icon: 'filter', onClick: () => grid.toggleFilterRow() },
        { label: 'Advanced Filter', icon: 'advfilter', onClick: () => grid.advancedFilter() },
        { label: 'Layout', icon: 'layout', onClick: () => grid.layoutDialog() }]];
      if (name === 'customers' || name === 'suppliers') groups.push([{ label: 'Statement', icon: 'log', onClick: () => { const r = grid.focused(); Reports.open('soa', r ? { party_id: r.id } : {}); } }]);
      groups.push([{ label: 'Exit', icon: 'exit', onClick: () => tab.close() }]);
      const info = name === 'tax_rules' ? h('div.banner.info', null, 'Rules are evaluated by priority (lowest first). The first matching active rule within its effective dates decides the VAT category. Posted documents keep the VAT treatment they were posted with - rule changes never alter history. Have rules validated by your UAE tax consultant.')
        : name === 'metal_purities' ? h('div.banner.info', null, 'Purity is per-mille (‰). Users may type 916 or 9160 / 999.9 or 9999 - values above 1000 are divided by 10. Each purity category accepts an actual purity within its range.') : null;
      el.append(h('div.listwin', null, UI.ribbon({ flat: true, tabs: [{ name: 'Home', groups }] }), searchBar, info, h('div.listwin-grid', null, grid), UI.modeBar('', 'Field Description')));
      await reload();
    }, { icon: 'window' });
  },

  /* Entry window. rows: the list the record was opened from (for First / Previous / Next / Last). */
  async edit(name, meta, id, after, rows, preset) {
    meta = meta || await api('crud.meta', name);
    const key = 'crudedit:' + name + ':' + (id ?? 'new-' + App.uid());
    App.openTab(key, meta.title, async (el, tab) => {
      let curId = id ?? null, data = {}, mode = 'View', f = null;
      const nav = rows || [];
      const fields = meta.fields.filter(x => !(x.virtual && !['branch_ids', 'new_password'].includes(x.name)));
      const header = h('div.card', null, h('h3', null, 'Header'));
      const formBox = h('div');
      header.append(formBox);
      const modeBar = UI.modeBar();
      const btnSave = h('button.btn.primary', { onclick: () => save() }, 'Save');
      const btnCancel = h('button.btn', { onclick: () => { if (mode === 'View') tab.close(); else load(curId); } }, 'Cancel');
      const extra = h('div.flex');
      if (name === 'roles') extra.append(h('button.btn', { onclick: () => curId && Admin.rolePermissions(curId, data.name) }, 'Permissions…'));
      const render = () => {
        const editable = meta.canEdit && mode !== 'View';
        f = UI.form(fields.map(x => ({ ...x, readonly: x.readonly || !editable || (meta.pk !== 'id' && x.name === meta.pk && curId !== null) })), data, { cols: fields.length > 12 ? 3 : 2 });
        formBox.innerHTML = ''; formBox.append(f.el);
        const bp = data.bank_pending;
        if (bp && bp.changes) {
          const lines = Object.entries(bp.changes).map(([k, v]) => `${fmt.label(k)}: ${v || '(blank)'}`).join(' · ');
          const mine = String(bp.requested_by) === String(App.session.user.id);
          formBox.prepend(h('div.banner.warn', null, h('b', null, 'Bank details change waiting for approval'), h('span', null, `${lines} — requested by ${bp.requested_by_name || ''} ${fmt.dt(bp.requested_at)}`),
            can('parties.approve_bank') && !mine ? h('button.btn.sm.primary', { onclick: async () => { if (await apiT('parties.approveBank', curId) !== undefined) { UI.toast('Bank details updated', 'ok'); load(curId); } } }, 'Approve') : null,
            can('parties.approve_bank') ? h('button.btn.sm', { onclick: async () => { const why = await UI.prompt('Reject bank details change', 'Reason'); if (why && await apiT('parties.rejectBank', curId, why) !== undefined) { UI.toast('Change rejected', 'ok'); load(curId); } } }, 'Reject') : null,
            mine ? h('span.muted', null, 'Another user must approve it.') : null));
        }
        btnSave.disabled = !editable; tab.dirty = false;
        modeBar.set(mode, mode === 'View' ? 'Edit Record --> Function Key (F6)' : 'Header New Record --> Function Key (F5)');
        tab.setTitle(meta.title + (curId !== null ? ' - ' + (data.name || data.code || data.username || data.value || curId) : ' - New'));
        ribbon.enable('Edit', meta.canEdit && mode === 'View' && curId !== null);
        ribbon.enable('Delete', meta.canEdit && !meta.noDelete && curId !== null);
        const i = nav.findIndex(r => String(r[meta.pk]) === String(curId));
        ['First', 'Previous'].forEach(l => ribbon.enable(l, nav.length > 0 && i !== 0));
        ['Next', 'Last'].forEach(l => ribbon.enable(l, nav.length > 0 && i !== nav.length - 1));
        formBox.addEventListener('input', () => { tab.dirty = mode !== 'View'; }, { once: true });
      };
      const load = async (pk) => {
        curId = pk ?? null;
        data = curId !== null ? await api('crud.get', name, curId) : { ...(preset || {}) };
        mode = curId !== null ? 'View' : 'New';
        render();
      };
      const go = (where) => {
        if (!nav.length) return;
        const i = nav.findIndex(r => String(r[meta.pk]) === String(curId));
        const j = where === 'first' ? 0 : where === 'last' ? nav.length - 1 : Math.min(nav.length - 1, Math.max(0, (i < 0 ? 0 : i) + (where === 'next' ? 1 : -1)));
        if (tab.dirty && !confirm('Discard unsaved changes?')) return;
        load(nav[j][meta.pk]);
      };
      const save = async () => {
        const payload = f.get();
        if (meta.pk === 'id') payload.id = curId || undefined; else if (curId !== null) payload.__existing = true;
        if (meta.pk !== 'id' && curId !== null) payload[meta.pk] = curId;
        const r = await apiT('crud.save', name, payload);
        if (r === undefined) return;
        UI.toast(r && r.message ? r.message : 'Saved', r && r.message ? 'warn' : 'ok'); Refs.clear(); after && after();
        const newId = r && typeof r === 'object' ? (r[meta.pk] ?? r.id ?? payload[meta.pk]) : (r === true ? payload[meta.pk] : r);
        await load(newId ?? curId ?? payload[meta.pk]);
      };
      const del = async () => {
        if (!await UI.confirm('Delete this record?')) return;
        if (await apiT('crud.delete', name, curId) === undefined) return;
        UI.toast('Deleted', 'ok'); Refs.clear(); after && after(); tab.close();
      };
      const ribbon = UI.entryRibbon({
        new: meta.canEdit && !meta.noCreate ? () => load(null) : null,
        edit: () => { mode = 'Edit'; render(); },
        delete: del,
        refresh: () => load(curId),
        search: () => Crud.open(name),
        first: () => go('first'), prev: () => go('prev'), next: () => go('next'), last: () => go('last'),
        log: can('audit.view') ? () => Admin.audit({ entity: name, entity_id: curId }) : null,
        exit: () => tab.close()
      });
      tab.onKey = e => { if (e.key === 'F6' && mode === 'View' && meta.canEdit && curId !== null) { e.preventDefault(); mode = 'Edit'; render(); } if (e.key === 'F5' && meta.canEdit && !meta.noCreate) { e.preventDefault(); load(null); } };
      el.append(h('div.entrywin', null, ribbon, h('div.entry-body', null, header), h('div.entry-foot', null, extra, h('div.grow'), btnSave, btnCancel), modeBar));
      await load(curId);
    }, { icon: 'window' });
  }
};
