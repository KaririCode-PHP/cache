<?php

declare(strict_types=1);

namespace KaririCode\Cache\Integration\Console;

use KaririCode\Cache\Core\Registry\CacheRegistry;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\OptionDescriptor;
use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * cache:clear: clears every store of the registry, or the one --store
 * names, through Cache::clear() (ADR-018).
 *
 * ARFA 1.3: P4, the console edge of the registry. Spec V4.3.3: final, one
 * type per file.
 *
 * Preconditions: --store names a registered store (StoreNotFoundException
 * 8620, exit 1, otherwise).
 *
 * Thread-safety: concurrent readers see a miss and compute again.
 *
 * Side effects: removes the entries of the stores; lines to Output; exit 1
 * when a store reports that it could not clear.
 *
 * Example:
 * ```php
 * $command = new \KaririCode\Cache\Integration\Console\CacheClearCommand(new \KaririCode\Cache\Core\Registry\CacheRegistry());
 * assert($command->name === "cache:clear");
 * ```
 *
 * References: ADR-018; PSR-16 CacheInterface::clear().
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @api
 */
#[AsCommand(name: 'cache:clear', description: 'Clear every cache store, or one with --store')]
final class CacheClearCommand implements Command
{
    public private(set) string $name = 'cache:clear';

    public private(set) string $description = 'Clear every cache store, or one with --store';

    public function __construct(
        private readonly CacheRegistry $registry,
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addOption(new OptionDescriptor(
            name: 'store',
            description: 'The store to clear; every store when omitted',
            default: '',
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $store = self::text($input->getOption('store', ''));

        try {
            $cleared = $store !== '' ? $this->registry->store($store)->clear() : $this->registry->clearAll();
        } catch (ExceptionInterface $e) {
            $output->writeln('<e>✗ ' . AnsiFormatter::escape($e->getMessage()) . '</e>');

            return ExitCode::Failure;
        }

        if (!$cleared) {
            $output->writeln('<e>✗ A store could not clear its entries; see its backend.</e>');

            return ExitCode::Failure;
        }

        $output->writeln($store !== '' ? '<info>  cleared</info>  ' . AnsiFormatter::escape($store) : '<info>  cleared</info>  every store');

        return ExitCode::Success;
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
