<?php

/*
|--------------------------------------------------------------------------
| Company letterhead
|--------------------------------------------------------------------------
|
| Printed at the top of delivery notes, invoices and receipts. The values come from .env; the
| defaults are placeholders that must be confirmed with the client.
|
| COMPANY_BANK_ACCOUNTS holds one account per line separated by "|", e.g.
| "BCA 123456789 a.n. PT ACM|Mandiri 987654321 a.n. PT ACM".
|
*/

return [
    'name' => env('COMPANY_NAME', 'PT ACM (isi nama perusahaan)'),
    'address' => env('COMPANY_ADDRESS', 'Alamat perusahaan belum diisi'),
    'phone' => env('COMPANY_PHONE', ''),
    'email' => env('COMPANY_EMAIL', ''),
    'npwp' => env('COMPANY_NPWP', ''),
    'bank_accounts' => env('COMPANY_BANK_ACCOUNTS', ''),
    // Optional logo for the A4 PDF only (absolute path); never used in dot matrix mode.
    'logo_path' => env('COMPANY_LOGO_PATH', ''),
];
