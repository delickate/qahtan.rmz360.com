/* Tree-style master screens: General Master (all simple lists) and Chart Of Accounts. */
const LOOKUP_NAMES = {
  category: 'CATEGORY MASTER', brand: 'BRAND MASTER', product_type: 'PRODUCT TYPE MASTER', stone_type: 'STONE TYPE MASTER', diamond_type: 'DIAMOND TYPE MASTER',
  shape: 'SHAPE MASTER', color: 'COLOR MASTER', clarity: 'CLARITY MASTER', cut: 'CUT MASTER', polish: 'POLISH MASTER', symmetry: 'SYMMETRY MASTER', laboratory: 'CERTIFICATE MASTER',
  girdle: 'GIRDLE MASTER', culet: 'CULET MASTER', strap_type: 'STRAP TYPE MASTER', dial_shape: 'DIAL SHAPE', dial_color: 'DIAL COLOR', movement: 'WATCH MOVEMENT', watch_material: 'MATERIAL MASTER',
  job_type: 'JOB TYPE MASTER', id_type: 'ID TYPE MASTER', department: 'DEPARTMENT MASTER', expense_purpose: 'EXPENSE PURPOSE MASTER'
};
const LOOKUP_TREE = [
  { node: 'PRODUCT', types: ['category', 'brand', 'product_type'] },
  { node: 'DIAMOND', types: ['diamond_type', 'stone_type', 'shape', 'color', 'clarity', 'cut', 'polish', 'symmetry', 'laboratory', 'girdle', 'culet'] },
  { node: 'WATCH', types: ['strap_type', 'dial_shape', 'dial_color', 'movement', 'watch_material'] },
  { node: 'GENERAL', types: ['job_type', 'id_type', 'department', 'expense_purpose'] }
];

const Masters = {
  divisions() { Crud.open('divisions'); },

  general() {
    App.openTab('general', 'General Master', async (el, tab) => {
      const meta = await api('crud.meta', 'lookups');
      const known = new Set(LOOKUP_TREE.flatMap(g => g.types));
      const typeField = meta.fields.find(f => f.name === 'type');
      const extraTypes = (typeField && Array.isArray(typeField.options) ? typeField.options : []).filter(t => !known.has(t));
      const tree = extraTypes.length ? [...LOOKUP_TREE, { node: 'OTHER', types: extraTypes }] : LOOKUP_TREE;
      let all = [], type = tree[0].types[0], cur = null, mode = 'View';
      const treeEl = h('div.tree');
      const heading = h('div.tree-heading');
      const grid = UI.grid({ columns: [{ key: '_no', label: 'No', width: 40 }, { key: 'value', label: 'Code', width: 200 }, { key: 'division_code', label: 'Division', width: 70 }, { key: 'is_active', label: 'Active', type: 'bool' }],
        rows: [], height: '100%', onClick: r => show(r), onOpen: r => { show(r); if (meta.canEdit) setMode('Edit'); } });
      const code = h('input', { type: 'text' });
      const div = UI.combo({ source: 'ref:divisions', allowEmpty: true });
      const block = h('input', { type: 'checkbox' });
      const sort = h('input', { type: 'number' });
      const btnSave = h('button.btn.primary', { onclick: () => save() }, 'Save');
      const btnClose = h('button.btn', { onclick: () => { setMode('View'); show(cur); } }, 'Close');
      const modeBar = UI.modeBar();
      const setMode = m => {
        mode = m;
        const ro = mode === 'View';
        code.readOnly = ro; div.disable(ro); block.disabled = ro; sort.readOnly = ro; btnSave.disabled = ro; btnClose.disabled = ro;
        modeBar.set(mode, ro ? 'Header New Record --> Function Key (F5)' : 'Enter the code and press Save');
        ribbon.enable('Edit', meta.canEdit && ro && !!cur); ribbon.enable('Delete', meta.canEdit && ro && !!cur);
      };
      const show = r => { cur = r || null; code.value = r ? r.value : ''; div.value = r ? (r.division_code || '') : ''; block.checked = r ? !Number(r.is_active) : false; sort.value = r ? (r.sort_order ?? '') : ''; setMode('View'); };
      const fill = () => {
        const list = all.filter(r => r.type === type).map((r, i) => ({ ...r, _no: i + 1 }));
        heading.textContent = LOOKUP_NAMES[type] || fmt.label(type).toUpperCase() + ' MASTER';
        grid.setRows(list); show(list[0] || null);
      };
      const drawTree = () => {
        treeEl.innerHTML = '';
        for (const g of tree) {
          const kids = h('div.tree-kids');
          const node = h('div.tree-node.open', null, h('div.tree-row.parent', { onclick: () => node.classList.toggle('open') }, h('span.tg'), h('span.red', null, g.node)), kids);
          g.types.forEach(t => kids.append(h('div.tree-row' + (t === type ? '.cur' : ''), { onclick: () => { type = t; drawTree(); fill(); } }, h('span.leaf', null, t === type ? '▶' : ''), LOOKUP_NAMES[t] || fmt.label(t).toUpperCase())));
          treeEl.append(node);
        }
      };
      const load = async () => { all = await apiT('crud.list', 'lookups', {}) || []; fill(); };
      const save = async () => {
        if (!code.value.trim()) return UI.toast('Code is required', 'warn');
        const payload = { id: mode === 'Edit' && cur ? cur.id : undefined, type, value: code.value.trim(), division_code: div.value || null, sort_order: sort.value === '' ? 0 : Number(sort.value), is_active: block.checked ? 0 : 1 };
        if (await apiT('crud.save', 'lookups', payload) === undefined) return;
        UI.toast('Saved', 'ok'); Refs.clear(); await load(); setMode('View');
      };
      const ribbon = UI.entryRibbon({
        new: meta.canEdit ? () => { cur = null; code.value = ''; div.value = ''; block.checked = false; sort.value = ''; setMode('New'); code.focus(); } : null,
        edit: () => { setMode('Edit'); code.focus(); },
        delete: async () => { if (!cur || !await UI.confirm('Delete "' + cur.value + '"?')) return; if (await apiT('crud.delete', 'lookups', cur.id) !== undefined) { UI.toast('Deleted', 'ok'); Refs.clear(); load(); } },
        search: () => grid.toggleFilterRow(), attach: null,
        log: can('audit.view') ? () => Admin.audit({ entity: 'lookups', entity_id: cur && cur.id }) : null,
        exit: () => tab.close()
      });
      tab.onKey = e => { if (e.key === 'F5' && meta.canEdit) { e.preventDefault(); ribbon.btn('New').click(); } };
      const editPanel = h('div.card', null, h('h3', null, 'Details'),
        h('div.form-grid', { style: { '--cols': 2 } }, UI.field('CODE', code), UI.field('Division', div), UI.field('Sort Order', sort), h('label.field.check', null, block, 'BLOCK TRANSACTION')),
        h('div.entry-foot', null, h('div.grow'), btnSave, btnClose));
      el.append(h('div.entrywin', null, ribbon,
        h('div.split', null, h('div.split-l', null, treeEl), h('div.split-r', null, heading, h('div.split-grid', null, grid), editPanel)), modeBar));
      drawTree(); setMode('View'); await load();
    }, { icon: 'folder' });
  },

  chartOfAccounts() {
    App.openTab('coa', 'Chart Of Accounts', async (el, tab) => {
      const meta = await api('crud.meta', 'accounts');
      let all = [], curNode = null;
      const treeEl = h('div.tree');
      const grid = UI.grid({ columns: [{ key: 'name', label: 'Account Head', width: 260 }, { key: 'code', label: 'Accode', width: 90 }, { key: 'type', label: 'Type' }, { key: '_mode', label: 'Mode' }, { key: 'currency', label: 'Curr' }],
        rows: [], height: '100%', onOpen: r => Crud.edit('accounts', meta, r.id, load, grid.view()) });
      const modeBar = UI.modeBar('', 'Double-click an account to open it');
      const kids = id => all.filter(a => (a.parent_id || null) === id).sort((a, b) => String(a.code).localeCompare(String(b.code)));
      const showNode = a => {
        curNode = a;
        grid.setRows(kids(a ? a.id : null).map(x => ({ ...x, _mode: Number(x.is_group) ? 'Group' : 'Ledger' })));
        treeEl.querySelectorAll('.tree-row.cur').forEach(x => x.classList.remove('cur'));
      };
      const drawTree = () => {
        treeEl.innerHTML = '';
        const branch = (a, depth) => {
          const children = kids(a.id);
          const node = h('div.tree-node' + (depth < 1 ? '.open' : ''));
          const row = h('div.tree-row' + (Number(a.is_group) ? '.parent' : ''), { onclick: () => { showNode(a); row.classList.add('cur'); } },
            h('span.tg', { onclick: e => { e.stopPropagation(); node.classList.toggle('open'); } }, children.length ? '' : null), h('span', { class: Number(a.is_group) ? 'red' : '' }, a.name));
          if (!children.length) row.querySelector('.tg').classList.add('none');
          node.append(row);
          if (children.length) { const k = h('div.tree-kids'); children.forEach(c => k.append(branch(c, depth + 1))); node.append(k); }
          return node;
        };
        const root = h('div.tree-node.open', null, h('div.tree-row.parent.cur', { onclick: e => { showNode(null); e.currentTarget.classList.add('cur'); } }, h('span.tg.none'), h('span.root', null, 'CHART OF ACCOUNTS')));
        const k = h('div.tree-kids'); kids(null).forEach(a => k.append(branch(a, 0))); root.append(k);
        treeEl.append(root);
      };
      const load = async () => { all = await apiT('crud.list', 'accounts', {}) || []; drawTree(); showNode(curNode ? all.find(a => a.id === curNode.id) || null : null); };
      const expandAll = open => treeEl.querySelectorAll('.tree-node').forEach(n => n.classList.toggle('open', open));
      const ribbon = UI.entryRibbon({
        new: meta.canEdit ? () => Crud.edit('accounts', meta, null, load, null, curNode ? { parent_id: curNode.id, type: curNode.type } : {}) : null,
        edit: () => { const r = grid.focused() || curNode; if (r) Crud.edit('accounts', meta, r.id, load, grid.view()); else UI.toast('Select an account', 'warn'); },
        delete: meta.canEdit ? async () => { const r = grid.focused(); if (!r) return UI.toast('Select an account in the grid', 'warn'); if (!await UI.confirm('Delete account ' + r.code + ' - ' + r.name + '?')) return; if (await apiT('crud.delete', 'accounts', r.id) !== undefined) { UI.toast('Deleted', 'ok'); Refs.clear(); load(); } } : null,
        refresh: load, search: () => grid.toggleFilterRow(),
        print: () => Reports.open('trial_balance'),
        attach: null, log: can('audit.view') ? () => Admin.audit({ entity: 'accounts' }) : null, copy: null,
        exit: () => tab.close()
      });
      el.append(h('div.entrywin', null, ribbon,
        h('div.split', null, h('div.split-l.wide', null, treeEl,
          h('div.tree-tools', null, h('button.btn.sm', { title: 'Expand all', onclick: () => expandAll(true) }, '⊕'), h('button.btn.sm', { title: 'Collapse all', onclick: () => expandAll(false) }, '⊖'))),
        h('div.split-r', null, h('div.split-grid', null, grid))), modeBar));
      await load();
    }, { icon: 'folder' });
  }
};
