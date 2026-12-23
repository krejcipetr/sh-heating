<?php
chdir ( dirname ( __FILE__ ) );

require_once 'config.php';
require_once 'inc/radiator.php';
require_once 'inc/cometblue.php';

radiators_load ();

// V hlavicich je docasne denni teplota = nocni, prepsala by ulozene nastaveni
if ( nocni_rezim () ) {
	semup ();
	fprintf ( STDERR, "Je zapnuty centralni nocni rezim, nejdriv ho vypnete." . PHP_EOL );
	exit ( 1 );
}

foreach ( $GLOBALS ['heating'] ['radiators'] as $l_idx => $l_radiator ) {
	
	echo $l_radiator ['mac'], '=', $l_radiator ['name'], "...";
	$l_radiator_now = cometblue_receiveconf ( $l_radiator ['mac'], PIN, $l_radiator ['dovolena'] ?? null );
	if ( $l_radiator_now == false ) {
		echo "Error", PHP_EOL;
		continue;
	}
	echo "OK", PHP_EOL;
	$GLOBALS ['heating'] ['radiators'] [$l_idx] = array_merge ( $l_radiator, $l_radiator_now );
}

radiators_save ();