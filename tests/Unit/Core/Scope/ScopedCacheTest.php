<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Scope;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Exception\EmptyKeyException;
use KaririCode\Cache\Exception\InvalidOptionException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ScopedCacheTest extends TestCase
{
    #[Test]
    public function scopesIsolateKeysOverOneBackend(): void
    {
        $cache = new Cache(new ArrayAdapter());
        $tenantA = $cache->withScope('tenant:a');
        $tenantB = $cache->withScope('tenant:b');

        $tenantA->set('config', 'A');
        $tenantB->set('config', 'B');

        self::assertSame('A', $tenantA->get('config'));
        self::assertSame('B', $tenantB->get('config'));
        self::assertSame('A', $cache->get('8:tenant:a::config'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function twoScopesShareNoKeyWhateverTheirNamesAre(): void
    {
        $cache = new Cache(new ArrayAdapter());
        $names = ['acme', 'acme:eu', 'eu', '4:acme', '4', 'acme:eu:4'];
        $scopes = ['none' => $cache];

        foreach ($names as $outer) {
            $scopes[$outer] = $cache->withScope($outer);

            foreach ($names as $inner) {
                $scopes["{$outer} > {$inner}"] = $cache->withScope($outer)->withScope($inner);
            }
        }

        unset($scopes['none']);

        foreach ($scopes as $name => $scope) {
            foreach (['plan', ':plan', 'eu:plan', 'eu:4:plan', '2:eu:plan', '2:eu::plan'] as $key) {
                self::assertNull($scope->get($key), "{$name} sees a key of another scope");
                $scope->set($key, [$name, $key]);
            }
        }

        self::assertSame(['acme', 'eu:plan'], $scopes['acme']->get('eu:plan'));
        self::assertSame(['acme > eu', 'plan'], $scopes['acme > eu']->get('plan'));
    }

    #[Test]
    public function nestedScopesAndBatchOperations(): void
    {
        $cache = new Cache(new ArrayAdapter());
        $users = $cache->withScope('tenant:1')->withScope('users');

        $users->setMultiple(['1' => 'ana', '2' => 'bia']);

        self::assertSame('ana', $cache->get('8:tenant:1:5:users::1'));
        self::assertSame(['1' => 'ana', '2' => 'bia'], $users->getMultiple(['1', '2']));
        self::assertTrue($users->deleteMultiple(['1', '2']));
        self::assertFalse($users->has('1'));
    }

    #[Test]
    public function rememberAndRememberStaleAreScoped(): void
    {
        $cache = new Cache(new ArrayAdapter());
        $scoped = $cache->withScope('s');

        self::assertSame(1, $scoped->remember('k', static fn(): int => 1, 60));
        self::assertSame(2, $scoped->rememberStale('stale', static fn(): int => 2, 10, 60));
        self::assertSame(1, $cache->get('1:s::k'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function invalidScopesAreRejected(): void
    {
        $cache = new Cache(new ArrayAdapter());

        foreach (['', 'a{b}'] as $scope) {
            try {
                $cache->withScope($scope);
                self::fail("scope '{$scope}' accepted");
            } catch (InvalidOptionException $e) {
                self::assertSame(InvalidOptionException::CODE, $e->getCode());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function keysAreValidatedBeforePrefixing(): void
    {
        $this->expectException(EmptyKeyException::class);

        (new Cache(new ArrayAdapter()))->withScope('s')->get('');
    }
}
