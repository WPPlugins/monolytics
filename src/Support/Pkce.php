<?php

namespace MonolyticsWordPress\Support;

final class Pkce
{
    public static function createState()
    {
        return self::base64UrlEncode(random_bytes(18));
    }

    public static function createVerifier()
    {
        return self::base64UrlEncode(random_bytes(48));
    }

    public static function createChallenge($verifier)
    {
        return self::base64UrlEncode(hash('sha256', (string) $verifier, true));
    }

    public static function createPair()
    {
        $verifier = self::createVerifier();

        return array(
            'state' => self::createState(),
            'verifier' => $verifier,
            'challenge' => self::createChallenge($verifier),
        );
    }

    public static function base64UrlEncode($binary)
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
}
