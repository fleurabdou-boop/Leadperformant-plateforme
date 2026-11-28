<?php
/* Lead Performant — format « atelier » (26/11/2026).
   Séance collective courte, ouverte à tous, vendue hors du cadre de la formation professionnelle :
   - inscription en trois étapes, paiement intégral par carte à l'inscription (Stripe Checkout) ;
   - droit de rétractation de quatorze jours (Code de la consommation, art. L221-18) ; si l'atelier a lieu avant la fin du délai,
     le participant demande expressément son exécution anticipée (L221-25) et peut se rétracter jusqu'au début de l'atelier (L221-28, 1°) ;
   - lieu précis communiqué dès qu'il est saisi dans le tableau de bord (courriel et convocation envoyés automatiquement) ;
   - rappels à J-7 et la veille, émargement, attestation de participation, questionnaires à J+1 et J+30, accès à l'Académie. */

function est_atelier_prog(?array $p): bool { return $p !== null && ($p['format'] ?? '') === 'atelier'; }
function est_atelier(array $s): bool { return est_atelier_prog(programme((int)$s['programme_id'])); }
function est_atelier_insc(array $i): bool { $s = session_get((int)$i['session_id']); return $s !== null && est_atelier($s); }

/* Lieu affiché : adresse saisie, sinon la mention d'attente des ateliers, sinon le lieu par défaut. */
function lieu_session(array $s): string {
  if (($s['modalite'] ?? '') === 'distance') return 'À distance, en visioconférence';
  $l = trim((string)($s['lieu'] ?? ''));
  if ($l !== '') return $l;
  if (est_atelier($s)) return (string)param('atelier_lieu_attente', 'Paris · adresse précise communiquée aux participants');
  return (string)param('parole_lieu_defaut', '');
}
function atelier_lieu_connu(array $s): bool { return trim((string)$s['lieu']) !== ''; }
function atelier_fin_ts(array $s): int { return ts($s['date_fin'] . ' ' . ($s['heure_fin'] ?: '18:00')); }
function atelier_heure(string $hm): string { $h = heure_fr($hm); return str_ends_with($h, ' h 00') ? substr($h, 0, -3) : $h; }
function atelier_horaires(array $s): string { return atelier_heure((string)$s['heure_debut']) . ' à ' . atelier_heure((string)$s['heure_fin']); }

/* Inscriptions ouvertes jusqu'à N heures avant le début (24 h par défaut). */
function atelier_cloture_ts(array $s): int { return session_debut_ts($s) - (int)param('atelier_cloture_heures', 24) * 3600; }
function atelier_ouvert(array $s): bool { return time() < atelier_cloture_ts($s); }

/* Fin du délai de rétractation : quatorze jours après l'inscription, ramenés au début de l'atelier s'il a lieu avant. */
function atelier_retractation_fin(array $s, ?string $depuis = null): string {
  $fin = date('Y-m-d 23:59:59', strtotime(($depuis ?? now()) . ' +14 days'));
  $deb = date('Y-m-d H:i:s', session_debut_ts($s));
  return strcmp($fin, $deb) < 0 ? $fin : $deb;
}
/* Vrai si l'atelier a lieu avant la fin du délai de quatorze jours : la demande d'exécution anticipée est alors requise. */
function atelier_execution_anticipee(array $s): bool { return date('Y-m-d 23:59:59', strtotime(now() . ' +14 days')) > date('Y-m-d H:i:s', session_debut_ts($s)); }

/* ---------- Paiement ---------- */

/* Échéance unique « Règlement intégral », ouverte au paiement pendant la réservation (40 minutes ; la page Stripe expire à 31 minutes). */
function atelier_echeance(array $insc): array {
  $exp = date('Y-m-d H:i:s', time() + 40 * 60);
  db_update('inscriptions', (int)$insc['id'], ['expire_at' => $exp, 'updated_at' => now()]);
  $e = db_one("SELECT * FROM echeances WHERE inscription_id=? AND statut IN ('attendue','payee') ORDER BY id DESC LIMIT 1", [$insc['id']]);
  if ($e) {
    if ($e['statut'] === 'attendue') db_update('echeances', (int)$e['id'], ['expire_at' => $exp, 'montant' => (int)$insc['prix_total']]);
    return db_one('SELECT * FROM echeances WHERE id=?', [$e['id']]);
  }
  $id = db_insert('echeances', ['inscription_id' => $insc['id'], 'libelle' => 'Règlement intégral', 'montant' => (int)$insc['prix_total'],
    'due_at' => now(), 'expire_at' => $exp, 'statut' => 'attendue', 'token' => token(20)]);
  return db_one('SELECT * FROM echeances WHERE id=?', [$id]);
}

/* Appelé après l'enregistrement du paiement et l'émission de la facture (apres_paiement_echeance). */
function atelier_confirmer(array $insc, array $e, array $f): void {
  $s = session_get((int)$insc['session_id']);
  if (!in_array($insc['statut'], ['reservation', 'expiree'], true)) { email_recu_paiement($insc, $e, $f); return; }
  // Paiement arrivé après l'expiration de la réservation : confirmé s'il reste une place, remboursé sinon.
  if ($insc['statut'] === 'expiree' && session_view($s)['restantes'] < 1) {
    $r = rembourser_inscription($insc, 'Atelier complet au moment du paiement');
    db_update('inscriptions', (int)$insc['id'], ['statut' => 'remboursee', 'motif' => 'complet au moment du paiement', 'updated_at' => now()]);
    email_rembourse(inscription((int)$insc['id']), $r);
    admin_notifier('Paiement remboursé : atelier complet', p_(h(client_nom(client((int)$insc['client_id'])))) . bloc_session_html($s));
    return;
  }
  db_update('inscriptions', (int)$insc['id'], ['statut' => 'soldee', 'expire_at' => null, 'retractation_fin' => atelier_retractation_fin($s), 'updated_at' => now()]);
  $insc = inscription((int)$insc['id']);
  email_atelier_confirmation($insc, $f);
  $n = places_confirmees((int)$s['id']);
  admin_notifier('Nouvelle inscription · ' . programme((int)$s['programme_id'])['titre'],
    p_('<strong>' . h(client_nom(client((int)$insc['client_id']))) . '</strong> · ' . h(eur((int)$e['montant'])) . ' réglés.') . bloc_session_html($s)
    . p_($n . ' participant' . ($n > 1 ? 's' : '') . ' confirmé' . ($n > 1 ? 's' : '') . ' sur ' . (int)$s['capacite'] . ' places.') . btn(url('/gestion/?v=session&id=' . $s['id']), 'Voir la session'));
}

/* ---------- Documents ---------- */

function doc_convocation_atelier(array $insc, string $nom): array {
  $s = session_get((int)$insc['session_id']); $p = programme((int)$s['programme_id']);
  $pdf = pdf_base('Convocation', $p['titre']);
  $pdf->para('Madame, Monsieur ' . $nom . ',', 10.5);
  $pdf->para('Nous avons le plaisir de vous accueillir à l’atelier « ' . $p['titre'] . ' ».', 10.5);
  $pdf->table([[150, 'L'], [333.28, 'L']], ['', ''], [
    ['Date', ucfirst(date_fr($s['date_debut'], true))],
    ['Horaires', atelier_horaires($s) . ' · accueil à partir de ' . heure_fr(date('H:i', session_debut_ts($s) - 900))],
    ['Lieu', str_replace("\n", ', ', lieu_session($s))],
    ['Durée', (int)$p['duree_heures'] . ' heures'],
    ['Animation', 'Abdou Fleur, fondateur de Lead Performant'],
  ]);
  $pdf->h('Pour préparer l’atelier', 11);
  $pdf->bullets([
    'Si vous le souhaitez, préparez une prise de parole de deux minutes sur un sujet qui vous tient à cœur : elle servira de point de départ.',
    'Prévoyez de quoi prendre des notes. Aucun autre matériel n’est nécessaire.',
    'Le travail préparatoire et les supports sont disponibles dans votre espace Lead Performant Académie.',
  ]);
  $pdf->para('En cas d’empêchement, prévenez-nous dès que possible au ' . ORG['tel'] . ' ou à ' . ORG['email'] . '. Si vous avez besoin d’une adaptation liée à une situation de handicap, indiquez-le-nous : l’accueil et les exercices sont ajustés.', 10);
  $pdf->para('Abdou Fleur, Lead Performant', 10, true);
  return doc_save($pdf, 'convocation', 'Convocation - ' . $p['titre'] . ' - ' . date('d-m-Y', ts($s['date_debut'])) . '.pdf', ['inscription_id' => $insc['id']]);
}

function doc_attestation_atelier(array $insc, string $nom): array {
  $s = session_get((int)$insc['session_id']); $p = programme((int)$s['programme_id']);
  $pdf = pdf_base('Attestation de participation', $p['titre']);
  $pdf->para('Je soussigné, Abdou Fleur, dirigeant de Lead Performant, atteste que :', 10.5);
  $pdf->para($nom, 14, true, '21406A', 1.6);
  $lieu = atelier_lieu_connu($s) ? ', ' . str_replace("\n", ', ', (string)$s['lieu']) : '';
  $pdf->para('a participé à l’atelier « ' . $p['titre'] . ' », le ' . date_fr($s['date_debut'], true) . ', de ' . atelier_horaires($s) . $lieu . ', soit ' . (int)$p['duree_heures'] . ' heures.', 10.5);
  $pdf->h('Compétences travaillées', 11);
  $pdf->bullets(array_filter(explode("\n", (string)$p['objectifs'])));
  $pdf->para('Chaque prise de parole a fait l’objet d’une observation et d’un retour individualisé pendant l’atelier.', 10);
  $pdf->para('Fait à Vigneux-sur-Seine, le ' . date_fr(now()) . '.', 10);
  $pdf->para('Abdou Fleur, Lead Performant', 10, true);
  return doc_save($pdf, 'attestation', 'Attestation de participation - ' . $nom . '.pdf', ['inscription_id' => $insc['id']]);
}

/* Invitation d'agenda (.ics) jointe aux courriels : même identifiant à chaque envoi, l'agenda se met à jour si le lieu change. */
function atelier_ics(array $s): array {
  $p = programme((int)$s['programme_id']);
  $f = fn(int $t) => gmdate('Ymd\THis\Z', $t);
  $esc = fn(string $x) => str_replace(["\\", "\r\n", "\n", ',', ';'], ["\\\\", '\\n', '\\n', '\\,', '\\;'], $x);
  $lieu = str_replace("\n", ', ', lieu_session($s));
  $desc = $p['titre'] . ' · ' . atelier_horaires($s) . '. Accueil un quart d’heure avant. Informations : ' . url('/sessions/' . $s['slug'] . '/');
  $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Lead Performant//Ateliers//FR\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\nBEGIN:VEVENT\r\n"
    . 'UID:atelier-' . (int)$s['id'] . "@leadperformant.com\r\nSEQUENCE:" . (atelier_lieu_connu($s) ? (int)(crc32((string)$s['lieu']) % 1000) + 1 : 0) . "\r\n"
    . 'DTSTAMP:' . $f(time()) . "\r\nDTSTART:" . $f(session_debut_ts($s)) . "\r\nDTEND:" . $f(atelier_fin_ts($s)) . "\r\n"
    . 'SUMMARY:' . $esc($p['titre'] . ' · Lead Performant') . "\r\nLOCATION:" . $esc($lieu) . "\r\nDESCRIPTION:" . $esc($desc) . "\r\n"
    . 'URL:' . url('/sessions/' . $s['slug'] . '/') . "\r\nORGANIZER;CN=Lead Performant:mailto:" . ORG['email'] . "\r\n"
    . "BEGIN:VALARM\r\nTRIGGER:-PT3H\r\nACTION:DISPLAY\r\nDESCRIPTION:" . $esc($p['titre']) . "\r\nEND:VALARM\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
  return ['nom' => 'Atelier Lead Performant.ics', 'type' => 'text/calendar; charset=UTF-8; method=PUBLISH', 'contenu' => $ics];
}

/* ---------- Courriels ---------- */

function atelier_bloc_pratique(array $s): string {
  $lieu = atelier_lieu_connu($s)
    ? nl2br(h((string)$s['lieu']))
    : h((string)param('atelier_lieu_attente', 'Paris · adresse précise communiquée aux participants')) . '<br><span style="color:#6B7280">L’adresse exacte vous sera adressée par courriel, avec votre convocation, au plus tard une semaine avant.</span>';
  $p = programme((int)$s['programme_id']);
  return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:6px 0 18px;border-left:3px solid #C9A227"><tr><td style="padding:2px 14px;font-size:14px;line-height:1.6">'
    . '<strong>' . h($p['titre']) . '</strong><br>' . h(ucfirst(date_fr($s['date_debut'], true))) . '<br>' . h(atelier_horaires($s)) . ' · accueil à partir de ' . h(heure_fr(date('H:i', session_debut_ts($s) - 900))) . '<br>' . $lieu . '</td></tr></table>';
}

function email_atelier_confirmation(array $insc, array $f): void {
  $s = session_get((int)$insc['session_id']); $p = programme((int)$s['programme_id']); $c = client((int)$insc['client_id']);
  $pieces = [doc_piece(doc_by_id((int)$f['doc_id'])), atelier_ics($s)];
  if (atelier_lieu_connu($s)) array_splice($pieces, 0, 0, [doc_piece(doc_convocation_atelier($insc, client_nom($c)))]);
  $fin = (string)$insc['retractation_fin'];
  $retract = ts($fin) >= session_debut_ts($s) - 60
    ? 'Vous avez demandé que l’atelier ait lieu avant la fin du délai légal de quatorze jours : vous pouvez néanmoins renoncer à votre inscription, avec remboursement intégral, jusqu’au début de l’atelier.'
    : 'Vous disposez de quatorze jours, jusqu’au ' . h(date_fr($fin)) . ' inclus, pour changer d’avis : votre règlement vous est alors intégralement remboursé.';
  $corps = p_('Bonjour ' . h($c['prenom'] ?: client_nom($c)) . ',')
    . p_('Votre règlement est bien reçu : votre place est confirmée. Nous serons heureux de vous accueillir.')
    . atelier_bloc_pratique($s)
    . p_('Vous trouverez ci-joint ' . (atelier_lieu_connu($s) ? 'votre convocation, ' : '') . 'votre facture et l’invitation à ajouter à votre agenda.')
    . p_('<strong>Pour préparer l’atelier.</strong> Si vous le souhaitez, préparez une prise de parole de deux minutes sur un sujet qui vous tient à cœur. Vous recevrez dans un instant l’accès à votre espace Lead Performant Académie, où se trouvent le travail préparatoire puis les supports de l’atelier.')
    . btn(acces_url((int)$insc['client_id']), 'Mon espace : facture et inscription')
    . p_('<span style="font-size:13px;color:#6B7280">' . $retract . ' <a href="' . h(url('/retractation/?t=' . $insc['token'])) . '" style="color:#6B7280">Renoncer à mon inscription</a>.</span>');
  mail_queue($c['email'], 'Votre place est confirmée · ' . $p['titre'] . ', ' . date_fr($s['date_debut'], true), email_wrap('Votre place est confirmée', $corps), $pieces, 'atelier-confirm-' . $insc['id']);
}

function email_atelier_lieu(array $insc, array $s, bool $changement): void {
  $c = client((int)$insc['client_id']); $p = programme((int)$s['programme_id']);
  $conv = doc_convocation_atelier($insc, client_nom($c));
  $titre = $changement ? 'Nouvelle adresse de l’atelier' : 'L’adresse de votre atelier';
  $corps = p_('Bonjour ' . h($c['prenom'] ?: client_nom($c)) . ',')
    . p_($changement ? 'Le lieu de l’atelier a changé. Voici la nouvelle adresse :' : 'Le lieu de l’atelier est arrêté. Voici toutes les informations pratiques :')
    . atelier_bloc_pratique($s) . p_('Votre convocation et l’invitation d’agenda mise à jour sont jointes.');
  mail_queue($c['email'], $titre . ' · ' . $p['titre'], email_wrap($titre, $corps), [doc_piece($conv), atelier_ics($s)], 'atelier-lieu-' . $insc['id'] . '-' . substr(md5((string)$s['lieu']), 0, 10));
}

function email_atelier_rappel(array $insc, array $s, int $j): void {
  $c = client((int)$insc['client_id']); $p = programme((int)$s['programme_id']);
  $titre = $j === 1 ? 'Rendez-vous demain' : 'Votre atelier approche';
  $intro = $j === 1 ? 'Nous nous retrouvons demain. Voici les informations pratiques :' : 'Votre atelier a lieu dans une semaine. Voici les informations pratiques :';
  $prep = $j === 1 ? 'Arrivez un quart d’heure avant le début : nous commençons à l’heure. En cas d’imprévu, prévenez-nous au ' . h(ORG['tel']) . '.'
    : 'Si vous le souhaitez, préparez dès maintenant une prise de parole de deux minutes sur un sujet qui vous tient à cœur. Le travail préparatoire vous attend dans votre espace.';
  mail_queue($c['email'], ($j === 1 ? 'Demain, ' . atelier_heure((string)$s['heure_debut']) : 'Dans une semaine') . ' · ' . $p['titre'],
    email_wrap($titre, p_('Bonjour ' . h($c['prenom'] ?: client_nom($c)) . ',') . p_($intro) . atelier_bloc_pratique($s) . p_($prep) . btn(url('/academie/'), 'Mon espace Académie')),
    $j === 7 ? [atelier_ics($s)] : [], 'atelier-rappel-j' . $j . '-' . $insc['id']);
}

function email_atelier_retractation(array $insc, array $r): void {
  $c = client((int)$insc['client_id']); $s = session_get((int)$insc['session_id']);
  mail_queue($c['email'], 'Votre renonciation est enregistrée', email_wrap('Votre renonciation est enregistrée',
    p_('Bonjour ' . h($c['prenom'] ?: client_nom($c)) . ',') . p_('Nous vous confirmons l’annulation de votre inscription :') . bloc_session_html($s)
    . p_($r['carte'] > 0 ? 'Votre règlement de ' . h(eur($r['carte'])) . ' vous est remboursé sur la carte utilisée ; il apparaît sur votre compte sous cinq à dix jours selon votre banque. L’avoir correspondant est disponible dans votre espace.' : 'Aucun montant n’a été prélevé.')
    . p_('Nous serions heureux de vous accueillir à une prochaine date.') . btn(url('/calendrier/'), 'Voir les prochaines dates')), [], 'atelier-retract-' . $insc['id']);
  admin_notifier('Renonciation à un atelier', p_(h(client_nom($c)) . ' · remboursement de ' . h(eur((int)$r['carte']))) . bloc_session_html($s));
}

/* Rétractation d'un atelier : remboursement intégral par Stripe, avoir, place remise en jeu. */
function atelier_retracter(array $insc): array {
  if (!in_array($insc['statut'], ['confirmee', 'soldee'], true) || !$insc['retractation_fin'] || ts((string)$insc['retractation_fin']) < time())
    throw new DomainException('Le délai de rétractation de cette inscription est arrivé à son terme.');
  $r = rembourser_inscription($insc, 'Rétractation');
  db_update('inscriptions', (int)$insc['id'], ['statut' => 'retractee', 'motif' => 'rétractation', 'updated_at' => now()]);
  journal('client', 'retractation_atelier', 'inscription:' . $insc['id'], eur((int)$r['carte']));
  email_atelier_retractation(inscription((int)$insc['id']), $r);
  academie_apres((int)$insc['id']);
  liberer_place((int)$insc['session_id']);
  return $r;
}

/* Pré-inscription « être prévenu(e) en priorité » tant que le paiement en ligne n'est pas ouvert. */
function atelier_priorite_ajouter(int $sid, array $d): void {
  if (db_val("SELECT id FROM attente WHERE session_id=? AND email=? AND statut IN ('attente','invitee')", [$sid, $d['email']])) return;
  db_insert('attente', ['session_id' => $sid, 'email' => $d['email'], 'prenom' => $d['prenom'], 'nom' => $d['nom'], 'telephone' => $d['telephone'] ?? '',
    'statut' => 'attente', 'token' => token(20), 'created_at' => now()]);
  $s = session_get($sid);
  mail_queue($d['email'], 'Vous serez prévenu(e) en priorité', email_wrap('Votre demande est enregistrée', p_('Bonjour ' . h($d['prenom']) . ',')
    . p_('Votre intérêt pour l’atelier suivant est bien noté :') . atelier_bloc_pratique($s)
    . p_('Vous recevrez un courriel dès l’ouverture des inscriptions en ligne, avant toute communication publique.')), [], 'atelier-prio-' . $sid . '-' . md5($d['email']));
}

/* ---------- Tâches planifiées propres aux ateliers ---------- */
function atelier_taches(): array {
  $log = []; $n = now();
  foreach (db_all("SELECT s.* FROM sessions s JOIN programmes p ON p.id=s.programme_id WHERE p.format='atelier' AND s.etat IN ('ouverte','fermee') AND s.date_fin >= ?", [date('Y-m-d', time() - 86400)]) as $s) {
    $sid = (int)$s['id'];
    $confirmes = db_all("SELECT * FROM inscriptions WHERE session_id=? AND type='particulier' AND statut IN ('confirmee','soldee')", [$sid]);
    $j = jours_avant($s);

    // Ouverture du paiement en ligne : les personnes inscrites « en priorité » sont prévenues une fois.
    if (paiement_actif() && $s['etat'] === 'ouverte' && atelier_ouvert($s) && session_view($s)['restantes'] > 0) {
      foreach (db_all("SELECT * FROM attente WHERE session_id=? AND statut='attente' AND invite_at IS NULL", [$sid]) as $a) {
        mail_queue($a['email'], 'Les inscriptions sont ouvertes · ' . programme((int)$s['programme_id'])['titre'], email_wrap('Les inscriptions sont ouvertes',
          p_('Bonjour ' . h($a['prenom']) . ',') . p_('Comme promis, vous êtes parmi les premiers informés : les inscriptions à l’atelier sont ouvertes.') . atelier_bloc_pratique($s)
          . p_('Les places sont limitées à ' . (int)$s['capacite'] . ' participants.') . btn(url('/sessions/' . $s['slug'] . '/'), 'Réserver ma place')), [], 'atelier-ouverture-' . $a['id']);
        db_update('attente', (int)$a['id'], ['statut' => 'prevenu', 'invite_at' => $n]);
        $log[] = 'atelier : ouverture annoncée à ' . $a['email'];
      }
    }

    // Lieu : envoi de l'adresse et de la convocation dès qu'elle est saisie, puis à chaque changement.
    if (atelier_lieu_connu($s) && session_debut_ts($s) > time()) {
      $empreinte = md5((string)$s['lieu']); $deja = (string)param('atelier_lieu_' . $sid, '');
      if ($deja !== $empreinte) {
        foreach ($confirmes as $i) email_atelier_lieu($i, $s, $deja !== '');
        param_set('atelier_lieu_' . $sid, $empreinte);
        $log[] = 'atelier ' . $sid . ' : lieu communiqué à ' . count($confirmes) . ' participant(s)';
      }
    } elseif ($j >= 0 && $j <= 8 && !atelier_lieu_connu($s)) {
      mail_queue((string)cfg('mail.admin'), '[Plateforme] Lieu de l’atelier à renseigner', email_wrap('Lieu à renseigner', bloc_session_html($s)
        . p_('L’atelier a lieu dans ' . $j . ' jour(s) et son adresse n’est pas encore saisie. Dès que vous l’enregistrez, les participants reçoivent automatiquement l’adresse et leur convocation.')
        . btn(url('/gestion/?v=session&id=' . $sid), 'Saisir le lieu')), [], 'atelier-lieu-manquant-' . $sid . '-' . date('Y-m-d'));
    }

    // Rappels : une semaine avant et la veille.
    foreach ([7, 1] as $jr) if ($j === $jr) foreach ($confirmes as $i) email_atelier_rappel($i, $s, $jr);

    // Liste d'émargement imprimable le matin de l'atelier, adressée à l'animateur.
    if ($j === 0 && date('H') >= '07') {
      $l = implode('', array_map(fn($i) => '<li>' . h(client_nom(client((int)$i['client_id']))) . ' · ' . h(client((int)$i['client_id'])['telephone'] ?? '') . '</li>', $confirmes));
      mail_queue((string)cfg('mail.admin'), '[Plateforme] Atelier du jour · ' . count($confirmes) . ' participant(s)', email_wrap('Atelier du jour', bloc_session_html($s)
        . '<ol style="margin:0 0 14px;padding-left:20px">' . ($l ?: '<li>Aucun participant confirmé.</li>') . '</ol>'
        . p_('Après l’atelier, cochez les présences dans le tableau de bord : les attestations de participation partent en un clic.') . btn(url('/gestion/?v=session&id=' . $sid . '#emargement'), 'Émargement')), [], 'atelier-jour-' . $sid);
    }
  }
  // Échéances d'atelier restées ouvertes après l'expiration de la réservation.
  db_exec("UPDATE echeances SET statut='annulee' WHERE statut='attendue' AND expire_at < ? AND inscription_id IN (SELECT id FROM inscriptions WHERE statut='expiree')", [$n]);
  return $log;
}

/* ---------- Programme et dates (installation du 26/11/2026) ---------- */
function atelier_seed(): void {
  if (!db_val("SELECT id FROM programmes WHERE slug='atelier-eloquence'")) {
    $formateur = (string)(db_val("SELECT formateur FROM programmes WHERE slug='eloquence-elite'") ?: 'Abdou Fleur, fondateur de Lead Performant.');
    db_insert('programmes', ['slug' => 'atelier-eloquence', 'numero' => 'AT', 'titre' => 'Atelier d’éloquence', 'format' => 'atelier',
      'sous_titre' => 'Trois heures pour prendre la parole avec assurance, structurer son propos et marquer son auditoire.',
      'duree_jours' => 1, 'duree_heures' => 3,
      'public_vise' => 'Toute personne qui souhaite gagner en aisance à l’oral : professionnels, cadres, entrepreneurs, étudiants, personnes en reconversion.',
      'prerequis' => 'Aucun prérequis, aucun niveau attendu.',
      'objectifs' => "Poser sa voix, son regard et sa posture pour s'exprimer avec assurance devant un groupe.\nStructurer une intervention courte en trois temps, de l'accroche à la conclusion.\nRépondre avec clarté à une question inattendue.\nRepartir avec un retour personnalisé et trois axes de progrès.",
      'programme' => "Ancrage et présence : Respiration, voix, posture et regard ; exercices collectifs pour apprivoiser le trac.\nStructurer pour convaincre : La méthode en trois temps, l'accroche, l'argument, la chute.\nPrendre la parole : Une intervention de deux minutes devant le groupe, suivie d'un retour précis et bienveillant.\nImproviser et conclure : Questions surprises, répartie, synthèse et plan de progrès individuel.",
      'evaluation' => 'Observation de chaque prise de parole à l’aide d’une grille, retour individualisé pendant l’atelier, questionnaire de satisfaction le lendemain et à trente jours, attestation de participation.',
      'formateur' => $formateur, 'prix_particulier' => 4000, 'fiche_url' => '', 'actif' => 1]);
  }
  $pid = (int)db_val("SELECT id FROM programmes WHERE slug='atelier-eloquence'");
  foreach (['2027-01-23', '2027-03-20'] as $d) {
    $slug = 'atelier-eloquence-' . $d;
    if (db_val('SELECT id FROM sessions WHERE slug=?', [$slug])) continue;
    db_insert('sessions', ['programme_id' => $pid, 'slug' => $slug, 'date_debut' => $d, 'date_fin' => $d, 'heure_debut' => '15:00', 'heure_fin' => '18:00',
      'modalite' => 'presentiel', 'lieu' => '', 'lien_visio' => '', 'capacite' => 15, 'seuil' => 7, 'prix_particulier' => 0, 'etat' => 'ouverte', 'maintenue' => 0, 'created_at' => now()]);
  }
  foreach ([['atelier_cloture_heures', '24'], ['atelier_lieu_attente', 'Paris · adresse précise communiquée aux participants']] as [$k, $v])
    if (db_val('SELECT k FROM parametres WHERE k=?', [$k]) === null) db_exec('INSERT INTO parametres(k,v) VALUES(?,?)', [$k, $v]);
}
