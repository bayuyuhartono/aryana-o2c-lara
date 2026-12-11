<?php

namespace App\Domains\Shared\Print;

/**
 * The company letterhead from config/company.php.
 */
final class CompanyProfile
{
    /**
     * The client's company name. Real data, so app:preflight does not treat it as dummy.
     */
    public const string NAME = 'PT Aryana Catur Mandiri';

    /**
     * The built-in DUMMY letterhead details (fictional address, contact, tax number, bank accounts and logo).
     * config/company.php uses these as the defaults, and app:preflight compares against them, so the dummy
     * values live in this one place.
     */
    public const string DUMMY_ADDRESS = 'Jl. Industri Raya No. 17, Kawasan Industri Jababeka, Cikarang, Bekasi 17530';

    public const string DUMMY_PHONE = '(021) 8990-1234';

    public const string DUMMY_EMAIL = 'info@acm.example';

    public const string DUMMY_NPWP = '01.234.567.8-901.000';

    public const string DUMMY_BANK_ACCOUNTS = 'BCA 1234567890 a.n. PT Aryana Catur Mandiri|Mandiri 1230004567890 a.n. PT Aryana Catur Mandiri';

    public const string DUMMY_LOGO_PATH = 'resources/images/company-logo.png';

    /**
     * SHA-256 of the dummy logo file. Compared by content, so a renamed or copied dummy logo is still caught.
     */
    public const string DUMMY_LOGO_SHA256 = '4eb8788761b4e95bc23abcc0aab0398f0e47f2f7b6a39372c1a14c2e67c7f205';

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
     * The letterhead fields that still hold the built-in dummy data: any of "address", "phone", "email", "npwp", "bank_accounts", "logo".
     *
     * @return list<string>
     */
    public static function dummyFields(): array
    {
        $profile = self::toArray();
        $dummy = [];

        foreach (['address' => self::DUMMY_ADDRESS, 'phone' => self::DUMMY_PHONE, 'email' => self::DUMMY_EMAIL] as $field => $dummyValue) {
            if (trim((string) config("company.{$field}")) === $dummyValue) {
                $dummy[] = $field;
            }
        }

        if (trim((string) config('company.npwp')) === self::DUMMY_NPWP) {
            $dummy[] = 'npwp';
        }

        if (trim((string) config('company.bank_accounts')) === self::DUMMY_BANK_ACCOUNTS) {
            $dummy[] = 'bank_accounts';
        }

        if ($profile['logo_path'] !== '' && hash_file('sha256', $profile['logo_path']) === self::DUMMY_LOGO_SHA256) {
            $dummy[] = 'logo';
        }

        return $dummy;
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
