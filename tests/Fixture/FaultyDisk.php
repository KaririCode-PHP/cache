<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Fixture;

/**
 * Test double: the stream wrapper faulty://, which passes every call to the
 * real file behind the path and can fail the next files it opens, or take
 * only the first bytes of a file, as a full disk does. PHP creates the
 * instances, so the state is static.
 */
final class FaultyDisk
{
    public const string SCHEME = 'faulty://';

    /** How many of the next opens fail because the directory was removed. */
    public static int $directoriesToLose = 0;

    public static bool $full = false;

    /** @var list<int> mode of the file each time content was written to it */
    public static array $modesAtWrite = [];

    /** @var resource|null set by PHP */
    public $context;

    /** @var resource|null */
    private $handle = null;

    private string $path = '';

    private int $written = 0;

    public static function mount(): void
    {
        self::$directoriesToLose = 0;
        self::$full = false;
        self::$modesAtWrite = [];
        stream_wrapper_register('faulty', self::class);
    }

    public static function unmount(): void
    {
        stream_wrapper_unregister('faulty');
    }

    public function stream_open(string $path, string $mode): bool
    {
        $this->path = self::real($path);

        if (str_starts_with($mode, 'x') && self::$directoriesToLose > 0) {
            --self::$directoriesToLose;
            rmdir(dirname($this->path));
        }

        $handle = @fopen($this->path, $mode);
        $this->handle = false === $handle ? null : $handle;

        return null !== $this->handle;
    }

    public function stream_write(string $data): int
    {
        clearstatcache();
        self::$modesAtWrite[] = (int) fileperms($this->path) & 0o777;

        if (null === $this->handle || (self::$full && $this->written > 0)) {
            return 0;
        }

        $this->written = (int) fwrite($this->handle, self::$full ? substr($data, 0, 3) : $data);

        return $this->written;
    }

    /**
     * @return array<int|string, int>|false
     */
    public function stream_stat(): array|false
    {
        return null === $this->handle ? false : fstat($this->handle);
    }

    public function stream_read(int $count): string
    {
        return null === $this->handle ? '' : (string) fread($this->handle, max(1, $count));
    }

    public function stream_eof(): bool
    {
        return null === $this->handle || feof($this->handle);
    }

    public function stream_close(): void
    {
        if (null !== $this->handle) {
            fclose($this->handle);
        }
    }

    public function stream_flush(): bool
    {
        return true;
    }

    public function stream_metadata(string $path, int $option, mixed $value): bool
    {
        return STREAM_META_ACCESS === $option && is_int($value) && chmod(self::real($path), $value);
    }

    /**
     * @return array<int|string, int>|false
     */
    public function url_stat(string $path): array|false
    {
        clearstatcache();

        return @stat(self::real($path));
    }

    public function mkdir(string $path, int $mode, int $options): bool
    {
        return @mkdir(self::real($path), $mode, 0 !== ($options & STREAM_MKDIR_RECURSIVE));
    }

    public function rename(string $from, string $to): bool
    {
        return @rename(self::real($from), self::real($to));
    }

    public function unlink(string $path): bool
    {
        return @unlink(self::real($path));
    }

    private static function real(string $path): string
    {
        return substr($path, strlen(self::SCHEME));
    }
}
