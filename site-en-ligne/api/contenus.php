<?php
/* Lead Performant — contenus publiés (articles et interventions dont la date de publication est passée) */
require dirname(__DIR__) . '/admin/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
echo json_encode(['ok' => true, 'now' => lp_now()] + lp_public(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
