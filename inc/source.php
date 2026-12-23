<?php

/*
 * Zdroje tepla (kotle) spinaji rele s ESPEasy, ktera odebiraji z MQTT tema
 * source_set/<jmeno kotle> s payloadem 1/0 - posila ho master.
 * Skutecny stav rele posila ESPEasy zpet na source_actual/<jmeno kotle>.
 * Primo (HTTP) se s ESPEasy nekomunikuje.
 */

/**
 * Tema MQTT, pres ktere se kotel zapina/vypina
 *
 * @param array $a_source
 * @return string
 */
function source_topic ( $a_source ) {
	return 'source_set/' . $a_source ['name'];
}

/**
 * Hodnota pozadavku pro source_set: 1 = zapnout, 0 = vypnout (bridge_publish ji posle jako JSON cislo)
 *
 * @param boolean $a_state
 * @return integer
 */
function source_payload ( $a_state ) {
	return $a_state ? 1 : 0;
}

/**
 * Jednorazove posle pozadavek na zapnuti/vypnuti kotlu pres MQTT a odpoji se.
 * Pouziva broker z konfigurace bridge ($GLOBALS['bridge'], viz bridge_load), ale vlastni
 * ID klienta, aby broker neodpojil bezici daemon se stejnym ID.
 *
 * @param array $a_sources kotle (prvky $GLOBALS['heating']['sources'])
 * @param boolean $a_state true = zapnout, false = vypnout
 * @param integer $a_timeout max. doba cekani na potvrzeni brokerem [s]
 * @return boolean true, pokud broker potvrdil vsechny zpravy
 */
function source_publish_state ( $a_sources, $a_state, $a_timeout = 10 ) {
	$l_client = new Mosquitto\Client ( $GLOBALS ['bridge'] ['id'] . '-heatsource-' . getmypid () );

	$l_pending = array ();
	$l_client->onPublish ( function ( $a_mid ) use ( &$l_pending ) {
		unset ( $l_pending [$a_mid] );
	} );

	$l_client->connect ( $GLOBALS ['bridge'] ['host'], $GLOBALS ['bridge'] ['port'] );

	foreach ( $a_sources as $l_source ) {
		$l_mid = $l_client->publish ( source_topic ( $l_source ), json_encode ( source_payload ( $a_state ) ), 1 );
		$l_pending [$l_mid] = $l_source ['name'];
	}

	// Cekani na potvrzeni (QoS 1)
	$l_end = time () + $a_timeout;
	while ( $l_pending && time () < $l_end ) {
		$l_client->loop ( 100 );
	}

	foreach ( $l_pending as $l_name ) {
		fprintf ( STDERR, "Broker nepotvrdil pozadavek pro kotel [%s]" . PHP_EOL, $l_name );
	}

	$l_client->disconnect ();
	$l_client->loop ( 100 );

	return empty ( $l_pending );
}

/**
 * Prevede payload source_actual/<kotel> od ESPEasy na stav rele.
 * Prijme 1/0, 1.00/0.00, true/false, on/off (velikost pismen nehraje roli), pripadne v JSON uvozovkach.
 *
 * @param string $a_payload
 * @return boolean
 */
function source_parse_state ( $a_payload ) {
	$l_value = strtolower ( trim ( ( string ) $a_payload, " \t\n\r\0\x0B\"" ) );
	if ( is_numeric ( $l_value ) ) {
		return floatval ( $l_value ) != 0;
	}
	return in_array ( $l_value, array ('true', 'on' ), true );
}

/**
 * Nastavi skutecny stav kotle (hlasi ESPEasy pres source_actual) a pri zmene upravi statistiku behu
 *
 * @param array $a_source
 * @param boolean $a_state
 * @param integer|null $a_time
 */
function source_set_actual ( &$a_source, $a_state, $a_time = null ) {
	$a_time = $a_time ?? time ();
	$a_state = ( bool ) $a_state;

	if ( $a_state != ( bool ) ($a_source ['state'] ?? false) ) {
		if ( $a_state ) {
			$a_source ['runningfrom'] = date ( FORMAT_DATETIME, $a_time );
		}
		elseif ( ! empty ( $a_source ['runningfrom'] ) ) {
			$l_day = mktime ( 0, 0, 0, date ( 'n', $a_time ), date ( 'j', $a_time ), date ( 'Y', $a_time ) );
			$l_cas = ($a_time - strtotime ( $a_source ['runningfrom'] )) / 60;
			$a_source ['statistic'] ['day'] [$l_day] = ($a_source ['statistic'] ['day'] [$l_day] ?? 0) + $l_cas;
			$a_source ['statistic'] ['summary'] = ($a_source ['statistic'] ['summary'] ?? 0) + $l_cas;
			$a_source ['runningfrom'] = null;
		}
	}

	$a_source ['state'] = $a_state;
}

/**
 * @param string $a_name
 * @return unknown|boolean
 */
function & source_getbyname ( $a_name ) {
	foreach ( array_keys ( $GLOBALS ['heating'] ['sources'] ) as $l_idx ) {
		if ( $GLOBALS ['heating'] ['sources'] [$l_idx] ['name'] == $a_name ) {
			return $GLOBALS ['heating'] ['sources'] [$l_idx];
		}
	}
	$l_false = false;
	return $l_false;
}
