# JOMATEX — Sección 2 — Drupal y MariaDB

Este paquete prepara el entorno local del prototipo académico. Utiliza Drupal
11.4 con PHP 8.4 y MariaDB 11.4. Descarga Commerce 3 y Drush durante la
construcción; Commerce se activará y configurará en una sección posterior.

## 1. Colocar los archivos

Extraer el contenido del ZIP directamente dentro de:

`C:\Users\TuUsuario\proyectos\jomatex`

`compose.yaml`, `Dockerfile` y `php-jomatex.ini` deben quedar juntos en esa
carpeta, sin un directorio adicional entre ellos y la carpeta del proyecto.

Abrir Docker Desktop. Abrir PowerShell y ejecutar:

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex"
Get-ChildItem -Force
```

## 2. Crear la configuración local

Ejecutar una sola vez, antes de la primera instalación:

```powershell
Copy-Item .env.example .env
```

Este archivo contiene credenciales de ejemplo para una práctica en localhost.
Se pueden elegir otras contraseñas con `notepad .env` antes del primer inicio.
En ese caso, usar la nueva DB_PASSWORD en el formulario del instalador.

MariaDB aplica estas variables cuando inicializa un volumen vacío. Cambiar
`.env` después de crear la base no cambia las contraseñas ya guardadas en ella.
No sobrescribir este archivo al repetir el arranque.

## 3. Validar y arrancar

```powershell
docker compose config --quiet
docker compose up -d --build
docker compose ps
```

La construcción descarga las imágenes y las dependencias de Composer. Esperar
a que termine; puede tardar varios minutos. `db` debe indicar `healthy` y
`drupal` debe indicar `Up` o `running`. Solo la base tiene healthcheck.

## 4. Instalar Drupal en el navegador

Abrir http://localhost:8080

1. Seleccionar Español y guardar para continuar. Esperar a que descargue las
   traducciones. Si la descarga falla, conservar el mensaje para resolverlo.
2. Elegir el perfil Estándar o Standard, sin contenido de demostración Umami.
3. En la base, seleccionar MySQL, MariaDB, Percona Server o equivalente.
4. Introducir nombre `jomatex`, usuario `jomatex_user` y la contraseña de
   `DB_PASSWORD` de `.env`: por defecto `Jomatex_DB_Local_2026`.
5. En opciones avanzadas poner servidor `db`, puerto `3306` y prefijo vacío.
   No usar localhost como servidor de base de datos.
6. Continuar y esperar a que finalice la instalación.
7. Nombre del sitio: `JOMATEX | Prototipo comercial`.
8. Correo del sitio: uno propio que puedas utilizar para esta práctica.
9. Usuario administrador: `admin_jomatex`; correo propio; contraseña personal
   distinta de la base de datos. No enviar la contraseña en capturas ni mensajes.
10. País: Perú. Zona horaria: America/Lima o su etiqueta equivalente.
11. Finalizar y comprobar que abre la página del sitio con sesión administrativa.

No se configura envío de correos en esta sección. Indicar una dirección en el
formulario no habilita por sí mismo un servidor de correo.

## 5. Verificar la instalación

```powershell
docker compose exec drupal drush status
```

Comprobar que la conexión a base de datos y el arranque de Drupal son correctos.
Desde el navegador abrir http://localhost:8080/admin/reports/status.

Para comprobar la persistencia, crear una Página básica con título
`Prueba de persistencia` y cuerpo `El contenido de JOMATEX se conserva.`
Guardar publicada. Después ejecutar:

```powershell
docker compose down
docker compose up -d
```

Volver a entrar en http://localhost:8080/user/login si fuera necesario y abrir
http://localhost:8080/admin/content. La página de prueba debe continuar allí.
Al comenzar la personalización se podrá eliminar esa página de prueba.

## Comandos cotidianos

```powershell
docker compose stop
docker compose start
docker compose ps
docker compose logs --tail=80 drupal
docker compose logs --tail=80 db
```

`stop` detiene y `start` vuelve a iniciar los contenedores existentes. Los datos
residen en los volúmenes de Docker, no dentro del ZIP ni solamente en esta carpeta.
`docker compose down` también conserva los volúmenes. No añadir `-v`: esa opción
elimina los volúmenes del proyecto y borra la instalación y sus datos.

## Si el puerto está ocupado

Abrir `.env`, cambiar `DRUPAL_PORT=8080` por `DRUPAL_PORT=8081`, guardar y ejecutar
`docker compose up -d`. Abrir entonces http://localhost:8081.

## Personalización posterior

El código de Drupal, los módulos de Composer y Drush quedan incorporados en la
imagen. Los cambios de dependencias se harán en el Dockerfile y se reconstruirá
la imagen. No instalar paquetes solo dentro de un contenedor en ejecución:
esos cambios de código se perderían al recrearlo.

El volumen `drupal_sites` conserva settings.php y los archivos subidos. El volumen
`db_data` conserva la base. Un respaldo posterior incluirá ambos volúmenes y la
configuración/código de la imagen. La carpeta del proyecto no constituye un
respaldo completo de los datos.

El enlace del puerto se limita a 127.0.0.1 para desarrollo local. En AWS se
preparará una configuración de publicación con proxy HTTPS y nuevas credenciales.

## Fuentes

- https://github.com/docker-library/docs/blob/master/drupal/README.md
- https://www.drupal.org/docs/getting-started/system-requirements/database-server-requirements
- https://docs.drupalcommerce.org/v2/installation/
- https://mariadb.com/docs/server/server-management/automated-mariadb-deployment-and-administration/docker-and-mariadb/using-healthcheck-sh

Las etiquetas de imágenes fijan la rama de Drupal y la versión de PHP. Los
parches de las imágenes y la resolución de Composer pueden variar en futuras
construcciones. Durante la preparación para AWS se conservará la versión
construida y su composer.lock para identificar las dependencias utilizadas.
