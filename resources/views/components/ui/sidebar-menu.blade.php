{{--
    Module menu from docs/plan.md, filtered by the user's permissions.
    Modules that are not built yet are listed as disabled; turn them into links once their routes exist.
--}}
@php
    $upcomingModules = [
        __('Master Data') => [
            'customer.read' => __('Customers'),
            'material.read' => __('Materials'),
            'product.read' => __('Products'),
        ],
        __('Transactions') => [
            'quotation.read' => __('Quotations'),
            'purchase_order.read' => __('Purchase Orders'),
            'delivery.read' => __('Delivery Notes'),
            'invoice.read' => __('Invoices'),
            'payment.read' => __('Payments'),
        ],
        __('Reports') => [
            'report.read' => __('Reports'),
        ],
    ];


    $canSeeUsers = auth()->user()->can('viewAny', App\Models\User::class);
    $canSeeRoles = auth()->user()->can('viewAny', App\Domains\Access\Models\Role::class);
@endphp

<ul class="menu w-full gap-1 px-3">
    <li>
        <a href="{{ route('dashboard') }}" @class(['menu-active' => request()->routeIs('dashboard')])>{{ __('Dashboard') }}</a>
    </li>

    @foreach ($upcomingModules as $group => $items)
        @php($visibleItems = array_filter($items, fn (string $label, string $permission): bool => auth()->user()->can($permission), ARRAY_FILTER_USE_BOTH))
        @if ($visibleItems !== [])
            <li class="menu-title mt-2">{{ $group }}</li>
            @foreach ($visibleItems as $label)
                <li class="menu-disabled">
                    <span class="justify-between">
                        {{ $label }}
                        <span class="badge badge-ghost badge-xs">{{ __('Coming soon') }}</span>
                    </span>
                </li>
            @endforeach
        @endif
    @endforeach


    @if ($canSeeUsers || $canSeeRoles)
        <li class="menu-title mt-2">{{ __('Settings') }}</li>
        @if ($canSeeUsers)
            <li>
                <a href="{{ route('users.index') }}" @class(['menu-active' => request()->routeIs('users.*')])>{{ __('Users') }}</a>
            </li>
        @endif
        @if ($canSeeRoles)
            <li>
                <a href="{{ route('roles.index') }}" @class(['menu-active' => request()->routeIs('roles.*')])>{{ __('Roles & permissions') }}</a>
            </li>
        @endif
    @endif
</ul>
