<x-layouts.app :title="__('Materials')">
    <x-ui.page-header :title="__('Materials')">
        @can('create', App\Domains\Material\Models\Material::class)
            <a href="{{ route('materials.create') }}" class="btn btn-primary">{{ __('+ New material') }}</a>
        @endcan
    </x-ui.page-header>

    <form method="GET" action="{{ route('materials.index') }}" class="filter-bar flex flex-wrap gap-2" role="search">
        <label for="search" class="sr-only">{{ __('Search materials') }}</label>
        <input id="search" type="search" name="search" value="{{ $search }}" placeholder="{{ __('Search by code or name') }}" class="input" />
        <label for="status" class="sr-only">{{ __('Status') }}</label>
        <select id="status" name="status" class="select w-auto">
            <option value="all" @selected($status === 'all')>{{ __('All') }}</option>
            <option value="active" @selected($status === 'active')>{{ __('Active') }}</option>
            <option value="inactive" @selected($status === 'inactive')>{{ __('Inactive') }}</option>
        </select>
        <button type="submit" class="btn btn-primary">{{ __('Search') }}</button>
        @if ($search !== '' || $status !== 'all')
            <a href="{{ route('materials.index') }}" class="btn btn-ghost">{{ __('Reset') }}</a>
        @endif
    </form>

    <x-ui.table :empty="$materials->isEmpty()" :empty-message="$search !== '' || $status !== 'all' ? __('No materials match your search.') : __('No materials yet.')">
        <x-slot:head>
            <th>{{ __('Code') }}</th>
            <th>{{ __('Name') }}</th>
            <th>{{ __('Unit') }}</th>
            <th class="text-right">{{ __('Stock') }}</th>
            <th class="text-right">{{ __('Latest price') }}</th>
            <th>{{ __('Status') }}</th>
            <th><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        @foreach ($materials as $material)
            <tr>
                <td class="font-medium whitespace-nowrap">
                    <a href="{{ route('materials.show', $material) }}" class="link link-hover">{{ $material->code }}</a>
                </td>
                <td>{{ $material->name }}</td>
                <td>{{ $material->unit->label() }}</td>
                <td class="text-right">{{ $material->formatted_stock ?? '—' }}</td>
                <td class="text-right whitespace-nowrap">{{ App\Domains\Shared\Support\Rupiah::format($material->latest_price) }}</td>
                <td>@include('material._status')</td>
                <td>
                    <div class="flex justify-end gap-2">
                        <a href="{{ route('materials.show', $material) }}" class="btn btn-ghost btn-sm">{{ __('View') }}</a>
                        @include('material._actions')
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $materials->links() }}
</x-layouts.app>
