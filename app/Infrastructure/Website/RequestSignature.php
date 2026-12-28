<?php

namespace App\Infrastructure\Website;

/**
 * Signs what this app and the website say to each other, both ways:
 *
 *     X-Kudos-Signature: t=<unix time>,v1=<hmac sha256 of "t.METHOD.path?query.sha256(body)">
 *
 * The path is signed with the body, so a signature can't be reused on another endpoint.
 * The website has the same class (App\Domains\Does\Support\RequestSignature).
 */
final class RequestSignature
{
    public const HEADER = 'X-Kudos-Signature';

    public static function sign(string $method, string $target, string $body, string $secret, ?int $time = null): string
    {
        $time ??= time();

        return "t={$time},v1=".hash_hmac('sha256', implode('.', [$time, strtoupper($method), $target, hash('sha256', $body)]), $secret);
    }

    public static function valid(string $header, string $method, string $target, string $body, string $secret, int $tolerance = 300): bool
    {
        if ($secret === '' || preg_match('/^t=(\d{1,12}),v1=[0-9a-f]{64}$/', $header, $match) !== 1) {
            return false;
        }

        $time = (int) $match[1];

        return abs(time() - $time) <= $tolerance
            && hash_equals(self::sign($method, $target, $body, $secret, $time), $header);
    }
}
