<?php

use App\Livewire\ExternalLogin;
use App\Models\ExternalAccess;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeExternalProject(): Project
{
    return Project::create([
        'name' => 'Client Project',
        'ticket_prefix' => 'CLI',
    ]);
}

function getStoredPassword(int $id): string
{
    return DB::table('external_access')->where('id', $id)->value('password');
}

it('stores password hashed and retains plainPassword transient at creation', function () {
    $project = makeExternalProject();

    $access = ExternalAccess::generateForProject($project->id);
    $stored = getStoredPassword($access->id);

    expect($stored)->not->toBe($access->plainPassword);
    expect(Hash::check($access->plainPassword, $stored))->toBeTrue();
    expect($access->plainPassword)->toHaveLength(12);
});

it('hashes existing plaintext passwords when migration runs, idempotently', function () {
    $project = makeExternalProject();
    $plain = 'legacyplaintext';

    DB::table('external_access')->insert([
        'project_id' => $project->id,
        'access_token' => 'legacy-token',
        'password' => $plain,
        'is_active' => true,
    ]);

    $migration = require database_path('migrations/2025_11_30_000001_hash_existing_external_access_passwords.php');
    $migration->up();

    $hashed = getStoredPassword($project->externalAccess()->first()->id);

    expect($hashed)->not->toBe($plain)
        ->and(Hash::check($plain, $hashed))->toBeTrue();

    // Second run is a no-op (idempotent)
    $migration->up();

    expect(getStoredPassword($project->externalAccess()->first()->id))->toBe($hashed);
});

it('allows login with correct password and sets token-scoped session', function () {
    session()->flush();
    $project = makeExternalProject();
    $plain = 'plain12345678';

    ExternalAccess::create([
        'project_id' => $project->id,
        'access_token' => 'unique-login-token',
        'password' => $plain,
        'is_active' => true,
    ]);

    request()->setLaravelSession(session()->driver());

    Livewire::test(ExternalLogin::class, ['token' => 'unique-login-token'])
        ->set('password', $plain)
        ->call('login')
        ->assertRedirect(route('external.dashboard', 'unique-login-token'));

    expect(session()->has('external_authenticated_unique-login-token'))->toBeTrue();
    expect(session()->has('external_authenticated'))->toBeFalse();
    expect(session()->has('external_project_id'))->toBeFalse();
});

it('rejects login with wrong password', function () {
    $project = makeExternalProject();

    ExternalAccess::create([
        'project_id' => $project->id,
        'access_token' => 'test-token-456',
        'password' => 'correct-password-123',
        'is_active' => true,
    ]);

    Livewire::test(ExternalLogin::class, ['token' => 'test-token-456'])
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertSet('error', 'Invalid password');

    expect(session()->has('external_authenticated_test-token-456'))->toBeFalse();
});

it('rate limits after 5 failed attempts', function () {
    $project = makeExternalProject();

    ExternalAccess::create([
        'project_id' => $project->id,
        'access_token' => 'rate-limit-token',
        'password' => 'correct-password-123',
        'is_active' => true,
    ]);

    $component = Livewire::test(ExternalLogin::class, ['token' => 'rate-limit-token']);

    for ($i = 0; $i < 5; $i++) {
        $component->set('password', 'wrong-'.$i)
            ->call('login')
            ->assertSet('error', 'Invalid password');
    }

    // 6th attempt -> rate limited
    $component->set('password', 'wrong-5')
        ->call('login')
        ->assertSet('error', fn (string $msg) => str_contains($msg, 'Too many attempts'));

    // Subsequent attempts stay rate limited until decay
    $component->set('password', 'wrong-6')
        ->call('login')
        ->assertSet('error', fn (string $msg) => str_contains($msg, 'Too many attempts'));
});

it('rejects login on an inactive token', function () {
    $project = makeExternalProject();

    ExternalAccess::create([
        'project_id' => $project->id,
        'access_token' => 'inactive-token',
        'password' => 'whatever',
        'is_active' => false,
    ]);

    $this->get('/external/inactive-token')->assertNotFound();
});

it('regenerates session ID on successful login', function () {
    session()->flush();
    $project = makeExternalProject();
    $plain = 'session-regen-123';

    ExternalAccess::create([
        'project_id' => $project->id,
        'access_token' => 'unique-session-regen-token',
        'password' => $plain,
        'is_active' => true,
    ]);

    $oldId = session()->getId();

    request()->setLaravelSession(session()->driver());

    Livewire::test(ExternalLogin::class, ['token' => 'unique-session-regen-token'])
        ->set('password', $plain)
        ->call('login');

    expect(session()->getId())->not->toBe($oldId);
});
