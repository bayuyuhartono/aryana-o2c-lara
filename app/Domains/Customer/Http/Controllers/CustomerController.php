<?php

namespace App\Domains\Customer\Http\Controllers;

use App\Domains\Customer\Actions\CreateCustomer;
use App\Domains\Customer\Actions\DeleteCustomer;
use App\Domains\Customer\Actions\UpdateCustomer;
use App\Domains\Customer\Http\Requests\StoreCustomerRequest;
use App\Domains\Customer\Http\Requests\UpdateCustomerRequest;
use App\Domains\Customer\Models\Customer;
use App\Domains\Shared\Exceptions\RecordInUse;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $status = is_string($request->query('status')) ? $request->query('status') : '';

        $customers = Customer::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('code', "%{$search}%")
                ->orWhereLike('company_name', "%{$search}%")))
            ->when(in_array($status, ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->orderBy('company_name')
            ->paginate(15)
            ->withQueryString();

        return view('customer.index', compact('customers', 'search', 'status'));
    }

    public function create(): View
    {
        return view('customer.create');
    }

    public function store(StoreCustomerRequest $request, CreateCustomer $createCustomer): RedirectResponse
    {
        $customer = $createCustomer->handle($request->validated());

        return redirect()->route('customers.show', $customer)
            ->with('success', __('Customer :name has been created.', ['name' => $customer->company_name]));
    }

    public function show(Customer $customer): View
    {
        return view('customer.show', compact('customer'));
    }

    public function edit(Customer $customer): View
    {
        return view('customer.edit', compact('customer'));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer, UpdateCustomer $updateCustomer): RedirectResponse
    {
        $updateCustomer->handle($customer, $request->validated());

        return redirect()->route('customers.show', $customer)
            ->with('success', __('Customer :name has been updated.', ['name' => $customer->company_name]));
    }

    public function destroy(Customer $customer, DeleteCustomer $deleteCustomer): RedirectResponse
    {
        try {
            $deleteCustomer->handle($customer);
        } catch (RecordInUse $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('customers.index')
            ->with('success', __('Customer :name has been deleted.', ['name' => $customer->company_name]));
    }
}
