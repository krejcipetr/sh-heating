<?php
/*
 * Vynuluje statistiku doby topeni radiatoru a kotlu v state/radiators.json, pocita se pak znovu od nuly.
 *
 * Pouziti: php stats_reset.php [nazev ...]
 *   bez nazvu  - vsechny radiatory i kotle
 *   s nazvy    - jen uvedene radiatory/kotle, napr. php stats_reset.php Dcera plyn
 *
 * Prave bezici topeni se zacne pocitat od ted. Puvodni stav zustane v state/radiators_logs.json
 * (radiators_save tam pred kazdym ulozenim pripise predchozi obsah). Lze spustit i za behu daemonu,
 * pristup k JSON hlida semafor.
 */
chdir ( dirname ( __FILE__ ) );

require_once 'config.php';
require_once 'inc/radiator.php';

$l_jmena = array_slice ( $argv, 1 );

radiators_load ();

// Kontrola zadanych nazvu
$l_existujici = array_merge ( array_column ( $GLOBALS ['heating'] ['radiators'], 'name' ), array_column ( $GLOBALS ['heating'] ['sources'], 'name' ) );
$l_nezname = array_diff ( $l_jmena, $l_existujici );
if ( $l_nezname ) {
	semup ();
	fprintf ( STDERR, "Neznamy radiator/kotel: %s" . PHP_EOL . "Existuji: %s" . PHP_EOL, implode ( ', ', $l_nezname ), implode ( ', ', $l_existujici ) );
	exit ( 1 );
}

$l_ted = date ( FORMAT_DATETIME );

/**
 * Vynuluje statistiku, bezici topeni se zacne pocitat od ted
 *
 * @param array $a_polozka radiator nebo kotel
 * @param array $a_beh pole, ve kterem je 'runningfrom' (u radiatoru 'control', u kotle samotny kotel)
 * @return string popis pro vypis
 */
function stats_reset ( &$a_polozka, &$a_beh, $a_ted ) {
	$l_puvodne = floatval ( $a_polozka ['statistic'] ['summary'] ?? 0 );
	$a_polozka ['statistic'] = array ('day' => array (), 'summary' => 0 );
	if ( ! empty ( $a_beh ['runningfrom'] ) ) {
		$a_beh ['runningfrom'] = $a_ted;
		return sprintf ( "%.1f hod -> 0 (topi, pocita se od %s)", $l_puvodne / 60, $a_ted );
	}
	return sprintf ( "%.1f hod -> 0", $l_puvodne / 60 );
}

$l_pocet = 0;

foreach ( array_keys ( $GLOBALS ['heating'] ['radiators'] ) as $l_idx ) {
	$l_radiator = & $GLOBALS ['heating'] ['radiators'] [$l_idx];
	if ( $l_jmena && ! in_array ( $l_radiator ['name'], $l_jmena, true ) ) {
		continue;
	}
	// 'control' nezakladat - podle jeho existence heating_control.php inicializuje novy radiator
	$l_beh = $l_radiator ['control'] ?? array ();
	printf ( "Radiator %-15s %s" . PHP_EOL, $l_radiator ['name'], stats_reset ( $l_radiator, $l_beh, $l_ted ) );
	if ( isset ( $l_radiator ['control'] ) ) {
		$l_radiator ['control'] = $l_beh;
	}
	$l_pocet ++;
	unset ( $l_radiator );
}

foreach ( array_keys ( $GLOBALS ['heating'] ['sources'] ) as $l_idx ) {
	$l_source = & $GLOBALS ['heating'] ['sources'] [$l_idx];
	if ( $l_jmena && ! in_array ( $l_source ['name'], $l_jmena, true ) ) {
		continue;
	}
	printf ( "Kotel    %-15s %s" . PHP_EOL, $l_source ['name'], stats_reset ( $l_source, $l_source, $l_ted ) );
	$l_pocet ++;
	unset ( $l_source );
}

radiators_save ();

printf ( "Vynulovano: %d, puvodni stav je v %sradiators_logs.json" . PHP_EOL, $l_pocet, $GLOBALS ['logs'] );
