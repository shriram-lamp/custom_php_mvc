<?php

class PasswordPolicy
{
    public const DESCRIPTION = 'At least 8 characters, letters and numbers only, with at least one uppercase letter.';
    public const PATTERN = '(?=.*[0-9])(?=.*[A-Z])[A-Za-z0-9]{8,}';

    /**
     * Returns null if the password satisfies the policy, otherwise a user-facing error message.
     */
    public static function validate(string $password): ?string
    {
        if (strlen($password) < 8) {
            return 'Password must be at least 8 characters long.';
        }
        if (!preg_match('/^[A-Za-z0-9]+$/', $password)) {
            return 'Password must contain only letters and numbers.';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            return 'Password must contain at least one uppercase letter.';
        }
        if (!preg_match('/[0-9]/', $password)) {
            return 'Password must contain at least one number.';
        }
        return null;
    }
}
