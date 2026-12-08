<?php

namespace App\Domains\Material\Http\Controllers;

use App\Domains\Material\Actions\UpdateMaterial;
use App\Domains\Material\Models\Material;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

class MaterialActivationController extends Controller
{
    public function __construct(private UpdateMaterial $updateMaterial) {}

    public function activate(Material $material): RedirectResponse
    {
        $this->updateMaterial->handle($material, ['is_active' => true]);

        return back()->with('success', __('Material :name has been activated.', ['name' => $material->name]));
    }

    public function deactivate(Material $material): RedirectResponse
    {
        $this->updateMaterial->handle($material, ['is_active' => false]);

        return back()->with('success', __('Material :name has been deactivated.', ['name' => $material->name]));
    }
}
