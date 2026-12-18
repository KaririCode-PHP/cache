<?php

declare(strict_types=1);

namespace KaririCode\Cache\Core\Key;

use KaririCode\Cache\Exception\EmptyKeyException;
use KaririCode\Cache\Exception\ReservedCharacterException;

/**
 * Checks a cache key against the rules every entry point shares: a key is
 * not empty and holds none of the characters the native API reserves, or,
 * at the PSR-6 and PSR-16 bridges, none of the characters those standards
 * reserve.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): one key rule for the native API and
 * the PSR-6 and PSR-16 bridges.
 * Spec V4: failures built where they are found (§8.4, E-074).
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *     KeyValidator::check('user:42', psrStrict: true); // throws ReservedCharacterException::ofPsrSet()
 *
 * References: ADR-017; PSR-6 and PSR-16 (key rules); Specification 4.8.1
 * §8.4.
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @internal
 */
final class KeyValidator
{
    /**
     * @param bool $psrStrict Also reject ':' (the PSR-6 and PSR-16 reserved set).
     *
     * @throws EmptyKeyException when the key is empty
     * @throws ReservedCharacterException when the key holds a reserved character
     */
    public static function check(string $key, bool $psrStrict = false): void
    {
        if ('' === $key) {
            throw EmptyKeyException::rejected();
        }

        if (strpbrk($key, $psrStrict ? ReservedCharacterException::PSR_RESERVED : ReservedCharacterException::NATIVE_RESERVED) !== false) {
            throw $psrStrict ? ReservedCharacterException::ofPsrSet() : ReservedCharacterException::ofNativeSet();
        }
    }
}
