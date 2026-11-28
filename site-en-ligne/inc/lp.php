<?php
/**
 * Lead Performant — fonctions communes de l'espace « Interventions et médias ».
 *
 * Les données vivent HORS du dossier public, dans ../lp-data/ :
 *   interventions.json   la liste des interventions
 *   uploads/             les images envoyées depuis l'administration
 *   admin.json           l'empreinte du mot de passe d'administration
 * Un redéploiement du site ne les efface donc pas.
 */
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'lp.php') { http_response_code(404); exit; }
date_default_timezone_set('Europe/Paris');

const LP_ADMIN_EMAIL = 'leadperformant@gmail.com';
const LP_SITE = 'https://www.leadperformant.com';

const LP_TYPES = [
    'television'  => 'Télévision',
    'conference'  => 'Conférences et interventions publiques',
    'formation'   => 'Formations et ateliers',
    'presse'      => 'Presse',
    'diplomatie'  => 'Diplomatie',
];

function lp_data_dir(): string {
    $d = dirname(__DIR__, 2) . '/lp-data';
    if (!is_dir($d)) { @mkdir($d, 0750, true); }
    if (!is_dir($d . '/uploads')) { @mkdir($d . '/uploads', 0750, true); }
    return $d;
}

function lp_items(): array {
    $f = lp_data_dir() . '/interventions.json';
    if (!is_file($f)) {
        $seed = __DIR__ . '/seed-interventions.json';
        if (is_file($seed)) { @copy($seed, $f); }
    }
    $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : [];
    return is_array($j) ? $j : [];
}

function lp_save_items(array $items): bool {
    $f = lp_data_dir() . '/interventions.json';
    $tmp = $f . '.tmp';
    $ok = file_put_contents($tmp, json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return $ok !== false && rename($tmp, $f);
}

/** Tri : les éléments datés du plus récent au plus ancien, puis les éléments sans date dans l'ordre saisi. */
function lp_sorted(array $items): array {
    $i = 0;
    foreach ($items as &$it) { $it['_i'] = $i++; }
    unset($it);
    usort($items, function ($a, $b) {
        $da = $a['date'] ?? ''; $db = $b['date'] ?? '';
        if ($da !== '' && $db !== '') { return strcmp($db, $da) ?: ($a['_i'] <=> $b['_i']); }
        if ($da === '' && $db === '') { return $a['_i'] <=> $b['_i']; }
        return $da === '' ? 1 : -1;
    });
    return $items;
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function lp_date_fr(string $d): string {
    $m = ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $x)) { return (int)$x[3] . ($x[3] === '01' ? 'er' : '') . ' ' . $m[(int)$x[2] - 1] . ' ' . $x[1]; }
    if (preg_match('/^(\d{4})-(\d{2})$/', $d, $x)) { return $m[(int)$x[2] - 1] . ' ' . $x[1]; }
    if (preg_match('/^\d{4}$/', $d)) { return $d; }
    return '';
}

/** Extrait l'identifiant d'une vidéo YouTube depuis une adresse ou un identifiant brut. */
function lp_youtube_id(string $s): string {
    $s = trim($s);
    if (preg_match('~^[A-Za-z0-9_-]{11}$~', $s)) { return $s; }
    if (preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([A-Za-z0-9_-]{11})~', $s, $m)) { return $m[1]; }
    return '';
}

function lp_safe_url(string $u): string {
    $u = trim($u);
    return preg_match('~^https?://~i', $u) && filter_var($u, FILTER_VALIDATE_URL) ? $u : '';
}

/** Rendu d'une carte d'intervention (HTML public). $up = préfixe relatif vers la racine du site. */
function lp_card(array $it, string $up): string {
    $type = $it['type'] ?? 'conference';
    $label = LP_TYPES[$type] ?? '';
    $yt = $it['youtube'] ?? '';
    $img = $it['image'] ?? '';
    if ($img !== '' && preg_match('~^[a-z0-9-]+\.(webp|jpg|png)$~', $img)) {
        $src = $up . 'media.php?f=' . rawurlencode($img);
    } elseif ($yt !== '') {
        $local = __DIR__ . '/../assets/media/yt-' . $yt . '.jpg';
        $src = is_file($local) ? $up . 'assets/media/yt-' . $yt . '.jpg' : 'https://i.ytimg.com/vi/' . rawurlencode($yt) . '/hqdefault.jpg';
    } else {
        $src = '';
    }
    $meta = array_filter([$it['lieu'] ?? '', lp_date_fr($it['date'] ?? '')]);
    $h = '<article class="media-card" data-type="' . e($type) . '">';
    if ($yt !== '') {
        $h .= '<div class="media-thumb is-video" data-yt="' . e($yt) . '">'
            . ($src ? '<img src="' . e($src) . '" alt="" loading="lazy" width="480" height="360">' : '')
            . '<button type="button" class="play" aria-label="Lire la vidéo : ' . e($it['titre'] ?? '') . '"><span aria-hidden="true"></span></button></div>';
    } elseif ($src !== '') {
        $h .= '<div class="media-thumb"><img src="' . e($src) . '" alt="" loading="lazy" width="800" height="533"></div>';
    } else {
        $h .= '<div class="media-thumb is-text" aria-hidden="true"><span>' . e($label) . '</span></div>';
    }
    $h .= '<div class="media-body"><p class="media-type">' . e($label) . '</p>'
        . '<h2 class="media-title">' . e($it['titre'] ?? '') . '</h2>';
    if ($meta) { $h .= '<p class="media-meta">' . e(implode(' · ', $meta)) . '</p>'; }
    if (!empty($it['description'])) { $h .= '<p class="media-desc">' . e($it['description']) . '</p>'; }
    $lien = lp_safe_url($it['lien'] ?? '');
    if ($yt !== '') {
        $h .= '<a class="text-link" href="https://www.youtube.com/watch?v=' . e($yt) . '" rel="noopener">Voir sur YouTube</a>';
    } elseif ($lien !== '') {
        $h .= '<a class="text-link" href="' . e($lien) . '" rel="noopener">' . ($type === 'presse' ? 'Lire l\'article' : 'En savoir plus') . '</a>';
    }
    return $h . '</div></article>';
}

function lp_render_list(string $up): string {
    $items = array_filter(lp_items(), fn($i) => !empty($i['publie']));
    if (!$items) { return '<p class="muted">Les interventions seront bientôt présentées ici.</p>'; }
    $present = [];
    foreach ($items as $i) { $present[$i['type'] ?? ''] = true; }
    $f = '<div class="media-filters" role="group" aria-label="Filtrer par type"><button type="button" aria-pressed="true" data-filter="tout">Tout</button>';
    foreach (LP_TYPES as $k => $v) { if (isset($present[$k])) { $f .= '<button type="button" aria-pressed="false" data-filter="' . e($k) . '">' . e($v) . '</button>'; } }
    $f .= '</div>';
    $cards = '';
    foreach (lp_sorted($items) as $it) { $cards .= lp_card($it, $up); }
    return $f . '<div class="media-grid">' . $cards . '</div>';
}
