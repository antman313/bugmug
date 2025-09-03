<?php
/*
Plugin Name: BugMug – Issue Tracker (MVP, Procedural)
Description: Leichter Issue‑Tracker für WordPress (ohne eigene DB‑Tabellen). Meldungen als CPT, Status/Prio/Ergebnis/Typ als Taxonomien, Classic Editor, Frontend‑Formular & Liste, REST‑API, E‑Mail, einfacher GitHub‑Updater, eigener Admin‑Header.
Version: 0.1.1
Author: Andreas Grzybowski @ codekeks.de
Text Domain: bugmug
Domain Path: /languages
*/

if (!defined('ABSPATH')) { exit; }

// === Paths & Constants ===
if (!defined('BUGMUG_PATH')) define('BUGMUG_PATH', plugin_dir_path(__FILE__));
if (!defined('BUGMUG_URL'))  define('BUGMUG_URL',  plugin_dir_url(__FILE__));
if (!defined('BUGMUG_VER'))  define('BUGMUG_VER',  '0.1.1');

// Slugs
if (!defined('BUGMUG_CPT'))         define('BUGMUG_CPT',         'bugmug_issue');
if (!defined('BUGMUG_TAX_STATUS'))  define('BUGMUG_TAX_STATUS',  'bugmug_status');
if (!defined('BUGMUG_TAX_PRIO'))    define('BUGMUG_TAX_PRIO',    'bugmug_priority');
if (!defined('BUGMUG_TAX_RES'))     define('BUGMUG_TAX_RES',     'bugmug_resolution');
if (!defined('BUGMUG_TAX_TYPE'))    define('BUGMUG_TAX_TYPE',    'bugmug_type');
if (!defined('BUGMUG_OPTION'))      define('BUGMUG_OPTION',      'bugmug_settings');

// === Helpers ===
function bugmug_now_ts(){ return current_time('timestamp'); }
function bugmug_post_age_days($post){ $created = get_post_time('U', true, $post); return max(0, floor((bugmug_now_ts() - (int)$created)/DAY_IN_SECONDS)); }
function bugmug_is_open_status_slug($slug){ return in_array($slug, ['open','in_progress','needs_info'], true); }
function bugmug_get_single_term_slug($post_id, $tax){ $t = wp_get_post_terms($post_id, $tax, ['fields'=>'slugs']); return (!empty($t) && !is_wp_error($t)) ? $t[0] : ''; }
function bugmug_status_hash($post_id){
	$s = bugmug_get_single_term_slug($post_id, BUGMUG_TAX_STATUS);
	$r = bugmug_get_single_term_slug($post_id, BUGMUG_TAX_RES);
	return md5($s.'|'.$r);
}

// === Register CPT & Taxonomies ===
add_action('init', 'bugmug_register_cpt_tax');
function bugmug_register_cpt_tax() {
	register_post_type(BUGMUG_CPT, [
		'labels' => [
			'name' => __('Issues', 'bugmug'),
			'singular_name' => __('Issue', 'bugmug'),
			'add_new' => __('Neues Issue', 'bugmug'),
			'add_new_item' => __('Issue erstellen', 'bugmug'),
			'edit_item' => __('Issue bearbeiten', 'bugmug'),
			'new_item' => __('Neues Issue', 'bugmug'),
			'view_item' => __('Issue ansehen', 'bugmug'),
			'search_items' => __('Issues durchsuchen', 'bugmug'),
			'not_found' => __('Keine Issues gefunden', 'bugmug'),
		],
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'map_meta_cap'    => true,
		'capability_type' => [BUGMUG_CPT, BUGMUG_CPT.'s'],
		'supports'        => ['title','editor','author','comments'],
		'menu_icon'       => 'dashicons-flag',
		'show_in_rest'    => false, // Classic Editor only
	]);

	// Status
	register_taxonomy(BUGMUG_TAX_STATUS, BUGMUG_CPT, [
		'hierarchical' => false,
		'labels' => [ 'name' => __('Status','bugmug'), 'singular_name' => __('Status','bugmug') ],
		'show_ui' => true,
		'show_in_rest' => false,
		'meta_box_cb' => false, // eigene Radio-Box
	]);
	// Priorität
	register_taxonomy(BUGMUG_TAX_PRIO, BUGMUG_CPT, [
		'hierarchical' => false,
		'labels' => [ 'name' => __('Priorität','bugmug'), 'singular_name' => __('Priorität','bugmug') ],
		'show_ui' => true,
		'show_in_rest' => false,
		'meta_box_cb' => false,
	]);
	// Ergebnis / Resolution
	register_taxonomy(BUGMUG_TAX_RES, BUGMUG_CPT, [
		'hierarchical' => false,
		'labels' => [ 'name' => __('Ergebnis','bugmug'), 'singular_name' => __('Ergebnis','bugmug') ],
		'show_ui' => true,
		'show_in_rest' => false,
		'meta_box_cb' => false,
	]);
	// Typ: Bug, Feature, Verbesserung
	register_taxonomy(BUGMUG_TAX_TYPE, BUGMUG_CPT, [
		'hierarchical' => false,
		'labels' => [ 'name' => __('Typ','bugmug'), 'singular_name' => __('Typ','bugmug') ],
		'show_ui' => true,
		'show_in_rest' => false,
		'meta_box_cb' => false,
	]);

	bugmug_maybe_insert_terms();
}

function bugmug_maybe_insert_terms(){
	$defs = [
		BUGMUG_TAX_STATUS => [ 'open'=>'Offen', 'in_progress'=>'In Bearbeitung', 'needs_info'=>'Weitere Infos nötig', 'done'=>'Erledigt', 'closed'=>'Geschlossen' ],
		BUGMUG_TAX_PRIO   => [ 'high'=>'Hoch', 'medium'=>'Mittel', 'low'=>'Niedrig' ],
		BUGMUG_TAX_RES    => [ 'fixed'=>'Behoben', 'not_a_bug'=>'Kein Fehler', 'wont_do'=>'Wunsch nicht möglich' ],
		BUGMUG_TAX_TYPE   => [ 'bug'=>'Bug Report', 'feature'=>'Feature Request', 'improvement'=>'Verbesserung' ],
	];
	foreach ($defs as $tax => $map) {
		foreach ($map as $slug => $name) {
			if (!term_exists($slug, $tax)) { wp_insert_term($name, $tax, ['slug'=>$slug]); }
		}
	}
}

// === Capabilities for roles ===
add_action('admin_init', 'bugmug_add_caps_for_roles');
function bugmug_add_caps_for_roles(){
	$roles = ['administrator','editor','author'];
	foreach ($roles as $role_name) {
		$role = get_role($role_name); if (!$role) continue;
		$caps = [
			'read' => true,
			'read_'.BUGMUG_CPT => true,
			'read_private_'.BUGMUG_CPT.'s' => true,
			'edit_'.BUGMUG_CPT => true,
			'edit_'.BUGMUG_CPT.'s' => true,
			'edit_others_'.BUGMUG_CPT.'s' => ($role_name!=='author'),
			'publish_'.BUGMUG_CPT.'s' => true,
			'delete_'.BUGMUG_CPT => true,
			'delete_'.BUGMUG_CPT.'s' => true,
			'delete_others_'.BUGMUG_CPT.'s' => ($role_name!=='author'),
		];
		foreach ($caps as $cap=>$grant) { if ($grant && !$role->has_cap($cap)) $role->add_cap($cap); }
	}
}

// === Classic Editor only for this CPT ===
add_filter('use_block_editor_for_post_type', 'bugmug_force_classic_for_cpt', 10, 2);
function bugmug_force_classic_for_cpt($use, $post_type){ return ($post_type===BUGMUG_CPT) ? false : $use; }

// === Admin Header + Styles ===
add_action('admin_enqueue_scripts', 'bugmug_admin_assets');
function bugmug_admin_assets(){
	if (!function_exists('get_current_screen')) return;
	$screen = get_current_screen(); if (!$screen) return;
	$is_bugmug = ($screen->post_type===BUGMUG_CPT) || ($screen->id==='bugmug_page_bugmug-settings') || ($screen->id==='edit-'.BUGMUG_CPT);
	if ($is_bugmug) {
		wp_enqueue_style('bugmug-admin', trailingslashit(BUGMUG_URL).'css/styles.css', [], BUGMUG_VER);
	}
}


add_filter('admin_body_class', 'bugmug_admin_body_class');
function bugmug_admin_body_class($classes){
	if (!function_exists('get_current_screen')) return $classes;
	$screen = get_current_screen();
	if ($screen && ($screen->post_type===BUGMUG_CPT || $screen->id==='bugmug_page_bugmug-settings')) $classes .= ' bugmug-has-header';
	return $classes;
}

// === Admin List Styling (row highlights + zebra) ===
add_action('admin_head','bugmug_admin_row_styles');
function bugmug_admin_row_styles(){
	if (!function_exists('get_current_screen')) return; $s = get_current_screen(); if(!$s) return;
	$is_list = ($s->id === 'edit-'.BUGMUG_CPT);
	if(!$is_list) return;
	echo "<style>
	/* Zebra rows */
	.post-type-".BUGMUG_CPT." table.wp-list-table tbody tr:nth-child(odd){background:#ffffff}
	.post-type-".BUGMUG_CPT." table.wp-list-table tbody tr:nth-child(even){background:#f7f7f7}

	/* Badge Farben für Typ */
	.post-type-".BUGMUG_CPT." .column-bugmug_type .term-badge.type-bug{background:#ef4444;color:#fff}
	.post-type-".BUGMUG_CPT." .column-bugmug_type .term-badge.type-feature{background:#10b981;color:#fff}

	/* Row-Highlight mit :has() (moderne Browser) */
	.post-type-".BUGMUG_CPT." table.wp-list-table tbody tr:has(.column-bugmug_type .term-badge.type-bug){background:#fee2e2 !important}
	.post-type-".BUGMUG_CPT." table.wp-list-table tbody tr:has(.column-bugmug_type .term-badge.type-feature){background:#dcfce7 !important}

	/* Fallback-Klassen (werden per JS gesetzt) */
	.post-type-".BUGMUG_CPT." table.wp-list-table tbody tr.bugmug-type-bug{background:#fee2e2 !important}
	.post-type-".BUGMUG_CPT." table.wp-list-table tbody tr.bugmug-type-feature{background:#dcfce7 !important}

	/* leichte Hover-Markierung */
	.post-type-".BUGMUG_CPT." table.wp-list-table tbody tr:hover{outline:1px dashed rgba(0,0,0,.06)}
	</style>";
}

// JS-Fallback: fügt Klassen an TR je nach Typ-Badge an (falls :has nicht unterstützt)
add_action('admin_print_footer_scripts','bugmug_admin_row_highlight_js', 1001);
function bugmug_admin_row_highlight_js(){
	if (!function_exists('get_current_screen')) return; $s = get_current_screen(); if(!$s || $s->id!=='edit-'.BUGMUG_CPT) return;
	echo "<script>(function(){
  function supportsHas(){ try{ return CSS && CSS.supports && CSS.supports('selector(:has(*))'); }catch(e){ return false; } }
  function mark(){
	document.querySelectorAll('.wp-list-table tbody tr').forEach(function(tr){
	  tr.classList.remove('bugmug-type-bug','bugmug-type-feature');
	  var isBug = tr.querySelector('.column-bugmug_type .term-badge.type-bug');
	  var isFeature = tr.querySelector('.column-bugmug_type .term-badge.type-feature');
	  if(isBug) tr.classList.add('bugmug-type-bug');
	  if(isFeature) tr.classList.add('bugmug-type-feature');
	});
  }
  function init(){ if(supportsHas()) return; mark(); if('MutationObserver' in window){ var obs=new MutationObserver(mark); var list=document.getElementById('the-list'); if(list) obs.observe(list,{childList:true,subtree:true}); } }
  document.addEventListener('DOMContentLoaded', init);
})();</script>";
}


// Render Header **nach** allen WP-Meldungen
// (verlegt in stabile Hooks, siehe unten)
// add_action('admin_notices', 'bugmug_admin_header', 1000);
 
function bugmug_render_header_block(){
	if (!function_exists('get_current_screen')) return;
	$screen = get_current_screen(); if (!$screen) return;
	// Rendering erfolgt nur, wenn aufgerufen — keine zusätzliche Screen-Prüfung hier.

	$logo = apply_filters('bugmug_logo_url', trailingslashit(BUGMUG_URL).'pics/bugmug-logo.svg');
	$title = 'BugMug';
	$subtitle = __('WordPress Issue Tracker','bugmug');
	$links = [
		['href'=>admin_url('post-new.php?post_type='.BUGMUG_CPT),'label'=>__('Neues Issue','bugmug'),'class'=>'button-primary'],
		['href'=>admin_url('edit.php?post_type='.BUGMUG_CPT),'label'=>__('Alle Issues','bugmug'),'class'=>'button'],
		['href'=>admin_url('edit.php?post_type='.BUGMUG_CPT.'&page=bugmug-settings'),'label'=>__('Einstellungen','bugmug'),'class'=>'button'],
	];
	$header_tpl = trailingslashit(BUGMUG_PATH).'inc/admin-header.php';
	if (file_exists($header_tpl)) {
		include $header_tpl; // nutzt $logo, $title, $subtitle, $links
	} else {
		echo '<div class="bugmug-admin-header">'
			.'<div class="bugmug-header-left">'
			.  '<img class="bugmug-logo" src="'.esc_url($logo).'" alt="BugMug" onerror="this.style.display=\'none\'">'
			.  '<div class="bugmug-title"><h1>BugMug</h1><p>'.esc_html($subtitle).'</p></div>'
			.'</div>'
			.'<div class="bugmug-header-actions">'
			.  '<a class="button button-primary" href="'.esc_url(admin_url('post-new.php?post_type='.BUGMUG_CPT)).'">'.esc_html__('Neues Issue','bugmug').'</a> '
			.  '<a class="button" href="'.esc_url(admin_url('edit.php?post_type='.BUGMUG_CPT)).'">'.esc_html__('Alle Issues','bugmug').'</a> '
			.  '<a class="button" href="'.esc_url(admin_url('edit.php?post_type='.BUGMUG_CPT.'&page=bugmug-settings')).'">'.esc_html__('Einstellungen','bugmug').'</a>'
			.'</div>'
			.'</div>';
	}
}

// Feste Platzierung des Headers in stabilen Hooks
// Header direkt nach den Admin-Notices, aber noch vor Filter/Search
add_action('admin_notices','bugmug_header_on_list', 9999);
function bugmug_header_on_list(){
	if (!function_exists('get_current_screen')) return;
	$s = get_current_screen();
	if ($s && $s->id === 'edit-'.BUGMUG_CPT) {
		bugmug_render_header_block();
	}
}

add_action('edit_form_top','bugmug_header_in_edit'); // beim Einzel-Editor, direkt unter Notices
function bugmug_header_in_edit($post){ if($post->post_type !== BUGMUG_CPT) return; bugmug_render_header_block(); }

add_action('admin_notices','bugmug_header_in_settings'); // Settings-Seite
function bugmug_header_in_settings(){ if(!function_exists('get_current_screen')) return; $s=get_current_screen(); if($s && $s->id==='bugmug_issue_page_bugmug-settings') bugmug_render_header_block(); }

// footer notes
// === Footer (Name, Version aus Header, Copyright, GitHub) ===
if (!function_exists('bugmug_plugin_data')) {
	function bugmug_plugin_data(){
		static $data = null;
		if ($data !== null) return $data;
		if ( ! function_exists('get_plugin_data') ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$data = get_plugin_data(__FILE__, false, false);
		return $data;
	}
	function bugmug_plugin_version(){
		$d = bugmug_plugin_data();
		return !empty($d['Version']) ? $d['Version'] : (defined('BUGMUG_VER') ? BUGMUG_VER : '');
	}
	function bugmug_repo_url(){
		$d = bugmug_plugin_data();
		$uri = !empty($d['PluginURI']) ? $d['PluginURI'] : '';
		if (!$uri) { $o = get_option(BUGMUG_OPTION); if (!empty($o['repo_url'])) $uri = $o['repo_url']; }
		if (!$uri) $uri = 'https://github.com/youruser/bugmug';
		return apply_filters('bugmug_repo_url', $uri);
	}
}
function bugmug_is_our_screen(){
	if (!function_exists('get_current_screen')) return false;
	$s = get_current_screen(); if(!$s) return false;
	return ($s->post_type===BUGMUG_CPT) || ($s->id === 'edit-'.BUGMUG_CPT) || (strpos($s->id,'bugmug-settings') !== false);
}

add_action('admin_init','bugmug_setup_footer_filters');
function bugmug_setup_footer_filters(){
	add_filter('admin_footer_text','bugmug_footer_left', 99);
	add_filter('update_footer','bugmug_footer_right', 99);
}

function bugmug_footer_left($text){
	if (!bugmug_is_our_screen()) return $text;

	$name = bugmug_plugin_data()['Name'] ?? 'BugMug';
	$ver  = bugmug_plugin_version();
	$year = date_i18n('Y');
	$repo = esc_url( bugmug_repo_url() );
	$logo = esc_url( apply_filters('bugmug_logo_url', trailingslashit(BUGMUG_URL).'pics/bugmug-logo.svg') );

	// links im Footer (WordPress erlaubt HTML hier)
	return '<span id="bugmug-footer">'
		 . '<img src="'.$logo.'" alt="" style="height:14px;vertical-align:-3px;margin-right:6px">'
		 . esc_html($name).' <strong>v'.esc_html($ver).'</strong> • © '.$year.' codekeks.de • '
		 . '<a href="https://codekeks.de" target="_blank" rel="noopener">Andreas Grzybowski</a> • '
		 . '<a href="'.$repo.'" target="_blank" rel="noopener">GitHub</a><br>'
		 . 'Dir gefällt <strong>BugMug</strong>? Bitte gib uns eine <a href="#" target="_blank">★★★★★</a> Bewertung. Vielen Dank für deine Unterstützung!'

		 . '</span>';
}

function bugmug_footer_right($text){
	// rechte Seite lassen wir WordPress-Standard (Version etc.)
	// Nur auf unseren Screens könnten wir optional etwas anhängen.
	return $text;
}


// === Metaboxen (Reporter/Umgebung & Details) ===
add_action('add_meta_boxes', 'bugmug_register_metaboxes');
function bugmug_register_metaboxes(){
	add_meta_box('bugmug_reporter', __('Reporter & Umgebung','bugmug'), 'bugmug_box_reporter', BUGMUG_CPT, 'side');
	add_meta_box('bugmug_details', __('Repro‑Schritte & Kontext','bugmug'), 'bugmug_box_details', BUGMUG_CPT, 'normal');
}
function bugmug_box_reporter($post){
	wp_nonce_field('bugmug_save','bugmug_nonce');
	$email = esc_attr(get_post_meta($post->ID,'_bugmug_email',true));
	$browser = esc_attr(get_post_meta($post->ID,'_bugmug_browser',true));
	$os = esc_attr(get_post_meta($post->ID,'_bugmug_os',true));
	$url = esc_url(get_post_meta($post->ID,'_bugmug_url',true));
	echo '<p><label>'.__('E‑Mail (für Rückfragen)','bugmug').'<br><input type="email" name="bugmug_email" value="'.$email.'" class="widefat"></label></p>';
	echo '<p><label>Browser<br><input type="text" name="bugmug_browser" value="'.$browser.'" class="widefat"></label></p>';
	echo '<p><label>OS / Gerät<br><input type="text" name="bugmug_os" value="'.$os.'" class="widefat"></label></p>';
	echo '<p><label>Betroffene URL<br><input type="url" name="bugmug_url" value="'.$url.'" class="widefat"></label></p>';
}
function bugmug_box_details($post){
	$steps = esc_textarea(get_post_meta($post->ID,'_bugmug_steps',true));
	echo '<p><label>'.__('Schritte zum Reproduzieren','bugmug').'<br><textarea name="bugmug_steps" class="widefat" rows="6">'.$steps.'</textarea></label></p>';
	echo '<p class="description">'.__('Tipp: Nutze Kommentare für Rückfragen und Verlauf.','bugmug').'</p>';
}
add_action('save_post_'.BUGMUG_CPT, 'bugmug_save_meta');
function bugmug_save_meta($post_id){
	if (!isset($_POST['bugmug_nonce']) || !wp_verify_nonce($_POST['bugmug_nonce'],'bugmug_save')) return;
	if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
	if (!current_user_can('edit_post',$post_id)) return;
	$map = [ '_bugmug_email'=>FILTER_SANITIZE_EMAIL, '_bugmug_browser'=>FILTER_SANITIZE_SPECIAL_CHARS, '_bugmug_os'=>FILTER_SANITIZE_SPECIAL_CHARS, '_bugmug_url'=>FILTER_SANITIZE_URL ];
	foreach ($map as $meta=>$filter){ $key = ltrim($meta,'_'); if(isset($_POST[$key])) update_post_meta($post_id,$meta,filter_var($_POST[$key],$filter)); }
	if (isset($_POST['bugmug_steps'])) update_post_meta($post_id,'_bugmug_steps', wp_kses_post($_POST['bugmug_steps']));

	bugmug_maybe_auto_close_on_resolution($post_id);
	bugmug_maybe_notify_reporter_on_status_change($post_id);
}

// === Admin Columns ===
add_filter('manage_'.BUGMUG_CPT.'_posts_columns','bugmug_columns');
function bugmug_columns($cols){
	$new=[]; 
	$new['cb']=$cols['cb'];
	$new['bugmug_id'] = __('ID','bugmug');
	$new['title']=__('Titel','bugmug');
	$new['bugmug_type']=__('Typ','bugmug');
	$new['bugmug_status']=__('Status','bugmug');
	$new['bugmug_priority']=__('Priorität','bugmug');
	$new['bugmug_resolution']=__('Ergebnis','bugmug');
	//$new['bugmug_created']=__('Erstellt','bugmug');
	$new['bugmug_open_for']=__('Offen seit','bugmug');
	$new['author']=$cols['author']; 
	$new['date']=$cols['date']; 
	return $new;
}
add_action('manage_'.BUGMUG_CPT.'_posts_custom_column','bugmug_column_content',10,2);
function bugmug_column_content($col,$post_id){
	if ($col==='bugmug_id') { echo '#'.(int)$post_id; return; }
	if ($col==='bugmug_created') { echo esc_html( get_the_time( get_option('date_format'), $post_id ) ); return; }
	if ($col==='bugmug_open_for') {
		$status = bugmug_get_single_term_slug($post_id, BUGMUG_TAX_STATUS);
		if ($status && !bugmug_is_open_status_slug($status)) { echo '—'; return; }
		$days = bugmug_post_age_days($post_id);
		$o = get_option(BUGMUG_OPTION); $sla = isset($o['sla_days']) ? (int)$o['sla_days'] : 14;
		$cls = ($days > $sla) ? ' style="color:#b91c1c;font-weight:700;"' : '';
		echo '<span'.$cls.'>'.sprintf(_n('%s Tag','%s Tage',$days,'bugmug'), number_format_i18n($days)).'</span>';
		return;
	}
	if (in_array($col, ['bugmug_status','bugmug_priority','bugmug_resolution','bugmug_type'], true)){
		$tax = ($col==='bugmug_status')?BUGMUG_TAX_STATUS:(($col==='bugmug_priority')?BUGMUG_TAX_PRIO:(($col==='bugmug_resolution')?BUGMUG_TAX_RES:BUGMUG_TAX_TYPE));
		$terms = get_the_terms($post_id,$tax); if(empty($terms)||is_wp_error($terms)){ echo '—'; return; }
		$badges=[]; foreach($terms as $t){
			$cls='';
			if($tax===BUGMUG_TAX_STATUS) $cls='status-'.$t->slug; 
			if($tax===BUGMUG_TAX_PRIO)   $cls='priority-'.$t->slug; 
			if($tax===BUGMUG_TAX_RES)    $cls='resolution-'.$t->slug;
			if($tax===BUGMUG_TAX_TYPE)   $cls='type-'.$t->slug;
			$badges[]='<span class="term-badge '.esc_attr($cls).'">'.esc_html($t->name).'</span>';
		}
		echo implode(' ',$badges); return;
	}
}

// === Radio UI für Taxonomien ===
add_action('admin_menu','bugmug_remove_default_tax_boxes');
function bugmug_remove_default_tax_boxes(){
	foreach([BUGMUG_TAX_STATUS,BUGMUG_TAX_PRIO,BUGMUG_TAX_RES,BUGMUG_TAX_TYPE] as $tax){
		remove_meta_box('tagsdiv-'.$tax, BUGMUG_CPT, 'side');
	}
}
add_action('add_meta_boxes','bugmug_add_radio_tax_metaboxes');
function bugmug_add_radio_tax_metaboxes(){
	add_meta_box('bugmug_status_box', __('Status','bugmug'), function($post){ bugmug_render_tax_radio_box($post, BUGMUG_TAX_STATUS); }, BUGMUG_CPT, 'side');
	add_meta_box('bugmug_priority_box', __('Priorität','bugmug'), function($post){ bugmug_render_tax_radio_box($post, BUGMUG_TAX_PRIO); }, BUGMUG_CPT, 'side');
	add_meta_box('bugmug_resolution_box', __('Ergebnis','bugmug'), function($post){ bugmug_render_tax_radio_box($post, BUGMUG_TAX_RES); }, BUGMUG_CPT, 'side');
	add_meta_box('bugmug_type_box', __('Typ','bugmug'), function($post){ bugmug_render_tax_radio_box($post, BUGMUG_TAX_TYPE); }, BUGMUG_CPT, 'side');
}
function bugmug_render_tax_radio_box($post,$taxonomy){
	$terms = get_terms(['taxonomy'=>$taxonomy,'hide_empty'=>false]);
	if(is_wp_error($terms)||empty($terms)){ echo '<p>'.__('Keine Begriffe.','bugmug').'</p>'; return; }
	wp_nonce_field('bugmug_tax_radio_'.$taxonomy, 'bugmug_tax_radio_nonce_'.$taxonomy);
	$current = wp_get_object_terms($post->ID,$taxonomy,['fields'=>'ids']); $current_id = (!empty($current)&&!is_wp_error($current))? (int)$current[0] : 0;
	echo '<div class="bugmug-tax-radio">';
	foreach($terms as $t){ $checked = checked($current_id,$t->term_id,false); echo '<p><label><input type="radio" name="bugmug_tax_'.$taxonomy.'" value="'.esc_attr($t->term_id).'" '.$checked.'> '.esc_html($t->name).'</label></p>'; }
	echo '</div>';
}
add_action('save_post_'.BUGMUG_CPT,'bugmug_save_tax_radios');
function bugmug_save_tax_radios($post_id){
	foreach([BUGMUG_TAX_STATUS,BUGMUG_TAX_PRIO,BUGMUG_TAX_RES,BUGMUG_TAX_TYPE] as $tax){
		if(!isset($_POST['bugmug_tax_radio_nonce_'.$tax])||!wp_verify_nonce($_POST['bugmug_tax_radio_nonce_'.$tax],'bugmug_tax_radio_'.$tax)) continue;
		if(isset($_POST['bugmug_tax_'.$tax])){ $term_id=(int)$_POST['bugmug_tax_'.$tax]; $term=get_term($term_id,$tax); if($term&&!is_wp_error($term)) wp_set_object_terms($post_id,[$term_id],$tax,false); }
	}
}

// === Shortcodes ===
add_shortcode('bugmug_submit','bugmug_submit_shortcode');
function bugmug_submit_shortcode($atts){
	$atts = shortcode_atts(['default_status'=>'open','default_priority'=>'medium','default_type'=>'bug'], $atts,'bugmug_submit');
	$msg='';
	if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['bugmug_front_nonce'])){
		if(wp_verify_nonce($_POST['bugmug_front_nonce'],'bugmug_front_submit') && empty($_POST['hp_field'])){
			$title = sanitize_text_field($_POST['title']??'');
			$content = wp_kses_post($_POST['content']??'');
			$prio_post = sanitize_text_field($_POST['priority']??'');
			$type_post = sanitize_text_field($_POST['type']??'');
			if($title){
				$post_id = wp_insert_post(['post_type'=>BUGMUG_CPT,'post_title'=>$title,'post_content'=>$content,'post_status'=>'publish']);
				if($post_id && !is_wp_error($post_id)){
					update_post_meta($post_id,'_bugmug_email', sanitize_email($_POST['email']??''));
					update_post_meta($post_id,'_bugmug_browser', sanitize_text_field($_POST['browser']??''));
					update_post_meta($post_id,'_bugmug_os', sanitize_text_field($_POST['os']??''));
					update_post_meta($post_id,'_bugmug_url', esc_url_raw($_POST['url']??''));
					update_post_meta($post_id,'_bugmug_steps', wp_kses_post($_POST['steps']??''));
					wp_set_object_terms($post_id, [$atts['default_status']], BUGMUG_TAX_STATUS, false);
					$prio = $prio_post? $prio_post : $atts['default_priority'];
					$type = $type_post? $type_post : $atts['default_type'];
					wp_set_object_terms($post_id, [$prio], BUGMUG_TAX_PRIO, false);
					wp_set_object_terms($post_id, [$type], BUGMUG_TAX_TYPE, false);
					update_post_meta($post_id, '_bugmug_status_hash', bugmug_status_hash($post_id));
					$msg = '<div class="bugmug-success">'.__('Danke! Dein Issue wurde erfasst.','bugmug').'</div>';
				} else { $msg = '<div class="bugmug-error">'.__('Fehler beim Erstellen.','bugmug').'</div>'; }
			} else { $msg = '<div class="bugmug-error">'.__('Titel ist erforderlich.','bugmug').'</div>'; }
		} else { $msg = '<div class="bugmug-error">'.__('Validierung fehlgeschlagen.','bugmug').'</div>'; }
	}
	ob_start(); echo $msg; ?>
	<form method="post" class="bugmug-form">
		<?php wp_nonce_field('bugmug_front_submit','bugmug_front_nonce'); ?>
		<input type="text" name="hp_field" style="display:none" tabindex="-1" autocomplete="off" />
		<p><label><?php _e('Titel','bugmug'); ?><br><input type="text" name="title" required class="widefat"></label></p>
		<p><label><?php _e('Beschreibung','bugmug'); ?><br><textarea name="content" rows="6" class="widefat"></textarea></label></p>
		<div class="bugmug-form-row">
			<p><label><?php _e('Typ','bugmug'); ?><br>
				<select name="type">
					<option value="bug"><?php _e('Bug Report','bugmug'); ?></option>
					<option value="feature"><?php _e('Feature Request','bugmug'); ?></option>
					<option value="improvement"><?php _e('Verbesserung','bugmug'); ?></option>
				</select>
			</label></p>
			<p><label><?php _e('Priorität','bugmug'); ?><br>
				<select name="priority">
					<option value="low"><?php _e('Niedrig','bugmug'); ?></option>
					<option value="medium" selected><?php _e('Mittel','bugmug'); ?></option>
					<option value="high"><?php _e('Hoch','bugmug'); ?></option>
				</select>
			</label></p>
		</div>
		<fieldset><legend><?php _e('Umgebung (optional)','bugmug'); ?></legend>
			<p><label>E‑Mail<br><input type="email" name="email" class="widefat"></label></p>
			<p><label>Browser<br><input type="text" name="browser" class="widefat"></label></p>
			<p><label>OS/Gerät<br><input type="text" name="os" class="widefat"></label></p>
			<p><label>URL<br><input type="url" name="url" class="widefat"></label></p>
			<p><label><?php _e('Repro‑Schritte','bugmug'); ?><br><textarea name="steps" rows="4" class="widefat"></textarea></label></p>
		</fieldset>
		<p><button type="submit" class="button button-primary"><?php _e('Issue melden','bugmug'); ?></button></p>
	</form>
	<style>
		.bugmug-form .widefat{width:100%}
		.bugmug-form-row{display:flex; gap:16px; align-items:flex-end;}
		.bugmug-form-row p{flex:1}
		.bugmug-success{background:#ecfdf5;border-left:4px solid #10b981;padding:8px}
		.bugmug-error{background:#fef2f2;border-left:4px solid #ef4444;padding:8px}
	</style>
	<?php return ob_get_clean();
}

add_shortcode('bugmug_list','bugmug_list_shortcode');
function bugmug_list_shortcode($atts){
	$atts = shortcode_atts(['status'=>'','priority'=>'','type'=>'','per_page'=>10], $atts,'bugmug_list');
	$tax_query=[];
	if($atts['status'])   $tax_query[]=['taxonomy'=>BUGMUG_TAX_STATUS,'field'=>'slug','terms'=>explode(',', $atts['status'])];
	if($atts['priority']) $tax_query[]=['taxonomy'=>BUGMUG_TAX_PRIO,'field'=>'slug','terms'=>explode(',', $atts['priority'])];
	if($atts['type'])     $tax_query[]=['taxonomy'=>BUGMUG_TAX_TYPE,'field'=>'slug','terms'=>explode(',', $atts['type'])];
	$q = new WP_Query(['post_type'=>BUGMUG_CPT,'posts_per_page'=>(int)$atts['per_page'],'tax_query'=>$tax_query]);
	$o = get_option(BUGMUG_OPTION); $sla = isset($o['sla_days']) ? (int)$o['sla_days'] : 14;
	ob_start(); echo '<div class="bugmug-list">';
	if($q->have_posts()){
		while($q->have_posts()){ $q->the_post();
			$id = get_the_ID();
			$status = bugmug_get_single_term_slug($id, BUGMUG_TAX_STATUS);
			$prio   = bugmug_get_single_term_slug($id, BUGMUG_TAX_PRIO);
			$type   = bugmug_get_single_term_slug($id, BUGMUG_TAX_TYPE);
			$days   = bugmug_post_age_days($id);
			$age_cls = (bugmug_is_open_status_slug($status) && $days>$sla) ? ' age-danger' : '';
			echo '<article class="bugmug-item">';
			echo '<h3><a href="'.esc_url(get_permalink()).'">#'.(int)$id.' – '.esc_html(get_the_title()).'</a></h3>';
			echo '<div class="meta">';
			if($type)   echo '<span class="badge type-'.esc_attr($type).'">'.esc_html(ucfirst($type)).'</span> ';
			if($status) echo '<span class="badge status-'.esc_attr($status).'">'.esc_html(ucfirst(str_replace('_',' ',$status))).'</span> ';
			if($prio)   echo '<span class="badge prio-'.esc_attr($prio).'">'.esc_html(ucfirst($prio)).'</span>';
			echo '</div>';
			echo '<p class="bugmug-meta-row">'.sprintf(__('Erstellt am %s','bugmug'), esc_html(get_the_time(get_option('date_format')))).' · <span class="age'.$age_cls.'">'.sprintf(_n('%s Tag offen','%s Tage offen',$days,'bugmug'), number_format_i18n($days)).'</span></p>';
			echo '<p>'.esc_html(wp_trim_words(get_the_excerpt(),24)).'</p>';
			echo '</article>';
		}
		wp_reset_postdata();
	} else { _e('Keine Issues vorhanden.','bugmug'); }
	echo '</div>'; ?>
	<style>
		.bugmug-list .badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;font-weight:600;margin-right:6px}
		.badge.status-open{background:#fde68a;color:#7a5200}
		.badge.status-in_progress{background:#bfdbfe;color:#0b3b7a}
		.badge.status-needs_info{background:#ddd6fe;color:#372f7a}
		.badge.status-done,.badge.status-closed{background:#bbf7d0;color:#065f46}
		.badge.prio-high{background:#fecaca;color:#7f1d1d}
		.badge.prio-medium{background:#fee2e2;color:#7a3030}
		.badge.prio-low{background:#e5e7eb;color:#111827}
		.badge.type-bug{background:#fee2e2;color:#7a3030}
		.badge.type-feature{background:#dbeafe;color:#0b3b7a}
		.badge.type-improvement{background:#e5e7eb;color:#111827}
		.bugmug-item{border-bottom:1px solid #eee;padding:10px 0}
		.bugmug-meta-row .age-danger{color:#b91c1c;font-weight:700}
	</style>
	<?php return ob_get_clean();
}

// === REST API ===
add_action('rest_api_init','bugmug_register_rest');
function bugmug_register_rest(){
	register_rest_route('bugmug/v1','/issues',[
		['methods'=>'GET','callback'=>'bugmug_rest_list_issues','permission_callback'=>'__return_true'],
		['methods'=>'POST','callback'=>'bugmug_rest_create_issue','permission_callback'=>function(){ return current_user_can('edit_posts'); }],
	]);
}
function bugmug_rest_list_issues($req){
	$q = new WP_Query(['post_type'=>BUGMUG_CPT,'posts_per_page'=>20]);
	$items=[]; while($q->have_posts()){ $q->the_post(); $items[]=[
		'id'=>get_the_ID(), 'title'=>get_the_title(),
		'status'=>wp_get_post_terms(get_the_ID(),BUGMUG_TAX_STATUS,['fields'=>'names']),
		'priority'=>wp_get_post_terms(get_the_ID(),BUGMUG_TAX_PRIO,['fields'=>'names']),
		'resolution'=>wp_get_post_terms(get_the_ID(),BUGMUG_TAX_RES,['fields'=>'names']),
		'type'=>wp_get_post_terms(get_the_ID(),BUGMUG_TAX_TYPE,['fields'=>'names']),
		'created'=>get_the_time('c'),
		'open_days'=>bugmug_post_age_days(get_the_ID()),
		'link'=>get_permalink(),
	]; }
	wp_reset_postdata(); return rest_ensure_response($items);
}
function bugmug_rest_create_issue($req){
	$title=sanitize_text_field($req['title']??''); if(!$title) return new WP_Error('bugmug_no_title','Titel erforderlich',['status'=>400]);
	$content = wp_kses_post($req['content']??'');
	$post_id = wp_insert_post(['post_type'=>BUGMUG_CPT,'post_title'=>$title,'post_content'=>$content,'post_status'=>'publish']);
	if(is_wp_error($post_id)) return $post_id;
	if(!empty($req['status']))   wp_set_object_terms($post_id, [$req['status']], BUGMUG_TAX_STATUS, false);
	if(!empty($req['priority'])) wp_set_object_terms($post_id, [$req['priority']], BUGMUG_TAX_PRIO,   false);
	if(!empty($req['type']))     wp_set_object_terms($post_id, [$req['type']],     BUGMUG_TAX_TYPE,   false);
	update_post_meta($post_id, '_bugmug_status_hash', bugmug_status_hash($post_id));
	return rest_ensure_response(['id'=>$post_id]);
}

// === Settings Page ===
add_action('admin_menu','bugmug_settings_page');
function bugmug_settings_page(){
	add_submenu_page('edit.php?post_type='.BUGMUG_CPT, __('BugMug Einstellungen','bugmug'), __('Einstellungen','bugmug'), 'manage_options', 'bugmug-settings', 'bugmug_render_settings');
}
add_action('admin_init','bugmug_register_settings');
function bugmug_register_settings(){
	register_setting(BUGMUG_OPTION, BUGMUG_OPTION, 'bugmug_sanitize_settings');
	add_settings_section('bugmug_mail', __('Benachrichtigungen','bugmug'),'__return_false', BUGMUG_OPTION);
	add_settings_field('notify_to', __('E‑Mail Empfänger (Admin)','bugmug'),'bugmug_field_notify_to', BUGMUG_OPTION, 'bugmug_mail');
	add_settings_field('notify_reporter', __('Reporter bei Statusänderung benachrichtigen','bugmug'),'bugmug_field_notify_reporter', BUGMUG_OPTION, 'bugmug_mail');

	add_settings_section('bugmug_sla', __('SLA/Visualisierung','bugmug'),'__return_false', BUGMUG_OPTION);
	add_settings_field('sla_days', __('Tage bis rot (Offen‑Markierung)','bugmug'),'bugmug_field_sla_days', BUGMUG_OPTION, 'bugmug_sla');
	add_settings_field('auto_close_on_resolution', __('Bei Ergebnis automatisch schließen','bugmug'),'bugmug_field_auto_close', BUGMUG_OPTION, 'bugmug_sla');

	add_settings_section('bugmug_update', __('Updater','bugmug'),'__return_false', BUGMUG_OPTION);
	add_settings_field('repo_json', __('Release JSON URL','bugmug'),'bugmug_field_repo_json', BUGMUG_OPTION, 'bugmug_update');
	add_settings_field('repo_zip', __('ZIP URL (aktuelle Version)','bugmug'),'bugmug_field_repo_zip', BUGMUG_OPTION, 'bugmug_update');

	add_settings_section('bugmug_uninstall', __('Deinstallation','bugmug'),'__return_false', BUGMUG_OPTION);
	add_settings_field('delete_on_uninstall', __('Daten beim Deinstallieren löschen','bugmug'),'bugmug_field_delete_on_uninstall', BUGMUG_OPTION, 'bugmug_uninstall');
}
function bugmug_sanitize_settings($opts){
	$clean=[]; 
	$clean['notify_to']=sanitize_email($opts['notify_to']??'');
	$clean['notify_reporter']= !empty($opts['notify_reporter']) ? 1 : 0;
	$clean['sla_days']= max(0, (int)($opts['sla_days']??14));
	$clean['auto_close_on_resolution']= !empty($opts['auto_close_on_resolution']) ? 1 : 0;
	$clean['repo_json']=esc_url_raw($opts['repo_json']??'');
	$clean['repo_zip']=esc_url_raw($opts['repo_zip']??'');
	$clean['delete_on_uninstall']= !empty($opts['delete_on_uninstall']) ? 1 : 0;
	return $clean;
}
function bugmug_field_notify_to(){ $o=get_option(BUGMUG_OPTION); echo '<input type="email" name="'.BUGMUG_OPTION.'[notify_to]" value="'.esc_attr($o['notify_to']??'').'" class="regular-text">'; }
function bugmug_field_notify_reporter(){ $o=get_option(BUGMUG_OPTION); $chk = !empty($o['notify_reporter']) ? 'checked' : ''; echo '<label><input type="checkbox" name="'.BUGMUG_OPTION.'[notify_reporter]" value="1" '.$chk.'> '.__('E-Mail an Reporter senden, wenn sich Status/Ergebnis ändert.','bugmug').'</label>'; }
function bugmug_field_sla_days(){ $o=get_option(BUGMUG_OPTION); $val = isset($o['sla_days'])?(int)$o['sla_days']:14; echo '<input type="number" min="0" step="1" name="'.BUGMUG_OPTION.'[sla_days]" value="'.esc_attr($val).'" class="small-text"> '.__('Tage','bugmug'); }
function bugmug_field_auto_close(){ $o=get_option(BUGMUG_OPTION); $chk = !empty($o['auto_close_on_resolution']) ? 'checked' : ''; echo '<label><input type="checkbox" name="'.BUGMUG_OPTION.'[auto_close_on_resolution]" value="1" '.$chk.'> '.__('Wenn ein Ergebnis gesetzt wird, Status automatisch auf „Geschlossen“.','bugmug').'</label>'; }
function bugmug_field_repo_json(){ $o=get_option(BUGMUG_OPTION); echo '<input type="url" name="'.BUGMUG_OPTION.'[repo_json]" value="'.esc_attr($o['repo_json']??'').'" class="regular-text">'; }
function bugmug_field_repo_zip(){ $o=get_option(BUGMUG_OPTION); echo '<input type="url" name="'.BUGMUG_OPTION.'[repo_zip]" value="'.esc_attr($o['repo_zip']??'').'" class="regular-text">'; }
function bugmug_field_delete_on_uninstall(){ $o=get_option(BUGMUG_OPTION); $chk = !empty($o['delete_on_uninstall']) ? 'checked' : ''; echo '<label><input type="checkbox" name="'.BUGMUG_OPTION.'[delete_on_uninstall]" value="1" '.$chk.'> '.__('Ja, Inhalte/Begriffe/Optionen beim Löschen entfernen.','bugmug').'</label>'; }
function bugmug_render_settings(){ echo '<div class="wrap"><h1>BugMug – '.__('Einstellungen','bugmug').'</h1><form method="post" action="options.php">'; settings_fields(BUGMUG_OPTION); do_settings_sections(BUGMUG_OPTION); submit_button(); echo '</form></div>'; }

// === Email on new Issue ===
add_action('publish_'.BUGMUG_CPT,'bugmug_email_on_new_issue',10,2);
function bugmug_email_on_new_issue($post_id,$post){
	$o=get_option(BUGMUG_OPTION); $to = $o['notify_to']??get_option('admin_email'); if(!$to) return;
	$subject='[BugMug] '.__("Neues Issue:",'bugmug').' #'.$post_id.' – '.$post->post_title; $url=get_edit_post_link($post_id);
	$body = "Titel: {$post->post_title}
ID: #{$post_id}
URL: {$url}

".wp_strip_all_tags($post->post_content);
	wp_mail($to,$subject,$body);
}

// === Auto-close on resolution + notify reporter on status/resolution change ===
function bugmug_maybe_auto_close_on_resolution($post_id){
	$o = get_option(BUGMUG_OPTION); if (empty($o['auto_close_on_resolution'])) return;
	$res = bugmug_get_single_term_slug($post_id, BUGMUG_TAX_RES);
	if ($res){
		$status = bugmug_get_single_term_slug($post_id, BUGMUG_TAX_STATUS);
		if ($status !== 'closed'){
			wp_set_object_terms($post_id, ['closed'], BUGMUG_TAX_STATUS, false);
		}
	}
}
function bugmug_maybe_notify_reporter_on_status_change($post_id){
	$o = get_option(BUGMUG_OPTION); if (empty($o['notify_reporter'])) return;
	$email = get_post_meta($post_id,'_bugmug_email',true); if (!$email) return;
	$old = get_post_meta($post_id,'_bugmug_status_hash',true);
	$new = bugmug_status_hash($post_id);
	if (!$old){ update_post_meta($post_id,'_bugmug_status_hash',$new); return; }
	if ($old === $new) return; // keine Änderung

	$status_name = bugmug_get_single_term_slug($post_id, BUGMUG_TAX_STATUS);
	$res_name    = bugmug_get_single_term_slug($post_id, BUGMUG_TAX_RES);

	$subject='[BugMug] '.__("Status aktualisiert:",'bugmug').' #'.$post_id.' – '.get_the_title($post_id);
	$url = get_permalink($post_id);
	$body = "Hallo,

Dein Issue #{$post_id} (\"".get_the_title($post_id)."\") wurde aktualisiert.

"
		  . "Neuer Status: ".($status_name?:'-')."
"
		  . "Ergebnis: ".($res_name?:'-')."

"
		  . "Details: {$url}
";
	wp_mail($email, $subject, $body);
	update_post_meta($post_id,'_bugmug_status_hash',$new);
}

// === Simplified GitHub Updater ===
add_filter('pre_set_site_transient_update_plugins','bugmug_check_for_updates');
function bugmug_check_for_updates($transient){
	if(empty($transient->checked)) return $transient; $o=get_option(BUGMUG_OPTION); if(empty($o['repo_json'])) return $transient;
	$response = wp_remote_get($o['repo_json'], ['timeout'=>5]); if(is_wp_error($response)) return $transient;
	$data = json_decode(wp_remote_retrieve_body($response), true); if(empty($data['version'])||empty($data['download_url'])) return $transient;
	$plugin_file = plugin_basename(__FILE__); $current = $transient->checked[$plugin_file]??'0.0.0';
	if(version_compare($data['version'],$current,'>')){ $obj=new stdClass(); $obj->slug='bugmug'; $obj->plugin=$plugin_file; $obj->new_version=$data['version']; $obj->url='https://github.com/youruser/bugmug'; $obj->package=$data['download_url']; $transient->response[$plugin_file]=$obj; }
	return $transient;
}
add_filter('plugins_api','bugmug_plugins_api',10,3);
function bugmug_plugins_api($res,$action,$args){
	if($action!=='plugin_information'||empty($args->slug)||$args->slug!=='bugmug') return $res; $o=get_option(BUGMUG_OPTION);
	$data=['name'=>'BugMug – Issue Tracker','version'=>BUGMUG_VER,'sections'=>['description'=>'Leichter Issue‑Tracker für WordPress.']];
	if(!empty($o['repo_json'])){ $response=wp_remote_get($o['repo_json'],['timeout'=>5]); if(!is_wp_error($response)){ $j=json_decode(wp_remote_retrieve_body($response),true); if(!empty($j['changelog'])) $data['sections']['changelog']=$j['changelog']; if(!empty($j['version'])) $data['version']=$j['version']; }}
	return (object)$data;
}

