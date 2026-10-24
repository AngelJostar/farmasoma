# Conexión de WhatsApp conservada en Laravel

Se conservaron los valores originales de aplicación, secreto, token de verificación, Phone Number ID, cuenta de WhatsApp, empresa receptora y campaña predeterminada. No se crearon credenciales nuevas ni se modificó la configuración del proyecto web original.

## Estado actual

- Receptor Laravel: `http://127.0.0.1:4174/api/webhooks/whatsapp`.
- URL HTTPS activa: `https://terrorism-arrested-soma-dir.trycloudflare.com/api/webhooks/whatsapp`.
- La verificación con el token original y la recepción firmada se comprobaron desde Internet.
- La prueba firmada no contenía mensajes y no creó leads ni conversaciones.
- Firmas y tokens incorrectos fueron rechazados.
- El túnel devuelve 404 para la página pública, login, panel, `.env` y otras APIs.
- El estado «Preparado para recibir» no confirma una suscripción ni una entrega real desde Meta.

## Paso que debe guardarse en Meta

No había una sesión iniciada de Meta disponible para actualizar el webhook automáticamente. En la app existente Farmasoma, reemplaza la URL de devolución de llamada por la nueva URL de arriba y conserva el mismo token de verificación. Ambos valores están listos para copiar en el archivo privado `.env.webhook.txt` de esta carpeta.

Selecciona «Verificar y guardar» y confirma que el campo `messages` esté suscrito. Después envía una prueba desde Meta o un mensaje admitido por la configuración de la app para confirmar la entrega real. No compartas el secreto de la app ni lo pegues en la URL.

## Volver a iniciar el receptor

Desde PowerShell en la carpeta del proyecto:

```powershell
.\scripts\start-whatsapp.ps1
```

El script inicia PHP y Cloudflare en segundo plano. Si el túnel de esta aplicación sigue activo, reutiliza su dirección. Cuando es necesario crear un túnel nuevo, actualiza `PUBLIC_BASE_URL` y `.env.webhook.txt`; esa nueva URL debe guardarse también en Meta.

La herramienta de Cloudflare está en `.local-tools/`; no depende del proyecto web original. El receptor es PHP nativo y no usa el gateway Node anterior. Los identificadores de procesos y la URL se guardan en `storage/app/private/whatsapp-runtime.json`. Los registros de ejecución están en `storage/logs/`.

La dirección `trycloudflare.com` es temporal y cambia al crear otro túnel. Para conservar una URL permanente se necesita configurar un túnel con dominio fijo o publicar Laravel en un alojamiento con HTTPS. No detengas los procesos del receptor y el túnel mientras se realiza la prueba en Meta.

## Archivos privados

`.env`, `.env.webhook.txt`, los registros y la herramienta local están excluidos de Git. El túnel no los sirve. Conserva una copia segura de `.env` junto con `APP_KEY`; no publiques sus valores.
