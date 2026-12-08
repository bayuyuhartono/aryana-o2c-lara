{{--
    Confirmation modal for risky actions (delete, void, deactivate, ...).
    <x-ui.confirm-modal id="delete-order-1" :action="route('orders.destroy', $order)" />
    <x-ui.confirm-modal id="void-invoice" :action="route('invoices.void', $invoice)" method="POST"
        :title="__('Void invoice?')" :trigger="__('Void')" :confirm="__('Yes, void')" />
--}}
@props([
    'id',
    'action',
    'method' => 'DELETE',
    'title' => null,
    'message' => null,
    'trigger' => null,
    'confirm' => null,
    'triggerClass' => 'btn btn-error btn-soft btn-sm',
    'confirmClass' => 'btn btn-error',
])

<button type="button" class="{{ $triggerClass }}" onclick="document.getElementById('{{ $id }}').showModal()">{{ $trigger ?? __('Delete') }}</button>

<dialog id="{{ $id }}" class="modal" aria-labelledby="{{ $id }}-title">
    <div class="modal-box">
        <h3 id="{{ $id }}-title" class="text-lg font-bold">{{ $title ?? __('Are you sure you want to delete this?') }}</h3>
        <p class="py-4 text-muted">{{ $message ?? __('This data will be deleted permanently.') }}</p>
        {{ $slot }}
        <div class="modal-action">
            <form method="dialog">
                <button class="btn btn-ghost">{{ __('Cancel') }}</button>
            </form>
            <form method="POST" action="{{ $action }}">
                @csrf
                @unless (strtoupper($method) === 'POST')
                    @method($method)
                @endunless
                <button type="submit" class="{{ $confirmClass }}">{{ $confirm ?? __('Delete') }}</button>
            </form>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop">
        <button>{{ __('Close') }}</button>
    </form>
</dialog>
