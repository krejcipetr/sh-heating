<?php
require_once 'sem.php';

/**
 * Informace o radiatoru behem rizeni
 *
 * @param array $a_radiator
 * @return string
 */
function control_info_radiator ( $a_radiator ) {
	$l_day = mktime ( 0, 0, 0 );
	$l_cas = ($a_radiator [ 'control' ] [ 'runningfrom' ]) ? ((time () - strtotime ( $a_radiator [ 'control' ] [ 'runningfrom' ] )) / 60) : 0;
	return sprintf ( "Name: %s" . PHP_EOL, $a_radiator [ 'name' ] ) . (($a_radiator [ 'current' ] != $a_radiator [ 'previous' ]) ? sprintf ( "Current temp: %.1f=>%.1f" . PHP_EOL, $a_radiator [ 'previous' ], $a_radiator [ 'current' ] ) : sprintf (
			"Current temp: %.1f" . PHP_EOL, $a_radiator [ 'current' ] )) . sprintf ( "Required temp: %.1f" . PHP_EOL, $a_radiator [ 'required' ] ) . sprintf ( "Direction: %d" . PHP_EOL, $a_radiator [ 'control' ] [ 'direction' ] ) . sprintf (
			"Heating: %d" . PHP_EOL, $a_radiator [ 'control' ] [ 'heating' ] ) . sprintf ( "State: %s" . PHP_EOL, $a_radiator [ 'control' ] [ 'state' ] ) . sprintf ( "Today: %.1f hours" . PHP_EOL,
			floatval ( ($a_radiator [ 'statistic' ] [ 'day' ] [ $l_day ] + $l_cas) / 60 ) ) . sprintf ( "Summary: %.1f hours" . PHP_EOL, floatval ( ($a_radiator [ 'statistic' ] [ 'summary' ] + $l_cas) / 60 ) ) . sprintf ( "Running from: %s" . PHP_EOL,
			$a_radiator [ 'control' ] [ 'runningfrom' ] ) . sprintf ( "Time: %.1f min" . PHP_EOL, floatval ( $l_cas ) );
}

/**
 *
 * @param array $a_source
 * @return string
 */
function control_info_source ( $a_source ) {
	$l_cas = ($a_source [ 'runningfrom' ]) ? ((time () - strtotime ( $a_source [ 'runningfrom' ] )) / 60) : 0;
	return sprintf ( "Name: %s" . PHP_EOL, $a_source [ 'name' ] ) . sprintf ( "State: %b" . PHP_EOL, $a_source [ 'state' ] ) . sprintf ( "Requested: %b" . PHP_EOL, $a_source [ 'requested' ] ?? 0 ) . sprintf ( "Today: %.1f hours" . PHP_EOL,
			floatval ( ($a_source [ 'statistic' ] [ 'day' ] [ mktime ( 0, 0, 0 ) ] + $l_cas) / 60 ) ) . sprintf ( "Summary: %.1f hours" . PHP_EOL, floatval ( ($a_source [ 'statistic' ] [ 'summary' ] + $l_cas) / 60 ) ) . sprintf (
			"Running from: %s" . PHP_EOL, $a_source [ 'runningfrom' ] ) . sprintf ( "Time: %.1f min" . PHP_EOL, floatval ( $l_cas ) );
}

/**
 * Ulozi globalni promenou na FS
 */
function radiators_save () {
	array_walk ( $GLOBALS [ 'heating' ][ 'radiators' ], 'radiator_clean' );

	file_put_contents ( $GLOBALS [ 'logs' ] . 'radiators_logs.json', file_get_contents ( $GLOBALS [ 'logs' ] . 'radiators.json' ), FILE_APPEND );
	file_put_contents ( $GLOBALS [ 'logs' ] . 'radiators.json', json_encode ( $GLOBALS [ 'heating' ] ) );

	semup ();
}

function radiators_load () {
	semdown ();
	$GLOBALS [ 'heating' ] = json_decode ( file_get_contents ( $GLOBALS [ 'logs' ] . 'radiators.json' ), true );

	array_walk ( $GLOBALS [ 'heating' ][ 'radiators' ], 'radiator_clean' );
}


/**
 * Vrati radiator podle jmena
 *
 * @param string $a_name
 * @return unknown|boolean
 */
function & radiator_getbyname ( $a_name ) {
	foreach ( array_keys ( $GLOBALS [ 'heating' ] [ 'radiators' ] ) as $l_idx ) {
		if ( $GLOBALS [ 'heating' ] [ 'radiators' ] [ $l_idx ][ 'name' ] == $a_name ) {
			return $GLOBALS [ 'heating' ] [ 'radiators' ] [ $l_idx ];
		}
	}
	return false;
}

function radiator_clean ( &$l_radiator ) {
	foreach ( ['pondeli', 'utery', 'streda', 'ctvrtek', 'patek', 'sobota', 'nedele'] as $x ) {
		// Casy zaokrouhlene na 10 minut (jako v hlavici), prazdne a neplatne intervaly pryc
		$l_intervaly = array();
		foreach ( is_array ( $l_radiator[ $x ] ?? null ) ? $l_radiator[ $x ] : [] as $v ) {
			$l_interval = radiator_interval_round ( $v[ 'from' ] ?? '', $v[ 'to' ] ?? '' );
			if ( $l_interval !== false ) {
				$l_intervaly[] = $l_interval;
			}
		}
		$l_radiator[ $x ] = $l_intervaly;
		usort ( $l_radiator[ $x ], function ( $a, $b ): int {
			return strcmp ( $a[ 'from' ], $b[ 'from' ] );
		} );
	}

	// Dovolena vzdy ve formatu FORMAT_DOVOLENA (prevede i stary format m/d/y)
	if ( is_array ( $l_radiator[ 'dovolena' ] ?? null ) ) {
		foreach ( ['from', 'to'] as $x ) {
			$l_time = dovolena_time ( $l_radiator[ 'dovolena' ][ $x ] ?? '' );
			if ( $l_time !== false ) {
				$l_radiator[ 'dovolena' ][ $x ] = date ( FORMAT_DOVOLENA, $l_time );
			}
		}
	}
}

/**
 * Prevede zacatek/konec dovolene na timestamp.
 * Prijme FORMAT_DOVOLENA ("d.m.Y H"), stary format "m/d/y H" i s minutami (":00" z GUI).
 *
 * @param string $a_value
 * @return integer|false
 */
function dovolena_time ( $a_value ) {
	$a_value = trim ( ( string ) $a_value );
	if ( $a_value === '' ) {
		return false;
	}
	// Jen hodina bez minut - strtotime potrebuje HH:MM
	if ( preg_match ( '/ [0-9]{1,2}$/', $a_value ) ) {
		$a_value .= ':00';
	}
	return strtotime ( $a_value );
}

/**
 * Je radiator v danem okamziku na dovolene?
 * Dovolena plati od zacatku (vcetne) do konce (bez konce), stejne jako v hlavici.
 *
 * @param array $a_radiator
 * @param integer|null $a_time
 * @return boolean
 */
function radiator_dovolena_active ( $a_radiator, $a_time = null ) {
	$a_time = $a_time ?? time ();
	if ( !is_array ( $a_radiator[ 'dovolena' ] ?? null ) ) {
		return false;
	}
	$l_from = dovolena_time ( $a_radiator[ 'dovolena' ][ 'from' ] ?? '' );
	$l_to = dovolena_time ( $a_radiator[ 'dovolena' ][ 'to' ] ?? '' );
	if ( $l_from === false || $l_to === false ) {
		return false;
	}
	return $l_from <= $a_time && $a_time < $l_to;
}

/**
 * Pozadovana teplota podle nastaveni radiatoru: behem dovolene teplota dovolene,
 * jinak podle tydenniho programu denni (comfort) nebo nocni (night).
 *
 * @param array $a_radiator
 * @param integer|null $a_time
 * @return float
 */
function radiator_required_by_schedule ( $a_radiator, $a_time = null ) {
	$a_time = $a_time ?? time ();

	if ( radiator_dovolena_active ( $a_radiator, $a_time ) ) {
		return floatval ( $a_radiator[ 'dovolena' ][ 'temp' ] );
	}

	$l_den = ['pondeli', 'utery', 'streda', 'ctvrtek', 'patek', 'sobota', 'nedele'] [ intval ( date ( "N", $a_time ) ) - 1 ];
	$l_cas = date ( "H:i", $a_time );
	$l_platne = array_filter ( $a_radiator[ $l_den ] ?? [], function ( $l_interval ) use ( $l_cas ) {
		return $l_interval[ 'from' ] <= $l_cas && $l_cas <= $l_interval[ 'to' ];
	} );

	return floatval ( count ( $l_platne ) > 0 ? $a_radiator[ 'comfort' ] : $a_radiator[ 'night' ] );
}

/**
 * Nejvyssi pripustna pozadovana teplota - denni, behem dovolene pripadne vyssi teplota dovolene
 *
 * @param array $a_radiator
 * @param integer|null $a_time
 * @return float
 */
function radiator_required_max ( $a_radiator, $a_time = null ) {
	$l_max = floatval ( $a_radiator[ 'comfort' ] );
	if ( radiator_dovolena_active ( $a_radiator, $a_time ) ) {
		$l_max = max ( $l_max, floatval ( $a_radiator[ 'dovolena' ][ 'temp' ] ) );
	}
	return $l_max;
}


/**
 * Zaokrouhli cas programu na nejblizsich 10 minut - hlavice Comet Blue umi jen desetiminutove kroky.
 * Prijme "H:MM", "HH:MM" i "HH.MM"; 24:00 je povoleny konec dne.
 *
 * @param string $a_time
 * @return string|false "HH:MM", nebo false pri neplatnem casu
 */
function radiator_time_round ( $a_time ) {
	if ( !preg_match ( '/^\s*([0-9]{1,2})[:.]([0-9]{2})\s*$/', ( string ) $a_time, $l_m ) ) {
		return false;
	}
	$l_hod = intval ( $l_m[ 1 ] );
	$l_min = intval ( $l_m[ 2 ] );
	if ( $l_min > 59 || $l_hod > 24 || ($l_hod == 24 && $l_min > 0) ) {
		return false;
	}
	$l_celkem = min ( 24 * 60, intval ( round ( ($l_hod * 60 + $l_min) / 10 ) ) * 10 );
	return sprintf ( "%02d:%02d", intdiv ( $l_celkem, 60 ), $l_celkem % 60 );
}

/**
 * Zaokrouhli interval programu; vrati false, pokud je neplatny nebo po zaokrouhleni prazdny (od >= do)
 *
 * @param string $a_from
 * @param string $a_to
 * @return array|false ['from' => "HH:MM", 'to' => "HH:MM"]
 */
function radiator_interval_round ( $a_from, $a_to ) {
	$l_from = radiator_time_round ( $a_from );
	$l_to = radiator_time_round ( $a_to );
	// Hlavice Comet Blue bere zacatek 0 jako nevyuzity interval - nejdrivejsi mozny zacatek je 00:10
	if ( $l_from === '00:00' ) {
		$l_from = '00:10';
	}
	if ( $l_from === false || $l_to === false || $l_from >= $l_to ) {
		return false;
	}
	return array('from' => $l_from, 'to' => $l_to);
}
