<?php
/** Ciò che deve partire prima degli altri plugin: opzioni, registro, correzioni. */

defined( 'ABSPATH' ) || exit;

const JEF_CACHE_VER  = '0.9.1'; // uguale a quella in jef-cache-performer.php: lo controlla il rilascio
const JEF_CACHE_DATI = WP_CONTENT_DIR . '/cache/jef-registro'; // registri e misure
const JEF_CACHE_FILE = WP_CONTENT_DIR . '/cache/jef';          // REST e 404 salvati

/** Opzioni del pannello, con i valori iniziali. */
function jef_cache_opt( $key = null ) {
	$o = array_merge(
		array(
			'soglia'        => 90,
			'c404'          => false,
			'rest'          => false,
			'rest_rotte'    => '',
			'sessione'      => false,
			'nonce'         => false,
			'regole_sito'   => '',
			'regole_attive' => '',
		),
		(array) get_option( 'jef_cache', array() )
	);
	return null === $key ? $o : $o[ $key ];
}

function jef_cache_set( array $new ) {
	update_option( 'jef_cache', array_merge( jef_cache_opt(), $new ), true );
}

require __DIR__ . '/registro.php';
require __DIR__ . '/correzioni.php';
require __DIR__ . '/w3tc-fix.php';
