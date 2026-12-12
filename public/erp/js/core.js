/* Renderer core: API, DOM helpers, components. Global namespace: App, UI, api, h, fmt, Refs */
const App = { session: null, screens: {}, tax: null };

// ---------------------------------------------------------------- API
async function api(method, ...args) {
  const res = await window.qj.call(method, ...args);
  if (res.ok) return res.result;
  const err = new Error(res.error.message); err.code = res.error.code; err.data = res.error.data;
  if (err.code === 'AUTH' && App.session && method !== 'auth.login') { App.session = null; UI.toast(err.message, 'error'); App.showLogin && App.showLogin(); }
  throw err;
}
// call API showing errors as toast; returns undefined on error
async function apiT(method, ...args) {
  try { return await api(method, ...args); } catch (e) { UI.toast(e.message, 'error'); return undefined; }
}

// ---------------------------------------------------------------- DOM
function h(tag, attrs, ...children) {
  const [t, ...cls] = tag.split('.');
  const el = document.createElement(t || 'div');
  if (cls.length) el.className = cls.join(' ');
  if (attrs) for (const [k, v] of Object.entries(attrs)) {
    if (v === undefined || v === null || v === false) continue;
    if (k === 'class') el.className += (el.className ? ' ' : '') + v;
    else if (k === 'style' && typeof v === 'object') Object.assign(el.style, v);
    else if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2).toLowerCase(), v);
    else if (k === 'html') el.innerHTML = v;
    else if (k === 'value') el.value = v;
    else if (k === 'checked') el.checked = !!v;
    else if (k === 'dataset') Object.assign(el.dataset, v);
    else el.setAttribute(k, v === true ? '' : v);
  }
  for (const c of children.flat(Infinity)) {
    if (c === null || c === undefined || c === false) continue;
    el.appendChild(c instanceof Node ? c : document.createTextNode(String(c)));
  }
  return el;
}
const $ = (sel, root) => (root || document).querySelector(sel);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

// ---------------------------------------------------------------- formatting
const fmt = {
  money(v, d = 2) { if (v === null || v === undefined || v === '' || isNaN(v)) return ''; return Number(v).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d }); },
  wt(v) { return fmt.money(v, 3); },
  num(v) { if (v === null || v === undefined || v === '') return ''; return Number(v).toLocaleString('en-US', { maximumFractionDigits: 3 }); },
  date(v) { if (!v) return ''; const s = String(v).slice(0, 10); const [y, m, d] = s.split('-'); return d ? `${d}/${m}/${y}` : s; },
  dt(v) { if (!v) return ''; const d = new Date(v); return isNaN(d) ? String(v) : d.toLocaleString('en-GB'); },
  today() { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; },
  label(s) { return String(s || '').replace(/_/g, ' '); }
};
const r2 = n => TaxEngine.r2(n);
const r3 = n => TaxEngine.r3(n);
const can = p => !!(App.session && App.session.user.perms.includes(p));
const picUrl = p => p ? (window.qj.picUrl ? window.qj.picUrl(p) : 'qpic://' + encodeURIComponent(p)) : null; // web host serves pictures over HTTP

// ---------------------------------------------------------------- reference cache
const Refs = {
  cache: {},
  async get(src) {
    if (Array.isArray(src)) return src.map(o => typeof o === 'object' ? o : { value: o, label: o === '' ? '-' : fmt.label(o) });
    if (!this.cache[src]) this.cache[src] = api('ref.options', src).catch(e => { delete this.cache[src]; throw e; });
    return this.cache[src];
  },
  clear(prefix) { Object.keys(this.cache).forEach(k => { if (!prefix || k.startsWith(prefix)) delete this.cache[k]; }); },
  async label(src, value) { const l = await this.get(src); const o = l.find(x => String(x.value) === String(value)); return o ? o.label : ''; }
};

// ---------------------------------------------------------------- UI
const UI = {
  toast(msg, type = 'info', ms = 3800) {
    const t = h('div.toast.' + type, null, msg);
    $('#toasts').appendChild(t);
    setTimeout(() => t.remove(), type === 'error' ? 7000 : ms);
  },

  modal({ title, body, buttons, width, onClose }) {
    const back = h('div.modal-back');
    const box = h('div.modal', { style: { width: width ? width + 'px' : 'auto' } });
    const close = () => { back.remove(); document.removeEventListener('keydown', onKey); onClose && onClose(); };
    const onKey = e => { if (e.key === 'Escape') { e.stopPropagation(); close(); } };
    document.addEventListener('keydown', onKey);
    const bodyEl = h('div.modal-b');
    if (typeof body === 'function') body(bodyEl, close); else if (body) bodyEl.append(body);
    const foot = h('div.modal-f');
    (buttons || [{ label: 'Close' }]).forEach(b => foot.append(h('button.btn' + (b.cls ? '.' + b.cls : ''), { onclick: async () => { if (b.onClick) { const r = await b.onClick(close); if (r === false) return; } if (!b.keepOpen) close(); } }, b.label)));
    box.append(h('div.modal-h', null, h('h3', null, title || ''), h('button.x', { onclick: close }, '×')), bodyEl, foot);
    back.append(box);
    back.addEventListener('mousedown', e => { if (e.target === back) close(); });
    $('#modals').append(back);
    setTimeout(() => { const f = bodyEl.querySelector('input:not([readonly]),select,textarea'); f && f.focus(); }, 30);
    return { close, el: bodyEl, box };
  },

  confirm(msg, { title = 'Confirm', ok = 'Yes', cls = 'primary' } = {}) {
    return new Promise(res => {
      let done = false;
      UI.modal({ title, body: h('div', { style: { whiteSpace: 'pre-wrap', maxWidth: '560px' } }, msg), onClose: () => { if (!done) res(false); },
        buttons: [{ label: 'Cancel', onClick: () => { done = true; res(false); } }, { label: ok, cls, onClick: () => { done = true; res(true); } }] });
    });
  },

  prompt(title, label, { value = '', type = 'text', required = true } = {}) {
    return new Promise(res => {
      let done = false;
      const inp = h('input', { type, value });
      UI.modal({ title, width: 420, body: h('label.field', null, label, inp), onClose: () => { if (!done) res(null); },
        buttons: [{ label: 'Cancel', onClick: () => { done = true; res(null); } }, { label: 'OK', cls: 'primary', onClick: () => { if (required && !inp.value.trim()) { UI.toast('Value required', 'warn'); return false; } done = true; res(inp.value.trim()); } }] });
      inp.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); inp.closest('.modal').querySelector('.modal-f .btn.primary').click(); } });
    });
  },

  loading(el, on) {
    let l = el.querySelector(':scope > .loading');
    if (on && !l) el.append(h('div.loading', null, 'Loading…'));
    if (!on && l) l.remove();
  },

  // Searchable combo box. opts: { options|source, value, placeholder, onChange(value, option), allowEmpty, allowNew, cls }
  combo(opts = {}) {
    let options = [], value = opts.value ?? '', current = null;
    const input = h('input.input' + (opts.cls ? '.' + opts.cls : ''), { type: 'text', placeholder: opts.placeholder || '', autocomplete: 'off' });
    const wrap = h('div.combo', null, input, h('span.caret', null, '▼'));
    let list = null, active = 0, filtered = [];
    const findOpt = v => options.find(o => String(o.value) === String(v));
    const show = () => {
      if (opts.disabled) return;
      close();
      const q = input.value.toLowerCase().trim();
      const showAll = current && input.value === current.label;
      filtered = options.filter(o => showAll || !q || String(o.label).toLowerCase().includes(q)).slice(0, 300);
      list = h('div.combo-list');
      if (opts.allowEmpty) filtered.unshift({ value: '', label: opts.emptyLabel || '— none —' });
      if (opts.allowNew && q && !options.some(o => String(o.label).toLowerCase() === q)) filtered.push({ value: input.value.trim(), label: `+ Use "${input.value.trim()}"`, isNew: true });
      if (!filtered.length) list.append(h('div.empty', null, 'No matches'));
      filtered.forEach((o, i) => list.append(h('div', { class: i === active ? 'active' : '', onmousedown: e => { e.preventDefault(); pick(o); } }, o.label)));
      const r = input.getBoundingClientRect();
      Object.assign(list.style, { left: r.left + 'px', top: (r.bottom + 2) + 'px', minWidth: r.width + 'px' });
      document.body.append(list);
      const lr = list.getBoundingClientRect();
      if (lr.bottom > window.innerHeight - 8) list.style.top = Math.max(8, r.top - lr.height - 2) + 'px';
      wrap.classList.add('open');
    };
    const close = () => { if (list) list.remove(); list = null; wrap.classList.remove('open'); };
    const pick = (o) => {
      value = o.value; current = o.isNew ? { value: o.value, label: o.value } : (o.value === '' ? null : o);
      if (o.isNew && !findOpt(o.value)) options.push({ value: o.value, label: o.value });
      input.value = current ? current.label : '';
      close(); opts.onChange && opts.onChange(value, current);
    };
    input.addEventListener('focus', () => { input.select(); active = 0; show(); });
    input.addEventListener('input', () => { active = 0; show(); });
    input.addEventListener('blur', () => setTimeout(() => {
      close();
      if (!input.value.trim()) { if (value !== '' && value !== null) { value = ''; current = null; opts.onChange && opts.onChange('', null); } }
      else input.value = current ? current.label : (opts.allowNew ? input.value : '');
      if (opts.allowNew && input.value && (!current || current.label !== input.value)) { value = input.value.trim(); current = { value, label: value }; opts.onChange && opts.onChange(value, current); }
    }, 120));
    input.addEventListener('keydown', e => {
      if (!list && (e.key === 'ArrowDown')) { show(); return; }
      if (!list) return;
      if (e.key === 'ArrowDown') { active = Math.min(filtered.length - 1, active + 1); e.preventDefault(); refreshActive(); }
      else if (e.key === 'ArrowUp') { active = Math.max(0, active - 1); e.preventDefault(); refreshActive(); }
      else if (e.key === 'Enter' || e.key === 'Tab') { if (filtered[active]) { if (e.key === 'Enter') e.preventDefault(); pick(filtered[active]); } }
      else if (e.key === 'Escape') { close(); e.stopPropagation(); }
    });
    const refreshActive = () => { [...list.children].forEach((c, i) => c.classList.toggle('active', i === active)); const a = list.children[active]; a && a.scrollIntoView({ block: 'nearest' }); };
    const setOptions = (list2) => { options = list2; current = findOpt(value) || null; if (current) input.value = current.label; else if (opts.allowNew && value) input.value = value; };
    if (opts.source || opts.options) Refs.get(opts.source || opts.options).then(setOptions).catch(e => UI.toast(e.message, 'error'));
    Object.defineProperty(wrap, 'value', { get: () => value, set: v => { value = v ?? ''; current = findOpt(value) || null; input.value = current ? current.label : (opts.allowNew && value ? value : ''); } });
    wrap.option = () => current;
    wrap.setOptions = setOptions;
    wrap.focus = () => input.focus();
    wrap.input = input;
    wrap.disable = (d) => { opts.disabled = d; input.readOnly = d; };
    if (opts.disabled) input.readOnly = true;
    return wrap;
  },

  // Data grid. opts: { columns:[{key,label,type,width,render,align,total}], rows, onOpen(row), height, filter, selectable, footer, rowClass }
  grid(opts) {
    const wrap = h('div.grid-wrap', { style: { maxHeight: opts.height || 'calc(100vh - 260px)' } });
    let rows = opts.rows || [], sortKey = null, sortDir = 1, filter = '';
    const sel = new Set();
    const isNum = c => ['money', 'num', 'wt'].includes(c.type);
    const cell = (c, r) => {
      if (c.render) return c.render(r);
      const v = r[c.key];
      if (c.type === 'money') return v === null || v === undefined || v === '' ? '' : fmt.money(v);
      if (c.type === 'wt') return v === null || v === undefined || v === '' ? '' : fmt.wt(v);
      if (c.type === 'num') return fmt.num(v);
      if (c.type === 'date') return fmt.date(v);
      if (c.type === 'badge') return v ? h('span.badge.' + v, null, fmt.label(v)) : '';
      if (c.type === 'bool') return v ? '✓' : '';
      if (c.type === 'image') return v ? h('img.thumb', { src: picUrl(v), onerror: e => e.target.remove() }) : '';
      return v ?? '';
    };
    const render = () => {
      let data = rows;
      if (filter) { const q = filter.toLowerCase(); data = data.filter(r => opts.columns.some(c => String(r[c.key] ?? '').toLowerCase().includes(q))); }
      if (sortKey) { const c = opts.columns.find(x => x.key === sortKey); data = [...data].sort((a, b) => { const x = a[sortKey], y = b[sortKey]; if (isNum(c)) return ((Number(x) || 0) - (Number(y) || 0)) * sortDir; return String(x ?? '').localeCompare(String(y ?? '')) * sortDir; }); }
      const thead = h('thead', null, h('tr', null, opts.selectable ? h('th', { style: { width: '28px' } }, h('input', { type: 'checkbox', onchange: e => { data.forEach(r => e.target.checked ? sel.add(r) : sel.delete(r)); render(); } })) : null,
        opts.columns.map(c => h('th', { class: isNum(c) ? 'num' : '', style: c.width ? { minWidth: c.width + 'px' } : null, onclick: () => { if (sortKey === c.key) sortDir = -sortDir; else { sortKey = c.key; sortDir = 1; } render(); } },
          c.label, sortKey === c.key ? (sortDir > 0 ? ' ▲' : ' ▼') : ''))));
      const tbody = h('tbody');
      data.forEach(r => {
        const tr = h('tr', { class: [(opts.onOpen ? 'click' : ''), r._bold ? 'bold' : '', r._total ? 'total' : '', sel.has(r) ? 'sel' : '', opts.rowClass ? opts.rowClass(r) : ''].join(' ') },
          opts.selectable ? h('td', null, r._bold ? '' : h('input', { type: 'checkbox', checked: sel.has(r), onclick: e => e.stopPropagation(), onchange: e => { e.target.checked ? sel.add(r) : sel.delete(r); tr.classList.toggle('sel', e.target.checked); } })) : null,
          opts.columns.map(c => { const v = cell(c, r); const neg = isNum(c) && Number(r[c.key]) < 0; return h('td', { class: (isNum(c) || c.align === 'right' ? 'num ' : '') + (neg ? 'neg ' : '') + (c.wrap ? 'wrap' : ''), title: typeof v === 'string' ? v : '' }, v); }));
        if (opts.onOpen) tr.addEventListener('dblclick', () => opts.onOpen(r));
        if (opts.onClick) tr.addEventListener('click', () => opts.onClick(r, tr));
        tbody.append(tr);
      });
      const parts = [thead, tbody];
      const totCols = opts.columns.filter(c => c.total || (opts.totals && isNum(c) && c.total !== false));
      if (totCols.length && data.length) {
        const plain = data.filter(r => !r._bold && !r._total);
        parts.push(h('tfoot', null, h('tr', null, opts.selectable ? h('td') : null, opts.columns.map((c, i) => {
          if (i === 0) return h('td', null, `${plain.length} rows`);
          if (!totCols.includes(c)) return h('td');
          const s = plain.reduce((a, r) => a + (Number(r[c.key]) || 0), 0);
          return h('td.num', null, c.type === 'wt' ? fmt.wt(s) : c.type === 'num' ? fmt.num(r3(s)) : fmt.money(s));
        }))));
      }
      wrap.innerHTML = '';
      const table = h('table.grid', null, parts);
      wrap.append(data.length ? table : h('div', null, table, h('div.grid-empty', null, opts.empty || 'No records')));
    };
    render();
    wrap.setRows = r => { rows = r || []; sel.clear(); render(); };
    wrap.setFilter = f => { filter = f; render(); };
    wrap.selected = () => [...sel];
    wrap.rows = () => rows;
    return wrap;
  },

  // Form builder: fields [{name,label,type,options|source,required,readonly,hint,wide,full,default,allowNew}]
  form(fields, data = {}, { cols = 4, onChange } = {}) {
    const el = h('div.form-grid', { style: { '--cols': cols } });
    const ctrls = {};
    for (const f of fields) {
      if (f.hidden) continue;
      let c;
      const v = data[f.name] ?? f.default ?? '';
      const ro = f.readonly;
      if (f.type === 'select' && (f.options || f.source)) {
        c = UI.combo({ source: f.options || f.source, value: v, allowEmpty: !f.required, allowNew: f.allowNew, disabled: ro, onChange: () => onChange && onChange(f.name, c.value) });
      } else if (f.type === 'multiselect') {
        c = h('div.flex.wrap', { style: { minHeight: '30px' } });
        const vals = new Set((data[f.name] || []).map(String));
        Refs.get(f.options).then(list => list.forEach(o => c.append(h('label.flex', null, h('input', { type: 'checkbox', value: o.value, checked: vals.has(String(o.value)) }), o.label))));
        Object.defineProperty(c, 'value', { get: () => [...c.querySelectorAll('input:checked')].map(i => Number(i.value) || i.value) });
      } else if (f.type === 'checkbox') {
        c = h('input', { type: 'checkbox', checked: v === true || Number(v) === 1, disabled: ro, onchange: () => onChange && onChange(f.name, c.checked) });
        Object.defineProperty(c, 'val', { get: () => c.checked ? 1 : 0 });
      } else if (f.type === 'textarea') {
        c = h('textarea', { value: v, readonly: ro, rows: 2, oninput: () => onChange && onChange(f.name, c.value) });
      } else {
        const type = { number: 'number', date: 'date', password: 'password' }[f.type] || 'text';
        c = h('input', { type, value: type === 'date' ? String(v || '').slice(0, 10) : v, readonly: ro, step: 'any', class: f.required ? 'req' : '', oninput: () => onChange && onChange(f.name, c.value) });
      }
      ctrls[f.name] = c;
      const lab = f.type === 'checkbox' ? h('label.field.check', null, c, f.label) : h('label.field', null, h('span', null, f.label, f.required ? ' *' : ''), c, f.hint ? h('span.hint', null, f.hint) : null);
      if (f.wide || f.type === 'textarea' || f.type === 'multiselect') lab.classList.add('wide');
      if (f.full) lab.classList.add('full');
      el.append(lab);
    }
    return {
      el, ctrls,
      get() { const o = {}; for (const [k, c] of Object.entries(ctrls)) { const f = fields.find(x => x.name === k); o[k] = f.type === 'checkbox' ? (c.checked ? 1 : 0) : f.type === 'number' ? (c.value === '' ? null : Number(c.value)) : c.value; } return o; },
      set(d) { for (const [k, c] of Object.entries(ctrls)) { if (!(k in d)) continue; const f = fields.find(x => x.name === k); if (f.type === 'checkbox') c.checked = !!Number(d[k]); else if (f.type === 'date') c.value = String(d[k] || '').slice(0, 10); else c.value = d[k] ?? ''; } }
    };
  },

  field(label, ctrl, cls) { return h('label.field' + (cls ? '.' + cls : ''), null, label, ctrl); },
  input(attrs) { return h('input', { type: 'text', ...attrs }); },
  num(attrs) { return h('input', { type: 'number', step: 'any', ...attrs }); },
  date(value, attrs) { return h('input', { type: 'date', value: value || fmt.today(), ...attrs }); },
  badge(v) { return h('span.badge.' + v, null, fmt.label(v)); }
};

// Handle NEGATIVE_STOCK confirm loop for any API call that accepts {confirm_negative}
async function withStockConfirm(fn) {
  try { return await fn(false); }
  catch (e) {
    if (e.code === 'NEGATIVE_STOCK') {
      const ok = await UI.confirm('Stock warning:\n\n• ' + (e.data || []).join('\n• ') + '\n\nDo you want to continue and save anyway?', { title: '⚠ Negative / unavailable stock', ok: 'Continue & Save', cls: 'danger' });
      if (!ok) return undefined;
      return fn(true);
    }
    throw e;
  }
}
