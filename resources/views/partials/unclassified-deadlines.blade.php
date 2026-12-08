@if ($unclassifiedCount > 0)
    <p class="alert alert-warning">
        {{ trans_choice('{1} The 60-day deadline is not evaluated for :count active case with unknown classification. Other deadline counts still apply.|[2,*] The 60-day deadline is not evaluated for :count active cases with unknown classification. Other deadline counts still apply.', $unclassifiedCount) }}
        @if (Auth::user()->isSupervisor())
            <a class="alert-link text-decoration-underline" href="{{ route('cases.index', ['classification' => 'unknown']) }}">{{ __('Review unknown classifications') }}</a>
        @endif
    </p>
@endif
