<?php

declare(strict_types=1);

namespace Socly\Support;

/**
 * Ed25519 signature checks with a fail-closed guard.
 *
 * Add-on packages, licence manifests and the maintenance credential are signed with libsodium.
 * The bundled PHP of the stand-alone (desktop) edition ships without the sodium extension, so the
 * calls must answer "cannot verify" instead of dying with an undefined-function fatal error.
 */
final class Signature
{
    public static function available(): bool
    {
        return function_exists('sodium_crypto_sign_verify_detached')
            && defined('SODIUM_CRYPTO_SIGN_BYTES')
            && defined('SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES');
    }

    /** Detached signature check: false also when the runtime cannot verify (nothing is trusted). */
    public static function verify(string $signature, string $message, string $publicKey): bool
    {
        if ($signature === '' || $publicKey === '' || !self::available()) {
            return false;
        }
        try {
            return sodium_crypto_sign_verify_detached($signature, $message, $publicKey);
        } catch (\SodiumException) {
            return false;
        } catch (\Throwable) {
            return false;
        }
    }
}
