<?php

namespace App\Domains\Customer\Actions;

use App\Domains\Customer\Models\Customer;
use App\Domains\Shared\Actions\DeleteUnusedRecord;
use App\Domains\Shared\Exceptions\RecordInUse;

class DeleteCustomer
{
    public function __construct(private DeleteUnusedRecord $deleteUnusedRecord) {}

    /**
     * @throws RecordInUse when the customer is still referenced by documents (FK restrict in later phases).
     */
    public function handle(Customer $customer): void
    {
        $this->deleteUnusedRecord->handle($customer);
    }
}
