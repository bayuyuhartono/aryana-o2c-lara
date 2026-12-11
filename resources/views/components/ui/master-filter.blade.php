{{-- Search + active/inactive filter used by master data index pages. --}}
@props(['action', 'search' => '', 'status' => '', 'placeholder'])

<form method="GET" action="{{ $action }}" class="filter-bar flex flex-wrap items-center gap-2" role="search">
    <label for="search" class="sr-only">{{ __('Search') }}</label>
    <input id="search" type="search" name="search" value="{{ $search }}" placeholder="{{ $placeholder }}" class="input" />

    <label for="status" class="sr-only">{{ __('Status') }}</label>
    <select id="status" name="status" class="select w-40">
        <option value="">{{ __('All statuses') }}</option>
        <option value="active" @selected($status === 'active')>{{ __('Active') }}</option>
        <option value="inactive" @selected($status === 'inactive')>{{ __('Inactive') }}</option>
    </select>

    <button type="submit" class="btn btn-primary">{{ __('Search') }}</button>
    @if ($search !== '' || $status !== '')
        <a href="{{ $action }}" class="btn btn-ghost">{{ __('Reset') }}</a>
    @endif
</form>
