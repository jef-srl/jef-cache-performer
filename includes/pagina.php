<?php
/** Strumenti → Cache statica. */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function () {
	add_management_page( 'Cache statica', 'Cache statica', 'manage_options', 'jef-cache', 'jef_cache_page' );
} );

add_action( 'admin_post_jef_cache', static function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Non consentito.', 403 );
	}
	check_admin_referer( 'jef_cache' );
	$do  = sanitize_key( $_POST['fai'] ?? '' );
	$msg = 'Fatto.';
	switch ( $do ) {
		case 'base':
		case 'ripristina':
		case 'regole_w3tc':
			if ( jef_cache_w3tc_on() ) {
				$err = 'base' === $do ? jef_cache_w3tc_apply() : ( 'ripristina' === $do ? jef_cache_w3tc_restore() : jef_cache_w3tc_rules() );
				$msg = $err ? 'W3TC non ha potuto scrivere tutto: ' . $err : 'Fatto. Controlla lo stato in Regole nginx in Plesk.';
			}
			break;
		case 'correzioni':
			$new = array( 'soglia' => min( 100, max( 1, (int) ( $_POST['soglia'] ?? 90 ) ) ) );
			foreach ( array( 'c404', 'rest', 'sessione', 'nonce' ) as $k ) {
				$new[ $k ] = ! empty( $_POST[ $k ] );
			}
			$new['rest_rotte'] = sanitize_textarea_field( wp_unslash( $_POST['rest_rotte'] ?? '' ) );
			jef_cache_set( $new );
			jef_cache_clear();
			break;
		case 'regole_sito':
			if ( false !== strpos( (string) wp_unslash( $_POST['regole_sito'] ?? '' ), 'generato da Strumenti > Cache statica' ) ) {
				$msg = 'Non salvato: hai incollato il testo già generato dal pannello. Qui vanno solo le regole proprie del sito.';
				break;
			}
			jef_cache_set( array( 'regole_sito' => jef_cache_site_rules( (string) wp_unslash( $_POST['regole_sito'] ?? '' ) ) ) );
			break;
		case 'confermate':
			jef_cache_set( array( 'regole_attive' => jef_cache_block_hash() ) );
			jef_cache_ht_accept();
			$r   = jef_cache_nginx_test( true );
			$msg = true === $r ? 'Tutto a posto: nginx serve le pagine salvate.' : ( false === $r ? 'Annotato, ma nginx NON serve ancora le pagine salvate: controlla di aver incollato tutto il testo e premuto Applica in Plesk.' : 'Annotato, ma la prova non è riuscita: il sito non risponde a se stesso.' );
			break;
		case 'htaccess':
			jef_cache_ht_scan();
			break;
	}
	set_transient( 'jef_cache_msg_' . get_current_user_id(), $msg, 60 );
	wp_safe_redirect( admin_url( 'tools.php?page=jef-cache' ) );
	exit;
} );

function jef_cache_button( $do, $label, $class = 'button' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 6px 6px 0">';
	wp_nonce_field( 'jef_cache' );
	echo '<input type="hidden" name="action" value="jef_cache"><button class="' . esc_attr( $class ) . '" name="fai" value="' . esc_attr( $do ) . '">' . esc_html( $label ) . '</button></form>';
}

function jef_cache_table( array $rows, array $head ) {
	echo '<table class="widefat striped" style="max-width:1100px"><thead><tr>';
	foreach ( $head as $h ) {
		echo '<th>' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr>';
		foreach ( $r as $c ) {
			echo '<td style="word-break:break-word">' . esc_html( (string) $c ) . '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}

function jef_cache_page() {
	$hours = min( 168, max( 1, (int) ( $_GET['ore'] ?? 24 ) ) );
	$m     = jef_cache_measure( $hours );
	$o     = jef_cache_opt();
	$sec   = static fn( $ms ) => number_format_i18n( $ms / 1000, $ms < 10000 ? 1 : 0 );
	$msg   = get_transient( 'jef_cache_msg_' . get_current_user_id() );

	echo '<div class="wrap"><h1>Cache statica</h1>';
	if ( $msg ) {
		delete_transient( 'jef_cache_msg_' . get_current_user_id() );
		echo '<div class="notice notice-info"><p>' . esc_html( $msg ) . '</p></div>';
	}

	echo '<p style="font-size:1.6em;margin:.5em 0"><strong>' . ( null === $m['pct'] ? 'Percentuale non misurabile' : esc_html( number_format_i18n( $m['pct'], 1 ) ) . '%' ) . '</strong> delle pagine servite da nginx senza PHP (obiettivo ' . (int) $o['soglia'] . '%)</p>';
	echo '<p>Ultime ' . (int) round( ( $m['a'] - $m['da'] ) / 3600 ) . ' ore. Attendibilità: <strong>' . esc_html( $m['attendibilita'] ) . '</strong>.<br>';
	echo 'Richieste di pagine: ' . ( $m['tot'] ? (int) $m['tot'] : 'non note' ) . '. Arrivate a PHP: ' . (int) $m['php'] . ', di cui ' . (int) $m['leggero'] . ' a PHP leggero. Secondi di PHP: ' . esc_html( $sec( $m['ms'] ) ) . '.</p><p>';
	foreach ( array( 1 => '1 ora', 24 => '24 ore', 72 => '3 giorni', 168 => '7 giorni' ) as $h => $l ) {
		echo '<a class="button' . ( $h === $hours ? ' button-primary' : '' ) . '" href="' . esc_url( admin_url( 'tools.php?page=jef-cache&ore=' . $h ) ) . '">' . esc_html( $l ) . '</a> ';
	}
	echo '</p>';

	$todo = jef_cache_todo( $m );
	if ( $todo ) {
		echo '<h2>Punti aperti</h2><ul style="list-style:disc;margin-left:1.5em">';
		foreach ( $todo as $t ) {
			echo '<li>' . esc_html( $t ) . '</li>';
		}
		echo '</ul>';
	}

	echo '<h2>Rapporto da copiare</h2><p>Un testo unico da incollare a Claude. Non contiene IP, valori dei parametri o credenziali.</p>';
	echo '<textarea readonly rows="8" style="width:100%;max-width:1100px;font-family:monospace" onclick="this.select()">' . esc_textarea( jef_cache_report( $hours ) ) . '</textarea>';

	echo '<h2>Perché arrivano a PHP</h2>';
	jef_cache_table( array_map( static fn( $k, $v ) => array( $k, $v[0], $sec( $v[1] ) ), array_keys( $m['motivi'] ), $m['motivi'] ), array( 'Motivo', 'Richieste', 'Secondi di PHP' ) );
	echo '<h2>Indirizzi più costosi</h2>';
	jef_cache_table( array_map( static fn( $k, $v ) => array( $k, $v[0], $sec( $v[1] ) ), array_keys( $m['url'] ), $m['url'] ), array( 'Indirizzo', 'Richieste', 'Secondi di PHP' ) );

	if ( $m['giorni'] ) {
		echo '<h2>Andamento</h2>';
		$rows = array();
		foreach ( array_reverse( $m['giorni'], true ) as $d => $v ) {
			$rows[] = array( wp_date( 'D j M', strtotime( $d . ' 12:00' ) ), $v[0] ? number_format_i18n( 100 * ( $v[0] - $v[1] ) / $v[0], 1 ) . '%' : '-', $v[0], $sec( $v[2] ) );
		}
		jef_cache_table( $rows, array( 'Giorno', 'Da nginx', 'Richieste di pagine', 'Secondi di PHP' ) );
	}

	echo '<h2>Svuotamenti</h2>';
	$rows = array();
	foreach ( jef_cache_read( 'svuota', $m['da'] ) as $r ) {
		$rows[] = array( wp_date( 'd/m H:i', (int) $r[0] ), $r[1], $r[2], $r[3] );
	}
	$rows ? jef_cache_table( array_slice( array_reverse( $rows ), 0, 30 ), array( 'Quando', 'Cosa', 'Chi', 'Da dove' ) ) : print( '<p>Nessuno nel periodo.</p>' );

	if ( jef_cache_w3tc_on() ) {
		echo '<h2>Impostazioni di W3 Total Cache</h2>';
		$diff = jef_cache_w3tc_diff();
		if ( $diff ) {
			$show = static fn( $v ) => is_array( $v ) ? count( $v ) . ' valori' : wp_json_encode( $v );
			jef_cache_table( array_map( static fn( $k, $d ) => array( $k, $show( $d[0] ), $show( $d[1] ) ), array_keys( $diff ), $diff ), array( 'Impostazione', 'Ora', 'Base' ) );
			echo '<p>';
			jef_cache_button( 'base', 'Applica la base', 'button button-primary' );
			echo '</p>';
		} else {
			echo '<p>Uguali alla base.</p>';
		}
		if ( get_option( 'jef_cache_w3tc_prima' ) ) {
			jef_cache_button( 'ripristina', 'Rimetti i valori di prima' );
		}
	}

	echo '<h2>Correzioni</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'jef_cache' );
	echo '<input type="hidden" name="action" value="jef_cache"><input type="hidden" name="fai" value="correzioni">';
	$fix = array(
		'c404'     => 'Pagine inesistenti (404) salvate per un giorno',
		'rest'     => 'Risposte REST salvate per un giorno, solo per le rotte qui sotto',
		'sessione' => 'Niente cookie di sessione PHP a chi non ne ha già uno (quando un plugin la apre a tutti)',
		'nonce'    => 'Nonce dei visitatori validi più a lungo delle pagine salvate',
	);
	foreach ( $fix as $k => $l ) {
		echo '<p><label><input type="checkbox" name="' . esc_attr( $k ) . '" value="1"' . checked( $o[ $k ], true, false ) . '> ' . esc_html( $l ) . '</label></p>';
	}
	echo '<p><label for="jef-rotte">Rotte REST, una per riga: rotta, parametri ammessi, parametri da ignorare con il meno davanti. <code>ID</code> vale un numero, <code>*</code> un segmento.</label><br><textarea id="jef-rotte" name="rest_rotte" rows="4" style="width:100%;max-width:1100px;font-family:monospace" placeholder="/contact-form-7/v1/contact-forms/ID/feedback/schema">' . esc_textarea( $o['rest_rotte'] ) . '</textarea></p>';
	echo '<p><label>Obiettivo <input type="number" name="soglia" min="1" max="100" style="width:5em" value="' . (int) $o['soglia'] . '">%</label></p>';
	echo '<p><button class="button button-primary">Salva</button></p></form>';

	echo '<h2>File .htaccess</h2><p>Con solo nginx questi file non hanno più effetto. Una cartella vietata qui e non in nginx diventa pubblica.</p>';
	$ht = (array) get_option( 'jef_cache_htaccess', array() );
	if ( ! empty( $ht['file'] ) ) {
		jef_cache_table( array_map( static fn( $p, $f ) => array( $p, $f['tipo'] ), array_keys( $ht['file'] ), $ht['file'] ), array( 'File', 'Cosa fa' ) );
		if ( ! $ht['completo'] || $ht['non_leggibili'] ) {
			echo '<p><strong>Inventario incompleto.</strong> Da controllare in File Manager: ' . esc_html( implode( ', ', $ht['non_leggibili'] ) ?: 'tempo scaduto' ) . '</p>';
		}
	}
	echo '<p>';
	jef_cache_button( 'htaccess', 'Cerca i file .htaccess' );
	echo '</p>';

	$state = jef_cache_block_state();
	echo '<h2>Regole nginx in Plesk</h2><p style="max-width:1100px">nginx può servire da solo le pagine salvate, ma deve sapere dove trovarle. Qui trovi il testo già pronto: lo incolla in Plesk un amministratore, una volta sola.</p>';
	echo '<div class="notice inline notice-' . ( 'attuali' === $state ? 'success' : 'warning' ) . '" style="max-width:1075px;margin:0 0 1em"><p><strong>' . esc_html( jef_cache_block_advice() ) . '</strong></p></div>';

	echo '<h3>1. Conserva le regole che hai già</h3><p style="max-width:1100px">La prima volta, copia qui tutto quello che c\'è ora in Plesk, nelle Direttive nginx aggiuntive (redirect, immagini, accessi). Finirà in cima al testo del passaggio 2. Le righe doppie di W3 Total Cache e dei permalink vengono tolte da sole. Se in Plesk non c\'è nulla, salta questo passaggio.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'jef_cache' );
	echo '<input type="hidden" name="action" value="jef_cache"><textarea id="jef-sito" name="regole_sito" aria-label="Regole di questo sito" rows="5" style="width:100%;max-width:1100px;font-family:monospace">' . esc_textarea( $o['regole_sito'] ) . '</textarea><p><button class="button" name="fai" value="regole_sito">Salva e aggiorna il testo</button></p></form>';

	echo '<h3>2. Incolla questo testo in Plesk</h3>';
	if ( jef_cache_w3tc_on() && ! jef_cache_w3tc_ready() ) {
		echo '<p><strong>Prima manca un pezzo:</strong> W3 Total Cache non ha ancora scritto le sue regole.</p><p>';
		jef_cache_button( 'regole_w3tc', 'Fai scrivere le regole a W3 Total Cache', 'button button-primary' );
		echo '</p>';
	} else {
		echo '<p style="max-width:1100px">In Plesk: dominio → Impostazioni Apache e nginx → Direttive nginx aggiuntive. Tieni da parte una copia di quello che c\'è, <strong>sostituisci tutto</strong> con questo testo e premi Applica. Se Plesk segnala un errore, rimetti la copia.</p>';
		echo '<textarea id="jef-blocco" readonly aria-label="Testo da incollare in Plesk" rows="12" style="width:100%;max-width:1100px;font-family:monospace" onclick="this.select()">' . esc_textarea( jef_cache_block() ) . '</textarea>';
		echo '<h3>3. Conferma</h3><p>Il pannello prova subito se nginx serve le pagine, e ti avviserà se in futuro il testo cambia.</p><p>';
		jef_cache_button( 'confermate', 'Ho incollato il testo: controlla', 'button button-primary' );
		echo '</p>';
	}
	echo '</div>';
}
