<?php

use App\Filament\Resources\DatabaseResource;
use App\Filament\Resources\DatabaseResource\Pages\ManageDatabases;
use App\Models\Database;
use App\Models\User;
use Filament\Actions\CreateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const PASSWORD_MARKER = 'S3cret-Marker-9471';

beforeEach(function () {
    expect(config('database.default'))->toBe('sqlite');
    expect(config('database.connections.sqlite.database'))->toBe(':memory:');

    $this->actingAs(User::factory()->create(['password' => 'password']));

    $this->record = Database::create([
        'name' => 'app',
        'database' => 'app_db',
        'host' => '127.0.0.1:1',
        'username' => 'root',
        'password' => PASSWORD_MARKER,
    ]);
});

it('leaves the password out of array and json output', function () {
    expect($this->record->toArray())->not->toHaveKey('password');
    expect($this->record->toJson())->not->toContain(PASSWORD_MARKER)->not->toContain('password');
    expect($this->record->password)->toBe(PASSWORD_MARKER);
});

it('opens the edit form with an empty password and never renders the plaintext', function () {
    $component = Livewire::test(ManageDatabases::class)
        ->mountTableAction('edit', $this->record)
        ->assertTableActionDataSet(fn (array $data) => blank($data['password'] ?? null))
        ->assertSee('Kosongkan untuk tetap memakai password yang tersimpan.');

    expect($component->html())->not->toContain(PASSWORD_MARKER);
    expect(json_encode($component->snapshot ?? []))->not->toContain(PASSWORD_MARKER);
});

it('keeps the stored password when saving with an empty password and unchanged host and username', function () {
    Livewire::test(ManageDatabases::class)
        ->callTableAction('edit', $this->record, data: ['name' => 'renamed', 'password' => ''])
        ->assertHasNoTableActionErrors();

    $fresh = $this->record->fresh();

    expect($fresh->name)->toBe('renamed');
    expect($fresh->password)->toBe(PASSWORD_MARKER);
});

it('stores a new password when one is supplied', function () {
    Livewire::test(ManageDatabases::class)
        ->callTableAction('edit', $this->record, data: ['password' => 'new-password'])
        ->assertHasNoTableActionErrors();

    expect($this->record->fresh()->password)->toBe('new-password');
});

it('requires a password when the host changes and leaves the record untouched', function () {
    Livewire::test(ManageDatabases::class)
        ->callTableAction('edit', $this->record, data: ['host' => '127.0.0.1:2', 'password' => ''])
        ->assertHasTableActionErrors(['password' => 'Isi password karena host atau username berubah.']);

    $fresh = $this->record->fresh();

    expect($fresh->host)->toBe('127.0.0.1:1');
    expect($fresh->password)->toBe(PASSWORD_MARKER);
});

it('requires a password when the username changes', function () {
    Livewire::test(ManageDatabases::class)
        ->callTableAction('edit', $this->record, data: ['username' => 'other', 'password' => ''])
        ->assertHasTableActionErrors(['password' => 'Isi password karena host atau username berubah.']);

    expect($this->record->fresh()->username)->toBe('root');
});

it('saves both the host and the password when both are supplied', function () {
    Livewire::test(ManageDatabases::class)
        ->callTableAction('edit', $this->record, data: ['host' => '127.0.0.1:2', 'password' => 'new-password'])
        ->assertHasNoTableActionErrors();

    $fresh = $this->record->fresh();

    expect($fresh->host)->toBe('127.0.0.1:2');
    expect($fresh->password)->toBe('new-password');
});

it('requires a password when editing a record without a stored password', function () {
    $record = Database::create(['name' => 'open', 'host' => '127.0.0.1:1', 'username' => 'root', 'password' => null]);

    Livewire::test(ManageDatabases::class)
        ->callTableAction('edit', $record, data: ['host' => '127.0.0.1:2', 'password' => ''])
        ->assertHasTableActionErrors(['password' => 'Isi password database.']);

    expect($record->fresh()->host)->toBe('127.0.0.1:1');
});

it('stores the password when creating a record', function () {
    Livewire::test(ManageDatabases::class)
        ->callAction(CreateAction::class, data: ['name' => 'created', 'host' => '127.0.0.1:1', 'username' => 'root', 'password' => PASSWORD_MARKER])
        ->assertHasNoActionErrors();

    expect(Database::where('name', 'created')->firstOrFail()->password)->toBe(PASSWORD_MARKER);
});

it('requires host, username and password when creating a record', function (string $field) {
    $data = ['name' => 'created', 'host' => '127.0.0.1:1', 'username' => 'root', 'password' => PASSWORD_MARKER];

    Livewire::test(ManageDatabases::class)
        ->callAction(CreateAction::class, data: [...$data, $field => ''])
        ->assertHasActionErrors([$field]);

    expect(Database::where('name', 'created')->exists())->toBeFalse();
})->with(['host', 'username', 'password']);

it('toggles the password requirement and helper text with the host', function () {
    $helper = 'Kosongkan untuk tetap memakai password yang tersimpan.';
    $isRequired = fn ($component) => $component->instance()->getMountedTableActionForm()->getComponent('mountedTableActionsData.0.password')->isRequired();

    $component = Livewire::test(ManageDatabases::class)
        ->mountTableAction('edit', $this->record);

    expect($isRequired($component))->toBeFalse();

    $component->setTableActionData(['host' => '127.0.0.1:2']);

    expect($isRequired($component))->toBeTrue();
    expect($component->html())->not->toContain($helper);

    $component->setTableActionData(['host' => '127.0.0.1:1']);

    expect($isRequired($component))->toBeFalse();
    expect($component->html())->toContain($helper);

    $component->setTableActionData(['password' => ''])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($this->record->fresh()->password)->toBe(PASSWORD_MARKER);
});

it('toggles the password requirement and helper text with the username', function () {
    $helper = 'Kosongkan untuk tetap memakai password yang tersimpan.';
    $isRequired = fn ($component) => $component->instance()->getMountedTableActionForm()->getComponent('mountedTableActionsData.0.password')->isRequired();

    $component = Livewire::test(ManageDatabases::class)
        ->mountTableAction('edit', $this->record)
        ->setTableActionData(['username' => 'other']);

    expect($isRequired($component))->toBeTrue();
    expect($component->html())->not->toContain($helper);

    $component->setTableActionData(['username' => 'root']);

    expect($isRequired($component))->toBeFalse();
    expect($component->html())->toContain($helper);
});

it('falls back to the stored password only for an empty field on an unchanged connection', function (?string $password, string $host, string $username, ?string $expected) {
    $resolve = new ReflectionMethod(DatabaseResource::class, 'resolvePassword');

    expect($resolve->invoke(null, $this->record, $password, $host, $username))->toBe($expected);
})->with([
    'empty field, same host and username' => [null, '127.0.0.1:1', 'root', PASSWORD_MARKER],
    'blank string, same host and username' => ['', '127.0.0.1:1', 'root', PASSWORD_MARKER],
    'typed password wins' => ['typed', '127.0.0.1:1', 'root', 'typed'],
    'empty field, host changed' => [null, '127.0.0.1:2', 'root', null],
    'empty field, username changed' => ['', '127.0.0.1:1', 'other', ''],
]);

it('uses the field value when there is no record', function () {
    $resolve = new ReflectionMethod(DatabaseResource::class, 'resolvePassword');

    expect($resolve->invoke(null, null, null, '127.0.0.1:1', 'root'))->toBeNull();
    expect($resolve->invoke(null, null, 'typed', '127.0.0.1:1', 'root'))->toBe('typed');
});
