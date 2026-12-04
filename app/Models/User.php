<?php

namespace App\Models;

use App\Notifications\VerifyEmail;
use Database\Factories\UserFactory;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;
use Throwable;

class User extends Authenticatable implements FilamentUser, MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, MustVerifyEmailTrait, Notifiable;

    /**
     * Role default untuk pendaftar publik (tanpa permission apa pun).
     * Hak akses dinaikkan manual oleh admin lewat menu Users.
     */
    public const DEFAULT_REGISTRATION_ROLE = 'pending_user';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'password',
        'google_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_members')
            ->withTimestamps();
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function assignedTickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'ticket_users');
    }

    public function createdTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'created_by');
    }

    public function isAssignedToTicket(Ticket $ticket): bool
    {
        return $this->assignedTickets()->where('ticket_id', $ticket->id)->exists();
    }

    public function assignToTicket(Ticket $ticket): void
    {
        $this->assignedTickets()->syncWithoutDetaching($ticket->id);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class)->orderBy('created_at', 'desc');
    }

    public function unreadNotifications(): HasMany
    {
        return $this->hasMany(Notification::class)->unread()->orderBy('created_at', 'desc');
    }

    public function getUnreadNotificationsCountAttribute(): int
    {
        return $this->unreadNotifications()->count();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    /**
     * Kirim (atau kirim ulang) email verifikasi memakai link panel admin.
     *
     * Override trait MustVerifyEmail karena route default Laravel
     * ("verification.verify") tidak terdaftar di aplikasi ini — Filament
     * yang menyediakan route bertanda tangan (signed route) tersebut.
     */
    public function sendEmailVerificationNotification(): void
    {
        if ($this->hasVerifiedEmail()) {
            return;
        }

        try {
            $notification = app(VerifyEmail::class);
            $notification->url = Filament::getVerifyEmailUrl($this);

            $this->notify($notification);
        } catch (Throwable $e) {
            Log::error('Gagal mengirim email verifikasi: '.$e->getMessage(), [
                'user_id' => $this->getKey(),
                'email' => $this->email,
            ]);
        }
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /**
     * Satu-satunya tempat pemberian role default pendaftar publik.
     * Dipakai oleh registrasi Filament maupun pendaftaran via Google.
     */
    public function assignDefaultRegistrationRole(): void
    {
        try {
            Role::findOrCreate(self::DEFAULT_REGISTRATION_ROLE);

            $this->assignRole(self::DEFAULT_REGISTRATION_ROLE);
        } catch (Throwable $e) {
            Log::error('Gagal menetapkan role default pendaftar: '.$e->getMessage(), [
                'user_id' => $this->getKey(),
            ]);
        }
    }
}
