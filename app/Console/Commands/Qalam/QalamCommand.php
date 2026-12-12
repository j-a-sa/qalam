<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Support\Locales;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

abstract class QalamCommand extends Command
{
    public function __construct()
    {
        $this->signature .= ' {--json : Print the result as JSON} {--lang= : Language of the messages (ar or en)}';

        parent::__construct();
    }

    abstract protected function perform(): int;

    public function handle(): int
    {
        app()->setLocale($this->language());

        try {
            return $this->perform();
        } catch (RuntimeException $e) {
            return $this->failure($e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return $this->failure($e->getMessage());
        }
    }

    protected function language(): string
    {
        $wanted = (string) ($this->option('lang') ?: '');

        if (in_array($wanted, ['ar', 'en'], true)) {
            return $wanted;
        }

        try {
            $default = Locales::default();
        } catch (Throwable) {
            $default = (string) config('app.locale', 'ar');
        }

        return $default === 'en' ? 'en' : 'ar';
    }

    protected function t(string $key, array $replace = []): string
    {
        return __('cli.'.$key, $replace);
    }

    protected function json(): bool
    {
        return (bool) $this->option('json');
    }

    protected function success(string $message, array $data = []): int
    {
        if ($this->json()) {
            $this->writeJson(['ok' => true, 'message' => $message, 'data' => $data]);
        } else {
            $this->components->info($message);
        }

        return self::SUCCESS;
    }

    protected function failure(string $message, array $data = []): int
    {
        if ($this->json()) {
            $this->writeJson(['ok' => false, 'message' => $message, 'data' => $data]);
        } else {
            $this->components->error($message);
        }

        return self::FAILURE;
    }

    protected function listing(array $headers, array $rows, array $data, ?string $empty = null): int
    {
        if ($this->json()) {
            $this->writeJson(['ok' => true, 'data' => $data]);

            return self::SUCCESS;
        }

        if ($rows === []) {
            $this->components->info($empty ?? $this->t('common.empty'));

            return self::SUCCESS;
        }

        $this->table($headers, $rows);

        return self::SUCCESS;
    }

    protected function note(string $message): void
    {
        if (! $this->json()) {
            $this->components->warn($message);
        }
    }

    protected function writeJson(array $payload): void
    {
        $this->line((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    protected function confirmed(string $question): bool
    {
        $force = $this->hasOption('force') && $this->option('force');

        if ($force || ! $this->input->isInteractive()) {
            return $force;
        }

        return $this->confirm($question);
    }
}
