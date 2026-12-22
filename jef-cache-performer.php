<?php
/**
 * Plugin Name:       JEF Cache Performer
 * Plugin URI:        https://github.com/jef-srl/jef-cache-performer
 * Update URI:        https://github.com/jef-srl/jef-cache-performer
 * Description:       Misura quante pagine nginx serve senza PHP, spiega perché le altre arrivano a PHP e offre le correzioni, tutte spente all'inizio. Pannello in Strumenti → Cache statica. Lavora con W3 Total Cache (Disk: Enhanced).
 * Version:           0.9.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            JEF
 * Author URI:        https://github.com/jef-srl
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

// Di norma l'ha già caricato il mini mu-plugin, prima di tutti gli altri plugin.
require_once __DIR__ . '/includes/avvio.php';
require_once __DIR__ . '/includes/installazione.php';

register_activation_hook( __FILE__, 'jef_cache_activate' );
register_deactivation_hook( __FILE__, 'jef_cache_deactivate' );

// Il resto serve solo a bacheca, wp-cron e WP-CLI.
if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	foreach ( array( 'misura', 'w3tc', 'htaccess', 'regole', 'rapporto', 'pagina', 'aggiornamenti' ) as $jef_f ) {
		require_once __DIR__ . '/includes/' . $jef_f . '.php';
	}
}
