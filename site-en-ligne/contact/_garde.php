<?php
/* Lead Performant — protections communes des formulaires (jeton signé, limites d'envoi). Fichier non appelable directement. */
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_garde.php') { http_response_code(404); exit; }

function garde_secret(): string {
  $f = dirname(__DIR__) . '/_lp/storage/contact.key';
  $k = is_file($f) ? trim((string)file_get_contents($f)) : '';
  if (strlen($k) < 32) { $k = bin2hex(random_bytes(32)); @file_put_contents($f, $k, LOCK_EX); @chmod($f, 0600); }
  return $k;
}
function garde_jeton(): string { $t = (string)time(); return $t . '.' . substr(hash_hmac('sha256', $t, garde_secret()), 0, 32); }
function garde_jeton_ok(string $j, int $min = 2, int $max = 10800): bool {
  if (!preg_match('/^(\d{10})\.([a-f0-9]{32})$/', $j, $m)) return false;
  if (!hash_equals(substr(hash_hmac('sha256', $m[1], garde_secret()), 0, 32), $m[2])) return false;
  $age = time() - (int)$m[1];
  return $age >= $min && $age <= $max;
}
/* Compteur anonyme : la clé est une empreinte, l'adresse IP n'est jamais enregistrée en clair. */
function garde_compteur(string $cle, int $fenetre): int {
  $dir = sys_get_temp_dir() . '/lp_garde';
  if (!is_dir($dir)) @mkdir($dir, 0700, true);
  $f = $dir . '/' . hash('sha256', $cle . '|' . intdiv(time(), $fenetre));
  $n = is_file($f) ? (int)file_get_contents($f) + 1 : 1;
  @file_put_contents($f, (string)$n, LOCK_EX);
  if (random_int(1, 50) === 1) foreach (glob($dir . '/*') ?: [] as $g) if (filemtime($g) < time() - 2 * 86400) @unlink($g);
  return $n;
}
function garde_origine_ok(): bool {
  $o = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
  if ($o === '') { $r = (string)($_SERVER['HTTP_REFERER'] ?? ''); if ($r === '') return true; $o = (string)parse_url($r, PHP_URL_SCHEME) . '://' . (string)parse_url($r, PHP_URL_HOST); }
  return (bool)preg_match('~^https://(www\.)?leadperformant\.com$~', $o);
}
