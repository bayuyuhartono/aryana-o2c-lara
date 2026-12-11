{{--
    Module menu from docs/plan.md, filtered by the user's permissions. Every item has an icon and a title attribute
    (the tooltip when the sidebar is collapsed to icons). $pendingPaymentCount comes from the Payment domain's view
    composer and is null for users who cannot verify payments.
--}}
@php
    $user = auth()->user();

    $link = fn (string $route, string $pattern, string $icon, string $label): array => compact('route', 'pattern', 'icon', 'label');

    $transactionLinks = array_filter([
        'quotation.read' => $link('quotations.index', 'quotations.*', 'document-text', __('Quotations')),
        'purchase_order.read' => $link('purchase-orders.index', 'purchase-orders.*', 'clipboard-document-list', __('Purchase Orders')),
        'delivery.read' => $link('delivery-notes.index', 'delivery-notes.*', 'truck', __('Delivery Notes')),
        'invoice.read' => $link('invoices.index', 'invoices.*', 'receipt-percent', __('Invoices')),
        'payment.read' => $link('payments.index', 'payments.*', 'banknotes', __('Payments')),
    ], fn (string $permission): bool => $user->can($permission), ARRAY_FILTER_USE_KEY);

    $masterDataLinks = array_filter([
        'customer.read' => $link('customers.index', 'customers.*', 'building-office', __('Customers')),
        'material.read' => $link('materials.index', 'materials.*', 'cube', __('Materials')),
        'product.read' => $link('products.index', 'products.*', 'squares-2x2', __('Products')),
    ], fn (string $permission): bool => $user->can($permission), ARRAY_FILTER_USE_KEY);

    $settingsLinks = array_filter([
        'users' => $user->can('viewAny', App\Models\User::class) ? $link('users.index', 'users.*', 'users', __('Users')) : null,
        'roles' => $user->can('viewAny', App\Domains\Access\Models\Role::class) ? $link('roles.index', 'roles.*', 'shield-check', __('Roles & permissions')) : null,
    ]);

    $reportLinks = $user->can('report.read') ? [$link('reports.index', 'reports.*', 'chart-bar', __('Reports'))] : [];
    $dashboardLinks = $user->can('dashboard.read') ? [$link('dashboard', 'dashboard', 'home', __('Dashboard'))] : [];
    $helpLinks = [$link('docs', 'docs', 'book-open', __('User guide'))];

    $sections = array_filter([
        '' => $dashboardLinks,
        __('Transactions') => $transactionLinks,
        __('Reports') => $reportLinks,
        __('Master Data') => $masterDataLinks,
        __('Settings') => $settingsLinks,
        __('Help') => $helpLinks,
    ]);
@endphp

<ul class="menu w-full gap-1 px-3">
    @foreach ($sections as $heading => $links)
        @if ($heading !== '')
            <li class="menu-title sb-label mt-2">{{ $heading }}</li>
        @endif

        @foreach ($links as $item)
            @php($active = request()->routeIs($item['pattern']))
            <li>
                <a href="{{ route($item['route']) }}" title="{{ $item['label'] }}" @if ($active) aria-current="page" @endif @class(['sb-link relative min-h-11 gap-3 lg:min-h-9', 'menu-active' => $active])>
                    <x-ui.icon :name="$item['icon']" />
                    <span class="sb-label flex-1 truncate">{{ $item['label'] }}</span>
                    @if ($item['route'] === 'payments.index' && ($pendingPaymentCount ?? 0) > 0)
                        <span class="sb-badge badge badge-primary badge-sm" data-pending-payments title="{{ __('Payments waiting for verification') }}">{{ $pendingPaymentCount }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    @endforeach
</ul>
