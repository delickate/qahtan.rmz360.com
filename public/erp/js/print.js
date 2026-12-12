/* Printable HTML documents. mode 'screen' uses qpic:// images, 'file' uses file:/// (print window) */
const Print = {
  img(p, mode) { if (!p) return ''; if (window.qj.picUrl) return window.qj.picUrl(p, true); return mode === 'file' ? 'file:///' + encodeURI(p.replace(/\\/g, '/')).replace(/#/g, '%23') : picUrl(p); },

  css: `
    *{box-sizing:border-box} body{font-family:Arial,Helvetica,sans-serif;font-size:11px;color:#111;margin:0;padding:18px 22px}
    .hdr{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid #4a90d9;padding-bottom:6px;margin-bottom:10px}
    .co b{font-size:17px;display:block;margin-bottom:2px} .co div{font-size:10px;line-height:1.35}
    .ttl{font-size:16px;font-weight:bold;text-align:right} .ttl small{display:block;font-size:10px;font-weight:normal;color:#444;margin-top:3px}
    .boxes{display:flex;gap:10px;margin-bottom:8px} .box{border:1px solid #333;border-radius:3px;padding:6px 8px;flex:1;font-size:10.5px;line-height:1.45}
    .box.to{display:flex;gap:8px} .box.to .lbl{background:#111;color:#fff;writing-mode:vertical-rl;transform:rotate(180deg);padding:2px;font-weight:bold;font-size:10px;text-align:center}
    .box b.n{font-size:12.5px} table{width:100%;border-collapse:collapse} th{background:#7aa7dd;color:#111;border:1px solid #333;padding:4px 5px;font-size:10.5px}
    td{border:1px solid #555;padding:3px 5px;vertical-align:top;font-size:10.5px} td.n,th.n{text-align:right;white-space:nowrap} tr.b td{font-weight:bold}
    .tot{margin-left:auto;width:320px;margin-top:6px} .tot td{border:1px solid #888} .tot tr.g td{font-weight:bold;font-size:12.5px;background:#eef3fb}
    .foot{margin-top:10px;font-size:10px;display:flex;justify-content:space-between} .sig{margin-top:44px;display:flex;justify-content:space-between;font-size:10.5px}
    .sig div{border-top:1px solid #333;width:200px;text-align:center;padding-top:3px} .note{border:1px dashed #555;padding:5px 8px;margin-top:8px;font-size:10.5px;font-weight:bold}
    .pg{display:flex;justify-content:space-between;font-size:9.5px;color:#333;margin-top:14px;border-top:1px solid #999;padding-top:4px} img.pic{width:58px;height:58px;object-fit:cover}
    .copy{font-size:9.5px;border:1px solid #333;padding:1px 6px;display:inline-block;margin-top:3px} .page-break{page-break-after:always}
    .words{font-style:italic;margin-top:4px;font-size:10.5px}
  `,

  frame(title, body, extraCss = '') {
    return `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${esc(title)}</title><style>${Print.css}${extraCss}</style></head><body>${body}</body></html>`;
  },

  companyBlock() {
    const c = App.session.company || {};
    return `<div class="co"><b>${esc(c.name)}</b>${(c.address || '').split('\n').map(l => `<div>${esc(l)}</div>`).join('')}
      ${c.phone ? `<div>Tel : ${esc(c.phone)}</div>` : ''}${c.fax ? `<div>Fax : ${esc(c.fax)}</div>` : ''}${c.email ? `<div>Email : ${esc(c.email)}</div>` : ''}${c.trn ? `<div><b>TRN : ${esc(c.trn)}</b></div>` : ''}</div>`;
  },

  docTitle(v) {
    const t = { POS: 'TAX INVOICE', SAL: 'TAX INVOICE', RSL: 'TAX INVOICE - REPAIR / SERVICES', BRC: 'TAX INVOICE - REVERSE CHARGE', EXS: 'EXPORT INVOICE', OSS: 'INVOICE (OUT OF SCOPE)',
      SRT: 'TAX CREDIT NOTE', BRR: 'TAX CREDIT NOTE (RCM)', EXR: 'EXPORT CREDIT NOTE', OSR: 'CREDIT NOTE (OUT OF SCOPE)', PRF: 'PROFORMA INVOICE', CNS: 'CONSIGNMENT NOTE', CNR: 'CONSIGNMENT RETURN NOTE',
      PUR: 'PURCHASE VOUCHER', SHP: 'SECOND HAND PURCHASE VOUCHER', PRT: 'PURCHASE RETURN / DEBIT NOTE', IMP: 'IMPORT PURCHASE VOUCHER', IMR: 'IMPORT RETURN', OSP: 'PURCHASE (OUT OF SCOPE)', OPR: 'PURCHASE RETURN',
      CPU: 'CONSIGNMENT RECEIPT (IN)', CPR: 'CONSIGNMENT RETURN (OUT)', BTO: 'BRANCH TRANSFER NOTE', BTI: 'BRANCH TRANSFER RECEIPT', BTR: 'BRANCH TRANSFER RETURN',
      REC: 'RECEIPT VOUCHER', PAY: 'PAYMENT VOUCHER', PCV: 'EXPENSE / PETTY CASH VOUCHER', JV: 'JOURNAL VOUCHER', AOB: 'OPENING BALANCE VOUCHER', CRN: 'TAX CREDIT NOTE', DBN: 'TAX DEBIT NOTE',
      MRC: 'METAL RECEIPT VOUCHER', MPY: 'METAL ISSUE VOUCHER', FXP: 'METAL FIXING CONFIRMATION (PURCHASE)', FXS: 'METAL FIXING CONFIRMATION (SALE)', SAJ: 'STOCK ADJUSTMENT', OPM: 'OPENING METAL', OPS: 'OPENING STOCK',
      MFI: 'MANUFACTURING ISSUE', MFC: 'MANUFACTURING COMPLETION', DSM: 'DISMANTLING VOUCHER', PDS: 'PDC SETTLEMENT', FYC: 'YEAR END CLOSING' };
    return t[v.voucher_type] || v.type_name.toUpperCase();
  },

  async voucher(v, o = {}, mode = 'file') {
    const copies = o.copies && o.copies.length ? o.copies : [''];
    const qr = (['sales', 'sales_return', 'credit_note', 'debit_note'].includes(v.category) && App.session.company.trn)
      ? await api('output.qr', `Seller:${App.session.company.name}|TRN:${App.session.company.trn}|Inv:${v.voucher_no}|Date:${v.voucher_date}|Total:${v.net_total}|VAT:${v.vat_total}`).catch(() => null) : null;
    const pages = copies.map((copy, i) => Print.voucherPage(v, o, mode, copy, qr) + (i < copies.length - 1 ? '<div class="page-break"></div>' : '')).join('');
    return Print.frame(v.voucher_no, pages, o.paper === 'A5' ? '@page{size:A5}body{font-size:9.5px;padding:10px}' : '');
  },

  voucherPage(v, o, mode, copy, qr) {
    const acctMode = ['receipt', 'payment', 'journal', 'opening', 'credit_note', 'debit_note', 'pdc', 'closing'].includes(v.category);
    const cur = v.currency || 'AED';
    const head = `<div class="hdr">${Print.companyBlock()}<div class="ttl">${esc(Print.docTitle(v))}<small>No: <b>${esc(v.voucher_no)}</b></small><small>Date: ${fmt.date(v.voucher_date)}</small>
      ${v.status !== 'posted' ? `<small style="color:#c00">${esc(v.status.toUpperCase())}</small>` : ''}${copy ? `<div class="copy">${esc(copy)}</div>` : ''}${qr ? `<div><img src="${qr}" style="width:78px;height:78px;margin-top:4px"></div>` : ''}</div></div>`;
    const party = v.party_name ? `<div class="box to"><div class="lbl">To</div><div><b class="n">${esc(v.party_name)}</b><br>${esc(v.party_address || '').replace(/\n/g, '<br>')}
      ${v.party_country ? esc(v.party_country) + '<br>' : ''}${v.party_phone ? 'Tel: ' + esc(v.party_phone) + '<br>' : ''}${v.party_trn ? '<b>TRN: ' + esc(v.party_trn) + '</b>' : ''}</div></div>` : (v.to_branch_name ? `<div class="box"><b>Transfer to:</b> ${esc(v.to_branch_name)}</div>` : '');
    const info = `<div class="box" style="max-width:300px">Branch: ${esc(v.branch_code)}<br>Currency: ${esc(cur)}${cur !== 'AED' ? ' @ ' + v.exchange_rate : ''}
      ${v.reference ? '<br>Ref: ' + esc(v.reference) : ''}${v.supplier_invoice_no ? '<br>Supplier Inv: ' + esc(v.supplier_invoice_no) : ''}${v.linked_no ? '<br>Against: ' + esc(v.linked_no) : ''}
      ${v.salesperson_name ? '<br>Salesperson: ' + esc(v.salesperson_name) : ''}${v.due_date ? '<br>Due: ' + fmt.date(v.due_date) : ''}</div>`;
    let body = '';
    if (!acctMode) {
      const pic = o.pictures;
      const rows = v.lines.map((l, i) => {
        const item = l.product_code || l.metal_name || l.service_code || l.account_name || '';
        const desc = (l.description || l.product_description || '') + (o.tag && l.tag_description ? `<br><i>${esc(l.tag_description)}</i>` : '') + (l.certificate_no ? `<br>Cert: ${esc(l.certificate_no)}` : '') + (l.serial_no ? `<br>S/N: ${esc(l.serial_no)}` : '')
          + (l.line_kind === 'metal' ? `<br>${esc(l.metal_form || '')} · purity ${fmt.num(l.purity)}` : '');
        return `<tr><td class="n">${i + 1}</td>${pic ? `<td>${l.picture_path ? `<img class="pic" src="${Print.img(l.picture_path, mode)}">` : ''}</td>` : ''}<td>${esc(item)}</td><td>${desc}</td>
          <td class="n">${l.pcs ? fmt.num(l.pcs) : ''}</td><td class="n">${Number(l.gross_wt) ? fmt.wt(l.gross_wt) : ''}</td><td class="n">${Number(l.pure_wt) ? fmt.wt(l.pure_wt) : ''}</td><td class="n">${Number(l.carat) ? fmt.wt(l.carat) : ''}</td>
          <td class="n">${Number(l.rate) ? fmt.money(l.rate) : ''}</td><td class="n">${fmt.money(l.taxable)}</td><td class="n">${l.tax_code ? esc(l.tax_code) + ' ' + fmt.num(l.vat_rate) + '%' : ''}</td><td class="n">${fmt.money(l.vat_amount)}</td><td class="n">${fmt.money(l.total)}</td></tr>`;
      }).join('');
      body = `<table><thead><tr><th>#</th>${pic ? '<th>Picture</th>' : ''}<th>Code</th><th>Description</th><th class="n">Pcs</th><th class="n">Gross Wt</th><th class="n">Pure Wt</th><th class="n">Carat</th><th class="n">Rate</th>
        <th class="n">Amount (${esc(cur)})</th><th class="n">VAT</th><th class="n">VAT Amt</th><th class="n">Total</th></tr></thead><tbody>${rows}</tbody></table>`;
      const byCode = {};
      v.lines.forEach(l => { if (!l.tax_code) return; const k = l.tax_code; byCode[k] = byCode[k] || { t: 0, v: 0, r: 0 }; byCode[k].t += Number(l.taxable); byCode[k].v += Number(l.vat_amount); byCode[k].r += Number(l.rcm_amount); });
      const vatSummary = Object.keys(byCode).length ? `<table style="width:420px;margin-top:6px"><tr><th>VAT</th><th class="n">Taxable</th><th class="n">VAT</th><th class="n">RCM (recipient)</th></tr>
        ${Object.entries(byCode).map(([k, s]) => `<tr><td>${esc(k)}</td><td class="n">${fmt.money(s.t)}</td><td class="n">${fmt.money(s.v)}</td><td class="n">${s.r ? fmt.money(s.r) : ''}</td></tr>`).join('')}</table>` : '';
      const charges = v.lines.filter(l => l.line_kind === 'charge');
      body += `<div style="display:flex;gap:10px;align-items:flex-start"><div style="flex:1">${vatSummary}
        ${v.rcm_total > 0 ? `<div class="note">${esc(Print.rcmWording())}</div>` : ''}${v.footer_wording ? `<div class="note">${esc(v.footer_wording)}</div>` : ''}
        ${Print.extraBlock(v)}${v.narration ? `<div style="margin-top:6px"><b>Narration:</b> ${esc(v.narration)}</div>` : ''}</div>
        <table class="tot"><tr><td>Gross Total</td><td class="n">${fmt.money(v.gross_total)}</td></tr>${Number(v.discount_total) ? `<tr><td>Discount</td><td class="n">-${fmt.money(v.discount_total)}</td></tr>` : ''}
        <tr><td>Taxable Amount</td><td class="n">${fmt.money(v.taxable_total)}</td></tr><tr><td>VAT</td><td class="n">${fmt.money(v.vat_total)}</td></tr>
        ${charges.length ? `<tr><td>Import charges (capitalised)</td><td class="n">${fmt.money(v.charges_total)}</td></tr>` : ''}${Number(v.round_off) ? `<tr><td>Round off</td><td class="n">${fmt.money(v.round_off)}</td></tr>` : ''}
        <tr class="g"><td>Net Amount (${esc(cur)})</td><td class="n">${fmt.money(v.net_total)}</td></tr>${cur !== 'AED' ? `<tr><td>Net in AED</td><td class="n">${fmt.money(v.base_net_total)}</td></tr>` : ''}
        ${v.payments.length ? v.payments.map(p => `<tr><td>Paid - ${esc(p.method_name)}${p.cheque_no ? ' #' + esc(p.cheque_no) : ''}</td><td class="n">${fmt.money(p.amount)}</td></tr>`).join('') + `<tr class="b"><td>Balance Due</td><td class="n">${fmt.money(r2(v.base_net_total - v.paid_total))}</td></tr>` : ''}
        </table></div><div class="words">${esc(Print.words(v.net_total, cur))}</div>`;
    } else {
      const isJ = ['journal', 'opening', 'closing', 'pdc'].includes(v.category);
      const rows = (isJ ? v.gl : v.lines).map((l, i) => isJ
        ? `<tr><td>${i + 1}</td><td>${esc(l.account_code)} - ${esc(l.account_name)}</td><td>${esc(l.narration || '')}</td><td class="n">${Number(l.debit) ? fmt.money(l.debit) : ''}</td><td class="n">${Number(l.credit) ? fmt.money(l.credit) : ''}</td></tr>`
        : `<tr><td>${i + 1}</td><td>${esc(l.account_code)} - ${esc(l.account_name)}</td><td>${esc(l.description || '')}</td><td class="n">${fmt.money(l.taxable)}</td><td class="n">${fmt.money(l.vat_amount)}</td></tr>`).join('');
      body = isJ ? `<table><tr><th>#</th><th>Account</th><th>Narration</th><th class="n">Debit</th><th class="n">Credit</th></tr>${rows}
          <tr class="b"><td></td><td colspan="2">Total</td><td class="n">${fmt.money(v.gl.reduce((a, g) => a + Number(g.debit), 0))}</td><td class="n">${fmt.money(v.gl.reduce((a, g) => a + Number(g.credit), 0))}</td></tr></table>`
        : (v.lines.length ? `<table><tr><th>#</th><th>Account</th><th>Description</th><th class="n">Amount</th><th class="n">VAT</th></tr>${rows}</table>` : `<div class="box">${v.category === 'receipt' ? 'Received from' : 'Paid to'} <b>${esc(v.party_name || '')}</b> the sum of <b>${esc(cur)} ${fmt.money(v.net_total)}</b></div>`);
      if (v.payments.length) body += `<table style="margin-top:8px"><tr><th>Mode</th><th>Cheque / Ref</th><th>Cheque Date</th><th>Bank</th><th class="n">Amount</th></tr>${v.payments.map(p => `<tr><td>${esc(p.method_name)}</td><td>${esc(p.cheque_no || p.reference || '')}</td><td>${fmt.date(p.cheque_date)}</td><td>${esc(p.bank_name || '')}</td><td class="n">${esc(p.currency)} ${fmt.money(p.amount)}</td></tr>`).join('')}</table>`;
      if (v.allocations.length) body += `<div style="margin-top:6px"><b>Against:</b> ${v.allocations.map(a => esc(a.voucher_no) + ' (' + fmt.money(a.amount) + ')').join(', ')}</div>`;
      body += `<div class="words">${esc(Print.words(v.net_total, cur))}</div>${v.narration ? `<div style="margin-top:6px"><b>Narration:</b> ${esc(v.narration)}</div>` : ''}`;
    }
    const sig = `<div class="sig"><div>Prepared by (${esc(v.created_by_name || '')})</div><div>Approved by</div><div>${['sales', 'consignment_out', 'proforma'].includes(v.category) ? 'Customer Signature' : 'Received by'}</div></div>`;
    const footer = ['sales', 'proforma'].includes(v.category) ? `<div style="margin-top:8px;font-size:10px">${esc(App.settings && App.settings.invoice_footer || '')}</div>` : '';
    return head + `<div class="boxes">${party}${info}</div>` + body + footer + sig + `<div class="pg"><span>Printed By : ${esc(App.session.user.username.toUpperCase())}</span><span>Printed On : ${new Date().toLocaleString('en-GB')}</span></div>`;
  },

  extraBlock(v) {
    const x = v.extra || {};
    const parts = [];
    if (x.shipping) parts.push('Shipping: ' + x.shipping);
    if (x.export_evidence) parts.push('Export evidence: ' + x.export_evidence);
    if (x.customs_doc) parts.push('Customs doc: ' + x.customs_doc);
    if (x.customs_declaration) parts.push('Customs declaration: ' + x.customs_declaration);
    if (x.purpose) parts.push('Purpose: ' + x.purpose);
    if (x.tourist && x.tourist.passport) parts.push(`Tourist VAT refund - Passport ${x.tourist.passport} (${x.tourist.nationality || ''}) Tag ${x.tourist.tag || ''}`);
    return parts.length ? `<div style="margin-top:6px">${parts.map(esc).join('<br>')}</div>` : '';
  },
  rcmWording() { return (App.settings && App.settings.rcm_wording) || 'Reverse Charge Mechanism applies. Customer to account for VAT.'; },

  words(n, cur) {
    const a = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    const b = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    const w = x => x < 20 ? a[x] : x < 100 ? b[Math.floor(x / 10)] + (x % 10 ? ' ' + a[x % 10] : '') : x < 1000 ? a[Math.floor(x / 100)] + ' Hundred' + (x % 100 ? ' and ' + w(x % 100) : '')
      : x < 1e6 ? w(Math.floor(x / 1000)) + ' Thousand' + (x % 1000 ? ' ' + w(x % 1000) : '') : x < 1e9 ? w(Math.floor(x / 1e6)) + ' Million' + (x % 1e6 ? ' ' + w(x % 1e6) : '') : String(x);
    const v = Math.abs(Number(n) || 0), i = Math.floor(v), f = Math.round((v - i) * 100);
    return `${cur} ${i ? w(i) : 'Zero'}${f ? ' and ' + w(f) + ' Fils' : ''} Only`;
  },

  soa(rep) {
    const a = rep.account || {}; const p = rep.params; const metal = rep.metalName;
    const rows = rep.rows.map(r => `<tr class="${r._bold ? 'b' : ''}"><td>${fmt.date(r.date)}</td><td>${esc(r.doc_ref || '')}</td><td>${esc(r.branch || '')}</td><td>${esc(r.particulars || '')}</td>
      <td class="n">${r.debit ? fmt.money(r.debit) : ''}</td><td class="n">${r.credit ? fmt.money(r.credit) : ''}</td><td class="n">${esc(r.balance_txt || '')}</td>
      ${metal ? `<td class="n">${r.mdebit ? fmt.wt(r.mdebit) : ''}</td><td class="n">${r.mcredit ? fmt.wt(r.mcredit) : ''}</td><td class="n">${esc(r.mbalance_txt || '')}</td>` : ''}</tr>`).join('');
    const body = `<div class="hdr">${Print.companyBlock()}<div class="ttl">STATEMENT OF ACCOUNT</div></div>
      <div class="boxes"><div class="box to"><div class="lbl">To</div><div><b class="n">${esc(a.code)}- ${esc(a.name)}</b><br>${esc(a.address || '').replace(/\n/g, '<br>')}${a.country ? esc(a.country) + '<br>' : ''}
        Tel - ${esc(a.phone || '')}<br>Email - ${esc(a.email || '')}${a.trn ? '<br>TRN - ' + esc(a.trn) : ''}</div></div>
        <div class="box" style="max-width:300px">Period : <b>${fmt.date(p.from)} To ${fmt.date(p.to)}</b><br>Order By : ${p.order_by === 'doc' ? 'Doc No' : 'Trans Date'}<br>Branch : ${esc(rep.branchLabel || 'All')}<br>Currency : AED</div></div>
      <table><thead><tr><th rowspan="2">Doc-Ref Date</th><th rowspan="2">Doc Ref</th><th rowspan="2">Branch</th><th rowspan="2">Particulars</th><th colspan="3">Amount In AED</th>${metal ? `<th colspan="3">${esc(metal.toUpperCase())} In GMS</th>` : ''}</tr>
      <tr><th class="n">Debit</th><th class="n">Credit</th><th class="n">Balance</th>${metal ? '<th class="n">Debit</th><th class="n">Credit</th><th class="n">Balance</th>' : ''}</tr></thead><tbody>${rows}</tbody></table>
      <div class="pg"><span>Printed By : ${esc(App.session.user.username.toUpperCase())}</span><span>Printed On : ${new Date().toLocaleString('en-GB')}</span></div>`;
    return Print.frame('Statement of Account', body, metal ? '@page{size:A4 landscape}' : '');
  },

  report(rep, mode = 'file') {
    const cols = rep.columns;
    const isNum = c => ['money', 'num', 'wt'].includes(c.type);
    const val = (c, r) => { const v = r[c.key]; if (c.type === 'image') return v ? `<img class="pic" src="${Print.img(v, mode)}">` : ''; if (c.type === 'money') return v === null || v === undefined || v === '' ? '' : fmt.money(v); if (c.type === 'wt') return v ? fmt.wt(v) : ''; if (c.type === 'num') return fmt.num(v); if (c.type === 'date') return fmt.date(v); return esc(v ?? ''); };
    const totals = cols.map((c, i) => (c.total || (rep.totals && isNum(c) && c.total !== false)) ? fmt.money(rep.rows.filter(r => !r._bold && !r._total).reduce((a, r) => a + (Number(r[c.key]) || 0), 0), c.type === 'wt' ? 3 : 2) : (i === 0 ? 'Total' : ''));
    const hasTot = cols.some(c => c.total || (rep.totals && isNum(c)));
    const params = rep.params ? Object.entries(rep.params).filter(([k, v]) => v && !['branch_ids'].includes(k) && typeof v !== 'object').map(([k, v]) => `${fmt.label(k)}: ${/date|from|to/.test(k) ? fmt.date(v) : v}`).join(' · ') : '';
    const body = `<div class="hdr">${Print.companyBlock()}<div class="ttl">${esc(rep.title)}<small>${esc(rep.subtitle || '')}</small><small>${esc(params)}</small></div></div>
      <table><thead><tr>${cols.map(c => `<th class="${isNum(c) ? 'n' : ''}">${esc(c.label)}</th>`).join('')}</tr></thead><tbody>
      ${rep.rows.map(r => `<tr class="${r._bold || r._total ? 'b' : ''}">${cols.map(c => `<td class="${isNum(c) || c.align === 'right' ? 'n' : ''}">${val(c, r)}</td>`).join('')}</tr>`).join('')}
      ${hasTot ? `<tr class="b">${totals.map(t => `<td class="n">${t}</td>`).join('')}</tr>` : ''}</tbody></table>
      <div class="pg"><span>Printed By : ${esc(App.session.user.username.toUpperCase())}</span><span>Printed On : ${new Date().toLocaleString('en-GB')}</span></div>`;
    return Print.frame(rep.title, body, cols.length > 9 ? '@page{size:A4 landscape}' : '');
  },

  labels(items, o = {}) {
    const cells = items.map(p => {
      const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      try { JsBarcode(svg, p.barcode || p.code, { format: 'CODE128', width: 1.3, height: 32, fontSize: 10, margin: 0, displayValue: true }); } catch (e) { /* invalid */ }
      return `<div class="lbl"><div class="c">${esc(App.session.company.name.split(' ')[0])}</div>${svg.outerHTML}
        <div class="d">${esc(p.code)} ${Number(p.gross_wt) ? '· ' + fmt.wt(p.gross_wt) + 'g' : ''}${Number(p.carat_wt) ? ' · ' + fmt.wt(p.carat_wt) + 'ct' : ''}</div>
        <div class="d">${esc((p.tag_description || p.description || '').slice(0, 40))}</div>${o.price && Number(p.tag_price) ? `<div class="p">AED ${fmt.money(p.tag_price, 0)}</div>` : ''}</div>`;
    }).join('');
    return Print.frame('Tags', `<div class="sheet">${cells}</div>`, `body{padding:6mm}.sheet{display:grid;grid-template-columns:repeat(${o.cols || 4},1fr);gap:3mm}.lbl{border:1px dashed #999;padding:2mm;text-align:center;page-break-inside:avoid}
      .lbl svg{max-width:100%;height:auto}.c{font-size:8px;font-weight:bold;letter-spacing:1px}.d{font-size:8.5px}.p{font-weight:bold;font-size:11px}`);
  },

  jobCard(j, mode = 'file') {
    const items = j.items.map((i, n) => `<tr><td>${n + 1}</td><td>${esc(i.item_kind)}</td><td>${esc(i.product_code || i.metal_name || i.charge_type || '')}</td><td>${esc(i.description || i.product_description || i.worker_name || '')}</td>
      <td class="n">${fmt.num(i.purity)}</td><td class="n">${Number(i.gross_wt) ? fmt.wt(i.gross_wt) : ''}</td><td class="n">${Number(i.pure_wt) ? fmt.wt(i.pure_wt) : ''}</td><td class="n">${Number(i.carat) ? fmt.wt(i.carat) : ''}</td><td class="n">${fmt.money(i.cost)}</td></tr>`).join('');
    const body = `<div class="hdr">${Print.companyBlock()}<div class="ttl">MANUFACTURING JOB CARD<small>No: <b>${esc(j.job_no)}</b></small><small>Date: ${fmt.date(j.job_date)}</small><small>${esc(j.status.toUpperCase())}</small></div></div>
      <div class="boxes"><div class="box">Product Code: <b>${esc(j.product_code || '')}</b><br>${esc(j.description || '')}<br>Job type: ${esc(j.job_type || '')}<br>Finished gross wt: ${fmt.wt(j.finished_gross_wt)} g</div>
      <div class="box">Tag: ${esc(j.tag_description || '')}<br>Tag price: ${fmt.money(j.tag_price)}<br>Selling price: ${fmt.money(j.selling_price)}<br>Entered by: ${esc(j.entered_by_name || '')}</div>
      ${j.picture_path ? `<div class="box" style="max-width:140px"><img src="${Print.img(j.picture_path, mode)}" style="width:120px;height:120px;object-fit:cover"></div>` : ''}</div>
      <table><tr><th>#</th><th>Kind</th><th>Item</th><th>Description / Worker</th><th class="n">Purity</th><th class="n">Gross</th><th class="n">Pure</th><th class="n">Carat</th><th class="n">Cost</th></tr>${items}</table>
      <table class="tot"><tr><td>Metal</td><td class="n">${fmt.money(j.metal_cost)}</td></tr><tr><td>Diamonds</td><td class="n">${fmt.money(j.diamond_cost)}</td></tr><tr><td>Color stones</td><td class="n">${fmt.money(j.stone_cost)}</td></tr>
      <tr><td>Other codes</td><td class="n">${fmt.money(j.other_cost)}</td></tr><tr><td>Labour & charges</td><td class="n">${fmt.money(j.labour_cost)}</td></tr><tr class="g"><td>Total manufacturing cost</td><td class="n">${fmt.money(j.total_cost)}</td></tr></table>
      <div class="sig"><div>Goldsmith</div><div>Setter</div><div>Approved by</div></div>`;
    return Print.frame(j.job_no, body);
  },

  async preview(html) {
    const frame = h('iframe', { style: { width: '900px', height: '75vh', border: '1px solid #ccd', background: '#fff' } });
    frame.srcdoc = html.replace(/file:\/\/\/([^"']+)/g, (m, p) => 'qpic://' + encodeURIComponent(decodeURI(p).replace(/\//g, '\\')));
    UI.modal({ title: 'Print preview', body: frame, buttons: [{ label: 'Close' }, { label: 'Save PDF', onClick: () => { Print.pdf(html); return false; } }, { label: 'Print', cls: 'primary', onClick: () => { Print.print(html); return false; } }] });
  },
  async print(html, opts) { const r = await apiT('output.print', html, opts); if (r && !r.ok && r.reason && r.reason !== 'cancelled') UI.toast('Print failed: ' + r.reason, 'error'); },
  async pdf(html, name, opts) { const f = await apiT('output.save', 'pdf', { html, title: name || 'document', options: opts || {} }, name); if (f) UI.toast('Saved ' + f, 'ok'); }
};
