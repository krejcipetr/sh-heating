<?php
chdir ( dirname ( __FILE__ ) . '/..' );

require_once 'config.php';
require_once 'inc/bridge.php';
require_once 'inc/radiator.php';
require_once 'inc/source.php';

define("RECONFIGUREINTERVAL", 60);

if ( ! $argv [1] ) {
	$l_configfile = 'bridge.json';
}
else {
	$l_configfile = $argv [1];
}

bridge_load ( $l_configfile );
// Pripojuji se na vse
bridgemaster_connect ();

printf ( "\nInicialize state of radiators\n" );
radiators_load ();
foreach ( array_keys ( $GLOBALS ['heating'] ['radiators'] ) as $l_idx ) {
	unset ( $l_radiator );
	$l_radiator = & $GLOBALS ['heating'] ['radiators'] [$l_idx];

	if ( isset ( $l_radiator ['control'] ) ) {
		continue;
	}

	$l_radiator ['control'] ['curr_from'] = time ();
	$l_radiator ['control'] ['direction'] = $l_radiator ['required'] > $l_radiator ['night'];
	$l_radiator ['control'] ['heating'] = false;

	// Urceni stavu vytapeni podle skutecneho stavu zdroju
	foreach ( $l_radiator ['poweredby'] as $l_sourcename ) {
		$l_source = source_getbyname ( $l_sourcename );
		$l_radiator ['control'] ['heating'] = $l_radiator ['control'] ['heating'] || ! empty ( $l_source ['state'] );
	}
}
printf ( "End" . PHP_EOL );

// ridici cyklus
while ( true ) {
	/* URCENI DALSIHO CASU ZPRACOVANI */
	$l_next = time () + 60 * INTERVAL;
	$GLOBALS ['heating'] ['next'] = date ( FORMAT_DATETIME, $l_next );
	radiators_save ();
	bridge_publish('synchro', $GLOBALS ['heating'] ['next']);

	// saving timeout
	$l_savinigtime = time () + RECONFIGUREINTERVAL;

	// cekam na dalsi cyklus - bud vypsi doba, nebo se objevi soubor fastfile
	printf ( "Processing MQTT to %s" . PHP_EOL, $GLOBALS ['heating'] ['next'] );
	file_exists ( fastfile ) && unlink ( fastfile );
	while ( true ) {
		$GLOBALS ['bridge'] ['client']->loop ();

		// Pozadavek z GUI na okamzite nacteni dat z hlavic - bridge klienti reaguji na topic "now"
		if ( file_exists ( nowfile ) ) {
			unlink ( nowfile );
			bridge_publish ( 'now', '' );
			printf ( "Request for reading radiators (now)" . PHP_EOL );
		}

		// Zmena z GUI (fastfile) se do hlavic posila hned, jinak kazdych RECONFIGUREINTERVAL sekund.
		// Pozor: podminka nesmi byt jen v hlavicce smycky - pri INTERVAL 1 min (testing) by konec cyklu
		// nastal driv nez RECONFIGUREINTERVAL a nastaveni by se neodeslalo nikdy.
		$l_rychle = file_exists ( fastfile );
		if ( $l_rychle || time () >= $l_savinigtime ) {
			radiators_load ();

			// Test, zda-li se maji aktualizovat nastaveni v hlavicich
			foreach ( array_keys ( $GLOBALS ['heating'] ['radiators'] ) as $l_idx ) {
				unset ( $l_radiator );
				$l_radiator = & $GLOBALS ['heating'] ['radiators'] [$l_idx];

				// Zacatek/konec docasneho profilu => nahrat nove nastaveni
				if ( radiator_profil_update ( $l_radiator ) ) {
					printf ( "Profile of radiator [%s]: %s" . PHP_EOL, $l_radiator ['name'], $l_radiator ['profil_applied'] !== '' ? $l_radiator ['profil_applied'] : 'zakladni nastaveni' );
				}

				// Konec plamene => zpet do AUTO podle programu
				if ( radiator_flame_update ( $l_radiator ) ) {
					printf ( "Flame of radiator [%s] ended, back to AUTO" . PHP_EOL, $l_radiator ['name'] );
				}

				if ( $l_radiator ['conf'] != 'modified' ) {
					continue;
				}

				// Do hlavice jde nastaveni vcetne pripadneho aktivniho profilu a nocniho rezimu
				// Do hlavice jde i cekajici zmena z GUI (required_new). 'required' pro regulator se nemeni -
				// prevezme se az potvrzene hlavici (radiator_actual).
				$l_effective = $l_radiator;
				$l_effective ['required'] = radiator_required_target ( $l_radiator );
				$l_effective = radiator_effective ( $l_effective );
				unset ( $l_effective ['required_new'], $l_effective ['required_sent'], $l_effective ['required_sended'] );
				// Posledni teplota odeslana do hlavice - podle ni se rozhoduje o dalsim odeslani (radiator_required_request)
				$l_radiator ['required_sended'] = $l_effective ['required'];
				if ( isset ( $l_radiator ['required_new'] ) ) {
					// Nocni rezim muze pozadavek snizit - ceka se na to, co opravdu odeslo
					$l_radiator ['required_new'] = $l_effective ['required'];
					$l_radiator ['required_sent'] = time ();
				}
				bridge_publish('radiator_reconfigure/' . $l_radiator ['name'], $l_effective);
				printf ( "Sent new configuration [%s]".PHP_EOL, $l_radiator ['name'] );

				$l_radiator ['conf'] = 'saved';
			}

			radiators_save ();

			$l_savinigtime = time () + RECONFIGUREINTERVAL;
		}

		if ( $l_rychle || time () >= $l_next ) {
			break;
		}

		sleep ( 1 );
	}

	// Nacteni stavu
	radiators_load ();

	// Inicializace pres kazdym krokem
	$l_lowbattery = array ();
	$l_day = mktime ( 0, 0, 0 );

	printf ( "\n===============  %s  ================= \n", date ( "H:i:s" ) );

	$l_radiators = array_keys ( $GLOBALS ['heating'] ['radiators'] );

	// Nacteni aktualniho stavu z hlavice a
	printf ( "Controller\n" );
	foreach ( $l_radiators as $l_idx ) {
		unset ( $l_radiator );
		$l_radiator = & $GLOBALS ['heating'] ['radiators'] [$l_idx];

		echo $l_radiator ['mac'], '=', $l_radiator ['name'], PHP_EOL;

		// Doslo ke zmene hodnoty? Poznamenej si cas zmeny
		if ( $l_radiator ['current'] != $l_radiator ['previous'] ) {
			$l_radiator ['control'] ['curr_from'] = time ();
		}

		// Urceni predchazejiciho stavu zdroje podle nastaveni zdroju
		$l_heating_curr = false;
		foreach ( $l_radiator ['poweredby'] as $l_idx2 ) {
			unset ( $l_source );
			$l_source = & source_getbyname ( $l_idx2 );
			$l_heating_curr |= $l_source ['state'];
		}

		$l_heating = false;

		/* URCENI DALSIHO BEHU, FUZZY CONTROLLER */

		echo $l_radiator ['required'], $l_radiator ['requiredprevious'], PHP_EOL;

		// Meni se smer?
		if ( $l_radiator ['requiredprevious'] != $l_radiator ['required'] ) {
			// Resetuje se delka soucasne hodnoty
			$l_radiator ['control'] ['curr_from'] = time ();
			// Urceni noveho smeru
			$l_radiator ['control'] ['direction'] = $l_radiator ['required'] > $l_radiator ['requiredprevious'];

			// Teplota se zvedla, tak top
			if ( $l_radiator ['control'] ['direction'] ) {
				$l_heating = true;
				$l_radiator ['control'] ['state'] = sprintf ( 'heating-requp-zmena teploty na vyssi %s->%s', $l_radiator ['requiredprevious'], $l_radiator ['required'] );
			}
			else {
				$l_heating = false;
				$l_radiator ['control'] ['state'] = 'cooling-reqdown-zmena teploty na nizsi';
			}
		}
		elseif ( $l_radiator ['current'] < $l_radiator ['required'] ) {
			$l_heating = true;
			$l_radiator ['control'] ['state'] = 'heating-tempbelow-teplota pod pozadovanou hranici';
		}
		elseif ( $l_radiator ['current'] > $l_radiator ['previous'] && $l_heating_curr ) {
			$l_heating = true;
			$l_radiator ['control'] ['state'] = 'heating-temp raising-topi se';
		}
		elseif ( $l_radiator ['control'] ['heating'] && $l_radiator ['current'] < $l_radiator ['previous'] ) {
			$l_heating = false;
			$l_radiator ['control'] ['state'] = 'cooling-on-tempdown-hlavice se zavrela';
		}
		elseif ( $l_radiator ['control'] ['heating'] && (time () - $l_radiator ['control'] ['curr_from']) > HEATING_TIMEOUT ) {
			$l_heating = false;
			$l_radiator ['control'] ['state'] = 'cooling-tempstable-timeout-topi se, ale teplota se nemeni v intervalu, asi je hlavice presne nastavena na pozadovanou teplotu';
		}
		elseif ( ! $l_radiator ['control'] ['heating'] && ! $l_heating_curr && $l_radiator ['control'] ['direction'] && $l_radiator ['current'] < $l_radiator ['previous'] ) {
			$l_heating = true;
			$l_radiator ['control'] ['state'] = 'heating-requp-tempdown-netopi se, teplota klesla, ale ma se vytapet, tak zase zacinam';
		}
		else {
			$l_heating = $l_radiator ['control'] ['heating'];
			$l_radiator ['control'] ['state'] = 'stable';
		}

		// Logovani statistiky
		if ( $l_heating != $l_radiator ['control'] ['heating'] ) {
			if ( ! $l_heating ) {
				$l_cas = (time () - strtotime ( $l_radiator ['control'] ['runningfrom'] )) / 60;
				$l_radiator ['statistic'] ['day'] [$l_day] += $l_cas;
				$l_radiator ['statistic'] ['summary'] += $l_cas;
				$l_radiator ['control'] ['runningfrom'] = null;
			}
			else {
				$l_radiator ['control'] ['runningfrom'] = date ( FORMAT_DATETIME );
			}
		}

		$l_radiator ['control'] ['heating'] = $l_heating;
		$l_radiator ['requiredprevious'] = $l_radiator ['required'];
		$l_radiator ['previous'] = $l_radiator ['current'];

		if ( radiator_lowbattery ( $l_radiator ) ) {
			$l_lowbattery [] = $l_radiator ['mac'] . "-" . $l_radiator ['name'] . "-" . ($l_radiator ['battery'] ?? '?') . '%';
		}
	}

	// Urceni co se ma udelat s jakym spinacem
	foreach ( array_keys ( $GLOBALS ['heating'] ['sources'] ) as $l_idx ) {
		unset ( $l_source );
		$l_source = & $GLOBALS ['heating'] ['sources'] [$l_idx];

		# urceni noveho stavu
		$l_state = false;
		foreach ( $l_source ['controledby'] as $l_idx2 ) {
			unset ( $l_radiator );
			$l_radiator = & radiator_getbyname ( $l_idx2 );
			$l_state |= $l_radiator ['control'] ['heating'];
		}

		// Pozadavek na zdroj - rele ESPEasy ho prebira primo z MQTT.
		// Skutecny stav ('state') a statistiku behu nastavuje az hlaseni source_actual od ESPEasy.
		bridge_publish ( source_topic ( $l_source ), source_payload ( $l_state ) );
		$l_source ['requested'] = ( bool ) $l_state;
	}

	// ZPRAVY
	// Vytvoreni zpravy pro reporty
	$l_message_subjectreport = '';
	$l_message_subject = array ();

	if ( $l_lowbattery ) {
		$l_message_subjectreport .= sprintf ( "Low battery:%s\n\n", implode ( PHP_EOL, $l_lowbattery ) );
	}

	// Zdroje
	unset ( $l_source );
	foreach ( $GLOBALS ['heating'] ['sources'] as $l_source ) {
		$l_message_subjectreport .= control_info_source ( $l_source );
		$l_message_subjectreport .= PHP_EOL . PHP_EOL;

		$l_message_subject [] = $l_source ['state'];
	}

	// Radiatory
	unset ( $l_radiator );
	foreach ( $GLOBALS ['heating'] ['radiators'] as $l_radiator ) {
		$l_message_subjectreport .= control_info_radiator ( $l_radiator );
		$l_message_subjectreport .= PHP_EOL . PHP_EOL;
	}

	// Poslani emailu
	if ( ! testing ) {
		mail ( "root", "HEATING  Report " . implode ( ",", $l_message_subject ), $l_message_subjectreport . ((testing) ? var_export ( $GLOBALS ['heating'], true ) : "") );
	}

	// Vypsani na vystup
	echo PHP_EOL . PHP_EOL . $l_message_subjectreport;
}

//bridge_disconnect ();
