<?php

namespace App\Domains\Material\Http\Controllers;

use App\Domains\Material\Actions\CreateMaterial;
use App\Domains\Material\Actions\DeleteMaterial;
use App\Domains\Material\Actions\UpdateMaterial;
use App\Domains\Material\Enums\MaterialUnit;
use App\Domains\Material\Http\Requests\StoreMaterialRequest;
use App\Domains\Material\Http\Requests\UpdateMaterialRequest;
use App\Domains\Material\Models\Material;
use App\Domains\Shared\Exceptions\RecordInUse;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MaterialController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';
        $status = $request->query('status');
        $status = in_array($status, ['active', 'inactive'], true) ? $status : 'all';

        $materials = Material::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('code', "%{$search}%")
                        ->orWhereLike('name', "%{$search}%");
                });
            })
            ->when($status !== 'all', fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        return view('material.index', [
            'materials' => $materials,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('material.create', ['units' => MaterialUnit::cases()]);
    }

    public function store(StoreMaterialRequest $request, CreateMaterial $createMaterial): RedirectResponse
    {
        $material = $createMaterial->handle($request->validated(), $request->user());

        return redirect()->route('materials.show', $material)
            ->with('success', __('Material :name has been created.', ['name' => $material->name]));
    }

    public function show(Material $material): View
    {
        $priceHistories = $material->priceHistories()
            ->with('changedBy')
            ->latest('changed_at')
            ->latest('id')
            ->paginate(15);

        return view('material.show', [
            'material' => $material,
            'priceHistories' => $priceHistories,
        ]);
    }

    public function edit(Material $material): View
    {
        return view('material.edit', [
            'material' => $material,
            'units' => MaterialUnit::cases(),
        ]);
    }

    public function update(UpdateMaterialRequest $request, Material $material, UpdateMaterial $updateMaterial): RedirectResponse
    {
        $updateMaterial->handle($material, $request->validated());

        return redirect()->route('materials.show', $material)
            ->with('success', __('Material :name has been updated.', ['name' => $material->name]));
    }

    public function destroy(Material $material, DeleteMaterial $deleteMaterial): RedirectResponse
    {
        try {
            $deleteMaterial->handle($material);
        } catch (RecordInUse $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('materials.index')
            ->with('success', __('Material :name has been deleted.', ['name' => $material->name]));
    }
}
