<x-layouts.app :title="__('Reports')">
    <x-ui.page-header :title="__('Reports')" :subtitle="__('Pick a report to filter, view and export.')" />

    @forelse ($groups as $entry)
        <section class="mt-6">
            <h2 class="mb-3 text-lg font-semibold">{{ $entry['group']->label() }}</h2>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($entry['reports'] as $report)
                    <a href="{{ route('reports.show', $report->key()) }}" class="card border border-base-300 bg-base-100 transition hover:border-primary">
                        <div class="card-body p-5">
                            <h3 class="card-title text-base">{{ $report->title() }}</h3>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @empty
        <div class="card mt-6 border border-base-300 bg-base-100">
            <div class="card-body items-center p-10 text-center text-muted">{{ __('No reports are available yet.') }}</div>
        </div>
    @endforelse
</x-layouts.app>
