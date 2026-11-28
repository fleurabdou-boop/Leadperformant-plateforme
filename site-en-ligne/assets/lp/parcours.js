/* Lead Performant — menus déroulants du menu court (28/11/2026).
   Survol à la souris ; clic sur la flèche pour l'écran tactile et le clavier ; Échap et clic extérieur referment. */
(function () {
  "use strict";
  var dds = Array.prototype.slice.call(document.querySelectorAll(".pc-dd"));
  if (!dds.length) return;
  function close(dd, keepFocus) {
    dd.classList.remove("open");
    var t = dd.querySelector(".pc-dd-t"); if (t) { t.setAttribute("aria-expanded", "false"); if (keepFocus) t.focus(); }
  }
  dds.forEach(function (dd) {
    var t = dd.querySelector(".pc-dd-t");
    if (!t) return;
    t.addEventListener("click", function (e) {
      e.preventDefault();
      var willOpen = !dd.classList.contains("open");
      dds.forEach(function (o) { if (o !== dd) close(o); });
      dd.classList.toggle("open", willOpen);
      dd.classList.toggle("closed", !willOpen);
      t.setAttribute("aria-expanded", willOpen ? "true" : "false");
      if (willOpen) { var f = dd.querySelector(".pc-dd-m a"); if (f && e.detail === 0) f.focus(); }
    });
    dd.addEventListener("mouseleave", function () { dd.classList.remove("closed"); if (dd.classList.contains("open")) close(dd); });
    dd.addEventListener("keydown", function (e) { if (e.key === "Escape") { dd.classList.add("closed"); close(dd, true); } });
  });
  document.addEventListener("click", function (e) { dds.forEach(function (dd) { if (!dd.contains(e.target)) { close(dd); dd.classList.remove("closed"); } }); });
})();
