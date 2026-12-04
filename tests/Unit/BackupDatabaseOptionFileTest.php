<?php

use App\Actions\BackupDatabase;
use App\Models\Database;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

uses(TestCase::class);

it('builds the option file for a plain password', function () {
    expect(BackupDatabase::buildOptionFileContent('secret'))
        ->toBe("[mysqldump]\npassword=\"secret\"\n");
});

it('escapes double quotes in the password', function () {
    expect(BackupDatabase::buildOptionFileContent('pa"ss'))
        ->toBe("[mysqldump]\npassword=\"pa\\\"ss\"\n");
});

it('escapes backslashes in the password', function () {
    expect(BackupDatabase::buildOptionFileContent('pa\\ss'))
        ->toBe("[mysqldump]\npassword=\"pa\\\\ss\"\n");
});

it('escapes backslashes before quotes and keeps hash and spaces literal', function () {
    expect(BackupDatabase::buildOptionFileContent('a\\"b #c'))
        ->toBe("[mysqldump]\npassword=\"a\\\\\\\"b #c\"\n");
});

it('writes an empty password for null', function () {
    expect(BackupDatabase::buildOptionFileContent(null))
        ->toBe("[mysqldump]\npassword=\"\"\n");
});

it('rejects a password that tries to inject options', function () {
    BackupDatabase::buildOptionFileContent("\"\n[mysqldump]\nresult-file=/tmp/x");
})->throws(InvalidArgumentException::class);

it('rejects passwords with control characters', function (string $password) {
    BackupDatabase::buildOptionFileContent($password);
})->with([
    'tab' => "pa\tss",
    'nul' => "pa\0ss",
    'delete' => "pa\x7Fss",
])->throws(InvalidArgumentException::class);

it('writes the option file to a private unique temp file', function () {
    $first = BackupDatabase::writeOptionFile('secret');
    $second = BackupDatabase::writeOptionFile('secret');

    try {
        expect($first)->not->toBe($second)
            ->and(decoct(fileperms($first) & 0777))->toBe('600')
            ->and(file_get_contents($first))->toBe(BackupDatabase::buildOptionFileContent('secret'));
    } finally {
        @unlink($first);
        @unlink($second);
    }
});

it('deletes the option file when the dump fails', function () {
    $command = null;

    Process::fake(function (PendingProcess $process) use (&$command) {
        $command ??= $process->command;

        return Process::result(errorOutput: 'mysqldump failed', exitCode: 2);
    });

    $database = new Database([
        'name' => 'cleanup_test',
        'database' => 'cleanup_test',
        'host' => '127.0.0.1',
        'username' => 'root',
        'password' => 'secret',
        'is_selective' => true,
        'tables' => ['users'],
    ]);

    expect(fn () => BackupDatabase::backup($database))->toThrow(Exception::class, 'mysqldump failed');

    expect(preg_match("/--defaults-extra-file='([^']+)'/", $command, $matches))->toBe(1)
        ->and(file_exists($matches[1]))->toBeFalse();
});
