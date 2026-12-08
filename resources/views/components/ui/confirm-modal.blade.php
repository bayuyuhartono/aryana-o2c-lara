{{--
    Modal konfirmasi untuk aksi berisiko (hapus, void, dsb.).
    <x-ui.confirm-modal id="delete-order-1" :action="route('orders.destroy', $order)" />
    <x-ui.confirm-modal id="void-invoice" :action="route('invoices.void', $invoice)" method="POST"
        title="Void invoice?" trigger="Void" confirm="Ya, void" />
--}}
@props([
    'id',
    'action',
    'method' => 'DELETE',
    'title' => 'Yakin hapus?',
    'message' => 'Data ini akan dihapus permanen.',
    'trigger' => 'Hapus',
    'confirm' => 'Hapus',
    'triggerClass' => 'btn btn-error btn-soft btn-sm',
])

<button type="button" class="{{ $triggerClass }}" onclick="document.getElementById('{{ $id }}').showModal()">{{ $trigger }}</button>

<dialog id="{{ $id }}" class="modal" aria-labelledby="{{ $id }}-title">
    <div class="modal-box">
        <h3 id="{{ $id }}-title" class="text-lg font-bold">{{ $title }}</h3>
        <p class="py-4 text-muted">{{ $message }}</p>
        {{ $slot }}
        <div class="modal-action">
            <form method="dialog">
                <button class="btn btn-ghost">Batal</button>
            </form>
            <form method="POST" action="{{ $action }}">
                @csrf
                @unless (strtoupper($method) === 'POST')
                    @method($method)
                @endunless
                <button type="submit" class="btn btn-error">{{ $confirm }}</button>
            </form>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop">
        <button>Tutup</button>
    </form>
</dialog>
