<?php
/* Inscription à un atelier : coordonnées, confirmation, paiement sécurisé. La place est confirmée à réception du paiement. */
require dirname(__DIR__) . '/_lp/bootstrap.php';
header('X-Robots-Tag: noindex');
csrf_start();
$s = session_by_slug(get('s', 120));
if (!$s || !est_atelier($s)) redirect('/calendrier/');
$p = programme((int)$s['programme_id']);
$inv = get('inv', 64);
$invRow = $inv ? db_one("SELECT * FROM attente WHERE token=? AND session_id=? AND statut='invitee' AND expire_at > ?", [$inv, $s['id'], now()]) : null;
$v = session_view($s);
if (!$invRow && !$v['ouvert_particulier']) page_message('Inscriptions indisponibles', '<p>' . h($v['statut']) . '. Les inscriptions en ligne ne sont pas ouvertes pour cette date.</p><p><a class="pf-link" href="/sessions/' . h($s['slug']) . '/">Retour à l’atelier</a></p>');

$key = 'atelier_' . $s['id'];
$st = $_SESSION[$key] ?? ['step' => 1, 'data' => [], 'token' => null];
if ($invRow && empty($st['data'])) $st['data'] = ['prenom' => $invRow['prenom'], 'nom' => $invRow['nom'], 'email' => $invRow['email'], 'telephone' => $invRow['telephone']];
$step = max(1, min(2, (int)(get('etape') ?: $st['step'])));
if ($step > 1 && empty($st['token'])) $step = 1;
$err = '';
$base = '/inscription/atelier.php?s=' . urlencode($s['slug']) . ($inv ? '&inv=' . urlencode($inv) : '');
$anticipee = atelier_execution_anticipee($s);
$prix = (int)($s['prix_particulier'] ?: $p['prix_particulier']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_check() || post('site_web') !== '') { $err = 'La page a expiré. Merci de recommencer.'; }
  elseif (post('etape') === '1') {
    $d = ['prenom' => line(post('prenom', 100)), 'nom' => line(post('nom', 100)), 'email' => mb_strtolower(line(post('email', 190))), 'telephone' => line(post('telephone', 40)),
      'fonction' => line(post('fonction', 160)), 'adresse' => post('adresse', 400), 'attentes' => post('attentes', 2000), 'handicap' => post('handicap', 1000)];
    $st['data'] = $d;
    if ($d['prenom'] === '' || $d['nom'] === '' || !is_email($d['email']) || $d['telephone'] === '') $err = 'Merci d’indiquer vos prénom, nom, téléphone et une adresse électronique valide.';
    else {
      try {
        $cid = client_upsert($d);
        $i = reserver_particulier((int)$s['id'], $cid, $d, $invRow ? $inv : null);
        $st['token'] = $i['token']; $st['step'] = 2; $_SESSION[$key] = $st;
        track('atelier:recap'); redirect($base . '&etape=2');
      } catch (DomainException $e) { $err = $e->getMessage(); }
    }
  } elseif (post('etape') === '2') {
    $i = inscription_by_token((string)$st['token']);
    if (!$i || !in_array($i['statut'], ['reservation'], true)) $err = 'Votre réservation a expiré. Merci de valider à nouveau vos coordonnées.';
    elseif (post('cgv') !== 'oui') $err = 'Merci d’accepter les conditions générales de vente pour poursuivre.';
    elseif ($anticipee && post('anticipee') !== 'oui') $err = 'L’atelier a lieu avant la fin du délai légal de rétractation : merci de cocher la demande correspondante pour poursuivre.';
    else {
      db_update('inscriptions', (int)$i['id'], ['signe_at' => now(), 'signature_nom' => trim(($st['data']['prenom'] ?? '') . ' ' . ($st['data']['nom'] ?? '')),
        'signature_ip' => client_ip(), 'signature_ua' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300),
        'financement' => json_encode(['cadre' => 'atelier', 'cgv' => date('Y-m-d H:i:s'), 'execution_anticipee' => $anticipee], JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
      $e = atelier_echeance(inscription((int)$i['id']));
      try { track('atelier:paiement'); redirect(demarrer_paiement_echeance($e)); }
      catch (DomainException $x) { $err = h($x->getMessage()); }
      catch (Throwable $x) { log_error('Paiement atelier : ' . $x->getMessage()); $err = 'Le service de paiement n’a pas répondu. Merci de réessayer dans un instant ; aucun montant n’a été débité.'; }
    }
  }
  $_SESSION[$key] = $st;
}
if ($step === 1) track('atelier:coordonnees');
$i = !empty($st['token']) ? inscription_by_token((string)$st['token']) : null;
if ($step === 2 && (!$i || $i['statut'] !== 'reservation' || ts((string)$i['expire_at']) < time())) { $step = 1; $err = $err ?: 'Votre réservation a expiré : la place a été remise en jeu. Merci de valider à nouveau vos coordonnées.'; }
$d = $st['data'];
$fin14 = date_fr(date('Y-m-d', strtotime('+14 days')));

page_start('Inscription · ' . $p['titre'], 'Inscription en ligne', 'calendrier', false);
?>
<section class="section paper"><div class="wrap pf-narrow">
  <p class="pf-note" style="margin:0"><?= h($p['titre']) ?> · <?= h(ucfirst(date_fr($s['date_debut'], true))) ?> · <?= h(atelier_horaires($s)) ?> · <?= h(explode("\n", lieu_session($s))[0]) ?></p>
  <h1 class="pf-h1">Réserver votre place</h1>
  <ol class="pf-progress" aria-label="Étapes"><?php foreach (['Coordonnées', 'Confirmation', 'Paiement sécurisé'] as $k => $l): ?><li class="<?= $k + 1 <= $step ? 'on' : '' ?>"<?= $k + 1 === $step ? ' aria-current="step"' : '' ?>><?= ($k + 1) . '. ' . $l ?></li><?php endforeach; ?></ol>
  <?= $err ? alert_box($err) : '' ?>
  <?php if ($invRow): ?><?= alert_box('Une place vous est réservée grâce à la liste d’attente jusqu’au ' . h(date_fr((string)$invRow['expire_at'])) . ' à ' . date('H:i', ts((string)$invRow['expire_at'])) . '.', 'vert') ?><?php endif; ?>
  <div class="pf-card">

<?php if ($step === 1): ?>
    <h2 class="pf-h2">Vos coordonnées</h2>
    <form method="post" action="<?= h($base) ?>" class="pf-form"><?= csrf_field() ?><input type="hidden" name="etape" value="1">
      <label class="pf-field">Prénom<input name="prenom" required autocomplete="given-name" value="<?= h($d['prenom'] ?? '') ?>"></label>
      <label class="pf-field">Nom<input name="nom" required autocomplete="family-name" value="<?= h($d['nom'] ?? '') ?>"></label>
      <label class="pf-field">Courriel<input type="email" name="email" required autocomplete="email" value="<?= h($d['email'] ?? '') ?>"></label>
      <label class="pf-field">Téléphone<input type="tel" name="telephone" required autocomplete="tel" value="<?= h($d['telephone'] ?? '') ?>"></label>
      <label class="pf-field full">Situation professionnelle (facultatif)<input name="fonction" placeholder="Cadre, entrepreneur, étudiant, en reconversion…" value="<?= h($d['fonction'] ?? '') ?>"></label>
      <label class="pf-field full">Ce que vous aimeriez travailler (facultatif)<textarea name="attentes" placeholder="Une présentation à venir, le trac, la répartie…"><?= h($d['attentes'] ?? '') ?></textarea></label>
      <label class="pf-field full">Adresse postale pour la facture (facultatif)<textarea name="adresse" autocomplete="street-address" style="min-height:64px"><?= h($d['adresse'] ?? '') ?></textarea></label>
      <label class="pf-field full">Besoin d’adaptation lié à une situation de handicap (facultatif)<input name="handicap" value="<?= h($d['handicap'] ?? '') ?>"></label>
      <span class="pf-hp" aria-hidden="true"><label>Ne pas remplir<input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></span>
      <div class="full pf-actions"><a class="pf-btn pf-btn-ghost" href="/sessions/<?= h($s['slug']) ?>/">Retour</a><button class="pf-btn" type="submit">Continuer</button></div>
    </form>
    <p class="pf-note">Une place vous est réservée pendant trente minutes, le temps de finaliser. Vos données servent uniquement à votre inscription : <a href="/confidentialite/">politique de confidentialité</a>.</p>

<?php else: ?>
    <h2 class="pf-h2">Confirmation</h2>
    <p class="pf-note" style="margin:-4px 0 16px">Place réservée jusqu’à <?= date('H:i', ts((string)$i['expire_at'])) ?>.</p>
    <div style="display:flex;justify-content:space-between;gap:16px;align-items:flex-start;padding:16px 0;border-top:1px solid var(--pf-line,#E3DCCD);border-bottom:1px solid var(--pf-line,#E3DCCD)">
      <div style="min-width:0"><strong><?= h($p['titre']) ?></strong><br><span class="pf-note" style="margin:0"><?= h(ucfirst(date_fr($s['date_debut'], true))) ?>, <?= h(atelier_horaires($s)) ?><br><?= h(str_replace("\n", ', ', lieu_session($s))) ?><br><?= (int)$p['duree_heures'] ?> heures, <?= (int)$s['capacite'] ?> participants au plus</span></div>
      <strong style="white-space:nowrap;font-size:1.25rem;color:var(--pf-navy)"><?= h(eur($prix)) ?></strong>
    </div>
    <p class="pf-note" style="margin:10px 0 0">Règlement intégral par carte bancaire. <?= h(ORG['tva']) ?>.</p>
    <h3 style="margin:24px 0 8px;font-size:1rem;color:var(--pf-navy)">Inclus</h3>
    <ul style="margin:0 0 6px;padding-left:20px;line-height:1.7">
      <li>Trois heures d’entraînement, dont une prise de parole devant le groupe et un retour personnalisé</li>
      <li>Votre espace Lead Performant Académie : travail préparatoire, puis supports de l’atelier pendant trois mois</li>
      <li>Convocation, facture et attestation de participation</li>
    </ul>
    <h3 style="margin:22px 0 8px;font-size:1rem;color:var(--pf-navy)">Si vous changez d’avis</h3>
    <p style="margin:0">Vous disposez de quatorze jours, jusqu’au <?= h($fin14) ?>, pour renoncer à votre inscription en un clic depuis votre courriel de confirmation : votre règlement vous est intégralement remboursé<?= $anticipee ? '. L’atelier ayant lieu avant cette date, ce droit s’exerce jusqu’au début de l’atelier' : '' ?>. Au-delà, vous pouvez reporter votre place sur une autre date ou vous faire remplacer, jusqu’à soixante-douze heures avant l’atelier.</p>
    <form method="post" action="<?= h($base) ?>" style="margin-top:20px"><?= csrf_field() ?><input type="hidden" name="etape" value="2">
      <label class="pf-check"><input type="checkbox" name="cgv" value="oui" required> <span>J’accepte les <a class="pf-link" href="/cgv/#ateliers" target="_blank" rel="noopener">conditions générales de vente</a>, article «&nbsp;Ateliers&nbsp;».</span></label>
      <?php if ($anticipee): ?><label class="pf-check" style="margin-top:12px"><input type="checkbox" name="anticipee" value="oui" required> <span>Je demande expressément que l’atelier ait lieu le <?= h(date_fr($s['date_debut'])) ?>, avant la fin du délai de rétractation de quatorze jours. Je pourrai renoncer à mon inscription, avec remboursement intégral, jusqu’au début de l’atelier ; je reconnais perdre ce droit une fois l’atelier entièrement exécuté (article L221-28 du Code de la consommation).</span></label><?php endif; ?>
      <span class="pf-hp" aria-hidden="true"><label>Ne pas remplir<input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></span>
      <div class="pf-actions"><a class="pf-btn pf-btn-ghost" href="<?= h($base . '&etape=1') ?>">Modifier mes coordonnées</a><button class="pf-btn" type="submit">Payer <?= h(eur($prix)) ?> et confirmer ma place</button></div>
    </form>
    <p class="pf-note">Vous êtes dirigé(e) vers la page de paiement sécurisée de Stripe. Lead Performant n’a jamais connaissance de vos données de carte. Votre place est confirmée par courriel dès réception du paiement.</p>
<?php endif; ?>
  </div>
  <p class="pf-note" style="text-align:center;margin-top:18px">Vous inscrivez plusieurs collaborateurs ? <a class="pf-link" href="/contact/">Demandez un devis</a>.</p>
</div></section>
<?php page_end();
