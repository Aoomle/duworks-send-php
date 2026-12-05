<?php

declare(strict_types=1);

namespace DuWorks\Send;

final class Webhook
{
    /**
     * Check a webhook really came from DuSend. $header is the DuWorks-Signature header
     * ("t=<unix>,v1=<hex>"), $rawBody the body exactly as received.
     */
    public static function verify(?string $header, string $rawBody, string $secret, int $toleranceSeconds = 300, ?int $now = null): bool
    {
        if ($header === null || $header === '' || $secret === '') {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $piece) {
            $i = strpos($piece, '=');
            if ($i !== false) {
                $parts[trim(substr($piece, 0, $i))] = trim(substr($piece, $i + 1));
            }
        }
        if (!isset($parts['t'], $parts['v1']) || !ctype_digit($parts['t'])) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $parts['t']) > $toleranceSeconds) {
            return false;
        }
        $want = hash_hmac('sha256', $parts['t'] . '.' . $rawBody, $secret);
        return hash_equals($want, $parts['v1']);
    }
}
