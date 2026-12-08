{{-- Activate/deactivate and delete buttons for a master data record, following its policy. --}}
@props(['record', 'resource', 'name'])

@can('update', $record)
    @if ($record->is_active)
        <x-ui.confirm-modal
            :id="'deactivate-'.$resource.'-'.$record->getKey()"
            :action="route($resource.'.deactivate', $record)"
            method="PATCH"
            :title="__('Deactivate :name?', ['name' => $name])"
            :message="__('It will no longer be offered in new documents.')"
            :trigger="__('Deactivate')"
            :confirm="__('Yes, deactivate')"
            trigger-class="btn btn-warning btn-soft btn-sm"
            confirm-class="btn btn-warning"
        />
    @else
        <x-ui.confirm-modal
            :id="'activate-'.$resource.'-'.$record->getKey()"
            :action="route($resource.'.activate', $record)"
            method="PATCH"
            :title="__('Activate :name?', ['name' => $name])"
            :message="__('It will be offered in new documents again.')"
            :trigger="__('Activate')"
            :confirm="__('Yes, activate')"
            trigger-class="btn btn-success btn-soft btn-sm"
            confirm-class="btn btn-success"
        />
    @endif
@endcan

@can('delete', $record)
    <x-ui.confirm-modal
        :id="'delete-'.$resource.'-'.$record->getKey()"
        :action="route($resource.'.destroy', $record)"
        :title="__('Delete :name?', ['name' => $name])"
    />
@endcan
