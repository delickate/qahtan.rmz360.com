// Entry point (kept separate so the page has no inline scripts - strict CSP)
(async () => {
  // voucher types are needed to build the menu before login completes
  const origShowShell = App.showShell;
  App.showShell = async function () {
    try { App.voucherTypes = await api('vouchers.types'); } catch (e) { App.voucherTypes = []; }
    return origShowShell.call(App);
  };
  App.boot();
})();
