# JOMATEX · Sección 6C: registro de solicitudes de cotización mediante n8n

Punto de partida: Drupal y n8n locales iniciados, catálogo de 12 productos y 24 variantes, chatbot conectado y pedido 2 completado como invitado por PEN 163.00. Esta entrega agrega un formulario público y una lista administrativa de solicitudes. No cambia el pedido 2, sus pagos ni los productos.

## Resultado de esta entrega

El visitante elige una variante, indica cantidad, nombre y correo, acepta el uso de sus datos y envía el formulario. Drupal llama al webhook protegido de n8n; n8n normaliza los datos y solicita a Drupal su registro. Después de guardar la fila en MariaDB, devuelve un código JMX-COT-000001 o similar. El administrador consulta los datos y cambia el estado de seguimiento.

El código confirma la recepción de una solicitud; no representa una cotización aprobada, un pedido o un pago. La tienda debe revisar el precio final, la disponibilidad y la entrega. Esta versión no envía correos, WhatsApp ni otras comunicaciones externas.

| Función | Dirección local |
| --- | --- |
| Formulario público | http://localhost:8080/cotizar |
| Lista administrativa | http://localhost:8080/admin/commerce/cotizaciones |
| Webhook protegido de n8n | http://localhost:5678/webhook/jomatex-cotizaciones |

Los datos se guardan en la tabla jomatex_quote de la base Drupal, no en memoria del navegador. La clave de integración es dedicada y se guarda en el estado de Drupal; las credenciales de n8n deben usar ese mismo valor. El navegador no recibe la clave. En este prototipo usa datos ficticios.

## 1. Respaldar el avance actual

Ejecuta en PowerShell, un bloque a la vez. Si aparece un error, detente y conserva la salida.

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex"
$jomatexBackup6C = Join-Path (Get-Location) ("backups\seccion6c\antes-" + (Get-Date -Format "yyyyMMdd-HHmmss"))
New-Item -ItemType Directory -Path $jomatexBackup6C -Force | Out-Null
$jomatexRespaldo = 'MYSQL_PWD="$MARIADB_PASSWORD" exec mariadb-dump --user="$MARIADB_USER" --single-transaction --quick --default-character-set=utf8mb4 --result-file=/tmp/jomatex-antes-seccion6c.sql "$MARIADB_DATABASE" # respaldo'
$jomatexRespaldo | docker compose exec -T db sh
if ($LASTEXITCODE -ne 0) { throw "No se completo el respaldo de Drupal." }
docker compose cp db:/tmp/jomatex-antes-seccion6c.sql (Join-Path $jomatexBackup6C "drupal.sql")
```

Después respalda n8n:

```powershell
Set-Location .\automatizacion
docker compose exec postgres pg_dump -U n8n -d n8n -Fc -f /tmp/n8n-antes-seccion6c.dump
if ($LASTEXITCODE -ne 0) { throw "No se completo el respaldo de n8n." }
docker compose cp postgres:/tmp/n8n-antes-seccion6c.dump (Join-Path $jomatexBackup6C "n8n.dump")
Set-Location ..
```

La variable jomatexBackup6C permanece disponible mientras sigas en la misma ventana de PowerShell. Conserva los .env existentes y los volúmenes. No uses down -v ni desinstales un módulo con datos para resolver un error.

## 2. Extraer el paquete y preparar la construcción

Extrae JOMATEX_Seccion_6C_Cotizaciones.zip directamente en C:\Users\ASUS\proyectos\jomatex. Si está en Descargas:

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex"
Expand-Archive -LiteralPath "$env:USERPROFILE\Downloads\JOMATEX_Seccion_6C_Cotizaciones.zip" -DestinationPath . -Force
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\preparar-seccion6c.ps1
docker compose build drupal
docker compose up -d
```

El preparador respalda Dockerfile y agrega dos COPY para el módulo y sus herramientas. No cambia Compose ni .env; utiliza la red jomatex_default que ya comparten Drupal y n8n. No vuelvas a ejecutar los preparadores de catálogo de las secciones anteriores.

## 3. Comprobar la sintaxis PHP

Ejecuta el comprobador incluido. Hace php -l sobre los diez archivos PHP del módulo y las herramientas, y se detiene si encuentra un error:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\comprobar-php-seccion6c.ps1
```

Debes ver diez mensajes No syntax errors detected y Comprobacion de sintaxis PHP completada: 10 archivos. Si falla, comparte la salida antes de instalar el módulo.

## 4. Instalar y configurar Drupal

```powershell
docker compose exec drupal drush --uri=http://localhost:8080 pm:install jomatex_cotizaciones -y
docker compose exec drupal drush --uri=http://localhost:8080 php:script configurar-cotizaciones --script-path=/opt/jomatex-tools-seccion6c
docker compose exec drupal drush --uri=http://localhost:8080 cr
```

Se espera Modulo y tabla de solicitudes preparados. El script añade Cotizar al menú principal. Las fichas de productos incorporan un enlace de cotización que preselecciona una variante; revisa siempre el color en el formulario.

Puedes abrir /cotizar para ver sus campos, pero no envíes todavía: primero publica el flujo nuevo con su credencial.

## 5. Obtener la clave de integración

```powershell
docker compose exec drupal drush --uri=http://localhost:8080 php:script mostrar-clave --script-path=/opt/jomatex-tools-seccion6c
```

La salida es una clave de 64 caracteres. Cópiala sin espacios ni saltos de línea. La usarás únicamente para configurar la credencial en n8n. No la pegues en esta conversación ni en capturas del informe. Ejecutar este comando otra vez muestra la misma clave; no la regenera.

## 6. Importar el flujo de cotizaciones

1. Abre http://localhost:5678.
2. Crea un workflow nuevo y elige Import from File en el menú de tres puntos.
3. Selecciona automatizacion\flujos\JOMATEX_Cotizaciones.json.
4. Comprueba el nombre JOMATEX - Registro de cotizaciones.
5. Debes ver cuatro nodos: Recibir solicitud, Preparar solicitud, Registrar en Drupal y Confirmar solicitud.

No reemplaces el workflow del chatbot: este flujo de cotizaciones usa una ruta diferente.

## 7. Configurar la credencial en ambos nodos

En Recibir solicitud:

1. Confirma HTTP Method POST y Path jomatex-cotizaciones.
2. Authentication debe ser Header Auth; ya está indicado en el JSON.
3. En la credencial de Header Auth selecciona Create New.
4. Nombra la credencial JOMATEX Cotizaciones.
5. En el campo Name escribe X-Jomatex-Token.
6. En Value pega la clave obtenida en el paso 5.
7. Guarda la credencial y verifica que quede seleccionada en este nodo.

En Registrar en Drupal:

1. Authentication debe ser Generic Credential Type.
2. Generic Auth Type debe ser Header Auth.
3. Selecciona la misma credencial JOMATEX Cotizaciones.
4. Conserva el encabezado Host con valor localhost; permite usar los hosts de confianza ya configurados en Drupal.
5. Confirma URL http://drupal/jomatex/api/cotizaciones, método POST y cuerpo JSON mediante la expresión existente.

El JSON ya incluye el cuerpo, el tiempo de espera y la respuesta completa. No escribas la clave como texto en el cuerpo ni en las expresiones de los nodos.

## 8. Publicar y comprobar los ajustes

Guarda los cambios y pulsa Publish. Si solicita un nombre de versión, usa Registro local de cotizaciones.

En Settings del workflow verifica:

- Save successful production executions: Do not save.
- Save failed production executions: Do not save.
- Save manual executions: desactivado.
- Save execution progress: desactivado.

Los valores vienen en el archivo importado. Se aplican solo al flujo de cotizaciones para no conservar innecesariamente los datos de contacto y encabezados en los detalles de ejecuciones de n8n. El registro persistente se revisa en Drupal. Por eso no se espera disponer de todos los datos de cada ejecución en el historial de n8n.

La URL de producción es http://localhost:5678/webhook/jomatex-cotizaciones. El formulario de Drupal llama a esa ruta mediante el nombre interno n8n:5678. No uses webhook-test para la integración.

## 9. Ejecutar la prueba de integración

Desde la raíz jomatex:

```powershell
docker compose exec drupal drush --uri=http://localhost:8080 php:script verificar-cotizaciones --script-path=/opt/jomatex-tools-seccion6c
```

Esta prueba crea una solicitud ficticia de 10 bufandas Natural. Hace un reintento con el mismo identificador y comprueba que exista una sola fila. También verifica que se rechacen el cambio de datos con el mismo ID, un SKU inexistente y las llamadas sin clave, y que la lista administrativa no sea accesible sin sesión.

Se espera algo parecido a:

```text
Formulario publico GET: disponible con identificador firmado.
Registro por n8n confirmado: JMX-COT-000001.
Reintento con el mismo identificador: mismo codigo y una sola fila.
Datos cambiados con el mismo ID: rechazados. SKU inexistente: rechazado.
Registro sin clave y acceso anonimo a administracion: rechazados.
Prueba completada. Se creo una solicitud ficticia, no un pedido ni un pago.
```

El código puede ser diferente. Cada ejecución completa de esta herramienta usa un UUID nuevo y crea una nueva solicitud de prueba; los reintentos dentro de esa ejecución conservan su mismo UUID y su único registro.

Si falla, comparte únicamente la salida de esta verificación. No compartas la clave. La prueba no depende de imprimir datos de una ejecución de n8n.

## 10. Probar el formulario como visitante

1. Abre una ventana InPrivate/Incógnito y entra a http://localhost:8080/cotizar.
2. Escribe Nombre: Cliente Demostración.
3. Correo: cotizacion.demo@example.com.
4. Selecciona Poncho Altiplano — Natural — DEMO-PONCHO-NAT.
5. Cantidad: 20.
6. Comentario: Solicito información para una compra de demostración por volumen.
7. Marca la autorización de uso de datos.
8. Pulsa Enviar solicitud.

Debes recibir un código JMX-COT-... y el mensaje que indica que la tienda debe revisar los detalles. Al confirmar, el formulario vuelve a abrirse vacío; refrescar esa página no debe repetir la solicitud.

Comprueba también las validaciones: correo inválido, cantidad 0 y autorización sin marcar deben impedir el envío. El campo Comentario admite hasta 1000 caracteres. Hay un límite de 10 envíos válidos por diez minutos desde una misma dirección de conexión; en el entorno local las ventanas del navegador comparten esa dirección.

Si no se obtiene confirmación, el formulario conserva sus valores y el identificador para reintentar. Puede haberse guardado el registro aunque se haya perdido la respuesta; por eso el mensaje dice que no pudo confirmar y el reintento reutiliza el identificador. No afirma que la solicitud esté guardada hasta recibir el código. Si cambias datos de una solicitud ya registrada, el servidor lo rechaza con ese mismo ID: abre un formulario nuevo para una solicitud diferente.

## 11. Revisar y gestionar la solicitud

En la ventana normal, con tu cuenta administradora:

1. Abre http://localhost:8080/admin/commerce/cotizaciones o Comercio → Cotizaciones.
2. Busca el código que recibió el visitante.
3. Comprueba producto, SKU, cantidad, nombre y correo de prueba.
4. Abre el código.
5. Cambia el estado de Recibida a En revisión.
6. En Notas internas escribe Revisión académica de la solicitud.
7. Pulsa Guardar seguimiento.
8. Vuelve a abrir el código y comprueba que el estado y la nota se conservaron.

Los estados son Recibida, En revisión, Atendida y Cerrada. El cambio es manual; marcar Atendida no envía un correo. El precio unitario mostrado al administrador es una referencia del catálogo tomada al registrar, no un precio mayorista aprobado.

Desde la ventana privada intenta abrir /admin/commerce/cotizaciones: debe denegar el acceso o llevar al inicio de sesión. El código de referencia no da acceso público a nombres, correos o notas. El permiso restringido es Administrar solicitudes de cotizacion JOMATEX; no lo concedas a anónimo ni a todos los usuarios autenticados.

## 12. Actualizar la respuesta del chatbot

Ahora el formulario existe. Sustituiremos la respuesta anterior que decía que las cotizaciones no se registraban:

1. En tu computadora abre automatizacion\Respuesta_Chat_6C.txt con Bloc de notas o VS Code.
2. Selecciona todo su contenido y cópialo. Empieza con {{ y termina con }}.
3. En n8n abre el workflow existente JOMATEX - Chat del portal y catalogo.
4. Abre Preparar respuesta del portal.
5. En el campo reply, conserva Type Object y abre el editor del valor en modo Expression.
6. Reemplaza toda la expresión anterior con el contenido copiado. No pegues el texto en el nombre del campo ni en el modo Fixed.
7. Conserva los nombres de los nodos y las conexiones. Guarda y vuelve a publicar ese workflow.
8. En http://localhost:8080/ pulsa Ctrl+F5 y escribe Quiero cotizar 20 ponchos.

Debe aparecer el enlace Solicitar cotización, que abre /cotizar. El formulario registra la solicitud; el chat no extrae el correo o la cantidad de un texto libre. Pide al visitante completar los campos para revisar la variante y aceptar el uso de datos.

Comprueba después Precio del poncho y DEMO-GORRO-AZU para confirmar que la consulta del catálogo sigue funcionando. La consulta de pedidos personales sigue derivándose a contacto.

## 13. Evidencias para el informe

| Evidencia | Contenido |
| --- | --- |
| Flujo n8n | Cuatro nodos conectados y workflow publicado, sin mostrar la credencial. |
| Formulario | Datos ficticios de producto, cantidad y contacto. |
| Confirmación | Código de solicitud recibido por el visitante. |
| Administración | El mismo código con estado En revisión. |
| Reintento | Salida de verificar-cotizaciones confirmando una sola fila. |
| Chat | Enlace Solicitar cotización después de la pregunta. |

No incluyas la clave en las capturas. Conserva las pruebas con datos ficticios.

## 14. Respaldo al finalizar y alcance

Al pausar, usa el procedimiento que ya utilizaste: respaldar Drupal y PostgreSQL, detener primero automatizacion y luego el proyecto raíz con docker compose stop -t 30. El respaldo de MariaDB incluye la tabla de solicitudes y la clave de integración guardada en el estado de Drupal. Conserva también el .env de n8n con su clave de cifrado. No es necesario reimportar los flujos al iniciar de nuevo.

Esta entrega trabaja localmente. Las URLs internas de n8n y del callback, HTTPS, los hosts de confianza y las reglas de acceso de las dos instancias se ajustarán al desplegar en AWS. No utiliza un modelo externo de IA ni envía mensajes a servicios externos.

## Verificaciones preparatorias

Se validaron YAML/JSON, 18 casos de normalización y respuesta del flujo y 42 casos de la expresión actualizada del chat con el catálogo de 12 productos. Son pruebas de la lógica JavaScript y del contrato de datos, no una ejecución real de n8n o Drupal. El lint PHP, la instalación de la tabla, el recorrido HTTP, el formulario y el control de acceso se verifican en tu Docker con los pasos anteriores. No se crearon solicitudes en tu computadora durante la preparación del ZIP.

## Problemas frecuentes

Corrección del formulario: una versión inicial forzaba setCached(TRUE) al abrir /cotizar. Drupal 11 rechaza esa operación en una petición GET y puede mostrar The website encountered an unexpected error. Esta versión conserva el identificador con una firma, sin forzar la caché de FormState al abrir la página. También permite reutilizar el identificador al enviar o reintentar por POST.

Si ya instalaste la versión inicial, extrae esta entrega actualizada en la raíz del proyecto para conservar la corrección en los archivos locales. Copia al contenedor el formulario corregido y la herramienta de verificación actualizada:

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex"
docker compose cp .\custom\modules\jomatex_cotizaciones\src\Form\QuoteForm.php drupal:/opt/drupal/web/modules/custom/jomatex_cotizaciones/src/Form/QuoteForm.php
docker compose cp .\tools\seccion6c\verificar-cotizaciones.php drupal:/opt/jomatex-tools-seccion6c/verificar-cotizaciones.php
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\comprobar-php-seccion6c.ps1
docker compose restart drupal
docker compose exec drupal drush --uri=http://localhost:8080 cr
```

Después abre /cotizar con Ctrl+F5 y ejecuta verificar-cotizaciones. Su primera comprobación ahora solicita el formulario por GET y verifica su respuesta antes de enviar datos al flujo. La corrección usa la clave existente, la tabla existente y los mismos flujos; no reinstales el módulo ni regeneres la credencial. La copia actualizada en la carpeta local se incorpora cuando vuelvas a construir la imagen.

| Resultado | Qué revisar |
| --- | --- |
| Formulario 404 | Construcción de imagen, instalación de jomatex_cotizaciones y drush cr. |
| Precios o variantes no aparecen | Deben seguir publicados y visibles para visitantes. El formulario lista hasta los primeros 100 productos publicados. |
| No conecta con n8n | Inicia el Compose de automatizacion y confirma que n8n comparte jomatex_default. |
| HTTP 401 o 403 en verificación | Comprueba Name X-Jomatex-Token, el valor de 64 caracteres y la selección de la misma credencial en ambos nodos. |
| HTTP 404 del webhook | Publica el nuevo flujo con Path jomatex-cotizaciones; usa la ruta de producción. |
| HTTP 502 o 503 | Revisa Registrar en Drupal, el encabezado Host localhost, la clave y que Drupal esté iniciado. |
| El formulario indica que no pudo confirmar | Conserva los valores y corrige la conexión; reintenta para recuperar el mismo registro si ya se había guardado. |
| La lista administrativa da 403 | Entra con tu cuenta administradora y revisa el permiso restringido del módulo. |
| Historial de n8n sin datos de nodos | Es el ajuste de este flujo; el registro se consulta en Drupal. |
| El chat conserva el texto anterior | Actualiza reply con la expresión del TXT y vuelve a publicar el workflow de chat existente. |

## Referencias técnicas

- Drupal Form API: https://www.drupal.org/docs/drupal-apis/form-api
- Drupal Schema API: https://api.drupal.org/api/drupal/core%21lib%21Drupal%21Core%21Database%21database.api.php/function/hook_schema/11.x
- n8n Webhook: https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-base.webhook/
- n8n Header Auth: https://docs.n8n.io/integrations/builtin/credentials/httprequest/
- n8n opciones de guardado de ejecuciones: https://docs.n8n.io/workflows/settings/
