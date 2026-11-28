<?php
/* Lead Performant — interface de l'espace de publication (réponses JSON) */
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
lp_session();

function out($data, $code = 200) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function fail($msg, $code = 400) { out(['ok' => false, 'error' => $msg], $code); }
function p($k, $max = 20000) { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max, 'UTF-8'); }
function need_admin() { if (!lp_is_admin()) fail('Votre session a expiré. Reconnectez-vous depuis le tableau de bord.', 401); }
function need_csrf() { if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF'] ?? '')) fail('Jeton de sécurité invalide. Rechargez la page.', 403); }
function csrf() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function configured() { return true; }
function ip() { return $_SERVER['REMOTE_ADDR'] ?? '0'; }
function strong($pw) { return mb_strlen($pw) >= 10; }

function slugify($s) {
  $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
  $s = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $s));
  return trim(substr($s, 0, 80), '-') ?: 'article';
}
function valid_date($s) {
  $d = DateTime::createFromFormat('Y-m-d\TH:i', $s);
  return $d ? $d->format('Y-m-d\TH:i') : null;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $action !== 'status') fail('Méthode non autorisée.', 405);

switch ($action) {

case 'status':
  out(['ok' => true, 'configured' => true, 'logged' => lp_is_admin(), 'csrf' => csrf(), 'now' => lp_now(), 'connexion' => '/gestion/?suite=admin']);

case 'logout':
  $_SESSION = []; session_destroy(); out(['ok' => true]);

case 'setup_request': case 'setup': case 'login': case 'forgot': case 'reset':
  fail('La connexion se fait désormais depuis le tableau de bord : /gestion/', 410);

case 'list':
  need_admin(); out(['ok' => true, 'data' => lp_load(), 'now' => lp_now()]);

case 'save':
  need_admin(); need_csrf();
  $type = p('type', 20) === 'article' ? 'articles' : 'interventions';
  $item = json_decode(p('item', 200000), true);
  if (!is_array($item)) fail('Données illisibles.');
  $d = lp_load(); $list = $d[$type];
  $id = (string)($item['id'] ?? ''); $idx = null;
  foreach ($list as $i => $x) if ($x['id'] === $id) $idx = $i;
  $old = $idx !== null ? $list[$idx] : [];
  $titre = trim((string)($item['titre'] ?? ''));
  if ($titre === '') fail('Le titre est obligatoire.');
  $statut = ($item['statut'] ?? '') === 'publie' ? 'publie' : 'brouillon';
  $pub = valid_date((string)($item['publication'] ?? '')) ?: lp_now();
  $txt = function ($k, $max = 600) use ($item) { return mb_substr(trim((string)($item[$k] ?? '')), 0, $max, 'UTF-8'); };
  if ($type === 'articles') {
    $slug = slugify($txt('slug', 120) ?: $titre); $base = $slug; $n = 2;
    $taken = function ($s) use ($list, $id) { foreach ($list as $x) if ($x['slug'] === $s && $x['id'] !== $id) return true; return false; };
    while ($taken($slug)) $slug = $base . '-' . $n++;
    $corps = $txt('corps', 60000);
    $mots = str_word_count(strip_tags($corps . ' ' . $txt('chapo', 2000)));
    $new = array_merge($old, [
      'id' => $id ?: 'art-' . bin2hex(random_bytes(5)), 'slug' => $slug, 'titre' => mb_substr($titre, 0, 200), 'categorie' => $txt('categorie', 80),
      'chapo' => $txt('chapo', 2000), 'resume' => $txt('resume', 400), 'corps' => $corps, 'image' => $txt('image', 600),
      'video' => lp_yt_id($item['video'] ?? ''), 'lecture' => max(1, (int)ceil($mots / 200)) . ' min', 'programme' => $txt('programme', 80),
      'statut' => $statut, 'publication' => $pub, 'maj' => date('c'),
    ]);
  } else {
    $yt = lp_yt_id($item['youtube'] ?? '');
    $vignette = $old['vignette'] ?? '';
    if ($yt && ($old['youtube'] ?? '') !== $yt) {
      $vignette = '';
      $dir = LP_ROOT . '/uploads/yt'; if (!is_dir($dir)) @mkdir($dir, 0755, true);
      $ctx = stream_context_create(['http' => ['timeout' => 6]]);
      $img = @file_get_contents("https://i.ytimg.com/vi/$yt/hqdefault.jpg", false, $ctx);
      if ($img && @file_put_contents("$dir/$yt.jpg", $img)) $vignette = "/uploads/yt/$yt.jpg";
    }
    if (!$yt) $vignette = '';
    $cat = in_array($item['categorie'] ?? '', ['television', 'conference', 'ateliers', 'presse', 'diplomatie'], true) ? $item['categorie'] : 'conference';
    $lien = $txt('lien', 600); if ($lien && !preg_match('~^https?://~', $lien)) $lien = '';
    $new = array_merge($old, [
      'id' => $id ?: 'int-' . bin2hex(random_bytes(5)), 'categorie' => $cat, 'titre' => mb_substr($titre, 0, 200), 'meta' => $txt('meta', 200),
      'texte' => $txt('texte', 1500), 'lien' => $lien, 'lien_libelle' => $txt('lien_libelle', 60), 'youtube' => $yt, 'vignette' => $vignette,
      'image' => $txt('image', 600), 'statut' => $statut, 'publication' => $pub, 'maj' => date('c'),
    ]);
  }
  if ($idx === null) $list[] = $new; else $list[$idx] = $new;
  $d[$type] = $list; lp_save($d);
  out(['ok' => true, 'item' => $new, 'now' => lp_now()]);

case 'delete':
  need_admin(); need_csrf();
  $type = p('type', 20) === 'article' ? 'articles' : 'interventions';
  $d = lp_load();
  $d[$type] = array_values(array_filter($d[$type], function ($x) { return $x['id'] !== p('id', 60); }));
  lp_save($d); out(['ok' => true]);

case 'upload':
  need_admin(); need_csrf();
  $f = $_FILES['image'] ?? null;
  if (!$f || $f['error'] !== UPLOAD_ERR_OK) fail('Le fichier n\'a pas pu être reçu.');
  if ($f['size'] > 8 * 1024 * 1024) fail('L\'image dépasse 8 Mo.');
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
  $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
  if (!$ext || !@getimagesize($f['tmp_name'])) fail('Formats acceptés : JPG, PNG ou WebP.');
  $sub = date('Y/m'); $dir = LP_ROOT . '/uploads/' . $sub;
  if (!is_dir($dir) && !@mkdir($dir, 0755, true)) fail('Le dossier des images n\'est pas accessible en écriture.');
  $name = bin2hex(random_bytes(8)) . '.' . $ext;
  if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) fail('L\'enregistrement de l\'image a échoué.');
  out(['ok' => true, 'url' => "/uploads/$sub/$name"]);

default:
  fail('Action inconnue.');
}
