<?php

namespace App\Domains\Shared\Print;

/**
 * The company letterhead from config/company.php.
 */
final class CompanyProfile
{
    /**
     * @return array{name: string, address: string, phone: string, email: string, npwp: string, bank_accounts: list<string>, logo_path: string}
     */
    public static function toArray(): array
    {
        return [
            'name' => (string) config('company.name'),
            'address' => (string) config('company.address'),
            'phone' => (string) config('company.phone'),
            'email' => (string) config('company.email'),
            'npwp' => (string) config('company.npwp'),
            'bank_accounts' => array_values(array_filter(array_map('trim', explode('|', (string) config('company.bank_accounts'))))),
            'logo_path' => self::resolveLogoPath((string) config('company.logo_path')),
        ];
    }

    /**
     * Absolute path of the logo file, or an empty string when none is configured or the file does not exist.
     * A relative path is taken from the project root; an absolute path is used as it is.
     */
    private static function resolveLogoPath(string $path): string
    {
        $path = trim($path);

        if ($path === '') {
            return '';
        }

        $absolute = str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1 ? $path : base_path($path);

        return is_file($absolute) ? $absolute : '';
    }
}
