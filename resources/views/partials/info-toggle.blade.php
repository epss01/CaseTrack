<button type="button" class="btn info-toggle-btn icon-control" data-bs-toggle="collapse"
        data-bs-target="#{{ $helpId }}" aria-controls="{{ $helpId }}" aria-expanded="false"
        aria-label="{{ $helpLabel }}" title="{{ $helpLabel }}" data-ui-tooltip>
    @include('partials.icon', ['name' => 'info'])
</button>
