<?php
/**
 * Correzioni opzionali: REST e 404 salvati come file (nginx li serve dalla seconda richiesta; senza le nostre
 * regole nginx li serve PHP prima di caricare plugin e tema), sessione PHP, nonce.
 */

defined( 'ABSPATH' ) || exit;

const JEF_CACHE_TTL = DAY_IN_SECONDS;
const JEF_CACHE_MAX = 5000; // file per tipo: i bot inventano indirizzi

/** Toglie REST e 404 salvati. Prima rinomina: da subito non sono più serviti. */
function jef_cache_clear( $types = array( '404', 'rest', 'php' ) ) {
	foreach ( $types as $t ) {
		$dir = JEF_CACHE_FILE . '/' . $t;
		if ( is_dir( $dir ) ) {
			$old = JEF_CACHE_FILE . '/_via-' . uniqid( '', true );
			if ( @rename( $dir, $old ) ) {
				jef_cache_rmdir( $old );
			}
		}
	}
}

function jef_cache_rmdir( $dir ) {
	foreach ( (array) @scandir( $dir ) as $f ) {
		if ( '.' !== $f && '..' !== $f && false !== $f ) {
			$p = $dir . '/' . $f;
			is_dir( $p ) && ! is_link( $p ) ? jef_cache_rmdir( $p ) : @unlink( $p );
		}
	}
	@rmdir( $dir );
}

/** Vero se c'è posto per un altro file. Il contatore è la dimensione di un file, un byte per voce. */
function jef_cache_room( $type, $weight = 1 ) {
	$dir = JEF_CACHE_FILE . '/' . $type;
	if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) {
		return false;
	}
	clearstatcache( true, $dir . '/_conta' );
	if ( (int) @filesize( $dir . '/_conta' ) >= JEF_CACHE_MAX ) {
		return false;
	}
	return false !== @file_put_contents( $dir . '/_conta', str_repeat( '.', $weight ), FILE_APPEND );
}

function jef_cache_write( $file, $data ) {
	if ( ! is_dir( dirname( $file ) ) && ! @mkdir( dirname( $file ), 0755, true ) && ! is_dir( dirname( $file ) ) ) {
		return false;
	}
	$tmp = $file . '.' . getmypid() . '.tmp';
	return false !== @file_put_contents( $tmp, $data ) && @rename( $tmp, $file );
}

function jef_cache_host() {
	$h = strtolower( preg_replace( '/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '' ) );
	return preg_match( '/^[a-z0-9.-]+$/', $h ) && false === strpos( $h, '..' ) ? $h : '';
}

/** Percorso e query usabili come nome di file: stesse regole di nginx/cache.conf. */
function jef_cache_safe_uri() {
	if ( ! preg_match( '#^(/[A-Za-z0-9/_.%~+@,-]{0,180})(?:\?(.*))?$#', $_SERVER['REQUEST_URI'] ?? '', $m ) || false !== strpos( $m[1], '..' ) ) {
		return null;
	}
	$q = $m[2] ?? '';
	return array( $m[1], preg_match( '/^[A-Za-z0-9_=&%.,+:~-]{0,180}$/', $q ) && false === strpos( $q, '..' ) ? $q : null );
}

/** Visitatore anonimo che legge: solo per lui valgono le copie salvate. */
function jef_cache_anon() {
	if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) || ! empty( $_SERVER['HTTP_AUTHORIZATION'] )
		|| ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['PHP_AUTH_USER'] ) || ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
		return false;
	}
	// Ciò che cambia la risposta ma non l'indirizzo: la copia finirebbe a tutti gli altri.
	foreach ( array( 'HTTP_X_HTTP_METHOD_OVERRIDE', 'HTTP_X_HTTP_METHOD', 'HTTP_X_ORIGINAL_URL', 'HTTP_X_REWRITE_URL', 'HTTP_TRANSFER_ENCODING', 'CONTENT_LENGTH' ) as $k ) {
		if ( ! empty( $_SERVER[ $k ] ) ) {
			return false;
		}
	}
	if ( isset( $_SERVER['HTTP_X_FORWARDED_HOST'] ) && strtolower( $_SERVER['HTTP_X_FORWARDED_HOST'] ) !== jef_cache_host() ) {
		return false;
	}
	return ! preg_grep( '/^(wordpress_logged_in|wp-postpass|comment_author|w3tc_logged_out|woocommerce_items_in_cart|wp_woocommerce_session)/i', array_keys( $_COOKIE ) );
}

/** Accumula la risposta e la passa a $save( $body, $headers ) solo se è completa e uguale per tutti. */
function jef_cache_capture( $status, callable $save ) {
	$body = '';
	ob_start( static function ( $buffer, $phase ) use ( &$body, $status, $save ) {
		if ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) {
			$body = '';
			return $buffer;
		}
		$body .= $buffer;
		if ( ( $phase & PHP_OUTPUT_HANDLER_FINAL ) && $status === http_response_code() && '' !== $body && ! isset( $_COOKIE[ session_name() ] ) ) {
			// WordPress manda "no-store" su ogni 404: lì contano solo i cookie.
			$stop = '#^(Set-Cookie|Content-Encoding|Location):' . ( 404 === $status ? '' : '|^Cache-Control:.*(no-store|private)' ) . '#i';
			foreach ( headers_list() as $h ) {
				if ( preg_match( $stop, $h ) ) {
					return $buffer;
				}
			}
			$save( $body, headers_list() );
		}
		return $buffer;
	} );
}

/* ---- REST ---------------------------------------------------------------------------------------- */

/**
 * Rotte scelte nel pannello, una per riga: rotta, parametri ammessi, -parametri da ignorare.
 *   /contact-form-7/v1/contact-forms/ID/feedback/schema
 *   /tribe/views/v2/html u pu -tvn1 -tvn2
 * "ID" vale un numero, "*" un segmento qualsiasi.
 */
function jef_cache_rest_key( $path, array $args ) {
	$route = isset( $args['rest_route'] ) && is_string( $args['rest_route'] ) ? $args['rest_route'] : preg_replace( '#^.*?/wp-json(?=/|$)#', '', $path );
	unset( $args['rest_route'] );
	$route = rtrim( $route, '/' );
	if ( '' === $route || preg_match( '#^/(wp/v2/(users|settings|application-passwords)|wc[/-]|jwt|oauth|batch)#i', $route ) ) {
		return null;
	}
	foreach ( preg_split( '/\R/', jef_cache_opt( 'rest_rotte' ), -1, PREG_SPLIT_NO_EMPTY ) as $line ) {
		$words = preg_split( '/\s+/', trim( $line ), -1, PREG_SPLIT_NO_EMPTY );
		$rule  = rtrim( (string) array_shift( $words ), '/' );
		$regex = str_replace( array( '\*', 'ID' ), array( '[^/]+', '\d+' ), preg_quote( $rule, '#' ) );
		if ( '' === $rule || ! preg_match( '#^' . $regex . '$#', $route ) ) {
			continue;
		}
		foreach ( $args as $k => $v ) {
			if ( in_array( '-' . $k, $words, true ) ) {
				unset( $args[ $k ] );
			} elseif ( ! in_array( (string) $k, $words, true ) ) {
				return null; // parametro sconosciuto: a PHP, senza copia
			}
		}
		ksort( $args );
		// Un sito può restringere ancora (per esempio le date di un calendario).
		return apply_filters( 'jef_cache_rest_ok', true, $route, $args ) ? $route . ' ' . $path . '?' . http_build_query( $args ) : null;
	}
	return null;
}

function jef_cache_rest() {
	$path = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
	parse_str( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_QUERY ), $args );
	if ( ( false === strpos( $path, '/wp-json/' ) && ! isset( $args['rest_route'] ) ) || ! jef_cache_anon() ) {
		return;
	}
	$key  = jef_cache_rest_key( $path, $args );
	$host = jef_cache_host();
	if ( null === $key || '' === $host ) {
		return;
	}
	// La copia di PHP conserva gli header ed è una sola per tutte le varianti della stessa richiesta.
	$copy = JEF_CACHE_FILE . '/php/' . md5( $host . $key ) . '.php';
	$data = is_file( $copy ) && filemtime( $copy ) > time() - JEF_CACHE_TTL
		? @unserialize( substr( (string) file_get_contents( $copy ), 15 ), array( 'allowed_classes' => false ) ) : null;
	if ( is_array( $data ) && isset( $data['h'], $data['b'] ) ) {
		foreach ( $data['h'] as $h ) {
			header( $h );
		}
		header( 'X-Jef-Cache: REST-PHP' );
		jef_cache_rest_static( $host, $data['b'], $data['h'] );
		$GLOBALS['jef_cache_leggero'] = 'REST';
		if ( 'HEAD' !== $_SERVER['REQUEST_METHOD'] ) {
			echo $data['b'];
		}
		exit;
	}
	if ( 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
		return;
	}
	jef_cache_capture( 200, static function ( $body, $headers ) use ( $copy, $host ) {
		$keep = array_values( preg_grep( '#^(X-Powered-By|X-Jef-PHP|Date|Expires|Cache-Control|Pragma|Last-Modified|Content-Length|Connection):#i', $headers, PREG_GREP_INVERT ) );
		if ( jef_cache_room( 'php' ) ) {
			jef_cache_write( $copy, "<?php exit; ?>\n" . serialize( array( 'h' => $keep, 'b' => $body ) ) );
			jef_cache_rest_static( $host, $body, $keep );
		}
	} );
}

/** Scrive il file per nginx, se la risposta è JSON e non ha header che un file non può riportare. */
function jef_cache_rest_static( $host, $body, array $headers ) {
	$uri = jef_cache_safe_uri();
	if ( null === $uri || null === $uri[1] || preg_grep( '#^(X-Robots-Tag|X-Content-Type-Options|Link|Allow|Vary|Access-Control-[a-z-]+|Content-Type: application/json.*?):?#i', $headers, PREG_GREP_INVERT ) ) {
		return;
	}
	$file = JEF_CACHE_FILE . '/rest/' . $host . $uri[0] . '_q' . $uri[1] . '.json';
	if ( strlen( basename( $file ) ) < 230 && ! is_file( $file ) && jef_cache_room( 'rest' ) ) {
		jef_cache_write( $file, $body );
	}
}

/* ---- 404 ----------------------------------------------------------------------------------------- */

function jef_cache_404() {
	$path = rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
	// File inesistenti: risposta minima subito.
	if ( preg_match( '#(\.(jpe?g|png|gif|webp|avif|woff2?|ttf|eot|map|bak|sql)|/\.(env|git|svn|aws)[^/]*(/.*)?)$#i', $path )
		&& ! is_file( ( $_SERVER['DOCUMENT_ROOT'] ?? '' ) . $path ) ) {
		http_response_code( 404 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		$GLOBALS['jef_cache_leggero'] = 'file inesistente';
		exit( '404' );
	}
	$uri  = jef_cache_safe_uri();
	$host = jef_cache_host();
	if ( null === $uri || '' !== $uri[1] || '' === $host || ! jef_cache_anon()
		|| preg_match( '#^/(wp-admin|wp-login|wp-cron|wp-content|wp-includes|xmlrpc)|/wp-json(/|$)|\.php#', $uri[0] ) ) {
		return;
	}
	$file = JEF_CACHE_FILE . '/404/' . $host . $uri[0] . '_404.html';
	if ( is_file( $file ) && filemtime( $file ) > time() - JEF_CACHE_TTL ) {
		http_response_code( 404 );
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-Jef-Cache: 404-PHP' );
		$GLOBALS['jef_cache_leggero'] = '404';
		if ( 'HEAD' !== $_SERVER['REQUEST_METHOD'] ) {
			readfile( $file );
		}
		exit;
	}
	add_action( 'template_redirect', static function () use ( $file, $host, $uri ) {
		if ( ! is_404() || 'GET' !== $_SERVER['REQUEST_METHOD'] || strlen( basename( $file ) ) > 230 ) {
			return;
		}
		jef_cache_capture( 404, static function ( $body ) use ( $file, $host, $uri ) {
			// Una sola pagina 404 per lingua: gli altri indirizzi sono collegamenti allo stesso file. Se però la
			// pagina riporta l'indirizzo richiesto, la copia vale solo per quello e occupa dieci posti.
			$name  = trim( $uri[0], '/' );
			$own   = '' !== $name && ( false !== stripos( $body, $name ) || false !== stripos( $body, rawurldecode( $name ) ) );
			$corpo = JEF_CACHE_FILE . '/404/_corpo/' . md5( $host . get_locale() . ( $own ? $uri[0] : '' ) ) . '.html';
			// Tra una richiesta e l'altra la cache può essere stata svuotata: si ricontrolla ora.
			if ( false === stripos( $body, '</html>' ) || ! jef_cache_room( '404', $own ? 10 : 1 ) ) {
				return;
			}
			if ( ! is_file( $corpo ) || filemtime( $corpo ) < time() - JEF_CACHE_TTL ) {
				jef_cache_write( $corpo, $body );
			}
			if ( is_dir( dirname( $file ) ) || @mkdir( dirname( $file ), 0755, true ) ) {
				@unlink( $file );
				@link( $corpo, $file );
			}
		} );
	}, -9999 );
}

/* ---- Avvio --------------------------------------------------------------------------------------- */

if ( 'cli' !== PHP_SAPI && ! empty( $_SERVER['REQUEST_URI'] ) && ! wp_doing_cron() ) {
	if ( jef_cache_opt( 'c404' ) ) {
		jef_cache_404();
	}
	if ( jef_cache_opt( 'rest' ) ) {
		// Dopo i mu-plugin, così il sito può aggiungere i suoi controlli con jef_cache_rest_ok.
		did_action( 'muplugins_loaded' ) ? jef_cache_rest() : add_action( 'muplugins_loaded', 'jef_cache_rest', 0 );
	}
	// Sessione aperta a tutti da un plugin: chi non ne ha una non riceve cookie né "no-store".
	if ( jef_cache_opt( 'sessione' ) && ! is_admin() && PHP_SESSION_NONE === session_status() ) {
		if ( ! isset( $_COOKIE[ session_name() ] ) ) {
			session_cache_limiter( '' );
			ini_set( 'session.use_trans_sid', '0' );
			ini_set( 'session.use_cookies', '0' );
		}
		// Chi una sessione ce l'ha può vedere dati suoi: la sua pagina non va salvata per gli altri.
		add_action( 'template_redirect', static function () {
			if ( isset( $_COOKIE[ session_name() ] ) && ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}, -9999 );
	}
	// nginx non guarda l'età dei file, e una pagina prima inesistente può nascere da un redirect o da un'opzione:
	// ogni salvataggio in bacheca svuota REST e 404, che si rifanno in fretta.
	if ( jef_cache_opt( 'c404' ) || jef_cache_opt( 'rest' ) ) {
		register_shutdown_function( static function () {
			if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && 'heartbeat' !== ( $_POST['action'] ?? '' )
				&& function_exists( 'current_user_can' ) && did_action( 'init' ) && current_user_can( 'edit_posts' ) ) {
				jef_cache_clear();
			}
		} );
	}
}

// Nonce dei non collegati: uguali per tutti, non proteggono nessuna sessione. Devono durare più della pagina salvata.
if ( jef_cache_opt( 'nonce' ) ) {
	add_filter( 'nonce_life', static function ( $life ) {
		$user = $GLOBALS['current_user'] ?? null;
		if ( ! $user instanceof WP_User || 0 !== (int) $user->ID ) {
			return $life;
		}
		static $long = null;
		if ( null === $long ) {
			$page = class_exists( '\W3TC\Dispatcher' ) ? \W3TC\Dispatcher::config()->get_integer( 'pgcache.lifetime' ) : 0;
			$long = 2 * ( max( $page, DAY_IN_SECONDS ) + DAY_IN_SECONDS ); // validi almeno per metà della durata
		}
		return max( (int) $life, $long );
	}, 99 );
}

/** Pulizia oraria: via tutto ciò che ha più di un giorno. */
add_action( 'jef_cache_ora', static function () {
	foreach ( array( '404' => '/404/_corpo/*.html', 'rest' => '/php/*.php' ) as $type => $mask ) {
		foreach ( (array) glob( JEF_CACHE_FILE . $mask ) as $f ) {
			if ( @filemtime( $f ) < time() - JEF_CACHE_TTL ) {
				jef_cache_clear( '404' === $type ? array( '404' ) : array( 'rest', 'php' ) );
				break;
			}
		}
	}
	foreach ( (array) glob( JEF_CACHE_FILE . '/_via-*' ) as $d ) {
		jef_cache_rmdir( $d );
	}
}, 5 );
add_action( 'init', static function () {
	if ( ! wp_next_scheduled( 'jef_cache_ora' ) ) {
		wp_schedule_event( time() + 60, 'hourly', 'jef_cache_ora' );
	}
} );
