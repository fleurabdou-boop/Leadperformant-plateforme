<?php
/* Lead Performant — jeton anti-robots des formulaires : horodaté et signé par le serveur.
   Un envoi n'est accepté que si le jeton a été obtenu depuis au moins deux secondes et moins de trois heures. */
require __DIR__ . '/_garde.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
echo json_encode(['t' => garde_jeton()]);
