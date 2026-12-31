<?php
// Banc 2.7.11 : deux exemplaires du plugin, mises à jour, message aux rédacteurs. WordPress est simulé.
// Usage : php banc_double.php <racine du plugin> [<racine d'une version antérieure>]
error_reporting(E_ALL); ini_set('display_errors', '1');
define('ABSPATH', '/'); define('HOUR_IN_SECONDS', 3600);
$_SERVER['HTTP_HOST'] = 'site.test'; $_SERVER['REQUEST_URI'] = '/';
$GLOBALS['actions'] = []; $GLOBALS['tr'] = []; $GLOBALS['appels'] = []; $GLOBALS['statut'] = 200; $GLOBALS['redacteur'] = false; $GLOBALS['mort'] = null; $GLOBALS['activation'] = [];
function add_action($h, $f, $p = 10, $n = 1) { $GLOBALS['actions'][$h][] = $f; }
function add_filter($h, $f, $p = 10, $n = 1) { $GLOBALS['actions'][$h][] = $f; }
function add_shortcode($t, $f) { $GLOBALS['codes'][$t] = $f; }
function register_activation_hook($f, $c) { $GLOBALS['activation'][$f] = $c; }
function register_deactivation_hook($f, $c) {}
function is_admin() { return true; }
function plugin_basename($f) { return basename(dirname($f)) . '/' . basename($f); }
function plugins_url($p, $f) { return $p; }
function esc_html($t) { return htmlspecialchars($t, ENT_QUOTES); }
function current_user_can($c) { return $GLOBALS['redacteur']; }
function wp_die($m, $t = '', $a = []) { $GLOBALS['mort'] = $m; }
function wp_enqueue_style() {} function wp_enqueue_script() {} function wp_localize_script() {}
function shortcode_atts($d, $a, $s = '') { return array_merge($d, array_intersect_key((array) $a, $d)); }
function get_option($o, $d = false) { return $d; }
function apply_filters($h, $v) { return $v; }
function get_transient($k) { return $GLOBALS['tr'][$k] ?? false; }
function set_transient($k, $v, $d) { $GLOBALS['tr'][$k] = $v; }
function delete_transient($k) { unset($GLOBALS['tr'][$k]); }
function is_wp_error($r) { return false; }
function wp_remote_get($u, $o) { $GLOBALS['appels'][] = $u; return $u; }
function wp_remote_retrieve_response_code($r) { return strpos($r, '/tags') ? 200 : $GLOBALS['statut']; }
function wp_remote_retrieve_body($r) { return strpos($r, '/tags') ? '[{"name":"v9.9.9"}]' : '{"tag_name":"v9.0.0","assets":[]}'; }
function trailingslashit($s) { return rtrim($s, '/') . '/'; }
function sanitize_html_class($c) { return $c; }
function is_ssl() { return true; } function home_url($p = '') { return 'https://site.test' . $p; } function get_permalink() { return 'https://site.test/'; }
function untrailingslashit($s) { return rtrim($s, '/'); }
$rouges = 0;
$dit = function ($ok, $nom) use (&$rouges) { if (!$ok) { $rouges++; } echo ($ok ? 'VERT  ' : 'ROUGE ') . $nom . "\n"; };

$racine = rtrim($argv[1], '/'); $ancienne = isset($argv[2]) ? rtrim($argv[2], '/') : null;
$copie = sys_get_temp_dir() . '/banc-double-' . getmypid(); mkdir($copie);
copy($racine . '/s-pace-reservation.php', $copie . '/s-pace-reservation.php');
$second = $copie . '/s-pace-reservation.php';
require ($ancienne ?: $racine) . '/s-pace-reservation.php';
$nbCodes = count($GLOBALS['codes']);
require $second;
$dit(count($GLOBALS['codes']) === $nbCodes, 'second exemplaire : ni erreur fatale, ni shortcode en plus');
$dit(isset($GLOBALS['activation'][$second]), 'second exemplaire : activation surveillée');
$GLOBALS['activation'][$second]();
$dit(strpos((string) $GLOBALS['mort'], 'déjà active') !== false, 'second exemplaire : activation refusée avec un message');
$GLOBALS['redacteur'] = true; ob_start();
foreach ($GLOBALS['actions']['admin_notices'] ?? [] as $f) { $f(); }
$dit(strpos(ob_get_clean(), 'Deux versions du plugin') !== false, 'administration : avis affiché');
unlink($second); rmdir($copie);

if (!$ancienne) {
    $GLOBALS['redacteur'] = false;
    $dit(space_disponibilite_shortcode([]) === '', 'shortcode sans salle : rien pour un visiteur');
    $GLOBALS['redacteur'] = true;
    $dit(strpos(space_disponibilite_shortcode([]), 'obligatoire') !== false, 'shortcode sans salle : message pour un rédacteur');

    $maj = new SPR_GitHub_Updater($racine . '/s-pace-reservation.php', 'x/y', '1.0.0');
    $base = basename($racine) . '/s-pace-reservation.php';
    $essai = function () use ($maj) { $GLOBALS['tr'] = []; return $maj->check_update((object) ['checked' => [1], 'response' => []]); };
    $GLOBALS['statut'] = 403; $dit($essai()->response === [], 'GitHub refuse (403) : rien proposé, malgré une étiquette plus haute');
    $GLOBALS['statut'] = 200; $dit($essai()->response[$base]->new_version === '9.0.0', 'Release publiée : proposée');

    $GLOBALS['wp_filesystem'] = new class { public function move($a, $b, $o) { return rename($a, $b); } };
    $tmp = sys_get_temp_dir() . '/banc-zip-' . getmypid(); mkdir("$tmp/public-2.7.11", 0777, true); mkdir("$tmp/autre");
    touch("$tmp/public-2.7.11/s-pace-reservation.php");
    $inst = ['type' => 'plugin', 'action' => 'install'];
    $dit($maj->fix_source_folder("$tmp/autre/", $tmp, null, $inst) === "$tmp/autre/", 'autre plugin téléversé : dossier intact');
    $dit($maj->fix_source_folder("$tmp/public-2.7.11/", $tmp, null, $inst) === "$tmp/" . basename($racine) . '/', 'notre zip téléversé : dossier renommé');
    exec('rm -r ' . escapeshellarg($tmp));
}
echo ($rouges ? 'ROUGE' : 'VERT') . " : $rouges rouges\n"; exit($rouges ? 1 : 0);
