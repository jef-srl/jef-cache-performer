<?php
/** Inventario di .htaccess e .user.ini: con solo nginx i primi non hanno più effetto. */

defined( 'ABSPATH' ) || exit;

function jef_cache_ht_scan() {
	$root  = rtrim( str_replace( '\\', '/', ABSPATH ), '/' );
	$found = array();
	$blind = array();
	$stack = array( $root );
	$end   = time() + 90;
	while ( $stack && time() < $end ) {
		$dir   = array_pop( $stack );
		$items = @scandir( $dir );
		if ( false === $items ) {
			$blind[] = substr( $dir, strlen( $root ) ) . '/';
			continue;
		}
		foreach ( $items as $i ) {
			$p = $dir . '/' . $i;
			if ( '.' === $i || '..' === $i || preg_match( '#/wp-content/cache/(page_enhanced|jef)$#', $p ) ) {
				continue;
			}
			if ( is_dir( $p ) && ! is_link( $p ) ) {
				$stack[] = $p;
			} elseif ( '.htaccess' === $i || '.user.ini' === $i ) {
				$found[ substr( $p, strlen( $root ) ) ] = jef_cache_ht_classify( (string) @file_get_contents( $p ), $i, substr( $p, strlen( $root ) ) ) + array( 'md5' => (string) @md5_file( $p ) );
			}
		}
	}
	ksort( $found );
	$old = (array) get_option( 'jef_cache_htaccess', array() );
	$res = array( 'quando' => time(), 'completo' => ! $stack, 'non_leggibili' => $blind, 'file' => $found, 'base' => $old['base'] ?? null );
	update_option( 'jef_cache_htaccess', $res, false );
	return $res;
}

/** Tipo di file e righe che restano da convertire. */
function jef_cache_ht_classify( $text, $name, $path = '' ) {
	// Proteggono solo file PHP che da soli non fanno nulla, o testi già pubblici nel pacchetto del plugin.
	if ( preg_match( '#^/wp-content/plugins/(akismet|w3-total-cache)/#', $path ) ) {
		return array( 'tipo' => 'già coperto: file di serie del plugin', 'righe' => array() );
	}
	if ( '.user.ini' === $name ) {
		return array( 'tipo' => 'impostazioni PHP: valgono anche con nginx', 'righe' => array() );
	}
	// Blocchi già coperti: permalink e W3TC.
	$text  = preg_replace( '/^\s*# BEGIN (WordPress|W3TC[^\n]*)\s*$.*?^\s*# END \1\s*$/ms', '', $text );
	$lines = array();
	foreach ( preg_split( '/\R/', $text ) as $l ) {
		$l = trim( $l );
		if ( '' !== $l && '#' !== $l[0] ) {
			$lines[] = $l;
		}
	}
	if ( ! $lines ) {
		return array( 'tipo' => 'già coperto', 'righe' => array() );
	}
	$bare = preg_grep( '#^</?IfModule|^(Options|Order|DirectoryIndex|IndexIgnore)\b#i', $lines, PREG_GREP_INVERT );
	if ( $bare && ! preg_grep( '#^(Deny\s+from\s+all|Require\s+all\s+denied)$#i', $bare, PREG_GREP_INVERT ) ) {
		$type = 'cartella vietata';
	} elseif ( ! $bare ) {
		$type = 'opzioni di Apache senza effetto su nginx';
	} else {
		$all  = implode( "\n", $lines );
		$tags = array(
			'password'       => '/^(AuthType|AuthUserFile|Require\s+(valid-user|user))/mi',
			'accesso vietato' => '/^(Deny|Require\s+(all\s+denied|ip|not)|<(Files|FilesMatch)\b)/mi',
			'redirect'       => '/^(Redirect\w*\s|RewriteRule\s.*\[[^\]]*R)/mi',
			'riscrittura'    => '/^RewriteRule\s/mi',
			'header'         => '/^Header\s/mi',
			'PHP'            => '/^php_(value|flag|admin)/mi',
			'durata file'    => '/^Expires/mi',
		);
		$type = 'da convertire: ' . ( implode( ', ', array_keys( array_filter( $tags, static fn( $re ) => preg_match( $re, $all ) ) ) ) ?: 'non riconosciuto' );
	}
	return array( 'tipo' => $type, 'righe' => array_slice( $lines, 0, 80 ) );
}

/** Regole nginx per le cartelle interamente vietate: si possono scrivere da sole senza ambiguità. */
function jef_cache_ht_deny_rules() {
	$out = array();
	foreach ( (array) ( get_option( 'jef_cache_htaccess', array() )['file'] ?? array() ) as $path => $f ) {
		$dir = dirname( $path );
		if ( 'cartella vietata' === $f['tipo'] && '/' !== $dir && preg_match( '#^[\w/. @+-]+$#D', $dir ) ) {
			$out[] = 'if ($uri ~* "^' . preg_quote( $dir ) . '(/|$)") { return 403; }';
		}
	}
	return $out;
}

/** File nuovi o cambiati da quando il sito è passato a nginx. */
function jef_cache_ht_changes() {
	$s = (array) get_option( 'jef_cache_htaccess', array() );
	if ( empty( $s['base'] ) ) {
		return array();
	}
	$out = array();
	foreach ( $s['file'] as $path => $f ) {
		if ( ( $s['base'][ $path ] ?? '' ) !== $f['md5'] && 0 !== strpos( $f['tipo'], 'già' ) && 0 !== strpos( $f['tipo'], 'impostazioni PHP' ) ) {
			$out[] = $path;
		}
	}
	return $out;
}

function jef_cache_ht_accept() {
	$s         = jef_cache_ht_scan();
	$s['base'] = array_map( static fn( $f ) => $f['md5'], $s['file'] );
	update_option( 'jef_cache_htaccess', $s, false );
}

// Una volta al giorno, solo dopo il passaggio a nginx.
add_action( 'jef_cache_ora', static function () {
	$s = (array) get_option( 'jef_cache_htaccess', array() );
	if ( ! empty( $s['base'] ) && $s['quando'] < time() - DAY_IN_SECONDS ) {
		jef_cache_ht_scan();
	}
}, 20 );
