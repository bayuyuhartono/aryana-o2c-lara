<?php

namespace App\Domains\Reporting\Http\Requests;

class ReportExportRequest extends ReportRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return parent::rules() + ['format' => ['required', 'in:xlsx,pdf']];
    }
}
