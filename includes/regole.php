<?php
/** Il blocco da incollare nelle direttive nginx aggiuntive del dominio. */

defined( 'ABSPATH' ) || exit;

function jef_cache_w3tc_conf() {
	return class_exists( '\W3TC\Util_Rule' ) ? \W3TC\Util_Rule::get_nginx_rules_path() : str_replace( '\\', '/', ABSPATH ) . 'nginx.conf';
}

function jef_cache_block() {
	$out  = array( '# JEF cache statica ' . JEF_CACHE_VER . ' - ' . home_url() . ' - generato da Strumenti > Cache statica', '' );
	$site = trim( jef_cache_opt( 'regole_sito' ) );
	if ( '' !== $site ) {
		array_push( $out, '# --- Regole di questo sito, convertite dai file .htaccess ---', $site, '' );
	}
	$deny = jef_cache_ht_deny_rules();
	if ( $deny ) {
		array_push( $out, '# --- Cartelle vietate da un .htaccess ---', ...$deny );
		$out[] = '';
	}
	// Copiate, non incluse: quel file lo può modificare il sito, e nginx lo leggerebbe con i propri permessi. Chi viola
	// il sito leggerebbe file del server, e un errore lì dentro bloccherebbe nginx per tutti i domini.
	$w3tc = trim( str_replace( "\r", '', (string) @file_get_contents( jef_cache_w3tc_conf() ) ) );
	if ( '' !== $w3tc ) {
		array_push( $out, '# --- Regole scritte da W3 Total Cache, copiate da nginx.conf ---', $w3tc, '' );
	}
	foreach ( array( 'cache', 'base' ) as $f ) {
		array_push( $out, trim( (string) file_get_contents( dirname( __DIR__ ) . '/nginx/' . $f . '.conf' ) ), '' );
	}
	return implode( "\n", $out );
}

/** Impronta delle regole, senza la prima riga: la versione del plugin da sola non obbliga a riapplicarle. */
function jef_cache_block_hash() {
	return md5( (string) strstr( jef_cache_block(), "\n" ) );
}

/** 'mai', 'cambiate' o 'attuali', secondo quello che l'utente ha dichiarato di aver applicato in Plesk. */
function jef_cache_block_state() {
	$h = jef_cache_opt( 'regole_attive' );
	return '' === $h ? 'mai' : ( jef_cache_block_hash() === $h ? 'attuali' : 'cambiate' );
}
