<?php
/**
 * Aggiornamenti dalla bacheca. Legge info.json dell'ultimo rilascio, un file e non le API di GitHub: quelle
 * hanno un limite orario per IP, che tanti siti sullo stesso server supererebbero.
 */

defined( 'ABSPATH' ) || exit;

if ( is_file( dirname( __DIR__ ) . '/vendor/autoload.php' ) ) {
	require_once dirname( __DIR__ ) . '/vendor/autoload.php';
	\YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
		defined( 'JEF_CACHE_INFO_URL' ) ? JEF_CACHE_INFO_URL : 'https://github.com/jef-srl/jef-cache-performer/releases/latest/download/info.json',
		dirname( __DIR__ ) . '/jef-cache-performer.php',
		'jef-cache-performer'
	);
}
