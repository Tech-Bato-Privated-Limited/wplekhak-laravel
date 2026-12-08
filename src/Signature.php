<?php

namespace WPLekhak\Laravel;

/**
 * HMAC-SHA256 request signing shared by WPLekhak (sender) and this package.
 * signature = hex(HMAC_SHA256(secret, timestamp + "." + raw_body))
 */
final class Signature
{
    public const HEADER_TIMESTAMP = 'X-WPLekhak-Timestamp';

    public const HEADER_SIGNATURE = 'X-WPLekhak-Signature';

    /** Older senders (the "autowriter" receiver) used these names. */
    public const LEGACY_HEADERS = ['X-AW-Timestamp', 'X-AW-Signature'];

    public static function sign(string $secret, int $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function verify(string $secret, int $timestamp, string $body, string $signature, int $maxSkew = 300, ?int $now = null): bool
    {
        $now ??= time();

        if ($secret === '' || $signature === '' || abs($now - $timestamp) > $maxSkew) {
            return false;
        }

        return hash_equals(self::sign($secret, $timestamp, $body), $signature);
    }

    /** @return array<string, string> */
    public static function headers(string $secret, string $body, ?int $timestamp = null): array
    {
        $timestamp ??= time();

        return [
            self::HEADER_TIMESTAMP => (string) $timestamp,
            self::HEADER_SIGNATURE => self::sign($secret, $timestamp, $body),
        ];
    }
}
