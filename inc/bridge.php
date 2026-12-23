<?php
require_once 'sem.php';

function bridgemaster_connect () {
	$GLOBALS ['bridge'] ['client'] = new Mosquitto\Client ( $GLOBALS ['bridge'] ['id'] );
	$GLOBALS ['bridge'] ['client']->onMessage ( 'bridgemaster_message' );
	$GLOBALS ['bridge'] ['client']->connect ( $GLOBALS ['bridge'] ['host'], $GLOBALS ['bridge'] ['port'] );

	$GLOBALS ['bridge'] ['client']->subscribe ( 'ready/#', 1 );
	$GLOBALS ['bridge'] ['client']->subscribe ( 'radiator_actual/#', 1 );
	$GLOBALS ['bridge'] ['client']->subscribe ( 'source_actual/#', 1 );

	bridge_publish ( "masterready", "" );
}

function bridgeclient_connect () {
	$GLOBALS ['bridge'] ['client'] = new Mosquitto\Client ( $GLOBALS ['bridge'] ['id'] );
	$GLOBALS ['bridge'] ['client']->onMessage ( 'bridgeclient_message' );
	$GLOBALS ['bridge'] ['client']->connect ( $GLOBALS ['bridge'] ['host'], $GLOBALS ['bridge'] ['port'] );

	$GLOBALS ['bridge'] ['client']->subscribe ( 'config/' . $GLOBALS ['bridge'] ['id'], 1 );

	$GLOBALS ['bridge'] ['client']->subscribe ( 'stop', 1 );
	$GLOBALS ['bridge'] ['client']->subscribe ( 'synchro', 1 );
	$GLOBALS ['bridge'] ['client']->subscribe ( 'masterready', 1 );
	$GLOBALS ['bridge'] ['client']->subscribe ( 'now', 1 );

	bridge_publish ( "ready/" . $GLOBALS ['bridge'] ['id'], "" );
}

/**
 * Dummy function
 */
function bridge_save () {
}

function bridge_load ( $a_configfile ) {
	$l_dir = dirname ( $a_configfile );
	if ( empty ( $l_dir ) || $l_dir == '.' ) {
		$l_dir = $GLOBALS ['logs'];
	}

	$GLOBALS ['bridge'] = json_decode ( file_get_contents ( $l_dir . "/" . $a_configfile ), true );
}

/**
 *
 * @param stdClass $message
 */
function bridgemaster_message ( $message ) {
	$l_config = json_decode ( $message->payload, true );
	$l_casti = explode ( "/", $message->topic );
	switch ( $l_casti [0] ) {
		case 'radiator_actual' :
			fprintf ( STDOUT, "MQTT: Actual state of radiator [%s]" . PHP_EOL, $l_casti [1] );

			radiators_load ();

			$l_radiator = &radiator_getbyname ( $l_casti [1] );
			if ( $l_radiator === false ) {
				fprintf ( STDERR, "Nenasel se radiator" );
				semup ();
				return;
			}

			$l_radiator ['current'] = $l_config ['current'];
			// Baterie nezavisi na rozpracovane konfiguraci
			if ( isset ( $l_config ['battery'] ) ) {
				$l_radiator ['battery'] = $l_config ['battery'];
			}
			$l_radiator ['lowbattery'] = ! empty ( $l_config ['lowbattery'] );

			// Bridge hlavici prave opravuje na teplotu od mastera (required_req) - hlavice zatim hlasi jinou.
			// Pozadovana teplota na masteru (required i cekajici required_new) se tim neprepise.
			$l_oprava = isset ( $l_config ['required_req'] ) && floatval ( $l_config ['required_req'] ) != floatval ( $l_config ['required'] );
			if ( $l_oprava ) {
				fprintf ( STDOUT, "MQTT: Radiator [%s] has required %s, bridge repairs it to %s - required kept" . PHP_EOL, $l_casti [1], $l_config ['required'], $l_config ['required_req'] );
			}
			else {
				// Pozadovana teplota pro regulator = potvrzena hlavici (vcetne rucni zmeny na hlavici), meni i smer
				$l_required = $l_config ['required'];
				// Hlavice prectena jeste pred prepnutim do nocniho rezimu nesmi spustit topeni
				if ( nocni_rezim () ) {
					$l_required = min ( $l_required, radiator_effective ( $l_radiator ) ['required'] );
				}
				radiator_required_set ( $l_radiator, $l_required );
			}

			// Posledni odeslana teplota uz neplati, kdyz hlavice bez cekajici zmeny a bez opravy hlasi jinou
			// (v AUTO prepnul program, rucni zmena na hlavici) - dal se porovnava s potvrzenou.
			if ( ! $l_oprava && ! isset ( $l_radiator ['required_new'] ) && isset ( $l_radiator ['required_sended'] )
					&& floatval ( $l_config ['required'] ) != floatval ( $l_radiator ['required_sended'] ) ) {
				fprintf ( STDOUT, "MQTT: Radiator [%s] has required %s, last sent %s no longer valid" . PHP_EOL, $l_casti [1], $l_config ['required'], $l_radiator ['required_sended'] );
				$l_radiator ['required_sended'] = null;
			}

			// Cekajici zmena z GUI: hlavice ji potvrdila, nebo ji ani minutu po odeslani nema (program mezitim prepnul).
			// Behem opravy bridgem se nezahazuje.
			if ( isset ( $l_radiator ['required_new'] ) && ! $l_oprava ) {
				if ( floatval ( $l_config ['required'] ) == floatval ( $l_radiator ['required_new'] ) ) {
					fprintf ( STDOUT, "MQTT: Radiator [%s] confirmed required %s" . PHP_EOL, $l_casti [1], $l_radiator ['required_new'] );
					$l_radiator ['required_new'] = null;
					$l_radiator ['required_sent'] = null;
				}
				elseif ( ! empty ( $l_radiator ['required_sent'] ) && time () - $l_radiator ['required_sent'] > 60 ) {
					fprintf ( STDOUT, "MQTT: Radiator [%s] did not confirm required %s (has %s), dropped" . PHP_EOL, $l_casti [1], $l_radiator ['required_new'], $l_config ['required'] );
					$l_radiator ['required_new'] = null;
					$l_radiator ['required_sent'] = null;
				}
			}

			if ( $l_radiator ['conf'] != 'modified' ) {
				$l_radiator ['lastdata'] = $l_config ['lastdata'];
				$l_radiator ['conf'] = $l_config ['conf'];
			}

			radiators_save ();

			break;

		case 'source_actual' :
			if ( empty ( $l_casti [1] ) )
				break;

			fprintf ( STDOUT, "MQTT: Actual state of source [%s] = %s" . PHP_EOL, $l_casti [1], $message->payload );

			radiators_load ();

			$l_source = &source_getbyname ( $l_casti [1] );
			if ( $l_source === false ) {
				fprintf ( STDERR, "Nenasel se source" . PHP_EOL );
				semup ();
				return;
			}

			// Skutecny stav rele hlasi primo ESPEasy
			source_set_actual ( $l_source, source_parse_state ( $message->payload ) );

			radiators_save ();

			break;

		case 'ready' :
			fprintf ( STDOUT, "MQTT: Welcome [%s]" . PHP_EOL, $l_casti [1] );

			radiators_load ();
			bridge_sendconfiguration ( $l_casti [1] );
			radiators_save ();

			bridge_publish ( 'synchro', $GLOBALS ['heating'] ['next'] );

			break;

		case 'up' :
			fprintf ( STDOUT, "MQTT: Request for heating radiator [%s]" . PHP_EOL, $l_casti [1] );

			radiators_load ();

			$l_radiator = &radiator_getbyname ( $l_casti [1] );
			if ( $l_radiator === false ) {
				fprintf ( STDERR, "Nenasel se radiator" );
				semup ();
				return;
			}

			$l_radiator ['current'] = $l_radiator ['comfort'];
			$l_radiator ['conf'] = 'modified';

			radiators_save ();

			break;

		case 'down' :
			fprintf ( STDOUT, "MQTT: Request for heating radiator [%s]" . PHP_EOL, $l_casti [1] );

			radiators_load ();

			$l_radiator = &radiator_getbyname ( $l_casti [1] );
			if ( $l_radiator === false ) {
				fprintf ( STDERR, "Nenasel se radiator" );
				semup ();
				return;
			}

			$l_radiator ['current'] = $l_radiator ['night'];
			$l_radiator ['conf'] = 'modified';

			radiators_save ();

			break;
	}
}

/**
 *
 * @param stdClass $message
 */
function bridgeclient_message ( $message ) {
	try {
		$l_config = json_decode ( $message->payload, true );
		$l_casti = explode ( "/", $message->topic );
		switch ( $l_casti [0] ) {
			case 'masterready' :
				fprintf ( STDOUT, "MQTT: New master ready" . PHP_EOL );
				bridge_publish ( "ready/" . $GLOBALS ['bridge'] ['id'], "" );
				break;

			case 'config' :
				fprintf ( STDOUT, "MQTT: Got configuration ... " );

				if ( ! is_array ( $l_config ['radiators'] ?? null ) ) {
					fprintf ( STDOUT, "bez radiatoru" . PHP_EOL );
					break;
				}
				array_walk ( $l_config ['radiators'], 'radiator_clean' );

				$GLOBALS ['heating'] ['radiators'] =  $l_config ['radiators'];
				foreach ( array_keys ( $GLOBALS ['heating'] ['radiators'] ) as $l_idx ) {
					unset ( $l_radiator );
					$l_radiator = &$GLOBALS ['heating'] ['radiators'] [$l_idx];

					$GLOBALS ['bridge'] ['client']->subscribe ( 'radiator_reconfigure/' . $l_radiator ['name'], 1 );
				}

				fprintf ( STDOUT, "Done" . PHP_EOL );
				break;

			case 'radiator_reconfigure' :
				fprintf ( STDOUT, "MQTT: Reconfiguration of radiator [%s] ...", $l_casti [1] );
				echo PHP_EOL;

				radiator_clean ($l_config);

				$l_radiator = &radiator_getbyname ( $l_casti [1] );
				if ( $l_radiator === false ) {
					fprintf ( STDERR, "Nenasel se radiator" . PHP_EOL );
					return;
				}
				else {
					$l_radiator = $l_config;
					// Pozadovana teplota od mastera (GUI, profil) - pri cteni ji hlavice musi vratit, jinak ji bridge hned opravi.
					// Plati do potvrzeni hlavici nebo do prepnuti tydenniho programu (pak vyhrava program hlavice).
					$l_radiator ['required_req'] = floatval ( $l_config ['required'] );
					$l_radiator ['required_req_program'] = radiator_required_by_schedule ( $l_config );
				}

				// Nova konfigurace v JSON, ale neni v hlavicich
				if ( ! cometblue_sendconf ( $l_config, PIN ) ) {
					echo "Error", PHP_EOL;
					return;
				}
				echo "OK", PHP_EOL;
				$l_radiator ['conf'] = 'saved';

				break;

			case 'synchro' :

				$l_config = strtotime ( $l_config );

				fprintf ( STDOUT, "MQTT: New time of synchronization to %s" . PHP_EOL, date ( FORMAT_DATETIME, $l_config ) );

				// Synchro muze prijit driv nez config (master ho posila kazdy cyklus) - radiatory jeste nejsou
				$l_synchro = $l_config - 60 - 20 * count ( $GLOBALS ['heating'] ['radiators'] ?? array () );

				if ( $l_synchro > time () ) {
					// fprintf ( STDOUT, "Set to %s" . PHP_EOL, date("H:i:s",$l_synchro ));
					$GLOBALS ['synchro'] = $l_synchro;
				}
				else {
					fprintf ( STDERR, "Old synch time %s\nNot set." . PHP_EOL, date ( "H:i:s", $l_synchro ) );
				}
				break;

			case 'now' :
				fprintf ( STDOUT, "MQTT: Request for communication" . PHP_EOL );

				$GLOBALS ['now'] = 1;

				break;
		}
	} catch ( Throwable $e ) {
		// Throwable: i TypeError/Error z PHP 8 - chybna zprava nesmi shodit cely demon
		fprintf ( STDERR, "MQTT: Chyba zpracovani [%s]: %s v %s:%d" . PHP_EOL, $message->topic, $e->getMessage (), $e->getFile (), $e->getLine () );
	}
}

function bridge_disconnect () {
	$GLOBALS ['bridge'] ['client']->unsubscribe ( '#' );
}

function bridge_sendconfiguration ( $a_bridgeid ) {
	// Bridge klient obsluhuje jen hlavice, rele kotlu (ESPEasy) prebiraji source_set/<kotel> primo z MQTT
	$l_configuration = array ('radiators' => array () );

	foreach ( array_keys ( $GLOBALS ['heating'] ['radiators'] ) as $l_idx ) {
		unset ( $l_radiator );
		$l_radiator = &$GLOBALS ['heating'] ['radiators'] [$l_idx];

		if ( $l_radiator ['bridge'] != $a_bridgeid ) {
			continue;
		}
		// Nastaveni vcetne pripadneho aktivniho profilu
		$l_configuration ['radiators'] [$l_idx] = radiator_effective ( $l_radiator );
	}
	if ( $l_configuration ['radiators'] ) {
		bridge_publish ( 'config/' . $a_bridgeid, $l_configuration );
	}
}

/**
 * Jednorazove publikovani zpravy mimo daemon (z GUI): pripoji se, posle a odpoji.
 * Pouzije stejny broker jako daemon (bridge.json ve state/), ale vlastni client id -
 * stejne id by broker povazoval za tentyz klient a odpojil by daemon.
 *
 * @return bool false = chybi rozsireni mosquitto, konfigurace nebo se nepodarilo odeslat
 */
function bridge_publish_once ( $a_func, $a_payload ) {
	$l_configfile = $GLOBALS ['logs'] . 'bridge.json';
	if ( ! class_exists ( 'Mosquitto\Client' ) || ! is_readable ( $l_configfile ) ) {
		return false;
	}
	$l_config = json_decode ( file_get_contents ( $l_configfile ), true );
	if ( empty ( $l_config ['host'] ) ) {
		return false;
	}

	try {
		$l_client = new Mosquitto\Client ( 'gui-' . getmypid () );
		$l_client->connect ( $l_config ['host'], $l_config ['port'] ?? 1883 );
		$l_odeslano = false;
		$l_client->onPublish ( function () use ( &$l_odeslano ) {
			$l_odeslano = true;
		} );
		$l_client->publish ( $a_func, json_encode ( $a_payload ), 1 );
		// QoS 1: cekam na potvrzeni od brokeru, nejdele cca 2 s
		for ( $l_i = 0; $l_i < 20 && ! $l_odeslano; $l_i ++ ) {
			$l_client->loop ( 100 );
		}
		$l_client->disconnect ();
		return $l_odeslano;
	}
	catch ( Mosquitto\Exception $e ) {
		return false;
	}
}

function bridge_publish ( $a_func, $a_payload ) {
	$GLOBALS ['bridge'] ['client']->publish ( $a_func, json_encode ( $a_payload ) );
}
