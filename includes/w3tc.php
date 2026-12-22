<?php
/** Impostazioni di base di W3 Total Cache: confronto, applicazione, ritorno indietro. */

defined( 'ABSPATH' ) || exit;

function jef_cache_w3tc_on() {
	return class_exists( '\W3TC\Dispatcher' );
}

function jef_cache_preset() {
	$c  = \W3TC\Dispatcher::config();
	// Parametri di tracciamento in più rispetto a quelli di W3TC: non cambiano la pagina.
	$qs = array( 'gad_source', 'gad_campaignid', 'gbraid', 'wbraid', 'srsltid', 'igsh', 'mibextid', 'yclid', 'ysclid', 'utm_source_platform', 'utm_creative_format', 'utm_marketing_tactic', '_hsenc', '_hsmi', 'brevo_campaign' );
	$std = class_exists( '\W3TC\PgCache_QsExempts' ) ? \W3TC\PgCache_QsExempts::get_qs_exempts() : array();
	return array(
		'pgcache.enabled'               => true,
		'pgcache.engine'                => 'file_generic', // Disk: Enhanced, l'unico servito da nginx senza PHP
		'pgcache.lifetime'              => max( 604800, $c->get_integer( 'pgcache.lifetime' ) ),
		'pgcache.file.gc'               => 86400,
		'pgcache.wp_cron'               => false,
		'allcache.wp_cron'              => false,
		'pgcache.cache.home'            => true,
		'pgcache.cache.feed'            => true,
		'pgcache.cache.ssl'             => true,
		'pgcache.cache.nginx_handle_xml' => true,
		'pgcache.cache.query'           => false,
		'pgcache.cache.404'             => false,          // nginx le servirebbe con stato 200
		'pgcache.reject.logged'         => true,
		'pgcache.late_init'             => false,
		'pgcache.debug'                 => false,
		'pgcache.purge.front_page'      => true,
		'pgcache.purge.home'            => true,
		'pgcache.purge.post'            => true,
		'pgcache.purge.terms'           => true,
		'pgcache.purge.feed.blog'       => true,
		'pgcache.accept.qs'             => array_values( array_unique( array_merge( $c->get_array( 'pgcache.accept.qs' ), $std, $qs ) ) ),
		'dbcache.enabled'               => false,
	);
}

/** Differenze: chiave => [ora, proposto]. */
function jef_cache_w3tc_diff() {
	$c    = \W3TC\Dispatcher::config();
	$diff = array();
	foreach ( jef_cache_preset() as $k => $v ) {
		$old = is_array( $v ) ? $c->get_array( $k ) : ( is_bool( $v ) ? $c->get_boolean( $k ) : ( is_int( $v ) ? $c->get_integer( $k ) : $c->get_string( $k ) ) );
		if ( is_array( $v ) ? array_diff( $v, $old ) : $old !== $v ) {
			$diff[ $k ] = array( $old, $v );
		}
	}
	return $diff;
}

/** Scrive i valori e rigenera le regole nginx. Restituisce un messaggio di errore, o '' se è andata bene. */
function jef_cache_w3tc_save( array $values ) {
	$c = \W3TC\Dispatcher::config();
	foreach ( $values as $k => $v ) {
		$c->set( $k, $v );
	}
	$c->save();
	return jef_cache_w3tc_rules();
}

/** Fa scrivere a W3TC le regole per nginx, anche quando il sito gira ancora dietro Apache. */
function jef_cache_w3tc_rules() {
	$soft                       = $_SERVER['SERVER_SOFTWARE'] ?? '';
	$_SERVER['SERVER_SOFTWARE'] = 'nginx';
	$err                        = '';
	try {
		\W3TC\Dispatcher::component( 'Root_Environment' )->fix_in_wpadmin( \W3TC\Dispatcher::config(), true );
	} catch ( \Throwable $e ) {
		$err = wp_strip_all_tags( method_exists( $e, 'getCombinedMessage' ) ? $e->getCombinedMessage() : $e->getMessage() );
	}
	$_SERVER['SERVER_SOFTWARE'] = $soft;
	delete_transient( 'jef_cache_nginx' );
	return $err;
}

function jef_cache_w3tc_apply() {
	$diff = jef_cache_w3tc_diff();
	if ( $diff ) {
		// Solo i valori cambiati: la configurazione completa può contenere password di Redis o CDN.
		$back = (array) get_option( 'jef_cache_w3tc_prima', array() );
		update_option( 'jef_cache_w3tc_prima', $back + array_map( static fn( $d ) => $d[0], $diff ), false );
	}
	return jef_cache_w3tc_save( array_map( static fn( $d ) => $d[1], $diff ) );
}

function jef_cache_w3tc_restore() {
	$back = (array) get_option( 'jef_cache_w3tc_prima', array() );
	delete_option( 'jef_cache_w3tc_prima' );
	return jef_cache_w3tc_save( $back );
}

/** Impostazioni che decidono cosa si svuota, da mostrare così come sono. */
function jef_cache_w3tc_purge() {
	$c   = \W3TC\Dispatcher::config();
	$out = array();
	foreach ( array( 'front_page', 'home', 'post', 'comments', 'author', 'terms', 'archive.daily', 'archive.monthly', 'archive.yearly', 'feed.blog', 'feed.comments', 'feed.author', 'feed.terms' ) as $k ) {
		if ( $c->get_boolean( 'pgcache.purge.' . $k ) ) {
			$out[] = $k;
		}
	}
	return array(
		'svuota'            => $out,
		'pagine di elenco'  => $c->get_integer( 'pgcache.purge.postpages_limit' ),
		'Additional pages'  => $c->get_array( 'pgcache.purge.pages' ),
		'durata (ore)'      => $c->get_integer( 'pgcache.lifetime' ) / 3600,
		'mai in cache'      => $c->get_array( 'pgcache.reject.uri' ),
		'cookie esclusi'    => $c->get_array( 'pgcache.reject.cookie' ),
	);
}
