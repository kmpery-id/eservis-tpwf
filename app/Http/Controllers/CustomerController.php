<?php

namespace App\Http\Controllers;

use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(private readonly CustomerService $customers) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $selectedParam = $request->query('selected');
        $selectedCustomer = is_string($selectedParam) && ctype_digit($selectedParam)
            ? $this->customers->findDetail((int) $selectedParam)
            : null;

        return view('customers.index', [
            'customers' => $this->customers->paginate($q),
            'selectedCustomer' => $selectedCustomer,
            'q' => $q,
        ]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $customer = $this->customers->create($request->validated());

        return redirect()
            ->route('customers.index', ['selected' => $customer->id])
            ->with('status', 'Pelanggan berhasil ditambahkan.');
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $updated = $this->customers->update($customer, $request->validated());

        return redirect()
            ->route('customers.index', ['selected' => $updated->id])
            ->with('status', 'Perubahan pelanggan berhasil disimpan.');
    }
}
