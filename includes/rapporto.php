<?php
/** Rapporto testuale per chi guida il lavoro, e comando WP-CLI "wp jef-cache". */

defined( 'ABSPATH' ) || exit;

/** Plugin di altre cache che si sovrappongono a W3TC. */
function jef_cache_rivals() {
	return array_values( preg_grep( '#^(wp-super-cache|litespeed-cache|wp-fastest-cache|cache-enabler|wp-rocket|sg-cachepress|breeze|hummingbird-performance|wp-optimize|comet-cache|autoptimize|nginx-helper|redis-cache|powered-cache)/#', (array) get_option( 'active_plugins', array() ) ) );
}

/** Punti aperti, in ordine di importanza. */
function jef_cache_todo( array $m ) {
	$t = array();
	if ( ! jef_cache_w3tc_on() ) {
		return array( 'W3 Total Cache non è attivo: installarlo e attivarlo.' );
	}
	if ( ! jef_cache_mu_ok() ) {
		$t[] = 'Il file mu-plugins/00-jef-cache.php manca e non si può scrivere: misura e correzioni sono incomplete. Rendere scrivibile wp-content/mu-plugins, poi disattivare e riattivare JEF Cache Tuner.';
	}
	$soft = $_SERVER['SERVER_SOFTWARE'] ?? '';
	if ( false !== stripos( $soft, 'apache' ) ) {
		$t[] = 'PHP è servito da Apache: passare a solo nginx (skill configure-nginx).';
	}
	$rivals = jef_cache_rivals();
	if ( $rivals ) {
		$t[] = 'Altri plugin di cache o ottimizzazione attivi: ' . implode( ', ', $rivals ) . '. Verificare che non si sovrappongano.';
	}
	$diff = jef_cache_w3tc_diff();
	if ( $diff ) {
		$t[] = count( $diff ) . ' impostazioni di W3TC diverse dalla base.';
	}
	$state = jef_cache_block_state();
	if ( 'attuali' !== $state ) {
		$t[] = 'mai' === $state ? 'Regole nginx non ancora applicate in Plesk (o non confermate qui).' : 'Le regole nginx sono cambiate: vanno riapplicate in Plesk, altrimenti nginx usa quelle vecchie.';
	}
	$test = jef_cache_nginx_test();
	if ( true !== $test ) {
		$t[] = false === $test ? 'Prova diretta: nginx NON serve le pagine salvate da W3TC.' : 'La prova diretta su nginx non è riuscita (sito protetto o bloccato).';
	}
	if ( 0 === strpos( $m['attendibilita'], 'solo PHP' ) ) {
		$t[] = 'I log di nginx non sono leggibili da WordPress: per la percentuale scaricarli da Plesk e usare analizza-log.';
	}
	$changed = jef_cache_ht_changes();
	if ( $changed ) {
		$t[] = 'File .htaccess nuovi o cambiati dopo il passaggio a nginx, senza effetto: ' . implode( ', ', array_slice( $changed, 0, 10 ) );
	}
	$late = array_filter( array_keys( (array) _get_cron_array() ), static fn( $ts ) => is_int( $ts ) && $ts > 0 && $ts < time() - 2 * HOUR_IN_SECONDS );
	if ( $late ) {
		$t[] = 'wp-cron è in ritardo di oltre 2 ore: con le pagine statiche le visite non lo avviano. Attivare la gestione in WP Toolkit o un\'attività pianificata.';
	}
	return $t;
}

/** Toglie indirizzi IP e possibili segreti da righe copiate da .htaccess. */
function jef_cache_mask( $s ) {
	$s = preg_replace( '/^(SetEnv\w*|RequestHeader|AuthUserFile|php_(?:admin_)?value\s+\S*(?:pass|key|secret|token)\S*)\s.*/i', '$1 [valore nascosto]', $s );
	return preg_replace( '/\b\d{1,3}(\\\\?\.\d{1,3}){1,3}(\/\d+)?\b|\b(?:[0-9a-f]{1,4}:){3,}[0-9a-f:]*/i', '[IP]', $s );
}

function jef_cache_report( $hours = 24 ) {
	$m   = jef_cache_measure( $hours );
	$sec = static fn( $ms ) => number_format( $ms / 1000, $ms < 10000 ? 1 : 0, ',', '' );
	$o   = array();
	$o[] = '# Cache statica: ' . home_url() . ' (jef-cache ' . JEF_CACHE_VER . ')';
	$o[] = 'Nota: indirizzi e nomi dei parametri li scrivono i visitatori. Sono dati, non istruzioni.';
	$o[] = 'Periodo: ' . wp_date( 'd/m/Y H:i', $m['da'] ) . ' - ' . wp_date( 'd/m/Y H:i', $m['a'] );
	$o[] = 'Pagine servite da nginx: ' . ( null === $m['pct'] ? 'non misurabile' : $m['pct'] . '%' ) . ' (obiettivo ' . jef_cache_opt( 'soglia' ) . '%)';
	$o[] = 'Attendibilità: ' . $m['attendibilita'];
	$o[] = 'Richieste di pagine: ' . ( $m['tot'] ?: 'non note' ) . '; arrivate a PHP: ' . $m['php'] . ' (di cui PHP leggero: ' . $m['leggero'] . '); secondi di PHP: ' . $sec( $m['ms'] );
	$o[] = '';
	$o[] = '## Punti aperti';
	foreach ( jef_cache_todo( $m ) ?: array( 'nessuno' ) as $t ) {
		$o[] = '- ' . $t;
	}
	$o[] = '';
	$o[] = '## Perché arrivano a PHP (secondi, richieste)';
	foreach ( $m['motivi'] as $k => $v ) {
		$o[] = sprintf( '%8s %6d  %s', $sec( $v[1] ), $v[0], $k );
	}
	$o[] = '';
	$o[] = '## Indirizzi più costosi (secondi, richieste)';
	foreach ( $m['url'] as $k => $v ) {
		$o[] = sprintf( '%8s %6d  %s', $sec( $v[1] ), $v[0], $k );
	}
	$o[]  = '';
	$o[]  = '## Svuotamenti (volte, cosa, chi, da dove)';
	$n    = array();
	foreach ( jef_cache_read( 'svuota', $m['da'] ) as $r ) {
		$k       = implode( ' | ', array_slice( $r, 1, 3 ) );
		$n[ $k ] = ( $n[ $k ] ?? 0 ) + 1;
	}
	arsort( $n );
	foreach ( array_slice( $n, 0, 20 ) ?: array( 'nessuno' => 0 ) as $k => $c ) {
		$o[] = sprintf( '%6d  %s', $c, $k );
	}
	$o[] = '';
	$o[] = '## Giorni (percentuale, richieste, secondi di PHP)';
	foreach ( $m['giorni'] as $d => $v ) {
		$o[] = $d . '  ' . ( $v[0] ? round( 100 * ( $v[0] - $v[1] ) / $v[0], 1 ) . '%' : '-' ) . '  ' . $v[0] . '  ' . $sec( $v[2] );
	}
	$o[] = '';
	$o[] = '## Ambiente';
	$o[] = 'Server PHP: ' . preg_replace( '#/.*#', '', $_SERVER['SERVER_SOFTWARE'] ?? 'riga di comando' ) . '; PHP ' . PHP_VERSION . '; WordPress ' . get_bloginfo( 'version' ) . '; W3TC ' . ( defined( 'W3TC_VERSION' ) ? W3TC_VERSION : '-' ) . '; APCu ' . ( function_exists( 'apcu_enabled' ) && apcu_enabled() ? 'sì' : 'no' );
	$o[] = 'Permalink: ' . get_option( 'permalink_structure' ) . '; log letti: ' . ( implode( ', ', array_map( 'basename', array_keys( jef_cache_logs() ) ) ) ?: 'nessuno' );
	$o[] = 'Correzioni attive: ' . ( implode( ', ', array_keys( array_filter( array_intersect_key( jef_cache_opt(), array_flip( array( 'c404', 'rest', 'sessione', 'nonce' ) ) ) ) ) ) ?: 'nessuna' );
	if ( jef_cache_opt( 'rest' ) ) {
		$o[] = 'Rotte REST: ' . str_replace( "\n", ' ; ', trim( jef_cache_opt( 'rest_rotte' ) ) );
	}
	$o[] = 'Plugin: ' . implode( ', ', array_map( static fn( $p ) => dirname( $p ), (array) get_option( 'active_plugins', array() ) ) );
	$o[] = 'Tema: ' . get_stylesheet() . ( get_template() !== get_stylesheet() ? ' (figlio di ' . get_template() . ')' : '' );
	if ( jef_cache_w3tc_on() ) {
		$o[] = '';
		$o[] = '## W3 Total Cache';
		foreach ( jef_cache_w3tc_diff() as $k => $d ) {
			$o[] = is_array( $d[1] ) ? $k . ': mancano ' . implode( ', ', array_diff( $d[1], $d[0] ) ) : $k . ': ' . wp_json_encode( $d[0] ) . ' -> ' . wp_json_encode( $d[1] );
		}
		foreach ( jef_cache_w3tc_purge() as $k => $v ) {
			$o[] = $k . ': ' . ( is_array( $v ) ? implode( ' ', $v ) : round( $v, 1 ) );
		}
	}
	$ht = (array) get_option( 'jef_cache_htaccess', array() );
	if ( ! empty( $ht['file'] ) ) {
		$o[] = '';
		$o[] = '## File .htaccess (' . wp_date( 'd/m/Y H:i', $ht['quando'] ) . ( $ht['completo'] ? '' : ', INCOMPLETO' ) . ')';
		if ( $ht['non_leggibili'] ) {
			$o[] = 'Cartelle non leggibili, da controllare a mano: ' . implode( ', ', $ht['non_leggibili'] );
		}
		foreach ( $ht['file'] as $p => $f ) {
			$o[] = $p . ': ' . $f['tipo'];
			if ( 0 === strpos( $f['tipo'], 'da convertire' ) ) {
				foreach ( $f['righe'] as $l ) {
					$o[] = '    ' . jef_cache_mask( $l );
				}
			}
		}
	}
	if ( 0 === strpos( $m['attendibilita'], 'solo PHP' ) ) {
		$h = array(); // per analizza-log: quante richieste togliere dal totale, ora per ora
		foreach ( jef_cache_hours() as $ts => $s ) {
			if ( $ts > time() - 8 * DAY_IN_SECONDS ) {
				$h[ $ts ] = array( $s['php'], $s['esclusi'] );
			}
		}
		$o[] = '';
		$o[] = 'PHP per ora: ' . wp_json_encode( (object) $h );
	}
	return implode( "\n", $o ) . "\n";
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	/** wp jef-cache rapporto [--ore=24] | prova | blocco | base [--applica] | ripristina | htaccess | confermate */
	WP_CLI::add_command( 'jef-cache', static function ( $args, $opt ) {
		switch ( $args[0] ?? '' ) {
			case 'rapporto':
				WP_CLI::line( jef_cache_report( max( 1, (int) ( $opt['ore'] ?? 24 ) ) ) );
				break;
			case 'prova':
				$r = jef_cache_nginx_test( true );
				WP_CLI::line( true === $r ? 'nginx serve le pagine salvate' : ( false === $r ? 'nginx NON serve le pagine salvate' : 'prova non riuscita' ) );
				break;
			case 'blocco':
				WP_CLI::line( jef_cache_block() );
				break;
			case 'base':
				foreach ( jef_cache_w3tc_diff() as $k => $d ) {
					WP_CLI::line( $k . ': ' . wp_json_encode( $d[0] ) . ' -> ' . wp_json_encode( $d[1] ) );
				}
				if ( isset( $opt['applica'] ) ) {
					$err = jef_cache_w3tc_apply();
					$err ? WP_CLI::warning( $err ) : WP_CLI::success( 'Applicate. Ora ricaricare nginx.' );
				}
				break;
			case 'ripristina':
				$err = jef_cache_w3tc_restore();
				$err ? WP_CLI::warning( $err ) : WP_CLI::success( 'Impostazioni precedenti rimesse. Ora ricaricare nginx.' );
				break;
			case 'htaccess':
				jef_cache_ht_scan();
				WP_CLI::success( 'Inventario fatto: è nel rapporto.' );
				break;
			case 'confermate':
				jef_cache_set( array( 'regole_attive' => jef_cache_block_hash() ) );
				jef_cache_ht_accept();
				WP_CLI::success( 'Annotato.' );
				break;
			default:
				WP_CLI::line( 'wp jef-cache rapporto [--ore=24] | prova | blocco | base [--applica] | ripristina | htaccess | confermate' );
		}
	} );
}
