<?php
/**
 * Misura: totale delle richieste di pagine dai log di nginx, meno quelle registrate da PHP.
 * Lavora per ore intere, senza stato: ogni ora si può ricalcolare finché i log esistono.
 */

defined( 'ABSPATH' ) || exit;

/** Log del dominio leggibili da PHP: percorso => gruppo (nginx davanti ad Apache, oppure server unico). */
function jef_cache_logs() {
	static $found = null;
	if ( null !== $found ) {
		return $found;
	}
	$found = array();
	$home  = parse_url( home_url() );
	$host  = preg_replace( '/^www\./', '', strtolower( $home['host'] ?? '' ) );
	$ssl   = 'https' === ( $home['scheme'] ?? '' ) ? '_ssl' : '';
	$dirs  = defined( 'JEF_CACHE_LOG_DIR' ) ? array( JEF_CACHE_LOG_DIR ) : array();
	$up    = rtrim( str_replace( '\\', '/', ABSPATH ), '/' );
	for ( $i = 0; $i < 4 && strlen( $up ) > 1; $i++ ) {
		$up     = dirname( $up );
		$dirs[] = $up . '/logs/' . $host;
		if ( basename( $up ) === $host ) {
			$dirs[] = $up . '/logs'; // nella cartella di un altro dominio i log sarebbero di un altro sito
		}
	}
	$dirs[] = '/var/www/vhosts/system/' . $host . '/logs';
	foreach ( $dirs as $dir ) {
		foreach ( array( 'proxy_access' . $ssl . '_log' => 'proxy', 'access' . $ssl . '_log' => 'unico' ) as $name => $group ) {
			foreach ( array( '', '.processed' ) as $suffix ) {
				$f = $dir . '/' . $name . $suffix;
				if ( @is_file( $f ) && @is_readable( $f ) ) {
					$found[ $f ] = $group;
				} elseif ( '' === $suffix ) {
					break; // la sola parte già archiviata darebbe un totale troppo basso
				}
			}
		}
		if ( $found ) {
			break;
		}
	}
	return $found;
}

function jef_cache_log_time( $line ) {
	static $memo = array();
	if ( ! preg_match( '#\[(\d+/\w+/\d+:\d+:\d+):(\d+) ([+-]\d{4})\]#', $line, $m ) ) {
		return null;
	}
	$k = $m[1] . $m[3];
	if ( ! isset( $memo[ $k ] ) ) {
		$memo       = array_slice( $memo, -50, null, true );
		$d          = DateTime::createFromFormat( 'd/M/Y:H:i:s O', $m[1] . ':00 ' . $m[3] );
		$memo[ $k ] = $d ? $d->getTimestamp() : null;
	}
	return null === $memo[ $k ] ? null : $memo[ $k ] + (int) $m[2];
}

/** Porta $h alla prima riga con ora >= $from: i log sono in ordine, basta una ricerca binaria. */
function jef_cache_seek( $h, $size, $from ) {
	$lo = 0;
	$hi = $size;
	while ( $hi - $lo > 65536 ) {
		$mid = intdiv( $lo + $hi, 2 );
		fseek( $h, $mid );
		fgets( $h );
		$t = null;
		for ( $i = 0; $i < 20 && null === $t && false !== ( $line = fgets( $h ) ); $i++ ) {
			$t = jef_cache_log_time( $line );
		}
		if ( null === $t || $t >= $from ) {
			$hi = $mid;
		} else {
			$lo = $mid;
		}
	}
	fseek( $h, $lo );
	if ( $lo > 0 ) {
		fgets( $h );
	}
}

/** Conta nei log le richieste di pagine in un intervallo. null se i log non ci sono o non lo coprono tutto. */
function jef_cache_count( $from, $to ) {
	$sum   = array();
	$first = PHP_INT_MAX;
	foreach ( jef_cache_logs() as $file => $group ) {
		$h = @fopen( $file, 'r' );
		if ( ! $h ) {
			continue;
		}
		$t = jef_cache_log_time( (string) fgets( $h ) );
		$first = min( $first, $t ?? PHP_INT_MAX );
		jef_cache_seek( $h, (int) filesize( $file ), $from );
		$sum += array( $group => array( 'tot' => 0, 'bloccate' => 0, 'maiuscole' => 0 ) );
		while ( false !== ( $line = fgets( $h ) ) ) {
			$t = jef_cache_log_time( $line );
			if ( null === $t || $t < $from ) {
				continue;
			}
			if ( $t >= $to + 5 ) {
				break; // qualche secondo di tolleranza: le righe non sono sempre in ordine perfetto
			}
			if ( $t >= $to || ! preg_match( '#\] "([A-Z]+) (\S+)[^"]*" (\d{3}) #', $line, $m ) || strpos( $line, 'JefSonda' ) ) {
				continue;
			}
			$path = (string) strtok( preg_replace( '#^https?://[^/]+#', '', $m[2] ), '?' );
			if ( jef_cache_is_file( $path ) || preg_match( '#^(/[^/]+)*/(wp-login|wp-cron)\.php|/wp-admin(/(?!admin-ajax\.php)|$)#', $path ) ) {
				continue;
			}
			++$sum[ $group ]['tot'];
			if ( in_array( $m[3], array( '403', '410', '444' ), true ) ) {
				++$sum[ $group ]['bloccate'];
			} elseif ( '200' === $m[3] && 'GET' === $m[1] && preg_match( '/[A-Z]/', $path ) ) {
				++$sum[ $group ]['maiuscole'];
			}
		}
		fclose( $h );
	}
	if ( ! $sum ) {
		return null;
	}
	// Con Apache dietro nginx la stessa richiesta sta in due log: vale il gruppo più numeroso, non la somma.
	usort( $sum, static fn( $a, $b ) => $b['tot'] <=> $a['tot'] );
	return $first > $from + 300 ? null : $sum[0];
}

/** Un'ora (o un intervallo) di misura. */
function jef_cache_slice( $from, $to ) {
	$s = array( 'php' => 0, 'leggero' => 0, 'ms' => 0, 'esclusi' => 0, 'motivi' => array(), 'url' => array(), 'log' => jef_cache_count( $from, $to ) );
	$pbl  = 0;
	$pup  = 0;
	foreach ( jef_cache_read( 'php', $from, $to ) as $r ) {
		if ( count( $r ) < 7 || 'sonda' === $r[6] ) {
			continue;
		}
		list( , , $status, $ms, $why, $url ) = $r;
		$path = (string) strtok( $url, '?' );
		$s['motivi'][ $why ][0] = ( $s['motivi'][ $why ][0] ?? 0 ) + 1;
		$s['motivi'][ $why ][1] = ( $s['motivi'][ $why ][1] ?? 0 ) + $ms;
		$s['ms'] += $ms;
		if ( 0 === strpos( $why, 'escluso' ) || 'PHP leggero: file inesistente' === $why ) {
			// Dal totale si tolgono solo gli esclusi che il log non può riconoscere da solo.
			if ( 'escluso: utente collegato' === $why && ! jef_cache_is_file( $path ) && ! preg_match( '#/(wp-login|wp-cron)\.php|/wp-admin(/(?!admin-ajax\.php)|$)#', $path ) ) {
				++$s['esclusi'];
			}
			continue;
		}
		++$s['php'];
		$s['leggero'] += (int) ( 0 === strpos( $why, 'PHP leggero' ) );
		$pbl          += (int) in_array( $status, array( '403', '410' ), true );
		$pup          += (int) ( '200' === $status && 'GET' === $r[1] && preg_match( '/[A-Z]/', $path ) );
		$s['url'][ $url ][0] = ( $s['url'][ $url ][0] ?? 0 ) + 1;
		$s['url'][ $url ][1] = ( $s['url'][ $url ][1] ?? 0 ) + $ms;
	}
	if ( $s['log'] ) {
		// Bloccate da nginx (403, 410, 444): non sono pagine servite. Maiuscole: W3TC le serve da PHP prima dei mu-plugin.
		$s['log']['bloccate']  = max( 0, $s['log']['bloccate'] - $pbl );
		$s['log']['maiuscole'] = max( 0, $s['log']['maiuscole'] - $pup );
	}
	uasort( $s['url'], static fn( $a, $b ) => $b[1] <=> $a[1] );
	uasort( $s['motivi'], static fn( $a, $b ) => $b[1] <=> $a[1] );
	$s['url']    = array_slice( $s['url'], 0, 25, true );
	$s['motivi'] = array_slice( $s['motivi'], 0, 60, true );
	return $s;
}

function jef_cache_hours() {
	$f = JEF_CACHE_DATI . '/ore.php';
	$d = is_file( $f ) ? json_decode( substr( (string) file_get_contents( $f ), 15 ), true ) : null;
	return is_array( $d ) ? $d : array();
}

/** Prima riga del registro: prima di allora non si può dire nulla. */
function jef_cache_start() {
	$start = (int) get_option( 'jef_cache_inizio' );
	if ( ! $start ) {
		$start = time();
		update_option( 'jef_cache_inizio', $start, false );
	}
	return $start;
}

/** Calcola le ore complete che mancano. */
function jef_cache_update() {
	$ore   = jef_cache_hours();
	$last  = intdiv( time() - 60, 3600 ) * 3600;
	$first = max( (int) ceil( jef_cache_start() / 3600 ) * 3600, $last - 48 * 3600 );
	$new   = false;
	for ( $h = $first; $h < $last; $h += 3600 ) {
		if ( ! isset( $ore[ $h ] ) ) {
			$ore[ $h ] = jef_cache_slice( $h, $h + 3600 );
			$new       = true;
		}
	}
	if ( $new ) {
		$ore = array_filter( $ore, static fn( $h ) => $h > time() - 31 * DAY_IN_SECONDS, ARRAY_FILTER_USE_KEY );
		ksort( $ore );
		file_put_contents( jef_cache_dir() . '/ore.php', "<?php exit; ?>\n" . wp_json_encode( $ore ), LOCK_EX );
	}
	return $ore;
}
add_action( 'jef_cache_ora', 'jef_cache_update' );

/** Somma le ore in un intervallo; aggiunge i minuti dell'ora in corso se $to è adesso. */
function jef_cache_measure( $hours = 24 ) {
	$to   = time();
	$from = max( $to - $hours * 3600, jef_cache_start() );
	$sum  = array( 'da' => $from, 'a' => $to, 'tot' => 0, 'php' => 0, 'leggero' => 0, 'ms' => 0, 'motivi' => array(), 'url' => array(), 'senza_log' => 0, 'fette' => 0, 'php_log' => 0 );
	$add  = static function ( $s ) use ( &$sum ) {
		++$sum['fette'];
		$php = $s['php'];
		if ( $s['log'] ) {
			$php        += $s['log']['maiuscole'];
			$sum['tot'] += max( $php, $s['log']['tot'] - $s['log']['bloccate'] - $s['esclusi'] );
			$sum['php_log']  += $php; // la percentuale usa solo le ore coperte dai log
			$sum['leggero']  += $s['log']['maiuscole'];
			if ( $s['log']['maiuscole'] ) {
				$k                     = 'PHP leggero: W3TC, indirizzo con maiuscole';
				$sum['motivi'][ $k ][0] = ( $sum['motivi'][ $k ][0] ?? 0 ) + $s['log']['maiuscole'];
				$sum['motivi'][ $k ][1] = $sum['motivi'][ $k ][1] ?? 0;
			}
		} else {
			++$sum['senza_log'];
		}
		$sum['php']     += $php;
		$sum['leggero'] += $s['leggero'];
		$sum['ms']      += $s['ms'];
		foreach ( array( 'motivi', 'url' ) as $g ) {
			foreach ( $s[ $g ] as $k => $v ) {
				$sum[ $g ][ $k ] = array( ( $sum[ $g ][ $k ][0] ?? 0 ) + $v[0], ( $sum[ $g ][ $k ][1] ?? 0 ) + $v[1] );
			}
		}
	};
	$ore  = jef_cache_update();
	$cut  = $ore ? max( array_keys( $ore ) ) + 3600 : $from;
	$prev = (int) ceil( $from / 3600 ) * 3600;
	if ( $prev > $from && $from >= $to - 26 * 3600 ) {
		$add( jef_cache_slice( $from, min( $prev, $to ) ) ); // coda iniziale dell'intervallo
	}
	foreach ( $ore as $h => $s ) {
		if ( $h >= $prev && $h < $to ) {
			$add( $s );
		}
	}
	if ( max( $cut, $prev ) < $to ) {
		$add( jef_cache_slice( max( $cut, $prev ), $to ) );
	}
	foreach ( array( 'motivi', 'url' ) as $g ) {
		uasort( $sum[ $g ], static fn( $a, $b ) => $b[1] <=> $a[1] );
	}
	$sum['url'] = array_slice( $sum['url'], 0, 25, true );

	// Attendibilità: mai una stima presentata come misura.
	$nginx = jef_cache_nginx_test();
	if ( ! $sum['fette'] ) {
		$sum['attendibilita'] = 'poche richieste: la misura è appena cominciata';
	} elseif ( $sum['senza_log'] === $sum['fette'] ) {
		$sum['attendibilita'] = 'solo PHP: WordPress non può leggere i log di nginx, la percentuale non è nota';
	} elseif ( true !== $nginx ) {
		$sum['attendibilita'] = 'non valida: ' . ( false === $nginx ? 'nginx non serve le pagine salvate da W3TC, quindi le serve PHP e non si contano' : 'non si riesce a provare se nginx serve le pagine salvate' );
	} elseif ( $sum['senza_log'] ) {
		$sum['attendibilita'] = 'parziale: calcolata solo sulle ore coperte dai log';
	} elseif ( $sum['tot'] < 500 ) {
		$sum['attendibilita'] = 'poche richieste (' . $sum['tot'] . '): aspettare almeno 500';
	} else {
		$sum['attendibilita'] = 'completa';
	}
	$valid       = $sum['tot'] > 0 && 0 !== strpos( $sum['attendibilita'], 'solo PHP' ) && 0 !== strpos( $sum['attendibilita'], 'non valida' );
	$sum['pct']  = $valid ? round( 100 * ( $sum['tot'] - $sum['php_log'] ) / $sum['tot'], 1 ) : null;
	$sum['giorni'] = jef_cache_days( $ore );
	return $sum;
}

/** Percentuale per giorno, dalle ore salvate. */
function jef_cache_days( array $ore ) {
	$days = array();
	foreach ( $ore as $h => $s ) {
		if ( $s['log'] ) {
			$d   = wp_date( 'Y-m-d', $h );
			$php = $s['php'] + $s['log']['maiuscole'];
			$days[ $d ] = array( ( $days[ $d ][0] ?? 0 ) + max( $php, $s['log']['tot'] - $s['log']['bloccate'] - $s['esclusi'] ), ( $days[ $d ][1] ?? 0 ) + $php, ( $days[ $d ][2] ?? 0 ) + $s['ms'] );
		}
	}
	return $days;
}

/**
 * Prova se nginx serve i file di W3TC. Chiede con HEAD una pagina finta messa in cache: nginx la serve, mentre
 * W3TC da PHP rifiuta sempre HEAD (_can_read_cache) e WordPress risponde 404. true, false, o null se la prova
 * non è riuscita. Vale un'ora.
 */
function jef_cache_nginx_test( $force = false ) {
	$old = get_transient( 'jef_cache_nginx' );
	if ( ! $force && false !== $old ) {
		return 'si' === $old ? true : ( 'no' === $old ? false : null );
	}
	$home = parse_url( home_url() );
	$host = strtolower( $home['host'] ?? '' );
	$name = 'jef-prova-' . strtolower( wp_generate_password( 12, false ) );
	$dir  = WP_CONTENT_DIR . '/cache/page_enhanced/' . $host . '/' . $name;
	$res  = null;
	if ( wp_mkdir_p( $dir ) ) {
		foreach ( array( '', '_slash', '_ssl', '_slash_ssl' ) as $s ) {
			file_put_contents( $dir . '/_index' . $s . '.html', $name );
		}
		$slash = '/' === substr( (string) get_option( 'permalink_structure' ), -1 ) ? '/' : '';
		$r     = wp_remote_head(
			( $home['scheme'] ?? 'https' ) . '://' . $host . '/' . $name . $slash,
			array( 'timeout' => 20, 'redirection' => 0, 'sslverify' => false, 'headers' => array( 'Accept-Encoding' => 'identity' ), 'user-agent' => 'Mozilla/5.0 (compatible; JefSonda/1.0)' )
		);
		if ( ! is_wp_error( $r ) ) {
			$code = (int) wp_remote_retrieve_response_code( $r );
			$php  = '' !== wp_remote_retrieve_header( $r, 'x-jef-php' );
			if ( 200 === $code || $php ) {
				$res = ! $php; // altri stati senza PHP: bloccati prima di arrivare al sito
			}
		}
		jef_cache_rmdir( $dir );
	}
	set_transient( 'jef_cache_nginx', null === $res ? 'boh' : ( $res ? 'si' : 'no' ), HOUR_IN_SECONDS );
	return $res;
}
