<?php
chdir ( dirname ( __FILE__ ) . '/..' );

require_once 'config.php';

require_once 'inc/bridge.php';
require_once 'inc/radiator.php';
require_once 'inc/cometblue.php';

if ( empty( $GLOBALS[ 'argv' ] [ 1 ] ) ) {
	$l_configfile = 'bridge.json';
}
else {
	$l_configfile = $argv [ 1 ];
}

bridge_load ( $l_configfile );

// Radiatory prijdou od mastera zpravou config - do te doby zadne (synchro nebo cteni muze prijit driv)
$GLOBALS [ 'heating' ] [ 'radiators' ] = array();

bridgeclient_connect ();

$GLOBALS [ 'stop' ] = false;

$GLOBALS [ 'synchro' ] = INTERVAL * 60 + time ();

while ( !$GLOBALS [ 'stop' ] ) {

	$GLOBALS [ 'now' ] = 0;
	printf ( "Processing MQTT to %s" . PHP_EOL, date ( "H:i:s", $GLOBALS [ 'synchro' ] ) );
	while ( !$GLOBALS [ 'now' ] && !$GLOBALS [ 'stop' ] && time () < $GLOBALS [ 'synchro' ] ) {
		try {
			$GLOBALS [ 'bridge' ] [ 'client' ]->loop ();
		}
		catch ( Mosquitto\Exception $m ) {
			bridgeclient_connect ();
		}

		sleep ( 1 );
	}

	if ( $GLOBALS [ 'stop' ] ) {
		continue;
	}

	if ( !$GLOBALS [ 'now' ] ) {
		$GLOBALS [ 'synchro' ] = INTERVAL * 60 + time ();
	}

	printf ( "\n===============  %s  ================= \n", date ( "H:i:s" ) );

	fprintf ( STDOUT, "Reading radiators" . PHP_EOL );

	// Nacteni udaju
	// Test, zda-li se maji aktualizovat nastaveni v hlavicich
	foreach ( array_keys ( $GLOBALS [ 'heating' ] [ 'radiators' ] ) as $l_idx ) {
		unset ( $l_radiator );
		$l_radiator = &$GLOBALS [ 'heating' ] [ 'radiators' ] [ $l_idx ];

		echo $l_radiator [ 'mac' ], '=', $l_radiator [ 'name' ], "...";

		unset ( $l_radiator_now );
		$l_radiator_now = cometblue_receiveconf ( $l_radiator [ 'mac' ], PIN, $l_radiator [ 'dovolena' ] ?? null );
		if ( $l_radiator_now === false ) {
			echo "Error", PHP_EOL;
			continue;
		}
		echo "OK", PHP_EOL;

		if ( testing ) {
			var_export ( $l_radiator_now );
		}

		radiator_clean ( $l_radiator_now );

		$l_bad = false;
		foreach ( array('comfort', 'night', 'offset', 'pondeli', 'utery', 'streda', 'ctvrtek', 'patek', 'sobota', 'nedele', 'dovolena') as $l_colname ) {
			if ( $l_radiator [ $l_colname ] != $l_radiator_now [ $l_colname ] ) {
				echo "BAD value:", $l_colname, PHP_EOL;
				var_export ( $l_radiator [ $l_colname ] );
				var_export ( $l_radiator_now [ $l_colname ] );
				$l_bad = true;
			}
		}

		// Centralni nocni rezim: hlavice musi byt v MANUAL a drzet nocni teplotu (behem dovolene pripadne nizsi).
		// Zacatek a konec dovolene v MANUAL hlida tato kontrola, ne hlavice.
		// Plamen (flame_until): MANUAL drzi teplotu pozadovanou masterem, konec plamene hlida master
		$l_plamen = ! empty ( $l_radiator [ 'flame_until' ] );
		$l_manualtemp = $l_plamen ? floatval ( $l_radiator [ 'required' ] ) : radiator_required_by_schedule ( $l_radiator );
		if ( ! empty ( $l_radiator [ 'manual' ] )
				&& ( ! $l_radiator_now [ 'manual' ] || $l_radiator_now [ 'required' ] != $l_manualtemp ) ) {
			echo "BAD value:", 'manual/required', PHP_EOL;
			$l_bad = true;
		}

		// Teplota pozadovana masterem (radiator_reconfigure), kterou hlavice nevratila => hned opravit.
		// V MANUAL to hlida kontrola vyse. Kdyz mezitim prepnul tydenni program (nebo zacala/skoncila dovolena),
		// pozadavek uz neplati a v AUTO vyhrava program hlavice.
		if ( isset ( $l_radiator [ 'required_req' ] ) && empty ( $l_radiator [ 'manual' ] ) ) {
			if ( floatval ( $l_radiator_now [ 'required' ] ) == floatval ( $l_radiator [ 'required_req' ] ) ) {
				echo "Required ", $l_radiator [ 'required_req' ], " confirmed", PHP_EOL;
				$l_radiator [ 'required_req' ] = null;
			}
			elseif ( radiator_required_by_schedule ( $l_radiator ) != floatval ( $l_radiator [ 'required_req_program' ] ?? 0 ) ) {
				echo "Required ", $l_radiator [ 'required_req' ], " dropped - schedule switched", PHP_EOL;
				$l_radiator [ 'required_req' ] = null;
			}
			elseif ( $l_radiator [ 'required_req' ] > radiator_required_max ( $l_radiator ) ) {
				echo "Required ", $l_radiator [ 'required_req' ], " dropped - over maximum", PHP_EOL;
				$l_radiator [ 'required_req' ] = null;
			}
			else {
				echo "BAD value:", 'required ', $l_radiator_now [ 'required' ], ' instead of ', $l_radiator [ 'required_req' ], PHP_EOL;
				$l_bad = true;
			}
		}

		// Stav baterie plati vzdy, i kdyz se hlavice bude opravovat
		$l_radiator [ 'battery' ] = $l_radiator_now [ 'battery' ];
		$l_radiator [ 'lowbattery' ] = $l_radiator_now [ 'lowbattery' ];
		printf ( "Battery %s %%%s" . PHP_EOL, $l_radiator [ 'battery' ], radiator_lowbattery ( $l_radiator ) ? ' - LOW BATTERY' : '' );
		// Ladeni: syrovy stav hlavice a bit satisfied proti teplotam (overeni, zda hlavice hlasi pozadavek na vytapeni)
		printf ( "Status %s (%s), mode %s, current %.1f, required %.1f%s" . PHP_EOL,
			implode ( ' ', array_map ( function ( $v ) { return sprintf ( '%02x', $v ); }, $l_radiator_now [ 'status' ] ) ),
			$l_radiator_now [ 'satisfied' ] ? 'satisfied' : 'NOT satisfied', $l_radiator_now [ 'manual' ] ? 'MANUAL' : 'AUTO',
			$l_radiator_now [ 'current' ], $l_radiator_now [ 'required' ],
			($l_radiator_now [ 'status' ][ 1 ] & 0x01) ? ', motor moving' : '' );

		// Prevezmi hodnoty pouze pokud to bylo nastaveni planovace korektni, jinak oprav
		if ( !$l_bad ) {
			$l_radiator [ 'required' ] = $l_radiator_now [ 'required' ];
			$l_radiator [ 'current' ] = $l_radiator_now [ 'current' ];
			$l_radiator [ 'lastdata' ] = $l_radiator_now [ 'lastdata' ];

			// Kontrola, zdali se nemenily pozadovanee nastaveni, tj. programovani, pozaovana teplota max comforty, cas hlavice v rozmezi 1min
			// (behem dovolene muze byt pozadovana teplota vyssi - teplota dovolene)
			// Pokud nesedi, tak hlavici prenastav
			$l_requiredmax = radiator_required_max ( $l_radiator );
			if ( $l_radiator [ 'required' ] > $l_requiredmax ) {
				echo "BAD value:", 'required', PHP_EOL;
				$l_radiator [ 'required' ] = $l_requiredmax;
				$l_bad = true;
			}
		}
		else {
			// Urci required podle definice - dovolena, jinak tydenni program; pri plameni teplota od mastera
			$l_requiredtemp = ( ! empty ( $l_radiator [ 'manual' ] ) ) ? $l_manualtemp : radiator_required_by_schedule ( $l_radiator );
			// Nepotvrzena teplota pozadovana masterem ma prednost pred programem.
			// Teplota pozadovana masterem (plamen, GUI), kterou hlavice drzi, se pri oprave jine hodnoty neztrati -
			// jinak by se topeni po kliknuti na plamen pri dalsim cteni zase vypnulo (mimo nocni rezim)
			if ( empty ( $l_radiator [ 'manual' ] ) && isset ( $l_radiator [ 'required_req' ] ) ) {
				$l_requiredtemp = $l_radiator [ 'required_req' ];
				echo "Setting required to requested ", $l_requiredtemp, PHP_EOL;
			}
			elseif ( empty ( $l_radiator [ 'manual' ] )
					&& floatval ( $l_radiator_now [ 'required' ] ) == floatval ( $l_radiator [ 'required' ] )
					&& $l_radiator_now [ 'required' ] <= radiator_required_max ( $l_radiator ) ) {
				$l_requiredtemp = $l_radiator_now [ 'required' ];
				echo "Keeping required ", $l_requiredtemp, PHP_EOL;
			}
			else {
				echo "Setting required to ", $l_requiredtemp, radiator_dovolena_active ( $l_radiator ) ? " (dovolena)" : "", PHP_EOL;
			}
			$l_radiator [ 'required' ] = $l_requiredtemp;
			$l_radiator [ 'current' ] = $l_radiator_now [ 'current' ];
		}

		// Odesli informace na MQTT - vzdy skutecnou pozadovanou teplotu z hlavice.
		// Kdyz ji bridge opravuje na teplotu od mastera, jde s ni required_req a master svou pozadovanou neprepise.
		$l_actual = $l_radiator;
		$l_actual [ 'required' ] = $l_radiator_now [ 'required' ];
		echo "Sending data ", $l_radiator [ 'name' ];
		bridge_publish ( 'radiator_actual/' . $l_radiator [ 'name' ], $l_actual );
		echo " OK", PHP_EOL;

		if ( $l_bad ) {
			echo "Repairing ... ";
			cometblue_sendconf ( $l_radiator, PIN );
			echo "OK", PHP_EOL;
		}

		sleep ( 10 );
	}
}

bridge_disconnect ();
