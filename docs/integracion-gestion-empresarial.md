# Despliegue de Gestión Empresarial

Esta integración amplía Farmasoma con compras, inventario, finanzas, construcción, servicios, seguridad y los paneles de RH, Plazas y Contratos Gobierno. Ejecutar los comandos desde la raíz del proyecto en el entorno de destino.

## Preparación

1. Respaldar y comprobar la restauración de la base de datos antes de ejecutar migraciones. Conservar también una copia de los archivos de la versión anterior, la configuración privada y los archivos cargados en `storage`.
2. Desplegar el código revisado y sus archivos `composer.lock` y `package-lock.json`. Conservar el `.env` y el `APP_KEY` del destino. No copiar el `.env` de revisión, `database/integration.sqlite`, otros SQLite de pruebas ni cachés locales.
3. Confirmar que PHP, Composer y Node.js cumplen los requisitos de los archivos de dependencias, y que el proceso PHP puede escribir en `storage` y `bootstrap/cache`. Programar una ventana de mantenimiento para las migraciones y la sustitución de archivos.

## Instalación y migración

```sh
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan optimize:clear
php artisan migrate --force
```

`public/build` está ignorado por Git: hay que compilarlo en el destino o incluir el resultado de la compilación en el artefacto de despliegue. No instalar dependencias de Node.js con `--omit=dev` antes de compilar; Vite está en las dependencias de desarrollo.

Las migraciones SAS son incrementales y deben aplicarse sobre la base existente. No ejecutar seeders, `migrate:fresh`, `migrate:refresh`, `db:wipe` ni `key:generate`. Algunos cambios también normalizan datos existentes, por lo que el respaldo de la base es necesario.

Después del despliegue, volver a limpiar las cachés con `php artisan optimize:clear`. Si el entorno usa cachés de configuración o vistas, regenerarlas con `php artisan config:cache` y `php artisan view:cache`. Reiniciar los procesos persistentes de la aplicación que estén activos para que carguen el código nuevo.

Comprobar `php artisan migrate:status`, el inicio de sesión y el acceso a los módulos con sus permisos. Revisar que se carguen los estilos y scripts, y que los flujos existentes de conversaciones sigan funcionando. Para revertir un despliegue fallido, restaurar conjuntamente la versión de archivos y la base respaldada; no asumir que un rollback de migraciones recuperará los datos anteriores.

## Cámaras y MediaMTX

El grabador MediaMTX es un servicio externo; esta integración no instala ni inicia su ejecutable. La conexión de cámaras requiere ese servicio y un archivo de configuración accesible para PHP. Ajustar estas variables en el `.env` privado del destino según `config/services.php`:

| Variable | Valor predeterminado / propósito |
| --- | --- |
| `CAMERA_RECORDER_API_URL` | `http://127.0.0.1:9997`; API local del grabador. |
| `CAMERA_RECORDER_HLS_URL` | `http://127.0.0.1:8888`; dirección de reproducción que debe ser accesible desde los navegadores de los usuarios. |
| `CAMERA_RECORDER_CONFIG_PATH` | Ruta absoluta al archivo; por defecto `storage/app/camera-recorder/mediamtx.local.yml` dentro del proyecto. |
| `CAMERA_RECORDER_READY_ATTEMPTS` | `20`; intentos para comprobar que la señal esté lista. |

En un servidor remoto, `127.0.0.1` como URL HLS apunta a la computadora de cada usuario: configurar una dirección alcanzable por ellos. Mantener privados el archivo MediaMTX y sus credenciales de cámaras; no agregarlos al repositorio. La dependencia `symfony/yaml` debe estar incluida en las dependencias de producción de Composer.

## Datos de los paneles en el navegador

Los paneles de RH, Plazas y Contratos Gobierno guardan sus datos operativos en `localStorage`, separados por usuario de la aplicación y por navegador/origen. Esos datos no se sincronizan automáticamente entre equipos y no quedan incluidos en el respaldo SQL del servidor. Cambiar de navegador o dominio, o borrar sus datos, puede dejar ese estado inaccesible o eliminarlo. Conservar los datos del navegador y las exportaciones disponibles antes de una migración de equipo o dominio. Los registros y archivos que sí se envían a Laravel siguen dependiendo de los respaldos del servidor.
