<?php
/* Lead Performant — réception des demandes (formulaire Contact, parcours Parole d'Impact, Boussole relationnelle).
   Envoie la demande au cabinet et un accusé de réception au demandeur.
   Réponse JSON : {"ok":true} ou {"ok":false,"error":"…"} */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$DESTINATAIRE = 'leadperformant@gmail.com';
$EXPEDITEUR   = 'site@leadperformant.com';    // adresse du domaine, déjà utilisée par l'ancien formulaire

function fin($ok, $err = '') { echo json_encode($ok ? ['ok' => true] : ['ok' => false, 'error' => $err]); exit; }
function champ($k, $max = 4000) {
  $v = isset($_POST[$k]) ? (string)$_POST[$k] : '';
  $v = trim(str_replace(["\r\n", "\r"], "\n", $v));
  return mb_substr($v, 0, $max, 'UTF-8');
}
function ligne($s) { return preg_replace('/[\r\n]+/', ' ', $s); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); fin(false, 'methode'); }

/* Pot de miel anti-robots : le champ caché doit rester vide */
if (champ('site_web') !== '') fin(true);

/* Protections anti-abus : origine du site, jeton signé (robots qui postent directement), limites d'envoi par adresse IP. */
require __DIR__ . '/_garde.php';
if (!garde_origine_ok()) { http_response_code(403); fin(false, 'origine'); }
if (!garde_jeton_ok(champ('jeton', 80))) { http_response_code(403); fin(false, 'jeton'); }
$ip = $_SERVER['REMOTE_ADDR'] ?? '0';
$verrou = sys_get_temp_dir() . '/lp_' . md5($ip);
if (is_file($verrou) && time() - filemtime($verrou) < 30) { http_response_code(429); fin(false, 'trop-rapide'); }
@touch($verrou);
if (garde_compteur('ip:' . $ip, 3600) > 6 || garde_compteur('ip-jour:' . $ip, 86400) > 15) { http_response_code(429); fin(false, 'limite'); }

$typeBrut = champ('type', 60);
$nom     = ligne(champ('nom', 120));
if ($typeBrut === 'boussole' && $nom === '') $nom = 'Répondant Boussole relationnelle';
$email   = ligne(champ('email', 160));
$message = champ('message', 6000);
if ($nom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || champ('consentement') !== 'oui') { http_response_code(422); fin(false, 'champs'); }
/* Un message truffé de liens est un pourriel : il est écarté sans prévenir le robot. */
if (preg_match_all('~https?://|www\.~i', $message . ' ' . $nom) > 3) fin(true);
/* Les accusés de réception ne partent qu'une fois par jour au plus vers une même adresse, sans jamais recopier de lien. */
$arPermis = garde_compteur('ar:' . strtolower($email), 86400) <= 2 && garde_compteur('ar-global', 86400) <= 120;
$recopie = !preg_match('~https?://|www\.|<a\s~i', $message);

$type = $typeBrut === 'boussole' ? 'Boussole relationnelle' : ($typeBrut === 'parcours-parole-d-impact' ? 'Parcours Parole d\'Impact' : ($typeBrut === 'diagnostic' ? 'Diagnostic d\'aisance orale' : ($typeBrut === 'programme' ? 'Fiche programme' : 'Formulaire de contact')));
$lignes = [
  'Origine'        => $type,
  'Nom'            => $nom,
  'Courriel'       => $email,
  'Téléphone'      => ligne(champ('telephone', 40)),
  'Fonction'       => ligne(champ('fonction', 80)),
  'Organisation'   => ligne(champ('organisation', 160)),
  'Profil'         => ligne(champ('profil', 120)),
  'Besoin'         => ligne(champ('besoin', 120)),
  'Programme'      => ligne(champ('programme', 160)),
  'Disponibilités' => ligne(champ('disponibilites', 120)),
];
$corps = "Nouvelle demande reçue sur leadperformant.com\n\n";
foreach ($lignes as $k => $v) { if ($v !== '') $corps .= str_pad($k, 16) . ': ' . $v . "\n"; }
$corps .= "\nMessage\n-------\n" . $message . "\n\nReçu le " . date('d/m/Y à H:i') . "\n";

$enc = function ($s) { return '=?UTF-8?B?' . base64_encode($s) . '?='; };
$entetes = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n"
         . "From: " . $enc('Site Lead Performant') . " <$EXPEDITEUR>\r\nReply-To: " . $enc($nom) . " <$email>\r\n";

$sujet = $enc('Nouvelle demande · ' . $type . ' · ' . $nom);
$envoye = mail($DESTINATAIRE, $sujet, $corps, $entetes, '-f' . $EXPEDITEUR);
if (!$envoye) { http_response_code(500); fin(false, 'envoi'); }

/* Accusé de réception */
if (!$arPermis) fin(true);
$prenom = explode(' ', $nom)[0];
if (!$recopie && in_array($typeBrut, ['boussole', 'diagnostic'], true)) $typeBrut = 'contact';
if ($typeBrut === 'boussole') {
  $ar = "Bonjour,\n\nVoici la copie de votre premier diagnostic, réalisé avec la Boussole relationnelle (version courte) sur leadperformant.com.\n\n"
      . $message . "\n\n"
      . "Ce premier diagnostic est indicatif. Il ne remplace ni l'évaluation réglementaire des risques psychosociaux, ni le DUERP, ni une enquête administrative ou disciplinaire.\n\n"
      . "Pour en parler en toute confidentialité : répondez simplement à ce message, ou appelez le 06 62 57 92 74.\n\n"
      . "Bien cordialement,\n\nAbdou Fleur\nLead Performant\nMédiation et gestion des conflits\nwww.leadperformant.com\n";
  $entetesAR = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n"
             . "From: " . $enc('Lead Performant') . " <$EXPEDITEUR>\r\nReply-To: $DESTINATAIRE\r\n";
  @mail($email, $enc('Votre premier diagnostic · Boussole relationnelle · Lead Performant'), $ar, $entetesAR, '-f' . $EXPEDITEUR);
  fin(true);
}
if ($typeBrut === 'diagnostic') {
  $ar = "Bonjour $prenom,\n\nVoici la restitution de votre diagnostic d'aisance orale, réalisé sur leadperformant.com.\n\n"
      . $message . "\n\n"
      . "Ce diagnostic traduit vos propres réponses : il oriente votre travail, il ne mesure pas votre éloquence.\n\n"
      . "Pour en parler trente minutes, sans engagement : répondez simplement à ce message, ou appelez le 06 62 57 92 74.\n\n"
      . "Bien cordialement,\n\nAbdou Fleur\nLead Performant\nInfluence et leadership\nwww.leadperformant.com\n";
  $entetesAR = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n"
             . "From: " . $enc('Lead Performant') . " <$EXPEDITEUR>\r\nReply-To: $DESTINATAIRE\r\n";
  @mail($email, $enc('Votre diagnostic d\'aisance orale · Lead Performant'), $ar, $entetesAR, '-f' . $EXPEDITEUR);
  fin(true);
}
$ar = "Bonjour $prenom,\n\nNous avons bien reçu votre demande et vous en remercions.\n\n"
    . "Nous vous répondons sous deux jours ouvrés pour convenir d'un premier échange de trente minutes, gratuit et sans engagement. Votre demande est traitée en toute confidentialité.\n\n"
    . "Pour toute précision, vous pouvez répondre directement à ce message ou nous appeler au 06 62 57 92 74.\n\n"
    . "Bien cordialement,\n\nLead Performant\nParler pour convaincre. Dialoguer pour apaiser.\nwww.leadperformant.com\n";
$entetesAR = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n"
           . "From: " . $enc('Lead Performant') . " <$EXPEDITEUR>\r\nReply-To: $DESTINATAIRE\r\n";
@mail($email, $enc('Votre demande a bien été reçue · Lead Performant'), $ar, $entetesAR, '-f' . $EXPEDITEUR);

fin(true);