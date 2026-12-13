<?php

namespace App\Services;

use App\Models\User;

class OtpService
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public function generate(): string
    {
        return (string) random_int(100000, 999999);
    }

    public function issue(User $user): string
    {
        $otp = $this->generate();

        $user->forceFill([
            'email_otp' => null,
            'email_otp_hash' => hash('sha256', $otp),
            'email_otp_attempts' => 0,
            'email_otp_expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ])->save();

        return $otp;
    }

    public function verify(User $user, string $otp): bool
    {
        if (! $user->email_otp_hash || $user->email_otp_expires_at === null) {
            return false;
        }

        if (now()->gt($user->email_otp_expires_at)) {
            $this->clear($user);

            return false;
        }

        $attempts = (int) ($user->email_otp_attempts ?? 0);

        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->clear($user);

            return false;
        }

        $user->forceFill(['email_otp_attempts' => $attempts + 1])->save();

        return hash_equals($user->email_otp_hash, hash('sha256', trim($otp)));
    }

    public function clear(User $user): void
    {
        if ($user->email_otp_hash === null && $user->email_otp_expires_at === null) {
            return;
        }

        $user->forceFill([
            'email_otp' => null,
            'email_otp_hash' => null,
            'email_otp_attempts' => 0,
            'email_otp_expires_at' => null,
        ])->save();
    }
}
