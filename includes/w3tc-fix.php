<?php
/** Difetti di W3 Total Cache, solo quelli riprodotti. Per ognuno: versione provata e come si riproduce. */

defined( 'ABSPATH' ) || exit;

/*
 * "Additional pages" della Purge Policy, W3TC 2.11.1: Util_PageUrls::get_pages_urls() aggiunge sempre la barra
 * finale. Con i permalink senza barra la pagina servita (/eventi) resta in cache e si svuota solo /eventi/.
 */
add_filter( 'w3tc_pgcache_flush_post_queued_urls', static function ( $urls ) {
	if ( '/' === substr( (string) get_option( 'permalink_structure' ), -1 ) || ! class_exists( '\W3TC\Dispatcher' ) ) {
		return $urls;
	}
	foreach ( \W3TC\Dispatcher::config()->get_array( 'pgcache.purge.pages' ) as $page ) {
		if ( '' !== trim( $page, '/ ' ) && false === strpos( $page, '?' ) ) {
			$urls[] = get_home_url() . '/' . trim( $page, '/ ' );
		}
	}
	return $urls;
} );
