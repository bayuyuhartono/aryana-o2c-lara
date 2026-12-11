{{--
    In-app user guide. $html and $sections come from App\Domains\Shared\Support\UserGuide (resources/docs/user-guide.md).
    Contents: a collapsible list above the text on small screens, a sticky column beside it on large screens.
--}}
<x-layouts.app :title="__('User guide')">
    <x-ui.page-header :title="__('User guide')" :subtitle="__('How to use ACM O2C, from quotation to payment.')" />

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-start">
        <nav aria-label="{{ __('Contents') }}" class="lg:sticky lg:top-20" data-guide-toc>
            <details class="card border border-base-300 bg-base-100 lg:hidden">
                <summary class="cursor-pointer px-4 py-3 font-semibold">{{ __('Contents') }}</summary>
                <ul class="menu w-full px-2 pb-3">
                    @foreach ($sections as $section)
                        <li><a href="#{{ $section['id'] }}">{{ $section['title'] }}</a></li>
                    @endforeach
                </ul>
            </details>

            <div class="card hidden border border-base-300 bg-base-100 lg:block">
                <p class="px-4 pt-4 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('Contents') }}</p>
                <ul class="menu menu-sm w-full px-2 pb-3">
                    @foreach ($sections as $section)
                        <li><a href="#{{ $section['id'] }}">{{ $section['title'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        </nav>

        <article class="card min-w-0 border border-base-300 bg-base-100">
            <div class="guide-content min-w-0 p-5 sm:p-8" data-guide-content>
                {!! $html !!}
            </div>
        </article>
    </div>
</x-layouts.app>
