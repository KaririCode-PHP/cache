<?php

declare(strict_types=1);

namespace KaririCode\Cache\Configuration;

use KaririCode\Cache\Exception\ConnectionException;
use KaririCode\Cache\Exception\CredentialsRejectedException;
use KaririCode\Cache\Exception\ExtensionMissingException;
use KaririCode\Cache\Exception\InvalidOptionException;

/**
 * Settings of one Redis server and the only place that opens a client
 * with them.
 *
 * Groups what used to be six scalar parameters of RedisAdapter (Spec V4
 * §13: at most four parameters per method). The password is private and
 * only open() reads it; #[\SensitiveParameter] keeps it out of stack
 * traces. Options are validated at construction.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): Redis settings stay at the edge.
 * Spec V4: configuration value (final readonly class) with one behaviour.
 *
 * Preconditions: non-empty host; port 0..65535 (0 for Unix sockets); database >= 0; finite timeouts >= 0.
 * Thread-safety: immutable; every open() returns a new client.
 *
 * Side effects: open() connects, authenticates and selects the database.
 *
 * Example:
 * ```php
 * $connection = new \KaririCode\Cache\Configuration\RedisConnection(host: "127.0.0.1", port: 6380);
 * assert($connection->port === 6380); // no network operation
 * ```
 *
 * References: ADR-013; SPEC-001 §7.
 *
 * @see https://github.com/phpredis/phpredis#connect-open
 *
 * @api
 */
final readonly class RedisConnection
{
    /**
     * @param float $timeout     Connect timeout in seconds; 0 = PHP default.
     * @param float $readTimeout Read timeout in seconds; 0 = PHP default.
     */
    public function __construct(
        public string $host = '127.0.0.1',
        public int $port = 6379,
        public int $database = 0,
        #[\SensitiveParameter]
        private ?string $password = null,
        public float $timeout = 2.0,
        public float $readTimeout = 2.0,
    ) {
        if ('' === $host) {
            throw InvalidOptionException::empty('host');
        }

        if ($port < 0 || $port > 65535) {
            throw InvalidOptionException::outsideRange(option: 'port', minimum: 0, maximum: 65535);
        }

        if ($database < 0) {
            throw InvalidOptionException::belowMinimum(option: 'database', minimum: 0);
        }

        foreach (['timeout' => $timeout, 'readTimeout' => $readTimeout] as $option => $seconds) {
            if (!is_finite($seconds) || $seconds < 0.0) {
                throw InvalidOptionException::notFiniteOrNegative($option);
            }
        }
    }

    /** @return array<string, mixed> what var_dump() and print_r() show: every setting, the password masked */
    public function __debugInfo(): array
    {
        return [
            'host' => $this->host,
            'port' => $this->port,
            'database' => $this->database,
            'password' => $this->password === null ? null : '********',
            'timeout' => $this->timeout,
            'readTimeout' => $this->readTimeout,
        ];
    }

    /**
     * Connect, authenticate, select the database and enable SCAN_RETRY.
     *
     * @throws ExtensionMissingException without ext-redis
     * @throws CredentialsRejectedException when the server rejects the password (a configuration fault)
     * @throws ConnectionException when the server cannot be reached or refuses the database
     */
    public function open(): \Redis
    {
        if (!extension_loaded('redis')) {
            throw ExtensionMissingException::notLoaded('redis');
        }

        $redis = new \Redis();

        try {
            $redis->connect(host: $this->host, port: $this->port, timeout: $this->timeout, persistent_id: null, retry_interval: 0, read_timeout: $this->readTimeout);
        } catch (\RedisException $e) {
            throw ConnectionException::toBackend('redis', $e);
        }

        if (null !== $this->password) {
            $this->authenticate($redis, $this->password);
        }

        try {
            // phpredis answers some refusals with false instead of throwing:
            // a rejected SELECT would otherwise leave the connection on database 0.
            if (0 !== $this->database && true !== $redis->select($this->database)) {
                throw new \RedisException((string) $redis->getLastError());
            }

            // Without SCAN_RETRY, SCAN may return an empty page before the end
            // of the iteration; 4.0 stopped there and flushed nothing.
            $redis->setOption(\Redis::OPT_SCAN, \Redis::SCAN_RETRY);
        } catch (\RedisException $e) {
            throw ConnectionException::toBackend('redis', $e);
        }

        return $redis;
    }

    /**
     * AUTH, telling a rejected password from a lost connection: the server
     * answers a rejection with an error reply (WRONGPASS, NOAUTH, ERR…), or
     * phpredis returns false, while a transport failure has no error code.
     *
     * @throws CredentialsRejectedException when the server rejects the password
     * @throws ConnectionException when the connection fails during AUTH
     */
    private function authenticate(\Redis $redis, #[\SensitiveParameter] string $password): void
    {
        try {
            $accepted = true === $redis->auth($password);
        } catch (\RedisException $e) {
            throw 1 === preg_match('/^[A-Z]+ /', $e->getMessage())
                ? CredentialsRejectedException::byBackend('redis', $e)
                : ConnectionException::toBackend('redis', $e);
        }

        if (!$accepted) {
            throw CredentialsRejectedException::byBackend('redis');
        }
    }
}
