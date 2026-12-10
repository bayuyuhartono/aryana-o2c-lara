<?php

namespace App\Domains\Shared\Http\Controllers;

use App\Domains\Shared\Print\CompanyProfile;
use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CompanyLogoController extends Controller
{
    private const array ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp'];

    /**
     * The company logo for the sidebar and login page (the file itself lives outside public/). Raster images only.
     */
    public function __invoke(): BinaryFileResponse
    {
        $path = CompanyProfile::toArray()['logo_path'];

        abort_if($path === '' || ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::ALLOWED_EXTENSIONS, true), 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400']);
    }
}
