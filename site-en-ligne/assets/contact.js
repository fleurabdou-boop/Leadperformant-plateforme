/* Formulaire de contact : préremplissage depuis l'adresse, validation, envoi. */
(function () {
  var f = document.getElementById('contact-form'); if (!f) return;
  var st = document.getElementById('form-status');
  var q = new URLSearchParams(location.search);
  ['profil', 'besoin', 'formation'].forEach(function (k) {
    var v = q.get(k); if (v && f.elements[k]) { f.elements[k].value = v; }
  });
  if (q.get('formation') && f.elements.message && !f.elements.message.value) {
    var noms = { 'eloquence-elite': 'Éloquence Élite', 'eloquence-levier-professionnel': "L'Éloquence comme levier professionnel", 'parole-d-impact': "Parole d'Impact", 'leadership-relationnel': 'Leadership relationnel et mobilisation', 'leadership-strategique': 'Leadership stratégique et situations complexes' };
    f.elements.message.value = 'Demande concernant le programme « ' + (noms[q.get('formation')] || q.get('formation')) + ' ».\nNombre de participants :\nFormat souhaité :\nDates envisagées :\n';
  }
  function show(msg, ok) { st.hidden = false; st.textContent = msg; st.className = 'form-status ' + (ok ? 'is-ok' : 'is-error'); }
  f.addEventListener('submit', function (e) {
    e.preventDefault();
    var bad = [];
    Array.prototype.forEach.call(f.querySelectorAll('[required]'), function (el) {
      var ok = el.type === 'checkbox' ? el.checked : el.value.trim() !== '' && (el.type !== 'email' || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(el.value.trim()));
      el.classList.toggle('field-error', !ok); el.setAttribute('aria-invalid', ok ? 'false' : 'true');
      if (!ok) bad.push(el);
    });
    if (bad.length) { show('Complétez les champs signalés : profil, besoin, nom, courriel valide, message et consentement.', false); bad[0].focus(); return; }
    var btn = f.querySelector('button[type=submit]'); btn.disabled = true; btn.textContent = 'Envoi en cours…';
    fetch(f.action, { method: 'POST', body: new FormData(f), headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (res.ok && res.j.ok) { f.reset(); show('Votre demande est envoyée. Nous vous répondons sous deux jours ouvrés.', true); st.focus && st.setAttribute('tabindex', '-1'); st.focus(); }
        else { show(res.j.error || "L'envoi a échoué. Écrivez-nous à leadperformant@gmail.com.", false); }
      })
      .catch(function () { show("L'envoi a échoué. Écrivez-nous directement à leadperformant@gmail.com ou appelez le 06 62 57 92 74.", false); })
      .then(function () { btn.disabled = false; btn.textContent = 'Envoyer ma demande'; });
  });
})();
