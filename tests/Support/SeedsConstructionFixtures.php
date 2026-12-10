<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;

/** Explicit test records, never installed by application migrations. */
trait SeedsConstructionFixtures
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedConstructionProjects();
        $this->seedConstructionPayrolls();
        $this->seedConstructionPayments();
        $this->seedConstructionSchedule();
        $this->normalizeConstructionFixtures();
    }

    private function seedConstructionProjects(): void
    {
        if (DB::table('construction_projects')->exists()) {
            return;
        }

        $now = now();
        $companyId = DB::table('companies')->value('id');
        $userId = DB::table('users')->where('role', 'superadmin')->value('id') ?? DB::table('users')->value('id');

        $clients = [
            ['name' => 'Inmobiliaria Los Pinos', 'rfc' => 'ILP260730A12', 'contact_name' => 'Mariana Fuentes', 'phone' => '55 1000 2000', 'email' => 'contacto@lospinos.local', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Corporativo Norte', 'rfc' => 'CNO260730B22', 'contact_name' => 'Ricardo Montes', 'phone' => '55 2000 3000', 'email' => 'obra@corporativonorte.local', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Desarrollos Industriales MX', 'rfc' => 'DIM260730C33', 'contact_name' => 'Laura Paredes', 'phone' => '55 3000 4000', 'email' => 'industrial@dimx.local', 'created_at' => $now, 'updated_at' => $now],
        ];

        DB::table('construction_clients')->insert($clients);
        $clientIds = DB::table('construction_clients')->pluck('id', 'name');

        $projects = [
            [
                'project_key' => 'OBR-001',
                'name' => 'Residencial Los Pinos',
                'client_id' => $clientIds['Inmobiliaria Los Pinos'] ?? null,
                'location' => 'Naucalpan, Estado de Mexico',
                'project_type' => 'Residencial',
                'modality' => 'Precio alzado',
                'status' => 'En ejecucion',
                'contracted_value' => 18500000,
                'estimated_amount' => 9200000,
                'paid_amount' => 7850000,
                'retention_amount' => 460000,
                'physical_progress' => 54,
                'financial_progress' => 42,
                'photo_path' => '/images/construction-projects/residencial-los-pinos.png',
                'start_date' => '2026-01-12',
                'estimated_end_date' => '2026-12-15',
            ],
            [
                'project_key' => 'OBR-002',
                'name' => 'Oficinas Corporativas',
                'client_id' => $clientIds['Corporativo Norte'] ?? null,
                'location' => 'Monterrey, Nuevo Leon',
                'project_type' => 'Oficinas',
                'modality' => 'Administracion',
                'status' => 'En ejecucion',
                'contracted_value' => 32400000,
                'estimated_amount' => 15100000,
                'paid_amount' => 12600000,
                'retention_amount' => 755000,
                'physical_progress' => 38,
                'financial_progress' => 33,
                'photo_path' => '/images/construction-projects/oficinas-corporativas.png',
                'start_date' => '2026-03-04',
                'estimated_end_date' => '2027-02-28',
            ],
            [
                'project_key' => 'OBR-003',
                'name' => 'Bodega Industrial',
                'client_id' => $clientIds['Desarrollos Industriales MX'] ?? null,
                'location' => 'Queretaro, Queretaro',
                'project_type' => 'Industrial',
                'modality' => 'Precio alzado',
                'status' => 'Por iniciar',
                'contracted_value' => 9800000,
                'estimated_amount' => 0,
                'paid_amount' => 0,
                'retention_amount' => 0,
                'physical_progress' => 0,
                'financial_progress' => 0,
                'photo_path' => '/images/construction-projects/bodega-industrial.png',
                'start_date' => '2026-09-01',
                'estimated_end_date' => '2027-03-15',
            ],
        ];

        foreach ($projects as $project) {
            DB::table('construction_projects')->insert([
                ...$project,
                'company_id' => $companyId,
                'responsible_user_id' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('construction_audit_logs')->insert([
            [
                'user_id' => $userId,
                'occurred_at' => $now,
                'module' => 'Administracion de obra',
                'action' => 'Modulo importado',
                'description' => 'Se agrego el codigo base de Software Obras al sistema.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

    }

    private function seedConstructionPayrolls(): void
    {
        $projectId = DB::table('construction_projects')->where('project_key', 'OBR-001')->value('id');

        if ($projectId) {
            $now = now();

            DB::table('construction_payrolls')->insert([
                [
                    'construction_project_id' => $projectId,
                    'code' => 'NOM-S26',
                    'contractor' => 'Constructora Norte',
                    'description' => 'Nomina quincenal S26',
                    'area' => 'Mano de obra',
                    'periodicity' => 'Semanal',
                    'period_start' => '2026-06-23',
                    'period_end' => '2026-06-29',
                    'progress' => 55,
                    'amount' => 236900,
                    'status' => 'En revision',
                    'payment_date' => '2026-06-30',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'construction_project_id' => $projectId,
                    'code' => 'NOM-S27',
                    'contractor' => 'Constructora Norte',
                    'description' => 'Nomina quincenal S27',
                    'area' => 'Albanileria / Obra civil',
                    'periodicity' => 'Quincenal',
                    'period_start' => '2026-08-16',
                    'period_end' => '2026-08-31',
                    'progress' => 55,
                    'amount' => 93300,
                    'status' => 'En revision',
                    'payment_date' => '2026-08-13',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

    }

    private function seedConstructionPayments(): void
    {
        $now = now();

        DB::table('construction_payrolls')->orderBy('id')->get()->each(function ($payroll) use ($now): void {
            $dueDate = $payroll->payment_date
                ?: Carbon::parse($payroll->period_end)->addDays(5)->toDateString();

            DB::table('construction_payrolls')->where('id', $payroll->id)->update([
                'payment_due_date' => $dueDate,
                'payment_date' => in_array($payroll->status, ['Pagada', 'Pagado'], true) ? $payroll->payment_date : null,
            ]);

            DB::table('construction_payment_orders')->insert([
                'construction_project_id' => $payroll->construction_project_id,
                'construction_payroll_id' => $payroll->id,
                'type' => 'Nomina',
                'code' => $payroll->code,
                'description' => $payroll->description,
                'contractor' => $payroll->contractor,
                'area' => $payroll->area,
                'periodicity' => $payroll->periodicity,
                'period_start' => $payroll->period_start,
                'period_end' => $payroll->period_end,
                'payment_due_date' => $dueDate,
                'progress' => $payroll->progress,
                'amount' => $payroll->amount,
                'status' => $payroll->status,
                'paid_on' => in_array($payroll->status, ['Pagada', 'Pagado'], true) ? $payroll->payment_date : null,
                'created_at' => $payroll->created_at ?: $now,
                'updated_at' => $now,
            ]);
        });

        $projectId = DB::table('construction_projects')->where('project_key', 'OBR-001')->value('id');

        if ($projectId) {
            DB::table('construction_payment_orders')->insert([
                [
                    'construction_project_id' => $projectId,
                    'type' => 'Estimacion',
                    'code' => 'PAQ-005',
                    'description' => 'Castillos y dalas Planta alta',
                    'contractor' => null,
                    'area' => 'Obra civil',
                    'periodicity' => 'Quincenal',
                    'period_reference' => 'Pendiente',
                    'payment_due_date' => '2026-08-20',
                    'progress' => 0,
                    'amount' => 1250000,
                    'status' => 'Sin asignar',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'construction_project_id' => $projectId,
                    'type' => 'Estimacion',
                    'code' => 'PAQ-006',
                    'description' => 'Instalacion electrica Planta baja',
                    'contractor' => 'Electricidad SA de CV',
                    'area' => 'Instalaciones',
                    'periodicity' => 'Quincenal',
                    'period_reference' => 'Pendiente',
                    'payment_due_date' => '2026-08-25',
                    'progress' => 40,
                    'amount' => 1320000,
                    'status' => 'En ejecucion',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'construction_project_id' => $projectId,
                    'type' => 'Estimacion',
                    'code' => 'PAQ-007',
                    'description' => 'Instalacion hidraulica Planta baja',
                    'contractor' => 'Hidraulica del Norte',
                    'area' => 'Instalaciones',
                    'periodicity' => 'Quincenal',
                    'period_reference' => 'Pendiente',
                    'payment_due_date' => '2026-08-31',
                    'progress' => 20,
                    'amount' => 1580000,
                    'status' => 'En ejecucion',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'construction_project_id' => $projectId,
                    'type' => 'Estimacion',
                    'code' => 'PAQ-008',
                    'description' => 'Acabado interior Muros PB',
                    'contractor' => null,
                    'area' => 'Albanileria',
                    'periodicity' => 'Quincenal',
                    'period_reference' => 'Pendiente',
                    'payment_due_date' => '2026-09-05',
                    'progress' => 0,
                    'amount' => 2350000,
                    'status' => 'Programado',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

    }

    private function seedConstructionSchedule(): void
    {
        $projectId = DB::table('construction_projects')->where('project_key', 'OBR-001')->value('id');

        if (! $projectId) {
            return;
        }

        $userId = DB::table('users')->where('role', 'superadmin')->value('id')
            ?? DB::table('users')->value('id');
        $now = now();
        $items = [
            ['title' => 'Cimentacion y armado', 'contractor' => 'Constructora Alfa', 'description' => 'Armado de acero y preparacion para colado de zapatas.', 'start_date' => '2026-08-03', 'end_date' => '2026-08-07', 'progress' => 65, 'status' => 'En proceso'],
            ['title' => 'Instalacion electrica', 'contractor' => 'Instalaciones RM', 'description' => 'Canalizacion, cableado y colocacion de centros de carga.', 'start_date' => '2026-08-10', 'end_date' => '2026-08-14', 'progress' => 40, 'status' => 'En proceso'],
            ['title' => 'Colado de losa', 'contractor' => 'Acabados del Centro', 'description' => 'Suministro, bombeo y nivelacion de concreto.', 'start_date' => '2026-08-17', 'end_date' => '2026-08-20', 'progress' => 30, 'status' => 'Programado'],
            ['title' => 'Aplanados interiores', 'contractor' => 'Estructuras MX', 'description' => 'Aplicacion de mortero en muros del primer nivel.', 'start_date' => '2026-08-17', 'end_date' => '2026-08-21', 'progress' => 20, 'status' => 'Programado'],
            ['title' => 'Colocacion de canceleria', 'contractor' => 'Acabados del Centro', 'description' => 'Instalacion de marcos y canceleria de aluminio.', 'start_date' => '2026-08-24', 'end_date' => '2026-08-28', 'progress' => 10, 'status' => 'Programado'],
            ['title' => 'Pruebas hidraulicas', 'contractor' => 'Instalaciones RM', 'description' => 'Pruebas de presion en tuberias y verificacion de fugas.', 'start_date' => '2026-08-31', 'end_date' => '2026-09-02', 'progress' => 0, 'status' => 'Programado'],
        ];

        foreach ($items as $item) {
            DB::table('construction_schedule_items')->insert([
                ...$item,
                'construction_project_id' => $projectId,
                'created_by_user_id' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

    }

    private function normalizeConstructionFixtures(): void
    {
        DB::table('construction_payment_orders as orders')
            ->join('construction_payrolls as payrolls', 'payrolls.id', '=', 'orders.construction_payroll_id')
            ->where('payrolls.periodicity', 'Semanal')
            ->select(['orders.id', 'payrolls.id as payroll_id', 'payrolls.period_start'])
            ->orderBy('orders.id')
            ->get()
            ->each(function ($row): void {
                $periodStart = CarbonImmutable::parse($row->period_start);
                $sunday = $periodStart->addDays((7 - $periodStart->dayOfWeek) % 7);
                $friday = $sunday->addDays(5);

                DB::table('construction_payment_orders')
                    ->where('id', $row->id)
                    ->update([
                        'scheduled_for' => $sunday->toDateString(),
                        'payment_due_date' => $friday->toDateString(),
                    ]);

                DB::table('construction_payrolls')
                    ->where('id', $row->payroll_id)
                    ->update(['payment_due_date' => $friday->toDateString()]);
            });

        $counters = [];
        $now = now();
        $items = DB::table('construction_schedule_items')
            ->orderBy('construction_project_id')
            ->orderBy('id')
            ->get(['id', 'construction_project_id', 'contractor']);

        foreach ($items as $item) {
            $contractor = $this->normalizeContractor((string) $item->contractor);
            $contractorKey = Str::lower($contractor);
            $counterKey = $item->construction_project_id.'|'.$contractorKey;
            $nextSequence = ($counters[$counterKey]['last_sequence'] ?? 0) + 1;

            DB::table('construction_schedule_items')
                ->where('id', $item->id)
                ->update([
                    'contractor' => $contractor,
                    'contractor_key' => $contractorKey,
                    'contractor_sequence' => $nextSequence,
                ]);

            $counters[$counterKey] = [
                'construction_project_id' => $item->construction_project_id,
                'contractor_key' => $contractorKey,
                'contractor' => $contractor,
                'last_sequence' => $nextSequence,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach ($counters as $counter) {
            DB::table('construction_schedule_contractor_counters')->updateOrInsert(
                [
                    'construction_project_id' => $counter['construction_project_id'],
                    'contractor_key' => $counter['contractor_key'],
                ],
                $counter,
            );
        }
    }

    private function normalizeContractor(string $contractor): string
    {
        return preg_replace('/\s+/u', ' ', trim($contractor)) ?: trim($contractor);
    }
}
