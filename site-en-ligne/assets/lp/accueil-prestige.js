/* Lead Performant — page d'accueil « Prestige » (26/11/2026).
   En-tête qui s'efface à la descente, bannière à volets pilotée par l'emblème, ouverture des deux pôles, emblème final.
   Sans dépendance ni appel extérieur ; tout s'arrête si l'animation est réduite. Remplace banniere.js sur l'accueil. */
(function () {
  "use strict";
  var d = document, root = d.documentElement;
  root.classList.add("pa-ready");
  var mq = window.matchMedia ? matchMedia("(prefers-reduced-motion: reduce)") : null;
  var reduce = function () { return !!(mq && mq.matches); };
  var IO = "IntersectionObserver" in window;

  /* ------------------------------------------------ En-tête */
  var header = d.querySelector(".lp2-h"), hero = d.querySelector(".pa-hero"), bar = d.querySelector(".pa-progress");
  var burger = header && header.querySelector(".lp2-burger");
  function menuOpen() { return !!(burger && burger.getAttribute("aria-expanded") === "true"); }
  function setHH() {
    if (!header || header.classList.contains("pa-scrolled") || menuOpen()) return;
    root.style.setProperty("--pa-hh", header.offsetHeight + "px");
  }
  setHH(); addEventListener("resize", setHH); addEventListener("load", setHH);
  var sdt = !!(window.CSS && CSS.supports && CSS.supports("animation-timeline: scroll()"));
  var lastY = window.scrollY || 0, ticking = false;
  function onScroll() {
    ticking = false;
    var y = window.scrollY || 0;
    if (header) {
      header.classList.toggle("pa-scrolled", y > 8);
      var limit = hero ? hero.offsetHeight * 0.7 : 480;
      if (y > limit && y > lastY + 4 && !menuOpen()) header.classList.add("pa-hide");
      else if (y < lastY - 4 || y <= limit) header.classList.remove("pa-hide");
    }
    if (bar && !sdt) { var h = root.scrollHeight - innerHeight; bar.style.setProperty("--pa-p", h > 0 ? Math.min(1, y / h).toFixed(4) : 0); }
    lastY = y;
  }
  addEventListener("scroll", function () { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
  onScroll();

  /* ------------------------------------------------ Bannière */
  if (hero) (function () {
    var slides = hero.querySelectorAll(".pa-slide"), dots = hero.querySelectorAll(".pa-dot");
    var sweep = hero.querySelector(".pa-sweep"), cap = hero.querySelector(".pa-cap");
    var capN = hero.querySelector(".pa-cap-n"), capT = hero.querySelector(".pa-cap-t");
    var n = slides.length, i = 0, hover = false, focus = false, seen = true, tid = null, cid = null;
    if (n < 2) return;
    function state() {
      hero.classList.toggle("is-playing", !reduce());
      hero.classList.toggle("is-paused", hover || focus || !seen || d.hidden);
    }
    function caption(k) {
      if (!cap) return;
      var s = slides[k];
      if (reduce()) { capN.textContent = s.getAttribute("data-n") || ""; capT.textContent = s.getAttribute("data-t") || ""; return; }
      cap.classList.add("swap"); clearTimeout(cid);
      cid = setTimeout(function () { capN.textContent = s.getAttribute("data-n") || ""; capT.textContent = s.getAttribute("data-t") || ""; cap.classList.remove("swap"); }, 420);
    }
    function go(k, back) {
      k = (k + n) % n;
      if (k === i) return;
      if (back === undefined) back = k < i && !(i === n - 1 && k === 0);
      hero.classList.toggle("is-back", !!back);
      void hero.offsetWidth;                       /* le sens du volet est appliqué avant l'entrée de la photo */
      for (var j = 0; j < n; j++) if (j !== i) slides[j].classList.remove("is-prev");
      var old = slides[i];
      old.classList.remove("is-on"); old.classList.add("is-prev");
      slides[k].classList.add("is-on");
      for (var m = 0; m < dots.length; m++) { if (m === k) dots[m].setAttribute("aria-current", "true"); else dots[m].removeAttribute("aria-current"); }
      if (sweep && !reduce()) { sweep.classList.remove("run"); void sweep.offsetWidth; sweep.classList.add("run"); }
      clearTimeout(tid);
      tid = setTimeout(function () { if (!old.classList.contains("is-on")) old.classList.remove("is-prev"); }, reduce() ? 0 : 1600);
      i = k; caption(k);
    }
    for (var m = 0; m < dots.length; m++) (function (k) { dots[k].addEventListener("click", function () { go(k); }); })(m);
    var prev = hero.querySelector(".pa-prev"), next = hero.querySelector(".pa-next");
    if (prev) prev.addEventListener("click", function () { go(i - 1, true); });
    if (next) next.addEventListener("click", function () { go(i + 1, false); });
    /* le tracé de l'arc actif sert de minuterie : à la fin du tracé, la photo suivante entre */
    hero.addEventListener("animationend", function (e) { if (e.animationName === "pa-trace") go(i + 1, false); });
    hero.addEventListener("mouseenter", function () { hover = true; state(); });
    hero.addEventListener("mouseleave", function () { hover = false; state(); });
    hero.addEventListener("focusin", function () { focus = true; state(); });
    hero.addEventListener("focusout", function () { focus = false; state(); });
    hero.addEventListener("keydown", function (e) {
      if (!e.target.closest || !e.target.closest(".pa-ctl")) return;
      if (e.key === "ArrowLeft") { e.preventDefault(); go(i - 1, true); }
      else if (e.key === "ArrowRight") { e.preventDefault(); go(i + 1, false); }
    });
    var x0 = null, y0 = 0;
    hero.addEventListener("touchstart", function (e) { var t = e.touches[0]; x0 = t.clientX; y0 = t.clientY; }, { passive: true });
    hero.addEventListener("touchend", function (e) {
      if (x0 === null) return; var t = e.changedTouches[0], dx = t.clientX - x0, dy = t.clientY - y0; x0 = null;
      if (Math.abs(dx) > 56 && Math.abs(dx) > Math.abs(dy) * 1.4) go(dx < 0 ? i + 1 : i - 1, dx > 0);
    }, { passive: true });
    d.addEventListener("visibilitychange", state);
    if (mq && mq.addEventListener) mq.addEventListener("change", state);
    if (IO) new IntersectionObserver(function (es) { seen = es[0].isIntersecting; state(); }, { threshold: 0.15 }).observe(hero);
    state();
  })();

  /* ------------------------------------------------ Ouverture des pôles et emblème final */
  /* on observe la carte et non l'image : une image fermée par son volet n'est pas « visible » pour le navigateur */
  var targets = Array.prototype.slice.call(d.querySelectorAll(".pa-pole, .pa-emblem"));
  function show(el) {
    if (el.classList.contains("pa-pole")) { var dr = el.querySelector(".pa-door"); if (dr) dr.classList.add("is-open"); }
    else el.classList.add("is-in");
  }
  if (!IO) targets.forEach(show);
  else {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) { show(e.target); io.unobserve(e.target); } });
    }, { threshold: 0.22, rootMargin: "0px 0px -6% 0px" });
    targets.forEach(function (el) { io.observe(el); });
  }
})();
