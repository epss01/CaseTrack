{{-- Props: $group ('victims'|'respondents'), $index (array index or '__INDEX__'), $row, $optional, $editing (optional) --}}
@php
    $prefix = "{$group}.{$index}";
    $isTemplate = $index === '__INDEX__';
    $markedRemoval = ($editing ?? false) && filled($row['id'] ?? null) && ! empty($row['_remove']);
@endphp

<div class="party-row border-bottom py-3 mb-3 {{ $markedRemoval ? 'is-marked-removal' : '' }}" data-party-row>
    <div class="row g-3">
        <div class="col-md-4">
            <div class="form-floating">
                <input id="{{ $group }}_{{ $index }}_name"
                       type="text"
                       placeholder=" "
                       class="form-control @if (! $isTemplate) @error($prefix.'.name') is-invalid @enderror @endif"
                       name="{{ $group }}[{{ $index }}][name]"
                       value="{{ $row['name'] ?? '' }}">
                <label for="{{ $group }}_{{ $index }}_name">{{ __('Name') }} ({{ __('required') }})</label>
                @if (! $isTemplate)
                    @error($prefix.'.name')
                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                @endif
            </div>
        </div>

        <div class="col-md-2">
            <div class="form-floating">
                <input id="{{ $group }}_{{ $index }}_age"
                       type="number"
                       min="0"
                       max="255"
                       placeholder=" "
                       class="form-control @if (! $isTemplate) @error($prefix.'.age') is-invalid @enderror @endif"
                       name="{{ $group }}[{{ $index }}][age]"
                       value="{{ $row['age'] ?? '' }}">
                <label for="{{ $group }}_{{ $index }}_age">{{ __('Age') }} ({{ __('optional') }})</label>
                @if (! $isTemplate)
                    @error($prefix.'.age')
                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                @endif
            </div>
        </div>

        <div class="col-md-3">
            <div class="form-floating">
                <input id="{{ $group }}_{{ $index }}_status"
                       type="text"
                       placeholder=" "
                       class="form-control @if (! $isTemplate) @error($prefix.'.status') is-invalid @enderror @endif"
                       name="{{ $group }}[{{ $index }}][status]"
                       value="{{ $row['status'] ?? '' }}">
                <label for="{{ $group }}_{{ $index }}_status">
                    {{ __('Status') }} ({{ $optional ? __('optional') : __('required') }})
                </label>
                @if (! $isTemplate)
                    @error($prefix.'.status')
                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                @endif
            </div>
        </div>

        <div class="col-md-3">
            <div class="form-floating">
                <input id="{{ $group }}_{{ $index }}_sector"
                       type="text"
                       placeholder=" "
                       class="form-control @if (! $isTemplate) @error($prefix.'.sector') is-invalid @enderror @endif"
                       name="{{ $group }}[{{ $index }}][sector]"
                       value="{{ $row['sector'] ?? '' }}">
                <label for="{{ $group }}_{{ $index }}_sector">
                    {{ __('Sector') }} ({{ $optional ? __('optional') : __('required') }})
                </label>
                @if (! $isTemplate)
                    @error($prefix.'.sector')
                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                @endif
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
        <span class="ct-removal-notice text-danger small" data-removal-notice @unless ($markedRemoval) hidden @endunless>
            {{ __('Marked for removal when you save.') }}
        </span>
        <div class="ms-auto">
            @include('cases.partials.person-removal')
        </div>
    </div>
</div>
