<?php
define("testing",false);

define("INTERVAL", (testing) ? 1 : 10);
define("PIN", "0 0 0 0");
define("BATTERY_LIMIT", 10);
define("HEATING_TIMEOUT", 15 * 60);
// Plamen v GUI: denni teplota v MANUAL do nejblizsiho vypnuti podle programu ten den; kdyz uz zadne neni,
// do FLAME_LIMIT; zapnuto po FLAME_LIMIT => na FLAME_LATE sekund
define("FLAME_LIMIT", "21:00");
define("FLAME_LATE", 60 * 60);
define("delaydisplay", 2);

date_default_timezone_set("Europe/Prague");

// Ceske prostredi - jen LC_TIME. LC_NUMERIC vynutime "C", jinak by printf("%f") psal desetinnou carku
// (nektere buildy PHP, napr. Remi php82/php85, prebiraji pri startu locale ze systemu vcetne LC_NUMERIC)
setlocale(LC_TIME, "cs_CZ.UTF-8", "cs_CZ.utf8", "cs_CZ");
setlocale(LC_NUMERIC, "C");

// Format data a casu pro ukladani i zobrazeni (cte se zpet pres strtotime, proto 4mistny rok)
define("FORMAT_DATETIME", "d.m.Y H:i:s");
// Format zacatku/konce dovolene - hlavice Comet Blue pracuje s celymi hodinami
define("FORMAT_DOVOLENA", "d.m.Y H");

$GLOBALS['logs'] = realpath(dirname(__FILE__)) . "/state/";

// Soubory sdilene GUI a daemonem patri do state/, ne do /tmp: php-fpm a httpd maji PrivateTmp=yes,
// takze web by je zapsal do sveho soukromeho /tmp, ktery daemon nevidi.
// fastfile - GUI jim prerusi cekani daemonu (okamzite zpracovani)
define("fastfile", $GLOBALS['logs'] . "heatingfast");
// nowfile - GUI jim pozada daemon o publikovani MQTT "now" (bridge klienti hned nactou data z hlavic),
// kdyz PHP webu nema rozsireni mosquitto nebo bridge.json
define("nowfile", $GLOBALS['logs'] . "heatingnow");
// Soubor, ze ktereho se pocita klic semaforu (ftok) - musi to byt stejny soubor pro GUI i daemon
define("semfile", $GLOBALS['logs'] . "heating.sem");
