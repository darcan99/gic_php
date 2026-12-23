/*
 * GIC-PHP — consegna di più articoli: ricerca nell'elenco e conto degli
 * scelti. Senza JavaScript il modulo funziona lo stesso.
 * 0.26.0 2026-12-23  D.Candela  Prima stesura.
 */
(function () {
  'use strict';
  var modulo = document.querySelector('[data-gic="consegna-molti"]');
  if (!modulo) { return; }
  var cerca = modulo.querySelector('[data-gic="cerca-articoli"]');
  var conto = modulo.querySelector('[data-gic="scelti"]');
  var righe = Array.prototype.slice.call(modulo.querySelectorAll('tr[data-articolo]'));

  function casella(r) { return r.querySelector('input'); }
  function scelto(r) { return parseInt(casella(r).value, 10) > 0; }
  // Una casella non valida non si nasconde: il browser non potrebbe indicarla.
  function daMostrare(r) { return scelto(r) || !casella(r).validity.valid; }

  function aggiorna() {
    var parole = cerca ? cerca.value.toLowerCase().split(/\s+/).filter(Boolean) : [];
    righe.forEach(function (r) {
      var testo = r.textContent.toLowerCase();
      r.hidden = !daMostrare(r) && !parole.every(function (p) { return testo.indexOf(p) !== -1; });
    });
    var scelti = righe.filter(scelto);
    var pezzi = scelti.reduce(function (n, r) { return n + parseInt(casella(r).value, 10); }, 0);
    conto.textContent = scelti.length === 0 ? '' : scelti.length + (scelti.length === 1 ? ' articolo, ' : ' articoli, ') + pezzi + (pezzi === 1 ? ' pezzo' : ' pezzi');
  }

  if (cerca) {
    cerca.hidden = false;
    cerca.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
  }
  modulo.addEventListener('input', aggiorna);
  // Le caselle vuote non si spediscono: un magazzino grande supererebbe il limite di campi di PHP.
  modulo.addEventListener('submit', function () {
    righe.forEach(function (r) { casella(r).disabled = casella(r).value === ''; });
  });
  window.addEventListener('pageshow', function () {
    righe.forEach(function (r) { casella(r).disabled = false; });
    aggiorna();
  });
  aggiorna();
})();
