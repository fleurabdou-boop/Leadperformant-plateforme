/* Lead Performant — bannière d'accueil : 5 photos qui défilent (pause au survol et au clavier ; désactivé si l'animation est réduite). */
(function () {
  "use strict";
  var ban = document.querySelector(".lpban");
  if (!ban) return;
  var slides = ban.querySelectorAll(".lpban-slide"), dots = ban.querySelectorAll(".lpban-dot");
  var i = 0, t = null, reduce = window.matchMedia && matchMedia("(prefers-reduced-motion: reduce)").matches;
  function go(n) {
    i = (n + slides.length) % slides.length;
    for (var k = 0; k < slides.length; k++) slides[k].classList.toggle("is-on", k === i);
    for (var d = 0; d < dots.length; d++) { if (d === i) dots[d].setAttribute("aria-current", "true"); else dots[d].removeAttribute("aria-current"); }
  }
  function stop() { clearInterval(t); t = null; }
  function play() { if (reduce || t || document.hidden) return; t = setInterval(function () { go(i + 1); }, 6000); }
  for (var d = 0; d < dots.length; d++) (function (k) { dots[k].addEventListener("click", function () { go(k); }); })(d);
  ban.querySelector(".lpban-prev").addEventListener("click", function () { go(i - 1); });
  ban.querySelector(".lpban-next").addEventListener("click", function () { go(i + 1); });
  ban.addEventListener("mouseenter", stop); ban.addEventListener("mouseleave", play);
  ban.addEventListener("focusin", stop); ban.addEventListener("focusout", play);
  document.addEventListener("visibilitychange", function () { if (document.hidden) stop(); else play(); });
  play();
})();
