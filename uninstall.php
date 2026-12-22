<?php
/** Eliminazione del plugin: via opzioni, registri e file. Le impostazioni di W3TC restano. */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'jef_cache', 'jef_cache_inizio', 'jef_cache_htaccess', 'jef_cache_w3tc_prima' ) as $jef_o ) {
	delete_option( $jef_o );
}
delete_transient( 'jef_cache_nginx' );
wp_clear_scheduled_hook( 'jef_cache_ora' );
@unlink( WPMU_PLUGIN_DIR . '/00-jef-cache.php' );

$jef_rm = static function ( $dir ) use ( &$jef_rm ) {
	foreach ( array_diff( (array) @scandir( $dir ), array( '.', '..', false ) ) as $f ) {
		$p = $dir . '/' . $f;
		is_dir( $p ) && ! is_link( $p ) ? $jef_rm( $p ) : @unlink( $p );
	}
	@rmdir( $dir );
};
foreach ( array( 'jef', 'jef-registro' ) as $jef_d ) {
	if ( is_dir( WP_CONTENT_DIR . '/cache/' . $jef_d ) ) {
		$jef_rm( WP_CONTENT_DIR . '/cache/' . $jef_d );
	}
}
