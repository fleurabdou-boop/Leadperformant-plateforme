<?php
/* Lead Performant Académie : publication de l'espace apprenant privé (lots 1 à 3).
   Appel : /_plateforme_src/publier-academie.php?k=<jeton>&mode=verif|appliquer|restaurer
   Le jeton n'est pas dans le dépôt : seule son empreinte SHA-256 y figure.
   « verif » ne modifie rien. « appliquer » sauvegarde d'abord chaque fichier remplacé (zip hors du dossier public),
   puis copie les fichiers ; il s'arrête si un fichier en ligne a changé depuis la préparation (13 novembre 2026).
   Il crée ensuite le dossier protégé des ressources, exclut /academie/ des moteurs de recherche, complète la politique
   de confidentialité et lance la montée de version de la base (tables de l'Académie).
   « restaurer » remet en place la dernière sauvegarde Académie et retire les fichiers ajoutés. Les tables ajoutées restent, inertes. */
declare(strict_types=1);
const JETON_SHA256 = '5c6bfb94b4848b6bcde59f839a5f234217a1d5bde57f4cc50dbe907005815583';
const FICHIERS = [
  "_lp/bootstrap.php" => "0b4803778da66bf0d37227e11b314913c20be9b5b8cda80903741b00fb94f2be",
  "_lp/db.php" => "e9217eb4337fd37c0501a2a9b9b7046595829a78fa365ca5ee91d7c7f4c162f4",
  "_lp/domain.php" => "28a87eee3ba6b40f3abcf19a8373fdd3712f78d29d98cbcf6c563fd7d7806edf",
  "_lp/taches.php" => "b521e7ca643c7d75a8d2455b2a08635cf8eb5ea282b2b9530bad9d7b8987c819",
  "gestion/_admin.php" => "25ab66622e428aef0580ee6336cdcca8b21c5533ee7e6c9c5faea6eb51024c66",
  "gestion/index.php" => "8b71af08f6985990a3667e12ebde07dac135592f4bc8a90f0fb0696253874b37",
  "mon-acces/index.php" => "71496ea4faf2259bb6664f8834f5117d409387534860c399be5738807be93322",
  "cgv/index.php" => "5fe95f58e97cae83a504915c653cd12114ddde6bc03e4267daa84c3637866368",
  "reglement-interieur/index.php" => "e35018be170525f76a28eb9931a476579731d19987cd556f0fc001835633b95a",
  "_lp/academie.php" => null,
  "academie/index.php" => null,
  "academie/formation/index.php" => null,
  "academie/ressource/index.php" => null,
  "gestion/academie.php" => null,
];
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
if (!hash_equals(JETON_SHA256, hash('sha256', (string)($_GET['k'] ?? '')))) { http_response_code(404); echo "Introuvable.\n"; exit; }
@set_time_limit(300);
$SRC = __DIR__;
$DST = dirname(__DIR__);
$SAUV = dirname($DST) . '/sauvegardes-lp';
$mode = (string)($_GET['mode'] ?? 'verif');
function empreinte(string $f): string { return hash('sha256', rtrim((string)file_get_contents($f), "\n")); }
echo "Académie Lead Performant — mode $mode — " . date('Y-m-d H:i:s') . "\n";

if ($mode === 'restaurer') {
  $zips = glob($SAUV . '/academie-*.zip') ?: [];
  if (!$zips) { echo "ERREUR  aucune sauvegarde de l’Académie.\n"; exit; }
  sort($zips); $zipf = end($zips);
  $z = new ZipArchive(); if ($z->open($zipf) !== true) { echo "ERREUR  sauvegarde illisible.\n"; exit; }
  $dans = [];
  for ($i = 0; $i < $z->numFiles; $i++) { $n = $z->getNameIndex($i); $dans[$n] = true; file_put_contents($DST . '/' . $n . '.tmp-lp', $z->getFromIndex($i)); rename($DST . '/' . $n . '.tmp-lp', $DST . '/' . $n); echo "OK      restauré $n\n"; }
  foreach (FICHIERS as $rel => $att) if ($att === null && !isset($dans[$rel]) && is_file($DST . '/' . $rel)) { unlink($DST . '/' . $rel); echo "OK      retiré $rel (fichier ajouté par l’Académie)\n"; }
  echo "Terminé : " . basename($zipf) . "\n"; exit;
}

$conflits = []; $deja = 0;
foreach (FICHIERS as $rel => $att) {
  $src = $SRC . '/' . $rel; $cible = $DST . '/' . $rel;
  if (!is_file($src)) { echo "ERREUR  source absente : $rel\n"; exit; }
  $etat = is_file($cible) ? empreinte($cible) : null;
  if ($etat !== null && $etat === empreinte($src)) { $deja++; echo "        déjà à jour : $rel\n"; continue; }
  if ($etat !== $att) { $conflits[] = $rel; echo "ATTENTION modifié en ligne depuis la préparation : $rel\n"; continue; }
  echo "        à publier : $rel\n";
}
if ($mode === 'verif') { echo ($conflits ? "Conflits : " . count($conflits) : "Aucun conflit") . " ; déjà à jour : $deja\n"; exit; }
if ($mode !== 'appliquer') { echo "ERREUR  mode inconnu.\n"; exit; }
if ($conflits && ($_GET['force'] ?? '') !== '1') { echo "Publication interrompue : rien n'a été modifié.\n"; exit; }

if (!is_dir($SAUV) && !@mkdir($SAUV, 0750, true)) { echo "ERREUR  dossier de sauvegarde impossible.\n"; exit; }
$zipf = $SAUV . '/academie-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.zip';
$z = new ZipArchive();
if ($z->open($zipf, ZipArchive::CREATE | ZipArchive::EXCL) !== true) { echo "ERREUR  sauvegarde impossible.\n"; exit; }
$n = 0;
foreach (FICHIERS as $rel => $att) if (is_file($DST . '/' . $rel)) { $z->addFile($DST . '/' . $rel, $rel); $n++; }
$z->close();
$zz = new ZipArchive(); if ($zz->open($zipf) !== true || $zz->numFiles !== $n) { echo "ERREUR  sauvegarde incomplète : rien n'a été modifié.\n"; exit; } $zz->close();
echo "OK      sauvegarde de $n fichiers : " . $zipf . "\n";
foreach (FICHIERS as $rel => $att) {
  $src = $SRC . '/' . $rel; $cible = $DST . '/' . $rel;
  if (!is_dir(dirname($cible))) @mkdir(dirname($cible), 0755, true);
  if (!copy($src, $cible . '.tmp-lp') || !rename($cible . '.tmp-lp', $cible)) { echo "ERREUR  copie impossible : $rel (restaurer avec mode=restaurer)\n"; exit; }
  echo "OK      publié $rel\n";
}

/* ---------- Compléments ---------- */
$dossier = $DST . '/_lp/storage/academie';
if (is_dir($dossier) || @mkdir($dossier, 0750, true)) echo "OK      dossier protégé des ressources : _lp/storage/academie\n"; else echo "ATTENTION dossier des ressources à créer : _lp/storage/academie\n";
$rb = is_file($DST . '/robots.txt') ? (string)file_get_contents($DST . '/robots.txt') : '';
if ($rb !== '' && !str_contains($rb, '/academie/')) {
  $rb2 = preg_replace('~(User-agent:\s*\*\s*\n)~i', "$1Disallow: /academie/\n", $rb, 1);
  if ($rb2 !== $rb && file_put_contents($DST . '/robots.txt', $rb2) !== false) echo "OK      robots.txt : /academie/ exclu de l’indexation\n"; else echo "ATTENTION robots.txt : ajouter « Disallow: /academie/ » à la main\n";
} else echo "        robots.txt : déjà à jour\n";
$cf = $DST . '/confidentialite/index.html'; $h = is_file($cf) ? (string)file_get_contents($cf) : '';
if ($h !== '' && !str_contains($h, 'id="lp-academie"')) {
  $sec = '<h2 id="lp-academie">4 quater. Espace de formation en ligne (Lead Performant Académie)</h2><ul>'
    . '<li>Données traitées : adresse électronique et nom du participant, formation suivie, dates d’ouverture et de fin d’accès, date des connexions, documents et enregistrements consultés.</li>'
    . '<li>Finalités : vous donner accès aux contenus de votre formation pendant la durée prévue, sécuriser cet accès et assurer le suivi pédagogique (savoir quels contenus ont été consultés afin de vous accompagner et de documenter la formation).</li>'
    . '<li>Base légale : exécution du contrat de formation ; obligations de la formation professionnelle pour le suivi pédagogique.</li>'
    . '<li>Connexion : elle se fait par un lien personnel envoyé par courriel, à usage unique. Un cookie strictement nécessaire garde votre appareil reconnu au plus trente jours ; il ne sert à aucune autre fin et se supprime en vous déconnectant.</li>'
    . '<li>Enregistrements de séances : lorsqu’une séance est enregistrée, l’enregistrement n’est visible que des participants de la session, pendant leur durée d’accès. Vous pouvez demander à ne pas apparaître à l’image ou à ce que votre intervention ne soit pas conservée.</li>'
    . '<li>Conservation : les liens et sessions de connexion échus sont effacés après trente jours ; le suivi des consultations est effacé un an après la fin de votre accès.</li></ul>';
  $p = strpos($h, 'id="lp-inscriptions"'); $q = $p !== false ? strpos($h, '<h2', $p + 20) : false;
  if ($q !== false && file_put_contents($cf, substr($h, 0, $q) . $sec . substr($h, $q)) !== false) echo "OK      politique de confidentialité : section Académie ajoutée\n";
  else echo "ATTENTION politique de confidentialité : section Académie à ajouter à la main (repère introuvable)\n";
} else echo "        politique de confidentialité : déjà à jour\n";
try {
  require $DST . '/_lp/bootstrap.php';
  echo "OK      base de données : version " . db_val("SELECT v FROM meta WHERE k='schema'") . ", " . count(db_all("SELECT k FROM parametres WHERE k LIKE 'academie_%'")) . " réglage(s) Académie\n";
} catch (Throwable $e) { echo "ERREUR  montée de version : " . $e->getMessage() . " (restaurer avec mode=restaurer)\n"; exit; }
echo "Terminé. Vérifiez /academie/ et l’onglet Académie de /gestion/.\n";
