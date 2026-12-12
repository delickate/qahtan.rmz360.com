/*
 * Web host bridge for the shared Qahtan ERP UI.
 * The desktop app exposes window.qj.call(method, ...args) over Electron IPC; on the website the same
 * calls go to POST /rpc. Desktop-only features (file dialogs, printing, file export) are mapped to
 * browser equivalents here. This file is website-specific and is NOT overwritten by `npm run sync-web`.
 */
(function () {
  const base = document.querySelector('meta[name="qj-base"]').content.replace(/\/$/, '');
  const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
  const absBase = new URL(base + '/', location.href).href.replace(/\/$/, '');

  async function rpc(method, args) {
    let res;
    try {
      res = await fetch(base + '/rpc', { method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ method, args }) });
    } catch (e) { return { ok: false, error: { message: 'Network error - check your connection', code: 'NETWORK' } }; }
    if (res.status === 419) return { ok: false, error: { message: 'Your session has expired. Please log in again.', code: 'AUTH' } };
    if (res.status === 429) return { ok: false, error: { message: 'Too many requests - please wait a moment', code: 'THROTTLE' } };
    try { return await res.json(); } catch (e) { return { ok: false, error: { message: 'Server error (' + res.status + ')', code: 'SERVER' } }; }
  }

  function pickFile(accept) {
    return new Promise(resolve => {
      const inp = document.createElement('input');
      inp.type = 'file';
      if (accept) inp.accept = accept;
      inp.onchange = () => resolve(inp.files[0] || null);
      window.addEventListener('focus', () => setTimeout(() => { if (!inp.files.length) resolve(null); }, 800), { once: true });
      inp.click();
    });
  }

  async function upload(file) {
    const fd = new FormData();
    fd.append('file', file);
    const res = await fetch(base + '/upload', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' }, body: fd });
    const j = await res.json().catch(() => ({ ok: false, error: { message: 'Upload failed (' + res.status + ')' } }));
    if (!j.ok) throw new Error(j.error ? j.error.message : 'Upload failed');
    return j.result;
  }

  function printHtml(html) {
    return new Promise(resolve => {
      const f = document.createElement('iframe');
      Object.assign(f.style, { position: 'fixed', right: '0', bottom: '0', width: '0', height: '0', border: '0' });
      document.body.appendChild(f);
      f.onload = () => {
        setTimeout(() => {
          try { f.contentWindow.focus(); f.contentWindow.print(); } finally { setTimeout(() => { f.remove(); resolve({ ok: true }); }, 1500); }
        }, 400);
      };
      f.srcdoc = html;
    });
  }

  async function postDownload(url, fields) {
    const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf() }, body: (() => { const fd = new FormData(); Object.entries(fields).forEach(([k, v]) => fd.append(k, v)); return fd; })() });
    if (!res.ok) throw new Error('Export failed (' + res.status + ')');
    const blob = await res.blob();
    const cd = res.headers.get('Content-Disposition') || '';
    const m = cd.match(/filename\*?=(?:UTF-8'')?"?([^";]+)"?/i);
    const name = m ? decodeURIComponent(m[1]) : 'export';
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = name; document.body.appendChild(a); a.click();
    setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 2000);
    return name;
  }

  const ok = result => ({ ok: true, result });
  const fail = e => ({ ok: false, error: { message: e.message || String(e), code: e.code || 'ERROR' } });
  const acceptFor = filters => (filters || []).flatMap(f => (f.extensions || []).filter(x => x !== '*').map(x => '.' + x)).join(',');

  // Client-side implementations of desktop-only methods
  const LOCAL = {
    'output.print': async (html) => printHtml(html),
    'output.save': async (kind, report, suggested) => {
      if (kind === 'pdf') { await printHtml(report.html); return 'Use "Save as PDF" in the print dialog'; }
      return postDownload(base + '/export', { kind, report: JSON.stringify({ title: report.title || suggested, subtitle: report.subtitle || '', columns: report.columns, rows: report.rows }) });
    },
    'dialog.openFile': async (filters) => { const f = await pickFile(acceptFor(filters)); return f ? upload(f) : null; },
    'dialog.openFolder': async () => { throw new Error('Folder selection is not available in the browser - type the server folder path instead'); },
    'shell.open': async (p) => { window.open(window.qj.picUrl(p), '_blank'); return true; },
    'file.url': async (p) => window.qj.picUrl(p),
    'backup.run': async () => { location.href = base + '/backup'; return { file: 'Download started', size: 0 }; },
    'backup.restore': async () => { const f = await pickFile('.sql'); if (!f) return null; const path = await upload(f); const r = await rpc('backup.restoreFile', [path]); if (!r.ok) throw Object.assign(new Error(r.error.message), { code: r.error.code }); return r.result; },
    'import.template': async (kind) => { location.href = base + '/import-template/' + encodeURIComponent(kind); return 'download'; }
  };

  window.qj = {
    web: true,
    platform: 'web',
    picUrl: (p, absolute) => (absolute ? absBase : base) + '/pic?path=' + encodeURIComponent(p),
    async call(method, ...args) {
      if (LOCAL[method]) { try { return ok(await LOCAL[method](...args)); } catch (e) { return fail(e); } }
      return rpc(method, args);
    }
  };
})();
