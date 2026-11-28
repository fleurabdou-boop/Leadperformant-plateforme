<?php
/* Lead Performant Académie : espace d'une formation, en trois temps (avant, pendant, après).
   Les ressources du programme (communes à toutes ses sessions) précèdent celles propres à la session. */
require dirname(__DIR__, 2) . '/_lp/bootstrap.php';
header('X-Robots-Tag: noindex, nofollow');

$u = academie_utilisateur();
if (!$u) redirect('/academie/');
$a = academie_acces_un((int)get('a', 12), $u['email']);
if (!$a || !academie_actif($a)) redirect('/academie/');

$volets = academie_volets($a);
[$phase, $ton] = academie_phase($a);
$horaires = $a['heure_debut'] ? heure_fr($a['heure_debut']) . ($a['heure_fin'] ? ' – ' . heure_fr($a['heure_fin']) : '') : '';
$lieu = $a['modalite'] === 'distance'
  ? ($a['lien_visio'] ? '<a class="pf-link" href="' . h($a['lien_visio']) . '" rel="noopener">Rejoindre la visioconférence</a>' : 'En visioconférence ; le lien sera publié ici avant la session.')
  : nl2br(h($a['lieu'] ?: param('parole_lieu_defaut')));

academie_entete($a['titre'], 'Lead Performant Académie');
?>
  <p style="margin:0 0 6px"><a class="pf-link" href="/academie/">← Mes formations</a></p>
  <h1 class="pf-h1" style="margin-bottom:6px"><?= h($a['titre']) ?></h1>
  <p class="pf-lede" style="margin-top:0"><?= h((string)$a['sous_titre']) ?></p>

  <div class="pf-card" style="margin-bottom:28px">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:10px;margin-bottom:10px"><strong style="color:var(--pf-navy)">Informations pratiques</strong><?= chip($phase, $ton) ?></div>
    <dl class="pf-dl" style="margin:0">
      <dt>Dates</dt><dd><?= h(ucfirst(periode_fr($a['date_debut'], $a['date_fin']))) ?><?= $horaires ? ', ' . h($horaires) : '' ?></dd>
      <dt><?= $a['modalite'] === 'distance' ? 'Connexion' : 'Lieu' ?></dt><dd><?= $lieu ?></dd>
      <?php if ($a['duree_heures']): ?><dt>Durée</dt><dd><?= (int)$a['duree_heures'] ?> heures</dd><?php endif; ?>
      <dt>Accès</dt><dd>Ouvert jusqu’au <?= h(date_fr((string)$a['fin_at'])) ?></dd>
    </dl>
  </div>

  <?php $vues = array_column(db_all('SELECT ressource_id FROM academie_consultations WHERE acces_id=?', [$a['id']]), 'ressource_id', 'ressource_id');
  foreach (ACADEMIE_TEMPS as $k => $label): $rs = $volets[$k] ? academie_ressources($a, $k) : []; ?>
  <h2 class="pf-h2" id="<?= $k ?>"><?= h($label) ?></h2>
  <div class="pf-card" style="margin-bottom:22px">
    <?php if (!$volets[$k]): ?>
      <p class="pf-note" style="margin:0">Ce volet s’ouvre une fois votre dossier soldé.</p>
    <?php elseif (!$rs): ?>
      <p class="pf-note" style="margin:0"><?= $k === 'apres' ? 'Les ressources pour poursuivre seront publiées ici après la session.' : 'Les documents de ce temps de la formation seront publiés ici.' ?></p>
    <?php else: ?>
      <ul class="ac-list">
      <?php foreach ($rs as $r): $ext = strtoupper(pathinfo((string)$r['fichier'], PATHINFO_EXTENSION)); ?>
        <li><a class="ac-item" href="<?= h(academie_ressource_url($a, $r)) ?>"<?= $r['type'] === 'lien' ? ' rel="noopener"' : '' ?>>
          <span class="ac-ico" aria-hidden="true"><?= $r['type'] === 'video' ? '▶' : ($r['type'] === 'lien' ? '↗' : '▤') ?></span>
          <span class="ac-txt"><strong><?= h($r['titre']) ?></strong><?php if ($r['description']): ?><span><?= h($r['description']) ?></span><?php endif; ?>
            <small><?= $r['type'] === 'fichier' ? h(trim($ext . ' · ' . academie_taille((string)$r['fichier']), ' ·')) : h(ACADEMIE_TYPES[$r['type']]) ?><?= isset($vues[$r['id']]) ? ' · consulté' : '' ?></small></span>
        </a></li>
      <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <style>.ac-list{list-style:none;margin:0;padding:0}.ac-list li+li{border-top:1px solid var(--pf-line,#E5E0D2)}
  .ac-item{display:flex;gap:14px;align-items:flex-start;padding:14px 2px;text-decoration:none;color:inherit}.ac-item:hover strong{text-decoration:underline}
  .ac-ico{flex:0 0 36px;height:36px;border-radius:50%;display:grid;place-items:center;background:var(--pf-navy);color:#fff;font-size:14px}
  .ac-txt{display:flex;flex-direction:column;gap:2px}.ac-txt strong{color:var(--pf-navy)}.ac-txt span{font-size:.95rem}.ac-txt small{color:#6B7280;font-size:.82rem}</style>
<?php
academie_pied();
