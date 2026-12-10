@php
    $roleLabels = \App\Models\User::ROLES + \App\Models\User::OPERATIONAL_ROLES + [
        'finance' => 'Finanzas',
        'superadmin' => 'Super Administrador',
        'buyer' => 'Compras y Suministros',
        'inventory' => 'Control de inventarios',
        'services' => 'Servicios',
        'administrative_assistant' => 'Asistente Administrativo',
    ];

    $pendingOrdersQuery = \App\Models\PurchaseOrder::query()
        ->general()
        ->whereIn('status', ['sent', 'approved'])
        ->where(function ($query) {
            $query->where('is_credit', false)
                ->orWhereBetween('due_date', [now()->startOfWeek(), now()->copy()->addWeek()->endOfWeek()]);
        });
    $pendingOrderBadgeCount = auth()->user()->role === 'buyer'
        ? (clone $pendingOrdersQuery)->where('buyer_id', auth()->id())->count()
        : (clone $pendingOrdersQuery)->count();
    $constructionPendingOrderBadgeCount = \App\Models\PurchaseOrder::query()
        ->forConstruction()
        ->whereIn('status', ['sent', 'approved'])
        ->where(function ($query) {
            $query->where('is_credit', false)
                ->orWhereBetween('due_date', [now()->startOfWeek(), now()->copy()->addWeek()->endOfWeek()]);
        })
        ->count();
    $pendingSupplyBadgeCount = auth()->user()->role === 'buyer'
        ? \App\Models\SupplyOrder::where('requester_id', auth()->id())->whereIn('status', ['sent', 'approved', 'remitted'])->count()
        : \App\Models\SupplyOrder::whereIn('status', ['sent', 'approved', 'remitted'])->count();
    $inventorySupplyBadgeCount = \App\Models\SupplyOrder::whereIn('status', ['approved', 'remitted'])->count();
    $pendingReimbursementBadgeCount = auth()->user()->role === 'buyer'
        ? \App\Models\ReimbursementOrder::where('requester_id', auth()->id())->whereIn('status', ['sent', 'approved'])->count()
        : \App\Models\ReimbursementOrder::whereIn('status', ['sent', 'approved'])->count();
    $pendingConstructionPaymentOrderBadgeCount = \App\Models\ConstructionPaymentOrder::query()->pending()->count();
    $isConstructionPurchaseContext = auth()->user()->canManageAllRecordsIn('construction') && request('context') === 'construction';
    $homeDashboardPermission = \App\Support\NavigationPermissionCatalog::HOME_DASHBOARD;

    $purchaseNavItems = [
        ['label' => 'Nueva OC', 'url' => route('buyer.orders.create'), 'active' => ! $isConstructionPurchaseContext && request()->routeIs('buyer.orders.create'), 'menu_box' => 'purchases', 'menu_box_start' => true, 'menu_box_title' => 'Ordenes de compra'],
        ['label' => 'Pagadas', 'url' => route('buyer.orders.index', ['panel' => 'paid']), 'active' => ! $isConstructionPurchaseContext && request('panel') === 'paid' && request()->routeIs('buyer.orders.index'), 'menu_box' => 'purchases'],
        ['label' => 'Pendientes de Pago', 'url' => route('buyer.orders.index', ['panel' => 'pending-payment']), 'active' => ! $isConstructionPurchaseContext && request('panel') === 'pending-payment' && request()->routeIs('buyer.orders.index'), 'menu_box' => 'purchases'],
        ['label' => 'Mis Ordenes', 'url' => route('buyer.orders.index'), 'active' => ! $isConstructionPurchaseContext && request()->routeIs('buyer.orders.index') && ! request('panel'), 'pending_badge' => true, 'menu_box' => 'purchases'],
        ['label' => 'Rechazadas', 'url' => route('buyer.orders.index', ['panel' => 'rejected']), 'active' => ! $isConstructionPurchaseContext && request('panel') === 'rejected' && request()->routeIs('buyer.orders.index'), 'menu_box' => 'purchases', 'menu_box_end' => true],
    ];

    $constructionPurchaseNavItems = [
        ['label' => 'Nueva OC', 'url' => route('buyer.orders.create', ['context' => 'construction']), 'active' => $isConstructionPurchaseContext && request()->routeIs('buyer.orders.create')],
        ['label' => 'Pagadas', 'url' => route('buyer.orders.index', ['panel' => 'paid', 'context' => 'construction']), 'active' => $isConstructionPurchaseContext && request()->routeIs('buyer.orders.index') && request('panel') === 'paid'],
        ['label' => 'Pendientes de Pago', 'url' => route('buyer.orders.index', ['panel' => 'pending-payment', 'context' => 'construction']), 'active' => $isConstructionPurchaseContext && request()->routeIs('buyer.orders.index') && request('panel') === 'pending-payment'],
        ['label' => 'Mis Ordenes', 'url' => route('buyer.orders.index', ['context' => 'construction']), 'active' => $isConstructionPurchaseContext && request()->routeIs('buyer.orders.index') && ! request('panel'), 'badge_count' => $constructionPendingOrderBadgeCount],
        ['label' => 'Rechazadas', 'url' => route('buyer.orders.index', ['panel' => 'rejected', 'context' => 'construction']), 'active' => $isConstructionPurchaseContext && request()->routeIs('buyer.orders.index') && request('panel') === 'rejected'],
    ];

    $supplyNavItems = [
        ['label' => 'Nueva OS', 'url' => route('buyer.supply-orders.create'), 'active' => request()->routeIs('buyer.supply-orders.create'), 'menu_box' => 'supplies', 'menu_box_start' => true, 'menu_box_title' => 'Ordenes de suministro'],
        ['label' => 'OS Pendientes', 'url' => route('buyer.supply-orders.index'), 'active' => request()->routeIs('buyer.supply-orders.index') && request('panel') !== 'history', 'badge_count' => $pendingSupplyBadgeCount, 'menu_box' => 'supplies'],
        ['label' => 'OS Historial', 'url' => route('buyer.supply-orders.index', ['panel' => 'history']), 'active' => request()->routeIs('buyer.supply-orders.index') && request('panel') === 'history', 'menu_box' => 'supplies', 'menu_box_end' => true],
    ];

    $reimbursementNavItems = [
        ['label' => 'Nueva OR', 'url' => route('buyer.reimbursement-orders.create'), 'active' => request()->routeIs('buyer.reimbursement-orders.create'), 'menu_box' => 'reimbursements', 'menu_box_start' => true, 'menu_box_title' => 'Ordenes de reembolso'],
        ['label' => 'OR Pendientes', 'url' => route('buyer.reimbursement-orders.index'), 'active' => request()->routeIs('buyer.reimbursement-orders.index') && request('panel') !== 'history', 'badge_count' => $pendingReimbursementBadgeCount, 'menu_box' => 'reimbursements'],
        ['label' => 'OR Historial', 'url' => route('buyer.reimbursement-orders.index', ['panel' => 'history']), 'active' => request()->routeIs('buyer.reimbursement-orders.index') && request('panel') === 'history', 'menu_box' => 'reimbursements', 'menu_box_end' => true],
    ];

    $buyerSubroles = auth()->user()->role === 'buyer' ? auth()->user()->buyerSubroles() : [];
    $buyerNavItems = [
        ['label' => 'Panel de inicio', 'url' => route('dashboard'), 'active' => request()->routeIs('dashboard'), 'permission' => $homeDashboardPermission],
    ];

    if (in_array('purchases', $buyerSubroles, true)) {
        $buyerNavItems = array_merge($buyerNavItems, $purchaseNavItems);
    }

    if (in_array('supplies', $buyerSubroles, true)) {
        $buyerNavItems = array_merge($buyerNavItems, $supplyNavItems);
    }

    if (in_array('reimbursements', $buyerSubroles, true)) {
        $buyerNavItems = array_merge($buyerNavItems, $reimbursementNavItems);
    }

    if (in_array('purchases', $buyerSubroles, true)) {
        $buyerNavItems[] = ['label' => 'Alta de Proveedor', 'url' => route('buyer.providers.index'), 'active' => request()->routeIs('buyer.providers.*')];
    }

    $governmentContractNavItems = collect(\App\Support\GovernmentContractNavigation::items())
        ->map(function (array $item, string $section) {
            $isDefault = $section === \App\Support\GovernmentContractNavigation::defaultSection();

            return [
                'label' => $item['label'],
                'url' => $isDefault
                    ? route('superadmin.government-contracts.index')
                    : route('superadmin.government-contracts.index', ['section' => $section]),
                'active' => request()->routeIs('superadmin.government-contracts.index')
                    && \App\Support\GovernmentContractNavigation::normalizeSection(request('section')) === $section,
                'permission' => $item['permission'],
            ];
        })
        ->values()
        ->all();

    $plazaNavItems = collect(\App\Support\PlazaNavigation::items())
        ->map(function (array $item, string $section) {
            $localMarketingView = \App\Support\PlazaNavigation::normalizeLocalMarketingView(request()->query('view'));
            $menuBox = match ($section) {
                'dashboard' => ['menu_box' => 'plazas', 'menu_box_start' => true],
                'properties' => ['menu_box' => 'plazas', 'menu_box_end' => true],
                'administration', 'contracts', 'tenants' => ['menu_box' => 'plazas'],
                'marketplace' => ['menu_box' => 'plazas-marketplace', 'menu_box_start' => true, 'menu_box_end' => true],
                'local_marketing' => [
                    'menu_box' => 'plazas-marketing',
                    'menu_box_start' => true,
                    'menu_box_end' => true,
                    'children_title' => false,
                    'children' => collect(\App\Support\PlazaNavigation::localMarketingViews())
                        ->map(fn (string $label, string $view) => [
                            'label' => $label,
                            'url' => $view === \App\Support\PlazaNavigation::defaultLocalMarketingView()
                                ? route($item['route'])
                                : route($item['route'], ['view' => $view]),
                            'active' => request()->routeIs($item['route']) && $localMarketingView === $view,
                        ])
                        ->values()
                        ->all(),
                ],
                default => [],
            };

            return array_merge([
                'label' => $item['label'],
                'url' => route($item['route']),
                'active' => request()->routeIs($item['route']),
                'permission' => $item['permission'],
            ], $menuBox);
        })
        ->values();

    $plazaNavItems = $plazaNavItems
        ->flatMap(function (array $item) {
            if ($item['label'] !== 'Alta de Usuarios') {
                return [$item];
            }

            return [
                [
                    'label' => 'Centro de agentes',
                    'url' => route('superadmin.plazas.agents.index'),
                    'active' => request()->routeIs('superadmin.plazas.agents.*'),
                    'permission' => 'plazas.agents',
                ],
                $item,
            ];
        })
        ->values()
        ->all();

    $superAdminNavGroups = [
        'Superadministrador' => [
            ['label' => 'Panel de inicio', 'url' => route('dashboard'), 'active' => request()->routeIs('dashboard'), 'permission' => $homeDashboardPermission],
            ['label' => 'Usuarios y Roles', 'url' => route('superadmin.users.index'), 'active' => request()->routeIs('superadmin.users.*')],
            ['label' => 'Proveedores', 'url' => route('superadmin.provider-lines.index'), 'active' => request()->routeIs('superadmin.provider-lines.*')],
            ['label' => 'Centro de agentes', 'url' => route('superadmin.agents.index'), 'active' => request()->routeIs('superadmin.agents.index')],
        ],
        'Finanzas' => [
            ['label' => 'OC Vigentes', 'url' => route('finance.orders.active'), 'active' => request()->routeIs('finance.orders.active') || request()->routeIs('finance.orders.payment'), 'pending_badge' => true, 'menu_box' => 'oc', 'menu_box_start' => true, 'menu_box_title' => 'Ordenes de compra'],
            ['label' => 'OC Historial', 'url' => route('finance.orders.history'), 'active' => request()->routeIs('finance.orders.history'), 'menu_box' => 'oc', 'menu_box_end' => true],
            ['label' => 'OP Pendientes', 'url' => route('finance.construction-payment-orders.active'), 'active' => request()->routeIs('finance.construction-payment-orders.active'), 'badge_count' => $pendingConstructionPaymentOrderBadgeCount, 'menu_box' => 'op', 'menu_box_start' => true, 'menu_box_title' => 'Ordenes de Pago de Obra'],
            ['label' => 'OP Historial', 'url' => route('finance.construction-payment-orders.history'), 'active' => request()->routeIs('finance.construction-payment-orders.history'), 'menu_box' => 'op', 'menu_box_end' => true],
            ['label' => 'Pago Servicios', 'url' => route('finance.services.index'), 'active' => request()->routeIs('finance.services.*'), 'menu_box' => 'services', 'menu_box_start' => true, 'menu_box_title' => 'Servicios'],
            ['label' => 'Historial de Servicios por mes', 'url' => route('services.history'), 'active' => request()->routeIs('services.history'), 'menu_box' => 'services', 'menu_box_end' => true],
            ['label' => 'OS Vigentes', 'url' => route('finance.supply-orders.active'), 'active' => request()->routeIs('finance.supply-orders.active'), 'badge_count' => $pendingSupplyBadgeCount, 'menu_box' => 'os', 'menu_box_start' => true, 'menu_box_title' => 'Ordenes de suministro'],
            ['label' => 'OS Historial', 'url' => route('finance.supply-orders.history'), 'active' => request()->routeIs('finance.supply-orders.history'), 'menu_box' => 'os', 'menu_box_end' => true],
            ['label' => 'OR Vigentes', 'url' => route('finance.reimbursement-orders.active'), 'active' => request()->routeIs('finance.reimbursement-orders.active'), 'badge_count' => $pendingReimbursementBadgeCount, 'menu_box' => 'or', 'menu_box_start' => true, 'menu_box_title' => 'Ordenes de reembolso'],
            ['label' => 'OR Historial', 'url' => route('finance.reimbursement-orders.history'), 'active' => request()->routeIs('finance.reimbursement-orders.history'), 'menu_box' => 'or', 'menu_box_end' => true],
            ['label' => 'Proveedores', 'url' => route('finance.admin.providers'), 'active' => request()->routeIs('finance.admin.providers*')],
            ['label' => 'Empresas y Negocios', 'url' => route('finance.admin.companies'), 'active' => request()->routeIs('finance.admin.companies*')],
            ['label' => 'Servicios', 'url' => route('services.catalog'), 'active' => (request()->routeIs('services.catalog') && !request()->boolean('create_occasional')) || request()->routeIs('services.create', 'services.edit', 'services.update')],
            ['label' => 'Autorizaciones', 'url' => route('finance.admin.users'), 'active' => request()->routeIs('finance.admin.users')],
            ['label' => 'Centro de agentes', 'url' => route('finance.agents.index'), 'active' => request()->routeIs('finance.agents.*')],
        ],
        'Compras y Suministros' => array_merge(
            $purchaseNavItems,
            $supplyNavItems,
            $reimbursementNavItems,
            [['label' => 'Alta de Proveedor', 'url' => route('buyer.providers.index'), 'active' => request()->routeIs('buyer.providers.*')]]
        ),
        'Almacenes e Inventarios' => [
            ['label' => 'OC Pagadas', 'url' => route('inventory.orders.index'), 'active' => request()->routeIs('inventory.orders.index') || request()->routeIs('inventory.orders.receipt')],
            ['label' => 'Historial', 'url' => route('inventory.orders.history'), 'active' => request()->routeIs('inventory.orders.history')],
            ['label' => 'OS por Entregar', 'url' => route('inventory.supply-orders.active'), 'active' => request()->routeIs('inventory.supply-orders.*'), 'badge_count' => $inventorySupplyBadgeCount],
            ['label' => 'Inventarios', 'url' => route('inventory.stock.index'), 'active' => request()->routeIs('inventory.stock.*')],
            ['label' => 'Almacenes', 'url' => route('inventory.warehouses.index'), 'active' => request()->routeIs('inventory.warehouses.*')],
        ],
        'Servicios' => [
            ['label' => 'Pagar servicio ocasional', 'url' => route('services.months', ['pay_occasional' => 1]), 'active' => request()->routeIs('services.months') && request()->boolean('pay_occasional'), 'permission' => 'services.create', 'alternative_permission' => 'finance.services.create', 'requires_service_months' => true, 'menu_box' => 'services', 'menu_box_start' => true],
            ['label' => 'Servicios Mensuales', 'url' => route('services.months'), 'active' => (request()->routeIs('services.months') && ! request()->boolean('pay_occasional')) || request()->routeIs('services.receipt'), 'menu_box' => 'services'],
            ['label' => 'Historial de Servicios por mes', 'url' => route('services.history'), 'active' => request()->routeIs('services.history'), 'alternative_permission' => 'finance.services.history', 'menu_box' => 'services'],
            ['label' => 'Historial general', 'url' => route('services.history.general'), 'active' => request()->routeIs('services.history.general'), 'permission' => 'services.history', 'alternative_permission' => 'finance.services.history', 'menu_box' => 'services', 'menu_box_end' => true],
            ['label' => 'Servicios', 'url' => route('services.catalog'), 'active' => (request()->routeIs('services.catalog') && !request()->boolean('create_occasional')) || request()->routeIs('services.create', 'services.edit', 'services.update')],
        ],
        'Recursos Humanos' => [
            ['label' => 'Inicio', 'url' => route('human-resources.index'), 'active' => request()->routeIs('human-resources.index') || (request()->routeIs('human-resources.show') && (request()->route('section') ?? 'inicio') === 'inicio')],
            ['label' => 'Registro de candidatos', 'url' => route('human-resources.show', 'candidatos'), 'active' => request()->routeIs('human-resources.show') && request()->route('section') === 'candidatos'],
            ['label' => 'Contratos', 'url' => route('human-resources.show', 'contratos'), 'active' => request()->routeIs('human-resources.show') && request()->route('section') === 'contratos'],
            ['label' => 'Empleados', 'url' => route('human-resources.show', 'empleados'), 'active' => request()->routeIs('human-resources.show') && request()->route('section') === 'empleados'],
            ['label' => 'Pendientes de Aprobación', 'url' => route('human-resources.show', 'aprobaciones'), 'active' => request()->routeIs('human-resources.show') && request()->route('section') === 'aprobaciones'],
            ['label' => 'Nómina', 'url' => route('human-resources.show', 'nomina'), 'active' => request()->routeIs('human-resources.show') && request()->route('section') === 'nomina'],
            ['label' => 'Horas extras', 'url' => route('human-resources.show', 'horas-extra'), 'active' => request()->routeIs('human-resources.show') && request()->route('section') === 'horas-extra'],
            ['label' => 'Reportes', 'url' => route('human-resources.show', 'reportes'), 'active' => request()->routeIs('human-resources.show') && request()->route('section') === 'reportes'],
            ['label' => 'Configuración', 'url' => route('human-resources.show', 'configuracion'), 'active' => request()->routeIs('human-resources.show') && request()->route('section') === 'configuracion'],
            ['label' => 'Gerentes y Sucursales', 'url' => route('human-resources.show', 'gerentes'), 'active' => request()->routeIs('human-resources.show') && request()->route('section') === 'gerentes'],
            ['label' => 'Personal y capacitación', 'url' => route('human-resources.show', 'capacitacion'), 'active' => request()->routeIs('human-resources.show') && request()->route('section') === 'capacitacion'],
        ],
        'Administracion de obra' => [
            ['label' => 'Panel general', 'url' => route('construction.dashboard'), 'active' => request()->routeIs('construction.dashboard'), 'menu_box' => 'construction-obras', 'menu_box_start' => true, 'menu_box_title' => 'Obras'],
            ['label' => 'Generadores de obra', 'url' => route('construction.placeholder', 'generadores-obra'), 'active' => request()->routeIs('construction.placeholder') && request()->route('section') === 'generadores-obra', 'menu_box' => 'construction-obras'],
            ['label' => 'Materiales e insumos', 'url' => route('construction.placeholder', 'materiales-insumos'), 'active' => request()->routeIs('construction.placeholder') && request()->route('section') === 'materiales-insumos', 'menu_box' => 'construction-obras', 'menu_box_end' => true],

            ['label' => 'Mano de obra', 'url' => route('construction.placeholder', 'mano-obra'), 'active' => request()->routeIs('construction.placeholder') && request()->route('section') === 'mano-obra', 'menu_box' => 'construction-operacion', 'menu_box_start' => true, 'menu_box_title' => 'Operacion'],
            ['label' => 'Calendario y Avances', 'url' => route('construction.placeholder', 'calendario'), 'active' => request()->routeIs('construction.placeholder') && request()->route('section') === 'calendario', 'menu_box' => 'construction-operacion'],
            ['label' => 'Historial de pagos', 'url' => route('construction.placeholder', 'pagos'), 'active' => request()->routeIs('construction.placeholder') && request()->route('section') === 'pagos', 'menu_box' => 'construction-operacion', 'menu_box_end' => true],

            ['label' => 'Ordenes de suministro', 'url' => route('construction.placeholder', 'ordenes-suministro'), 'active' => request()->routeIs('construction.placeholder') && request()->route('section') === 'ordenes-suministro', 'menu_box' => 'construction-materiales', 'menu_box_start' => true, 'menu_box_title' => 'Administracion'],
            ['label' => 'Almacenes', 'url' => route('construction.placeholder', 'almacenes'), 'active' => request()->routeIs('construction.placeholder') && request()->route('section') === 'almacenes', 'menu_box' => 'construction-materiales'],
            ['label' => 'Compras', 'url' => route('construction.placeholder', 'compras'), 'active' => (request()->routeIs('construction.placeholder') && request()->route('section') === 'compras') || ($isConstructionPurchaseContext && request()->routeIs('buyer.orders.*')), 'menu_box' => 'construction-materiales', 'children_title' => 'Ordenes de compra', 'children' => $constructionPurchaseNavItems],
            ['label' => 'Tabulador de precios unitarios', 'url' => route('construction.placeholder', 'tabulador-precios-unitarios'), 'active' => request()->routeIs('construction.placeholder') && request()->route('section') === 'tabulador-precios-unitarios', 'menu_box' => 'construction-materiales'],
            ['label' => 'Alta de proveedor', 'url' => route('construction.providers.index'), 'active' => request()->routeIs('construction.providers.*') || (request()->routeIs('construction.placeholder') && request()->route('section') === 'proveedores'), 'menu_box' => 'construction-materiales', 'menu_box_end' => true],

        ],
        'Administracion de Plazas' => $plazaNavItems,
        'Contratos Gobierno' => $governmentContractNavItems,
        'Seguridad y Vigilancia' => [
            ['label' => 'Empresas', 'url' => route('security.index'), 'active' => request()->routeIs('security.index') && in_array(request()->query('section'), [null, '', 'companies'], true), 'menu_box' => 'security-primary', 'menu_box_start' => true],
            ['label' => 'Sucursales', 'url' => route('security.index', ['section' => 'branches']), 'active' => request()->routeIs('security.index') && request()->query('section') === 'branches', 'menu_box' => 'security-primary'],
            ['label' => 'Analíticos', 'url' => route('security.index', ['section' => 'analytics']), 'active' => request()->routeIs('security.index') && request()->query('section') === 'analytics', 'menu_box' => 'security-primary'],
            ['label' => 'Alertas', 'url' => route('security.index', ['section' => 'alerts']), 'active' => request()->routeIs('security.index') && request()->query('section') === 'alerts', 'menu_box' => 'security-primary'],
            ['label' => 'Reportes', 'url' => route('security.index', ['section' => 'reports']), 'active' => request()->routeIs('security.index') && request()->query('section') === 'reports', 'menu_box' => 'security-primary'],
            ['label' => 'Cámaras', 'url' => route('security.index', ['section' => 'cameras']), 'active' => request()->routeIs('security.index') && request()->query('section') === 'cameras', 'menu_box' => 'security-primary', 'menu_box_end' => true],
            ['label' => 'Usuarios', 'url' => route('security.index', ['section' => 'users']), 'active' => request()->routeIs('security.index') && request()->query('section') === 'users'],
            ['label' => 'Configuración', 'url' => route('security.index', ['section' => 'configuration']), 'active' => request()->routeIs('security.index') && request()->query('section') === 'configuration'],
        ],
    ];

    $navigationPermissionMap = [
        'Finanzas' => [
            'OC Vigentes' => 'finance.orders.active',
            'OC Historial' => 'finance.orders.history',
            'OP Pendientes' => 'finance.construction.active',
            'OP Historial' => 'finance.construction.history',
            'Pago Servicios' => 'finance.services.payments',
            'Historial de Servicios por mes' => 'finance.services.history',
            'OS Vigentes' => 'finance.supply.active',
            'OS Historial' => 'finance.supply.history',
            'OR Vigentes' => 'finance.reimbursements.active',
            'OR Historial' => 'finance.reimbursements.history',
            'Autorizaciones' => 'finance.authorizations',
            'Proveedores' => 'finance.providers',
            'Empresas y Negocios' => 'finance.companies',
            'Servicios' => 'finance.services.catalog',
            'Centro de agentes' => 'finance.agents',
        ],
        'Compras y Suministros' => [
            'Nueva OC' => 'procurement.orders.create',
            'Pagadas' => 'procurement.orders.paid',
            'Pendientes de Pago' => 'procurement.orders.pending_payment',
            'Mis Ordenes' => 'procurement.orders.mine',
            'Rechazadas' => 'procurement.orders.rejected',
            'Nueva OS' => 'procurement.supply.create',
            'OS Pendientes' => 'procurement.supply.pending',
            'OS Historial' => 'procurement.supply.history',
            'Nueva OR' => 'procurement.reimbursements.create',
            'OR Pendientes' => 'procurement.reimbursements.pending',
            'OR Historial' => 'procurement.reimbursements.history',
            'Alta de Proveedor' => 'procurement.providers',
        ],
        'Almacenes e Inventarios' => [
            'OC Pagadas' => 'inventory.orders.paid',
            'Historial' => 'inventory.orders.history',
            'OS por Entregar' => 'inventory.supply.active',
            'Inventarios' => 'inventory.stock',
            'Almacenes' => 'inventory.warehouses',
        ],
        'Servicios' => [
            'Servicios Mensuales' => 'services.months',
            'Historial de Servicios por mes' => 'services.history',
            'Servicios' => 'services.catalog',
            'Pagar servicio ocasional' => 'services.create',
        ],
        'Recursos Humanos' => [
            'Inicio' => 'human_resources.dashboard',
            'Registro de candidatos' => 'human_resources.candidates',
            'Contratos' => 'human_resources.contracts',
            'Empleados' => 'human_resources.employees',
            'Pendientes de Aprobación' => 'human_resources.pending_approvals',
            'Nómina' => 'human_resources.payroll',
            'Horas extras' => 'human_resources.overtime',
            'Reportes' => 'human_resources.reports',
            'Configuración' => 'human_resources.configuration',
            'Gerentes y Sucursales' => 'human_resources.managers_branches',
            'Personal y capacitación' => 'human_resources.training',
        ],
        'Administracion de obra' => [
            'Panel general' => 'construction.dashboard',
            'Generadores de obra' => 'construction.generators',
            'Materiales e insumos' => 'construction.materials',
            'Mano de obra' => 'construction.labor',
            'Calendario y Avances' => 'construction.calendar',
            'Historial de pagos' => 'construction.payments',
            'Ordenes de suministro' => 'construction.supply',
            'Almacenes' => 'construction.warehouses',
            'Compras' => 'construction.purchases',
            'Tabulador de precios unitarios' => 'construction.unit_prices',
            'Alta de proveedor' => 'construction.providers',
        ],
        'Administracion de Plazas' => [
            'Panel general' => 'plazas.dashboard',
            'Administracion y Cobranza' => 'plazas.administration',
            'Contratos' => 'plazas.contracts',
            'Marketplace' => 'plazas.marketplace',
            'Arrendatarios' => 'plazas.tenants',
            'Catalogo de locales' => 'plazas.properties',
            'Marketing local' => 'plazas.local_marketing',
            'Alta de Usuarios' => 'plazas.users',
        ],
        'Seguridad y Vigilancia' => [
            'Empresas' => 'security.dashboard',
            'Sucursales' => 'security.branches',
            'Analíticos' => 'security.analytics',
            'Alertas' => 'security.alerts',
            'Usuarios' => 'security.users',
            'Reportes' => 'security.reports',
            'Cámaras' => 'security.cameras',
            'Configuración' => 'security.configuration',
        ],
    ];

    $superAdminNavGroups = collect($superAdminNavGroups)
        ->map(fn (array $items, string $groupLabel) => collect($items)
            ->map(function (array $item) use ($navigationPermissionMap, $groupLabel) {
                $item['permission'] = $item['permission'] ?? ($navigationPermissionMap[$groupLabel][$item['label']] ?? null);

                return $item;
            })
            ->all())
        ->all();

    $currentUser = auth()->user();
    $visibleNavGroups = $currentUser->role === 'superadmin'
        ? $superAdminNavGroups
        : collect($superAdminNavGroups)
            ->except('Superadministrador')
            ->map(function (array $items, string $groupLabel) use ($currentUser) {
                $visibleItems = collect($items)
                    ->filter(fn (array $item) => (
                        (filled($item['permission']) && $currentUser->canNavigateTo($item['permission']))
                        || (filled($item['alternative_permission'] ?? null) && $currentUser->canNavigateTo($item['alternative_permission']))
                    ) && (!($item['requires_service_catalog'] ?? false)
                        || $currentUser->canNavigateTo('services.catalog')
                        || $currentUser->canNavigateTo('finance.services.catalog'))
                        && (!($item['requires_service_months'] ?? false)
                            || $currentUser->canNavigateTo('services.months')))
                    ->values()
                    ->all();

                foreach ($visibleItems as $index => &$item) {
                    if ($currentUser->role !== 'finance' && $groupLabel !== 'Servicios') {
                        unset($item['menu_box'], $item['menu_box_start'], $item['menu_box_end'], $item['menu_box_title']);
                        continue;
                    }

                    $box = $item['menu_box'] ?? null;
                    if ($box === null) {
                        continue;
                    }

                    $item['menu_box_start'] = ($visibleItems[$index - 1]['menu_box'] ?? null) !== $box;
                    $item['menu_box_end'] = ($visibleItems[$index + 1]['menu_box'] ?? null) !== $box;
                    if ($item['menu_box_start']) {
                        $item['menu_box_title'] = collect($items)->firstWhere('menu_box', $box)['menu_box_title'] ?? null;
                    }
                }
                unset($item);

                return $visibleItems;
            })
            ->filter()
            ->all();
    $suppressGlobalMessages = request()->routeIs('security.index')
        && request()->query('section') === 'branches';
    $isSecurityFavoriteDashboard = request()->routeIs('security.index')
        && request()->query('section', 'companies') === 'companies';
    $isMarketingWorkspace = request()->routeIs('marketing.index', 'marketing.companies.index', 'marketing.campaigns.index', 'marketing.leads.index', 'marketing.conversations.index');

    $farmasomaScope = $scope ?? ['company_id' => 'all', 'campaign_id' => 'all'];
    $farmasomaMarketingNavigation = [
        ['Panel general','summary','marketing.dashboard','marketing.dashboard','marketing.companies.*','marketing.facebook.*','marketing.instagram.*'],
        ['Campañas','campaign','marketing.campaigns.index','marketing.campaigns.*'],
        ['Leads','users','marketing.leads.index','marketing.leads.*'],
        ['Conversaciones','conversation','marketing.conversations','marketing.conversations*'],
        ['Reportes','report','marketing.reports','marketing.reports*'],
        ['Usuarios','users','marketing.users.index','marketing.users.*'],
        ['Configuración','settings','marketing.settings','marketing.settings*'],
    ];
    $operationIcons = ['Superadministrador'=>'settings','Finanzas'=>'summary','Compras y Suministros'=>'inbox','Almacenes e Inventarios'=>'grid','Servicios'=>'clock','Recursos Humanos'=>'users','Administracion de obra'=>'company','Administracion de Plazas'=>'company','Contratos Gobierno'=>'report','Seguridad y Vigilancia'=>'shield'];
@endphp
@include('partials.farmasoma-sidebar')
