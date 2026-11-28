<?php
/* Lead Performant — bibliothèque commune de l'espace de publication */
date_default_timezone_set('Europe/Paris');

const LP_EMAIL = 'leadperformant@gmail.com';     // toutes les demandes et tous les courriels arrivent ici
const LP_FROM  = 'site@leadperformant.com';      // expéditeur technique du domaine, déjà utilisé par l'ancien formulaire
define('LP_DATA', __DIR__ . '/data');
define('LP_ROOT', dirname(__DIR__));

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function lp_now() { return date('Y-m-d\TH:i'); }

function lp_load() {
  $f = LP_DATA . '/contenus.json';
  if (!is_file($f) && is_file(LP_DATA . '/contenus.seed.json')) copy(LP_DATA . '/contenus.seed.json', $f);
  $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
  if (!is_array($d)) $d = [];
  $d += ['articles' => [], 'interventions' => []];
  return $d;
}

function lp_save($d) {
  $f = LP_DATA . '/contenus.json';
  $t = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
  file_put_contents($t, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
  rename($t, $f);
  @copy($f, LP_DATA . '/sauvegarde-' . date('Y-m-d') . '.json');
}

function lp_is_live($x) { return ($x['statut'] ?? '') === 'publie' && ($x['publication'] ?? '9999') <= lp_now(); }

function lp_sorted($list) {
  usort($list, function ($a, $b) { return strcmp($b['publication'] ?? '', $a['publication'] ?? ''); });
  return $list;
}

function lp_public() {
  $d = lp_load();
  return [
    'articles' => lp_sorted(array_values(array_filter($d['articles'], 'lp_is_live'))),
    'interventions' => lp_sorted(array_values(array_filter($d['interventions'], 'lp_is_live'))),
  ];
}

/* Une seule administration : la session est celle du tableau de bord (/gestion/), même nom, même durée (2 h d'inactivité). */
function lp_session() {
  if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('lp_gestion');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
  }
}
function lp_is_admin() {
  lp_session();
  $ok = !empty($_SESSION['ok']) && ($_SESSION['t'] ?? 0) > time() - 7200;
  if ($ok) $_SESSION['t'] = time();
  return $ok;
}

function lp_article($slug, $admin = false) {
  foreach (lp_load()['articles'] as $a) if (($a['slug'] ?? '') === $slug && ($admin || lp_is_live($a))) return $a;
  return null;
}

function lp_inline($s) {
  $s = h($s);
  $s = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);
  return preg_replace_callback('/\[([^\]]+)\]\(((?:https?:\/\/|\/)[^\s)]*)\)/u', function ($m) {
    $ext = strpos($m[2], 'http') === 0 && strpos($m[2], 'leadperformant.com') === false;
    return '<a class="link" href="' . $m[2] . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') . '>' . $m[1] . '</a>';
  }, $s);
}

/* Mise en forme simple : "## " intertitre, "- " liste, "> " encadré, **gras**, [lien](https://…) */
function lp_md($t) {
  $out = '';
  foreach (preg_split('/\n\s*\n/u', str_replace("\r", '', trim((string)$t))) as $block) {
    $lines = array_values(array_filter(array_map('rtrim', explode("\n", $block)), 'strlen'));
    if (!$lines) continue;
    if (strpos($lines[0], '## ') === 0) { $out .= '<h2>' . lp_inline(substr($lines[0], 3)) . '</h2>'; array_shift($lines); if (!$lines) continue; }
    if (count(array_filter($lines, function ($l) { return strpos($l, '- ') === 0; })) === count($lines)) {
      $out .= '<ul>' . implode('', array_map(function ($l) { return '<li>' . lp_inline(substr($l, 2)) . '</li>'; }, $lines)) . '</ul>';
    } elseif (strpos($lines[0], '> ') === 0) {
      $out .= '<div class="aside"><p>' . lp_inline(implode(' ', array_map(function ($l) { return preg_replace('/^>\s?/', '', $l); }, $lines))) . '</p></div>';
    } else {
      $out .= '<p>' . lp_inline(implode(' ', $lines)) . '</p>';
    }
  }
  return $out;
}

function lp_yt_id($u) {
  $u = trim((string)$u);
  if (preg_match('~^[A-Za-z0-9_-]{11}$~', $u)) return $u;
  return preg_match('~(?:youtu\.be/|[?&]v=|embed/|shorts/|live/)([A-Za-z0-9_-]{11})~', $u, $m) ? $m[1] : '';
}

function lp_mail($to, $subject, $body, $replyTo = null) {
  $enc = function ($s) { return '=?UTF-8?B?' . base64_encode($s) . '?='; };
  $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n"
           . 'From: ' . $enc('Lead Performant') . ' <' . LP_FROM . ">\r\n"
           . 'Reply-To: ' . ($replyTo ?: LP_EMAIL) . "\r\n";
  return mail($to, $enc($subject), $body, $headers, '-f' . LP_FROM);
}

/* Fichiers sensibles (mot de passe, jetons) : enregistrés en .php pour ne jamais être lisibles depuis le web, même sans .htaccess */
define('LP_GUARD', "<?php http_response_code(404); exit; ?>\n");
function lp_json_file($name, $default = []) {
  $f = LP_DATA . '/' . preg_replace('/\.json$/', '.php', $name);
  $raw = is_file($f) ? (string)file_get_contents($f) : '';
  if (strpos($raw, LP_GUARD) === 0) $raw = substr($raw, strlen(LP_GUARD));
  $d = $raw !== '' ? json_decode($raw, true) : null;
  return is_array($d) ? $d : $default;
}
function lp_json_write($name, $data) { file_put_contents(LP_DATA . '/' . preg_replace('/\.json$/', '.php', $name), LP_GUARD . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); }
function lp_base_url() { return (!empty($_SERVER['HTTPS']) ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'www.leadperformant.com'); }
