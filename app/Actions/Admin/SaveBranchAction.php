<?php

namespace App\Actions\Admin;

use App\Models\Branch;

/** Normalizes the branch code before persisting. */
class SaveBranchAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Branch $branch = null): Branch
    {
        if (isset($data['code']) && is_string($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));
        }

        $branch ??= new Branch;
        $branch->fill($data)->save();

        return $branch;
    }
}
