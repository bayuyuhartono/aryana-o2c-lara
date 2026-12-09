<?php

/*
|--------------------------------------------------------------------------
| Company letterhead
|--------------------------------------------------------------------------
|
| Printed at the top of delivery notes, invoices and receipts. The values come from .env.
| The defaults below are DUMMY data (a fictional company and logo) for development and demos;
| replace them with the client's real data in .env, and replace the logo file, before go-live.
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
    'name' => env('COMPANY_NAME', CompanyProfile::DUMMY_NAME),
    'address' => env('COMPANY_ADDRESS', 'Jl. Industri Raya No. 17, Kawasan Industri Jababeka, Cikarang, Bekasi 17530'),
    'phone' => env('COMPANY_PHONE', '(021) 8990-1234'),
    'email' => env('COMPANY_EMAIL', 'info@acm.example'),
    'npwp' => env('COMPANY_NPWP', CompanyProfile::DUMMY_NPWP),
    'bank_accounts' => env('COMPANY_BANK_ACCOUNTS', CompanyProfile::DUMMY_BANK_ACCOUNTS),
    'logo_path' => env('COMPANY_LOGO_PATH', CompanyProfile::DUMMY_LOGO_PATH),
];
