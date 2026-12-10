const departments = [
  "Recursos Humanos",
  "Finanzas",
  "Tecnología",
  "Operaciones",
  "Comercial",
  "Sucursales",
  "Ventas",
  "Compras",
  "Almacen",
  "Seguridad",
  "Administración",
  "Contabilidad",
  "Jurídico",
  "Logística",
  "Mantenimiento"
];
const positions = [
  "Analista de Nómina",
  "Generalista RH",
  "Desarrollador Frontend",
  "Contador Senior",
  "Coordinador Operativo",
  "Ejecutivo Comercial",
  "Gerente de Finanzas",
  "Especialista Legal Laboral",
  "Diseñador UX/UI",
  "Supervisor de Planta"
];

const contractTypes = [
  "Tiempo indeterminado",
  "Tiempo determinado",
  "Obra determinada",
  "Temporada",
  "Periodo de prueba",
  "Capacitación inicial",
  "Convenio modificatorio",
  "Carta oferta",
  "Acuerdo de confidencialidad",
  "Convenio de terminación",
  "Personalizado"
];

const incidenceTypes = [
  "Falta",
  "Retardo",
  "Horas extra",
  "Incapacidad",
  "Vacaciones",
  "Permiso con goce",
  "Permiso sin goce",
  "Bono",
  "Comisión",
  "Descuento",
  "Préstamo",
  "Anticipo",
  "Ajuste",
  "Retroactivo",
  "Prima dominical",
  "Prima vacacional",
  "Día festivo trabajado"
];

const banks = ["BBVA", "Banorte", "Santander", "Citibanamex", "HSBC", "Scotiabank"];

function makeConcepts() {
  const perceptions = [
    ["P001", "Sueldo", "Ordinaria", true, false, true, true, "Días pagados", "sueldoDiario * días", 0, "Automática"],
    ["P002", "Horas extra", "Extraordinaria", true, true, true, false, "Horas", "horas * tarifa", 9, "Incidencia"],
    ["P003", "Bonos", "Variable", true, true, false, false, "Importe", "importe autorizado", 0, "Manual"],
    ["P004", "Comisiones", "Variable", true, false, false, false, "Porcentaje", "ventas * %", 0, "Manual"],
    ["P005", "Aguinaldo", "Prestación", true, true, false, false, "Proporcional", "días aguinaldo", 30, "Especial"],
    ["P006", "Prima vacacional", "Prestación", true, true, false, false, "Porcentaje", "vacaciones * 25%", 0, "Automática"],
    ["P007", "Prima dominical", "Prestación", true, true, true, false, "Días", "días * 25%", 0, "Incidencia"],
    ["P008", "PTU", "Prestación", true, true, false, false, "Importe", "base PTU", 0, "Especial"],
    ["P009", "Premios", "Variable", true, true, false, false, "Importe", "importe", 0, "Manual"],
    ["P010", "Gratificaciones", "Variable", true, true, false, false, "Importe", "importe", 0, "Manual"],
    ["P011", "Retroactivos", "Ajuste", true, false, true, false, "Diferencia", "nuevo - anterior", 0, "Ajuste"],
    ["P012", "Vales", "Previsión social", false, true, false, true, "Porcentaje", "sueldo * 10%", 0, "Automática"],
    ["P013", "Fondo de ahorro", "Previsión social", false, true, true, true, "Porcentaje", "sueldo * 6%", 0, "Automática"],
    ["P014", "Despensa", "Previsión social", false, true, false, true, "Importe fijo", "monto mensual", 0, "Automática"],
    ["P015", "Otras percepciones", "Otra", true, true, false, false, "Importe", "importe", 0, "Manual"]
  ].map((item, index) => ({
    id: index + 1,
    key: item[0],
    name: item[1],
    type: item[2],
    taxed: item[3],
    exempt: item[4],
    integrable: item[5],
    recurring: item[6],
    calculationType: item[7],
    formula: item[8],
    cap: item[9],
    application: item[10],
    status: "Activo"
  }));

  const deductions = [
    ["D001", "ISR", "Fiscal", true, 0, 0, "Tarifa ISR mensual", 0, 1, "", "", 0],
    ["D002", "IMSS", "Seguridad social", true, 0, 0, "SBC * cuotas obreras", 0, 2, "", "", 0],
    ["D003", "INFONAVIT", "Vivienda", true, 5, 0, "SBC * factor", 0, 3, "2026-01-01", "", 0],
    ["D004", "FONACOT", "Crédito", true, 0, 650, "Importe fijo", 650, 4, "2026-02-01", "2026-12-31", 5200],
    ["D005", "Préstamos", "Crédito interno", false, 0, 900, "Saldo / parcialidades", 0, 5, "2026-05-01", "", 6300],
    ["D006", "Anticipos", "Ajuste", false, 0, 1200, "Importe autorizado", 0, 6, "", "", 0],
    ["D007", "Pensión alimenticia", "Judicial", true, 20, 0, "Neto * porcentaje", 0, 1, "2026-01-01", "", 0],
    ["D008", "Faltas", "Laboral", true, 0, 0, "sueldoDiario * días", 0, 2, "", "", 0],
    ["D009", "Descuentos", "Manual", false, 0, 0, "Importe", 0, 7, "", "", 0],
    ["D010", "Fondo de ahorro", "Previsión social", true, 6, 0, "sueldo * 6%", 0, 5, "", "", 0],
    ["D011", "Caja de ahorro", "Ahorro", false, 0, 500, "Importe fijo", 0, 6, "", "", 2400],
    ["D012", "Seguro", "Prestación", true, 0, 220, "Importe fijo", 0, 8, "", "", 0],
    ["D013", "Deducción comedor", "Servicio", false, 0, 310, "Consumos", 0, 9, "", "", 0],
    ["D014", "Ajuste redondeo", "Ajuste", true, 0, 0, "Redondeo", 0, 10, "", "", 0],
    ["D015", "Otras deducciones", "Otra", false, 0, 0, "Manual", 0, 10, "", "", 0]
  ].map((item, index) => ({
    id: index + 1,
    key: item[0],
    name: item[1],
    type: item[2],
    automatic: item[3],
    percent: item[4],
    fixedAmount: item[5],
    formula: item[6],
    cap: item[7],
    priority: item[8],
    startDate: item[9],
    endDate: item[10],
    balance: item[11],
    status: "Activo"
  }));

  return { perceptions, deductions };
}

function makeTemplates() {
  return [
    {
      id: 1,
      name: "Contrato por tiempo indeterminado",
      version: "v3.2",
      status: "Activo",
      updatedAt: "2026-07-11",
      clauses: [
        { name: "Confidencialidad", active: true },
        { name: "Propiedad intelectual", active: true },
        { name: "Protección de datos", active: true },
        { name: "No competencia", active: false },
        { name: "Terminación", active: true }
      ],
      body: "Entre {{Empresa}} y {{Nombre del empleado}}, se celebra contrato para desempeñar el puesto de {{Puesto}} en {{Departamento}}, con sueldo mensual de {{Sueldo}} y jornada {{Jornada}}."
    },
    {
      id: 2,
      name: "Convenio modificatorio",
      version: "v1.8",
      status: "Activo",
      updatedAt: "2026-06-30",
      clauses: [
        { name: "Cambio de sueldo", active: true },
        { name: "Cambio de puesto", active: true },
        { name: "Ratificación de condiciones", active: true }
      ],
      body: "Las partes acuerdan modificar las condiciones del contrato vigente a partir de {{Fecha de firma}}."
    }
  ];
}

// Transactional records start empty. Catalogs and document templates remain available.
export function createInitialData() {
  const concepts = makeConcepts();
  return {
    employees: [],
    departments,
    branches: [],
    companies: [],
    positions,
    banks,
    contractTypes,
    incidenceTypes,
    contracts: [],
    payrollPeriods: [],
    incidences: [],
    perceptions: concepts.perceptions,
    deductions: concepts.deductions,
    receipts: [],
    alerts: [],
    paymentBatch: {
      id: null, period: "", company: "", payDate: "", bank: "", method: "",
      employeeCount: 0, totalAmount: 0, status: "Sin generar", folio: "", details: []
    },
    rejectedPayments: [],
    audit: [],
    vacations: [],
    managers: [],
    overtimeRequests: [],
    candidates: [],
    templates: makeTemplates(),
    approvalFlow: [
      ["Nómina calculada", "Nómina"],
      ["Revisión de Recursos Humanos", "Recursos Humanos"],
      ["Revisión de Nómina", "Nómina"],
      ["Revisión de Finanzas", "Finanzas"],
      ["Aprobación de Dirección", "Dirección"],
      ["Autorización de pago", "Finanzas"],
      ["Nómina pagada", "Finanzas"],
      ["Periodo cerrado", "Nómina"]
    ].map(([name, role], index) => ({ id: index + 1, name, role, status: "Pendiente", user: "", date: "", comment: "" })),
    payrollValidations: [],
    tasks: [],
    settings: {
      salaryAccess: true,
      closedPeriodsLocked: true,
      bankMasking: true,
      contractAlerts: [90, 60, 30, 15, 7, 0],
      overtimeCutoffDays: { first: 15, second: 30 },
      sessionTimeout: 30
    }
  };
}

export const roles = [
  "Superadministrador",
  "Recursos Humanos",
  "Nómina",
  "Finanzas",
  "Dirección",
  "Gerente de sucursal",
  "Empleado"
];

export const menuItems = [
  { route: "dashboard", label: "Inicio", icon: "layout-dashboard" },
  { route: "candidates", label: "Registro de candidatos", icon: "badge-user" },
  { route: "contracts", label: "Contratos", icon: "file-signature" },
  { route: "employees", label: "Empleados", icon: "users" },
  { route: "pending-approvals", label: "Pendientes de Aprobación", icon: "shield" },
  { route: "payroll", label: "Nómina", icon: "calculator" },
  { route: "overtime", label: "Horas extras", icon: "calendar-alert" },
  { route: "reports", label: "Reportes", icon: "chart" },
  { route: "config", label: "Configuración", icon: "settings" },
  { route: "managers", label: "Gerentes", icon: "badge-user", superOnly: true }
];

export const screenGroups = {
  "pending-approvals": ["pending-approvals"],
  candidates: ["candidates"],
  employees: ["employees", "employee-new", "employee-profile", "employee-documents", "vacations"],
  contracts: ["contracts", "contracts-list", "contracts-drafts", "contract-create", "contract-editor", "contract-approval", "contract-signature", "contract-renewal", "termination"],
  payroll: ["payroll", "payroll-history", "payroll-period", "payroll-calc", "payroll-summary", "validations", "payroll-authorization", "settlement", "incidences", "concepts", "perceptions", "deductions", "payments", "dispersion", "rejected-payments", "receipts", "receipt-view"],
  overtime: ["overtime"],
  concepts: ["concepts", "perceptions", "deductions"],
  payments: ["payments", "dispersion", "rejected-payments"],
  receipts: ["receipts", "receipt-view"],
  config: ["config", "template-editor", "audit"],
  managers: ["managers"]
};

export const routeTitles = {
  login: "Inicio de sesión",
  "pending-approvals": "Pendientes de Aprobación",
  dashboard: "Inicio",
  candidates: "Registro de candidatos",
  employees: "Listado de empleados",
  "employee-new": "Alta de empleado",
  "employee-profile": "Perfil del empleado",
  "employee-documents": "Expediente documental",
  contracts: "Listado de contratos",
  "contracts-list": "Listado de contratos",
  "contracts-drafts": "Contratos en elaboración",
  "contract-create": "Crear contrato",
  "contract-editor": "Editor de contrato",
  "contract-approval": "Flujo de autorización",
  "contract-signature": "Firma digital",
  "contract-renewal": "Renovación de contrato",
  termination: "Terminación laboral",
  payroll: "Dashboard de nómina",
  "payroll-history": "Historial de nóminas",
  overtime: "Horas extras",
  "payroll-period": "Crear periodo de nómina",
  incidences: "Registro de incidencias",
  concepts: "Conceptos de nómina",
  perceptions: "Catálogo de percepciones",
  deductions: "Catálogo de deducciones",
  "payroll-calc": "Cálculo individual de nómina",
  "payroll-summary": "Resumen general de nómina",
  validations: "Validaciones y errores",
  "payroll-authorization": "Autorización de nómina",
  payments: "Generación de pagos",
  dispersion: "Detalle de dispersión",
  "rejected-payments": "Pagos rechazados",
  receipts: "Recibos de nómina",
  "receipt-view": "Vista del recibo",
  settlement: "Cálculo de finiquito",
  reports: "Reportes",
  managers: "Gerentes",
  config: "Configuración",
  "template-editor": "Editor de plantillas",
  vacations: "Vacaciones",
  audit: "Historial y auditoría"
};
