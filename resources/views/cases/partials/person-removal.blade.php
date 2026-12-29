{{-- Props: $group, $index, $row, $prefix, $editing (optional) --}}
@if (($editing ?? false) && filled($row['id'] ?? null))
    <input type="hidden" name="{{ $group }}[{{ $index }}][id]" value="{{ $row['id'] }}">
    <div class="ct-remove-toggle">
        <input class="ct-remove-toggle__input"
               type="checkbox"
               id="{{ $group }}_{{ $index }}_remove"
               name="{{ $group }}[{{ $index }}][_remove]"
               value="1"
               data-remove-toggle
               @checked($row['_remove'] ?? false)>
        <label class="btn btn-sm ct-remove-toggle__btn" for="{{ $group }}_{{ $index }}_remove">
            <span class="ct-remove-toggle__off">{{ __('Remove') }}</span>
            <span class="ct-remove-toggle__on">{{ __('Undo removal') }}</span>
        </label>
    </div>
    @error($prefix.'.id')<p class="text-danger small mb-0" role="alert">{{ $message }}</p>@enderror
    @error($prefix.'._remove')<p class="text-danger small mb-0" role="alert">{{ $message }}</p>@enderror
@else
    <button type="button" class="btn btn-sm btn-outline-danger remove-row">{{ __('Remove') }}</button>
@endif
