# JOMATEX — Sección 3 — Personalización del portal

Este paquete incorpora un tema propio, cuatro páginas editables, un menú y
la configuración de inicio. Conserva el contenido existente y utiliza un campo
de texto largo con formato. Si el campo existente es texto corto (`text`), crea
`field_contenido` de tipo `text_long`, copia el contenido y conserva el campo
original oculto en el formulario y en la vista predeterminados. Oculta también
la etiqueta Cuerpo al mostrar las páginas.

También actualiza el núcleo a Drupal 11.4.12, configura los hosts locales y
establece explícitamente la validación HTML5 desactivada. Drupal mantiene la
validación de los formularios en el servidor. La lista de hosts se ajustará
cuando se conozcan las direcciones del despliegue en AWS.

## 1. Respaldo antes de modificar

Con Docker Desktop y los contenedores activos, abrir PowerShell:

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex"
New-Item -ItemType Directory -Force -Path .\backups\seccion3
Copy-Item .\Dockerfile .\backups\seccion3\Dockerfile.seccion2
docker compose cp drupal:/opt/drupal/web/sites/default/settings.php .\backups\seccion3\settings.php
docker compose exec db mariadb-dump -u root -p --single-transaction --result-file=/tmp/jomatex-antes-seccion3.sql jomatex
```

El último comando solicita la contraseña de root de MariaDB: consultar
`DB_ROOT_PASSWORD` en `.env`, no la contraseña del administrador Drupal.
La contraseña no se mostrará al escribirla. Si termina sin errores, ejecutar:

```powershell
docker compose cp db:/tmp/jomatex-antes-seccion3.sql .\backups\seccion3\base-de-datos.sql
```

Si la base se creó con un DB_NAME distinto, sustituir `jomatex` en el comando
de exportación por ese nombre. Conservar estos archivos en una ubicación privada.
Repetir el respaldo de esta sección únicamente si se desea sustituir la copia
anterior por el estado actual del sitio.

## 2. Extraer el paquete

Extraer el contenido de este ZIP directamente en la carpeta `jomatex` del
proyecto. Deben quedar `Dockerfile.seccion3`, la carpeta `custom` y la carpeta
`tools` junto al `compose.yaml` y `php-jomatex.ini` existentes.

No se incluyen `.env` ni `compose.yaml`: se conservan los valores y volúmenes
utilizados en la sección anterior. No crear un segundo proyecto Compose ni
ejecutar `down -v`.

## 3. Construir la nueva imagen

```powershell
Copy-Item .\Dockerfile.seccion3 .\Dockerfile -Force
docker compose up -d --build
docker compose ps
```

Esperar a que finalice. Si falla la construcción, conservar el error y no
ejecutar los pasos posteriores. Las imágenes se construyen antes de reemplazar
el servicio; no se elimina el volumen de datos.

## 4. Aplicar la configuración local y las actualizaciones

```powershell
docker compose exec drupal php -l /opt/jomatex-tools/configurar-local.php
docker compose exec drupal php -l /opt/jomatex-tools/preparar-portal.php
docker compose exec drupal php /opt/jomatex-tools/configurar-local.php
docker compose exec drupal php -l /opt/drupal/web/sites/default/settings.php
docker compose exec drupal drush --uri=http://localhost:8080 updatedb -y
```

Las comprobaciones `php -l` deben mostrar `No syntax errors detected`. Si alguna
falla, detenerse y compartir el error antes de ejecutar los scripts.

El script de configuración conserva las credenciales, agrega un bloque
identificable a settings.php y lo deja de solo lectura. Se permite el acceso
con localhost y 127.0.0.1. Si se utiliza otro puerto, sustituir 8080 en todos los
comandos Drush y enlaces por el puerto de `.env`.

## 5. Preparar las páginas y activar el tema

```powershell
docker compose exec drupal drush --uri=http://localhost:8080 php:script preparar-portal --script-path=/opt/jomatex-tools
docker compose exec drupal drush --uri=http://localhost:8080 cr
docker compose exec drupal drush --uri=http://localhost:8080 status
```

El primer script crea Inicio, Empresa, Colecciones y Contacto; genera sus alias;
crea un menú separado; coloca los bloques del tema; establece la portada y
conserva Claro para administrar. La página de persistencia se conserva. El
script puede repetirse: conserva las páginas que él ya registró, incluidas sus
ediciones posteriores. No reutiliza un alias ajeno al instalador.

La versión de Drupal debe ser 11.4.12, la base debe estar conectada y el tema
predeterminado debe ser jomatex. Los mensajes exactos pueden variar por idioma.

## 6. Revisar en el navegador

Abrir http://localhost:8080 y recargar con Ctrl+F5. Abrir también una ventana
InPrivate o de incógnito para revisar la apariencia como visitante.

Comprobar:

- Inicio muestra la cabecera JOMATEX, una ilustración textil y las colecciones.
- Los enlaces Empresa, Colecciones y Contacto abren sus respectivas páginas.
- El texto de las páginas puede editarse desde `/admin/content`.
- La página de prueba continúa existiendo.
- El informe `/admin/reports/status` ya reconoce los hosts de confianza.
- Los campos obligatorios de los formularios siguen siendo validados por Drupal.

La ilustración y los motivos de las tarjetas son recursos decorativos propios
del prototipo. No se presentan como fotografías de productos reales ni como el
logotipo oficial. El sitio muestra un aviso académico y no efectúa cobros.

## 7. Personalización desde la administración

Contenido: http://localhost:8080/admin/content

Menú: http://localhost:8080/admin/structure/menu/manage/jomatex-main

Bloques: http://localhost:8080/admin/structure/block?theme=jomatex

Las páginas se editan como contenido normal. El HTML del texto utiliza el
formato HTML básico. Los estilos y la estructura visual del tema se editan en
`custom/themes/jomatex`. Tras modificar esos archivos, reconstruir con
`docker compose up -d --build` y vaciar caché con Drush usando la URI local.

La tienda, los productos, el carrito y el chat se incorporarán en sus secciones.
La página Colecciones sirve de presentación inicial; no simula productos
comprables ni existencias.

## Corrección para quien ya llegó al error del campo Cuerpo

Si `field:info node page` muestra `field_cuerpo` de tipo `text`, utilizar esta
versión corregida de `tools/seccion3/preparar-portal.php`. Extraer el ZIP sobre
el proyecto aceptando reemplazar ese archivo y ejecutar:

```powershell
docker compose cp .\tools\seccion3\preparar-portal.php drupal:/opt/jomatex-tools/preparar-portal.php
docker compose exec drupal php -l /opt/jomatex-tools/preparar-portal.php
docker compose exec drupal drush --uri=http://localhost:8080 php:script preparar-portal --script-path=/opt/jomatex-tools
docker compose exec drupal drush --uri=http://localhost:8080 cr
docker compose exec drupal drush --uri=http://localhost:8080 field:info node page --fields=label,field_name,field_type
```

Detenerse si falla cualquier comando. La comprobación de sintaxis debe terminar
sin errores antes de ejecutar el script. No hace falta reconstruir toda la
imagen para aplicar esta corrección inmediata. Al reconstruirla en el futuro,
Dockerfile copiará el mismo archivo corregido desde la carpeta del proyecto.

La tabla final mostrará el campo original `field_cuerpo` con tipo `text` y el
nuevo `field_contenido` con tipo `text_long`. Es intencional que ambos existan.
El contenido original se conserva, se crea una revisión al copiarlo y no se
sobrescribe un valor existente en el nuevo campo.

## Si el tema presenta un problema

Puede recuperarse la apariencia anterior sin borrar el contenido:

```powershell
docker compose exec drupal drush --uri=http://localhost:8080 config:set system.theme default olivero -y
docker compose exec drupal drush --uri=http://localhost:8080 cr
```

Si hubiera un error de sintaxis en settings.php, restaurar la copia de esta
sección y comprobarla antes de continuar:

```powershell
docker compose cp .\backups\seccion3\settings.php drupal:/opt/drupal/web/sites/default/settings.php
docker compose exec drupal php -l /opt/drupal/web/sites/default/settings.php
```

No restaurar o eliminar la base de datos para corregir solamente la apariencia.
Los errores de actualización se revisarán con su salida antes de decidir una
recuperación del respaldo.

## Fuentes de referencia

- https://www.jomatex.com/sobre-jomatex/
- https://www.jomatex.com/contactanos/
- https://www.drupal.org/project/drupal/releases/11.4.12
- https://www.drupal.org/docs/getting-started/installing-drupal/trusted-host-settings
- https://www.drupal.org/node/3537128
- https://www.drupal.org/docs/develop/theming-drupal/defining-a-theme-with-an-infoyml-file
- https://www.drush.org/13.x/commands/php_script/

## Validación del paquete

Se verificaron estáticamente los YAML, las rutas de los recursos y la estructura
del paquete. El entorno de preparación no tiene PHP ni Docker y no permitió
iniciar el navegador de prueba. La ejecución de Twig, los scripts, la actualización
y la apariencia en escritorio y móvil deben comprobarse en la instalación real.
Los pasos de esta guía permiten revisar esas partes en el equipo del estudiante.
