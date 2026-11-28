<?php
/* Lead Performant Académie : porte d'entrée (demande de lien, confirmation de connexion) et tableau de bord de l'apprenant. */
require dirname(__DIR__) . '/_lp/bootstrap.php';
header('X-Robots-Tag: noindex, nofollow');

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$action = $post ? post('action', 20) : '';

/* Déconnexion */
if ($action === 'deconnexion' && csrf_check()) { academie_deconnecter(); redirect('/academie/?sortie=1'); }

/* Lien reçu par courriel : la page confirme avant de consommer le lien,
   car certaines messageries ouvrent automatiquement les liens pour les analyser. */
$l = get('l', 80);
if ($action === 'ouvrir' && csrf_check()) {
  if (academie_lien_utiliser(post('l', 80))) redirect('/academie/');
  academie_entete('Lien expiré');
  echo '<h1 class="pf-h1">Ce lien n’est plus valable</h1><div class="pf-card pf-narrow"><p>Il a déjà servi ou son délai est dépassé. Saisissez votre adresse ci-dessous pour en recevoir un nouveau.</p>' . academie_form_demande() . '</div>';
  academie_pied(); exit;
}
if ($l !== '') {
  $lien = academie_lien_valide($l);
  academie_entete($lien ? 'Ouvrir mon espace' : 'Lien expiré');
  if ($lien) {
    echo '<h1 class="pf-h1">Votre espace de formation</h1><div class="pf-card pf-narrow"><p>Vous allez ouvrir votre espace sur cet appareil. Il restera reconnu ' . (int)param('academie_session_jours', 30) . ' jours.</p>'
      . '<form method="post" action="/academie/">' . csrf_field() . '<input type="hidden" name="action" value="ouvrir"><input type="hidden" name="l" value="' . h($l) . '"><button class="pf-btn" type="submit">Ouvrir mon espace</button></form>'
      . '<p class="pf-note">Sur un ordinateur partagé, pensez à vous déconnecter en fin de consultation.</p></div>';
  } else {
    echo '<h1 class="pf-h1">Ce lien n’est plus valable</h1><div class="pf-card pf-narrow"><p>Il a déjà servi ou son délai est dépassé. Saisissez votre adresse ci-dessous pour en recevoir un nouveau.</p>' . academie_form_demande() . '</div>';
  }
  academie_pied(); exit;
}

/* Demande de lien : réponse identique que l'adresse soit connue ou non. */
if ($action === 'lien') {
  if (csrf_check() && post('site_web') === '') academie_demande_lien(line(post('email', 190)));
  academie_entete('Vérifiez votre messagerie');
  echo '<h1 class="pf-h1">Vérifiez votre messagerie</h1><div class="pf-card pf-narrow"><p>Si cette adresse correspond à une inscription, un lien de connexion vient de lui être envoyé. Il est valable ' . (int)param('academie_connexion_minutes', 30) . ' minutes.</p><p class="pf-note">Rien reçu après quelques minutes ? Vérifiez le dossier des courriers indésirables, ou écrivez à ' . h(ORG['email']) . '.</p></div>';
  academie_pied(); exit;
}

$u = academie_utilisateur();

/* Porte d'entrée */
if (!$u) {
  academie_entete('Lead Performant Académie');
  echo '<h1 class="pf-h1">Votre espace de formation</h1>'
    . (get('sortie') === '1' ? alert_box('Vous êtes déconnecté(e) sur cet appareil.', 'vert') : '')
    . '<div class="pf-card pf-narrow"><p>L’Académie réunit, pour chaque formation suivie, le travail préparatoire, les supports des journées et les ressources pour poursuivre. Elle est réservée aux participants inscrits.</p>'
    . '<p>Saisissez l’adresse utilisée lors de votre inscription : vous recevrez un lien de connexion personnel, sans mot de passe.</p>' . academie_form_demande() . '</div>';
  academie_pied(); exit;
}

/* Tableau de bord */
$acces = academie_acces_pour($u['email']);
$client = db_one('SELECT * FROM clients WHERE email=?', [$u['email']]);
academie_entete('Mon espace de formation');
?>
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-end;gap:12px">
    <h1 class="pf-h1" style="margin-bottom:0">Bonjour <?= h(academie_prenom($u['nom'])) ?></h1>
    <form method="post" action="/academie/"><?= csrf_field() ?><input type="hidden" name="action" value="deconnexion"><button class="pf-btn pf-btn-ghost" type="submit" style="min-height:40px">Me déconnecter</button></form>
  </div>
  <h2 class="pf-h2" style="margin-top:28px">Mes formations</h2>
  <?php if (!$acces): ?>
    <div class="pf-empty">Aucune formation n’est rattachée à cette adresse pour le moment. Votre espace s’ouvre dès le règlement de l’acompte.</div>
  <?php else: ?><div class="pf-list">
    <?php foreach ($acces as $a): [$phase, $ton] = academie_phase($a); $actif = academie_actif($a); ?>
    <div class="pf-card">
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:10px">
        <div><strong style="font-size:1.15rem;color:var(--pf-navy)"><?= h($a['titre']) ?></strong><br>
          <span class="pf-note" style="margin:0"><?= h(ucfirst(periode_fr($a['date_debut'], $a['date_fin']))) ?> · <?= $a['modalite'] === 'distance' ? 'À distance' : 'En présentiel' ?></span></div>
        <div><?= chip($phase, $ton) ?></div>
      </div>
      <p class="pf-note" style="margin:12px 0"><?= $actif ? 'Accès ouvert jusqu’au ' . h(date_fr((string)$a['fin_at'])) . '.' : 'Accès aux contenus terminé le ' . h(date_fr((string)$a['fin_at'])) . '.' ?></p>
      <?php if ($actif): ?><a class="pf-btn" style="min-height:42px" href="/academie/formation/?a=<?= (int)$a['id'] ?>">Entrer dans la formation</a><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div><?php endif; ?>

  <?php if ($client): ?>
  <h2 class="pf-h2" style="margin-top:36px">Mes documents et paiements</h2>
  <div class="pf-card"><p style="margin:0 0 12px">Contrats, échéances, factures, attestations et achats en boutique restent consultables sans limite de durée.</p>
    <a class="pf-link" href="/mon-acces/?t=<?= h($client['acces_token']) ?>">Ouvrir mon espace administratif</a></div>
  <?php endif; ?>
<?php
academie_pied();

function academie_form_demande(): string {
  return '<form method="post" action="/academie/" style="display:flex;flex-direction:column;gap:10px;max-width:420px">' . csrf_field()
    . '<input type="hidden" name="action" value="lien"><label class="pf-field">Courriel<input type="email" name="email" required autocomplete="email" inputmode="email"></label>'
    . '<span class="pf-hp" aria-hidden="true"><input type="text" name="site_web" tabindex="-1" autocomplete="off"></span>'
    . '<button class="pf-btn" type="submit">Recevoir mon lien de connexion</button></form>';
}
