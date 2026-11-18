<?php

namespace App\Http\Requests\ServiceRequests;

use Illuminate\Foundation\Http\FormRequest;

class ChangeServiceRequestStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'action' => [
                'required',
                'string',
                'in:approve,reject,needs_information,schedule,start,complete,deliver,cancel',
            ],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
