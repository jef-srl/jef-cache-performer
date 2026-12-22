<?php
/**
 * Plugin Name: JEF Cache Tuner (avvio)
 * Description: Installato e tolto dal plugin JEF Cache Tuner: non modificarlo. Avvia registro e correzioni prima degli altri plugin. Il nome comincia con 00- per vedere anche le richieste bloccate da altri mu-plugin.
 */

defined( 'ABSPATH' ) || exit;

// Durante un aggiornamento la cartella può mancare per qualche istante: in quel caso non si fa nulla.
if ( in_array( 'jef-cache-tuner/jef-cache-tuner.php', (array) get_option( 'active_plugins', array() ), true )
	&& is_file( WP_PLUGIN_DIR . '/jef-cache-tuner/includes/avvio.php' ) ) {
	require_once WP_PLUGIN_DIR . '/jef-cache-tuner/includes/avvio.php';
}
