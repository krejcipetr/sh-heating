<?php

/*
 * Zdroje tepla (kotle) spinaji rele s ESPEasy, ktera odebiraji z MQTT tema
 * source_set/<jmeno kotle> s payloadem true/false (JSON) - posila ho master.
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
		$l_mid = $l_client->publish ( source_topic ( $l_source ), json_encode ( ( bool ) $a_state ), 1 );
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
