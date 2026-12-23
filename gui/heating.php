<?php
header ( "Cache-Control: private, max-age=0, no-store, no-cache, must-revalidate, post-check=0, pre-check=0", true );
header ( "Pragma: no-cache,no-store", true );
header ( "Expires: -1", true );

chdir ( dirname ( __FILE__ ) . '/..' );

$l_day = mktime ( 0, 0, 0 );

require_once 'config.php';
require_once 'inc/radiator.php';
require_once 'inc/cometblue.php';
require_once 'inc/bridge.php';

session_start ();

radiators_load ();

// Centralni nocni rezim pro vsechny radiatory
if ( isset( $_POST[ 'nocni' ] ) ) {
    if ( nocni_rezim_set ( $_POST[ 'nocni' ] === '1' ) ) {
        radiators_save ();
        touch ( fastfile );
    }
    else {
        semup ();
    }
    // Presmerovani, aby obnoveni stranky neprepnulo rezim znovu
    header ( 'Location: heating.php' );
    exit();
}

// V nocnim rezimu nelze jednotlivy radiator zapnout
if ( isset( $_REQUEST[ 'changestate' ] ) && !(nocni_rezim () && !empty( $_REQUEST[ 'newstate' ] )) ) {
    $l_radiator = &$GLOBALS[ 'heating' ][ 'radiators' ][ $_REQUEST[ 'changestate' ] ];
    // Zhasnuty plamen = zapnout (denni teplota), horici = vypnout (nocni), vcetne pripadneho aktivniho profilu.
    // Jen pozadavek (required_new): smer, topeni i statistiku urci regulator az podle teploty potvrzene hlavici.
    // Zapnuty plamen drzi hlavici v MANUAL do nejblizsiho vypnuti podle programu (viz radiator_flame_end).
    // Zruseni rucniho plamene = zpet do AUTO s teplotou podle programu (jako pri jeho konci, radiator_flame_update),
    // takze kdyz program prave topi, topi se dal. Nocni teplotu nastavi jen vypnuti topeni bez plamene.
    // Bez plamene s cekajici zmenou (required_new) kliknuti tu zmenu zrusi - hlavici se znovu posle potvrzena teplota.
    // V nocnim rezimu ne, tam je cekajici zmena nocni teplota z rezimu.
    $l_rucni = radiator_flame_active ( $l_radiator );
    $l_zrusit = !$l_rucni && isset( $l_radiator[ 'required_new' ] ) && !nocni_rezim ();
    $l_radiator[ 'flame_until' ] = null;
    $l_effective = radiator_effective ( $l_radiator );
    if ( $l_zrusit ) {
        $l_radiator[ 'required_new' ] = null;
        $l_radiator[ 'required_sent' ] = null;
    }
    elseif ( !empty( $_REQUEST[ 'newstate' ] ) ) {
        radiator_required_request ( $l_radiator, $l_effective[ 'comfort' ] );
        $l_radiator[ 'flame_until' ] = date ( FORMAT_DATETIME, radiator_flame_end ( $l_radiator ) );
    }
    elseif ( $l_rucni ) {
        radiator_required_request ( $l_radiator, radiator_required_by_schedule ( $l_effective ) );
    }
    else {
        radiator_required_request ( $l_radiator, $l_effective[ 'night' ] );
    }
    // I beze zmeny teploty se meni rezim hlavice (MANUAL/AUTO)
    $l_radiator[ 'conf' ] = 'modified';
    unset( $l_radiator );
    radiators_save ();
    touch ( fastfile );
}
else {
    semup ();
}

// Okamzite zpracovani: fastfile prerusi cekani daemonu a ten hned projde cely ridici cyklus.
// Po dokonceni cyklu daemon fastfile smaze - na to se ceka (nejdele 20 s), pak se stranka nacte znovu.
// Sesbirani dat: MQTT "now" - bridge klienti hned nactou data z hlavic, dorazi postupne.
// Primo z GUI; kdyz PHP webu nema rozsireni mosquitto nebo bridge.json, posle ho daemon
// (uvidi nowfile, publikuje "now" a soubor smaze - ceka se jen na prevzeti, nejdele 5 s).
if ( isset( $_REQUEST[ 'sesbirat' ] ) ) {
    if ( ! bridge_publish_once ( 'now', '' ) ) {
        touch ( nowfile );
        for ( $l_i = 0; $l_i < 5 && file_exists ( nowfile ); $l_i++ ) {
            sleep ( 1 );
        }
    }
    header ( 'Location: heating.php' );
    exit();
}

if ( isset( $_REQUEST[ 'zpracovat' ] ) ) {
    touch ( fastfile );
    for ( $l_i = 0; $l_i < 20 && file_exists ( fastfile ); $l_i++ ) {
        sleep ( 1 );
    }
    // Presmerovani, aby obnoveni stranky nespustilo zpracovani znovu
    header ( 'Location: heating.php' );
    exit();
}

if ( isset ( $_REQUEST [ 'changemode' ] ) ) {
    $_SESSION[ 'viewmode' ][ 'radiator' ][ $_REQUEST [ 'changemode' ] ] = $_REQUEST[ 'newmode' ];
}

?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta charset="utf-8">
    <link rel="stylesheet" type="text/css" href="heating.css?v=<?php echo @filemtime ( __DIR__ . '/heating.css' ); ?>"/>
    <meta http-equiv="refresh"
          content="<?php

          echo strtotime ( $GLOBALS[ 'heating' ][ 'next' ] ) - time () + 10;
          ?>; url=heating.php">

</head>
<body class="heatinginfo">
<?php
// KOTEL
foreach ( $GLOBALS[ 'heating' ][ 'sources' ] as $l_idx => $l_source ) {
    ?>
    <div class="panel source">
        <div class="label"><?php

            echo htmlspecialchars ( $l_source[ 'name' ] ) ?></div>
        <img class="heating"
             src="<?php

             echo ($l_source[ 'state' ]) ? 'heating.png' : 'noheating.png';
             ?>"
             title="topeni">
        <!-- Napajene radiatory -->
        <div class="for">
            <?php
            foreach ( $l_source[ 'for' ] as $l_for ) {
                echo htmlspecialchars ( $GLOBALS[ 'heating' ][ 'radiators' ][ $l_for ][ 'name' ] ), "<br>";
            }
            ?>
        </div>
        <?php
        // Vypocteni aktualne beziciho casu
        $l_cas = ($l_source[ 'runningfrom' ] != null) ? intval ( (time () - strtotime ( $l_source[ 'runningfrom' ] )) / 60 ) : 0;
        ?>
        <!-- Delka behu zdroje -->
        <div class="runningtime"><?php

            echo $l_source[ 'runningfrom' ];
            ?><br><?php

            if ( $l_cas ) {
                echo $l_cas, "&nbsp;min";
            }
            ?><br>
            <?php
            printf ( "%d&nbsp;min", floatval ( ($l_source[ 'statistic' ][ 'day' ][ $l_day ] + $l_cas) ) );
            ?><br>
            <?php

            printf ( "%.1f&nbsp;hod", floatval ( ($l_source[ 'statistic' ][ 'summary' ] + $l_cas) / 60 ) );
            ?></div>
    </div>
    <?php
}
// RADIATORY
foreach ( $GLOBALS[ 'heating' ][ 'radiators' ] as $l_idx => $l_radiator ) {
    ?>
    <div
            class="panel radiator <?php echo $l_radiator[ 'control' ][ 'direction' ] ? "heating" : "cooling"; ?>">
        <div class="label"><?php echo htmlspecialchars ( $l_radiator[ 'name' ] ) ?></div>
        <?php if ( ($l_profil = radiator_profil_active ( $l_radiator )) !== null ) { ?>
            <div class="profil"
                 title="Aktivní profil<?php echo (($l_radiator[ 'profil' ][ 'to' ] ?? '') !== '') ? ' do ' . htmlspecialchars ( $l_radiator[ 'profil' ][ 'to' ] ) . ':00' : ''; ?>"><?php echo htmlspecialchars ( $l_profil ); ?></div>
        <?php } ?>
        <?php
        // Bezici rucni plamen jde vzdy vypnout, i kdyz radiator zrovna netopi (ceka na potvrzeni nebo je teplota dosazena)
        $l_plamen = radiator_flame_active ( $l_radiator );
        // Cekajici zmenu (mimo plamen a nocni rezim) kliknuti zrusi - stejna podminka jako pri zpracovani changestate
        $l_zrusit = !$l_plamen && isset( $l_radiator[ 'required_new' ] ) && !nocni_rezim ();
        $l_zapnout = !$l_plamen && !$l_zrusit && !$l_radiator[ 'control' ][ 'heating' ];
        if ( $l_plamen ) {
            $l_title = 'Ručně do ' . date ( 'H:i', strtotime ( $l_radiator[ 'flame_until' ] ) ) . ' – kliknutím zpět podle programu';
        }
        elseif ( $l_zrusit ) {
            $l_title = 'Čeká změna na ' . $l_radiator[ 'required_new' ] . ' °C – kliknutím zrušit';
        }
        else {
            $l_title = $l_zapnout ? 'Zapnout denní teplotu' : 'Vypnout – noční teplota';
        }
        ?>
        <img class="heating"
             src="<?php echo ($l_radiator[ 'control' ][ "heating" ]) ? 'heating.png' : 'noheating.png'; ?>"
             title="<?php echo htmlspecialchars ( $l_title ); ?>"
             onclick="document.location.href='?changestate=<?php echo $l_idx; ?>&newstate=<?php echo $l_zapnout ? 1 : 0; ?>';">
        <span class="aktualni"><?php printf ( "%.1f", $l_radiator[ "current" ] ); ?></span>
        <?php if ( radiator_flame_active ( $l_radiator ) ) { ?>
            <div class="profil" title="Hlavice v MANUAL na denní teplotě, pak zpět podle programu">ručně
                do <?php echo date ( 'H:i', strtotime ( $l_radiator[ 'flame_until' ] ) ); ?></div>
        <?php } ?>
        <?php if ( radiator_lowbattery ( $l_radiator ) ) { ?>
            <?php $l_procenta = (is_numeric ( $l_radiator[ 'battery' ] ?? null ) && $l_radiator[ 'battery' ] <= 100) ? intval ( $l_radiator[ 'battery' ] ) . '&nbsp;%' : ''; ?>
            <div class="baterie" title="Slabá baterie v hlavici – vyměnit baterie">
                &#x1FAAB;<?php echo $l_procenta !== '' ? '&nbsp;' . $l_procenta : ''; ?></div>
        <?php } ?>

        <?php if ( $_SESSION[ 'viewmode' ][ 'radiator' ][ $l_idx ] ) {
            $l_day = mktime ( 0, 0, 0 );
            $l_cas = ($l_radiator[ 'control' ] [ 'runningfrom' ] != null) ? intval ( (time () - strtotime ( $l_radiator [ 'control' ][ 'runningfrom' ] )) / 60 ) : 0;
            echo '<span class="required"';
            echo 'onclick="document.location.href=\'?changemode=', $l_idx, '&newmode=0\';"';
            echo ' >';
            printf ( "%.1f&nbsp;min", floatval ( ($l_radiator [ 'statistic' ][ 'day' ][ $l_day ] + $l_cas) ) );
            echo '&nbsp;,&nbsp;';
            printf ( "%.1f&nbsp;hod", floatval ( ($l_radiator [ 'statistic' ][ 'summary' ] + $l_cas) / 60 ) );
            echo '</span>';
        }
        else { ?>
            <span class="required"
                  onclick="document.location.href='?changemode=<?php echo $l_idx; ?>&newmode=1';"><?php printf ( "%s", $l_radiator[ "required" ] ); ?><?php if ( isset( $l_radiator[ 'required_new' ] ) ) { ?>&nbsp;&rarr;&nbsp;
                    <span title="Čeká na odeslání do hlavice"><?php printf ( "%s", $l_radiator[ 'required_new' ] ); ?></span><?php } ?> °C</span>
        <?php } ?>

    </div>
    <?php
}

?>
<!-- Centralni nocni rezim - dlazdice, kliknuti prepne -->
<form action="heating.php" method="post" class="panel nocni<?php echo nocni_rezim () ? ' zapnuto' : ''; ?>">
    <div class="label">Noční režim</div>
    <button type="submit" name="nocni" value="<?php echo nocni_rezim () ? 0 : 1; ?>"
            title="<?php echo nocni_rezim () ? 'Noční režim zapnutý – kliknutím vypnout, radiátory zpět podle programu' : 'Noční režim vypnutý – kliknutím zapnout, všechny radiátory na noční teplotu'; ?>"></button>
</form>
<div>
    <?php

    echo date ( FORMAT_DATETIME ), " => ", $GLOBALS[ 'heating' ][ 'next' ];
    ?>
    &nbsp;<a href="heating.php">Obnovit</a>
    &nbsp;<a href="?zpracovat" title="Spustit hned řídicí cyklus (čekání až 20 s)">Zpracovat</a>
    &nbsp;<a href="?sesbirat" title="Hned načíst data ze všech hlavic (MQTT now)">Sesbírat data</a>
</div>
</body>
</html>
