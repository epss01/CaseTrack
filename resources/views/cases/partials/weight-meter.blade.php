{{-- Props: $weight --}}
<span class="weight-meter" aria-hidden="true">
    @for ($i = 1; $i <= 5; $i++)
        <span @class(['weight-meter__seg', "weight-meter__seg--{$i}", 'is-filled' => $i <= $weight])></span>
    @endfor
</span>
<span class="text-muted small ms-1" aria-hidden="true">{{ $weight }}</span>
<span class="visually-hidden">{{ __('Complexity :n of 5', ['n' => $weight]) }}</span>
