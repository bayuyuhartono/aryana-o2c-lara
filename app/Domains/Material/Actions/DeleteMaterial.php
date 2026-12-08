<?php

namespace App\Domains\Material\Actions;

use App\Domains\Material\Models\Material;
use App\Domains\Shared\Actions\DeleteUnusedRecord;
use App\Domains\Shared\Exceptions\RecordInUse;

class DeleteMaterial
{
    public function __construct(private DeleteUnusedRecord $deleteUnusedRecord) {}

    /**
     * @throws RecordInUse when the material is still used in a product BOM or a document.
     */
    public function handle(Material $material): void
    {
        $this->deleteUnusedRecord->handle($material);
    }
}
