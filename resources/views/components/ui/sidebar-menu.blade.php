{{--
    Module menu from docs/plan.md, filtered by the user's permissions.
    Modules that are not built yet are listed as disabled; turn them into links once their routes exist.
--}}
@php
    $upcomingModules = [
        __('Reports') => [
            'report.read' => __('Reports'),
        ],
    ];

    $masterDataLinks = array_filter(
        [
            'customers' => ['customer.read', __('Customers')],
            'materials' => ['material.read', __('Materials')],
            'products' => ['product.read', __('Products')],
        ],
        fn (array $link): bool => auth()->user()->can($link[0]),
    );

    $canSeeUsers = auth()->user()->can('viewAny', App\Models\User::class);
    $canSeeRoles = auth()->user()->can('viewAny', App\Domains\Access\Models\Role::class);
@endphp

<ul class="menu w-full gap-1 px-3">
    @can('dashboard.read')
        <li>
            <a href="{{ route('dashboard') }}" @class(['menu-active' => request()->routeIs('dashboard')])>{{ __('Dashboard') }}</a>
        </li>
    @endcan

    @php($transactionLinks = array_filter(
        [
            'quotations' => ['quotation.read', __('Quotations')],
            'purchase-orders' => ['purchase_order.read', __('Purchase Orders')],
            'delivery-notes' => ['delivery.read', __('Delivery Notes')],
            'invoices' => ['invoice.read', __('Invoices')],
            'payments' => ['payment.read', __('Payments')],
        ],
        fn (array $link): bool => auth()->user()->can($link[0]),
    ))
    @if ($transactionLinks !== [])
        <li class="menu-title mt-2">{{ __('Transactions') }}</li>
        @foreach ($transactionLinks as $resource => [$permission, $label])
            <li>
                <a href="{{ route($resource.'.index') }}" @class(['menu-active' => request()->routeIs($resource.'.*')])>{{ $label }}</a>
            </li>
        @endforeach
    @endif

    @foreach ($upcomingModules as $group => $items)
        @php($visibleItems = array_filter($items, fn (string $label, string $permission): bool => auth()->user()->can($permission), ARRAY_FILTER_USE_BOTH))
        @if ($visibleItems !== [])
            @unless ($group === __('Transactions') && $transactionLinks !== [])
                <li class="menu-title mt-2">{{ $group }}</li>
            @endunless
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

    @if ($masterDataLinks !== [])
        <li class="menu-title mt-2">{{ __('Master Data') }}</li>
        @foreach ($masterDataLinks as $resource => [$permission, $label])
            <li>
                <a href="{{ route($resource.'.index') }}" @class(['menu-active' => request()->routeIs($resource.'.*')])>{{ $label }}</a>
            </li>
        @endforeach
    @endif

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
