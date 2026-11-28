<?php
require dirname(__DIR__) . '/_lp/bootstrap.php';
header('X-Robots-Tag: noindex');
$i = inscription_by_token(get('t', 64));
if (!$i || $i['type'] !== 'particulier') page_message('Lien invalide', '<p>Ce lien de rétractation n’est pas valide.</p>');
$s = session_get((int)$i['session_id']); $p = programme((int)$s['programme_id']);
if (est_atelier_prog($p)) {
  if ($i['statut'] === 'retractee') page_message('Renonciation déjà enregistrée', '<p>Votre renonciation a bien été prise en compte et votre règlement remboursé.</p>');
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check() && post('confirme') === 'oui') {
    try { atelier_retracter($i); mail_flush(); page_message('Renonciation enregistrée', '<p>Votre inscription à « ' . h($p['titre']) . ' » est annulée. Votre règlement vous est intégralement remboursé sur la carte utilisée ; une confirmation vous est envoyée par courriel.</p>'); }
    catch (DomainException $e) { page_message('Renonciation impossible', '<p>' . h($e->getMessage()) . '</p><p>Vous pouvez demander le report de votre place ou vous faire remplacer : ' . h(ORG['email']) . ' ou ' . h(ORG['tel']) . '.</p>'); }
    catch (Throwable $e) { log_error('Rétractation atelier : ' . $e->getMessage()); page_message('Remboursement momentanément indisponible', '<p>Votre demande n’a pas pu être traitée automatiquement. Écrivez-nous à ' . h(ORG['email']) . ' : elle sera prise en compte à la date de ce jour.</p>'); }
  }
  if (!in_array($i['statut'], ['confirmee', 'soldee'], true) || !$i['retractation_fin'] || ts((string)$i['retractation_fin']) < time())
    page_message('Délai échu', '<p>Le délai de rétractation de cette inscription est arrivé à son terme. Vous pouvez toutefois reporter votre place sur une autre date ou vous faire remplacer, jusqu’à soixante-douze heures avant l’atelier : écrivez à ' . h(ORG['email']) . '.</p>');
  page_message('Renoncer à votre inscription', '<p>Vous êtes sur le point de renoncer à votre place à <strong>' . h($p['titre']) . '</strong>, ' . h(date_fr($s['date_debut'], true)) . '. Votre règlement vous sera intégralement remboursé. Cette démarche ne nécessite aucun motif.</p>'
    . '<form method="post">' . csrf_field() . '<input type="hidden" name="confirme" value="oui"><button class="pf-btn" type="submit">Je confirme et demande le remboursement</button></form>');
}
if ($i['statut'] === 'retractee') page_message('Rétractation déjà enregistrée', '<p>Votre rétractation a bien été prise en compte. Aucun paiement ne vous sera demandé.</p>');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check() && post('confirme') === 'oui') {
  try { retracter($i); mail_flush(); page_message('Rétractation enregistrée', '<p>Votre inscription à « ' . h($p['titre']) . ' » est annulée, sans frais. Une confirmation vous est envoyée par courriel.</p>'); }
  catch (DomainException $e) { page_message('Rétractation impossible', '<p>' . h($e->getMessage()) . '</p><p>Pour toute question : ' . h(ORG['email']) . ' ou ' . h(ORG['tel']) . '.</p>'); }
}
if ($i['statut'] !== 'retractation' || ts((string)$i['retractation_fin']) < time()) page_message('Délai échu', '<p>Le délai de rétractation de cette inscription est arrivé à son terme. Pour toute demande, écrivez à ' . h(ORG['email']) . '.</p>');
page_message('Confirmer votre rétractation', '<p>Vous êtes sur le point de renoncer à votre inscription à <strong>' . h($p['titre']) . '</strong>, ' . h(periode_fr($s['date_debut'], $s['date_fin'])) . '. Cette démarche est gratuite et ne nécessite aucun motif.</p>'
  . '<form method="post">' . csrf_field() . '<input type="hidden" name="confirme" value="oui"><button class="pf-btn" type="submit">Je confirme ma rétractation</button></form>');
