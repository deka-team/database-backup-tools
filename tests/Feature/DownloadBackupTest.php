<?php

use App\Models\Backup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(config('database.default'))->toBe('sqlite');
    expect(config('database.connections.sqlite.database'))->toBe(':memory:');

    Storage::fake('local');
    Storage::disk('local')->put('dumps/test.sql', 'SELECT 1;');

    $this->backup = Backup::create([
        'name' => 'test.sql',
        'disk' => 'local',
        'path' => 'dumps/test.sql',
        'size' => 9,
    ]);
});

it('redirects guests to the login page without serving the file', function () {
    $response = $this->get(route('download', [$this->backup, 'test.sql']));

    $response->assertRedirect('/login');
    expect($response->getContent())->not->toContain('SELECT 1;');
});

it('serves the file as a download to an authenticated user', function () {
    $response = $this->actingAs(User::factory()->create(['password' => 'password']))
        ->get(route('download', [$this->backup, 'test.sql']));

    $response->assertOk();
    $response->assertHeader('content-disposition', 'attachment; filename=test.sql');
});
