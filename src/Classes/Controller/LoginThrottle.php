<?php

namespace Src\Classes\Controller;

use MaxBrennemann\PhpUtilities\DBAccess;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;

/**
 * Brute-force protection for credential checks (login, auto login, access tokens).
 * Failures are counted per account (user, device) and per client IP within a sliding window.
 * The IP is taken from REMOTE_ADDR only; behind the reverse proxy nginx resolves it via
 * set_real_ip_from, forwarding headers are never read here.
 */
class LoginThrottle
{
    private const WINDOW_SECONDS = 900;
    private const MAX_FAILURES_ACCOUNT = 5;
    /* higher than per account, since several users can share one IP (office NAT) */
    private const MAX_FAILURES_IP = 20;

    /**
     * Responds with 429 and exits if the account or the client IP has too many recent failures.
     */
    public static function check(string $scope, ?string $account = null): void
    {
        $since = date("Y-m-d H:i:s", time() - self::WINDOW_SECONDS);

        $blocked = self::countFailures(self::key($scope, "ip", self::getIp()), $since) >= self::MAX_FAILURES_IP;
        if (!$blocked && $account !== null) {
            $blocked = self::countFailures(self::key($scope, "account", $account), $since) >= self::MAX_FAILURES_ACCOUNT;
        }

        if ($blocked) {
            header("Retry-After: " . self::WINDOW_SECONDS);
            JSONResponseHandler::throwError(429, [
                "status" => "error",
                "message" => "too many failed attempts, try again later",
            ]);
        }
    }

    public static function registerFailure(string $scope, ?string $account = null): void
    {
        $keys = [self::key($scope, "ip", self::getIp())];
        if ($account !== null) {
            $keys[] = self::key($scope, "account", $account);
        }

        $now = date("Y-m-d H:i:s");
        foreach ($keys as $key) {
            DBAccess::insertQuery("INSERT INTO login_attempts (`attempt_key`, `attempted_at`) VALUES (:attemptKey, :attemptedAt);", [
                "attemptKey" => $key,
                "attemptedAt" => $now,
            ]);
        }

        DBAccess::deleteQuery("DELETE FROM login_attempts WHERE attempted_at < :since;", [
            "since" => date("Y-m-d H:i:s", time() - self::WINDOW_SECONDS),
        ]);
    }

    /**
     * Resets the account counter after a successful login; the IP counter is kept on purpose,
     * otherwise a valid account could be used to reset the IP limit.
     */
    public static function clear(string $scope, string $account): void
    {
        DBAccess::deleteQuery("DELETE FROM login_attempts WHERE attempt_key = :attemptKey;", [
            "attemptKey" => self::key($scope, "account", $account),
        ]);
    }

    private static function countFailures(string $key, string $since): int
    {
        $data = DBAccess::selectQuery("SELECT COUNT(*) AS failures FROM login_attempts WHERE attempt_key = :attemptKey AND attempted_at >= :since;", [
            "attemptKey" => $key,
            "since" => $since,
        ]);

        return (int) ($data[0]["failures"] ?? 0);
    }

    private static function key(string $scope, string $type, string $value): string
    {
        return hash("sha256", "$scope|$type|" . mb_strtolower(trim($value)));
    }

    private static function getIp(): string
    {
        return (string) ($_SERVER["REMOTE_ADDR"] ?? "");
    }
}
