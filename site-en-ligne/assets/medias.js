/* Interventions et médias : filtres par type et vidéos YouTube chargées au clic. */
(function () {
  var btns = document.querySelectorAll('.media-filters button');
  var cards = document.querySelectorAll('.media-card');
  btns.forEach(function (b) {
    b.addEventListener('click', function () {
      var f = b.getAttribute('data-filter');
      btns.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      cards.forEach(function (c) { c.hidden = f !== 'tout' && c.getAttribute('data-type') !== f; });
    });
  });
  document.querySelectorAll('.media-thumb.is-video').forEach(function (t) {
    var btn = t.querySelector('.play');
    btn.addEventListener('click', function () {
      var id = t.getAttribute('data-yt');
      if (!/^[A-Za-z0-9_-]{11}$/.test(id)) return;
      var f = document.createElement('iframe');
      f.src = 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1&rel=0';
      f.title = btn.getAttribute('aria-label').replace('Lire la vidéo : ', '');
      f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
      f.allowFullscreen = true;
      t.innerHTML = ''; t.appendChild(f); t.classList.add('is-playing');
    });
  });
})();
