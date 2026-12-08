<?php

namespace App\Domains\Customer\Http\Controllers;

use App\Domains\Customer\Actions\UpdateCustomer;
use App\Domains\Customer\Models\Customer;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

class CustomerActivationController extends Controller
{
    public function __construct(private UpdateCustomer $updateCustomer) {}

    public function activate(Customer $customer): RedirectResponse
    {
        $this->updateCustomer->handle($customer, ['is_active' => true]);

        return back()->with('success', __('Customer :name has been activated.', ['name' => $customer->company_name]));
    }

    public function deactivate(Customer $customer): RedirectResponse
    {
        $this->updateCustomer->handle($customer, ['is_active' => false]);

        return back()->with('success', __('Customer :name has been deactivated.', ['name' => $customer->company_name]));
    }
}
