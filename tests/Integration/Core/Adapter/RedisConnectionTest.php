<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Integration\Core\Adapter;

use KaririCode\Cache\Configuration\RedisConnection;
use KaririCode\Cache\Exception\ConnectionException;
use KaririCode\Cache\Exception\CredentialsRejectedException;
use KaririCode\Cache\Exception\ExtensionMissingException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A connection the server refuses fails at open(), including the refusals
 * phpredis reports with false: a database index the server does not have
 * must never fall back to database 0, and a rejected password is a
 * configuration fault, apart from an unreachable server (ADR-017).
 */
final class RedisConnectionTest extends TestCase
{
    private string $host;

    private int $port;

    protected function setUp(): void
    {
        $this->host = (string) (getenv('KARIRICODE_CACHE_REDIS_HOST') ?: '127.0.0.1');
        $this->port = (int) (getenv('KARIRICODE_CACHE_REDIS_PORT') ?: 6379);

        try {
            (new RedisConnection(host: $this->host, port: $this->port, timeout: 0.5))->open()->close();
        } catch (ConnectionException|ExtensionMissingException) {
            self::markTestSkipped('Redis not reachable');
        }
    }

    #[Group('security')]
    #[Test]
    #[Group('fail-closed')]
    public function aMissingDatabaseFailsInsteadOfUsingDatabaseZero(): void
    {
        try {
            (new RedisConnection(host: $this->host, port: $this->port, database: 999))->open();
            self::fail('database 999 must be refused');
        } catch (ConnectionException $e) {
            self::assertSame(ConnectionException::CODE, $e->getCode());
            self::assertInstanceOf(\RedisException::class, $e->getPrevious());
        }
    }

    #[Group('security')]
    #[Test]
    #[Group('fail-closed')]
    public function aRejectedPasswordIsAConfigurationFault(): void
    {
        try {
            (new RedisConnection(host: $this->host, port: $this->port, password: 'wrong-pw'))->open();
            self::fail('a rejected AUTH must fail the connection');
        } catch (CredentialsRejectedException $e) {
            self::assertSame('redis', $e->backend);
            self::assertStringNotContainsString('wrong-pw', $e->getMessage());
        }
    }

    #[Test]
    public function anExistingDatabaseIsSelected(): void
    {
        $redis = (new RedisConnection(host: $this->host, port: $this->port, database: 15))->open();

        self::assertSame(15, $redis->getDbNum());
        $redis->close();
    }
}
