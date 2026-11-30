<?php

use App\Models\ExternalAccess;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('redirects to login if token session is missing', function () {
    $project = Project::create(['name' => 'Test', 'ticket_prefix' => 'TST']);
    $access = ExternalAccess::create(['project_id' => $project->id, 'access_token' => 'token-a', 'password' => 'pass', 'is_active' => true]);

    $this->get(route('external.dashboard', 'token-a'))
        ->assertRedirect(route('external.login', 'token-a'));
});

it('redirects to login if session token does not match requested token', function () {
    $project = Project::create(['name' => 'Test', 'ticket_prefix' => 'TST']);
    $accessA = ExternalAccess::create(['project_id' => $project->id, 'access_token' => 'token-a', 'password' => 'pass', 'is_active' => true]);
    $accessB = ExternalAccess::create(['project_id' => $project->id, 'access_token' => 'token-b', 'password' => 'pass', 'is_active' => true]);

    // Authenticate token A
    session(['external_authenticated_token-a' => true]);

    // Try accessing dashboard for token B
    $this->get(route('external.dashboard', 'token-b'))
        ->assertRedirect(route('external.login', 'token-b'));
});

it('loads dashboard if session token matches requested token', function () {
    $project = Project::create(['name' => 'Test', 'ticket_prefix' => 'TST']);
    $accessA = ExternalAccess::create(['project_id' => $project->id, 'access_token' => 'token-a', 'password' => 'pass', 'is_active' => true]);

    session(['external_authenticated_token-a' => true]);

    $this->get(route('external.dashboard', 'token-a'))
        ->assertOk();
});
