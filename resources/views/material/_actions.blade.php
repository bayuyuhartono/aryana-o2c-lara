@can('update', $material)
    <a href="{{ route('materials.edit', $material) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
    @if ($material->is_active)
        <x-ui.confirm-modal
            :id="'deactivate-material-'.$material->id"
            :action="route('materials.deactivate', $material)"
            method="PATCH"
            :title="__('Deactivate material?')"
            :message="__(':name will no longer be available for new documents.', ['name' => $material->name])"
            :trigger="__('Deactivate')"
            :confirm="__('Yes, deactivate')"
            trigger-class="btn btn-warning btn-soft btn-sm"
            confirm-class="btn btn-warning"
        />
    @else
        <x-ui.confirm-modal
            :id="'activate-material-'.$material->id"
            :action="route('materials.activate', $material)"
            method="PATCH"
            :title="__('Activate material?')"
            :message="__(':name will be available for new documents again.', ['name' => $material->name])"
            :trigger="__('Activate')"
            :confirm="__('Yes, activate')"
            trigger-class="btn btn-success btn-soft btn-sm"
            confirm-class="btn btn-success"
        />
    @endif
@endcan
@can('delete', $material)
    <x-ui.confirm-modal :id="'delete-material-'.$material->id" :action="route('materials.destroy', $material)" />
@endcan
