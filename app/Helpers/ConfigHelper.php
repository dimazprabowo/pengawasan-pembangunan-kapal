<?php

namespace App\Helpers;

use App\Models\SystemConfiguration;
use Carbon\Carbon;

class ConfigHelper
{
    public static function get(string $key, $default = null)
    {
        return SystemConfiguration::get($key, $default);
    }

    /**
     * Registration is open when:
     * 1. registration.deadline has a value (not empty)
     * 2. registration.deadline is_active is true
     * 3. Current date/time is before the deadline
     */
    public static function isRegistrationOpen(): bool
    {
        $deadline = self::getRegistrationDeadline();

        return $deadline !== null && Carbon::now()->lt($deadline);
    }

    /**
     * Get registration deadline as Carbon instance
     * (reads raw value — get() pada datetime mengembalikan Carbon yang sama)
     */
    public static function getRegistrationDeadline(): ?Carbon
    {
        $value = SystemConfiguration::get('registration.deadline');

        if (empty($value)) {
            return null;
        }

        try {
            return $value instanceof Carbon ? $value : Carbon::parse($value);
        } catch (\Exception $e) {
            return null;
        }
    }

    public static function getFormattedRegistrationDeadline(string $format = 'd F Y, H:i'): ?string
    {
        $deadline = self::getRegistrationDeadline();

        return $deadline ? $deadline->translatedFormat($format) : null;
    }

    public static function getRegistrationDaysRemaining(): ?int
    {
        $deadline = self::getRegistrationDeadline();
        if (! $deadline) {
            return null;
        }

        $days = Carbon::now()->diffInDays($deadline, false);

        return max(0, (int) $days);
    }

    public static function shouldShowRegistrationCountdown(): bool
    {
        $days = self::getRegistrationDaysRemaining();

        return $days !== null && $days <= 7;
    }

    public static function getRegistrationClosedMessage(): string
    {
        return SystemConfiguration::get('registration.closed_message', 'Pendaftaran telah ditutup.');
    }

    /**
     * Bila aktif, pendaftar baru harus disetujui admin sebelum bisa login.
     * Bila nonaktif, user langsung aktif setelah registrasi.
     */
    public static function isRegistrationApprovalRequired(): bool
    {
        return (bool) SystemConfiguration::get('registration.requires_approval', true);
    }

    /**
     * Role default yang diberikan ke pendaftar baru
     * (langsung saat aktif, atau setelah di-approve admin).
     */
    public static function getDefaultRegistrationRole(): string
    {
        return SystemConfiguration::get('registration.default_role', 'user');
    }

    public static function getAppName(): string
    {
        return SystemConfiguration::get('app.name', config('app.name', 'SIMPRO'));
    }
}
