# JOMATEX · Sección 6B: catálogo y compra como visitante

Esta entrega completa el catálogo de demostración con 12 productos en total y 24 variantes previstas (dos colores por ficha). Conserva el producto que ya contiene DEMO-CHAL-001, su SKU y su precio actual; crea 11 productos y 23 variantes adicionales en el caso inicial. Cada ficha incluye una ilustración PNG referencial y una categoría. Los nombres, precios y colores son datos académicos, no un catálogo real confirmado de JOMATEX.

Agrega /catalogo con búsqueda por nombre o SKU, filtro por colección y orden por nombre o precio base. Las fichas usan el formulario de carrito de Drupal Commerce, y se habilita el acceso al checkout para visitantes. El flujo n8n de la sección 6A consulta los nuevos productos sin reimportarlo. La búsqueda por nombre o SKU del chatbot es por reglas; no se agregan IA generativa ni memoria conversacional.

## 1. Respaldar la base de datos actual

Abre PowerShell y ejecuta:

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex"
New-Item -ItemType Directory -Path .\backups\seccion6b -Force | Out-Null
docker compose up -d
$jomatexRespaldo = 'MYSQL_PWD="$MARIADB_PASSWORD" exec mariadb-dump --user="$MARIADB_USER" --single-transaction --quick --default-character-set=utf8mb4 --result-file=/tmp/jomatex-antes-seccion6b.sql "$MARIADB_DATABASE" # respaldo'
$jomatexRespaldo | docker compose exec -T db sh
if ($LASTEXITCODE -ne 0) { throw "No se completo el respaldo. Revisa el mensaje anterior." }
docker compose cp db:/tmp/jomatex-antes-seccion6b.sql .\backups\seccion6b\drupal-antes.sql
Get-Item .\backups\seccion6b\drupal-antes.sql | Select-Object FullName, Length
```

Se espera que no aparezcan errores y que Length sea mayor que cero. El respaldo se genera dentro de db con mariadb-dump; no uses drush sql:dump, porque la imagen actual de Drupal no contiene el cliente mysql requerido por ese comando. Evita hacer ediciones mientras se genera el respaldo.

No se modifica la configuración ni la base de datos de n8n en esta entrega. No uses down -v ni reinstales Drupal.

## 2. Extraer los archivos

Descarga JOMATEX_Seccion_6B_Catalogo_Compra.zip y extrae su contenido directamente en C:\Users\ASUS\proyectos\jomatex. También puedes hacerlo así, si el ZIP está en Descargas:

```powershell
Expand-Archive -LiteralPath "$env:USERPROFILE\Downloads\JOMATEX_Seccion_6B_Catalogo_Compra.zip" -DestinationPath . -Force
```

Debes encontrar preparar-seccion6b.ps1 junto a tu Dockerfile. Las carpetas nuevas son custom\modules\jomatex_catalogo, tools\seccion6b y plantillas. El ZIP no contiene .env ni un Compose de reemplazo.

## 3. Preparar la construcción

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\preparar-seccion6b.ps1
```

El script respalda Dockerfile y las plantillas involucradas en backups\seccion6b\config-FECHA. Añade dos líneas COPY al Dockerfile, coloca la plantilla de ficha comercial en el tema y actualiza los enlaces de la portada que apuntaban a colecciones para abrir catalogo. Conserva el resto del tema, la configuración del chat y tus credenciales. ExecutionPolicy Bypass se aplica al proceso que ejecuta este script.

## 4. Construir y comprobar PHP

```powershell
docker compose build drupal
docker compose up -d
docker compose exec drupal php -l /opt/drupal/web/modules/custom/jomatex_catalogo/src/Controller/ShopController.php
docker compose exec drupal php -l /opt/drupal/web/modules/custom/jomatex_catalogo/jomatex_catalogo.module
docker compose exec drupal php -l /opt/jomatex-tools-seccion6b/preparar-catalogo.php
docker compose exec drupal php -l /opt/jomatex-tools-seccion6b/verificar-catalogo.php
```

Los cuatro últimos comandos deben indicar No syntax errors detected. Si falla un comando, detente y comparte la salida antes de continuar.

## 5. Instalar el módulo y revisar la carga

```powershell
docker compose exec drupal drush --uri=http://localhost:8080 pm:install jomatex_catalogo -y
docker compose exec -e JOMATEX_CATALOGO_DRY_RUN=1 drupal drush --uri=http://localhost:8080 php:script preparar-catalogo --script-path=/opt/jomatex-tools-seccion6b
```

Se espera:

```text
Prevalidacion: 12 fichas y 24 SKU previstos. Tienda: ...
Chal conservado: product/ID; precio actual PEN ...
Modo de revision: no se modificaron datos ni configuraciones.
```

Este modo de revisión corresponde únicamente al script de carga; la instalación del módulo del comando anterior sí registra su configuración normal en Drupal.

Si no encuentra DEMO-CHAL-001, no edites ni borres tu producto: comparte el mensaje y tu SKU para adaptar la carga. Si encuentra un atributo adicional en default o un SKU que pertenece a otro producto, se detiene para evitar una asociación incorrecta.

## 6. Cargar el catálogo

Después de una prevalidación correcta:

```powershell
docker compose exec drupal drush --uri=http://localhost:8080 php:script preparar-catalogo --script-path=/opt/jomatex-tools-seccion6b
docker compose exec drupal chown -R www-data:www-data /opt/drupal/web/sites/default/files/jomatex
docker compose exec drupal drush --uri=http://localhost:8080 cr
docker compose exec drupal drush --uri=http://localhost:8080 php:script verificar-catalogo --script-path=/opt/jomatex-tools-seccion6b
```

La instrucción chown deja la carpeta de imágenes del prototipo disponible para las posteriores cargas desde Drupal.

En el primer uso, si solo tenías el chal original, la carga debe informar Productos nuevos: 11; variantes nuevas: 23. La verificación debe informar 12 productos y 24 variantes, con imágenes y colores correctos. El ID de cada producto dependerá de tu instalación.

La carga guarda los ID en el estado de Drupal y reutiliza los SKU: puede reanudarse sin duplicar los datos ya creados. Completa categoría, imagen o color cuando están vacíos; conserva nombres, descripciones, precios, imágenes y colores editados después. Si ya habías añadido productos distintos, se conservan y el total público puede superar 12.

No elimina variantes, productos ni pedidos existentes. Cambia la presentación de las fichas default, añade el atributo Color opcional a ese tipo de variante, habilita el acceso de visitantes al checkout y permite invitado en el panel de login del flujo utilizado por el tipo de pedido default cuando ese panel existe. El producto y la variante originales conservan sus identificadores. La etiqueta de la variante puede incorporar el color, por la generación automática de títulos.

La ilustración pertenece al producto: cambiar de color selecciona otro SKU, pero no sustituye la ilustración por una fotografía de ese color. Podrás reemplazar estas ilustraciones desde la edición de cada producto.

## 7. Catálogo incluido

| Producto | Colección | Precio base de prueba | Colores |
| --- | --- | ---: | --- |
| Chal de demostración | Prendas | PEN 89.00* | Natural / Marrón |
| Poncho Altiplano | Prendas | PEN 169.00 | Natural / Marrón |
| Ruana Titicaca | Prendas | PEN 149.00 | Gris / Terracota |
| Chaleco Andino | Prendas | PEN 139.00 | Marrón / Gris |
| Bufanda Qhapaq | Accesorios | PEN 59.00 | Terracota / Natural |
| Gorro Chullo | Accesorios | PEN 45.00 | Gris / Azul |
| Guantes Nevado | Accesorios | PEN 39.00 | Marrón / Natural |
| Cuello Suni | Accesorios | PEN 49.00 | Azul / Terracota |
| Manta Lago | Hogar | PEN 189.00 | Natural / Gris |
| Funda Pukara | Hogar | PEN 39.00 | Terracota / Marrón |
| Camino de mesa Andenes | Hogar | PEN 69.00 | Natural / Azul |
| Pie de cama Amanecer | Hogar | PEN 129.00 | Marrón / Natural |

*El precio de DEMO-CHAL-001 conserva el valor que ya tenga. La nueva variante de color Marrón se crea con PEN 89.00. Si dejaste la variante original a 99.00 tras una prueba anterior, puedes devolverla manualmente a 89.00.

Los datos editables de la carga están en tools\seccion6b\catalogo-demo.json. Los valores iniciales de las dos variantes de cada producto nuevo son iguales. Esta entrega no agrega tallas, inventario, envíos ni promociones.

## 8. Revisar la navegación

Abre http://localhost:8080/catalogo y pulsa Ctrl+F5. Debes ver tarjetas con ilustración, nombre, colores y precio Desde.

Comprueba:

1. Búsqueda poncho → Poncho Altiplano.
2. Búsqueda DEMO-GORRO-AZU → Gorro Chullo.
3. Colección Hogar → cuatro fichas si no agregaste otras.
4. Menor precio → orden ascendente por el precio mínimo de cada ficha.
5. Búsqueda de un término inexistente → mensaje sin coincidencias y enlace para limpiar.
6. Menú principal → nuevos enlaces Catálogo y Carrito.
7. Portada → Explorar colecciones abre el catálogo.
8. Colecciones original permanece disponible y agrega un botón para abrir el catálogo.

Los filtros se aplican al pulsar Aplicar. La búsqueda del catálogo ignora mayúsculas/minúsculas y busca una cadena en el nombre o SKU; no interpreta sinónimos ni elimina tildes automáticamente. La consulta está limitada a los primeros 100 productos publicados, con comprobación adicional de acceso público. No incluye paginación, pues el alcance previsto es 12 productos.

## 9. Revisar una ficha y sus variantes

1. Abre Bufanda Qhapaq desde el catálogo.
2. Debe aparecer la ilustración, la descripción de prueba, el precio y el formulario de carrito.
3. En Color selecciona Natural y luego Terracota.
4. La selección debe identificar el SKU correspondiente. Aunque el precio sea igual, son variantes distintas.
5. Deja Natural y agrega al carrito. Si la cantidad no se edita en la ficha, podrás cambiarla en el carrito.

Los campos de variantes que muestra la ficha los gestiona Drupal Commerce. No uses el inspector del navegador para simular una variante ni agregues un botón de compra ajeno al formulario existente.

## 10. Compra completa en InPrivate/Incógnito

Cierra las ventanas privadas anteriores y abre una nueva para empezar una sesión de compra vacía. Mantén abierta tu sesión administradora en una ventana normal.

1. En la ventana privada abre http://localhost:8080/catalogo.
2. Abre Bufanda Qhapaq, selecciona Natural y agrega una unidad.
3. Abre Gorro Chullo, selecciona Gris y agrega una unidad.
4. Abre Carrito en el menú o http://localhost:8080/cart.
5. Cambia la cantidad de la bufanda a 2 y pulsa Actualizar carrito / Update cart, si aparece ese botón.
6. Comprueba los dos renglones: bufanda Natural 2 × PEN 59.00; gorro Gris 1 × PEN 45.00. Sin ajustes adicionales, el total es PEN 163.00.
7. Pulsa Checkout / Finalizar compra.
8. Si aparece el panel de acceso, elige Continuar como invitado / Continue as Guest. Si lo omite y permite completar los datos, también puede ser correcto según el flujo.
9. Usa datos de prueba: nombre Cliente, apellido Demostración, correo cliente.demo@example.com; país Perú, región Puno y los demás campos obligatorios de dirección con valores de prueba. No crees una cuenta ni inicies sesión.
10. Elige Pedido de demostración — sin cobro, o el nombre visible que asignaste a tu pasarela Manual.
11. Revisa producto, color, cantidad y total. Confirma el pedido.
12. Anota el número que muestre la confirmación. Mantén desactivado el envío de recibos durante las pruebas locales.

En la ventana normal entra a http://localhost:8080/admin/commerce/orders y abre el pedido recién creado. Confirma el correo de prueba, las dos líneas, colores/SKU, cantidades y total. El cliente debe corresponder a invitado/Anónimo, no admin_jomatex.

El pedido puede estar Completed / completado mientras el pago Manual queda Pending / pendiente y Sin pagar. Es la finalización del checkout, no la acreditación de dinero. Conserva ese comportamiento para la demostración; no marques un pago como recibido.

Si el checkout exige iniciar sesión, revisa Comercio → Configuración → Flujos de checkout → Editar el flujo asociado al tipo de pedido. En el engranaje de Iniciar sesión o continuar como invitado activa Permitir compra como invitado, pulsa Actualizar y luego Guardar. La ruta de la lista es /admin/commerce/config/checkout-flows. No concedas permisos administrativos ni acceso global a pedidos para resolver un problema de invitado.

## 11. Comprobar el catálogo ampliado en n8n

El flujo JOMATEX - Chat del portal y catalogo debe seguir publicado. No importes otra copia ni cambies la URL que ya funciona.

En PowerShell:

```powershell
$jomatexCatalogo = Invoke-RestMethod -Uri "http://localhost:8080/jomatex/api/catalogo"
$jomatexCatalogo.count
$jomatexMensaje = @{ message = "Precio del poncho" } | ConvertTo-Json
$jomatexRespuesta = Invoke-RestMethod -Method Post -Uri "http://localhost:5678/webhook/jomatex-chat-portal" -ContentType "application/json; charset=utf-8" -Body $jomatexMensaje
$jomatexRespuesta.output
$jomatexRespuesta.catalogConnected
```

Se espera al menos 12 productos públicos, la ficha del poncho con sus dos SKU y PEN 169.00, y True en catalogConnected. Después prueba desde el chat del portal:

- Precio de la bufanda.
- DEMO-GORRO-AZU.
- Precio de Manta Lago.

Ver productos muestra hasta cinco coincidencias por respuesta, como en la sección 6A. Para ver todas las fichas usa Catálogo en el menú o precisa el nombre en el chat. El asistente sigue sin consultar pedidos personales ni confirmar existencias.

## 12. Evidencias del avance

Guarda estas capturas para el informe final:

| Evidencia | Qué debe verse |
| --- | --- |
| Catálogo | Varias tarjetas, ilustraciones y filtros. |
| Ficha comercial | Un producto y el selector Color con dos opciones. |
| Carrito en privado | Dos productos, cantidades y total. |
| Confirmación | Número del pedido de demostración terminado como invitado. |
| Administración | El mismo pedido con cliente invitado y pago pendiente. |
| Chat conectado | Consulta del poncho y respuesta con los precios publicados. |

No afirmes que una prueba pasó hasta realizarla. Las capturas de administración deben contener únicamente datos ficticios.

## Verificaciones preparatorias y límites

Se validaron los archivos YAML/JSON, la existencia y dimensiones de las 12 imágenes y los 24 SKU únicos. Se revisaron visualmente las ilustraciones y se ejecutaron 37 casos de la lógica del chat usando el catálogo ampliado como entrada. Estos casos no representan llamadas reales a Drupal: la ejecución PHP, la carga de datos, el renderizado de las fichas y el checkout deben verificarse en tu Docker con los comandos y pruebas anteriores.

No se actualiza Drupal o Commerce mediante Composer en esta entrega. No se modifica la pasarela Manual ni se agrega una pasarela de cobro real. El registro persistente de cotizaciones y el despliegue en AWS siguen pendientes.

## Problemas frecuentes

| Resultado | Acción |
| --- | --- |
| Falta DEMO-CHAL-001 | Comparte el SKU real; no borres el chal para adaptarlo al script. |
| Campo o atributo incompatible en prevalidación | Comparte el mensaje. La carga necesita adaptación a tu estructura. |
| Error durante la carga | Detente y comparte la salida. El script registra el progreso; no borres productos ni repitas la instalación completa. |
| Catálogo 404 | Confirma la construcción, instalación de jomatex_catalogo y drush cr. |
| Imagen no visible | Revisa el campo Imagen referencial del producto, el archivo público y el comando chown. |
| Selector de color ausente | Revisa que existan dos variantes publicadas, el atributo Color y el componente Variaciones de la presentación de producto. |
| Precio repetido al cambiar color | Es esperado: las variantes iniciales tienen el mismo precio. Comprueba el SKU seleccionado. |
| Chat sigue mostrando cinco fichas | Es el límite por respuesta; busca un nombre o usa la página Catálogo. |
| Sin pagar después de confirmar | Es el pago Manual de demostración; no se ejecutó un cobro. |

## Referencias técnicas

- Atributos y variantes de Drupal Commerce: https://docs.drupalcommerce.org/v2/developer-guide/products/product-architecture/
- Creación y gestión de productos: https://docs.drupalcommerce.org/v2/developer-guide/products/product-management/
- Checkout como invitado: https://docs.drupalcommerce.org/v2/user-guide/checkout/
- Escritura de archivos en Drupal 11: https://api.drupal.org/api/drupal/core%21modules%21file%21src%21FileRepository.php/function/FileRepository%3A%3AwriteData/11.x
