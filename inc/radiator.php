<?php
require_once 'sem.php';

/**
 * Informace o radiatoru behem rizeni
 *
 * @param array $a_radiator
 * @return string
 */
/**
 * Nastavi pozadovanou teplotu radiatoru a s ni i smer vytapeni (nahoru = zvyseni, dolu = snizeni).
 * Vsechna mista, ktera meni 'required' mimo regulacni cyklus masteru, musi jit pres tuto funkci.
 *
 * @param array $a_radiator
 * @param float $a_required
 * @return boolean true, pokud se teplota zmenila
 */
function radiator_required_set ( &$a_radiator, $a_required ) {
	$l_nova = floatval ( $a_required );
	$l_stara = floatval ( $a_radiator[ 'required' ] ?? $l_nova );
	$a_radiator[ 'required' ] = $l_nova;
	if ( $l_nova == $l_stara ) {
		return false;
	}
	// Smer vytapeni sleduje zmenu pozadovane teploty - jinak by zustal napr. nahoru pri snizeni na nocni
	$a_radiator[ 'control' ][ 'direction' ] = ($l_nova > $l_stara) ? 1 : 0;
	return true;
}

/**
 * Pozadovana teplota, ktera ma v hlavici platit: cekajici zmena z GUI, jinak aktualni.
 *
 * @param array $a_radiator
 * @return float
 */
function radiator_required_target ( $a_radiator ) {
	return floatval ( $a_radiator[ 'required_new' ] ?? $a_radiator[ 'required' ] ?? 0 );
}

/**
 * Posledni pozadovana teplota odeslana do hlavice (required_sended), kdyz neni znama, tak potvrzena hlavici.
 *
 * @param array $a_radiator
 * @return float
 */
function radiator_required_sended ( $a_radiator ) {
	return floatval ( $a_radiator[ 'required_sended' ] ?? $a_radiator[ 'required' ] ?? 0 );
}

/**
 * Pozadavek na zmenu pozadovane teploty (GUI, nocni rezim). Ulozi se do 'required_new' a radiator
 * se oznaci k nahrani do hlavice. Regulator dal pracuje s 'required' potvrzenym hlavici; do nej (vcetne smeru
 * vytapeni) se hodnota dostane az ze cteni hlavice (radiator_actual).
 * Zda se ma posilat, rozhoduje posledni odeslana teplota (required_sended), ne potvrzena - hlavice muze mit
 * odeslanou zmenu, kterou jeste nepotvrdila (nebo master cekajici zmenu uz zahodil).
 *
 * @param array $a_radiator
 * @param float $a_required
 * @return boolean true, pokud jde o novou hodnotu
 */
function radiator_required_request ( &$a_radiator, $a_required ) {
	$l_nova = floatval ( $a_required );
	if ( $l_nova == radiator_required_target ( $a_radiator ) && $l_nova == radiator_required_sended ( $a_radiator ) ) {
		return false;
	}
	// Navrat na hodnotu, kterou hlavice uz ma = zadna cekajici zmena
	$a_radiator[ 'required_new' ] = ($l_nova == floatval ( $a_radiator[ 'required' ] ?? 0 )) ? null : $l_nova;
	// Odesle se znovu - na potvrzeni se ceka az od dalsiho odeslani
	$a_radiator[ 'required_sent' ] = null;
	$a_radiator[ 'conf' ] = 'modified';
	return true;
}

/**
 * Ma hlavice slabou baterii? Priznak z hlavice nebo procenta pod BATTERY_LIMIT.
 *
 * @param array $a_radiator
 * @return boolean
 */
function radiator_lowbattery ( $a_radiator ) {
	// Priznak primo z hlavice
	if ( ! empty ( $a_radiator [ 'lowbattery' ] ) ) {
		return true;
	}
	// Procenta 0-100; 255 = hlavice stav nezna
	$l_battery = $a_radiator [ 'battery' ] ?? null;
	return is_numeric ( $l_battery ) && $l_battery <= 100 && $l_battery < BATTERY_LIMIT;
}

/**
 *
 * @param array $a_radiator
 * @return string
 */
function control_info_radiator ( $a_radiator ) {
	$l_day = mktime ( 0, 0, 0 );
	$l_cas = ($a_radiator [ 'control' ] [ 'runningfrom' ]) ? ((time () - strtotime ( $a_radiator [ 'control' ] [ 'runningfrom' ] )) / 60) : 0;
	$l_profil = radiator_profil_active ( $a_radiator );
	return sprintf ( "Name: %s" . PHP_EOL, $a_radiator [ 'name' ] ) . (($l_profil !== null) ? sprintf ( "Profile: %s%s" . PHP_EOL, $l_profil, (($a_radiator [ 'profil' ] [ 'to' ] ?? '') !== '') ? ' (do ' . $a_radiator [ 'profil' ] [ 'to' ] . ')' : '' ) : '') . (($a_radiator [ 'current' ] != $a_radiator [ 'previous' ]) ? sprintf ( "Current temp: %.1f=>%.1f" . PHP_EOL, $a_radiator [ 'previous' ], $a_radiator [ 'current' ] ) : sprintf (
			"Current temp: %.1f" . PHP_EOL, $a_radiator [ 'current' ] )) . sprintf ( "Required temp: %.1f" . PHP_EOL, $a_radiator [ 'required' ] ) . sprintf ( "Direction: %d" . PHP_EOL, $a_radiator [ 'control' ] [ 'direction' ] ) . sprintf (
			"Heating: %d" . PHP_EOL, $a_radiator [ 'control' ] [ 'heating' ] ) . sprintf ( "State: %s" . PHP_EOL, $a_radiator [ 'control' ] [ 'state' ] ) . sprintf ( "Today: %.1f hours" . PHP_EOL,
			floatval ( ($a_radiator [ 'statistic' ] [ 'day' ] [ $l_day ] + $l_cas) / 60 ) ) . sprintf ( "Summary: %.1f hours" . PHP_EOL, floatval ( ($a_radiator [ 'statistic' ] [ 'summary' ] + $l_cas) / 60 ) ) . sprintf ( "Running from: %s" . PHP_EOL,
			$a_radiator [ 'control' ] [ 'runningfrom' ] ) . sprintf ( "Time: %.1f min" . PHP_EOL, floatval ( $l_cas ) ) .
			sprintf ( "Battery: %s %%%s" . PHP_EOL, $a_radiator [ 'battery' ] ?? '?', radiator_lowbattery ( $a_radiator ) ? ' LOW' : '' );
}

/**
 * Vynuluje statistiku doby topeni, prave bezici topeni se zacne pocitat od $a_ted
 *
 * @param array $a_polozka radiator nebo kotel
 * @param array $a_beh pole, ve kterem je 'runningfrom' (u radiatoru 'control', u kotle samotny kotel)
 * @param string $a_ted
 * @return string popis pro vypis
 */
function stats_reset ( &$a_polozka, &$a_beh, $a_ted ) {
	$l_puvodne = floatval ( $a_polozka [ 'statistic' ] [ 'summary' ] ?? 0 );
	$a_polozka [ 'statistic' ] = array ( 'day' => array (), 'summary' => 0 );
	if ( ! empty ( $a_beh [ 'runningfrom' ] ) ) {
		$a_beh [ 'runningfrom' ] = $a_ted;
		return sprintf ( "%.1f hod -> 0 (topi, pocita se od %s)", $l_puvodne / 60, $a_ted );
	}
	return sprintf ( "%.1f hod -> 0", $l_puvodne / 60 );
}

/**
 * Vynuluje statistiku vybranych radiatoru a kotlu v $GLOBALS['heating'] (ulozeni je na volajicim).
 *
 * @param array|null $a_jmena nazvy radiatoru/kotlu, null = vsechny
 * @return array nazev => popis vynulovani
 */
function stats_reset_names ( $a_jmena = null ) {
	$l_ted = date ( FORMAT_DATETIME );
	$l_vysledek = array ();
	foreach ( array_keys ( $GLOBALS [ 'heating' ] [ 'radiators' ] ) as $l_idx ) {
		$l_radiator = & $GLOBALS [ 'heating' ] [ 'radiators' ] [ $l_idx ];
		if ( $a_jmena === null || in_array ( $l_radiator [ 'name' ], $a_jmena, true ) ) {
			// 'control' nezakladat - podle jeho existence heating_control.php inicializuje novy radiator
			$l_beh = $l_radiator [ 'control' ] ?? array ();
			$l_vysledek [ 'Radiator ' . $l_radiator [ 'name' ] ] = stats_reset ( $l_radiator, $l_beh, $l_ted );
			if ( isset ( $l_radiator [ 'control' ] ) ) {
				$l_radiator [ 'control' ] = $l_beh;
			}
		}
		unset ( $l_radiator );
	}
	foreach ( array_keys ( $GLOBALS [ 'heating' ] [ 'sources' ] ) as $l_idx ) {
		$l_source = & $GLOBALS [ 'heating' ] [ 'sources' ] [ $l_idx ];
		if ( $a_jmena === null || in_array ( $l_source [ 'name' ], $a_jmena, true ) ) {
			$l_vysledek [ 'Kotel ' . $l_source [ 'name' ] ] = stats_reset ( $l_source, $l_source, $l_ted );
		}
		unset ( $l_source );
	}
	return $l_vysledek;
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
	radiators_clean_all ();

	file_put_contents ( $GLOBALS [ 'logs' ] . 'radiators_logs.json', file_get_contents ( $GLOBALS [ 'logs' ] . 'radiators.json' ), FILE_APPEND );
	file_put_contents ( $GLOBALS [ 'logs' ] . 'radiators.json', json_encode ( $GLOBALS [ 'heating' ] ) );

	semup ();
}

function radiators_load () {
	semdown ();
	$GLOBALS [ 'heating' ] = json_decode ( file_get_contents ( $GLOBALS [ 'logs' ] . 'radiators.json' ), true );

	radiators_clean_all ();
}

/**
 * Vycisti radiatory i sdilene profily (maji stejny program)
 */
function radiators_clean_all () {
	// Chybejici nebo poskozeny radiators.json nesmi shodit stranku ani daemon
	if ( !is_array ( $GLOBALS [ 'heating' ] ?? null ) ) {
		$GLOBALS [ 'heating' ] = array();
	}
	foreach ( ['radiators', 'sources'] as $l_klic ) {
		if ( !is_array ( $GLOBALS [ 'heating' ][ $l_klic ] ?? null ) ) {
			$GLOBALS [ 'heating' ][ $l_klic ] = array();
		}
	}
	array_walk ( $GLOBALS [ 'heating' ][ 'radiators' ], 'radiator_clean' );
	if ( is_array ( $GLOBALS [ 'heating' ][ 'profily' ] ?? null ) ) {
		foreach ( array_keys ( $GLOBALS [ 'heating' ][ 'profily' ] ) as $l_name ) {
			// V profilu jen tydenni program - starsi profily mohly obsahovat i teploty
			$GLOBALS [ 'heating' ][ 'profily' ][ $l_name ] = array_intersect_key ( ( array ) $GLOBALS [ 'heating' ][ 'profily' ][ $l_name ], array_flip ( PROFIL_POLE ) );
			radiator_clean ( $GLOBALS [ 'heating' ][ 'profily' ][ $l_name ] );
		}
	}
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


/*
 * PROFILY
 * Sdilena knihovna pojmenovanych sad nastaveni: $GLOBALS['heating']['profily'] => [nazev => [...]].
 * Kazdy radiator muze mit jeden profil docasne pouzity ('profil' => ['name', 'from', 'to'], format FORMAT_DOVOLENA),
 * stejny profil muze pouzivat vic radiatoru najednou.
 * Zakladni nastaveni radiatoru se nemeni - profil se jen prekryje pri odesilani konfigurace do hlavice
 * (radiator_effective), po skonceni se tak vzdy vrati puvodni rezim.
 */

/**
 * Polozky nastaveni, ktere profil obsahuje - jen tydenni program.
 * Teploty (nocni, denni, korekce) ma kazdy radiator vlastni, profil je nemeni.
 */
const PROFIL_POLE = ['pondeli', 'utery', 'streda', 'ctvrtek', 'patek', 'sobota', 'nedele'];

/**
 * Sdilene profily
 *
 * @return array [nazev => profil]
 */
function profily () {
	return is_array ( $GLOBALS[ 'heating' ][ 'profily' ] ?? null ) ? $GLOBALS[ 'heating' ][ 'profily' ] : array();
}

/**
 * Vytvori profil z (zakladniho) nastaveni radiatoru
 *
 * @param array $a_radiator
 * @return array
 */
function radiator_profil_from ( $a_radiator ) {
	$l_profil = array();
	foreach ( PROFIL_POLE as $l_pole ) {
		$l_profil[ $l_pole ] = $a_radiator[ $l_pole ] ?? null;
	}
	return $l_profil;
}

/**
 * Nazev profilu, ktery je u radiatoru v danem okamziku pouzity, jinak null
 *
 * @param array $a_radiator
 * @param integer|null $a_time
 * @return string|null
 */
function radiator_profil_active ( $a_radiator, $a_time = null ) {
	$a_time = $a_time ?? time ();
	$l_aktivace = $a_radiator[ 'profil' ] ?? null;
	if ( !is_array ( $l_aktivace ) || !isset ( profily ()[ $l_aktivace[ 'name' ] ?? '' ] ) ) {
		return null;
	}
	// Prazdne od/do = bez omezeni, tj. profil plati trvale
	if ( ($l_aktivace[ 'from' ] ?? '') !== '' ) {
		$l_from = dovolena_time ( $l_aktivace[ 'from' ] );
		if ( $l_from === false || $a_time < $l_from ) {
			return null;
		}
	}
	if ( ($l_aktivace[ 'to' ] ?? '') !== '' ) {
		$l_to = dovolena_time ( $l_aktivace[ 'to' ] );
		if ( $l_to === false || $a_time >= $l_to ) {
			return null;
		}
	}
	return ( string ) $l_aktivace[ 'name' ];
}

/**
 * Nastaveni, ktere ma byt v hlavici: zakladni, behem pouziteho profilu prekryte profilem
 *
 * @param array $a_radiator
 * @param integer|null $a_time
 * @return array
 */
function radiator_effective ( $a_radiator, $a_time = null ) {
	$l_name = radiator_profil_active ( $a_radiator, $a_time );
	if ( $l_name !== null ) {
		$l_profil = profily ()[ $l_name ];
		foreach ( PROFIL_POLE as $l_pole ) {
			if ( isset ( $l_profil[ $l_pole ] ) ) {
				$a_radiator[ $l_pole ] = $l_profil[ $l_pole ];
			}
		}
	}
	// Rezim hlavice: MANUAL pri centralnim nocnim rezimu (nocni teplota) nebo zapnutem plameni (drzi 'required'), jinak AUTO
	if ( nocni_rezim () ) {
		$a_radiator[ 'manual' ] = true;
		return radiator_nocni ( $a_radiator, $a_time );
	}
	$a_radiator[ 'manual' ] = radiator_flame_active ( $a_radiator, $a_time );
	return $a_radiator;
}

/**
 * Plati rucni teplota z plamene (hlavice v MANUAL)?
 *
 * @param array $a_radiator
 * @param integer|null $a_time
 * @return boolean
 */
function radiator_flame_active ( $a_radiator, $a_time = null ) {
	if ( empty ( $a_radiator[ 'flame_until' ] ) ) {
		return false;
	}
	$l_do = strtotime ( $a_radiator[ 'flame_until' ] );
	return $l_do !== false && $l_do > ($a_time ?? time ());
}

/**
 * Do kdy ma platit plamen zapnuty v $a_time:
 *  - zapnuto po FLAME_LIMIT => FLAME_LATE,
 *  - jinak do nejblizsiho vypnuti podle programu ten den (konec intervalu, pokles teploty vcetne dovolene),
 *  - kdyz uz ten den zadne vypnuti neni (den bez programu nebo intervaly skoncily) => do FLAME_LIMIT.
 *
 * @param array $a_radiator
 * @param integer|null $a_time
 * @return integer timestamp
 */
function radiator_flame_end ( $a_radiator, $a_time = null ) {
	$a_time = $a_time ?? time ();
	$l_limit = strtotime ( date ( 'Y-m-d', $a_time ) . ' ' . FLAME_LIMIT );
	if ( $a_time >= $l_limit ) {
		return $a_time + FLAME_LATE;
	}
	// Program vcetne pripadneho profilu, bez vlivu plamene
	unset ( $a_radiator[ 'flame_until' ] );
	$l_program = radiator_effective ( $a_radiator, $a_time );
	$l_predchozi = radiator_required_by_schedule ( $l_program, $a_time );
	$l_pulnoc = strtotime ( date ( 'Y-m-d', $a_time ) . ' +1 day' );
	// Hlavice pracuje v desetiminutovych krocich; stav useku se bere uvnitr nej (konec intervalu 08:00 = od 08:00 nocni)
	for ( $l_cas = (intdiv ( $a_time, 600 ) + 1) * 600; $l_cas < $l_pulnoc; $l_cas += 600 ) {
		$l_teplota = radiator_required_by_schedule ( $l_program, $l_cas + 300 );
		if ( $l_teplota < $l_predchozi ) {
			return $l_cas;
		}
		$l_predchozi = $l_teplota;
	}
	return $l_limit;
}

/**
 * Konec plamene: vrati hlavici do AUTO s teplotou podle programu (vola master).
 *
 * @param array $a_radiator
 * @param integer|null $a_time
 * @return boolean true, pokud plamen prave skoncil
 */
function radiator_flame_update ( &$a_radiator, $a_time = null ) {
	if ( empty ( $a_radiator[ 'flame_until' ] ) || radiator_flame_active ( $a_radiator, $a_time ) ) {
		return false;
	}
	$a_radiator[ 'flame_until' ] = null;
	radiator_required_request ( $a_radiator, radiator_required_by_schedule ( radiator_effective ( $a_radiator, $a_time ), $a_time ) );
	// I beze zmeny teploty se musi hlavice prepnout zpet do AUTO
	$a_radiator[ 'conf' ] = 'modified';
	return true;
}

/*
 * CENTRALNI NOCNI REZIM
 * Spolecny prepinac $GLOBALS['heating']['nocni'] - vsechny radiatory topi nejvyse na svou nocni teplotu, dokud se nevypne.
 * Ulozene nastaveni radiatoru se nemeni, rezim se jen prekryje pri odesilani do hlavice (radiator_effective).
 */

/**
 * Je zapnuty centralni nocni rezim?
 *
 * @return boolean
 */
function nocni_rezim () {
	return ! empty ( $GLOBALS[ 'heating' ][ 'nocni' ] );
}

/**
 * Prekryje nastaveni nocnim rezimem. Hlavice je v MANUAL a drzi 'required'; denni teplota = nocni je pojistka,
 * kdyby ji nekdo prepnul zpet na AUTO, a zaroven se podle ni pozna neprovedeny navrat do bezneho rezimu.
 * Dovolena s nizsi teplotou plati dal, vyssi se snizi na nocni.
 *
 * @param array $a_radiator
 * @param integer|null $a_time
 * @return array
 */
function radiator_nocni ( $a_radiator, $a_time = null ) {
	$a_radiator[ 'comfort' ] = $a_radiator[ 'night' ];
	if ( is_array ( $a_radiator[ 'dovolena' ] ?? null ) ) {
		$a_radiator[ 'dovolena' ][ 'temp' ] = min ( floatval ( $a_radiator[ 'dovolena' ][ 'temp' ] ), floatval ( $a_radiator[ 'night' ] ) );
	}
	$a_radiator[ 'required' ] = radiator_required_by_schedule ( $a_radiator, $a_time );
	return $a_radiator;
}

/**
 * Zapne/vypne centralni nocni rezim a oznaci vsechny radiatory k nahrani do hlavic.
 * Po vypnuti se pozadovana teplota vrati podle dovolene nebo tydenniho programu.
 *
 * @param boolean $a_zapnout
 * @return boolean true, pokud se rezim zmenil
 */
function nocni_rezim_set ( $a_zapnout ) {
	if ( nocni_rezim () === $a_zapnout ) {
		return false;
	}
	$GLOBALS[ 'heating' ][ 'nocni' ] = $a_zapnout;
	foreach ( array_keys ( $GLOBALS[ 'heating' ][ 'radiators' ] ) as $l_idx ) {
		// Nocni rezim rusi rucni teplotu z plamene
		$GLOBALS[ 'heating' ][ 'radiators' ][ $l_idx ][ 'flame_until' ] = null;
		$l_radiator = $GLOBALS[ 'heating' ][ 'radiators' ][ $l_idx ];
		radiator_required_request ( $GLOBALS[ 'heating' ][ 'radiators' ][ $l_idx ], radiator_required_by_schedule ( radiator_effective ( $l_radiator ) ) );
		$GLOBALS[ 'heating' ][ 'radiators' ][ $l_idx ][ 'conf' ] = 'modified';
	}
	return true;
}

/**
 * Hlida zmenu aktivniho profilu vcetne nepovinneho od/do (vola master i GUI). Skoncene nebo smazane pouziti odebere
 * a pri zmene pouziteho profilu oznaci radiator k nahrani do hlavice.
 *
 * @param array $a_radiator
 * @param integer|null $a_time
 * @return boolean true, pokud se pouzity profil zmenil
 */
function radiator_profil_update ( &$a_radiator, $a_time = null ) {
	$a_time = $a_time ?? time ();

	$l_aktivace = $a_radiator[ 'profil' ] ?? null;
	if ( is_array ( $l_aktivace ) ) {
		$l_trvale = ($l_aktivace[ 'to' ] ?? '') === '';
		$l_to = $l_trvale ? false : dovolena_time ( $l_aktivace[ 'to' ] );
		if ( (!$l_trvale && ($l_to === false || $a_time >= $l_to)) || !isset ( profily ()[ $l_aktivace[ 'name' ] ?? '' ] ) ) {
			$a_radiator[ 'profil' ] = null;
		}
	}

	$l_name = radiator_profil_active ( $a_radiator, $a_time ) ?? '';
	if ( ($a_radiator[ 'profil_applied' ] ?? '') === $l_name ) {
		return false;
	}
	$a_radiator[ 'profil_applied' ] = $l_name;
	$a_radiator[ 'conf' ] = 'modified';
	return true;
}

/**
 * Radiatory, ktere maji profil pouzity nebo naplanovany
 *
 * @param string $a_name
 * @return array [index => nazev radiatoru]
 */
function profil_radiators ( $a_name ) {
	$l_out = array();
	foreach ( $GLOBALS[ 'heating' ][ 'radiators' ] as $l_idx => $l_radiator ) {
		if ( ( string ) ($l_radiator[ 'profil' ][ 'name' ] ?? "\0") === ( string ) $a_name ) {
			$l_out[ $l_idx ] = $l_radiator[ 'name' ];
		}
	}
	return $l_out;
}

/**
 * Po zmene sdileneho profilu oznaci k nahrani radiatory, ktere ho prave pouzivaji
 *
 * @param string $a_name
 */
function profil_modified ( $a_name ) {
	foreach ( array_keys ( $GLOBALS[ 'heating' ][ 'radiators' ] ) as $l_idx ) {
		if ( radiator_profil_active ( $GLOBALS[ 'heating' ][ 'radiators' ][ $l_idx ] ) === ( string ) $a_name ) {
			$GLOBALS[ 'heating' ][ 'radiators' ][ $l_idx ][ 'conf' ] = 'modified';
		}
	}
}
