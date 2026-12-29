<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Conformance;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Enforces the measurable rules of the KaririCode Specification V4.3.3:
 * §30 named arguments, §18 banned names, §29.2 magic methods and mutable
 * static state. The §13 budgets are `composer complexity` (kcode complexity).
 *
 * Interpretation recorded in CONTRIBUTING: constructors of classes in
 * ValueObject/ and Configuration/ are exempt from the four-parameter
 * budget, because those classes are the parameter objects the rule asks for.
 */
final class CodeBudgetConformanceTest extends TestCase
{
    /** Magic methods allowed besides __construct, with the reason. */
    private const array ALLOWED_MAGIC = [
        'CacheEntry::__unserialize' => 'a stored envelope without one of its properties must be refused, by every serializer',
        'TaggedEntry::__unserialize' => 'the same, for tagged entries',
        'CacheItemPool::__destruct' => 'PSR-6: deferred items must eventually be persisted',
        'RedisConnection::__debugInfo' => 'dumps mask the password, as the connection values of kariricode/database, orm and nosql do',
    ];

    /** @var list<array{file: string, class: Node\Stmt\ClassLike}>|null */
    private static ?array $classes = null;

    #[Test]
    public function noBannedTypeNames(): void
    {
        foreach (self::classes() as ['file' => $file, 'class' => $class]) {
            $name = (string) $class->name;

            self::assertDoesNotMatchRegularExpression('/(Manager|Helper|Utils?|Factory)$/', $name, "{$file}: §18 bans vague names and factories that only wrap new");

            if ($class instanceof Node\Stmt\Interface_) {
                self::assertStringEndsNotWith('Interface', $name, "{$file}: §18 bans the Interface suffix");
            }
        }
    }

    #[Test]
    public function onlyAllowedMagicMethods(): void
    {
        foreach (self::classes() as ['file' => $file, 'class' => $class]) {
            foreach ($class->getMethods() as $method) {
                $name = $method->name->toString();

                if (!str_starts_with($name, '__') || '__construct' === $name) {
                    continue;
                }

                self::assertArrayHasKey($class->name . '::' . $name, self::ALLOWED_MAGIC, "{$file}: §29.2 bans magic methods");
            }
        }
    }

    #[Test]
    public function noStaticProperties(): void
    {
        foreach (self::classes() as ['file' => $file, 'class' => $class]) {
            foreach ($class->getProperties() as $property) {
                self::assertFalse($property->isStatic(), "{$file}: §12/§29.2 ban mutable static state");
            }
        }
    }

    #[Test]
    public function callsWithThreeOrMoreArgumentsUseNames(): void
    {
        $calls = [Node\Expr\MethodCall::class, Node\Expr\NullsafeMethodCall::class, Node\Expr\StaticCall::class, Node\Expr\New_::class];
        $positional = [];

        foreach (self::classes() as ['file' => $file, 'class' => $class]) {
            foreach ((new NodeFinder())->findInstanceOf($class, Node\Expr\CallLike::class) as $call) {
                if (!in_array(needle: $call::class, haystack: $calls, strict: true) || $call->isFirstClassCallable()) {
                    continue;
                }

                $args = $call->getArgs();

                if (count($args) > 2 && array_all($args, static fn(Node\Arg $arg): bool => null === $arg->name && !$arg->unpack)) {
                    $positional[] = "{$file}:{$call->getStartLine()}";
                }
            }
        }

        self::assertSame([], $positional, '§30: method, static and constructor calls with three or more arguments use names');
    }

    /**
     * @return list<array{file: string, class: Node\Stmt\ClassLike}>
     */
    private static function classes(): array
    {
        if (null !== self::$classes) {
            return self::$classes;
        }

        $parser = (new ParserFactory())->createForHostVersion();
        $finder = new NodeFinder();
        $classes = [];
        $root = dirname(__DIR__, 2) . '/src';

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof \SplFileInfo || 'php' !== $file->getExtension()) {
                continue;
            }

            $contents = file_get_contents($file->getPathname());
            self::assertIsString($contents);

            foreach ($finder->findInstanceOf($parser->parse($contents) ?? [], Node\Stmt\ClassLike::class) as $class) {
                if (null !== $class->name) {
                    $classes[] = ['file' => substr($file->getPathname(), strlen($root)), 'class' => $class];
                }
            }
        }

        return self::$classes = $classes;
    }

}
