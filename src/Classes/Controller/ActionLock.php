<?php

namespace Src\Classes\Controller;

use MaxBrennemann\PhpUtilities\DBAccess;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;

/**
 * Schutz gegen doppelt ausgeführte Aktionen (Doppelklick, zwei Tabs, Wiederholung nach Timeout).
 *
 * Nutzt einen MariaDB-Named-Lock: Läuft dieselbe Aktion gerade schon, antwortet ein zweiter Request
 * sofort mit 409, statt die Aktion parallel ein zweites Mal auszuführen. Die Statusprüfungen der
 * Aktionen greifen dadurch zuverlässig, weil sie nicht mehr gleichzeitig laufen können.
 *
 * Der Lock hängt an der DB-Verbindung und wird spätestens mit dem Ende des Requests freigegeben,
 * ein explizites Freigeben ist nicht nötig (auch nicht nach throwError()).
 */
class ActionLock
{
    /** MariaDB begrenzt Lock-Namen auf 64 Zeichen */
    private const MAX_NAME_LENGTH = 64;

    public static function acquireOrFail(string $action, int|string $id): void
    {
        $name = substr($_ENV["DB_DATABASE"] . ":$action:$id", 0, self::MAX_NAME_LENGTH);
        $result = DBAccess::selectQuery("SELECT GET_LOCK(:name, 0) AS acquired", [
            "name" => $name,
        ]);

        if ((int) ($result[0]["acquired"] ?? 0) !== 1) {
            JSONResponseHandler::throwError(409, "Diese Aktion wird gerade schon ausgeführt. Bitte kurz warten und die Seite neu laden.");
        }
    }
}
