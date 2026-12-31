<?php

use App\Actions\BackupDatabase;
use App\Models\Database;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

uses(TestCase::class);

const RESULT_FILE_PAYLOAD = '--result-file=/var/www/html/storage/framework/maintenance.php';

function selectiveDatabase(array $attributes = []): Database
{
    return new Database([
        'name' => 'injection_test',
        'database' => 'injection_test',
        'host' => '127.0.0.1',
        'username' => 'root',
        'password' => 'secret',
        'is_selective' => true,
        'tables' => ['users'],
        ...$attributes,
    ]);
}

it('refuses names that mysqldump could read as options', function (array $attributes) {
    Process::fake();

    expect(fn () => BackupDatabase::backup(selectiveDatabase($attributes)))
        ->toThrow(InvalidArgumentException::class);

    Process::assertNothingRan();
})->with([
    'table' => [['tables' => [RESULT_FILE_PAYLOAD]]],
    'view' => [['views' => [RESULT_FILE_PAYLOAD]]],
    'database' => [['database' => RESULT_FILE_PAYLOAD]],
]);

it('ends option parsing before the names in every mysqldump command', function () {
    $commands = [];

    Process::fake(function (PendingProcess $process) use (&$commands) {
        $commands[] = $process->command;

        return Process::result();
    });

    try {
        BackupDatabase::backup(selectiveDatabase(['views' => ['active_users']]));
    } catch (Throwable) {
        // The faked commands create no backup file, so the later steps fail.
    }

    $dumps = array_filter(array_unique($commands), fn (string $command) => str_contains($command, '--defaults-extra-file='));

    expect($dumps)->toHaveCount(4)
        ->each->toContain(" -- 'injection_test'");
});

it('never falls back to the application credentials for a stored record', function (string $field) {
    Process::fake();
    config(['database.connections.mysql.' . $field => 'application-value']);
    $database = selectiveDatabase([$field => null]);

    expect(fn () => BackupDatabase::backup($database))->toThrow(InvalidArgumentException::class)
        ->and($database->testConnection())->toBeFalse();

    Process::assertNothingRan();
})->with(['host', 'username', 'password']);

it('keeps backup file names inside the backup directory', function () {
    expect(BackupDatabase::safeFileName('../../public/<?php system(current($_GET)); ?>'))
        ->not->toContain('/')
        ->not->toContain('<')
        ->and(BackupDatabase::safeFileName('v6tepraid_on_mysql'))->toBe('v6tepraid_on_mysql');
});
