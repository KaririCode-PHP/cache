<?php

declare(strict_types=1);

namespace KaririCode\Cache\Core\Adapter;

use KaririCode\Cache\Configuration\FilesystemOptions;
use KaririCode\Cache\Contract\CacheAdapter;
use KaririCode\Cache\Core\Clock\SystemClock;
use KaririCode\Cache\Core\Serialization\PayloadCodec;
use KaririCode\Cache\Exception\CacheException;
use KaririCode\Cache\Exception\InvalidOptionException;
use KaririCode\Cache\Exception\WriteFailedException;
use KaririCode\Cache\ValueObject\AdapterStats;
use Psr\Clock\ClockInterface;

/**
 * Filesystem adapter: one file per key, sharded into two-hex-character
 * directories, written atomically (temporary file + rename).
 *
 * File layout (since 4.1.0):
 *   line 1  expiry timestamp, "0" = never
 *   line 2  rawurlencode(key), checked on read against hash collisions
 *   rest    Compressor(Serializer(value))
 * exists() and gc() read the two header lines only; they never unserialize.
 * flush(), gc() and stats() enter only shard directories and touch only
 * files named by this adapter, never other content of the directory: a store
 * in a subdirectory keeps its entries, unless that directory has a name of
 * two hexadecimal digits. A directory that cannot be opened, or
 * that another process removes meanwhile, is skipped; flush() returns false
 * when it leaves a file or a closed shard directory behind. Modes, sharding
 * and GC come from FilesystemOptions. Files written by 4.0.x have no header
 * and are reported as misses.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): same CacheAdapter port as Redis.
 * Spec V4: Entity (counters); options validated at construction.
 *
 * Preconditions: the directory exists or can be created, and is writable; it may hold other content.
 * Thread-safety: safe across processes through atomic rename; a write whose shard directory another process
 * removes is tried once more; counters are per instance.
 *
 * Side effects: creates, renames and deletes its own files and shard directories; GC may run during a write.
 *
 * Example:
 * ```php
 * $dir = sys_get_temp_dir() . "/cache-example-" . bin2hex(random_bytes(8));
 * $adapter = new \KaririCode\Cache\Core\Adapter\FilesystemAdapter($dir, new \KaririCode\Cache\Configuration\FilesystemOptions(shardingLevels: 0));
 * $result = $adapter->write("k", 42);
 * assert($result);
 * assert($adapter->read("k") === 42);
 * $adapter->flush();
 * rmdir($dir);
 * ```
 *
 * References: ADR-010; SPEC-001 §7.
 *
 * @see https://www.php.net/manual/en/function.rename.php
 *
 * @api
 */
final class FilesystemAdapter implements CacheAdapter
{
    private const string EXTENSION = '.cache';
    private const string ENTRY_PATTERN = '/^[0-9a-f]{16}\.cache(\.[0-9a-f]{12}\.tmp)?$/D';
    private const string SHARD_PATTERN = '/^[0-9a-f]{2}$/D';

    /** Seconds after which a temporary file belongs to no running write. */
    private const int TEMPORARY_LIFETIME = 3600;

    /** The second one is for a shard directory that a concurrent flush() removed under the first. */
    private const int WRITE_ATTEMPTS = 2;

    private int $hits = 0;
    private int $misses = 0;
    private int $writes = 0;
    private int $deletes = 0;

    public function __construct(
        private readonly string $directory,
        private readonly FilesystemOptions $options = new FilesystemOptions(),
        private readonly PayloadCodec $codec = new PayloadCodec(),
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
        if ('' === $directory) {
            throw InvalidOptionException::empty('directory');
        }

        if (!is_dir($directory)) {
            $mode = $options->directoryPermissions;
            self::quietly(static fn(): bool => mkdir($directory, $mode, true));
        }

        if (!is_dir($directory) || !is_writable($directory)) {
            throw InvalidOptionException::directoryNotWritable();
        }
    }

    // ── CacheAdapter ─────────────────────────────────────────────────────

    #[\Override]
    public function read(string $key): mixed
    {
        $entry = $this->open($key, withPayload: true);

        if (null === $entry) {
            ++$this->misses;

            return null;
        }

        try {
            $value = $this->codec->decode($entry['payload']);
        } catch (CacheException $refusal) {
            $this->remove($key);
            ++$this->misses;
            $this->options->refusals?->onRefused($key, $refusal);

            return null;
        }

        ++$this->hits;

        return $value;
    }

    #[\Override]
    public function write(string $key, mixed $value, ?int $ttl = null): bool
    {
        if (null !== $ttl && $ttl <= 0) {
            return $this->remove($key);
        }

        $this->maybeCollectGarbage();

        $path = $this->pathFor($key);
        $expiresAt = null === $ttl ? '0' : sprintf('%.6F', $this->now() + (float) $ttl);
        $data = $expiresAt . "\n" . rawurlencode($key) . "\n" . $this->encode($value);

        for ($attempt = 0; $attempt < self::WRITE_ATTEMPTS; ++$attempt) {
            if ($this->store($path, $data)) {
                ++$this->writes;

                return true;
            }
        }

        throw WriteFailedException::fromBackend();
    }

    #[\Override]
    public function remove(string $key): bool
    {
        $path = $this->pathFor($key);

        if (self::quietly(static fn(): bool => unlink($path))) {
            ++$this->deletes;
        }

        return !is_file($path);
    }

    #[\Override]
    public function exists(string $key): bool
    {
        return null !== $this->open($key, withPayload: false);
    }

    /**
     * False when a file of this adapter is still there, or may be: in a shard
     * directory that this process may not open.
     */
    #[\Override]
    public function flush(): bool
    {
        $cleared = !self::isClosed($this->directory);

        foreach ($this->entries($this->directory) as $path => $isShard) {
            if ($isShard) {
                self::quietly(static fn(): bool => rmdir($path));
                $cleared = !self::isClosed($path) && $cleared;
            } elseif (self::quietly(static fn(): bool => unlink($path))) {
                ++$this->deletes;
            } else {
                $cleared = !is_file($path) && $cleared;
            }
        }

        return $cleared;
    }

    #[\Override]
    public function readMultiple(array $keys): array
    {
        $results = [];

        foreach ($keys as $key) {
            $results[$key] = $this->read($key);
        }

        return $results;
    }

    #[\Override]
    public function writeMultiple(array $values, ?int $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->write(key: (string) $key, value: $value, ttl: $ttl);
        }

        return true;
    }

    #[\Override]
    public function removeMultiple(array $keys): bool
    {
        $success = true;

        foreach ($keys as $key) {
            $success = $this->remove($key) && $success;
        }

        return $success;
    }

    #[\Override]
    public function stats(): AdapterStats
    {
        $count = 0;
        $bytes = 0;

        foreach ($this->entries($this->directory) as $path => $isShard) {
            if (!$isShard && str_ends_with($path, self::EXTENSION)) {
                ++$count;
                $bytes += (int) self::quietly(static fn(): int|false => filesize($path));
            }
        }

        return new AdapterStats(
            hits: $this->hits,
            misses: $this->misses,
            writes: $this->writes,
            deletes: $this->deletes,
            itemCount: $count,
            memoryBytes: $bytes,
            adapterName: $this->name(),
        );
    }

    #[\Override]
    public function name(): string
    {
        return 'filesystem';
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return is_dir($this->directory) && is_writable($this->directory);
    }

    /**
     * Delete expired and unreadable entries, and temporary files older than an
     * hour, which a stopped process left; returns how many files were deleted.
     * Reads only the header line of each entry.
     */
    public function gc(): int
    {
        $removed = 0;
        $now = $this->now();

        foreach ($this->entries($this->directory) as $path => $isShard) {
            if (!$isShard && $this->isGarbage($path, $now) && self::quietly(static fn(): bool => unlink($path))) {
                ++$removed;
                ++$this->deletes;
            }
        }

        return $removed;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function pathFor(string $key): string
    {
        $hash = hash('xxh3', $key);
        $path = $this->directory;

        for ($level = 0; $level < $this->options->shardingLevels; ++$level) {
            $path .= DIRECTORY_SEPARATOR . substr($hash, $level * 2, 2);
        }

        return $path . DIRECTORY_SEPARATOR . $hash . self::EXTENSION;
    }

    /**
     * Header check shared by read() and exists(). Expired, corrupt and
     * foreign (hash collision) entries are misses; the first two are deleted.
     *
     * @return array{payload: string}|null
     */
    private function open(string $key, bool $withPayload): ?array
    {
        $path = $this->pathFor($key);
        $handle = self::quietly(static fn() => fopen($path, 'rb'));

        if (!is_resource($handle)) {
            return null;
        }

        $stale = false;

        try {
            $header = self::readHeader($handle);

            if (null === $header || ($header['expiresAt'] > 0.0 && $this->now() > $header['expiresAt'])) {
                $stale = true;
            } elseif ($header['key'] === rawurlencode($key)) {
                $payload = $withPayload ? stream_get_contents($handle) : '';

                return false === $payload ? null : ['payload' => $payload];
            }
        } finally {
            fclose($handle);
        }

        // Expired or corrupt entries are deleted; a foreign entry (hash
        // collision) is left for its own key and reported as a miss.
        if ($stale) {
            $this->remove($key);
        }

        return null;
    }

    /**
     * The two header lines, or null when they are missing or malformed.
     *
     * @param resource $handle
     *
     * @return array{expiresAt: float, key: string}|null
     */
    private static function readHeader($handle): ?array
    {
        $expiryLine = fgets($handle);
        $keyLine = fgets($handle);

        if (false === $expiryLine || false === $keyLine || !is_numeric(rtrim($expiryLine, "\n"))) {
            return null;
        }

        return ['expiresAt' => (float) rtrim($expiryLine, "\n"), 'key' => rtrim($keyLine, "\n")];
    }

    private function isGarbage(string $path, float $now): bool
    {
        if (!str_ends_with($path, self::EXTENSION)) {
            $modified = self::quietly(static fn(): int|false => filemtime($path));

            return false !== $modified && $now - (float) $modified > (float) self::TEMPORARY_LIFETIME;
        }

        $expiry = $this->readExpiry($path);

        return null === $expiry || ($expiry > 0.0 && $now > $expiry);
    }

    private function readExpiry(string $path): ?float
    {
        $handle = self::quietly(static fn() => fopen($path, 'rb'));

        if (!is_resource($handle)) {
            return null;
        }

        $line = fgets($handle);
        fclose($handle);

        return false !== $line && is_numeric(rtrim($line, "\n")) ? (float) rtrim($line, "\n") : null;
    }

    /**
     * One attempt to put $data at $path through a temporary file, which gets
     * its mode while it is empty and does not outlive a failure.
     */
    private function store(string $path, string $data): bool
    {
        $directory = dirname($path);
        $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $options = $this->options;

        $stored = self::quietly(static function () use ($directory, $temporary, $path, $data, $options): bool {
            if (!is_dir($directory)) {
                // A concurrent writer may create it first; fopen() tells.
                mkdir($directory, $options->directoryPermissions, true);
            }

            $handle = fopen($temporary, 'xb');

            if (false === $handle) {
                return false;
            }

            chmod($temporary, $options->filePermissions);
            $written = fwrite($handle, $data);

            return fclose($handle) && strlen($data) === $written && rename($temporary, $path);
        });

        if (!$stored) {
            self::quietly(static fn(): bool => unlink($temporary));
        }

        return $stored;
    }

    private function maybeCollectGarbage(): void
    {
        if ($this->options->gcProbability > 0 && random_int(1, $this->options->gcDivisor) <= $this->options->gcProbability) {
            $this->gc();
        }
    }

    /**
     * The files that this adapter names, each followed by its shard directory
     * once the directory was read. A file is named after a hash that starts
     * with the names of its shard directories, so a store in a directory that
     * only reads like a shard keeps its entries, except those of a store
     * without shards whose hash happens to start with that name.
     *
     * @return \Generator<string, bool> path => whether it is a shard directory
     */
    private function entries(string $directory, string $shards = ''): \Generator
    {
        try {
            $items = new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME);
        } catch (\UnexpectedValueException) {
            return;
        }

        foreach ($items as $path) {
            if (!is_string($path)) {
                continue;
            }

            $name = basename($path);

            if (1 === preg_match(self::SHARD_PATTERN, $name) && is_dir($path) && !is_link($path)) {
                yield from $this->entries($path, $shards . $name);
                yield $path => true;
            } elseif (1 === preg_match(self::ENTRY_PATTERN, $name) && str_starts_with($name, $shards)) {
                yield $path => false;
            }
        }
    }

    /**
     * Whether the directory exists and this process may not see what is in it.
     */
    private static function isClosed(string $directory): bool
    {
        clearstatcache(true, $directory);

        return is_dir($directory) && !(is_readable($directory) && is_executable($directory));
    }

    private function encode(mixed $value): string
    {
        return $this->codec->encode($value);
    }

    /**
     * Run a filesystem call whose failure is handled by its return value,
     * without emitting the PHP warning of expected races (file removed or
     * directory created by another process).
     *
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    private static function quietly(\Closure $operation): mixed
    {
        set_error_handler(static fn(): bool => true);

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }

    private function now(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
