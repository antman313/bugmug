<?php
// uninstall.php im Plugin-Stammverzeichnis
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }

$option_key = 'bugmug_settings';
$opts = get_option($option_key, []);
$delete = !empty($opts['delete_on_uninstall']);

if (!$delete) {
	// Nutzer möchte Daten behalten → nichts löschen
	exit;
}

// 1) Alle Issues (CPT) löschen
$cpt = 'bugmug_issue';
$ids = get_posts([
	'post_type'      => $cpt,
	'post_status'    => 'any',
	'posts_per_page' => -1,
	'fields'         => 'ids',
]);
foreach ($ids as $id) {
	// true = auch Meta, Terms, Anhänge (wenn angehängt) löschen
	wp_delete_post($id, true);
}

// 2) Taxonomy-Terme entfernen (Status, Priorität, Ergebnis)
$taxes = ['bugmug_status','bugmug_priority','bugmug_resolution'];
foreach ($taxes as $tax) {
	$terms = get_terms(['taxonomy' => $tax, 'hide_empty' => false]);
	if (!is_wp_error($terms)) {
		foreach ($terms as $term) {
			wp_delete_term($term->term_id, $tax);
		}
	}
}

// 3) Optionen entfernen
delete_option($option_key);

// 4) Optional: Rollen-Caps zurückdrehen (falls gewünscht)
$roles = ['administrator','editor','author'];
$caps = [
  "read_$cpt","read_private_{$cpt}s","edit_$cpt","edit_{$cpt}s",
  "edit_others_{$cpt}s","publish_{$cpt}s","delete_$cpt","delete_{$cpt}s",
  "delete_others_{$cpt}s"
];
foreach ($roles as $role_name) {
	if ($role = get_role($role_name)) {
		foreach ($caps as $cap) { $role->remove_cap($cap); }
	}
}
