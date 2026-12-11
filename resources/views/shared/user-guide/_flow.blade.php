{{--
    Document flow diagram for the user guide: a row of steps on large screens, a column on small ones.
    The guide content is Indonesian, like the Markdown it sits in.
--}}
@php
    $steps = [
        ['name' => 'Quotation', 'role' => 'oleh Sales', 'note' => 'dikirim ke klien'],
        ['name' => 'Purchase Order', 'role' => 'oleh Sales', 'note' => 'bisa direvisi'],
        ['name' => 'Surat Jalan', 'role' => 'oleh PPIC/Gudang', 'note' => 'boleh bertahap'],
        ['name' => 'Invoice', 'role' => 'oleh Finance', 'note' => 'dari SJ terbit'],
        ['name' => 'Pembayaran', 'role' => 'oleh Finance', 'note' => 'lalu kwitansi'],
    ];
@endphp

<div class="my-6" role="group" aria-label="Alur dokumen" data-guide-flow>
    <ol class="flex flex-col items-stretch gap-2 lg:flex-row lg:items-center">
        @foreach ($steps as $step)
            <li class="flex flex-col items-stretch gap-2 lg:min-w-0 lg:flex-1 lg:flex-row lg:items-center">
                <div class="w-full rounded-box border border-base-300 bg-base-100 px-3 py-3 text-center">
                    <p class="font-semibold">{{ $step['name'] }}</p>
                    <p class="text-xs text-muted">{{ $step['role'] }}</p>
                    <p class="text-xs text-muted">{{ $step['note'] }}</p>
                </div>
                @unless ($loop->last)
                    <span class="self-center text-base-content/40 lg:-rotate-90" aria-hidden="true">&#8595;</span>
                @endunless
            </li>
        @endforeach
    </ol>
    <p class="mt-3 text-sm text-muted">Pesanan tanpa quotation langsung masuk sebagai Purchase Order; langkah setelahnya sama.</p>
</div>
