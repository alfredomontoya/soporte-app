<?php

namespace App\Actions\Admin;

use App\Models\Customer;
use App\Models\CustomerAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Persists a customer together with the full list of addresses sent by the UI. */
class SaveCustomerAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Customer $customer = null): Customer
    {
        $addresses = is_array($data['addresses'] ?? null) ? $data['addresses'] : [];
        unset($data['addresses']);

        $customer ??= new Customer;

        DB::transaction(function () use ($customer, $data, $addresses): void {
            $customer->fill($data)->save();
            $this->syncAddresses($customer, $addresses);
        });

        return $customer->load(['user', 'addresses']);
    }

    /**
     * @param  array<array-key, mixed>  $addresses
     */
    private function syncAddresses(Customer $customer, array $addresses): void
    {
        $keptIds = [];

        foreach ($addresses as $index => $addressData) {
            if (! is_array($addressData)) {
                throw ValidationException::withMessages([
                    "addresses.{$index}" => 'La dirección enviada no es válida.',
                ]);
            }

            $addressId = isset($addressData['id']) ? (int) $addressData['id'] : null;
            unset($addressData['id']);

            $address = $addressId !== null
                ? $customer->addresses()->whereKey($addressId)->first()
                : new CustomerAddress(['customer_id' => $customer->id]);

            if ($addressId !== null && ! $address instanceof CustomerAddress) {
                throw ValidationException::withMessages([
                    "addresses.{$index}.id" => 'La dirección no pertenece al cliente.',
                ]);
            }

            $address->fill($addressData);
            $address->customer_id = $customer->id;
            $address->save();

            $keptIds[] = $address->id;
        }

        $customer->addresses()->whereNotIn('id', $keptIds)->delete();

        $this->ensureSingleDefaultAddress($customer);
    }

    private function ensureSingleDefaultAddress(Customer $customer): void
    {
        $addresses = $customer->addresses()->orderBy('id')->get();

        if ($addresses->isEmpty()) {
            return;
        }

        $default = $addresses->firstWhere('is_default', true) ?? $addresses->first();

        $customer->addresses()
            ->whereKeyNot($default->getKey())
            ->update(['is_default' => false]);

        if (! $default->is_default) {
            $default->update(['is_default' => true]);
        }
    }
}
