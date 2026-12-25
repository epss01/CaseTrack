@unless ($contentOnly ?? false)
<details class="record-help small mb-3">
    <summary>{{ __('What do status and year grouping mean?') }}</summary>
@endunless
    <p class="mt-2 mb-1">{{ __('Status describes progress: Docketed means registered, Under investigation means investigation is in progress, For review means ready for review, and Closed means marked closed by the assigned investigator.') }}</p>
    <p class="mb-0">{{ __('Year grouping follows the docket date: New means this calendar year; Pending means an earlier year, even if the case is now closed. It does not describe progress.') }}</p>
@unless ($contentOnly ?? false)
</details>
@endunless
