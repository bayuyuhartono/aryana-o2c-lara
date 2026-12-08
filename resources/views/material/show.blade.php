<x-layouts.app :title="$material->name">
    <x-ui.page-header :title="$material->name" :subtitle="$material->code">
        <a href="{{ route('materials.index') }}" class="btn btn-ghost btn-sm">{{ __('Back') }}</a>
        @include('material._actions')
    </x-ui.page-header>

    <div class="card border border-base-300 bg-base-100">
        <dl class="card-body grid gap-4 sm:grid-cols-4">
            <div>
                <dt class="text-muted">{{ __('Unit') }}</dt>
                <dd class="font-medium">{{ $material->unit->label() }}</dd>
            </div>
            <div>
                <dt class="text-muted">{{ __('Stock') }}</dt>
                <dd class="font-medium">{{ $material->formatted_stock ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-muted">{{ __('Latest price') }}</dt>
                <dd class="font-medium">{{ App\Domains\Shared\Support\Rupiah::format($material->latest_price) }}</dd>
            </div>
            <div>
                <dt class="text-muted">{{ __('Status') }}</dt>
                <dd>@include('material._status')</dd>
            </div>
        </dl>
    </div>

    @can('update', $material)
        <form method="POST" action="{{ route('materials.price.update', $material) }}" class="card border border-base-300 bg-base-100">
            @csrf
            @method('PUT')
            <div class="card-body">
                <h2 class="card-title">{{ __('Change price') }}</h2>
                <div class="max-w-sm">
                    <x-ui.field name="new_price" :label="__('New price')" type="number" step="1" min="0" required />
                </div>
                <div class="card-actions">
                    <button type="submit" class="btn btn-primary">{{ __('Change price') }}</button>
                </div>
            </div>
        </form>
    @endcan

    <h2 class="text-lg font-bold">{{ __('Price history') }}</h2>

    <x-ui.table :empty="$priceHistories->isEmpty()" :empty-message="__('No price changes yet.')">
        <x-slot:head>
            <th>{{ __('Date') }}</th>
            <th class="text-right">{{ __('Old price') }}</th>
            <th class="text-right">{{ __('New price') }}</th>
            <th>{{ __('Source') }}</th>
            <th>{{ __('Changed by') }}</th>
        </x-slot:head>

        @foreach ($priceHistories as $history)
            <tr>
                <td class="whitespace-nowrap">{{ $history->changed_at->format('d/m/Y H:i') }}</td>
                <td class="text-right whitespace-nowrap">{{ $history->old_price === null ? '—' : App\Domains\Shared\Support\Rupiah::format($history->old_price) }}</td>
                <td class="text-right whitespace-nowrap">{{ App\Domains\Shared\Support\Rupiah::format($history->new_price) }}</td>
                <td>{{ $history->source->label() }}</td>
                <td>{{ $history->changedBy?->name ?? '—' }}</td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $priceHistories->links() }}
</x-layouts.app>
