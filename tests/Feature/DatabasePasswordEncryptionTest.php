<?php

use App\Models\Database;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(config('database.default'))->toBe('sqlite');
    expect(config('database.connections.sqlite.database'))->toBe(':memory:');
});

it('stores the password encrypted and reads it back as plaintext', function () {
    $record = Database::create(['name' => 'app', 'password' => 's3cret']);

    $raw = DB::table('databases')->where('id', $record->id)->value('password');

    expect($raw)->not->toBe('s3cret');
    expect(Crypt::decryptString($raw))->toBe('s3cret');
    expect($record->fresh()->password)->toBe('s3cret');
});

it('keeps a null password null in the column', function () {
    $record = Database::create(['name' => 'app', 'password' => null]);

    expect(DB::table('databases')->where('id', $record->id)->value('password'))->toBeNull();
    expect($record->fresh()->password)->toBeNull();
});

it('round-trips a 255 character password', function () {
    $password = Str::random(255);

    $record = Database::create(['name' => 'app', 'password' => $password]);

    expect(strlen(DB::table('databases')->where('id', $record->id)->value('password')))->toBeGreaterThan(255);
    expect($record->fresh()->password)->toBe($password);
});

it('encrypts existing plaintext passwords in the migration and decrypts them on rollback', function () {
    $plainId = (string) Str::ulid();
    $encryptedId = (string) Str::ulid();
    $nullId = (string) Str::ulid();

    DB::table('databases')->insert([
        ['id' => $plainId, 'name' => 'plain', 'password' => 'plain-secret'],
        ['id' => $encryptedId, 'name' => 'encrypted', 'password' => Crypt::encryptString('already-secret')],
        ['id' => $nullId, 'name' => 'null', 'password' => null],
    ]);

    $migration = require database_path('migrations/2026_12_04_000000_encrypt_password_on_databases_table.php');

    $migration->up();

    $password = fn (string $id) => DB::table('databases')->where('id', $id)->value('password');

    expect(Crypt::decryptString($password($plainId)))->toBe('plain-secret');
    expect(Crypt::decryptString($password($encryptedId)))->toBe('already-secret');
    expect($password($nullId))->toBeNull();

    $migration->down();

    expect($password($plainId))->toBe('plain-secret');
    expect($password($encryptedId))->toBe('already-secret');
    expect($password($nullId))->toBeNull();
});
