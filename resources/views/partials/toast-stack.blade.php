{{-- Props: none (reads session flash messages) --}}
@php
    $toastFlashes = [];
    foreach ([
        'status' => 'success',
        'success' => 'success',
        'info' => 'info',
        'warning' => 'warning',
        'error' => 'error',
    ] as $flashKey => $toastType) {
        $flashValue = session($flashKey);
        if (is_string($flashValue) && trim($flashValue) !== '') {
            $toastFlashes[] = ['type' => $toastType, 'message' => $flashValue];
        }
    }
@endphp

<div class="ct-toast-stack"
     data-ct-toast-stack
     aria-label="{{ __('Notifications') }}"
     data-toast-stacked="{{ count($toastFlashes) > 1 ? 'true' : 'false' }}">
    @foreach ($toastFlashes as $toast)
        @php
            $isError = $toast['type'] === 'error';
            $iconName = match ($toast['type']) {
                'error', 'warning' => 'alert-triangle',
                'info' => 'info',
                default => 'check-circle',
            };
        @endphp
        <div class="ct-toast ct-toast--{{ $toast['type'] }}"
             data-ct-toast
             data-toast-type="{{ $toast['type'] }}"
             data-toast-message="{{ $toast['message'] }}"
             role="{{ $isError ? 'alert' : 'status' }}"
             aria-live="{{ $isError ? 'assertive' : 'polite' }}"
             aria-atomic="true">
            <span class="ct-toast__icon" aria-hidden="true">@include('partials.icon', ['name' => $iconName, 'width' => '18', 'height' => '18'])</span>
            <div class="ct-toast__body">
                <span class="ct-toast__message" data-toast-message-text>{{ $toast['message'] }}</span>
                <span class="ct-toast__count" data-toast-count hidden></span>
            </div>
            <button type="button"
                    class="ct-toast__close"
                    data-toast-close
                    aria-label="{{ __('Dismiss notification') }}">
                @include('partials.icon', ['name' => 'x', 'width' => '16', 'height' => '16'])
            </button>
            @unless ($isError)
                <span class="ct-toast__progress" data-toast-progress aria-hidden="true"></span>
            @endunless
        </div>
    @endforeach
</div>
