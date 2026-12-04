<?php

declare(strict_types=1);

use App\Filament\Pages\Auth\Register;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Notification as AppNotification;
use App\Models\User;
use App\Notifications\VerifyEmail;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'super_admin']);
    Role::firstOrCreate(['name' => User::DEFAULT_REGISTRATION_ROLE]);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function verifiedEmailAdmin(string ...$permissions): User
{
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission]);
        $admin->givePermissionTo($permission);
    }

    return $admin;
}

function registerPayload(string $email = 'pendaftar@example.com'): array
{
    return [
        'name' => 'Pendaftar Baru',
        'email' => $email,
        'password' => 'Password-Kuat-123',
        'passwordConfirmation' => 'Password-Kuat-123',
    ];
}

it('menjadikan User sebagai MustVerifyEmail', function () {
    expect(User::factory()->make())->toBeInstanceOf(MustVerifyEmail::class);
});

it('mengirim email verifikasi dan role default terbatas saat registrasi publik', function () {
    Notification::fake();

    Livewire::test(Register::class)
        ->fillForm(registerPayload())
        ->call('register')
        ->assertHasNoFormErrors();

    $user = User::where('email', 'pendaftar@example.com')->firstOrFail();

    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->hasRole(User::DEFAULT_REGISTRATION_ROLE))->toBeTrue()
        ->and($user->getAllPermissions())->toBeEmpty();

    // Tepat satu email: Filament mengirim sendiri, listener Registered milik
    // framework tidak boleh ikut mengirim (kalau ikut, user menerima 2 email).
    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
});

it('tidak mengirim email ganda saat event Registered Laravel dipancarkan', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    event(new Illuminate\Auth\Events\Registered($user));

    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
});

it('memakai template email verifikasi berbahasa Indonesia dengan link panel', function () {
    $user = User::factory()->unverified()->create(['name' => 'Budi Santoso']);

    $notification = app(VerifyEmail::class);
    $notification->url = Filament::getVerifyEmailUrl($user);

    $mail = $notification->toMail($user);

    expect($mail->subject)->toBe('Verifikasi Alamat Email Anda — '.config('app.name'))
        ->and($mail->view)->toBe('emails.verify-email')
        ->and($mail->viewData['verificationUrl'])->toContain('/email-verification/verify/');

    $html = view('emails.verify-email', $mail->viewData)->render();

    expect($html)->toContain('Budi Santoso')
        ->toContain('Verifikasi Email Saya')
        ->toContain(e($notification->url));
});

it('memberi tahu admin bahwa ada pendaftar baru', function () {
    Notification::fake();

    $admin = verifiedEmailAdmin();

    Livewire::test(Register::class)
        ->fillForm(registerPayload('pendaftar2@example.com'))
        ->call('register')
        ->assertHasNoFormErrors();

    $registered = User::where('email', 'pendaftar2@example.com')->firstOrFail();

    $notification = AppNotification::query()
        ->where('user_id', $admin->id)
        ->where('type', 'user_registered')
        ->first();

    expect($notification)->not->toBeNull()
        ->and($notification->data['registered_user_id'])->toBe($registered->id);
});

it('menahan user yang belum verifikasi di halaman verifikasi email', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/admin')
        ->assertRedirect(route('filament.admin.auth.email-verification.prompt'));
});

it('mengizinkan user terverifikasi masuk panel', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/admin')
        ->assertOk();
});

it('menandai email terverifikasi ketika link verifikasi diklik', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(Filament::getVerifyEmailUrl($user))
        ->assertRedirect();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('langsung memverifikasi user yang dibuat admin', function () {
    $admin = verifiedEmailAdmin('view_any_user', 'create_user');

    $this->actingAs($admin);

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Karyawan Baru',
            'email' => 'karyawan@example.com',
            'password' => 'Password-Kuat-123',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = User::where('email', 'karyawan@example.com')->firstOrFail();

    expect($created->hasVerifiedEmail())->toBeTrue();
});

it('tidak memberi akses data apa pun ke pendaftar dengan role default', function () {
    $user = User::factory()->create();
    $user->assignRole(User::DEFAULT_REGISTRATION_ROLE);

    $this->actingAs($user)->get('/admin')->assertOk();
    $this->actingAs($user)->get('/admin/users')->assertForbidden();
    $this->actingAs($user)->get('/admin/projects')->assertForbidden();
    // Halaman analitik global tidak boleh menampilkan daftar seluruh user.
    $this->actingAs($user)->get('/admin/leaderboard')->assertForbidden();
});

it('tetap mengizinkan user dengan izin tiket melihat leaderboard', function () {
    $member = User::factory()->create();
    Permission::firstOrCreate(['name' => 'view_any_ticket']);
    $member->givePermissionTo('view_any_ticket');

    $this->actingAs($member)->get('/admin/leaderboard')->assertOk();
});

it('membuat user Google langsung terverifikasi dengan password dan role default', function () {
    $socialiteUser = (new Laravel\Socialite\Two\User)->map([
        'id' => 'google-123',
        'name' => 'Google User',
        'email' => 'google@example.com',
    ]);

    $provider = Mockery::mock(Laravel\Socialite\Contracts\Provider::class);
    $provider->shouldReceive('user')->andReturn($socialiteUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $this->get('/auth/google/callback')->assertRedirect('/admin');

    $user = User::where('email', 'google@example.com')->firstOrFail();

    expect($user->hasVerifiedEmail())->toBeTrue()
        ->and(str_starts_with((string) $user->password, '$2y$'))->toBeTrue()
        ->and($user->hasRole(User::DEFAULT_REGISTRATION_ROLE))->toBeTrue();
});
