/* Lead Performant — comportements communs */
(function () {
  var t = document.querySelector('.menu-toggle'), m = document.getElementById('menu');
  if (t && m) {
    t.addEventListener('click', function () {
      var open = m.classList.toggle('is-open');
      t.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && m.classList.contains('is-open')) { m.classList.remove('is-open'); t.setAttribute('aria-expanded', 'false'); t.focus(); }
    });
  }
  document.querySelectorAll('[data-year]').forEach(function (el) { el.textContent = new Date().getFullYear(); });
})();
