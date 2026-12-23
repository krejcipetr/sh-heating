<?php
header ( "Cache-Control: private, max-age=0, no-store, no-cache, must-revalidate, post-check=0, pre-check=0", true );
header ( "Pragma: no-cache,no-store", true );
header ( "Expires: -1", true );

$l_dny = array ("pondeli" => "Pondělí", "utery" => "Útery", "streda" => "Středa", "ctvrtek" => "Čtvrtek", "patek" => "Pátek", "sobota" => "Sobota", "nedele" => "Neděle" );

chdir ( dirname ( __FILE__ ) . '/..' );

require_once 'config.php';
require_once 'inc/radiator.php';
require_once 'inc/cometblue.php';
require_once 'inc/source.php';

session_start ();

radiators_load ();

if ( isset ( $_REQUEST ['refresh'] ) ) {
	touch ( fastfile );
	sleep ( 60 );
	radiators_load ();
}

$l_modes = array ("Radiátory", "Dovolená", "Kotle", "Statistiky" );

if ( isset ( $_REQUEST ['mode'] ) ) {
	$_SESSION ['mode'] = intval ( $_REQUEST ['mode'] );
}

if ( ! isset ( $_SESSION ['mode'] ) ) {
	$_SESSION ['mode'] = 0;
}

if ( isset ( $_REQUEST ['radiator'] ) ) {
	$_SESSION ['radiator'] = intval ( $_REQUEST ['radiator'] );
	// Po vyberu radiatoru se rovnou upravuje jeho aktivni profil
	$_SESSION ['profil'] = radiator_profil_active ( $GLOBALS ['heating'] ['radiators'] [$_SESSION ['radiator']] ?? array () ) ?? '';
}
if ( ! isset ( $_SESSION ['radiator'] ) ) {
	reset ( $GLOBALS ['heating'] ['radiators'] );
	$_SESSION ['radiator'] = key ( $GLOBALS ['heating'] ['radiators'] );
	$_SESSION ['profil'] = radiator_profil_active ( $GLOBALS ['heating'] ['radiators'] [$_SESSION ['radiator']] ?? array () ) ?? '';
}

// Upravovane nastaveni: '' = vlastni nastaveni radiatoru, jinak nazev sdileneho profilu
if ( isset ( $_REQUEST ['profil'] ) ) {
	$_SESSION ['profil'] = ( string ) $_REQUEST ['profil'];
}
if ( ! isset ( profily () [$_SESSION ['profil'] ?? ''] ) ) {
	$_SESSION ['profil'] = '';
}

if ( isset ( $_REQUEST ['source'] ) ) {
	$_SESSION ['source'] = $_REQUEST ['source'];
}
if ( ! isset ( $_SESSION ['source'] ) ) {
	$l_sourcex = reset ( $GLOBALS ['heating'] ['sources'] );
	$_SESSION ['source'] = $l_sourcex ['name'];
}

/**
 * Priznak zmeny
 *
 * @var boolen $l_zmena
 */
$l_zmena = false;

/**
 * Chybova hlaska pro uzivatele
 *
 * @var string $l_chyba
 */
$l_chyba = '';

// PROFILY - sdilena knihovna nastaveni; kazdy radiator ma svuj aktivni profil (nebo vlastni nastaveni)
$l_vybrane = ($_SESSION ['radiator'] == - 1) ? array_keys ( $GLOBALS ['heating'] ['radiators'] ) : array ($_SESSION ['radiator'] );

// Novy profil jako kopie prave upravovaneho nastaveni (profilu nebo zakladniho nastaveni radiatoru)
if ( isset ( $_REQUEST ['profilnew'] ) ) {
	$l_name = trim ( ( string ) ($_REQUEST ['profilname'] ?? '') );
	if ( $l_name === '' || mb_strlen ( $l_name ) > 40 || is_numeric ( $l_name ) ) {
		$l_chyba = "Zadejte název profilu (nejvýše 40 znaků, ne jen číslo).";
	}
	elseif ( isset ( profily () [$l_name] ) ) {
		$l_chyba = "Profil „" . $l_name . "“ už existuje.";
	}
	elseif ( $_SESSION ['profil'] === '' && $_SESSION ['radiator'] == - 1 ) {
		$l_chyba = "Vyberte radiátor nebo profil, ze kterého se má nový profil zkopírovat.";
	}
	else {
		$GLOBALS ['heating'] ['profily'] [$l_name] = ($_SESSION ['profil'] !== '') ? profily () [$_SESSION ['profil']] : radiator_profil_from ( $GLOBALS ['heating'] ['radiators'] [$_SESSION ['radiator']] );
		$_SESSION ['profil'] = $l_name;
		$l_zmena = true;
	}
}

// Nastaveni aktivniho profilu - kazdy radiator muze mit jiny
if ( isset ( $_REQUEST ['profilactivate'] ) ) {
	$l_jeden = ($_SESSION ['radiator'] != - 1);
	// Od/do je nepovinne a zadava se jen u jednoho radiatoru
	$l_od = $l_jeden ? trim ( ( string ) ($_REQUEST ['profilfrom'] ?? '') ) : '';
	$l_do = $l_jeden ? trim ( ( string ) ($_REQUEST ['profilto'] ?? '') ) : '';
	$l_from = ($l_od === '') ? null : dovolena_time ( $l_od );
	$l_to = ($l_do === '') ? null : dovolena_time ( $l_do );

	if ( $l_from === false ) {
		$l_chyba = "Chybné datum „od“.";
	}
	elseif ( $l_to === false || ($l_to !== null && $l_to <= ($l_from ?? time ())) ) {
		$l_chyba = "Chybné datum „do“ – musí být v budoucnu a po začátku.";
	}
	else {
		foreach ( $l_vybrane as $l_idx ) {
			$l_name = $_REQUEST ['aktivni'] [$l_idx] ?? null;
			if ( ! is_string ( $l_name ) || ($l_name !== '' && ! isset ( profily () [$l_name] )) ) {
				continue;
			}
			unset ( $l_radiator );
			$l_radiator = & $GLOBALS ['heating'] ['radiators'] [$l_idx];
			// V prehledu vsech se nezmenenym radiatorum zachova pripadne od/do
			if ( ! $l_jeden && ( string ) ($l_radiator ['profil'] ['name'] ?? '') === $l_name ) {
				continue;
			}
			$l_radiator ['profil'] = ($l_name === '') ? null : array ('name' => $l_name, 'from' => ($l_from === null) ? '' : date ( FORMAT_DOVOLENA, $l_from ), 'to' => ($l_to === null) ? '' : date ( FORMAT_DOVOLENA, $l_to ) );
			radiator_profil_update ( $l_radiator );
			if ( $l_jeden ) {
				$_SESSION ['profil'] = $l_name;
			}
			$l_zmena = true;
		}
		unset ( $l_radiator );
	}
}

// Smazani profilu - zrusi se i jeho pouziti u vsech radiatoru
if ( isset ( $_REQUEST ['profildel'] ) && $_SESSION ['profil'] !== '' ) {
	foreach ( array_keys ( profil_radiators ( $_SESSION ['profil'] ) ) as $l_idx ) {
		$GLOBALS ['heating'] ['radiators'] [$l_idx] ['profil'] = null;
	}
	unset ( $GLOBALS ['heating'] ['profily'] [$_SESSION ['profil']] );
	$_SESSION ['profil'] = '';
	$l_zmena = true;
}

// Ma se ulozit dovolena?
if ( isset ( $_REQUEST ['dovolena'] ) ) {
	if ( empty ( $_REQUEST ['from'] ) ) {
		$l_from = time ();
	}
	else {
		$l_from = dovolena_time ( $_REQUEST ['from'] );
	}
	if ( $l_from === false ) {
		die ( "Chybne od" );
	}
	if ( empty ( $_REQUEST ['to'] ) ) {
		die ( "Chybne do" );
	}
	else {
		$l_to = dovolena_time ( $_REQUEST ['to'] );
	}
	if ( $l_to === false ) {
		die ( "Chybne do" );
	}

	foreach ( $GLOBALS ['heating'] ['radiators'] as $l_idx => $l_radiator ) {
		$GLOBALS ['heating'] ['radiators'] [$l_idx] ['dovolena'] = array ('from' => date ( FORMAT_DOVOLENA, $l_from ), 'to' => date ( FORMAT_DOVOLENA, $l_to ), "temp" => floatval ( $_REQUEST ["temp"] ) );
		$GLOBALS ['heating'] ['radiators'] [$l_idx] ['conf'] = 'modified';
	}
}
if ( isset ( $_REQUEST ['dovolenadel'] ) ) {
	foreach ( $GLOBALS ['heating'] ['radiators'] as $l_idx => $l_radiator ) {
		$GLOBALS ['heating'] ['radiators'] [$l_idx] ['dovolena'] = null;
		$GLOBALS ['heating'] ['radiators'] [$l_idx] ['conf'] = 'modified';
	}
}

// Vsechny radiatory bez vybraneho profilu = jen prehled, neni co upravovat ani odkud kopirovat
$l_prehled = ($_SESSION ['radiator'] == - 1 && $_SESSION ['profil'] === '');

// Ma se ulozit nastaveni radiatoru/hlavice
if ( isset ( $_REQUEST ['radiatorsettings'] ) && ! $l_prehled ) {

	if ( $_SESSION ['radiator'] == - 1 ) {
		$l_radiators = array_keys ( $GLOBALS ['heating'] ['radiators'] );
	}
	else {
		$l_radiators = array ($_SESSION ['radiator'] );
	}

	// Kam se uklada: sdileny profil (jednou), jinak zakladni nastaveni vybranych radiatoru
	$l_cile = array ();
	$l_jeprofil = ($_SESSION ['profil'] !== '');
	if ( $l_jeprofil ) {
		$l_cile [] = & $GLOBALS ['heating'] ['profily'] [$_SESSION ['profil']];
		profil_modified ( $_SESSION ['profil'] );
		// Ulozit i kdyz profil zatim zadny radiator nepouziva
		$l_zmena = true;
	}
	else {
		foreach ( $l_radiators as $l_idx ) {
			$l_cile [] = & $GLOBALS ['heating'] ['radiators'] [$l_idx];
			$GLOBALS ['heating'] ['radiators'] [$l_idx] ['conf'] = 'modified';
		}
	}

	foreach ( array_keys ( $l_cile ) as $l_c ) {
		unset ( $l_radiator );
		$l_radiator = & $l_cile [$l_c];

		foreach ( array ('required', 'night', 'comfort', 'offset' ) as $l_definition ) {
			// Profil obsahuje jen tydenni program, teploty ma kazdy radiator vlastni
			if ( ! is_numeric ( $_REQUEST [$l_definition] ?? null ) || $l_jeprofil ) {
				continue;
			}
			if ( $l_definition == 'required' ) {
				// Rucni zmena pozadovane teploty - ceka na odeslani do hlavice, smer nastavi master
				radiator_required_request ( $l_radiator, $_REQUEST [$l_definition] );
				continue;
			}
			$l_radiator [$l_definition] = floatval ( $_REQUEST [$l_definition] );
		}

		foreach ( array ("pondeli", "utery", "streda", "ctvrtek", "patek", "sobota", "nedele" ) as $l_den ) {
			for ( $l_idx2 = 0; $l_idx2 < 4; $l_idx2 ++ ) {
				if ( empty ( $_REQUEST ['from' . $l_den . $l_idx2] ) || empty ( $_REQUEST ['to' . $l_den . $l_idx2] ) ) {
					$l_radiator [$l_den] [$l_idx2] = array ('from' => '', 'to' => '' );
				}
				// Cas zaokrouhleny na 10 minut - hlavice jemnejsi krok neumi
				elseif ( ($l_interval = radiator_interval_round ( $_REQUEST ['from' . $l_den . $l_idx2], $_REQUEST ['to' . $l_den . $l_idx2] )) === false ) {
					if ( $_SESSION ['radiator'] != - 1 || $l_jeprofil ) {
						unset ( $l_radiator [$l_den] [$l_idx2] );
					}
				}
				else {
					$l_radiator [$l_den] [$l_idx2] = $l_interval;
				}
			}
			ksort($l_radiator[$l_den], SORT_NUMERIC);
		}

	}
	unset ( $l_radiator, $l_cile );
}

// Teploty radiatoru zobrazene pri uprave profilu - ukladaji se k radiatorum (profil je neobsahuje)
if ( (isset ( $_REQUEST ['radiatorsettings'] ) || isset ( $_REQUEST ['teplotysave'] )) && $_SESSION ['profil'] !== '' && is_array ( $_REQUEST ['teploty'] ?? null ) ) {
	foreach ( $l_vybrane as $l_idx ) {
		foreach ( array ('required', 'night', 'comfort', 'offset' ) as $l_definition ) {
			$l_hodnota = $_REQUEST ['teploty'] [$l_idx] [$l_definition] ?? null;
			if ( ! is_numeric ( $l_hodnota ) ) {
				continue;
			}
			if ( $l_definition == 'required' ) {
				if ( radiator_required_request ( $GLOBALS ['heating'] ['radiators'] [$l_idx], $l_hodnota ) ) {
					$l_zmena = true;
				}
				continue;
			}
			if ( floatval ( $l_hodnota ) == ($GLOBALS ['heating'] ['radiators'] [$l_idx] [$l_definition] ?? null) ) {
				continue;
			}
			else {
				$GLOBALS ['heating'] ['radiators'] [$l_idx] [$l_definition] = floatval ( $l_hodnota );
			}
			$GLOBALS ['heating'] ['radiators'] [$l_idx] ['conf'] = 'modified';
			$l_zmena = true;
		}
	}
}

// Kopie celeho radiatoru
if ( isset ( $_REQUEST ['radiatorcopy'] ) && $_SESSION ['radiator'] != - 1 ) {
	unset ( $l_radiator );
	$l_radiator = & $GLOBALS ['heating'] ['radiators'] [$_REQUEST ['radiatorcopy']];

	unset ( $l_radiator1 );
	$l_radiator1 = & $GLOBALS ['heating'] ['radiators'] [$_SESSION ['radiator']];

	foreach ( array ('required', 'night', 'comfort', 'offset' ) as $l_definition ) {
		$l_radiator [$l_definition] = $l_radiator1 [$l_definition];
	}

	foreach ( array ("pondeli", "utery", "streda", "ctvrtek", "patek", "sobota", "nedele" ) as $l_den ) {
		for ( $l_idx2 = 0; $l_idx2 < 4; $l_idx2 ++ ) {
			$l_radiator [$l_den] [$l_idx2] = $l_radiator1 [$l_den] [$l_idx2];
		}
	}

	$l_radiator ['conf'] = 'modified';
	unset ( $l_radiator );
	unset ( $l_radiator1 );
}

// Ma se nastaveni zdroje tepla
if ( isset ( $_REQUEST ['sourcesettings'] ) ) {

	// Jednotlive radiatory
	unset ( $l_source );
	$l_source = &  source_getbyname ( $_SESSION ['source'] );

	// Nastaveni kdo zapina zdroj
	$l_source ['controledby'] = $_REQUEST ['controled'];


	// Nastaveni kdo vytapi radiator
	foreach ( array_keys ( $GLOBALS ['heating'] ['radiators'] ) as $l_idx ) {
		unset ( $l_radiator );
		$l_radiator = &  $GLOBALS ['heating'] ['radiators'] [$l_idx];

		if ( in_array ( $l_radiator['name'], $_REQUEST ['powered'] ) ) {
			! in_array ( $_SESSION ['source'], $l_radiator ['poweredby'] ) && $l_radiator ['poweredby'] [] = $_SESSION ['source'];
		}
		else {
			$l_radiator ['poweredby'] = array_diff ( $l_radiator ['poweredby'], array ($_SESSION ['source'] ) );
		}
	}
	unset ( $l_radiator );
	unset ( $l_source );
	$l_zmena = true;
}

// Vynulovani statistik doby topeni (vybrane, nebo vse)
if ( isset ( $_REQUEST ['statsreset'] ) || isset ( $_REQUEST ['statsresetall'] ) ) {
	$l_jmena = isset ( $_REQUEST ['statsresetall'] ) ? null : array_map ( 'strval', ( array ) ($_REQUEST ['stats'] ?? array ()) );
	if ( $l_jmena === array () ) {
		$l_chyba = 'Nevybrali jste žádný radiátor ani kotel k vynulování statistiky.';
	}
	elseif ( stats_reset_names ( $l_jmena ) ) {
		$l_zmena = true;
	}
}

foreach ( $GLOBALS ['heating'] ['radiators'] as $l_radiator ) {
	$l_zmena |= $l_radiator ['conf'] == 'modified';
}

if ( $l_zmena ) {
	radiators_save ();
}
else {
	semup ();
}

$l_zmeny = array ();
foreach ( $GLOBALS ['heating'] ['radiators'] as $l_radiator ) {
	if ( $l_radiator ['conf'] != 'modified' ) {
		continue;
	}
	$l_zmeny [] = $l_radiator ['name'];
}

/**
 * 2. sloupec panelu Teploty s ostatnimi hodnotami pozadovane teploty - jen pro cteni (bez name, neodesilaji se).
 * Nastavene = cil (required_new, jinak required); tady stav, ze ktereho pracuje regulator a odesilani do hlavice.
 */
function teploty_required_info ( $a_radiator ) {
	echo '<div class="sloupec stav">';
	$l_sent = $a_radiator ['required_sent'] ?? null;
	$l_hodnoty = array (
		array ('V hlavici', $a_radiator ['required'] ?? '', 'Teplota potvrzená hlavicí – podle ní pracuje regulátor (required)'),
		array ('Čeká', $a_radiator ['required_new'] ?? '', 'Změna, která čeká na odeslání nebo potvrzení hlavicí (required_new)'),
		array ('Odesláno', $a_radiator ['required_sended'] ?? '', 'Poslední teplota odeslaná daemonem do hlavice (required_sended)' . (is_numeric ( $l_sent ) ? ' – čekající změna odeslána ' . date ( FORMAT_DATETIME, ( int ) $l_sent ) : '')),
		array ('Předchozí', $a_radiator ['requiredprevious'] ?? '', 'Požadovaná teplota v minulém cyklu regulátoru (requiredprevious)'),
	);
	foreach ( $l_hodnoty as $l_hodnota ) {
		echo '<label title="', htmlspecialchars ( $l_hodnota [2] ), '">', $l_hodnota [0], '</label> <input type="text" readonly tabindex="-1" title="',
			htmlspecialchars ( $l_hodnota [2] ), '" value="', htmlspecialchars ( ( string ) $l_hodnota [1] ), '"> <br>';
	}
	echo '</div>';
}

?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta title="Konfigurace vytápění">
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta charset="utf-8">
<link rel="stylesheet" type="text/css" href="heating.css?v=<?php echo @filemtime(__DIR__ . '/heating.css');?>" />
<meta http-equiv="refresh"
	content="<?php  strtotime($GLOBALS['heating']['next'])-time() + 10;?>; url=<?php basename(__FILE__)?>">
<script>
// Zkopiruje intervaly dne do nasledujiciho dne, nic neuklada
function kopirujDen(den) {
	var dny = <?php echo json_encode ( array_keys ( $l_dny ) );?>;
	var dalsi = dny[dny.indexOf(den) + 1];
	var pole = document.forms['data'].elements;
	for (var i = 0; i < 4; i++) {
		['from', 'to'].forEach(function (x) {
			pole[x + dalsi + i].value = pole[x + den + i].value;
		});
	}
}
// Enter v teplotach a casech uklada formular, ne prvni tlacitko na strance (Nastavit profil)
document.addEventListener('keydown', function (e) {
	if (e.key === 'Enter' && /^(required|night|comfort|offset|(from|to)[a-z]+[0-3])$/.test(e.target.name || '')) {
		e.preventDefault();
		document.forms['data'].elements['radiatorsettings'].click();
	}
});
</script>
</head>
<body style=""><?php
// generace stranky

// Lista s mody
echo '<div class="modes">';
foreach ( $l_modes as $l_idx => $l_mode ) {
	echo '<input type="button" value="', htmlspecialchars ( $l_mode ), '" onclick="document.location.href=\'?mode=', $l_idx, '\';">';
}
echo '</div>';

// Informace o zmenach k nahrani do hlavice
echo '<div class="queue">Změny na nahrání:';

if ( $l_zmeny ) {
	echo implode ( "&nbsp;,&nbsp;", $l_zmeny );
}
else {
	echo " žádné";
}
echo "</div>";
if ( nocni_rezim () ) {
	echo '<div class="queue">Zapnutý noční režim – změny denní teploty a programu se projeví až po jeho vypnutí.</div>';
}
if ( $l_chyba !== '' ) {
	echo '<div class="queue" style="color:red;">', htmlspecialchars ( $l_chyba ), '</div>';
}

// Vlastni zobrazeni
echo '<form action="heating_config.php" method="post" name="data">';
switch ( $_SESSION ['mode'] ) {
	// KOTLE
	case 2 :
		echo '<div class="pokoje">';
		unset ( $l_source );
		foreach ( $GLOBALS ['heating'] ['sources'] as $l_idx => $l_source ) {
			echo '<input type="button" value="', htmlspecialchars ( $l_source ['name'] ), '" onclick="document.location.href=\'?source=', $l_source ['name'], '\';">';
		}
		echo '</div>';
		echo '<div class="radiatorconfig">';
		$l_source = source_getbyname($_SESSION ['source']);
		echo '<div style="text-align:center;"><h1>', htmlspecialchars ( $l_source ['name'] ), '</h1></div>';

		echo '<div class="panel setting">';
		echo '<div class="label">Zdroj pro</div>';
		foreach ( $GLOBALS ['heating'] ['radiators'] as $l_idx => $l_radiator ) {
			echo '<label>', htmlspecialchars ( $l_radiator ['name'] ), '</label>';
			echo '<input type="checkbox" value="', $l_radiator ['name'], '" name="powered[]" ', ((in_array ( $_SESSION ['source'], $l_radiator ['poweredby'] )) ? 'checked' : ''), '>';
			echo '<br>';
		}
		echo '</div>';

		echo '<div class="panel setting">';
		echo '<div class="label">Jsem ovládaný</div>';
		foreach ( $GLOBALS ['heating'] ['radiators'] as $l_idx => $l_radiator ) {
			echo '<label>', htmlspecialchars ( $l_radiator ['name'] ), '</label>';
			echo '<input type="checkbox" value="', $l_radiator ['name'], '" name="controled[]" ', ((in_array ( $l_radiator ['name'], $l_source ['controledby'] )) ? 'checked' : ''), '>';
			echo '<br>';
		}
		echo '</div>';

		echo '<div class="panel setting">';
		echo '<div class="label">Ovládání</div>';
		echo '<label>ESPEasy relé přes MQTT</label>';
		echo '<span>', htmlspecialchars ( source_topic ( $l_source ) ), '</span>';
		echo '</div>';

		echo '<div style="text-align:center;"><input type="submit" name="sourcesettings" value="Uložit"></div>';

		// Konec vseho
		echo '</div>';

		break;

	// Statistiky doby topeni
	case 3 :
		$l_den = mktime ( 0, 0, 0 );
		echo '<div class="panel setting profily"><div class="label">Statistiky doby topení</div>';
		echo '<table class="statistiky"><tr><th></th><th>Název</th><th>Dnes</th><th>Celkem</th></tr>';
		$l_polozky = array ();
		foreach ( $GLOBALS ['heating'] ['sources'] as $l_source ) {
			$l_polozky [] = array ('Kotel', $l_source, $l_source ['runningfrom'] ?? null );
		}
		foreach ( $GLOBALS ['heating'] ['radiators'] as $l_radiator ) {
			$l_polozky [] = array ('Radiátor', $l_radiator, $l_radiator ['control'] ['runningfrom'] ?? null );
		}
		foreach ( $l_polozky as list ( $l_typ, $l_polozka, $l_od ) ) {
			// Vcetne prave bezici doby topeni
			$l_bezi = $l_od ? (time () - strtotime ( $l_od )) / 60 : 0;
			$l_dnes = floatval ( $l_polozka ['statistic'] ['day'] [$l_den] ?? 0 ) + $l_bezi;
			$l_celkem = floatval ( $l_polozka ['statistic'] ['summary'] ?? 0 ) + $l_bezi;
			echo '<tr><td><input type="checkbox" name="stats[]" value="', htmlspecialchars ( $l_polozka ['name'] ), '"></td>';
			echo '<td>', $l_typ, ' <b>', htmlspecialchars ( $l_polozka ['name'] ), '</b>', $l_od ? ' (topí)' : '', '</td>';
			printf ( '<td>%.1f&nbsp;hod</td><td>%.1f&nbsp;hod</td></tr>', $l_dnes / 60, $l_celkem / 60 );
		}
		echo '</table>';
		echo '<div class="radek"><input type="submit" name="statsreset" value="Vynulovat vybrané" onclick="return confirm(\'Vynulovat statistiku vybraných radiátorů a kotlů?\');">';
		echo ' <input type="submit" name="statsresetall" value="Vynulovat vše" onclick="return confirm(\'Vynulovat statistiku všech radiátorů a kotlů?\');"></div>';
		echo '<div class="radek">Topení, které právě běží, se začne počítat od teď. Původní hodnoty zůstanou v záloze radiators_logs.json.</div>';
		echo '</div>';
		break;

	// Dovolena
	case 1 :
		// Z prvniho radiatoru nacti dovolenou (nastavuje se vsem stejne)
		$l_prvni = reset ( $GLOBALS ['heating'] ['radiators'] );
		$l_dovolena = is_array ( $l_prvni ['dovolena'] ?? null ) ? $l_prvni ['dovolena'] : array ();
		// ":00" jen k vyplnenemu datu - ulozena je jen hodina
		$l_od = ! empty ( $l_dovolena ['from'] ) ? $l_dovolena ['from'] . ':00' : '';
		$l_do = ! empty ( $l_dovolena ['to'] ) ? $l_dovolena ['to'] . ':00' : '';
		echo '<div class="panel dovolena"><div class="label">Dovolená</div>';
		echo '<input type="text" name="from" placeholder="od (prázdné = hned)" title="Např. 24.12.2026 10:00" value="', htmlspecialchars ( $l_od ), '">';
		echo '&nbsp;-&nbsp;';
		echo '<input type="text" name="to" placeholder="do dd.mm.rrrr hh:00" title="Např. 27.12.2026 15:00" value="', htmlspecialchars ( $l_do ), '">';
		echo '<input type="text" name="temp" placeholder="teplota °C" value="', htmlspecialchars ( ( string ) ($l_dovolena ['temp'] ?? '') ), '">';
		echo '<br>';
		echo '<input type="submit" name="dovolena" value="Uložit">';
		echo '<input type="submit" name="dovolenadel" value="Vymazat">';
		echo '</div>';
		break;

	// Planovani
	case 0 :
		echo '<div class="pokoje">';
		foreach ( $GLOBALS ['heating'] ['radiators'] as $l_idx => $l_radiator ) {
			echo '<input type="button" value="', htmlspecialchars ( $l_radiator ['name'] ), '" onclick="document.location.href=\'?radiator=', $l_idx, '\';">';
		}
		echo '<input type="button" value="Všechny" onclick="document.location.href=\'?radiator=-1\';">';
		echo '</div>';

		echo '<div class="radiatorconfig">';

		// Tydenni planovani?
		if ( $_SESSION ['radiator'] != - 1 ) {
			$l_radiator = $GLOBALS ['heating'] ['radiators'] [$_SESSION ['radiator']];
			echo '<div style="text-align:center;"><h1>', htmlspecialchars ( $l_radiator ['name'] ),"-", $l_radiator ['mac'] ,"-", $l_radiator ['bridge'] , '</h1></div>';
		}
		else {
			$l_radiator = array ();
		}
		// Pouzity profil vybranych radiatoru
		$l_jeden = ($_SESSION ['radiator'] != - 1);
		echo '<div class="panel setting profily"><div class="label">', $l_jeden ? 'Použitý profil' : 'Použité profily', '</div>';
		foreach ( $l_vybrane as $l_idx ) {
			$l_rad = $GLOBALS ['heating'] ['radiators'] [$l_idx] ?? array ();
			$l_nastaveny = ( string ) ($l_rad ['profil'] ['name'] ?? '');
			$l_od = ( string ) ($l_rad ['profil'] ['from'] ?? '');
			$l_do = ( string ) ($l_rad ['profil'] ['to'] ?? '');

			echo '<div class="radek"><label>', $l_jeden ? 'Profil' : htmlspecialchars ( $l_rad ['name'] ), '</label>';
			echo '<select name="aktivni[', $l_idx, ']"><option value="">vlastní nastavení</option>';
			foreach ( array_keys ( profily () ) as $l_name ) {
				echo '<option value="', htmlspecialchars ( $l_name ), '"', ($l_nastaveny === ( string ) $l_name) ? ' selected' : '', '>', htmlspecialchars ( $l_name ), '</option>';
			}
			echo '</select>';
			if ( $l_jeden ) {
				echo '<label>od</label><input type="text" name="profilfrom" placeholder="hned" title="Nepovinné, např. 23.12.2026 18 – celé hodiny, prázdné = hned" value="', ($l_od !== '') ? htmlspecialchars ( $l_od ) . ':00' : '', '">';
				echo '<label>do</label><input type="text" name="profilto" placeholder="trvale" title="Nepovinné, např. 30.12.2026 18 – celé hodiny, prázdné = trvale" value="', ($l_do !== '') ? htmlspecialchars ( $l_do ) . ':00' : '', '">';
				echo '<input type="submit" name="profilactivate" value="Nastavit">';
			}
			// Co prave plati
			if ( $l_nastaveny !== '' ) {
				if ( radiator_profil_active ( $l_rad ) !== null ) {
					echo '<span>platí ', ($l_do !== '') ? 'do ' . htmlspecialchars ( $l_do ) . ':00' : 'trvale', '</span>';
				}
				elseif ( $l_od !== '' && dovolena_time ( $l_od ) > time () ) {
					echo '<span>začne platit ', htmlspecialchars ( $l_od ), ':00', ($l_do !== '') ? ', do ' . htmlspecialchars ( $l_do ) . ':00' : '', '</span>';
				}
				else {
					echo '<span>už neplatí</span>';
				}
			}
			echo '</div>';
		}
		if ( ! $l_jeden ) {
			echo '<div class="radek"><input type="submit" name="profilactivate" value="Nastavit"></div>';
		}
		echo '</div>';

		// Formular nastaveni: vlastni nastaveni se vypise u radiatoru, sdileny profil az ve sprave profilu
		ob_start ();
		// Upravuje se sdileny profil - formular ukazuje jeho hodnoty
		if ( $_SESSION ['profil'] !== '' ) {
			$l_kde = profil_radiators ( $_SESSION ['profil'] );
			echo '<div style="text-align:center;">Upravujete sdílený profil <b>', htmlspecialchars ( $_SESSION ['profil'] ), '</b>',
				$l_kde ? ' – použitý u: ' . htmlspecialchars ( implode ( ', ', $l_kde ) ) : ' – zatím nikde nepoužitý', '</div>';
			$l_radiator = array_merge ( $l_radiator, profily () [$_SESSION ['profil']] );
		}

		if ( ! $l_prehled ) {
			if ( $_SESSION ['profil'] !== '' ) {
				// Teploty patri radiatorum, ne profilu - zobrazi se vlastni teploty vybranych radiatoru
				echo '<div style="text-align:center;">Profil obsahuje jen týdenní program – teploty jsou vlastní pro každý radiátor (nahoře u radiátoru).</div>';
			}
			else {
		?>
		<div class="panel setting teploty">
		<div class="label">Teploty</div>
		<div class="sloupec">
		<label>Nastavené</label> <input type="text" name="required"
			value="<?php echo radiator_required_target ( $l_radiator );?>"> <br> <label>Noční</label>
		<input type="text" name="night"
			value="<?php echo $l_radiator["night"];?>"> <br> <label>Denní</label>
		<input type="text" name="comfort"
			value="<?php echo $l_radiator["comfort"];?>"> <br> <label>Korekce</label>
		<input type="text" name="offset"
			value="<?php echo $l_radiator["offset"];?>">
		</div>
		<?php teploty_required_info ( $l_radiator );?>
	</div>
<?php
			}
		foreach ( $l_dny as $l_den => $l_denstring ) {
			echo '<div class="panel programator_den">';
			echo '<div class="label">', htmlspecialchars ( $l_denstring ), "</div>";
			$l_idx2 = - 1;
			foreach ( $l_radiator [$l_den] as $l_idx2 => $l_interval ) {
				echo '<input type="text" name="from', $l_den, $l_idx2, '" title="Čas se zaokrouhlí na 10 minut" value="', $l_interval ["from"], '">';
				echo '&nbsp;-&nbsp;';
				echo '<input type="text" name="to', $l_den, $l_idx2, '" title="Čas se zaokrouhlí na 10 minut" value="', $l_interval ["to"], '">';
				echo "<br>";
			}
			for ( $l_idx2 ++; $l_idx2 < 4; $l_idx2 ++ ) {
				echo '<input type="text" name="from', $l_den, $l_idx2, '" title="Čas se zaokrouhlí na 10 minut" value="">';
				echo '&nbsp;-&nbsp;';
				echo '<input type="text" name="to', $l_den, $l_idx2, '" title="Čas se zaokrouhlí na 10 minut" value="">';
				echo "<br>";
			}

			// kopirovani do dalsiho dne - jen ve formulari, ulozi se az tlacitkem Ulozit
			if ( $l_den !== 'nedele' ) {
				echo '<div style="text-align:center;"><input type="button" value=">>" title="Zkopírovat do dalšího dne (bez uložení)" onclick="kopirujDen(\'', $l_den, '\');"></div>';
			}

			echo '</div>';
		}

		echo '<div style="text-align:center;"><input type="submit" name="radiatorsettings" value="', ($_SESSION ['profil'] !== '') ? 'Uložit profil' : 'Uložit', '"></div>';
		}
		$l_editor = ob_get_clean ();

		if ( $_SESSION ['profil'] === '' ) {
			echo $l_editor;
		}
		else {
			// Pri uprave profilu zustanou u radiatoru videt jeho vlastni teploty
			foreach ( $l_vybrane as $l_idx ) {
				$l_rad = $GLOBALS ['heating'] ['radiators'] [$l_idx];
				echo '<div class="panel setting teploty"><div class="label">', $l_jeden ? 'Teploty' : 'Teploty – ' . htmlspecialchars ( $l_rad ['name'] ), '</div>';
				echo '<div class="sloupec">';
				foreach ( array ('required' => 'Nastavené', 'night' => 'Noční', 'comfort' => 'Denní', 'offset' => 'Korekce' ) as $l_definition => $l_popis ) {
					$l_hodnota = ($l_definition == 'required') ? radiator_required_target ( $l_rad ) : ($l_rad [$l_definition] ?? '');
					echo '<label>', $l_popis, '</label> <input type="text" name="teploty[', $l_idx, '][', $l_definition, ']" value="', htmlspecialchars ( ( string ) $l_hodnota ), '"> <br>';
				}
				echo '</div>';
				teploty_required_info ( $l_rad );
				echo '</div>';
			}
			echo '<div style="text-align:center;"><input type="submit" name="teplotysave" value="Uložit teploty">';
			if ( $l_jeden ) {
				echo ' <input type="button" value="Upravit vlastní nastavení radiátoru" onclick="document.location.href=\'?profil=\';">';
			}
			echo '</div>';
		}

		// Kopirovani do statnich radiatoru
		echo '<div class="pokoje">';
		foreach ( $GLOBALS ['heating'] ['radiators'] as $l_idx => $l_radiator ) {
			if ( $_SESSION ['radiator'] == - 1 || $_SESSION ['profil'] !== '' || $l_idx === $_SESSION ['radiator'] ) {
				continue;
			}
			echo '<input type="button" value="', htmlspecialchars ( $l_radiator ['name'] ), '" onclick="document.location.href=\'?radiatorcopy=', $l_idx, '\';">';
		}
		echo '</div>';

		echo '</div>';

		// Sprava sdilenych profilu - mimo nastaveni radiatoru
		echo '<div class="panel setting profily"><div class="label">Správa profilů</div>';
		echo '<div class="radek"><label>Upravit</label>';
		foreach ( array_keys ( profily () ) as $l_name ) {
			echo '<input type="button" value="', htmlspecialchars ( $l_name ), '" ', ($_SESSION ['profil'] === ( string ) $l_name) ? 'disabled' : '', ' onclick="document.location.href=\'?profil=', htmlspecialchars ( rawurlencode ( $l_name ) ), '\';">';
		}
		echo '</div>';
		echo '<div class="radek"><label>Nový profil</label><input type="text" name="profilname" placeholder="název" maxlength="40">';
		echo '<input type="submit" name="profilnew" value="Vytvořit jako kopii"></div>';
		if ( $_SESSION ['profil'] !== '' ) {
			echo '<div class="radek"><label>Smazat</label><input type="submit" name="profildel" value="Smazat profil ', htmlspecialchars ( $_SESSION ['profil'] ), '" onclick="return confirm(\'Opravdu smazat profil? Radiátory, které ho používají, se vrátí na vlastní nastavení.\');"></div>';
			echo $l_editor;
		}
		echo '</div>';

		break;
}

echo "</form>";

?>
<div>
<?php echo date(FORMAT_DATETIME), " => ", $GLOBALS['heating']['next'];?>
&nbsp;<a href="?refresh">obnovit</a>
	</div>
</body>
</html>
