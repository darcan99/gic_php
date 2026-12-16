/*
 * GIC-PHP — assets/js/stampa.js
 * Il pulsante «Stampa» delle pagine da stampare. Sta in un file perché la
 * CSP vieta gli script scritti dentro la pagina.
 * Versione 0.4.0 · Dario Candela <darcan99@gmail.com> · GNU AGPL v3.0
 */
document.querySelectorAll('[data-gic="stampa"]').forEach(function (b) {
  b.addEventListener('click', function () { window.print(); });
});
