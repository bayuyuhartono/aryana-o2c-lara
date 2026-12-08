{{--
    <x-ui.table :empty="$orders->isEmpty()" :empty-message="__('No orders yet.')">
        <x-slot:head><th>No.</th><th>Status</th></x-slot:head>
        @foreach ($orders as $order) <tr>…</tr> @endforeach
    </x-ui.table>
--}}
@props([
    'empty' => false,
    'emptyMessage' => null,
])

<div {{ $attributes->class(['card bg-base-100 border border-base-300']) }}>
    <div class="card-body p-0">
        @if ($empty)
            <div class="p-10 text-center text-muted">
                {{ $emptyMessage ?? __('No data yet.') }}
                {{ $emptyAction ?? '' }}
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="table table-zebra">
                    @isset($head)
                        <thead>
                            <tr>{{ $head }}</tr>
                        </thead>
                    @endisset
                    <tbody>
                        {{ $slot }}
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
