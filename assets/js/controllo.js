/*
 * GIC-PHP — Controllo del server: chiede i file che devono restare chiusi e
 * dice se qualcuno risponde. Licenza GNU AGPL v3.0 — vedi LICENSE.
 */
document.querySelectorAll('[data-protetto]').forEach(async (el) => {
  const segna = (testo, classe) => {
    el.textContent = testo;
    el.className = 'badge ' + classe;
  };
  try {
    const r = await fetch(el.dataset.protetto, { cache: 'no-store', credentials: 'omit', redirect: 'manual' });
    if (r.ok) {
      segna('APERTO A TUTTI', 'text-bg-danger');
      document.getElementById('aperti').hidden = false;
    } else if (r.status === 403 || r.status === 404) {
      segna('protetto', 'text-bg-success');
    } else {
      segna('non verificato (' + (r.status || 'rinvio') + ')', 'text-bg-warning');
    }
  } catch {
    segna('non verificato', 'text-bg-warning');
  }
});
