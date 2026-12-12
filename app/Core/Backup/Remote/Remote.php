<?php

declare(strict_types=1);

namespace App\Core\Backup\Remote;

interface Remote
{
    public function put(string $localFile, string $name): void;

    public function list(): array;

    public function delete(string $name): void;

    public function get(string $name, string $localFile): void;

    public function close(): void;
}
