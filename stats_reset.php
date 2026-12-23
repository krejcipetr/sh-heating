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

$l_vysledek = stats_reset_names ( $l_jmena ? $l_jmena : null );
foreach ( $l_vysledek as $l_nazev => $l_popis ) {
	printf ( "%-24s %s" . PHP_EOL, $l_nazev, $l_popis );
}
$l_pocet = count ( $l_vysledek );

radiators_save ();

printf ( "Vynulovano: %d, puvodni stav je v %sradiators_logs.json" . PHP_EOL, $l_pocet, $GLOBALS ['logs'] );
