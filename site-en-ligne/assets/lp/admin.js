/* Lead Performant — espace de publication : articles, vidéos et interventions, planification */
(function () {
  "use strict";
  var LP = window.LP || {}, C = window.LPCMS, U = window.LPU;
  var root = document.getElementById("admin-app"); if (!root || !C) return;
  var esc = C.esc, ARROW = '<span class="arrow" aria-hidden="true">→</span>';
  var demo = LP.mode !== "prod";
  var CATS_ART = ["Art oratoire", "Leadership", "Éloquence professionnelle", "Communication d'influence", "Situations complexes", "Dialogue et désaccords"];
  var state = { csrf: "", data: null, tab: "articles", edit: null, type: null };

  /* ------------------------------------------------ Accès aux données : serveur (en ligne) ou navigateur (démonstration) */
  var api = demo ? {
    _get: function () { try { var v = localStorage.getItem("lp:cms"); return v ? JSON.parse(v) : JSON.parse(JSON.stringify(window.LP_SEED)); } catch (e) { return JSON.parse(JSON.stringify(window.LP_SEED)); } },
    _put: function (d) { try { localStorage.setItem("lp:cms", JSON.stringify(d)); } catch (e) { throw new Error("Le stockage du navigateur est plein : utilisez des images plus légères."); } },
    call: function (action, params) {
      var self = this;
      return new Promise(function (ok, ko) {
        setTimeout(function () {
          try {
            if (action === "status") return ok({ ok: true, configured: true, logged: sessionStorage.getItem("lp:demo") === "1", csrf: "demo" });
            if (action === "login") { if ((params.password || "") !== "demo") return ko(new Error("Mot de passe de démonstration : demo")); sessionStorage.setItem("lp:demo", "1"); return ok({ ok: true, csrf: "demo" }); }
            if (action === "logout") { sessionStorage.removeItem("lp:demo"); return ok({ ok: true }); }
            if (action === "forgot") return ok({ ok: true });
            if (action === "list") return ok({ ok: true, data: self._get() });
            var d = self._get(), key = params.type === "article" ? "articles" : "interventions";
            if (action === "save") {
              var it = JSON.parse(params.item), list = d[key], i = list.findIndex(function (x) { return x.id === it.id; });
              if (!it.titre) return ko(new Error("Le titre est obligatoire."));
              it.id = it.id || (key === "articles" ? "art-" : "int-") + Date.now().toString(36);
              if (key === "articles") {
                var base = slugify(it.slug || it.titre), s = base, n = 2;
                while (list.some(function (x) { return x.slug === s && x.id !== it.id; })) s = base + "-" + n++;
                it.slug = s; it.video = ytId(it.video);
                it.lecture = Math.max(1, Math.ceil(((it.corps || "") + " " + (it.chapo || "")).split(/\s+/).length / 200)) + " min";
              } else { it.youtube = ytId(it.youtube); if (it.youtube !== (i > -1 ? list[i].youtube : "")) it.vignette = it.youtube ? "https://i.ytimg.com/vi/" + it.youtube + "/hqdefault.jpg" : ""; }
              it.maj = new Date().toISOString();
              var merged = Object.assign({}, i > -1 ? list[i] : {}, it);
              if (i > -1) list[i] = merged; else list.push(merged);
              self._put(d); return ok({ ok: true, item: merged });
            }
            if (action === "delete") { d[key] = d[key].filter(function (x) { return x.id !== params.id; }); self._put(d); return ok({ ok: true }); }
            ko(new Error("Action indisponible en démonstration."));
          } catch (e) { ko(e); }
        }, 120);
      });
    },
    upload: function (file) {
      return new Promise(function (ok, ko) {
        if (file.size > 1.5 * 1024 * 1024) return ko(new Error("En démonstration, choisissez une image de moins de 1,5 Mo. En ligne, la limite est de 8 Mo."));
        var r = new FileReader(); r.onload = function () { ok({ url: r.result }); }; r.onerror = function () { ko(new Error("Lecture du fichier impossible.")); }; r.readAsDataURL(file);
      });
    }
  } : {
    call: function (action, params) {
      var fd = new FormData(); fd.append("action", action);
      Object.keys(params || {}).forEach(function (k) { fd.append(k, params[k]); });
      return fetch(LP.adminApi, { method: action === "status" ? "POST" : "POST", body: fd, credentials: "same-origin", headers: { "X-CSRF": state.csrf } })
        .then(function (r) { return r.json().then(function (j) { if (!j.ok) throw new Error(j.error || "Erreur"); return j; }); });
    },
    upload: function (file) {
      var fd = new FormData(); fd.append("action", "upload"); fd.append("image", file);
      return fetch(LP.adminApi, { method: "POST", body: fd, credentials: "same-origin", headers: { "X-CSRF": state.csrf } })
        .then(function (r) { return r.json().then(function (j) { if (!j.ok) throw new Error(j.error); return j; }); });
    }
  };

  function slugify(s) { return (s || "").normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "").slice(0, 80) || "article"; }
  function ytId(u) { u = (u || "").trim(); if (/^[\w-]{11}$/.test(u)) return u; var m = u.match(/(?:youtu\.be\/|[?&]v=|embed\/|shorts\/|live\/)([\w-]{11})/); return m ? m[1] : ""; }
  function frDate(s) {
    if (!s) return ""; var d = new Date(s.length <= 16 ? s + ":00" : s);
    if (isNaN(d)) return s;
    return d.toLocaleDateString("fr-FR", { day: "numeric", month: "long", year: "numeric" }) + " à " + d.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" }).replace(":", " h ");
  }
  function statusOf(x) {
    if (x.statut !== "publie") return ["draft", "Brouillon"];
    if ((x.publication || "") > C.now()) return ["planned", "Planifié · " + frDate(x.publication)];
    return ["live", "Publié"];
  }
  function msg(text, bad) { U.toast(text); if (bad) console.warn(text); }

  /* ------------------------------------------------ Écrans d'accès */
  function screen(inner) { root.innerHTML = '<div class="adm-auth fade-in">' + inner + "</div>"; }
  function boot() {
    var q = new URLSearchParams(location.search);
    if (!demo && q.get("reinitialiser")) return resetScreen(q.get("reinitialiser"));
    api.call("status").then(function (s) {
      state.csrf = s.csrf;
      if (!demo && !s.logged) { location.replace(s.connexion || "/gestion/?suite=admin"); return; }
      if (!s.configured) return setupScreen();
      if (!s.logged) return loginScreen();
      dashboard();
    }).catch(function () { screen('<h1>Espace de publication</h1><p class="form-status">Le serveur ne répond pas. Vérifiez que le site est bien en ligne sur Hostinger, puis rechargez la page.</p>'); });
  }
  function demoNote() { return demo ? '<p class="adm-demo">Démonstration : l\'espace fonctionne ici sans serveur et vos essais restent dans ce navigateur. Mot de passe : <b>demo</b>.</p>' : ""; }
  function loginScreen() {
    screen('<span class="eyebrow">Lead Performant</span><h1>Espace de publication</h1><p class="muted">Articles, vidéos et interventions : rédigez, publiez ou planifiez.</p>' + demoNote() +
      '<form id="adm-login" class="adm-form" novalidate><div class="field"><label for="adm-pw">Mot de passe</label><input id="adm-pw" type="password" autocomplete="current-password" required></div><p class="err" id="adm-err"></p><button class="btn" type="submit">Se connecter ' + ARROW + '</button><button type="button" class="link" id="adm-forgot">Mot de passe oublié</button></form>');
    $("#adm-pw").focus();
    $("#adm-login").addEventListener("submit", function (e) {
      e.preventDefault(); $("#adm-err").textContent = "";
      api.call("login", { password: $("#adm-pw").value }).then(function (r) { state.csrf = r.csrf; dashboard(); }).catch(function (er) { $("#adm-err").textContent = er.message; });
    });
    $("#adm-forgot").addEventListener("click", function () {
      api.call("forgot").then(function () { $("#adm-err").textContent = ""; msg("Un lien de réinitialisation a été envoyé à " + LP.email + "."); });
    });
  }
  function setupScreen() {
    screen('<span class="eyebrow">Première connexion</span><h1>Activer l\'espace de publication</h1><p class="muted">Un code d\'activation est envoyé à <b>' + esc(LP.email) + '</b>. Saisissez-le, puis choisissez votre mot de passe.</p>' +
      '<div class="actions" style="margin:22px 0"><button class="btn btn-ghost" id="adm-send">Recevoir le code par courriel</button></div>' +
      '<form id="adm-setup" class="adm-form" novalidate><div class="field"><label for="adm-code">Code d\'activation</label><input id="adm-code" type="text" autocomplete="one-time-code"></div><div class="field"><label for="adm-p1">Mot de passe (dix caractères au moins)</label><input id="adm-p1" type="password" autocomplete="new-password"></div><div class="field"><label for="adm-p2">Confirmation</label><input id="adm-p2" type="password" autocomplete="new-password"></div><p class="err" id="adm-err"></p><button class="btn" type="submit">Activer ' + ARROW + '</button></form>');
    $("#adm-send").addEventListener("click", function () { api.call("setup_request").then(function () { msg("Code envoyé à " + LP.email); }).catch(function (e) { $("#adm-err").textContent = e.message; }); });
    $("#adm-setup").addEventListener("submit", function (e) {
      e.preventDefault();
      if ($("#adm-p1").value !== $("#adm-p2").value) { $("#adm-err").textContent = "Les deux mots de passe ne correspondent pas."; return; }
      api.call("setup", { code: $("#adm-code").value, password: $("#adm-p1").value }).then(function (r) { state.csrf = r.csrf; dashboard(); }).catch(function (er) { $("#adm-err").textContent = er.message; });
    });
  }
  function resetScreen(token) {
    screen('<span class="eyebrow">Réinitialisation</span><h1>Choisir un nouveau mot de passe</h1><form id="adm-reset" class="adm-form" novalidate><div class="field"><label for="adm-p1">Nouveau mot de passe (dix caractères au moins)</label><input id="adm-p1" type="password" autocomplete="new-password"></div><div class="field"><label for="adm-p2">Confirmation</label><input id="adm-p2" type="password" autocomplete="new-password"></div><p class="err" id="adm-err"></p><button class="btn" type="submit">Enregistrer ' + ARROW + '</button></form>');
    $("#adm-reset").addEventListener("submit", function (e) {
      e.preventDefault();
      if ($("#adm-p1").value !== $("#adm-p2").value) { $("#adm-err").textContent = "Les deux mots de passe ne correspondent pas."; return; }
      api.call("reset", { token: token, password: $("#adm-p1").value }).then(function (r) { state.csrf = r.csrf; history.replaceState(null, "", location.pathname); dashboard(); }).catch(function (er) { $("#adm-err").textContent = er.message; });
    });
  }
  function $(s, c) { return (c || root).querySelector(s); }
  function $$(s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); }

  /* ------------------------------------------------ Tableau de bord */
  function dashboard() {
    api.call("list").then(function (r) { state.data = r.data; drawDash(); }).catch(function (e) { if (/expir/i.test(e.message)) { if (demo) loginScreen(); else location.replace("/gestion/?suite=admin"); } else msg(e.message, true); });
  }
  function counts(list) {
    var c = { live: 0, planned: 0, draft: 0 };
    list.forEach(function (x) { c[statusOf(x)[0]]++; });
    return c;
  }
  function drawDash() {
    var d = state.data, ca = counts(d.articles), ci = counts(d.interventions);
    var planned = d.articles.map(function (x) { return [x, "article"]; }).concat(d.interventions.map(function (x) { return [x, "intervention"]; }))
      .filter(function (p) { return statusOf(p[0])[0] === "planned"; }).sort(function (a, b) { return a[0].publication.localeCompare(b[0].publication); });
    root.innerHTML = '<div class="adm fade-in">' + (demo ? '<p class="adm-demo">Démonstration : vos essais restent dans ce navigateur. En ligne, ils sont enregistrés sur le serveur et publiés pour tous les visiteurs.</p>' : "") +
      '<div class="adm-top"><div><span class="eyebrow">Espace de publication</span><h1>Bonjour.</h1><p class="muted">Rédigez, publiez ou planifiez vos articles, vidéos et interventions.</p></div>' +
      '<div class="actions"><button class="btn" data-new="article">Nouvel article ' + ARROW + '</button><button class="btn btn-ghost" data-new="intervention">Nouvelle vidéo ou intervention</button></div></div>' +
      '<div class="adm-stats"><div><span class="num">' + ca.live + '</span><span>articles publiés</span></div><div><span class="num">' + ci.live + '</span><span>interventions publiées</span></div><div><span class="num">' + planned.length + '</span><span>publications planifiées</span></div><div><span class="num">' + (ca.draft + ci.draft) + '</span><span>brouillons</span></div></div>' +
      '<div class="tabs" role="tablist">' + [["articles", "Articles"], ["interventions", "Vidéos et interventions"], ["agenda", "Planification"]].map(function (t) { return '<button type="button" role="tab" data-tab="' + t[0] + '" aria-selected="' + (state.tab === t[0]) + '">' + t[1] + "</button>"; }).join("") + '</div><div id="adm-list"></div>' +
      '<div class="adm-foot"><a class="link" href="/gestion/">Tableau de bord</a><a class="link" href="' + C.link("") + '">Voir le site</a><button type="button" class="link" id="adm-out">Se déconnecter</button></div></div>';
    $$("[data-tab]").forEach(function (b) { b.addEventListener("click", function () { state.tab = b.getAttribute("data-tab"); drawDash(); }); });
    $$("[data-new]").forEach(function (b) { b.addEventListener("click", function () { editor(b.getAttribute("data-new"), null); }); });
    $("#adm-out").addEventListener("click", function () { api.call("logout").then(function () { if (demo) loginScreen(); else location.replace("/gestion/"); }); });
    var L = $("#adm-list");
    if (state.tab === "agenda") {
      L.innerHTML = planned.length ? '<ul class="adm-agenda">' + planned.map(function (p) { var x = p[0]; return '<li><span class="when">' + frDate(x.publication) + '</span><span><b>' + esc(x.titre) + '</b><small>' + (p[1] === "article" ? "Article · " + esc(x.categorie) : "Intervention · " + esc(C.CATS[x.categorie] || "")) + '</small></span><button class="link" data-edit="' + x.id + '" data-type="' + p[1] + '">Modifier</button></li>'; }).join("") + "</ul>"
        : '<div class="adm-empty"><p>Aucune publication planifiée.</p><p class="muted">Dans l\'éditeur, choisissez « Planifier » et une date : le contenu apparaîtra automatiquement sur le site à l\'heure prévue.</p></div>';
    } else {
      var type = state.tab === "articles" ? "article" : "intervention";
      var list = C.sorted(d[state.tab]);
      L.innerHTML = list.length ? '<div class="adm-rows">' + list.map(function (x) {
        var st = statusOf(x), th = type === "article" ? x.image : (x.vignette || x.image);
        return '<div class="adm-row"><div class="adm-th">' + (th ? '<img src="' + esc(C.asset(th)) + '" alt="">' : "") + '</div><div class="adm-main"><b>' + esc(x.titre) + '</b><small>' + (type === "article" ? esc(x.categorie) + " · " + esc(x.lecture || "") : esc(C.CATS[x.categorie] || "") + " · " + esc(x.meta || "")) + (type === "intervention" && x.youtube ? " · vidéo" : "") + '</small></div><span class="pill st-' + st[0] + '">' + st[1] + '</span><div class="adm-acts"><button class="link" data-edit="' + x.id + '" data-type="' + type + '">Modifier</button>' +
          (type === "article" ? '<a class="link" href="' + C.articleUrl(x) + (demo || st[0] === "live" ? "" : "&apercu=1") + '" target="_blank" rel="noopener">Voir</a>' : "") +
          '<button class="link danger" data-del="' + x.id + '" data-type="' + type + '">Supprimer</button></div></div>';
      }).join("") + "</div>" : '<div class="adm-empty"><p>Rien pour le moment.</p></div>';
      $$("[data-del]").forEach(function (b) {
        b.addEventListener("click", function () {
          if (b.getAttribute("data-confirm")) { api.call("delete", { type: b.getAttribute("data-type"), id: b.getAttribute("data-del") }).then(function () { msg("Supprimé"); dashboard(); }).catch(function (e) { msg(e.message, true); }); }
          else { b.setAttribute("data-confirm", "1"); b.textContent = "Confirmer la suppression"; setTimeout(function () { if (b.isConnected) { b.removeAttribute("data-confirm"); b.textContent = "Supprimer"; } }, 4000); }
        });
      });
    }
    if (U.fixImages) U.fixImages(root);
    $$("[data-edit]").forEach(function (b) { b.addEventListener("click", function () { var t = b.getAttribute("data-type"); var x = state.data[t === "article" ? "articles" : "interventions"].filter(function (y) { return y.id === b.getAttribute("data-edit"); })[0]; editor(t, x); }); });
  }

  /* ------------------------------------------------ Éditeur */
  function editor(type, item) {
    var x = Object.assign({}, item || {}); var isArt = type === "article";
    var st = item ? statusOf(item)[0] : "draft";
    var mode = st === "draft" ? "brouillon" : st === "planned" ? "planifier" : "maintenant";
    var progs = Object.keys(LP.programmes || {});
    var f = function (id, label, val, extra) { return '<div class="field"><label for="e-' + id + '">' + label + '</label>' + (extra || '<input id="e-' + id + '" type="text" value="' + esc(val || "") + '">') + "</div>"; };
    var fields = isArt ?
      f("titre", "Titre", x.titre) +
      '<div class="adm-2">' + f("categorie", "Rubrique", "", '<select id="e-categorie">' + CATS_ART.map(function (c) { return "<option" + (x.categorie === c ? " selected" : "") + ">" + c + "</option>"; }).join("") + "</select>") +
      f("programme", "Programme associé", "", '<select id="e-programme"><option value="">Aucun</option>' + progs.map(function (k) { return '<option value="' + k + '"' + (x.programme === k ? " selected" : "") + ">" + esc(LP.programmes[k].title) + "</option>"; }).join("") + "</select>") + "</div>" +
      f("chapo", "Chapeau (introduction)", "", '<textarea id="e-chapo" rows="3">' + esc(x.chapo) + "</textarea>") +
      f("resume", "Résumé pour les listes (facultatif)", x.resume) +
      '<div class="field"><label for="e-corps">Texte de l\'article</label><div class="adm-tools" role="toolbar" aria-label="Mise en forme"><button type="button" data-ins="## ">Intertitre</button><button type="button" data-ins="- ">Liste</button><button type="button" data-ins="> ">Encadré</button><button type="button" data-wrap="**">Gras</button><button type="button" data-link>Lien</button></div><textarea id="e-corps" rows="16" class="mono-ish">' + esc(x.corps) + '</textarea><p class="note">Laissez une ligne vide entre deux paragraphes. « ## » crée un intertitre, « - » une liste, « > » un encadré.</p></div>' +
      imageField(x.image, "Image de couverture") +
      f("video", "Vidéo YouTube (lien, facultatif)", x.video ? "https://www.youtube.com/watch?v=" + x.video : "") +
      f("slug", "Adresse de l'article (générée à partir du titre)", x.slug)
      :
      f("titre", "Titre", x.titre) +
      '<div class="adm-2">' + f("categorie", "Catégorie", "", '<select id="e-categorie">' + Object.keys(C.CATS).map(function (c) { return '<option value="' + c + '"' + (x.categorie === c ? " selected" : "") + ">" + C.CATS[c] + "</option>"; }).join("") + "</select>") + f("meta", "Média, lieu et date (affichés)", x.meta) + "</div>" +
      f("texte", "Description", "", '<textarea id="e-texte" rows="4">' + esc(x.texte) + "</textarea>") +
      f("youtube", "Vidéo YouTube (lien)", x.youtube ? "https://www.youtube.com/watch?v=" + x.youtube : "") +
      '<div class="adm-2">' + f("lien", "Lien externe (article de presse, programme…)", x.lien) + f("lien_libelle", "Libellé du lien", x.lien_libelle || "") + "</div>" +
      imageField(x.image, "Image (si aucune vidéo)");
    var pubDate = x.publication && x.publication > C.now() ? x.publication : "";
    root.innerHTML = '<div class="adm fade-in"><div class="adm-top"><div><button type="button" class="back" id="e-back">← Retour à la liste</button><h1 style="margin-top:10px">' + (isArt ? (item ? "Modifier l'article" : "Nouvel article") : (item ? "Modifier la vidéo ou l'intervention" : "Nouvelle vidéo ou intervention")) + '</h1></div></div>' +
      '<div class="adm-editor"><form id="e-form" class="adm-form wide" novalidate>' + fields + "</form>" +
      '<aside class="adm-side"><div class="adm-publish"><span class="eyebrow">Publication</span>' +
      ["brouillon|Enregistrer en brouillon|Invisible sur le site", "maintenant|Publier maintenant|Visible immédiatement", "planifier|Planifier|Visible automatiquement à la date choisie"].map(function (o) { o = o.split("|"); return '<label class="adm-radio"><input type="radio" name="e-mode" value="' + o[0] + '"' + (mode === o[0] ? " checked" : "") + "><span><b>" + o[1] + "</b><small>" + o[2] + "</small></span></label>"; }).join("") +
      '<div class="field" id="e-when"' + (mode === "planifier" ? "" : " hidden") + '><label for="e-date">Date et heure de publication</label><input id="e-date" type="datetime-local" value="' + esc(pubDate) + '"></div>' +
      '<p class="err" id="e-err"></p><button type="button" class="btn" id="e-save" style="width:100%">Enregistrer ' + ARROW + '</button></div>' +
      '<div class="adm-preview"><span class="eyebrow">Aperçu</span><div id="e-prev"></div></div></aside></div></div>';
    $("#e-back").addEventListener("click", dashboard);
    $$('input[name="e-mode"]').forEach(function (r) { r.addEventListener("change", function () { $("#e-when").hidden = r.value !== "planifier" || !r.checked; if (r.checked && r.value === "planifier" && !$("#e-date").value) { var d = new Date(Date.now() + 86400000); d.setHours(9, 0, 0, 0); $("#e-date").value = d.getFullYear() + "-" + ("0" + (d.getMonth() + 1)).slice(-2) + "-" + ("0" + d.getDate()).slice(-2) + "T09:00"; } }); });
    var ta = $("#e-corps");
    $$("[data-ins]").forEach(function (b) { b.addEventListener("click", function () { insertLine(ta, b.getAttribute("data-ins")); prev(); }); });
    $$("[data-wrap]").forEach(function (b) { b.addEventListener("click", function () { wrap(ta, "**", "**", "texte en gras"); prev(); }); });
    var lb = $("[data-link]"); if (lb) lb.addEventListener("click", function () { wrap(ta, "[", "](https://)", "texte du lien"); prev(); });
    bindImage(); if (U.fixImages) U.fixImages(root);
    $("#e-form").addEventListener("input", prev);
    function collect() {
      var v = function (id) { var el = $("#e-" + id); return el ? el.value.trim() : ""; };
      var it = { id: x.id || "", titre: v("titre"), categorie: v("categorie") };
      if (isArt) Object.assign(it, { chapo: v("chapo"), resume: v("resume"), corps: $("#e-corps").value, image: v("image"), video: v("video"), slug: v("slug"), programme: v("programme") });
      else Object.assign(it, { meta: v("meta"), texte: v("texte"), youtube: v("youtube"), lien: v("lien"), lien_libelle: v("lien_libelle"), image: v("image") });
      return it;
    }
    function prev() {
      var it = collect(), p = $("#e-prev");
      if (isArt) {
        p.innerHTML = '<div class="adm-art">' + (it.image ? '<img src="' + esc(C.asset(it.image)) + '" alt="">' : "") + '<span class="eyebrow">' + esc(it.categorie) + "</span><h2>" + esc(it.titre || "Titre de l'article") + '</h2><p class="chapo">' + esc(it.chapo) + '</p><div class="article-body">' + C.md(it.corps) + "</div></div>";
      } else {
        var e = Object.assign({}, x, it, { youtube: ytId(it.youtube) });
        if (e.youtube && e.youtube !== x.youtube) e.vignette = demo ? "https://i.ytimg.com/vi/" + e.youtube + "/hqdefault.jpg" : "";
        p.innerHTML = '<div class="adm-int"><span class="k">' + esc(C.CATS[e.categorie] || "") + " · " + esc(e.meta) + "</span><h3>" + esc(e.titre || "Titre") + "</h3><p>" + esc(e.texte) + "</p>" + (e.youtube ? '<p class="note">Vidéo : youtube.com/watch?v=' + esc(e.youtube) + "</p>" : "") + (e.image && !e.youtube ? '<img src="' + esc(C.asset(e.image)) + '" alt="">' : "") + "</div>";
      }
    }
    prev();
    $("#e-save").addEventListener("click", function () {
      var it = collect(), m = ($('input[name="e-mode"]:checked') || {}).value, err = $("#e-err");
      err.textContent = "";
      if (!it.titre) { err.textContent = "Le titre est obligatoire."; $("#e-titre").focus(); return; }
      if (m === "brouillon") { it.statut = "brouillon"; it.publication = x.publication || C.now(); }
      else if (m === "maintenant") { it.statut = "publie"; it.publication = x.publication && x.publication <= C.now() ? x.publication : C.now(); }
      else {
        var dv = $("#e-date").value;
        if (!dv) { err.textContent = "Choisissez la date et l'heure de publication."; return; }
        if (dv <= C.now()) { err.textContent = "La date de planification doit être dans le futur. Pour publier tout de suite, choisissez « Publier maintenant »."; return; }
        it.statut = "publie"; it.publication = dv;
      }
      var btn = $("#e-save"); btn.disabled = true; btn.textContent = "Enregistrement…";
      api.call("save", { type: type, item: JSON.stringify(it) }).then(function (r) {
        var s = statusOf(r.item);
        msg(s[0] === "live" ? "Publié sur le site" : s[0] === "planned" ? "Planifié : " + frDate(r.item.publication) : "Brouillon enregistré");
        state.tab = s[0] === "planned" ? "agenda" : (isArt ? "articles" : "interventions"); dashboard();
      }).catch(function (e) { btn.disabled = false; btn.innerHTML = "Enregistrer " + ARROW; err.textContent = e.message; });
    });
  }
  function imageField(val, label) {
    return '<div class="field"><label for="e-image">' + label + '</label><div class="adm-img"><div class="adm-th big" id="e-thumb">' + (val ? '<img src="' + esc(C.asset(val)) + '" alt="">' : "") + '</div><div style="display:grid;gap:10px;flex:1;min-width:0"><input id="e-image" type="text" placeholder="Adresse d\'une image ou téléversement" value="' + esc(val || "") + '"><label class="btn btn-ghost adm-file">Téléverser une image<input type="file" id="e-file" accept="image/jpeg,image/png,image/webp" hidden></label><p class="note">JPG, PNG ou WebP. Format paysage conseillé, 1 600 pixels de large au moins.</p></div></div></div>';
  }
  function bindImage() {
    var fi = $("#e-file"), inp = $("#e-image"), th = $("#e-thumb");
    var show = function () { th.innerHTML = inp.value ? '<img src="' + esc(C.asset(inp.value)) + '" alt="">' : ""; };
    inp.addEventListener("change", show);
    fi.addEventListener("change", function () {
      var file = fi.files[0]; if (!file) return;
      U.toast("Téléversement en cours…");
      api.upload(file).then(function (r) { inp.value = r.url; show(); inp.dispatchEvent(new Event("input", { bubbles: true })); U.toast("Image ajoutée"); }).catch(function (e) { U.toast(e.message); });
    });
  }
  function insertLine(ta, prefix) {
    var s = ta.selectionStart, v = ta.value, ls = v.lastIndexOf("\n", s - 1) + 1;
    var before = v.slice(0, ls), after = v.slice(ls);
    var sep = before && !/\n\n$/.test(before) ? (/\n$/.test(before) ? "\n" : "\n\n") : "";
    ta.value = before + sep + prefix + after; ta.focus(); var p = (before + sep + prefix).length; ta.setSelectionRange(p, p);
  }
  function wrap(ta, a, b, ph) {
    var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value, sel = v.slice(s, e) || ph;
    ta.value = v.slice(0, s) + a + sel + b + v.slice(e); ta.focus(); ta.setSelectionRange(s + a.length, s + a.length + sel.length);
  }

  boot();
})();
