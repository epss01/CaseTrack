{{-- Props: $index (array index or '__INDEX__'), $row, $editing (optional) --}}
@php
    $prefix = "complainants.{$index}";
    $isTemplate = $index === '__INDEX__';
    $markedRemoval = ($editing ?? false) && filled($row['id'] ?? null) && ! empty($row['_remove']);
@endphp

<div class="party-row border-bottom py-3 mb-3 {{ $markedRemoval ? 'is-marked-removal' : '' }}" data-party-row>
    <div class="row g-3 align-items-center">
        <div class="col-md-9">
            <div class="form-floating">
                <input id="complainants_{{ $index }}_name"
                       type="text"
                       placeholder=" "
                       class="form-control @if (! $isTemplate) @error($prefix.'.name') is-invalid @enderror @endif"
                       name="complainants[{{ $index }}][name]"
                       value="{{ $row['name'] ?? '' }}">
                <label for="complainants_{{ $index }}_name">{{ __('Name') }} ({{ __('required if entered') }})</label>
                @if (! $isTemplate)
                    @error($prefix.'.name')
                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                @endif
            </div>
        </div>

        <div class="col-md-3 d-flex flex-column align-items-md-end gap-1">
            @include('cases.partials.person-removal', ['group' => 'complainants'])
            <span class="ct-removal-notice text-danger small" data-removal-notice @unless ($markedRemoval) hidden @endunless>
                {{ __('Marked for removal on save.') }}
            </span>
        </div>
    </div>
</div>
