# JOMATEX — Sección 5 — n8n y atención inicial

Esta sección prepara n8n con PostgreSQL y un flujo importable que recibe un
mensaje y devuelve una respuesta en JSON. Las respuestas usan reglas: no se
requiere una credencial de IA. El chat visual y la consulta del catálogo real se
integrarán en la sección 6.

El pedido de demostración ya prueba el recorrido de compra como administrador.
El catálogo completo de 12 productos, las imágenes, las variantes y la prueba
como visitante quedan pendientes para el cierre de la sección comercial.

## 1. Extraer y entrar en la carpeta correcta

Extraer el ZIP dentro de `C:\Users\TuUsuario\proyectos\jomatex`.
El resultado debe ser una subcarpeta `automatizacion` que contiene su propio
`compose.yaml`, `.env.example` y la carpeta `flujos`.

```powershell
Set-Location "$env:USERPROFILE\proyectos\jomatex\automatizacion"
Get-ChildItem -Force
```

Docker Desktop debe estar abierto. El proyecto Compose tiene el nombre
`jomatex-automatizacion`; el portal conserva su proyecto `jomatex`.

## 2. Generar las claves locales una sola vez

Pegar el bloque completo en PowerShell:

```powershell
if (Test-Path .env) {
    Write-Host "Se conserva el archivo .env existente."
} else {
    $jomatexDbKey = [guid]::NewGuid().ToString("N")
    $jomatexEncryptionKey = [guid]::NewGuid().ToString("N") + [guid]::NewGuid().ToString("N")
    $jomatexEnvText = (Get-Content .env.example -Raw).Replace("CAMBIAR_BD", $jomatexDbKey).Replace("CAMBIAR_CIFRADO", $jomatexEncryptionKey)
    $jomatexEnvText | Set-Content -Encoding ascii .env
    Write-Host "Configuración local creada. Conserva este archivo."
}
```

El bloque conserva un `.env` que ya exista. Las claves se generan localmente y
no se imprimen. Mantener el archivo junto al proyecto: cambiar la clave de
cifrado de una instalación existente puede impedir leer sus credenciales.
Cambiar la contraseña en `.env` tampoco cambia por sí mismo la contraseña ya
guardada en PostgreSQL. El usuario y contraseña de acceso a n8n se crean desde
el navegador y son independientes de estas claves.

## 3. Arrancar los servicios

```powershell
docker compose config --quiet
docker compose up -d
docker compose ps
```

La primera ejecución descarga las imágenes y prepara la base. Esperar a que
postgres y n8n indiquen `healthy`. Se puede repetir `docker compose ps` para
consultar su estado. Si un servicio se reinicia continuamente, revisar:

```powershell
docker compose logs --tail=100 n8n
docker compose logs --tail=100 postgres
```

El editor abre en http://localhost:5678. La versión fijada para esta guía es
n8n 2.46.7 y PostgreSQL 16. No se utiliza un contenedor privilegiado ni se
monta el socket de Docker. Este flujo no contiene nodos Code ni necesita un
agente o modelo de IA; sus expresiones se calculan en Edit Fields.

## 4. Crear el acceso al editor

Abrir http://localhost:5678 y completar la creación de la cuenta propietaria
con correo propio, nombre y una contraseña personal. Guardar la contraseña.
Las preguntas de bienvenida pueden variar por versión. No se necesita una
API key de IA para el flujo incluido.

La configuración usa HTTP y cookies sin el atributo Secure solo en localhost.
En AWS se preparará HTTPS y la configuración de publicación correspondiente.
La base de datos no publica su puerto al host.

## 5. Importar el flujo

1. Crear un workflow desde Create workflow o New workflow.
2. En el menú de tres puntos del editor, elegir Import from File.
3. Seleccionar `flujos/JOMATEX_Atencion_Inicial.json`.
4. Comprobar que aparecen tres nodos conectados: Recibir mensaje, Preparar
   respuesta y Responder al cliente.
5. Guardar el workflow con el nombre importado.

Importarlo una sola vez. Si ya existe, abrir el workflow existente para evitar
dos flujos publicados con el mismo método POST y la misma ruta.

## 6. Prueba con Test URL

Abrir el nodo Recibir mensaje. Sus parámetros deben mostrar método POST,
ruta `jomatex-chat` y respuesta mediante Respond to Webhook. Pulsar Listen for
test event o Execute workflow. Mientras está esperando, ejecutar en PowerShell:

```powershell
$jomatexMensaje = @{ message = "hola" } | ConvertTo-Json
$jomatexRespuesta = Invoke-RestMethod -Method Post -Uri "http://localhost:5678/webhook-test/jomatex-chat" -ContentType "application/json; charset=utf-8" -Body $jomatexMensaje
$jomatexRespuesta.output
```

Debe devolver un saludo y las cuatro opciones de ayuda. La URL de prueba se
registra temporalmente mientras n8n escucha. Volver a activar la escucha para
una nueva prueba si deja de estar disponible.

## 7. Publicar y probar la URL de producción

Publicar mediante Publish/Publicar. Si la interfaz muestra un control de
activación en su lugar, activarlo. Copiar la Production URL del nodo Webhook y
comprobar que termina en `/webhook/jomatex-chat`.

```powershell
$jomatexMensaje = @{ message = "Como puedo comprar?" } | ConvertTo-Json
$jomatexRespuesta = Invoke-RestMethod -Method Post -Uri "http://localhost:5678/webhook/jomatex-chat" -ContentType "application/json; charset=utf-8" -Body $jomatexMensaje
$jomatexRespuesta.output
```

La respuesta debe explicar el recorrido de compra. En Executions se podrán
consultar las ejecuciones del workflow publicado.

La expresión Production URL identifica el endpoint del workflow publicado,
aunque el servidor sigue estando en tu computadora. No significa que ya esté
desplegado en AWS.

## 8. Mensajes para comprobar

| Mensaje | Resultado esperado |
| --- | --- |
| hola | Saludo y opciones. |
| 1 | Enlace a las colecciones, sin inventar precios ni stock. |
| Como puedo comprar? | Pasos de compra y enlace al carrito. |
| Tengo que pagar? | Aclara que la operación es de demostración sin cobro. |
| Cual es el precio? | Remite a las fichas; todavía no consulta el catálogo. |
| Contacto | Página de contacto del portal. |
| Hacen envios? | Indica que plazos y tarifas reales no están configurados. |
| Quiero una cotizacion | Explica los datos necesarios y que aún no se registra la solicitud. |
| Estado de mi pedido | Indica que este flujo no accede a pedidos personales. |

La respuesta tiene los campos `output`, `intent` y `catalogConnected`. En esta
sección `catalogConnected` debe ser false. No existe todavía memoria de
conversación: cada mensaje se procesa por separado. El flujo no consulta ni
modifica pedidos, no envía mensajes externos y no registra cotizaciones.

## 9. Comprobar persistencia

Después de publicar y probar, ejecutar desde `automatizacion`:

```powershell
docker compose down
docker compose up -d
docker compose ps
```

Cuando n8n esté saludable, iniciar sesión con la misma cuenta. El workflow
debe continuar guardado. Probar otra vez la URL `/webhook/jomatex-chat`.
Un respaldo posterior incluirá PostgreSQL, el volumen n8n_data y `.env`.
El ZIP por sí mismo no respalda la cuenta ni las ejecuciones guardadas.

## Uso cotidiano

Para detener solo la automatización, desde esta carpeta:

```powershell
docker compose stop
```

Para volver a iniciarla:

```powershell
docker compose start
```

Los comandos Compose se aplican al proyecto de la carpeta actual. Para operar
Drupal, volver a la carpeta `jomatex`. No usar `down -v`, pues elimina los
volúmenes. El flujo usa enlaces a localhost:8080; se actualizarán al publicar
el portal en AWS.

## Resolución de problemas

- `Connection refused`: comprobar que n8n está iniciado y el puerto es 5678.
- Webhook no registrado en URL de prueba: activar la escucha del nodo y
  repetir la petición POST mientras espera.
- Webhook no registrado en URL de producción: guardar y publicar el workflow.
- Abrir el endpoint en el navegador hace una petición GET: este flujo espera
  POST, por lo que se prueba con Invoke-RestMethod.
- Si 5678 está ocupado, cambiar N8N_LOCAL_PORT en `.env`, ejecutar
  `docker compose up -d` y usar ese puerto en el editor y en las pruebas.

## Validación y fuentes

Se revisaron YAML, variables, estructura del workflow y rutas; la expresión de
respuestas se probó con entradas de ejemplo y entradas inválidas en JavaScript.
La importación y ejecución dentro de n8n deben comprobarse en tu equipo, dado
que el entorno de preparación no dispone de Docker.

- https://docs.n8n.io/hosting/installation/docker/
- https://docs.n8n.io/hosting/configuration/environment-variables/database/
- https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-base.webhook/
- https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-base.respondtowebhook/
