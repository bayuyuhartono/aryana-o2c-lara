<?php

/*
|--------------------------------------------------------------------------
| Company letterhead
|--------------------------------------------------------------------------
|
| Printed at the top of delivery notes, invoices and receipts. The values come from .env.
| The company name is the client's real name. The other defaults are DUMMY data (fictional address,
| contact, tax number, bank accounts and logo) for development and demos; replace them with the
| client's real data in .env, and replace the logo file, before go-live.
|
| COMPANY_BANK_ACCOUNTS holds one account per line separated by "|", e.g.
| "BCA 123456789 a.n. PT ACM|Mandiri 987654321 a.n. PT ACM".
|
| COMPANY_LOGO_PATH is relative to the project root (default: the dummy logo under
| resources/images) or an absolute path. The logo is only used on A4 PDF prints, never in dot matrix mode.
|
*/

use App\Domains\Shared\Print\CompanyProfile;

return [
    'name' => env('COMPANY_NAME', CompanyProfile::NAME),
    'address' => env('COMPANY_ADDRESS', CompanyProfile::DUMMY_ADDRESS),
    'phone' => env('COMPANY_PHONE', CompanyProfile::DUMMY_PHONE),
    'email' => env('COMPANY_EMAIL', CompanyProfile::DUMMY_EMAIL),
    'npwp' => env('COMPANY_NPWP', CompanyProfile::DUMMY_NPWP),
    'bank_accounts' => env('COMPANY_BANK_ACCOUNTS', CompanyProfile::DUMMY_BANK_ACCOUNTS),
    'logo_path' => env('COMPANY_LOGO_PATH', CompanyProfile::DUMMY_LOGO_PATH),
];
