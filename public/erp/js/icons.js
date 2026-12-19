/* Office 2010 style icon set (inline SVG, 32x32 view box). Icons.svg(name, size) returns an <svg> element. */
const Icons = {
  defs: {
    new: '<path d="M8 3h11l6 6v20H8z" fill="#fff" stroke="#6d84a3" stroke-width="1.4"/><path d="M19 3v6h6" fill="#dfe8f4" stroke="#6d84a3" stroke-width="1.4"/>',
    add: '<path d="M8 3h11l6 6v20H8z" fill="#fff" stroke="#6d84a3" stroke-width="1.4"/><circle cx="12" cy="21" r="8" fill="#3aa241" stroke="#23772a"/><path d="M12 16v10M7 21h10" stroke="#fff" stroke-width="2.6"/>',
    edit: '<path d="M6 4h12l5 5v19H6z" fill="#fff" stroke="#6d84a3" stroke-width="1.4"/><path d="M12 25l2-6 13-13 4 4-13 13z" fill="#f6c443" stroke="#a37616"/><path d="M12 25l2-6 4 4z" fill="#f3dcae"/><path d="M27 6l4 4" stroke="#d1452f" stroke-width="2.4"/>',
    delete: '<path d="M6 4h12l5 5v19H6z" fill="#fff" stroke="#6d84a3" stroke-width="1.4"/><path d="M15 15l12 12M27 15L15 27" stroke="#d1301c" stroke-width="4" stroke-linecap="round"/>',
    refresh: '<path d="M25 11a10 10 0 1 0 1 9" fill="none" stroke="#3d79c4" stroke-width="3.4"/><path d="M27 4v9h-9z" fill="#3d79c4"/>',
    search: '<rect x="5" y="3" width="17" height="22" fill="#fff" stroke="#6d84a3" stroke-width="1.4"/><circle cx="16" cy="16" r="7" fill="#d8ecfb" stroke="#3d5f8c" stroke-width="2.4"/><path d="M21 21l7 7" stroke="#3d5f8c" stroke-width="4" stroke-linecap="round"/>',
    first: '<path d="M8 6v20" stroke="#5b7fae" stroke-width="3"/><path d="M27 6L11 16l16 10z" fill="#5b7fae"/>',
    prev: '<path d="M24 6L8 16l16 10z" fill="#5b7fae"/>',
    next: '<path d="M8 6l16 10L8 26z" fill="#5b7fae"/>',
    last: '<path d="M24 6v20" stroke="#5b7fae" stroke-width="3"/><path d="M5 6l16 10L5 26z" fill="#5b7fae"/>',
    print: '<rect x="9" y="3" width="14" height="9" fill="#fff" stroke="#6d84a3"/><rect x="3" y="11" width="26" height="12" rx="2" fill="#8c9bb0" stroke="#55657c"/><rect x="9" y="19" width="14" height="10" fill="#fff" stroke="#6d84a3"/><circle cx="25" cy="15" r="1.4" fill="#59d26b"/>',
    certificate: '<rect x="4" y="3" width="20" height="25" fill="#fff" stroke="#6d84a3" stroke-width="1.4"/><path d="M8 9h12M8 13h12M8 17h8" stroke="#9fb2cc"/><circle cx="23" cy="22" r="5" fill="#f2b632" stroke="#a87412"/><path d="M20 26l-1 5 4-2 4 2-1-5" fill="#d1452f"/>',
    attach: '<path d="M10 17V8a5 5 0 0 1 10 0v13a3 3 0 0 1-6 0v-11" fill="none" stroke="#6d7f97" stroke-width="2.4"/><rect x="13" y="18" width="16" height="11" fill="#e8eef7" stroke="#6d84a3"/>',
    log: '<rect x="7" y="3" width="18" height="26" fill="#f3f6fa" stroke="#6d84a3" stroke-width="1.4"/><path d="M11 9h10M11 13h10M11 17h10M11 21h10M11 25h6" stroke="#8b9bb1" stroke-width="1.6"/>',
    copy: '<path d="M4 3h12l4 4v16H4z" fill="#fff" stroke="#6d84a3" stroke-width="1.3"/><path d="M12 9h12l4 4v16H12z" fill="#fff" stroke="#6d84a3" stroke-width="1.3"/>',
    exit: '<rect x="3" y="3" width="26" height="26" rx="3" fill="#e2563c" stroke="#a52e1b"/><path d="M10 10l12 12M22 10L10 22" stroke="#fff" stroke-width="3.6" stroke-linecap="round"/>',
    save: '<rect x="4" y="4" width="24" height="24" rx="2" fill="#4c76b3" stroke="#2c4f84"/><rect x="9" y="4" width="14" height="9" fill="#fff"/><rect x="9" y="18" width="14" height="10" fill="#dfe8f4"/><rect x="18" y="6" width="3" height="5" fill="#4c76b3"/>',
    post: '<rect x="3" y="5" width="20" height="22" fill="#fff" stroke="#6d84a3" stroke-width="1.4"/><path d="M14 16h15M23 9l7 7-7 7" fill="none" stroke="#3aa241" stroke-width="3.2"/>',
    audit: '<circle cx="16" cy="16" r="12" fill="#e3ebf6" stroke="#6d84a3" stroke-width="1.4"/><path d="M10 16l4 4 8-9" fill="none" stroke="#3aa241" stroke-width="3.4"/>',
    export: '<rect x="3" y="5" width="18" height="22" fill="#fff" stroke="#6d84a3" stroke-width="1.4"/><rect x="6" y="9" width="12" height="14" fill="#3aa241"/><path d="M8 12l8 8M16 12l-8 8" stroke="#fff" stroke-width="1.8"/><path d="M19 16h11M25 11l5 5-5 5" fill="none" stroke="#3d79c4" stroke-width="2.6"/>',
    fullsearch: '<circle cx="13" cy="13" r="9" fill="#d8ecfb" stroke="#3d5f8c" stroke-width="2.6"/><path d="M20 20l9 9" stroke="#3d5f8c" stroke-width="4.4" stroke-linecap="round"/><path d="M9 10a5 5 0 0 1 5-3" stroke="#fff" stroke-width="2" fill="none"/>',
    filter: '<path d="M3 4h26l-10 12v11l-6-3v-8z" fill="#8fb3dc" stroke="#3d5f8c" stroke-width="1.4"/>',
    advfilter: '<path d="M3 4h26l-10 12v11l-6-3v-8z" fill="#b9c5d6" stroke="#55657c" stroke-width="1.4"/><circle cx="24" cy="24" r="6" fill="#f2b632" stroke="#a87412"/><path d="M24 21v6M21 24h6" stroke="#fff" stroke-width="1.8"/>',
    layout: '<rect x="3" y="5" width="26" height="22" fill="#fff" stroke="#6d84a3" stroke-width="1.4"/><rect x="3" y="5" width="26" height="5" fill="#8fb3dc"/><rect x="3" y="10" width="8" height="17" fill="#dfe8f4"/>',
    close: '<path d="M8 8l16 16M24 8L8 24" stroke="#c0392b" stroke-width="3.6" stroke-linecap="round"/>',
    folder: '<path d="M2 8h10l2 3h16v17H2z" fill="#f3c654" stroke="#b5871f"/><path d="M2 13h28v15H2z" fill="#f8d878" stroke="#b5871f"/><path d="M22 4l1.6 3.3 3.6.5-2.6 2.5.6 3.6-3.2-1.7-3.2 1.7.6-3.6-2.6-2.5 3.6-.5z" fill="#f6a623" stroke="#b5671f" stroke-width=".6"/>',
    folderopen: '<path d="M2 8h10l2 3h16v17H2z" fill="#9ec3ea" stroke="#3d6fa8"/><path d="M5 14h27l-4 14H2z" fill="#cfe2f6" stroke="#3d6fa8"/><path d="M22 4l1.6 3.3 3.6.5-2.6 2.5.6 3.6-3.2-1.7-3.2 1.7.6-3.6-2.6-2.5 3.6-.5z" fill="#f6a623" stroke="#b5671f" stroke-width=".6"/>',
    app: '<circle cx="16" cy="16" r="13" fill="#2f6db5"/><path d="M16 5a11 11 0 0 1 0 22a7 7 0 0 0 0-14a4 4 0 0 1 0-8z" fill="#7fb4ea"/><circle cx="16" cy="16" r="3" fill="#fff"/>',
    window: '<rect x="3" y="5" width="26" height="22" fill="#fff" stroke="#3d6fa8" stroke-width="1.6"/><rect x="3" y="5" width="26" height="5" fill="#5b8fd0"/>',
    user: '<circle cx="16" cy="11" r="6" fill="none" stroke="#5b7fae" stroke-width="2.4"/><path d="M5 29a11 9 0 0 1 22 0" fill="none" stroke="#5b7fae" stroke-width="2.4"/>',
    lock: '<rect x="6" y="14" width="20" height="14" rx="2" fill="none" stroke="#5b7fae" stroke-width="2.4"/><path d="M10 14V10a6 6 0 0 1 12 0v4" fill="none" stroke="#5b7fae" stroke-width="2.4"/>',
    home: '<path d="M4 16L16 5l12 11" fill="none" stroke="#5b7fae" stroke-width="2.4"/><path d="M8 14v14h16V14" fill="none" stroke="#5b7fae" stroke-width="2.4"/><rect x="13" y="19" width="6" height="9" fill="#5b7fae"/>',
    calendar: '<rect x="4" y="6" width="24" height="22" rx="2" fill="none" stroke="#5b7fae" stroke-width="2.4"/><path d="M4 12h24M10 3v6M22 3v6" stroke="#5b7fae" stroke-width="2.4"/>',
    computer: '<rect x="3" y="4" width="26" height="18" rx="1" fill="#dfe8f4" stroke="#4a6489" stroke-width="1.6"/><path d="M11 28h10M16 22v6" stroke="#4a6489" stroke-width="2.4"/>',
    clock: '<circle cx="16" cy="16" r="12" fill="#e3ebf6" stroke="#4a6489" stroke-width="2"/><path d="M16 8v8l6 4" fill="none" stroke="#4a6489" stroke-width="2.4"/>',
    building: '<rect x="6" y="4" width="20" height="25" fill="#5b8fd0" stroke="#2c4f84"/><path d="M10 9h4M18 9h4M10 14h4M18 14h4M10 19h4M18 19h4" stroke="#fff" stroke-width="2.4"/><rect x="14" y="23" width="4" height="6" fill="#fff"/>',
    approve: '<circle cx="16" cy="16" r="12" fill="#3aa241" stroke="#23772a"/><path d="M10 16l4 4 8-9" fill="none" stroke="#fff" stroke-width="3.4"/>',
    cancel: '<circle cx="16" cy="16" r="12" fill="#fff" stroke="#d1301c" stroke-width="2.6"/><path d="M8 24L24 8" stroke="#d1301c" stroke-width="2.6"/>',
    run: '<circle cx="16" cy="16" r="13" fill="#3aa241" stroke="#23772a"/><path d="M12 9l11 7-11 7z" fill="#fff"/>',
    chart: '<rect x="3" y="3" width="26" height="26" fill="#fff" stroke="#6d84a3"/><rect x="7" y="17" width="4" height="9" fill="#3d79c4"/><rect x="14" y="10" width="4" height="16" fill="#3aa241"/><rect x="21" y="13" width="4" height="13" fill="#f2b632"/>',
    barcode: '<rect x="3" y="6" width="26" height="20" fill="#fff" stroke="#6d84a3"/><path d="M7 9v14M10 9v14M12 9v14M15 9v14M19 9v14M21 9v14M24 9v14" stroke="#1d2635" stroke-width="1.6"/>',
    gem: '<path d="M8 5h16l5 7-13 16L3 12z" fill="#bfe1fb" stroke="#3d6fa8" stroke-width="1.4"/><path d="M3 12h26M12 5l-2 7 6 16 6-16-2-7" fill="none" stroke="#3d6fa8"/>',
    money: '<rect x="2" y="8" width="28" height="16" rx="2" fill="#7ac27f" stroke="#2f7d35"/><circle cx="16" cy="16" r="5" fill="#d9f0da" stroke="#2f7d35"/>',
    settings: '<circle cx="16" cy="16" r="5" fill="none" stroke="#4a6489" stroke-width="3"/><path d="M16 2v6M16 24v6M2 16h6M24 16h6M6 6l4 4M22 22l4 4M26 6l-4 4M6 26l4-4" stroke="#4a6489" stroke-width="3"/>',
    support: '<circle cx="16" cy="16" r="13" fill="#e3ebf6" stroke="#3d6fa8" stroke-width="2"/><path d="M12 12a4 4 0 1 1 5 4c-1 .6-1 1.5-1 3" fill="none" stroke="#3d6fa8" stroke-width="2.6"/><circle cx="16" cy="23" r="1.6" fill="#3d6fa8"/>'
  },
  svg(name, size = 32) {
    const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    // Corporate theme: single-colour line icons that take the surrounding text colour
    if (this.line && this.corporate && this.corporate() && (this.line[name] || !this.defs[name])) {
      s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('width', size); s.setAttribute('height', size); s.setAttribute('aria-hidden', 'true');
      s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor'); s.setAttribute('stroke-width', '1.8');
      s.setAttribute('stroke-linecap', 'round'); s.setAttribute('stroke-linejoin', 'round'); s.classList.add('ico-line', 'ico-' + name);
      s.innerHTML = this.line[name] || this.line.folder;
      return s;
    }
    const d = this.defs[name] || this.defs.window;
    s.setAttribute('viewBox', '0 0 32 32'); s.setAttribute('width', size); s.setAttribute('height', size); s.setAttribute('aria-hidden', 'true');
    s.innerHTML = d;
    return s;
  },
  // map a button caption to an icon name (used to turn ordinary buttons into ribbon buttons)
  forLabel(label) {
    const l = String(label || '').toLowerCase().replace(/[^a-z /&]/g, '').trim();
    const map = [['new', 'add'], ['add', 'add'], ['edit', 'edit'], ['delete', 'delete'], ['remove', 'delete'], ['refresh', 'refresh'], ['reload', 'refresh'], ['search', 'search'], ['find', 'search'],
      ['first', 'first'], ['previous', 'prev'], ['next', 'next'], ['last', 'last'], ['certificate', 'certificate'], ['print', 'print'], ['preview', 'print'], ['attach', 'attach'], ['log', 'log'], ['audit', 'audit'],
      ['copy', 'copy'], ['clone', 'copy'], ['exit', 'exit'], ['close', 'exit'], ['save', 'save'], ['post', 'post'], ['excel', 'export'], ['csv', 'export'], ['export', 'export'], ['import', 'export'],
      ['filter', 'filter'], ['layout', 'layout'], ['approve', 'approve'], ['reject', 'cancel'], ['cancel', 'cancel'], ['run', 'run'], ['statement', 'log'], ['register', 'log'], ['tag', 'barcode'],
      ['barcode', 'barcode'], ['metal', 'gem'], ['code', 'gem'], ['service', 'settings'], ['setting', 'settings'], ['numbering', 'settings'], ['complete', 'approve'], ['refund', 'cancel'], ['download', 'export'],
      ['load', 'folderopen'], ['open', 'folderopen'], ['branches', 'building'], ['company', 'building'], ['gl', 'chart'], ['accounting', 'chart'], ['receive', 'approve'], ['convert', 'post'], ['deposit', 'money'],
      ['cleared', 'approve'], ['bounced', 'cancel'], ['returned', 'cancel'], ['start', 'run'], ['year', 'calendar'], ['role', 'user'], ['user', 'user'], ['password', 'lock'], ['backup', 'save'], ['restore', 'refresh']];
    for (const [k, v] of map) if (l.split(/[ /&]+/).some(w => w.startsWith(k))) return v;
    if (/^\+/.test(label)) return 'add';
    if (/↻/.test(label)) return 'refresh';
    return null;
  }
};
