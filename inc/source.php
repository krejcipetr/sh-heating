<?php

/*
 * Zdroje tepla (kotle) se spinaji pouze pres rele na ESP8266 s firmwarem ESPEasy.
 * type_params: "<ip/host>,<cislo GPIO rele>", napr. "192.168.1.50,12"
 */

require_once 'inc/easyesp8266.php';

define ( 'SOURCE_TYPE', 'EASYESP8266' );

/**
 * Overi, ze zdroj je typu ESPEasy, jinak zaloguje chybu
 *
 * @param array $a_source
 * @return boolean
 */
function source_supported ( $a_source ) {
	if ( ($a_source ['type'] ?? '') === SOURCE_TYPE ) {
		return true;
	}
	error_log ( sprintf ( "Zdroj [%s] ma nepodporovany typ [%s], podporovany je pouze %s", $a_source ['name'] ?? '?', $a_source ['type'] ?? '', SOURCE_TYPE ) );
	return false;
}

/**
 * Stav rele ESPEasy zatim necteme
 *
 * @param array $a_source
 * @return boolean
 */
function source_getstate ( $a_source ) {
	return false;
}

function source_on ( $a_source ) {
	if ( ! source_supported ( $a_source ) ) {
		return false;
	}
	return easyesp8266_switch_on ( $a_source ['type_params'] );
}

function source_off ( $a_source ) {
	if ( ! source_supported ( $a_source ) ) {
		return false;
	}
	return easyesp8266_switch_off ( $a_source ['type_params'] );
}

function source_init ( $a_source ) {
	return source_supported ( $a_source );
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
