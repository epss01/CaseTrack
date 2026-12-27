{{-- Props: $index (array index or '__INDEX__'), $row, $editing (optional) --}}
@php
    $prefix = "complainants.{$index}";
    $isTemplate = $index === '__INDEX__';
@endphp

<div class="party-row border-bottom py-3 mb-3">
    <div class="row g-3">
        <div class="col-md-9">
            <label class="form-label" for="complainants_{{ $index }}_name">{{ __('Name') }} <span class="text-muted small">({{ __('required') }} {{ __('if a complainant is entered') }})</span></label>
            <input id="complainants_{{ $index }}_name"
                   type="text"
                   class="form-control @if (! $isTemplate) @error($prefix.'.name') is-invalid @enderror @endif"
                   name="complainants[{{ $index }}][name]"
                   value="{{ $row['name'] ?? '' }}">
            @if (! $isTemplate)
                @error($prefix.'.name')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            @endif
        </div>

        <div class="{{ ($editing ?? false) && filled($row['id'] ?? null) ? 'col-12' : 'col-md-3 d-flex align-items-end justify-content-end' }}">
            @include('cases.partials.person-removal', ['group' => 'complainants'])
        </div>
    </div>
</div>
