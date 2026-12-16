// Shared VAT engine - loaded by main process (require) and renderer (<script>).
// Rules are data (tax_rules table), matched by priority and effective date. Nothing is hardcoded.
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.TaxEngine = factory();
})(typeof self !== 'undefined' ? self : this, function () {

  function inList(list, value) {
    if (!list || list === 'any') return true;
    return String(list).split(',').map(s => s.trim()).filter(Boolean).indexOf(String(value)) !== -1;
  }

  function inDate(rule, date) {
    if (rule.effective_from && date < String(rule.effective_from).slice(0, 10)) return false;
    if (rule.effective_to && date > String(rule.effective_to).slice(0, 10)) return false;
    return true;
  }

  // ctx: { scope, date, line_kind, division, metal_form, purity, party_registered(bool), party_foreign(bool) }
  function resolve(rules, categories, ctx) {
    const sorted = rules.filter(r => r.is_active !== 0).slice().sort((a, b) => a.priority - b.priority);
    for (const r of sorted) {
      if (!inDate(r, ctx.date)) continue;
      if (!inList(r.txn_scope, ctx.scope)) continue;
      if (!inList(r.line_kind, ctx.line_kind)) continue;
      if (r.divisions && r.divisions !== 'any' && !inList(r.divisions, ctx.division)) continue;
      if (r.metal_forms && r.metal_forms !== 'any' && !inList(r.metal_forms, ctx.metal_form)) continue;
      if (r.purity_min != null && r.purity_min !== '' && !(Number(ctx.purity) >= Number(r.purity_min))) continue;
      if (r.purity_max != null && r.purity_max !== '' && !(Number(ctx.purity) <= Number(r.purity_max))) continue;
      if (r.party_registered === 'yes' && !ctx.party_registered) continue;
      if (r.party_registered === 'no' && ctx.party_registered) continue;
      if (r.party_foreign === 'yes' && !ctx.party_foreign) continue;
      if (r.party_foreign === 'no' && ctx.party_foreign) continue;
      const cat = findCategory(categories, r.tax_code, ctx.date);
      if (cat) return { category: cat, rule: r };
    }
    const std = findCategory(categories, 'STD', ctx.date);
    return { category: std || { code: 'STD', kind: 'standard', rate: 5, name: 'Standard' }, rule: null };
  }

  function findCategory(categories, code, date) {
    const list = categories.filter(c => c.code === code && c.is_active !== 0 && inDate(c, date || '9999-12-31'));
    return list[0] || categories.find(c => c.code === code) || null;
  }

  // Decimal-correct rounding, half away from zero (same results as PHP round() on the website)
  function rnd(n, d) {
    n = Number(n || 0);
    const s = n < 0 ? -1 : 1, a = Number(Math.abs(n).toPrecision(15)); // pre-round to 15 significant digits like PHP
    let v = Number(Math.round(Number(a + 'e' + d)) + 'e-' + d);
    if (!isFinite(v)) v = Math.round((a + Number.EPSILON) * Math.pow(10, d)) / Math.pow(10, d);
    return s * v;
  }
  function r2(n) { return rnd(n, 2); }
  function r3(n) { return rnd(n, 3); }

  // Purity input: accept 916 / 9160 / 999.9 / 9999 -> per-mille with 1 decimal
  function normPurity(p) {
    let v = Number(p) || 0;
    if (v > 1000) v = v / 10;
    return Math.round(v * 10) / 10;
  }

  // Compute a voucher line's amounts. line has: line_kind, pcs, gross_wt, net_wt, purity, carat, rate_basis, rate, making_rate, amount, discount
  // returns updated line incl. pure_wt, metal_amount, making_amount, amount, taxable, vat_amount, rcm_amount, total
  function computeLine(line, taxCat, opts) {
    opts = opts || {};
    const l = Object.assign({}, line);
    l.purity = l.purity ? normPurity(l.purity) : l.purity;
    const wtBase = Number(l.net_wt) || Number(l.gross_wt) || 0;
    if (l.line_kind === 'metal') l.pure_wt = r3(wtBase * (Number(l.purity) || 0) / 1000);
    const rate = Number(l.rate) || 0;
    let base = null;
    switch (l.rate_basis) {
      case 'pcs': base = (Number(l.pcs) || 0) * rate; break;
      case 'gram': base = wtBase * rate; break;
      case 'pure': base = (Number(l.pure_wt) || 0) * rate; break;
      case 'carat': base = (Number(l.carat) || 0) * rate; break;
      default: base = null;
    }
    if (base !== null) l.metal_amount = r2(base);
    else l.metal_amount = r2(Number(l.metal_amount != null ? l.metal_amount : l.amount) || 0);
    l.making_amount = Number(l.making_rate) ? r2(Number(l.making_rate) * wtBase) : r2(Number(l.making_amount) || 0);
    l.amount = r2(l.metal_amount + l.making_amount);
    l.discount = r2(Number(l.discount) || 0);
    l.taxable = r2(l.amount - l.discount);
    l.vat_amount = 0; l.rcm_amount = 0;
    if (taxCat) {
      l.tax_code = taxCat.code; l.tax_kind = taxCat.kind; l.vat_rate = Number(taxCat.rate) || 0;
      const stdRate = Number(opts.stdRate || 5);
      if (taxCat.kind === 'standard') l.vat_amount = r2(l.taxable * l.vat_rate / 100);
      else if (taxCat.kind === 'rcm' || taxCat.kind === 'import_rcm') {
        // Making charges attract standard VAT even where RCM applies (configurable)
        if (opts.rcmMakingStandard && l.making_amount > 0 && taxCat.kind === 'rcm') {
          // with discounts on making charges only (Q37) the whole discount comes off the making charge
          const makingTaxable = opts.discountOnMakingOnly ? r2(Math.max(0, l.making_amount - l.discount)) : r2(l.making_amount * (l.amount ? l.taxable / l.amount : 1));
          l.vat_amount = r2(makingTaxable * stdRate / 100);
          l.rcm_amount = r2((l.taxable - makingTaxable) * (l.vat_rate || stdRate) / 100);
        } else {
          l.rcm_amount = r2(l.taxable * (l.vat_rate || stdRate) / 100);
        }
      }
    }
    l.total = r2(l.taxable + l.vat_amount);
    return l;
  }

  return { resolve, computeLine, normPurity, findCategory, r2, r3, rnd };
});
