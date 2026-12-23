/*
 * GIC-PHP — quote associative: conto dei soci spuntati e totale.
 * Senza JavaScript il modulo funziona lo stesso.
 * 0.28.0 2026-12-23  D.Candela  Prima stesura.
 */
(function () {
  'use strict';
  var modulo = document.querySelector('[data-gic="quote"]');
  var conto = modulo && modulo.querySelector('[data-gic="scelti"]');
  if (!conto) { return; }
  var righe = Array.prototype.slice.call(modulo.querySelectorAll('tr[data-stato="da_pagare"]'));

  function importo(r) {
    var v = r.querySelector('input[name^="importo"]').value.replace(/[€\s]/g, '');
    if (v.indexOf(',') !== -1) { v = v.replace(/\./g, '').replace(',', '.'); }
    return parseFloat(v) || 0;
  }
  function aggiorna() {
    var scelte = righe.filter(function (r) { return r.querySelector('input[type="checkbox"]').checked; });
    var totale = scelte.reduce(function (n, r) { return n + importo(r); }, 0);
    conto.textContent = scelte.length === 0 ? '' : scelte.length + (scelte.length === 1 ? ' socio, € ' : ' soci, € ')
      + totale.toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  modulo.addEventListener('input', aggiorna);
  aggiorna();
})();
