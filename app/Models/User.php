<?php

namespace App\Models;

use App\Enums\UserApprovalStatus;
use App\Events\UserApprovalStatusChanged;
use App\Events\UserRegistered;
use App\Notifications\CustomResetPassword;
use App\Notifications\CustomVerifyEmail;
use App\Traits\HasUserStamps;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Concerns\InteractsWithPasskeys;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements HasPasskeys, MustVerifyEmail
{
    use HasFactory, HasRoles, InteractsWithPasskeys, Notifiable;
    use HasUserStamps;

    protected $fillable = [
        'name',
        'email',
        'google_id',
        'password',
        'pending_email',
        'owner_id',
        'phone',
        'position',
        'is_active',
        'approval_status',
        'approved_at',
        'approved_by',
        'rejected_at',
        'rejected_by',
        'rejection_reason',
        'email_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'approval_status' => UserApprovalStatus::class,
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /**
     * Broadcast lifecycle events ke channel private users.management agar
     * halaman Manajemen User realtime:
     * - UserRegistered: setiap create (badge bisa naik).
     * - UserApprovalStatusChanged: approval_status berubah (approve/reject)
     *   atau user dihapus (badge turun).
     * Wrapped in try/catch — server Reverb mati tidak boleh merusak
     * registrasi, approval, seeding, atau API sync.
     */
    protected static function booted(): void
    {
        static::created(function (User $user): void {
            try {
                // event() (bukan broadcast()) agar kegagalan broadcasting muncul
                // di dalam call ini dan bisa ditangkap — broadcast() hanya
                // menunda pengiriman ke destructor PendingBroadcast.
                event(new UserRegistered($user));
            } catch (\Throwable $e) {
                Log::warning('UserRegistered broadcast failed', [
                    'user_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
            }
        });

        static::updated(function (User $user): void {
            if (! $user->wasChanged('approval_status')) {
                return;
            }

            try {
                event(new UserApprovalStatusChanged($user));
            } catch (\Throwable $e) {
                Log::warning('UserApprovalStatusChanged broadcast failed', [
                    'user_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
            }
        });

        static::deleted(function (User $user): void {
            try {
                event(new UserApprovalStatusChanged($user, deleted: true));
            } catch (\Throwable $e) {
                Log::warning('UserApprovalStatusChanged broadcast failed', [
                    'user_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
            }
        });
    }

    // Relationships
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }

    /**
     * Scope akses data kapal: semua data kapal bila punya izin
     * laporan_view_all_data_kapal, selain itu hanya kapal milik owner user.
     */
    public function canAccessDataKapal(DataKapal $dataKapal): bool
    {
        return $this->can('laporan_view_all_data_kapal')
            || $dataKapal->owner_id === $this->owner_id;
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function chats(): BelongsToMany
    {
        return $this->belongsToMany(Chat::class, 'chat_participants')
            ->withPivot('last_read_at')
            ->withTimestamps();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function laporanHarian(): HasMany
    {
        return $this->hasMany(LaporanHarian::class);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByRole($query, string $role)
    {
        return $query->role($role);
    }

    public function scopeByOwner($query, int $ownerId)
    {
        return $query->where('owner_id', $ownerId);
    }

    public function scopePendingApproval($query)
    {
        return $query->where('approval_status', UserApprovalStatus::Pending);
    }

    public function scopeApproved($query)
    {
        return $query->where('approval_status', UserApprovalStatus::Approved);
    }

    public function scopeRejected($query)
    {
        return $query->where('approval_status', UserApprovalStatus::Rejected);
    }

    // Accessors
    public function getIsAdminAttribute(): bool
    {
        return $this->hasRole(['super admin', 'admin']);
    }

    public function getIsPendingAttribute(): bool
    {
        return $this->approval_status === UserApprovalStatus::Pending;
    }

    public function getIsApprovedAttribute(): bool
    {
        return $this->approval_status === UserApprovalStatus::Approved;
    }

    public function getIsRejectedAttribute(): bool
    {
        return $this->approval_status === UserApprovalStatus::Rejected;
    }

    public function getFullNameAttribute(): string
    {
        return $this->name.($this->position ? " ({$this->position})" : '');
    }

    /**
     * Get the email address that should be used for verification.
     */
    public function getEmailForVerification()
    {
        // Use pending_email if exists, otherwise use current email
        return $this->pending_email ?? $this->email;
    }

    /**
     * Send the email verification notification.
     */
    public function sendEmailVerificationNotification(): void
    {
        // Determine which email to send to
        $emailTo = $this->pending_email ?? $this->email;

        // Send notification directly to the specific email
        \Illuminate\Support\Facades\Notification::route('mail', $emailTo)
            ->notify(new CustomVerifyEmail($this));
    }

    /**
     * Send the password reset notification.
     */
    public function sendPasswordResetNotification($token): void
    {
        // Determine which email to send to
        $emailTo = $this->pending_email ?? $this->email;

        // Send notification directly to the specific email
        \Illuminate\Support\Facades\Notification::route('mail', $emailTo)
            ->notify(new CustomResetPassword($token, $this));
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }
}
