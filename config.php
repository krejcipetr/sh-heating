<?php
define("testing", true);

define("INTERVAL", (testing) ? 1 : 10);
define("PIN", "0 0 0 0");
define("BATTERY_LIMIT", 10);
define("HEATING_TIMEOUT", 15 * 60);
define("fastfile", "/tmp/heatingfast");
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

