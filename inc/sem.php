<?php

/**
 * @return integer
 */
function semget () {
	! file_exists ( semfile ) && touch ( semfile ) && chmod ( semfile, 0666 );
	$l_id = ftok ( semfile, "P" );
	return sem_get ( $l_id, 1 );
}

/**
 *
 */
function semdown () {
	$GLOBALS ['sem'] = semget ();
	sem_acquire ( $GLOBALS ['sem'] );
}

/**
 *
 */
function semup () {
	sem_release ( $GLOBALS ['sem'] );
}

