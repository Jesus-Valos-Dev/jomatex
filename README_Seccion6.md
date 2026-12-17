# JOMATEX · Sección 6A: chat dentro del portal y catálogo conectado

Esta entrega agrega un botón de chat al portal Drupal y un flujo n8n que consulta nombres, SKU y precios base publicados. Conserva el flujo de la sección 5 en /webhook/jomatex-chat; el nuevo usa /webhook/jomatex-chat-portal.

El asistente es de respuestas por reglas, sin servicio externo de IA ni consumo de tokens. No consulta pedidos personales, no confirma inventario y todavía no registra cotizaciones. No interpreta todas las formas posibles de una pregunta: permite buscar por nombre o SKU, y responder las preguntas frecuentes previstas.

## 1. Punto de partida

- Proyecto: C:\Users\ASUS\proyectos\jomatex.
- Drupal funciona en http://localhost:8080 y usa el tema JOMATEX.
- Hay un producto publicado con una variante publicada y precio PEN 89.00.
- n8n funciona en http://localhost:5678 y la sección 5 permanece publicada.
- Docker Desktop está iniciado.

Esta entrega corresponde al entorno local. En AWS se cambiarán el dominio, HTTPS, la URL del webhook y la conexión entre las instancias. La red Docker aquí compartida solo comunica contenedores de la misma computadora.

## 2. Respaldo de Drupal

Abre PowerShell y ejecuta cada comando. Si alguno falla, detente y conserva su salida.

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex"
New-Item -ItemType Directory -Path .\backups\seccion6 -Force | Out-Null
docker compose up -d
docker compose exec drupal drush --uri=http://localhost:8080 sql:dump --result-file=/tmp/jomatex-antes-seccion6.sql
docker compose cp drupal:/tmp/jomatex-antes-seccion6.sql .\backups\seccion6\drupal-antes.sql
```

Respalda también la base de n8n sin redirigir SQL mediante PowerShell:

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex\automatizacion"
docker compose exec postgres pg_dump -U n8n -d n8n -Fc -f /tmp/n8n-antes-seccion6.dump
docker compose cp postgres:/tmp/n8n-antes-seccion6.dump ..\backups\seccion6\n8n-antes.dump
Set-Location ..
```

No ejecutes docker compose down -v: esa opción borra volúmenes.

## 3. Extraer la entrega

Descarga JOMATEX_Seccion_6_Chat_Catalogo.zip. Extrae su contenido directamente en C:\Users\ASUS\proyectos\jomatex. Deben quedar:

```text
jomatex/
  preparar-seccion6.ps1
  README_Seccion6.md
  custom/modules/jomatex_portal/
  tools/seccion6/configurar-chat.php
  automatizacion/compose.seccion6.yaml
  automatizacion/flujos/JOMATEX_Chat_Portal.json
```

No debe quedar una carpeta jomatex_section6 intermedia. El ZIP no incluye .env, bases de datos, el tema ni un Dockerfile de reemplazo.

También puedes extraer desde PowerShell, ajustando la ruta si guardaste el ZIP en otra carpeta:

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex"
Expand-Archive -LiteralPath "$env:USERPROFILE\Downloads\JOMATEX_Seccion_6_Chat_Catalogo.zip" -DestinationPath . -Force
```

## 4. Preparar los archivos de construcción

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\preparar-seccion6.ps1
```

ExecutionPolicy Bypass se aplica únicamente a ese proceso. El script respalda el Dockerfile y el Compose de automatización en una carpeta con fecha bajo backups\seccion6. Añade dos líneas COPY al Dockerfile existente y sustituye automatizacion\compose.yaml por la variante que conecta n8n con la red local de Drupal. No modifica tus .env, las credenciales, los volúmenes ni el diseño del tema. Ejecutarlo nuevamente no duplica las líneas COPY.

Si tu archivo Compose de automatización se llama de otra manera, el script se detiene para evitar modificar el archivo equivocado. Comparte el mensaje antes de seguir.

## 5. Construir Drupal con el módulo

Desde la raíz jomatex:

```powershell
docker compose build drupal
docker compose up -d
docker compose exec drupal php -l /opt/drupal/web/modules/custom/jomatex_portal/src/Controller/CatalogController.php
docker compose exec drupal php -l /opt/drupal/web/modules/custom/jomatex_portal/jomatex_portal.module
docker compose exec drupal php -l /opt/jomatex-tools-seccion6/configurar-chat.php
docker compose exec drupal drush --uri=http://localhost:8080 pm:install jomatex_portal -y
docker compose exec drupal drush --uri=http://localhost:8080 php:script configurar-chat --script-path=/opt/jomatex-tools-seccion6
docker compose exec drupal drush --uri=http://localhost:8080 cr
```

El script habilita la lectura pública de productos publicados para visitantes y usuarios autenticados. No concede administración de productos ni lectura de pedidos. Mantiene la comprobación de publicación y acceso por producto y variante. Se espera: «Chat configurado. Lectura publica del catalogo habilitada».

Los datos existentes permanecen en los volúmenes. No reinstales Drupal ni vuelvas a ejecutar preparar-portal.php para esta sección.

## 6. Comprobar el catálogo como visitante

```powershell
$jomatexCatalogo = Invoke-RestMethod -Uri "http://localhost:8080/jomatex/api/catalogo"
$jomatexCatalogo | ConvertTo-Json -Depth 8
```

Debes ver products con «Chal de demostración», su SKU y price.number "89.00", currency_code "PEN", si conservaste esos datos. El ID puede ser diferente. Se publican solo los campos previstos; no se consultan pedidos ni usuarios.

La consulta tiene un máximo de 100 productos publicados antes de aplicar el control de acceso. Es suficiente para el catálogo académico de 12 productos. Si supera el límite, truncated será true; esta versión no incluye paginación. No interpreta la publicación de un producto como confirmación de stock.

## 7. Conectar n8n con Drupal

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex\automatizacion"
docker compose config --quiet
docker compose up -d
docker compose ps
```

Los servicios deben quedar Up; espera hasta healthy antes de probar. La red externa jomatex_default debe existir; se crea al iniciar el Compose raíz de Drupal.

Comprueba la comunicación desde n8n, sin autenticación administrativa:

Pega el siguiente bloque completo, incluyendo las líneas @' y '@. El código se envía por stdin para conservar las comillas en PowerShell 5.1:

```powershell
@'
fetch("http://drupal/jomatex/api/catalogo", {headers:{Host:"localhost"}})
  .then(async r => { console.log("HTTP", r.status); console.log(await r.text()); })
  .catch(e => { console.error(e.message); process.exitCode = 1; });
'@ | docker compose exec -T n8n node
```

Se espera HTTP 200 y el catálogo. El encabezado Host: localhost permite usar los hosts de confianza ya configurados. No desactives esa protección ni reemplaces settings.php.

## 8. Importar y publicar el nuevo flujo

1. Entra a http://localhost:5678.
2. Crea un workflow nuevo. Usa el menú de tres puntos → Import from File.
3. Elige automatizacion\flujos\JOMATEX_Chat_Portal.json.
4. Verifica el nombre «JOMATEX - Chat del portal y catalogo».
5. Debes ver estos cuatro nodos conectados: Recibir mensaje del portal; Consultar catalogo Drupal; Preparar respuesta del portal; Responder al portal.
6. Abre «Recibir mensaje del portal»: POST, Path jomatex-chat-portal, Respond Using Respond to Webhook Node. En Options, Allowed Origins (CORS): http://localhost:8080.
7. Abre «Consultar catalogo Drupal»: URL http://drupal/jomatex/api/catalogo; encabezados Host=localhost y Accept=application/json. Response: JSON, Include Response Headers and Status activado, Never Error activado. Settings → On Error: Continue (regular output). Estos valores ya vienen en el JSON.
8. Guarda y pulsa Publish. Si solicita un nombre de versión, escribe «Chat del portal y catálogo local» y confirma la publicación.

El flujo anterior «JOMATEX - Atencion inicial» puede seguir publicado porque usa otra ruta. No importes el archivo nuevo repetidamente: si necesitas corregirlo, trabaja en el mismo flujo y vuelve a publicar.

La URL de producción nueva es http://localhost:5678/webhook/jomatex-chat-portal. No uses webhook-test para el chat del portal.

## 9. Probar el flujo desde PowerShell

```powershell
$jomatexMensaje = @{ message = "Ver productos" } | ConvertTo-Json
$jomatexRespuesta = Invoke-RestMethod -Method Post -Uri "http://localhost:5678/webhook/jomatex-chat-portal" -ContentType "application/json; charset=utf-8" -Body $jomatexMensaje
$jomatexRespuesta.output
$jomatexRespuesta.catalogConnected
$jomatexRespuesta.links
```

Se espera la ficha del chal con PEN 89.00, catalogConnected = True y un enlace /product/ID o su alias. El valor viene de Drupal, no de un precio escrito en el flujo.

Comprueba también el formato que enviará el navegador:

```powershell
$jomatexFormulario = Invoke-RestMethod -Method Post -Uri "http://localhost:5678/webhook/jomatex-chat-portal" -ContentType "application/x-www-form-urlencoded; charset=utf-8" -Body "message=Ver%20productos"
$jomatexFormulario.output
```

## 10. Probar el botón en Drupal

1. Abre http://localhost:8080/ y pulsa Ctrl+F5.
2. Abajo a la derecha debe aparecer «¿Te ayudamos?».
3. Ábrelo y pulsa «Ver productos».
4. Debe mostrar el chal y el precio; pulsa su enlace para abrir la ficha.
5. Prueba «¿Cuál es el precio del chal?», «Cómo comprar», «Contacto» y «Estado de mi pedido».
6. Comprueba que Estado de mi pedido deriva a contacto, sin mostrar información de la orden 1.
7. Abre una ventana InPrivate/Incógnito y repite el chat para verificarlo como visitante.

Utiliza localhost:8080, no 127.0.0.1:8080: son orígenes distintos para el navegador y el flujo permite el primero. El chat se agrega a las páginas públicas; no aparece en las rutas administrativas.

El contenido de las respuestas se inserta como texto. Solo se crean enlaces hacia el mismo portal. La conversación de la página se reinicia al recargar; no incorpora memoria conversacional. n8n puede conservar los datos de las ejecuciones según su configuración actual de retención (168 horas).

## 11. Verificar que el precio está conectado

1. En Comercio → Productos, edita el chal.
2. En Variantes, edita DEMO-CHAL-001; cambia temporalmente su precio de 89.00 a 99.00 PEN y guarda la variante.
3. Vuelve al portal y pregunta otra vez «Precio del chal».
4. La respuesta debe decir PEN 99.00. No es necesario editar el workflow.
5. Devuelve el precio a 89.00, guarda y consulta nuevamente.

El chatbot muestra el precio base guardado, sin calcular promociones, impuestos, envío ni totales de compra. El importe final se revisa en el carrito y checkout.

## 12. Validación final de esta entrega

Marca como completado cuando funcionen:

- API del catálogo HTTP 200 con producto y variante públicos.
- Webhook nuevo publicado y catalogConnected=True.
- Chat visible en la página, con respuesta y enlace a producto.
- Cambio de precio reflejado al consultar nuevamente.
- Chat funcional en una ventana privada.
- Pedidos personales no consultados y pago de demostración sin cobro.

Las pruebas automáticas preparatorias verificaron 25 casos de la expresión de respuesta y el contrato del widget: envío, enlaces permitidos, inserción como texto, manejo de error y foco. Se analizaron los archivos JSON/YAML. La ejecución PHP/Drupal/n8n y la apariencia real deben validarse con los pasos anteriores en tu entorno; no se ejecutaron esos servicios durante la preparación del paquete.

## Problemas frecuentes

| Resultado | Qué revisar |
| --- | --- |
| network jomatex_default not found | Inicia primero docker compose up -d en la raíz jomatex. Si cambiaste el nombre del proyecto raíz, usa el nombre real de su red en compose.seccion6.yaml antes de prepararlo. |
| API 404 | Verifica la construcción de la imagen, la instalación de jomatex_portal y drush cr. |
| API products vacío | Confirma que producto y variante estén publicados, que la variante tenga precio y que se haya ejecutado configurar-chat. |
| HTTP 400 desde n8n hacia Drupal | Confirma el encabezado Host: localhost en el nodo HTTP Request. |
| catalogConnected=False | Revisa la salida de Consultar catalogo Drupal en Executions; deben ser HTTP 200 y body.products. |
| Webhook 404 / not registered | Publica el nuevo workflow y usa /webhook/jomatex-chat-portal. |
| PowerShell funciona pero el navegador falla | Usa localhost:8080; revisa Allowed Origins y vuelve a publicar. Verifica también el envío urlencoded del paso 9. |
| Botón ausente | Abre una página pública, Ctrl+F5; verifica pm:list y que se haya instalado el módulo en la imagen actual. |
| Script de configuración o PHP falla | Detente y comparte la salida completa. No borres la base de datos ni reinstales Drupal. |

Para ocultar temporalmente el chat sin desinstalarlo:

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex"
docker compose exec drupal drush --uri=http://localhost:8080 config:set jomatex_portal.settings enabled false -y
docker compose exec drupal drush --uri=http://localhost:8080 cr
```

Para reactivarlo, ejecuta el mismo comando usando true en vez de false. Un rollback completo requeriría restaurar los respaldos específicos; no lo hagas si basta con ocultar el chat.

## Lo que sigue

Esta entrega es la primera parte de la sección 6. Después de confirmar su funcionamiento se completarán el catálogo de 12 productos con imágenes y variantes, su navegación y la compra como visitante. El registro persistente de solicitudes de cotización requiere otro flujo y un formulario con los campos definidos. El despliegue en AWS sigue pendiente.

## Referencias técnicas

- Drupal: rutas y controladores: https://www.drupal.org/docs/drupal-apis/routing-system/structure-of-routes
- Drupal Commerce: productos y variantes: https://docs.drupalcommerce.org/v2/developer-guide/products/product-information-structure/
- n8n: Webhook y orígenes permitidos: https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-base.webhook/
- n8n: HTTP Request, formato de respuesta y manejo del código HTTP: https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-base.httprequest/
