<?php

use App\Installer\EnvironmentWriter;

beforeEach(function () {
    $this->path = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($this->path, "APP_NAME=Qalam\nDB_HOST=localhost\nDB_PASSWORD=\n");
});

afterEach(fn () => @unlink($this->path));

it('updates existing keys and appends new ones', function () {
    (new EnvironmentWriter($this->path))->set([
        'DB_HOST' => '127.0.0.1',
        'QUEUE_CONNECTION' => 'database',
        'APP_DEBUG' => false,
    ]);

    $contents = file_get_contents($this->path);

    expect($contents)
        ->toContain('APP_NAME=Qalam')
        ->toContain('DB_HOST=127.0.0.1')
        ->toContain('QUEUE_CONNECTION=database')
        ->toContain('APP_DEBUG=false')
        ->not->toContain('DB_HOST=localhost');
});

it('quotes values with special characters safely', function () {
    (new EnvironmentWriter($this->path))->set(['DB_PASSWORD' => 'p@ss "word" $HOME #x']);

    $parsed = Dotenv\Dotenv::parse(file_get_contents($this->path));

    expect($parsed['DB_PASSWORD'])->toBe('p@ss "word" $HOME #x');
});
