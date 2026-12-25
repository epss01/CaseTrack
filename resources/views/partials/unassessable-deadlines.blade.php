@if ($untrackedCount > 0)
    <p class="text-muted mb-0 mt-3">
        {{ trans_choice('{1} :n active case has no docket date or timeline; its deadlines cannot be assessed.|[2,*] :n active cases have no docket date or timeline; their deadlines cannot be assessed.', $untrackedCount, ['n' => $untrackedCount]) }}
        @if (Auth::user()->isSupervisor())
            <a href="{{ route('cases.index', ['deadlines' => 'unassessable']) }}" class="text-decoration-underline">{{ __('View cases without assessable deadlines') }}</a>
        @endif
    </p>
@endif
