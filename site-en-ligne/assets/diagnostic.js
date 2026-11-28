/* Diagnostic d'aisance orale : calcul local, aucune donnée transmise. */
(function () {
  var form = document.getElementById('diag-form'); if (!form) return;
  var out = document.getElementById('diag-result'), err = document.getElementById('diag-error');
  var N = form.querySelectorAll('fieldset').length;
  var RES = [
    { max: 6, t: "Vos bases sont à construire",
      d: "La prise de parole vous coûte encore beaucoup d'énergie. C'est le point de départ le plus fréquent, et celui où les progrès sont les plus rapides : souffle, ancrage, structure simple et premières mises en situation dans un cadre bienveillant.",
      next: [["Ouvrir le Laboratoire de la parole", "../laboratoire.html"], ["Demander un coaching individuel", "../contact/?besoin=coaching&profil=particulier"]] },
    { max: 12, t: "Vous êtes à l'aise, sans être encore marquant",
      d: "Vous savez prendre la parole ; l'enjeu est désormais l'impact : une ouverture qui capte, une voix qui varie, des récits choisis, et une réponse sereine aux objections.",
      next: [["Découvrir Éloquence Élite", "../formations/eloquence-elite/"], ["S'entraîner au Laboratoire", "../laboratoire.html"]] },
    { max: 16, t: "Vous êtes un orateur confirmé",
      d: "Vous maîtrisez l'essentiel. Le travail porte maintenant sur les situations à fort enjeu : plateau, discours institutionnel, débat contradictoire, prise de parole de crise.",
      next: [["Préparer une intervention à enjeu", "../contact/?besoin=coaching"], ["Voir les formations", "../formations/"]] }
  ];
  function fixLinks(h) {
    // en aperçu, les dossiers sont servis avec « index.html » explicite
    if (!/index\.html$/.test(location.pathname)) return h;
    return h.replace(/\/(\?|$)/, '/index.html$1');
  }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var score = 0, missing = [];
    for (var i = 0; i < N; i++) {
      var c = form.querySelector('input[name="q' + i + '"]:checked');
      var fs = document.getElementById('q' + i);
      if (!c) { missing.push(i + 1); fs.classList.add('is-missing'); } else { score += parseInt(c.value, 10); fs.classList.remove('is-missing'); }
    }
    if (missing.length) {
      err.textContent = missing.length === 1 ? 'Répondez à la question ' + missing[0] + ' pour obtenir votre résultat.' : 'Répondez aux questions ' + missing.join(', ') + ' pour obtenir votre résultat.';
      err.hidden = false; document.getElementById('q' + (missing[0] - 1)).querySelector('input').focus(); return;
    }
    err.hidden = true;
    var r = RES.find(function (x) { return score <= x.max; }) || RES[2];
    out.innerHTML = '<p class="diag-score">Score : ' + score + ' sur ' + (N * 2) + '</p><h3>' + r.t + '</h3><p>' + r.d +
      '</p><p>' + r.next.map(function (n, k) { return '<a class="' + (k === 0 ? 'btn btn-primary' : 'text-link') + '" href="' + fixLinks(n[1]) + '">' + n[0] + '</a>'; }).join(' ') + '</p>' +
      '<p class="small">Ce résultat est indicatif : il oriente, il ne remplace pas un diagnostic en situation.</p>';
    out.hidden = false; out.focus();
  });
})();
