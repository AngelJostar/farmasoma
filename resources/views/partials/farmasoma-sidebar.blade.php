<aside class="sas-sidebar farmasoma-sidebar" id="marketing-sidebar" aria-label="Navegación principal">
    <a class="sas-brand farmasoma-brand" href="{{ route($currentUser->canAccessMarketing() ? 'marketing.dashboard' : 'dashboard') }}">
        <img class="gestion-empresarial-logo" src="{{ asset('images/branding/gestion-empresarial-logo.png') }}" alt="Gestión Empresarial" width="2048" height="880">
    </a>
    <div class="farmasoma-sidebar-scroll">
        @if(count($visibleNavGroups) || ($currentUser->role !== 'superadmin' && $currentUser->canNavigateTo($homeDashboardPermission)))
        <div class="workspace-label"><span class="workspace-dot"></span>GESTIÓN EMPRESARIAL</div>
        <nav class="operations-navigation" aria-label="Gestión empresarial">
            @if($currentUser->role !== 'superadmin' && $currentUser->canNavigateTo($homeDashboardPermission))
                <a class="sas-nav-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}"><x-icon name="summary"/><span>Panel de inicio</span></a>
            @endif
            @foreach($visibleNavGroups as $groupLabel => $items)
                @php $groupIsActive = collect($items)->contains(fn($item) => $item['active']); @endphp
                <details class="farmasoma-nav-group {{ $groupIsActive ? 'is-current' : '' }}" @if($groupIsActive) open @endif>
                    <summary><x-icon :name="$operationIcons[$groupLabel] ?? 'grid'"/><span>{{ $groupLabel }}</span><span class="farmasoma-nav-chevron" aria-hidden="true">›</span></summary>
                    <div class="farmasoma-nav-children">
                        @foreach($items as $item)
                            @if($item['menu_box_title'] ?? false)<span class="farmasoma-nav-caption">{{ $item['menu_box_title'] }}</span>@endif
                            <a class="sas-nav-link {{ $item['active'] ? 'is-active' : '' }}" href="{{ $item['url'] }}" @if($item['active']) aria-current="page" @endif>{{ $item['label'] }}</a>
                            @if(($item['children'] ?? []) && $item['active'])
                                <div class="farmasoma-nav-nested">
                                @foreach($item['children'] as $child)<a class="sas-nav-link {{ $child['active'] ? 'is-active' : '' }}" href="{{ $child['url'] }}">{{ $child['label'] }}</a>@endforeach
                                </div>
                            @endif
                        @endforeach
                    </div>
                </details>
            @endforeach
        </nav>
        @endif
        @if($currentUser->canAccessMarketing())
        <div class="workspace-label marketing-section-label"><span class="workspace-dot"></span>CENTRAL DE MARKETING</div>
        <nav class="sas-navigation" aria-label="Marketing"><div class="sas-nav-list">
            @foreach($farmasomaMarketingNavigation as $link)
                @php $active = request()->routeIs(...array_slice($link,3)); @endphp
                <a class="sas-nav-link {{ $active ? 'is-active' : '' }}" href="{{ route($link[2],$farmasomaScope) }}" @if($active) aria-current="page" @endif><x-icon :name="$link[1]"/><span>{{ $link[0] }}</span></a>
            @endforeach
        </div></nav>
        @endif
    </div>
    <div class="sidebar-bottom"><div class="workspace-security"><x-icon name="shield"/><div><strong>Espacio de trabajo</strong><small>{{ $roleLabels[$currentUser->role] ?? $currentUser->role }}</small></div></div><a class="website-link" href="{{ route('home') }}">Volver a farmasoma.com.mx <span aria-hidden="true">↗</span></a></div>
</aside>
