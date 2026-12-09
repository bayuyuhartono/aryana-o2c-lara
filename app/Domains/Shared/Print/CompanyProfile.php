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
            'logo_path' => (string) config('company.logo_path'),
        ];
    }
}
