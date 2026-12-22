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
		array_push( $out, '# --- Regole di questo sito ---', $site, '' );
	}
	$deny = jef_cache_ht_deny_rules();
	if ( $deny ) {
		array_push( $out, '# --- Cartelle vietate da un .htaccess ---', ...$deny );
		$out[] = '';
	}
	// Incluse, così W3TC può aggiornarle da sé. Il sito può scrivere quel file: chi viola il sito cambia la configurazione di nginx.
	if ( jef_cache_w3tc_ready() ) {
		array_push( $out, '# --- Regole scritte da W3 Total Cache ---', 'include "' . jef_cache_w3tc_conf() . '";', '' );
	}
	foreach ( array( 'cache', 'base' ) as $f ) {
		array_push( $out, trim( (string) file_get_contents( dirname( __DIR__ ) . '/nginx/' . $f . '.conf' ) ), '' );
	}
	return implode( "\n", $out );
}

/** Vero se W3TC ha già scritto le regole che servono le pagine salvate. */
function jef_cache_w3tc_ready() {
	return false !== strpos( (string) @file_get_contents( jef_cache_w3tc_conf() ), 'W3TC Page Cache core' );
}

/** Regole già presenti in Plesk, senza le righe che il testo generato contiene già. Quelle dentro una location restano. */
function jef_cache_site_rules( $text ) {
	$out   = array();
	$depth = 0;
	foreach ( explode( "\n", str_replace( "\r", '', $text ) ) as $line ) {
		$double = 0 === $depth && preg_match( '#^\h*(include\h+"?[^\s";]*/nginx\.conf"?|try_files\h+\$uri\h+\$uri/\h+/index\.php\S*?)\h*;\h*(\#.*)?$#', $line );
		$code   = preg_replace( '/^\h*#.*/', '', $line );
		$depth += substr_count( $code, '{' ) - substr_count( $code, '}' );
		if ( ! $double ) {
			$out[] = $line;
		}
	}
	return trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $out ) ) );
}

/** Impronte del testo (senza la prima riga, che ha la versione del plugin) e del file di W3TC. */
function jef_cache_block_hash() {
	return md5( (string) strstr( jef_cache_block(), "\n" ) ) . ':' . md5( (string) @file_get_contents( jef_cache_w3tc_conf() ) );
}

/** Rispetto a ciò che l'utente ha confermato: 'mai', 'testo' (da incollare di nuovo), 'w3tc' (basta ricaricare nginx), 'attuali'. */
function jef_cache_block_state() {
	$old = explode( ':', jef_cache_opt( 'regole_attive' ) );
	$new = explode( ':', jef_cache_block_hash() );
	if ( '' === $old[0] ) {
		return 'mai';
	}
	return $old[0] !== $new[0] ? 'testo' : ( ( $old[1] ?? '' ) !== $new[1] ? 'w3tc' : 'attuali' );
}

/** Lo stato in parole, con cosa fare. */
function jef_cache_block_advice() {
	return array(
		'mai'     => 'Da fare: il testo non risulta ancora incollato in Plesk.',
		'testo'   => 'Da rifare: il testo è cambiato. Va incollato di nuovo in Plesk e confermato.',
		'w3tc'    => 'W3 Total Cache ha cambiato le sue regole e nginx usa ancora quelle vecchie. In Plesk apri Direttive nginx aggiuntive e premi Applica senza modificare nulla, poi conferma nel pannello.',
		'attuali' => 'A posto.',
	)[ jef_cache_block_state() ];
}
