# Conexión de WhatsApp conservada en Laravel

Se conservaron los valores originales de aplicación, secreto, token de verificación, Phone Number ID, cuenta de WhatsApp, empresa receptora y campaña predeterminada. No se crearon credenciales nuevas ni se modificó la configuración del proyecto web original.

## Estado actual

- Recepción real confirmada el 26 de octubre de 2026 a las 19:03:36 (Ciudad de México): «Prueba Farmasoma 2», POST 200, received=1, duplicates=0, ignored=0. Se creó la conversación 2 y el mensaje 2, y ambos se verificaron en la base y en el panel de Conversaciones.

- Receptor Laravel: `http://127.0.0.1:4174/api/webhooks/whatsapp`.
- URL HTTPS activa: `https://hobby-contest-depends-llp.trycloudflare.com/api/webhooks/whatsapp`.
- La verificación con el token original y la recepción firmada se comprobaron desde Internet.
- La prueba firmada no contenía mensajes y no creó leads ni conversaciones.
- Firmas y tokens incorrectos fueron rechazados.
- El túnel sirve el webhook y, con autorización del usuario del 26 de octubre, el aviso estático en `/aviso-de-privacidad` (GET/HEAD). Inicio, login, panel, `.env`, carpetas de archivos y otras APIs siguen respondiendo 404.
- Comprobación del 26 de octubre de 2026: verificación HTTPS correcta (200), evento vacío firmado aceptado (200), firma incorrecta rechazada (403) y rutas ajenas al webhook cerradas (404).
- Hay dos conversaciones y dos mensajes: una prueba técnica simulada del 24 de octubre y el mensaje real recibido el 26 de octubre. La confirmación actual se basa en el POST real aceptado, su registro en la base y su visualización en el panel; el rótulo por sí solo no monitorea el estado futuro del túnel.
- Se validó un token temporal de acceso a Graph guardado por el usuario en el archivo privado indicado abajo. Tiene los permisos whatsapp_business_management y whatsapp_business_messaging. No hay campañas con identificadores de anuncios. El envío supervisado quedó implementado posteriormente, según la sección siguiente; todavía no se ha realizado una prueba de envío real desde el panel.
- El usuario confirmó mediante capturas del 26 de octubre que la app está publicada, Acciones requeridas no muestra pendientes, la URL del webhook usa el túnel actual y `messages` está suscrito. La suscripción de la app a la cuenta de WhatsApp se confirmó después mediante Graph API.
- La prueba real posterior a la actualización del webhook ya llegó con los identificadores de Farmasoma. La muestra genérica de Meta con IDs ficticios se sigue ignorando para no crear contactos de prueba.

## Respuestas y agente supervisado (26 de octubre de 2026)

En Conversaciones se agregó un editor con «Sugerir respuesta» y «Enviar por WhatsApp». El botón «Configurar agente» abre un pop-up por empresa para nombre, instrucciones e información aprobada. En modo supervisado, la generación produce un borrador editable y el envío requiere una acción humana. Los modos Automático, Supervisado e IA desactivada se eligen por conversación mediante los botones de la bandeja y el editor, según la sección siguiente. Tomar la conversación desactiva su IA.

- `OPENAI_API_KEY`: configurada en el servidor el 26 de octubre de 2026 a partir del archivo privado guardado por el usuario. Excluida de Git y del contenido público; nunca imprimir su valor.
- `OPENAI_MODEL`: `gpt-5.4-mini`, configurable en el servidor.
- `WHATSAPP_ACCESS_TOKEN`: se reutilizó en `.env` el token temporal ya guardado en el archivo privado. Su renovación se gestiona en Meta si caduca; no se comprobó su vigencia con llamadas reales durante esta implementación.
- `WHATSAPP_API_VERSION`: `v26.0`.

Después de configurar una clave en `.env`, ejecutar `php artisan config:clear`. La IA usa Responses API con `store: false`, contexto limitado a la empresa y conversación seleccionadas y sin herramientas externas. En modo supervisado, el asesor revisa y envía el texto por separado. Las instrucciones del agente deben incluir información comercial aprobada antes de usarlo con clientes.

El envío toma el destinatario del registro de la conversación, exige permisos de atención y una ventana de 24 horas desde el mensaje entrante. No implementa plantillas para responder fuera de esa ventana. Cada intento se reserva con UUID antes de llamar a Meta; un reintento con el mismo UUID consulta el registro existente. Un envío ambiguo queda «sin confirmar» y no se reintenta automáticamente. Los estados entregado y leído provienen de callbacks firmados y validados.

La migración `2026_10_26_000001_add_supervised_conversation_agent` agregó configuración por empresa, controles por conversación, borradores y estados de mensajes; se aplicó sin borrar registros. Las pruebas automatizadas de IA y envío usan HTTP simulado y SQLite en memoria. Después de configurar la clave se verificó una generación real con OpenAI desde «Sugerir respuesta» para la conversación 2 («Prueba Farmasoma 2»): se creó un borrador de gpt-5.4-mini, pendiente de revisión y sin usar. Se confirmó en la base el paso de cero a un borrador y cero mensajes salientes. El texto quedó editable en el panel; no se envió ningún mensaje por WhatsApp.

## Modos de IA por conversación (26 de octubre de 2026)

Cada conversación tiene un botón compacto con icono y estado. Al pulsarlo se abre un pop-up con Automático, Supervisado e IA desactivada. Guardar el estado actualiza la fila y el editor sin perder el texto en preparación. El modo automático responde solo a mensajes nuevos posteriores a su activación: no responde retroactivamente a los mensajes existentes. Una petición explícita de atención humana cambia a supervisado. En supervisado se usa «Sugerir respuesta» y se revisa antes de enviar; desactivada permite atención manual.

La migración `2026_10_26_000002_add_automatic_conversation_replies` se aplicó conservando los registros y los modos supervisados existentes. Durante la revisión visual el usuario seleccionó Automático en la conversación 2. El proceso local de la cola `database/ai-replies` quedó iniciado con `scripts/start-conversation-agent.ps1`; el arranque normal de WhatsApp también llama a ese script y reutiliza el proceso si ya está activo. La recepción y el túnel existentes no se reiniciaron. Este proceso depende de que la computadora y los servicios locales sigan encendidos.

En Configurar agente, «Modo de atención» ofrece Por conversación, Automático, Supervisado y Desactivado. La configuración se guarda como `ai_settings.attention_mode`; las configuraciones anteriores se interpretan como Por conversación. Elegir un modo general actualiza las conversaciones existentes y define el de las nuevas; el automático conserva un corte de mensajes para no contestar históricos. Por conversación mantiene los estados actuales y permite modificarlos individualmente. Los modos generales bloquean cambios individuales, salvo tomar o pausar la atención humana. Guardar otras preferencias sin cambiar el modo conserva esas pausas. Las nuevas conversaciones heredan la fecha y el responsable de la activación global original. El selector y su aplicación se validaron con 195 pruebas de backend (1429 aserciones) y pruebas de frontend con proveedores simulados; no se cambió el modo general real durante la validación.

La cola debe compartir la conexión de base de datos del receptor. El mensaje entrante, la ejecución única y el trabajo se guardan en la misma transacción. Antes de generar y reservar el envío se revalidan modo, usuario activo, permisos, empresa, asignación, revisión, configuración y último mensaje. Los duplicados, mensajes antiguos, cambios de modo y envíos manuales invalidan respuestas pendientes. Cada mensaje entrante tiene como máximo una ejecución; los envíos ambiguos y trabajos interrumpidos no se reintentan automáticamente. Desactivar la IA impide nuevas reservas; un envío que ya estaba en curso puede completarse. Un envío automático en curso o sin confirmar bloquea una respuesta manual concurrente para ese mensaje.

Desactivar globalmente el agente cambia sus conversaciones a IA desactivada; volver a habilitarlo no restaura modos automáticos anteriores. Los fallos se registran con códigos sanitizados, sin credenciales ni respuestas crudas de proveedores.

Validación: suite general de 171 pruebas/1189 aserciones aprobada; tras el último ajuste de concurrencia, las 50 pruebas de modos, automático y envío pasaron con 371 aserciones. Las 12 pruebas de frontend también pasaron. Se usaron SQLite en memoria y proveedores simulados. La comprobación al arrancar el proceso mostró cero trabajos pendientes, cero ejecuciones automáticas y cero mensajes salientes; falta la prueba real con un nuevo mensaje del contacto.

## Diagnóstico de recepción del 26 de octubre

El usuario envió una prueba real. La consulta de las 18:23 (Ciudad de México) aún mostraba un mensaje y un recibo del 24 de octubre, sin la nueva prueba. El receptor y el túnel siguen activos. Las comprobaciones sin credenciales devolvieron 200 para el aviso y 403 esperado para el webhook.

El receptor aislado ahora escribe `Farmasoma webhook result` en `storage/logs/webhook-server.log`, con método, estado HTTP y, cuando hay respuesta 200 a un POST, los contadores `received`, `duplicates` e `ignored`. No registra URL, token, firma, remitente ni contenido. Esto permite distinguir transporte, rechazo y aceptación en la siguiente prueba desde Meta.

La muestra enviada desde Meta el 26 de octubre a las 18:45:32 fue recibida a las 18:45:33 (Ciudad de México): POST 200, received=0, duplicates=0, ignored=1. La captura muestra identificadores de prueba ajenos a Farmasoma, por lo que no se creó conversación. Esto confirma la entrega al receptor y la aceptación de la firma de esa prueba. La suscripción a la cuenta real ya se confirmó por Graph y el mensaje real del usuario llegó posteriormente a las 19:03:36.

Para la comprobación por Graph se preparó `storage/app/private/meta-access-token.txt`, excluido de Git y no servido por el receptor público. El usuario ya guardó el token temporal de la aplicación Farmasoma; su validez y permisos se comprobaron mediante consultas autenticadas a Meta. No imprimir ni incluir el token en documentación o URLs.

## Comprobaciones de la cuenta por Graph API

Consultas de solo lectura con Graph v26.0 del 26 de octubre de 2026:

- El token corresponde a la app Farmasoma, ID `692900010220931`.
- La cuenta `1979471416053115` ya tiene suscrita esa app, sin otra página de resultados ni callback alternativo de cuenta.
- El único número devuelto es `1352206224650467`, Farmasoma, `+52 1 56 6629 5797`. Estados: CONNECTED, VERIFIED y CLOUD_API; revisión de cuenta APPROVED. `is_on_biz_app` es false.
- La suscripción de la app a `whatsapp_business_account` está activa, con `messages` v26.0 y el callback del túnel actual.
- `webhook_configuration` del número devuelve únicamente `application`, con ese mismo callback; no hay destino alternativo de número en la respuesta.
- Los permisos whatsapp_business_management y whatsapp_business_messaging están granted.
- No se volvió a registrar el número ni se modificaron suscripciones ya correctas. El usuario confirmó dos palomitas en su primer mensaje, que aún no aparecía en esa revisión. La segunda prueba, «Prueba Farmasoma 2», llegó a las 19:03:36 y se comprobó en registro, base y panel. No se determinó la causa del primer intento.

## Configuración guardada en Meta

No había una sesión iniciada de Meta disponible para actualizar el webhook automáticamente. En la app existente Farmasoma, reemplaza la URL de devolución de llamada por la nueva URL de arriba y conserva el mismo token de verificación. Ambos valores están listos para copiar en el archivo privado `.env.webhook.txt` de esta carpeta.

Selecciona «Verificar y guardar» y confirma que el campo `messages` esté suscrito. Después envía una prueba desde Meta o un mensaje admitido por la configuración de la app para confirmar la entrega real. No compartas el secreto de la app ni lo pegues en la URL.

## Aviso de privacidad publicado

- URL para el campo de política de privacidad de Meta: `https://hobby-contest-depends-llp.trycloudflare.com/aviso-de-privacidad`.
- Si Meta solicita una URL de instrucciones para eliminar datos, la sección correspondiente es la misma URL con `#eliminacion`.
- Se sirve exclusivamente la copia aprobada `entregables/aviso-privacidad/aviso-de-privacidad.html`, sin iniciar Laravel, cookies, scripts ni acceso a directorios. Esa copia incluye sus estilos y enlaces al dominio de Farmasoma.
- Comprobado por HTTPS: respuesta 200 y coincidencia SHA-256 exacta con la copia aprobada. `Cache-Control: no-store, no-transform` evita que Cloudflare oculte el correo de privacidad o modifique el documento. Se conservaron la verificación y recepción firmada del webhook.
- Si se modifica el aviso de Laravel, debe regenerarse y revisarse la copia HTML publicada. La URL temporal depende del túnel y de esta computadora; para uso permanente debe trasladarse a un dominio y alojamiento estables.
- Si se reinicia el túnel con otra dirección, hay que actualizar en Meta tanto el webhook como el aviso de privacidad.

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


## Diagnóstico de recepción y actualización de la bandeja (26 de octubre de 2026)

Se confirmó la recepción real de dos mensajes de un nuevo contacto a las 21:53 y 21:55, hora de Ciudad de México. Se creó la conversación 3 y el agente generó las respuestas. Meta rechazó ambos envíos con `meta_190`. Una consulta de solo lectura a Graph confirmó HTTP 401, código 190, subcódigo 463 y caducidad del token a las 20:00 de ese día. El archivo privado y la configuración del servidor contenían el mismo token. No se registró ni imprimió su valor. La renovación del token quedó solicitada al usuario; los envíos fallidos no se reintentan automáticamente.

La bandeja ahora consulta la misma vista autenticada cada cinco segundos y reemplaza únicamente lista, contadores, encabezado de contacto e historial. Conserva formulario de respuesta, borrador, filtros, selección, foco y posición de lectura. Suspende la actualización con ventanas abiertas, operaciones en curso, página oculta o texto seleccionado; descarta respuestas antiguas después de mutaciones. Los botones de modo de las nuevas filas quedan operativos. No usa franjas de aviso ni envía mensajes como parte de la actualización.

Validación: 29 pruebas de frontend aprobadas, revisión independiente sin bloqueos y 22 pruebas de vistas/funciones de Farmasoma (147 aserciones) en SQLite temporal.

### Renovación verificada del token de envío

El 26 de octubre de 2026 a las 22:03 (Ciudad de México), el token nuevo guardado por el usuario se validó con Graph: HTTP 200 para el número configurado y permiso `whatsapp_business_messaging` concedido. Se actualizó únicamente `WHATSAPP_ACCESS_TOKEN`, se limpió la configuración y se reinició gradualmente el worker de IA. Se comprobó un proceso nuevo en ejecución y que una inicialización nueva del servidor carga exactamente el token del archivo privado, sin revelar valores. La IA sigue habilitada y el modo general sigue en Automático. No se reinició el túnel ni se reintentaron respuestas fallidas anteriores; falta comprobar la entrega de una respuesta a un mensaje entrante nuevo posterior a la renovación.

## Solicitud de asesor y confirmación de recepción (26 de octubre de 2026)

La conversación 3 recibió respuestas automáticas entregadas a las 22:25 y 22:26 después de renovar el token. A las 22:26:45 el contacto solicitó hablar con un asesor. La detección cambió correctamente a Supervisado, pero la implementación anterior terminaba sin enviar acuse ni mostrar una solicitud pendiente. La causa de este silencio fue ese traspaso incompleto, no una nueva caducidad del token.

Con autorización del usuario se envió una confirmación de recepción a las 22:45; el mensaje 15 tiene estado Entregado. La solicitud del mensaje 14 quedó registrada como pendiente de atención humana y el acuse identificado como Sistema. No se asignó un asesor ni se reactivó la IA automática para ese contacto.

Ahora las solicitudes detectadas en modo automático guardan el pendiente y un trabajo de confirmación en la misma transacción de recepción. El texto fijo confirma recepción, sin afirmar que ya existe un asesor asignado y sin llamar a OpenAI. Se reutilizan las reservas únicas de envío, las comprobaciones de permisos, revisión, empresa, configuración y ventana de respuesta; los envíos inciertos no se reintentan. La IA permanece en Supervisado. La solicitud sólo se resuelve al pulsar Tomar conversación, que la asigna al usuario y desactiva la IA para permitir atención manual.

La bandeja y el encabezado muestran Atención humana pendiente. Un pop-up cerrable avisa una vez por solicitud y sesión de usuario, respetando borradores, foco de edición y ventanas abiertas. También puede abrirse desde el icono. El indicador permanece hasta que se toma la conversación, aunque el acuse ya haya sido entregado.

Validación conjunta: 209 pruebas PHP / 1573 aserciones y 37 pruebas JavaScript aprobadas, con SQLite en memoria y proveedores simulados. Revisión independiente sin bloqueos. Comprobación visual del pop-up, indicadores y acuse como Sistema Entregado. El trabajador de la cola se reinició gradualmente a las 22:49 y quedó activo; el receptor y el túnel se conservaron. No se reenviaron mensajes históricos como parte del despliegue.

### Texto de canalización solicitado por el usuario

El usuario pidió que la confirmación diga expresamente que se canalizará al cliente con un asesor humano. Se actualizó el texto fijo a: «Te voy a canalizar con un asesor humano para que continúe con tu atención. Gracias por tu paciencia». Se conserva la solicitud pendiente y no se afirma que un asesor ya la haya tomado. Por petición expresa también se envió este mensaje a la conversación 3, registrado como mensaje 16 y aceptado por Meta. Validación: sintaxis PHP y prueba existente del acuse único aprobadas (21 aserciones); trabajador recargado gradualmente.

## Token de usuario del sistema validado (27 de octubre de 2026)

Se validó el nuevo token del archivo privado con Meta antes de instalarlo. Graph confirmó SYSTEM_USER, is_valid=true, app_id=692900010220931, expires_at=0 y data_access_expires_at=0, con whatsapp_business_messaging y whatsapp_business_management. La consulta del número configurado devolvió HTTP 200. No se imprimió ni documentó el token.

Se reemplazó únicamente WHATSAPP_ACCESS_TOKEN en .env, se limpió la configuración y se reinició gradualmente la cola ai-replies. A las 10:45 (Ciudad de México), el nuevo worker quedó activo con PID 11492; una inicialización nueva confirmó que la credencial cargada coincide con el archivo y que Meta acepta el acceso. No se reiniciaron el túnel ni el receptor.

El mensaje 18 de la conversación 2 sigue como failed/meta_190, sin provider_id. La respuesta no se reenvía por renovar la conexión; se solicitó confirmación específica para un nuevo intento con el mismo texto. Los estados fallidos anteriores se conservan como evidencia.

### Reenvío autorizado y bloqueo de permisos (27 de octubre de 2026)

Tras la aprobación explícita del usuario se intentó reenviar exactamente el cuerpo del mensaje 18 a la conversación 2 mediante WhatsAppSender, con request_id f980bd69-5c2d-4249-a5a0-acf27016bce0. Se creó el mensaje 19, con metadata.retry_of_message_id=18 y recovery_reason=whatsapp_token_renewed. Meta lo rechazó: delivery_status=failed, failure_code=meta_10, sin provider_id ni sent_at. No fue entregado; no se realizó otro intento.

Las consultas posteriores de solo lectura confirmaron token SYSTEM_USER válido, sin caducidad programada y scopes whatsapp_business_management y whatsapp_business_messaging concedidos. GET del número 1352206224650467 respondió HTTP 200 con el número correcto. Sin embargo, GET de la cuenta empresarial configurada 1979471416053115 y su lista phone_numbers respondió código 100/subcódigo 33 (objeto no accesible). La validación del número por sí sola no demuestra autorización de envío. Se requiere revisar el acceso del usuario del sistema a la cuenta empresarial concreta en Meta; no se modificaron permisos ni se generaron más tokens. El error detallado original del envío no está persistido por el servicio; no se atribuye una subcausa más específica sin evidencia adicional.

### Acceso corregido y entrega confirmada (27 de octubre de 2026)

El usuario asignó Farmasoma API a la cuenta Farmasoma desde Cuentas de mensajes. Con el mismo token de usuario del sistema, sin regenerarlo, GET /1979471416053115 pasó de error 100/33 a HTTP 200 y devolvió Farmasoma. Esto confirmó que faltaba acceso a ese activo concreto además del acceso previo al número.

Se completó el reenvío previamente autorizado usando exactamente el texto del mensaje 18, tras comprobar que el último entrante seguía siendo el 17 y que los intentos 18 y 19 estaban fallidos y sin provider_id. WhatsAppSender creó el mensaje 20 con request_id 5b13355f-ec86-4698-9463-fab129295e1b, retry_of_message_id=18 y previous_attempt_message_id=19. Meta lo aceptó a las 11:20:16 de Ciudad de México y el webhook confirmó delivery_status=delivered, sin failure_code. Los intentos anteriores se conservaron. No se generó una respuesta distinta ni se enviaron duplicados aceptados.

## Agentes y preguntas con botones por campaña (27 de octubre de 2026)

Selecciona una campaña en Conversaciones y abre Configurar agente desde el encabezado Bandeja de entrada. Todas las campañas reúne conversaciones y no ofrece configuración global. Cada campaña conserva su propio nombre, modo de atención, instrucciones con formato, conocimiento y preguntas; un lead sin campaña válida no utiliza instrucciones de otra campaña ni hereda el antiguo agente de empresa.

En Preguntas con botones se define el nombre, el texto, de uno a tres botones, la acción de cada botón y el momento de uso: Solo manual, Primer mensaje o Cuando la IA detecte la condición descrita. Hay dos ejemplos editables: Orientar al cliente y Confirmar interés. Cada botón admite hasta 20 caracteres y la pregunta hasta 1024. Las acciones son continuar, solicitar un asesor o detener seguimiento. El botón Agregar opciones del compositor permite usar una pregunta guardada y previsualizar sus opciones antes de enviar.

En modo Automático, los nuevos mensajes entrantes disparan la evaluación de preguntas elegibles. Una pregunta de Primer mensaje tiene prioridad cuando no existen respuestas previas; para condiciones de IA, el modelo selecciona un ID del catálogo permitido mediante salida estructurada y el servidor aporta texto y botones aprobados. Cada pregunta automática se muestra como máximo una vez por conversación; también se consideran pendientes los envíos de resultado incierto. En Supervisado, la sugerencia conserva los botones y requiere envío humano. Desactivado impide las respuestas de IA.

La selección recibida se valida contra el mensaje saliente, su contexto, conversación, campaña y el catálogo de botones realmente enviado. Solicitar asesor en Automático registra el pendiente y envía la confirmación fija; en atención manual queda registrada la solicitud. Detener seguimiento desactiva la IA de esa conversación y conserva la oposición aunque cambie el modo general de campaña. Los cambios de campaña, instrucciones, preguntas, modo o nuevos mensajes invalidan borradores obsoletos.

Los botones libres usan la ventana de 24 horas desde el último mensaje del cliente. Esta función responde a mensajes nuevos; no programa recordatorios proactivos ni envíos fuera de ventana. Eso requeriría otro flujo con plantillas aprobadas de WhatsApp.

Por solicitud del usuario se creó Campaña Prueba y se trasladaron tres conversaciones abiertas, tres leads y sus 20 mensajes. Se copiaron las instrucciones existentes y se añadieron los dos ejemplos de preguntas. Se conservaron los modos individualizados (Automático, Supervisado y Desactivado), solicitudes humanas, referencias de origen y estados de entrega. Existe un respaldo privado de las asignaciones anteriores en storage/app/private/campaign-prueba-move-*.json. No se reenviaron mensajes históricos durante el cambio.

Validación final: 274 pruebas PHP / 1904 aserciones y 59 pruebas JavaScript aprobadas, con SQLite temporal y proveedores simulados. Comprobación visual del catálogo, la previsualización, el editor y la ausencia del botón global. Vistas compiladas y un proceso nuevo de cola ai-replies activo. No se realizaron envíos de prueba a contactos.

## Biblioteca de recursos de la IA por campaña

Configurar agente incluye Recursos de la IA entre Información de la campaña y Preguntas con opciones. Los administradores pueden subir PDF, JPG y PNG de hasta 10 MB, con nombre, descripción y estado Activo/Inactivo. Cada campaña conserva su biblioteca independiente: hasta 20 archivos sin archivar y 100 MB almacenados en total, contando los archivados. Archivar es reversible desde Archivados; no elimina físicamente el archivo ni libera espacio de disco.

Cada operación de recursos se guarda por separado: no requiere Guardar agente ni reemplaza las instrucciones, las preguntas o el borrador de respuesta que esté abierto. El sistema valida contenido y extensión, conserva archivos en el disco local privado bajo nombres generados y sólo los descarga mediante rutas autenticadas para administradores. Los reintentos con la misma referencia de carga no crean copias duplicadas. Las respuestas públicas del controlador no incluyen rutas internas, hashes ni referencias privadas de carga.

Este cambio habilita almacenamiento y organización. La biblioteca no incorpora lectura del contenido del archivo por el modelo ni una acción dedicada Enviar recurso en los botones. Los recursos pueden habilitarse para envío según se describe en la sección siguiente; la carga por sí sola no activa ese permiso. Administrar archivos no cambia el modo de atención de las conversaciones.

Validación de recursos: migración 000003 aplicada. Suite completa PHP: 292 pruebas / 2021 aserciones y frontend: 63 pruebas aprobadas. Revisión independiente del almacenamiento sin bloqueos. Comprobación visual del formulario de carga y actualización de biblioteca conservando un cambio pendiente de nombre; se restauró el texto original sin guardar ajustes. No se cargaron archivos de clientes ni se enviaron mensajes durante la verificación.

## Envío de recursos por IA (27 de octubre de 2026)

En Configurar agente → Recursos de la IA → Editar, activa Permitir que la IA envíe este archivo e indica Cuándo enviarlo. Por defecto los archivos nuevos quedan sólo almacenados. El recurso debe estar activo, pertenecer a la campaña y conservar su contenido aprobado. Se admiten imágenes JPG/PNG de hasta 5 MB y PDF de hasta 10 MB para envío.

La IA recibe únicamente nombre, descripción, condición y tipo, sin el archivo, ruta privada ni checksum. Selecciona un ID de su catálogo aprobado mediante salida estructurada. Las solicitudes de información o presentación que coincidan con un recurso tienen prioridad sobre preguntas de orientación general. El archivo viaja como imagen o documento de WhatsApp con una leyenda de hasta 1024 caracteres. En Supervisado el borrador muestra el adjunto y requiere envío humano; en Automático se envía al atender mensajes nuevos. Desactivado, oposición y solicitudes pendientes de asesor conservan sus protecciones.

El servidor verifica integridad, permisos, campaña y contexto antes de reservar y nuevamente después de subir los bytes a Meta. Sólo entonces envía el mensaje por media ID. Un error de carga no se sustituye por texto; un envío incierto no se repite automáticamente. Los archivos permanecen privados y las descargas del historial requieren administrador y campaña coincidente. Los cambios de un recurso invalidan los borradores que dependían de su versión anterior.

Se habilitó Flyer Klini en Campaña Prueba para solicitudes de más información, presentación, folleto o flyer, o aceptación de recibirlo. La pregunta Orientar al cliente quedó limitada a saludos sin petición concreta, conservando los demás ajustes y modos. La regla evita repetir un recurso ya recibido salvo petición nueva o aviso de no recepción. No se reenviaron mensajes históricos durante esta implementación.

Validación: 348 pruebas PHP / 2296 aserciones y 70 pruebas frontend aprobadas. Envío verificado contra la base real con proveedores simulados dentro de una transacción revertida; dos solicitudes simuladas (carga y envío), cero WhatsApps reales. Evaluación semántica final con el modelo configurado y datos completamente ficticios: presentación e información seleccionan el flyer; rechazo con solicitud de asesor no adjunta archivo. Migración 000004 aplicada y trabajador reiniciado de forma ordenada.