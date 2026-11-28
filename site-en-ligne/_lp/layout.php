<?php
/* Gabarit des pages publiques : en-tête, menu et pied de page communs du site à deux pôles (mêmes feuilles de style et scripts). */

function nav_html(string $actif = ''): string {
  // en-tête commun de la maison mère à deux pôles (novembre 2026)
  $html = <<<'HTML'
<header class="lp2-h" id="top"><div class="lp2-bar"><a class="lp2-brand" href="/" title="Accueil"><svg width="38" height="38" viewBox="0 0 48 48" aria-hidden="true"><path d="M5.2 19.5 A19.4 19.4 0 0 1 42.8 19.5" fill="none" stroke="#C9A45C" stroke-width="2.6" stroke-linecap="round"></path><path d="M42.8 28.5 A19.4 19.4 0 0 1 5.2 28.5" fill="none" stroke="#F6F3EC" stroke-width="2.6" stroke-linecap="round"></path></svg><span class="lp2-brand-t"><span class="lp2-brand-n">LEAD PERFORMANT</span><span class="lp2-brand-s"><span>Parler pour convaincre.</span><span>Dialoguer pour apaiser.</span></span></span></a><div class="lp2-act"><a class="lp2-tel" href="tel:+33662579274">Une question ?<b>06 62 57 92 74</b></a><a class="lp2-cta" href="/contact/">Prendre rendez-vous</a><button class="lp2-burger" type="button" aria-expanded="false" aria-controls="lp2-menu" aria-label="Ouvrir le menu"><svg width="18" height="12" viewBox="0 0 18 12" aria-hidden="true"><path d="M0 1h18M0 6h18M0 11h18" stroke="#F6F3EC" stroke-width="1.5"></path></svg><span>Menu</span></button></div></div><a class="pc-telbar" href="tel:+33662579274">Une question ? <b>06 62 57 92 74</b></a><nav class="lp2-nav" aria-label="Navigation principale"><ul><li class="pc-dd"><a href="/accompagnements/" data-k="accomp">Nos accompagnements</a><button class="pc-dd-t" type="button" aria-expanded="false" aria-controls="dd-accomp" aria-label="Afficher les accompagnements"><svg width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><path d="M1 3.2l4 3.6 4-3.6" fill="none" stroke="currentColor" stroke-width="1.5"></path></svg></button><div class="pc-dd-m" id="dd-accomp"><a href="/art-oratoire-leadership/" data-k="pole1"><span class="pc-n" aria-hidden="true">I</span><b>Influence et leadership</b><small>Prendre la parole, convaincre, fédérer</small></a><a href="/mediation-gestion-des-conflits/" data-k="pole2"><span class="pc-n" aria-hidden="true">II</span><b>Médiation et gestion des conflits</b><small>Rétablir le dialogue, prévenir les tensions</small></a><a href="/calendrier/" data-k="sessions"><span class="pc-n" aria-hidden="true">◷</span><b>Ateliers et sessions</b><small>Prochaines dates, inscription en ligne</small></a><a class="pc-all" href="/accompagnements/">Vue d’ensemble de nos accompagnements →</a></div></li><li><a href="/interventions/" data-k="interventions">Interventions et médias</a></li><li class="pc-dd"><a href="/ressources/" data-k="ress">Nos ressources</a><button class="pc-dd-t" type="button" aria-expanded="false" aria-controls="dd-ress" aria-label="Afficher les ressources"><svg width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><path d="M1 3.2l4 3.6 4-3.6" fill="none" stroke="currentColor" stroke-width="1.5"></path></svg></button><div class="pc-dd-m" id="dd-ress"><a href="/ressources/" data-k="articles"><span class="pc-n" aria-hidden="true">¶</span><b>Articles et blog</b><small>Méthodes, cas pratiques et éditos</small></a><a href="/medias/" data-k="medias"><span class="pc-n" aria-hidden="true">▸</span><b>Médias</b><small>Émissions, chroniques et vidéos</small></a><a href="/boite-a-outils/" data-k="outils"><span class="pc-n" aria-hidden="true">◎</span><b>Boîte à outils</b><small>Diagnostics et exercices gratuits</small></a><a href="/boutique/" data-k="guides"><span class="pc-n" aria-hidden="true">↓</span><b>Guides et e-books</b><small>À télécharger, conseils à distance</small></a></div></li><li><a href="/fondateur/" data-k="apropos">À propos</a></li></ul></nav><nav class="lp2-menu" id="lp2-menu" aria-label="Menu mobile" hidden><ul><li><a href="/accompagnements/" data-k="accomp">Nos accompagnements<span class="lp2-arr" aria-hidden="true">→</span></a></li><li><ul class="pc-sub"><li><a href="/art-oratoire-leadership/" data-k="pole1">Influence et leadership</a></li><li><a href="/mediation-gestion-des-conflits/" data-k="pole2">Médiation et gestion des conflits</a></li><li><a href="/calendrier/" data-k="sessions">Ateliers et sessions</a></li></ul></li><li><a href="/interventions/" data-k="interventions">Interventions et médias<span class="lp2-arr" aria-hidden="true">→</span></a></li><li><a href="/ressources/" data-k="ress">Nos ressources<span class="lp2-arr" aria-hidden="true">→</span></a></li><li><ul class="pc-sub"><li><a href="/ressources/" data-k="articles">Articles et blog</a></li><li><a href="/medias/" data-k="medias">Médias</a></li><li><a href="/boite-a-outils/" data-k="outils">Boîte à outils</a></li><li><a href="/boutique/" data-k="guides">Guides et e-books</a></li></ul></li><li><a href="/fondateur/" data-k="apropos">À propos<span class="lp2-arr" aria-hidden="true">→</span></a></li></ul><a class="lp2-menu-cta" href="/contact/">Prendre rendez-vous</a><a class="lp2-menu-tel" href="tel:+33662579274">06 62 57 92 74</a></nav></header>
HTML;
  $k = ['calendrier' => 'sessions', 'sessions' => 'sessions', 'inscription' => 'sessions', 'boutique' => 'boutique', 'references' => 'references'][$actif] ?? '';
  return $k === '' ? $html : str_replace('data-k="' . $k . '"', 'data-k="' . $k . '" aria-current="page"', $html);
}

function footer_html(): string {
  return <<<'HTML'
<footer class="lp2-f"><div class="lp2-f-in"><div class="lp2-f-cols"><div class="lp2-f-id"><a class="lp2-f-brand" href="/" aria-label="Lead Performant, accueil"><svg width="44" height="44" viewBox="0 0 48 48" aria-hidden="true"><path d="M5.2 19.5 A19.4 19.4 0 0 1 42.8 19.5" fill="none" stroke="#C9A45C" stroke-width="2.4" stroke-linecap="round"></path><path d="M42.8 28.5 A19.4 19.4 0 0 1 5.2 28.5" fill="none" stroke="#F6F3EC" stroke-width="2.4" stroke-linecap="round"></path></svg><span>LEAD PERFORMANT</span></a><p class="lp2-f-sig">Parler pour convaincre.<br><span>Dialoguer pour apaiser.</span></p><p class="lp2-f-txt">Conseil, accompagnement et formation en prise de parole, leadership, médiation et gestion des conflits, par un réseau d'experts. Paris, Île-de-France, toute la France et à distance.</p><div class="lp2-f-contact"><a href="mailto:leadperformant@gmail.com">leadperformant@gmail.com</a><a href="tel:+33662579274">06 62 57 92 74</a></div></div><nav class="lp2-f-col" aria-label="Pôle Influence et leadership"><p>I · Influence et leadership</p><a href="/formations/eloquence-elite/">Parler avec assurance</a><a href="/formations/parole-d-impact/">Convaincre son comité</a><a href="/coaching-de-dirigeants/">Diriger dans la tempête</a><a href="/formations/">Toutes nos formations</a><a href="/calendrier/">Ateliers et sessions</a></nav><nav class="lp2-f-col" aria-label="Pôle Médiation et gestion des conflits"><p>II · Médiation et gestion des conflits</p><a href="/mediation-gestion-des-conflits/art-du-desamorcage/">Désamorcer un conflit</a><a href="/mediation-gestion-des-conflits/negocier-comme-un-diplomate/">Négocier comme un diplomate</a><a href="/mediation-gestion-des-conflits/elus-parler-et-apaiser/">Élus : parler et apaiser</a><a href="/mediation-gestion-des-conflits/diagnostic-relationnel/">Diagnostic relationnel</a><a href="/mediation-gestion-des-conflits/mediation-professionnelle/">Médiation professionnelle</a></nav><nav class="lp2-f-col lp2-f-narrow" aria-label="Lead Performant"><p>Nos ressources</p><a href="/ressources/">Articles et blog</a><a href="/medias/">Médias</a><a href="/boite-a-outils/">Boîte à outils</a><a href="/boutique/">Guides et e-books</a><a href="/interventions/">Interventions et médias</a><a href="/fondateur/">À propos</a><a class="lp2-strong" href="/contact/">Prendre rendez-vous</a></nav></div><div class="lp2-f-legal"><p>© 2026 Lead Performant · Abdou FLEUR, entrepreneur individuel · SIRET 987 979 044 00011 · TVA non applicable, article 293 B du CGI</p><ul><li><a href="/mentions-legales/">Mentions légales</a></li><li><a href="/confidentialite/">Confidentialité</a></li><li><a href="https://www.leadperformant.com/cgv/">Conditions générales de vente</a></li><li><a href="https://www.leadperformant.com/reglement-interieur/">Règlement intérieur</a></li></ul></div></div></footer>
HTML;
}

function page_start(string $title, string $description, string $actif = '', bool $index = true, string $canonical = '', string $jsonld = ''): void {
  csrf_start();   // la session de formulaire doit démarrer avant toute sortie
  header('Content-Type: text/html; charset=utf-8');
  header('X-Content-Type-Options: nosniff');
  echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
    . '<title>' . h($title) . ' | Lead Performant</title><meta name="description" content="' . h($description) . '">'
    . ($index ? '' : '<meta name="robots" content="noindex, nofollow">')
    . ($canonical ? '<link rel="canonical" href="' . h(url($canonical)) . '">' : '')
    . '<meta property="og:type" content="website"><meta property="og:locale" content="fr_FR"><meta property="og:site_name" content="Lead Performant"><meta property="og:title" content="' . h($title) . '"><meta property="og:description" content="' . h($description) . '"><meta property="og:image" content="' . h(url('/assets/lp/img/' . (['calendrier' => 'partage-calendrier', 'sessions' => 'partage-calendrier', 'inscription' => 'partage-calendrier', 'boutique' => 'partage-boutique', 'references' => 'partage-references'][$actif] ?? 'partage-accueil') . '-1200x630.jpg')) . '"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta name="twitter:card" content="summary_large_image">'
    . ($canonical ? '<meta property="og:url" content="' . h(url($canonical)) . '">' : '')
    . '<meta name="theme-color" content="#0B1A33"><link rel="icon" href="/favicon.ico" sizes="any"><link rel="icon" type="image/png" sizes="64x64" href="/assets/img/favicon-lead-performant.png"><link rel="apple-touch-icon" href="/apple-touch-icon.png"><link rel="manifest" href="/site.webmanifest">'
    . '<link rel="preload" href="/assets/lp/fonts/newsreader-opsz-normal.woff2" as="font" type="font/woff2" crossorigin>'
    . '<link rel="preload" href="/assets/lp/fonts/instrument-sans-wght-normal.woff2" as="font" type="font/woff2" crossorigin>'
    . '<link rel="stylesheet" href="/assets/lp/site.css?v=20261128c"><link rel="stylesheet" href="/assets/lp/parcours.css?v=20261128c"><link rel="stylesheet" href="/assets/lp/plateforme.css?v=20261128c">'
    . ($jsonld ? '<script type="application/ld+json">' . $jsonld . '</script>' : '')
    . '</head><body><a class="skip" href="#contenu">Aller au contenu</a>' . nav_html($actif) . '<main id="contenu">';
}
function page_end(): void {
  echo '</main>' . footer_html() . '<div class="toast" id="toast" role="status" aria-live="polite"></div>'
    . '<script>window.LP=window.LP||{"contact":"/contact/","base":"/","site":"' . h(url('/')) . '","mode":"prod","preview":false,"single":false,"programmes":{}};</script>'
    . '<script src="/assets/lp/site.js?v=20261127i" defer></script></body></html>';
  taches_opportunistes();
}
/* Filet de sécurité : si le planificateur n'a pas tourné depuis 15 minutes, les tâches s'exécutent après l'envoi de la page. */
function taches_opportunistes(): void {
  if (PHP_SAPI === 'cli' || !empty($GLOBALS['LP_TACHES_PREVUES'])) return;
  $last = (string)param('taches_derniere', '');
  if ($last !== '' && ts($last) > time() - 900) return;
  $GLOBALS['LP_TACHES_PREVUES'] = true;
  register_shutdown_function(function () {
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
    $fp = @fopen(LP_STORAGE . '/logs/taches.lock', 'c');
    if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) return;
    try { require_once LP_DIR . '/taches.php'; @set_time_limit(120); taches_run(); } catch (Throwable $e) { log_error('Tâches (filet) : ' . $e->getMessage()); }
    flock($fp, LOCK_UN);
  });
}
function crumbs(array $items): string {
  $out = '<nav class="crumbs" aria-label="Fil d’Ariane"><a href="/">Accueil</a>';
  foreach ($items as $label => $href) $out .= '<span aria-hidden="true">/</span>' . ($href ? '<a href="' . h($href) . '">' . h($label) . '</a>' : '<span aria-current="page">' . h($label) . '</span>');
  return $out . '</nav>';
}
function chip(string $label, string $ton): string { return '<span class="pf-chip pf-' . h($ton) . '">' . h($label) . '</span>'; }
function alert_box(string $msg, string $ton = 'rouge'): string { return '<div class="pf-alert pf-alert-' . h($ton) . '" role="alert">' . $msg . '</div>'; }
function page_message(string $title, string $html, string $ton = 'neutre'): void {
  page_start($title, $title, '', false);
  echo '<section class="section paper"><div class="wrap pf-narrow"><span class="eyebrow">Lead Performant</span><h1 class="pf-h1">' . h($title) . '</h1><div class="pf-card">' . $html . '</div></div></section>';
  page_end(); exit;
}
