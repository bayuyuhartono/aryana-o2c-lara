@if (session('success'))
    <div role="alert" class="alert alert-success alert-soft">
        <span>{{ session('success') }}</span>
    </div>
@endif

@if (session('error'))
    <div role="alert" class="alert alert-error alert-soft">
        <span>{{ session('error') }}</span>
    </div>
@endif
