{{-- Props: $case --}}
<fieldset class="mt-4" id="section-people" data-progress-section>
    <legend class="h6">{{ __('People') }}</legend>
    <p class="text-muted form-guidance">{{ __('Correct existing records or add people. Marked removals take effect only when you save — click Undo removal to keep the record.') }}</p>
    @foreach (['complainants' => __('Complainants'), 'victims' => __('Victims'), 'respondents' => __('Respondents')] as $group => $label)
        @php
            $stored = $case->{$group}->sortBy('id')->map(fn ($person) => $person->only($group === 'complainants' ? ['id', 'name'] : ['id', 'name', 'age', 'status', 'sector']))->values()->all();
            $rows = old($group, $stored);
            $rows = is_array($rows) ? $rows : $stored;
            $blank = $group === 'complainants' ? ['name' => ''] : ['name' => '', 'age' => '', 'status' => '', 'sector' => ''];
            $addLabel = ['complainants' => __('Add complainant'), 'victims' => __('Add victim'), 'respondents' => __('Add respondent')][$group];
        @endphp
        <section class="mb-4" aria-labelledby="{{ $group }}-heading">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 id="{{ $group }}-heading" class="h6 mb-0">{{ $label }}</h2>
                <button type="button" class="btn btn-sm btn-outline-primary add-row" data-group="{{ $group }}">{{ $addLabel }}</button>
            </div>
            @error($group)<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            @include('partials.empty-state', [
                'title' => __('No :group recorded.', ['group' => strtolower($label)]),
                'description' => __('Add a person below if needed, or leave this group empty.'),
                'icon' => 'layers',
                'actionLabel' => $addLabel,
                'actionGroup' => $group,
                'emptyGroup' => $group,
                'hidden' => count($rows) > 0,
                'compact' => true,
            ])
            <div data-rows="{{ $group }}" data-next-index="{{ count($rows) ? max(array_map('intval', array_keys($rows))) + 1 : 0 }}">
                @foreach ($rows as $index => $row)
                    @if (is_array($row))
                        @if ($group === 'complainants')
                            @include('cases.partials.complainant-row', ['row' => $row, 'editing' => true])
                        @else
                            @include('cases.partials.party-row', ['row' => $row, 'editing' => true, 'optional' => $group === 'respondents'])
                        @endif
                    @endif
                @endforeach
            </div>
            <template id="{{ $group }}-template">
                @if ($group === 'complainants')
                    @include('cases.partials.complainant-row', ['index' => '__INDEX__', 'row' => $blank, 'editing' => true])
                @else
                    @include('cases.partials.party-row', ['index' => '__INDEX__', 'row' => $blank, 'editing' => true, 'optional' => $group === 'respondents'])
                @endif
            </template>
        </section>
    @endforeach
    <p class="visually-hidden"
       role="status"
       data-people-feedback
       data-added-label="{{ __('New person row added.') }}"
       data-removed-label="{{ __('Person row removed.') }}"></p>
    <noscript><p>{{ __('Adding rows needs JavaScript. Existing records and removal toggles can still be saved without it.') }}</p></noscript>
</fieldset>
