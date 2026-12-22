<?php
/** Registro delle richieste arrivate a PHP e degli svuotamenti. Nessun IP, nessun valore dei parametri. */

defined( 'ABSPATH' ) || exit;

/** Crea una cartella di dati leggibile solo dal sito. */
function jef_cache_dir() {
	if ( ! is_dir( JEF_CACHE_DATI ) ) {
		@mkdir( JEF_CACHE_DATI, 0755, true );
	}
	return JEF_CACHE_DATI;
}

/** Aggiunge una riga a un registro. L'estensione .php con exit iniziale lo rende illeggibile dal web. */
function jef_cache_log( $name, array $fields ) {
	$file = jef_cache_dir() . '/' . $name . '-' . gmdate( 'Ymd' ) . '.php';
	if ( ! is_file( $file ) ) {
		$h = @fopen( $file, 'x' );
		if ( $h ) {
			fwrite( $h, "<?php exit; ?>\n" );
			fclose( $h );
			foreach ( (array) glob( JEF_CACHE_DATI . '/' . $name . '-*.php' ) as $old ) {
				if ( filemtime( $old ) < time() - 15 * DAY_IN_SECONDS ) {
					@unlink( $old );
				}
			}
		}
	}
	$fields = array_map( static fn( $f ) => str_replace( '<', '', preg_replace( '/[\x00-\x1f\x7f]+/', ' ', (string) $f ) ), $fields );
	@file_put_contents( $file, implode( "\t", $fields ) . "\n", FILE_APPEND | LOCK_EX );
}

/** Righe di un registro tra due momenti, come array di campi. */
function jef_cache_read( $name, $from, $to = PHP_INT_MAX ) {
	for ( $d = $from; $d < min( $to, time() ) + DAY_IN_SECONDS; $d += DAY_IN_SECONDS ) {
		$file = JEF_CACHE_DATI . '/' . $name . '-' . gmdate( 'Ymd', $d ) . '.php';
		$h    = is_file( $file ) ? fopen( $file, 'r' ) : false;
		while ( $h && false !== ( $line = fgets( $h ) ) ) {
			$f = explode( "\t", rtrim( $line, "\n" ) );
			if ( ctype_digit( $f[0] ) && $f[0] >= $from && $f[0] < $to ) {
				yield $f;
			}
		}
		if ( $h ) {
			fclose( $h );
		}
	}
}

/** Chi ha chiesto lo svuotamento: il primo file fuori da WordPress, da W3TC e da questo plugin. */
function jef_cache_caller() {
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 60 ) as $f ) {
		$file = str_replace( '\\', '/', $f['file'] ?? '' );
		if ( preg_match( '#/wp-content/((?:mu-plugins|plugins|themes)/.+)$#', $file, $m )
			&& ! preg_match( '#plugins/w3-total-cache/|plugins/(00-)?jef-cache#', $m[1] ) ) {
			return $m[1] . ':' . ( $f['line'] ?? 0 );
		}
	}
	return current_action() ?: 'wordpress';
}

function jef_cache_who() {
	if ( wp_doing_cron() ) {
		return 'cron';
	}
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return 'riga di comando';
	}
	return function_exists( 'wp_get_current_user' ) && get_current_user_id() ? 'utente' : 'visitatore';
}

/** Annota lo svuotamento e svuota anche i nostri file (REST e 404). */
function jef_cache_on_flush( $what ) {
	static $seen = array();
	jef_cache_clear();
	if ( ! isset( $seen[ $what ] ) ) {
		$seen[ $what ] = true;
		jef_cache_log( 'svuota', array( time(), $what, jef_cache_who(), jef_cache_caller() ) );
	}
}
add_action( 'w3tc_flush_all', static fn() => jef_cache_on_flush( 'tutto' ), 1 );
add_action( 'w3tc_flush_posts', static fn() => jef_cache_on_flush( 'tutte le pagine' ), 1 );
add_action( 'w3tc_flush_post', static fn( $id ) => jef_cache_on_flush( 'contenuto ' . get_post_type( $id ) ), 1 );
add_action( 'w3tc_flush_url', static fn() => jef_cache_on_flush( 'singolo indirizzo' ), 1 );

/** File statici: fuori dalla misura, sia qui sia nei log di nginx. */
function jef_cache_is_file( $path ) {
	return (bool) preg_match( '#\.(css|js|mjs|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|eot|otf|mp[34]|webm|pdf|txt|zip|bak|sql|docx?|xlsx?)$#i', $path );
}

/** Perché W3TC non salva questa pagina. */
function jef_cache_w3tc_reason() {
	try {
		$grabber = class_exists( '\W3TC\Dispatcher' ) ? \W3TC\Dispatcher::component( 'PgCache_ContentGrabber' ) : null;
		if ( $grabber ) {
			$prop = new ReflectionProperty( $grabber, 'cache_reject_reason' );
			if ( PHP_VERSION_ID < 80100 ) {
				$prop->setAccessible( true ); // dopo non serve, e da PHP 8.5 è deprecato
			}
			return (string) $prop->getValue( $grabber );
		}
	} catch ( \Throwable $e ) {
		unset( $e );
	}
	return '';
}

function jef_cache_why( $path, $method, $status, array $args ) {
	if ( isset( $GLOBALS['jef_cache_leggero'] ) ) {
		return 'PHP leggero: ' . $GLOBALS['jef_cache_leggero'];
	}
	if ( wp_doing_cron() ) {
		return 'escluso: wp-cron';
	}
	if ( preg_grep( '/^wordpress_logged_in/', array_keys( $_COOKIE ) ) ) {
		return 'escluso: utente collegato';
	}
	if ( ! wp_doing_ajax() && ( is_admin() || false !== strpos( $path, 'wp-login.php' ) ) ) {
		return 'escluso: bacheca e login';
	}
	if ( jef_cache_is_file( $path ) ) {
		return 'escluso: file statico mancante';
	}
	if ( wp_doing_ajax() ) {
		// Solo le azioni che esistono: le altre le inventa chi chiama e riempirebbero il registro di voci.
		$a = is_string( $_REQUEST['action'] ?? null ) ? $_REQUEST['action'] : '';
		return 'admin-ajax: ' . ( '' !== $a && ( has_action( 'wp_ajax_' . $a ) || has_action( 'wp_ajax_nopriv_' . $a ) ) ? substr( preg_replace( '/[^a-z0-9_-]/i', '', $a ), 0, 60 ) : 'azione sconosciuta' );
	}
	if ( false !== strpos( $path, '/wp-json' ) || isset( $args['rest_route'] ) ) {
		return 'REST';
	}
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return 'metodo ' . substr( $method, 0, 10 );
	}
	if ( 404 === $status || 410 === $status ) {
		return 'pagina inesistente (404)';
	}
	if ( $status >= 400 ) {
		return 'errore ' . $status;
	}
	if ( $status >= 300 ) {
		return 'redirect';
	}
	if ( isset( $args['s'] ) ) {
		return 'ricerca';
	}
	$reason = jef_cache_w3tc_reason();
	return '' !== $reason ? 'non salvabile: ' . $reason : 'prima visita: pagina salvata ora';
}

if ( 'cli' !== PHP_SAPI && ! empty( $_SERVER['REQUEST_URI'] ) ) {
	// La sonda riconosce così le risposte passate da PHP.
	if ( false !== strpos( $_SERVER['HTTP_USER_AGENT'] ?? '', 'JefSonda' ) ) {
		header( 'X-Jef-PHP: 1' );
	}
	register_shutdown_function( static function () {
		$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
		$path   = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
		parse_str( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_QUERY ), $args );
		// Un nome lungo o strano può essere un codice personale (/annulla?CODICE).
		$names = array_map( static fn( $k ) => preg_match( '/^[\w.-]{1,40}$/D', (string) $k ) ? $k : '[nome nascosto]', array_slice( array_keys( $args ), 0, 8 ) );
		$query = $names ? '?' . implode( '&', $names ) : '';
		$ms    = (int) ( 1000 * ( microtime( true ) - (float) ( $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime( true ) ) ) );
		$sonda = false !== strpos( $_SERVER['HTTP_USER_AGENT'] ?? '', 'JefSonda' ) ? 'sonda' : '';
		// Stato: http_response_code() può essere false se la risposta non è mai partita.
		$status = (int) http_response_code();
		jef_cache_log( 'php', array( time(), $method, $status, $ms, jef_cache_why( $path, $method, $status, $args ), substr( $path . $query, 0, 300 ), $sonda ) );
	} );
}
