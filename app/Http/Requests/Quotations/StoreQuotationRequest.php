<?php

namespace App\Http\Requests\Quotations;

class StoreQuotationRequest extends CalculateQuotationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
