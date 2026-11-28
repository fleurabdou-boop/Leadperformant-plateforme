<?php
/* Lead Performant — mesure d'audience exemptée de consentement (recommandations de la CNIL).
   Aucun cookie, aucun identifiant, aucune adresse IP enregistrée : seuls des compteurs agrégés
   par jour, page, provenance (nom de domaine du site d'origine), type d'événement et type d'appareil.
   Données conservées 25 mois au plus, consultables dans le tableau de bord (Audience et conversion). */
require dirname(__DIR__) . '/_lp/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function mesure_fin(int $code = 204): void { http_response_code($code); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') mesure_fin(405);

$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|monitor|lighthouse|headless|curl|wget|python|scrapy|httpclient|facebookexternalhit|embedly/i', $ua)) mesure_fin();
if (($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1') mesure_fin();

/* Seuls les appels venant du site lui-même sont comptés. */
$origine = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origine !== '' && !preg_match('~^https://(www\.)?leadperformant\.com$~', $origine)) mesure_fin(403);

$brut = (string)file_get_contents('php://input', false, null, 0, 2048);
parse_str($brut, $d);
if (!$d) $d = $_POST;

$page = (string)($d['p'] ?? '');
$page = '/' . trim(preg_replace('~[^a-z0-9/_\-.]~', '', strtolower(parse_url($page, PHP_URL_PATH) ?: '')), '/');
$page = $page === '/' ? '/' : $page . (str_ends_with($page, '.html') ? '' : '/');
if (strlen($page) > 160 || preg_match('~^/(gestion|admin|espace-admin|api|academie|mon-acces|paiement|telecharger)/~', $page)) mesure_fin();

$evenements = ['vue', 'cta_echange', 'cta_sessions', 'cta_boutique', 'telephone', 'courriel', 'demande', 'diagnostic', 'boussole', 'parcours', 'alerte', 'temoignage', 'video'];
$ev = (string)($d['e'] ?? 'vue');
if (!in_array($ev, $evenements, true)) mesure_fin(400);

$source = strtolower((string)($d['r'] ?? ''));
$source = preg_replace('~^www\.~', '', preg_replace('~[^a-z0-9.\-]~', '', $source));
if ($source === '' || str_ends_with($source, 'leadperformant.com')) $source = '(direct)';
$familles = ['google.' => 'Google', 'bing.' => 'Bing', 'duckduckgo.' => 'DuckDuckGo', 'qwant.' => 'Qwant', 'ecosia.' => 'Ecosia', 'yahoo.' => 'Yahoo', 'linkedin.' => 'LinkedIn', 'lnkd.in' => 'LinkedIn', 'facebook.' => 'Facebook', 'fb.' => 'Facebook', 'instagram.' => 'Instagram', 'youtube.' => 'YouTube', 't.co' => 'X (Twitter)', 'x.com' => 'X (Twitter)', 'whatsapp.' => 'WhatsApp', 'mail.' => 'Messagerie', 'outlook.' => 'Messagerie', 'chatgpt.' => 'ChatGPT', 'perplexity.' => 'Perplexity', 'claude.ai' => 'Claude', 'capeloquence.net' => 'Cap Éloquence'];
foreach ($familles as $motif => $nom) { if (str_contains($source, $motif)) { $source = $nom; break; } }
$source = mb_substr($source, 0, 80);

$appareil = preg_match('/iPad|Tablet/i', $ua) ? 'tablette' : (preg_match('/Mobi|Android|iPhone/i', $ua) ? 'mobile' : 'ordinateur');

try {
  db_exec('CREATE TABLE IF NOT EXISTS mesures (id INTEGER PRIMARY KEY AUTOINCREMENT, jour DATE, page VARCHAR(160), source VARCHAR(80), evenement VARCHAR(30), appareil VARCHAR(12), n INT DEFAULT 0)');
  db_exec('CREATE INDEX IF NOT EXISTS i_mesures ON mesures(jour, evenement)');
  $jour = date('Y-m-d');
  $compter = function (string $e) use ($jour, $page, $source, $appareil): void {
    $id = db_val('SELECT id FROM mesures WHERE jour=? AND page=? AND source=? AND evenement=? AND appareil=?', [$jour, $page, $source, $e, $appareil]);
    if ($id) db_exec('UPDATE mesures SET n=n+1 WHERE id=?', [$id]);
    else db_exec('INSERT INTO mesures(jour,page,source,evenement,appareil,n) VALUES(?,?,?,?,?,1)', [$jour, $page, $source, $e, $appareil]);
  };
  $compter($ev);
  if ($ev === 'vue' && !empty($d['x'])) $compter('entree');   // première page d'une visite (arrivée depuis un autre site ou en accès direct)
  if (random_int(1, 200) === 1) db_exec('DELETE FROM mesures WHERE jour < ?', [date('Y-m-d', strtotime('-25 months'))]);
} catch (Throwable $e) { /* la mesure n'est jamais bloquante */ }
mesure_fin();
