<div class="case-drawer-backdrop" id="caseDrawerBackdrop" hidden></div>
<aside class="case-drawer" id="caseDrawer" role="dialog" aria-modal="true" aria-labelledby="case-drawer-title" tabindex="-1" hidden>
    <header class="case-drawer__header">
        <div class="case-drawer__heading">
            <button type="button" class="btn btn-outline-secondary case-drawer__icon-btn" data-drawer-back hidden
                    aria-label="{{ __('Back to case overview') }}" title="{{ __('Back to case overview') }}">
                @include('partials.icon', ['name' => 'arrow-left'])
            </button>
            <div class="min-w-0">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h2 id="case-drawer-title" class="h5 mb-0 text-truncate" tabindex="-1">{{ __('Case details') }}</h2>
                    <span data-drawer-status></span>
                </div>
                <p class="small text-muted mb-0 text-truncate" data-drawer-subtitle></p>
            </div>
        </div>

        <div class="case-drawer__controls" role="toolbar" aria-label="{{ __('Case panel controls') }}">
            <div class="case-drawer__nav-group" data-drawer-nav-group>
                <button type="button" class="btn btn-outline-secondary case-drawer__icon-btn" data-drawer-prev
                        aria-label="{{ __('Previous case') }}" title="{{ __('Previous case') }}" disabled>
                    @include('partials.icon', ['name' => 'chevron-left'])
                </button>
                <button type="button" class="btn btn-outline-secondary case-drawer__icon-btn" data-drawer-next
                        aria-label="{{ __('Next case') }}" title="{{ __('Next case') }}" disabled>
                    @include('partials.icon', ['name' => 'chevron-right'])
                </button>
            </div>

            <button type="button" class="btn btn-outline-secondary case-drawer__icon-btn" data-drawer-maximize
                    aria-pressed="false"
                    aria-label="{{ __('Maximize panel') }}"
                    data-label-maximize="{{ __('Maximize panel') }}"
                    data-label-restore="{{ __('Restore panel width') }}"
                    title="{{ __('Maximize panel') }}">
                <span data-icon-maximize>@include('partials.icon', ['name' => 'maximize'])</span>
                <span data-icon-restore hidden>@include('partials.icon', ['name' => 'minimize'])</span>
            </button>

            <a href="#" class="btn btn-outline-secondary case-drawer__icon-btn" data-drawer-fullpage
               aria-label="{{ __('Open full case page') }}" title="{{ __('Open full case page') }}">
                @include('partials.icon', ['name' => 'external-link'])
            </a>

            <button type="button" class="btn btn-outline-secondary case-drawer__icon-btn" data-drawer-close
                    aria-label="{{ __('Close panel') }}" title="{{ __('Close panel') }}">
                @include('partials.icon', ['name' => 'x'])
            </button>
        </div>
    </header>

    <div class="case-drawer__body" id="caseDrawerBody">
        <div class="case-drawer__loading" data-drawer-loading hidden>
            <div class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true"></div>
            <span>{{ __('Loading case…') }}</span>
        </div>
        <div data-drawer-content></div>
    </div>
</aside>
