<?php
/** Attivazione, disattivazione e cura del mini mu-plugin. */

defined( 'ABSPATH' ) || exit;

function jef_cache_mu_file() {
	return WPMU_PLUGIN_DIR . '/00-jef-cache.php';
}

/** Installa o aggiorna il mini mu-plugin. Vero se è a posto. */
function jef_cache_mu_ok() {
	$src = dirname( __DIR__ ) . '/mu/00-jef-cache.php';
	$dst = jef_cache_mu_file();
	if ( is_file( $dst ) && md5_file( $src ) === md5_file( $dst ) ) {
		return true;
	}
	return wp_mkdir_p( WPMU_PLUGIN_DIR ) && @copy( $src, $dst );
}

function jef_cache_activate() {
	if ( is_multisite() ) {
		wp_die( 'JEF Cache Performer non supporta WordPress multisite.', '', array( 'back_link' => true ) );
	}
	jef_cache_mu_ok();
}

/** Toglie anche i file REST e 404: nessuno li svuoterebbe più, e nginx continuerebbe a servirli. */
function jef_cache_deactivate() {
	@unlink( jef_cache_mu_file() );
	wp_clear_scheduled_hook( 'jef_cache_ora' );
	delete_transient( 'jef_cache_nginx' );
	jef_cache_clear();
}

// Gli aggiornamenti non passano dall'attivazione: il file si controlla qui.
add_action( 'admin_init', 'jef_cache_mu_ok' );
add_action( 'jef_cache_ora', 'jef_cache_mu_ok', 1 );
