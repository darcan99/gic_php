/*
 * GIC-PHP — assets/js/articolo.js
 * Modulo dell'articolo: mostra solo i campi della tipologia scelta e
 * propone il codice automatico, con la stessa regola di
 * Magazzino::codiceAutomatico() in PHP (che resta quella che decide:
 * questo è solo un'anteprima). Senza JavaScript il modulo funziona.
 * Versione 0.4.0 · Dario Candela <darcan99@gmail.com> · GNU AGPL v3.0
 */
(function () {
  var modulo = document.querySelector('[data-gic="modulo-articolo"]');
  if (!modulo) { return; }
  var campo = function (n) { return modulo.elements[n]; };
  var gruppi = modulo.querySelectorAll('[data-gruppo]');
  var codice = document.getElementById('codice');

  function valore(n) {
    var c = campo(n);
    if (!c) { return ''; }
    if (c.length !== undefined && c.tagName !== 'SELECT') {   // gruppo di radio
      for (var i = 0; i < c.length; i++) { if (c[i].checked) { return c[i].value; } }
      return '';
    }
    return (c.value || '').trim();
  }

  function codiceAutomatico() {
    var tip = valore('codice_tipologia').toUpperCase();
    var anno = valore('anno_fabbricazione');
    if (!tip || !anno) { return ''; }
    var p = tip.slice(0, 3);
    var s = 'DPI';
    if (p === 'CRD' || p === 'CDN' || p === 'FTT') {
      var l = parseInt(valore('lunghezza_corda') || '0', 10);
      s = String(isNaN(l) ? 0 : Math.max(0, l));
      while (s.length < 3) { s = '0' + s; }
    } else if (p === 'NCR') {
      s = { anello: 'NLL', coudee: 'CDE', vrillee: 'VRL' }[valore('tipo_ancoraggio')] || '';
    } else if (p === 'MSC') {
      var lettera = { 'asimmetrico (D)': 'D', falsamaglia: 'F', 'HMS (Pera)': 'P', 'simmetrico (ovale)': 'O' }[valore('forma_moschettone')] || '';
      var sic = valore('sicura_moschettone');
      s = lettera + (sic === '1' ? 'SG' : sic === '0' ? 'NG' : '');
    }
    return tip + s + anno;
  }

  function aggiorna() {
    var p = valore('codice_tipologia').slice(0, 3).toUpperCase();
    gruppi.forEach(function (g) {
      g.hidden = g.getAttribute('data-gruppo').split(' ').indexOf(p) === -1;
    });
    if (codice && !codice.disabled) {
      codice.placeholder = codiceAutomatico() || 'Generato automaticamente';
    }
  }

  modulo.addEventListener('input', aggiorna);
  modulo.addEventListener('change', aggiorna);
  aggiorna();
})();
