# Farmasoma Laravel

Aplicación nativa de Laravel 12 y PHP 8.2+, reconstruida desde la versión actual de `farmasoma-web`. La página publicitaria, el inicio de sesión y el módulo de marketing se sirven con Blade. La lógica de negocio reside en controladores y servicios PHP; Eloquent persiste los datos en tablas relacionadas.

## Ejecución local

Desde la terminal de Laragon, en esta carpeta:

```powershell
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

Abrir http://127.0.0.1:8000. El directorio público de Apache/Nginx debe apuntar a `public/`.

La integración de Gestión Empresarial incorpora los módulos de SAS al diseño y navegación de Farmasoma. Para preparar los recursos de un checkout nuevo, ejecuta `npm ci` y `npm run build`; los archivos de `public/build` no se guardan en Git. Laravel sirve la aplicación y no requiere un servidor Node en producción.

Consulta la [guía de integración y despliegue](docs/integracion-gestion-empresarial.md) para instalar dependencias, aplicar las migraciones y conocer los módulos que aún conservan sus datos en el navegador.

## Datos y acceso

La conexión se configura en `.env`. Las migraciones admiten MySQL y SQLite; las pruebas usan SQLite en memoria. Las tablas principales son `users`, `companies`, `campaigns`, `leads`, `conversations`, `messages`, `activities`, `workspace_settings` y `whatsapp_receipts`. Los campos de configuración flexible usan columnas JSON dentro de la base de datos; no son archivos de persistencia.

Para crear o restablecer una cuenta (la contraseña se pide sin mostrarla):

```powershell
php artisan farmasoma:account adminlocal
```

Roles: `superadmin`, `admin`, `asesor`, `viewer`. Superadministradores y administradores gestionan empresas, campañas, cuentas de canales y preferencias. Los asesores pueden gestionar leads. Consulta solo lee. Solo superadministradores administran usuarios. Debe conservarse al menos un superadministrador activo.

## Importación desde la web actual

```powershell
php artisan farmasoma:import "C:\laragon\www\farmasoma-web"
```

El comando lee los archivos originales y traslada registros con sus relaciones. No copia los JSON, el servidor Node ni módulos `.mjs` al proyecto. Repetirlo no duplica ni sobrescribe registros ya importados. Cada cuenta nueva recibe una contraseña temporal Laravel que se muestra una vez en la terminal. Los hashes scrypt del sistema anterior no se reutilizan. Guarda las contraseñas mostradas o restablécelas con `farmasoma:account`.

Conserva el proyecto fuente como respaldo hasta validar la migración. Las variables privadas de WhatsApp se configuran por separado en `.env`; nunca se publican dentro de `public/`.

## WhatsApp

Ruta: `/api/webhooks/whatsapp` (GET para verificación, POST para recepción firmada). Variables:

```dotenv
META_APP_ID=
META_APP_SECRET=
WHATSAPP_VERIFY_TOKEN=
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_BUSINESS_ACCOUNT_ID=
WHATSAPP_COMPANY_ID=farmasoma
WHATSAPP_DEFAULT_CAMPAIGN_ID=
PUBLIC_BASE_URL=
```

El identificador de empresa y de campaña admite el identificador original importado; también admite el ID de la tabla. `PUBLIC_BASE_URL` debe ser una dirección pública HTTPS que apunte a esta aplicación. No se registra automáticamente un webhook en Meta al instalar el proyecto.

La recepción conserva validación HMAC, selección del receptor, deduplicación transaccional, contactos, mensajes de varios tipos, metadatos y atribución por ID de anuncio. Los mensajes sin referencia heredan la atribución del mensaje anterior en orden cronológico. Una referencia nueva sin campaña reconocida reinicia la atribución. Los reintentos no duplican registros.

Como en la web fuente, el envío de respuestas y la descarga de adjuntos no están habilitados. Meta Ads, Instagram, Facebook, ChatGPT, X y Google Ads registran cuentas para organizar campañas; no sincronizan proveedores externos. Las automatizaciones se muestran como pendientes.

## Verificación

```powershell
php artisan test
php artisan route:list
php artisan view:cache
```

La cobertura incluye página pública, sesiones, limitación de intentos, pantallas vacías y con datos, permisos, formularios, relaciones, reportes y CSV, recepción de WhatsApp y migración idempotente. Las pruebas nunca usan la base de datos de trabajo.

## Correspondencia de pantallas

| Web actual | Laravel |
|---|---|
| Página publicitaria | `/` → `resources/views/home.blade.php` |
| Aviso de privacidad | `/aviso-de-privacidad` |
| Acceso desde el modal de la página principal | POST `/`; GET `/login` redirige a `/?login=1` |
| Panel general | `/marketing?tab=channels`, `/marketing?tab=summary` |
| Empresas | `/marketing/companies` |
| Campañas | `/marketing/campaigns` |
| Leads | `/marketing/leads` |
| Conversaciones | `/marketing/conversations` |
| Reportes y exportación CSV | `/marketing/reports`, `/marketing/reports/export` |
| Usuarios | `/marketing/users` |
| Preferencias | `/marketing/settings` |

El diseño usa los recursos visuales de la web actual. No se incorporó la aplicación Laravel de referencia del paquete portable. Los anteriores enlaces `login.html`, `index.html` y `privacidad.html` redirigen a rutas Laravel. El panel usa rutas reales y formularios; no carga la antigua aplicación JavaScript ni una API que reescriba un documento JSON completo.


## Conexión de WhatsApp conservada

Las credenciales del proyecto anterior ya se conservaron y el receptor HTTPS aislado está preparado. Consulta `CONEXION-WHATSAPP.md` para actualizar la URL en Meta y volver a iniciar la conexión con `scripts/start-whatsapp.ps1`. El archivo privado `.env.webhook.txt` contiene los valores para copiar, sin necesidad de generar otro token.


El acceso es único y está en el modal de la página principal. Los visitantes de páginas protegidas vuelven a `/?login=1`; después de autenticar se conserva la página que intentaban abrir. Si ya hay sesión activa, el icono de perfil abre el panel directamente.
