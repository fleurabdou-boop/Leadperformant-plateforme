<?php
/* Lead Performant Académie : remise contrôlée d'une ressource. Aucun fichier n'est accessible par une adresse directe :
   l'apprenant doit être connecté, son accès actif, la ressource publiée, rattachée à sa formation et son volet ouvert. */
require dirname(__DIR__, 2) . '/_lp/bootstrap.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');

$u = academie_utilisateur();
if (!$u) redirect('/academie/');
$a = academie_acces_un((int)get('a', 12), $u['email']);
$r = db_one('SELECT * FROM academie_ressources WHERE id=?', [(int)get('r', 12)]);
if (!$a || !$r || !academie_actif($a) || !academie_ressource_autorisee($a, $r)) { http_response_code(404); academie_entete('Contenu indisponible'); echo '<h1 class="pf-h1">Contenu indisponible</h1><div class="pf-card pf-narrow"><p>Ce contenu n’est pas, ou plus, accessible depuis votre espace.</p><a class="pf-link" href="/academie/">← Mes formations</a></div>'; academie_pied(); exit; }

academie_consulter($a, $r);

if ($r['type'] === 'fichier') {
  $path = academie_dossier() . '/' . basename((string)$r['fichier']);
  if (!is_file($path)) { http_response_code(404); exit('Fichier introuvable.'); }
  $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
  $nom = trim(preg_replace('/[^A-Za-z0-9._ -]+/', '', iconv('UTF-8', 'ASCII//TRANSLIT', (string)$r['titre']))) ?: 'document';
  $inline = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'mp3', 'm4a'], true);
  header('Content-Type: ' . (ACADEMIE_MIME[$ext] ?? 'application/octet-stream'));
  header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nom . '.' . $ext . '"');
  header('Content-Length: ' . filesize($path));
  header('X-Content-Type-Options: nosniff');
  readfile($path); exit;
}
if ($r['type'] === 'lien') { redirect((string)$r['url']); }

/* Vidéo : lecteur intégré dans la page, ou ouverture sur le service d'hébergement. */
$embed = academie_video_embed((string)$r['url']);
academie_entete($r['titre']);
?>
  <p style="margin:0 0 6px"><a class="pf-link" href="/academie/formation/?a=<?= (int)$a['id'] ?>#<?= h($r['temps']) ?>">← <?= h($a['titre']) ?></a></p>
  <h1 class="pf-h1" style="margin-bottom:12px"><?= h($r['titre']) ?></h1>
  <?php if ($r['description']): ?><p class="pf-lede" style="margin-top:0"><?= h($r['description']) ?></p><?php endif; ?>
  <?php if ($embed): ?>
    <div style="position:relative;padding-top:56.25%;border-radius:12px;overflow:hidden;background:#0B2545"><iframe src="<?= h($embed) ?>" title="<?= h($r['titre']) ?>" style="position:absolute;inset:0;width:100%;height:100%;border:0" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
    <p class="pf-note">Cet enregistrement est réservé aux participants de la session. Merci de ne pas le diffuser.</p>
  <?php else: ?>
    <div class="pf-card pf-narrow"><p>La vidéo s’ouvre sur son service d’hébergement.</p><a class="pf-btn" href="<?= h((string)$r['url']) ?>" rel="noopener">Regarder la vidéo</a></div>
  <?php endif; ?>
<?php
academie_pied();
