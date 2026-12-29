<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Marker of every exception this package throws; catch it to handle any
 * cache failure. Each concrete exception also implements exactly one
 * kariricode/contract family, which the edge maps to a response.
 *
 *   8600  ReadFailedException                     Runtime        backend I/O
 *   8601  WriteFailedException                    Runtime        backend I/O
 *   8602  DeleteFailedException                   Runtime        backend I/O
 *   8603  FlushFailedException                    Runtime        backend I/O
 *   8604  SerializationFailedException            Runtime        payload
 *   8605  DecompressionFailedException            Runtime        payload
 *   8610  ConnectionException                     Runtime        unreachable backend
 *   8620  StoreNotFoundException                  Configuration  registry lookup
 *   8630  EmptyKeyException                       Configuration  key rules
 *   8631  ReservedCharacterException              Configuration  key rules
 *   8632  ReservedPrefixException                 Configuration  key rules
 *   8640  InvalidOptionException                  Configuration  options
 *   8641  ExtensionMissingException               Configuration  extensions
 *   8642  CredentialsRejectedException            Configuration  backend credentials
 *   8650  SimpleCacheInvalidArgumentException     Configuration  PSR-16 boundary
 *   8651  SimpleCacheException                    Runtime        PSR-16 boundary
 *   8652  CacheItemPoolInvalidArgumentException   Configuration  PSR-6 boundary
 *   8653  CacheItemPoolException                  Runtime        PSR-6 boundary
 *   8660-8699  reserved
 *
 * Each code has its own final class, whose private constructor fixes it
 * (`CODE`); ADR-017.
 *
 * Messages never echo keys, rejected values or store names (E-047): keys
 * routinely carry personal data, and messages reach logs.
 *
 * Ecosystem allocation: AsyncPrimitives 1000-1499 · EventLoop 2000-2499 ·
 * Async 3000-3049 · DependencyInjection 3100-3169 · Queue 4000-4099 ·
 * Template 7000-7099 · CircuitBreaker 7100-7199 · Authorization 7300-7499 ·
 * EventDispatcher 8100-8199 · Observability 8200-8249 · RateLimiter
 * 8300-8399 · Authenticator 8400-8599 · Cache 8600-8699 · I18n 9100-9199.
 *
 * ARFA 1.3 P5 (Continuous Observability): stable numeric codes.
 * Spec V4: exception marker (§8.4); families from kariricode/contract 2.11.
 *
 * Preconditions: none.
 * Thread-safety: stateless marker.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter());
 * $refused = false;
 * try {
 *     $cache->get("");
 * } catch (\KaririCode\Cache\Exception\CacheException $error) {
 *     $refused = $error->getCode() === 8630;
 * }
 * assert($refused);
 * ```
 *
 * References: ADR-013; SPEC-001 §11.
 *
 * @see https://www.php.net/manual/en/class.throwable.php
 *
 * @api
 */
interface CacheException extends ExceptionInterface {}
