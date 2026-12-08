<?php

namespace App\Domains\Material\Http\Requests;

class UpdateMaterialRequest extends MaterialRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('material'));
    }
}
