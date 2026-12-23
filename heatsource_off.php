<?php
/*
 * Vypne vsechny kotle - posle source_set/<kotel> = false pres MQTT (rele ESPEasy ho prebira primo).
 * Pouziti: php heatsource_off.php [bridge.json]
 * Pozor: master pri dalsim cyklu nastavi kotle znovu podle radiatoru.
 */
chdir ( dirname ( __FILE__ ) );

require_once 'config.php';
require_once 'inc/bridge.php';
require_once 'inc/radiator.php';
require_once 'inc/source.php';

radiators_load ();
$l_sources = $GLOBALS ['heating'] ['sources'];
semup ();

bridge_load ( empty ( $argv [1] ) ? 'bridge.json' : $argv [1] );

$l_ok = source_publish_state ( $l_sources, false );

foreach ( $l_sources as $l_source ) {
	printf ( "%s=%s (%s)" . PHP_EOL, $l_source ['name'], "Off", source_topic ( $l_source ) );
}

exit ( $l_ok ? 0 : 1 );
