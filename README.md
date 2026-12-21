<p align="center"><img src="public/img/planit3.png" width="210" alt="Planit"></p>

# Planit · Del buscador a la puerta de embarque

[![Pruebas de Planit en main](https://github.com/moldo21/Planit/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/moldo21/Planit/actions/workflows/tests.yml?query=branch%3Amain) ![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white) ![PHP 8.4](https://img.shields.io/badge/PHP-8.4-5865A1?logo=php&logoColor=white) ![MySQL](https://img.shields.io/badge/MySQL-005E87?logo=mysql&logoColor=white) ![SQLite](https://img.shields.io/badge/SQLite-003B57?logo=sqlite&logoColor=white) ![Pest](https://img.shields.io/badge/Pruebas-Pest-7551B2)

**Planit** es una aerolínea ficticia con un sistema de reservas en español e inglés. El pasajero puede comparar vuelos directos, comprar como invitado o con una cuenta, elegir asiento y descargar su tarjeta de embarque en PDF. El personal de la aerolínea gestiona vuelos, flota y reservas desde el panel de administración.

[**Probar la demo**](#demo-local) · [Recorrido de tres minutos](#recorrido-de-tres-minutos) · [MySQL](#instalación-con-mysql) · [Correo](#correo) · [Arquitectura](#arquitectura) · [API REST](#api) · [Pruebas](#pruebas)

![Buscador de vuelos de Planit](docs/destinos.png)

> **Para ver el flujo completo sin hacer una compra:** inicia la [demo local](#demo-local), entra como Moldo y abre `MOL002` para hacer el check-in. Si prefieres ver directamente el resultado, descarga las tarjetas de `MOL001`.

## Elige cómo probar Planit

| Objetivo | Entorno | Datos |
| --- | --- | --- |
| [Explorar la demo](#demo-local) | Windows, PowerShell y `pdo_sqlite` | Base temporal nueva en cada arranque |
| [Desarrollar con MySQL](#instalación-con-mysql) | MySQL y `pdo_mysql` | Reservas persistentes entre sesiones |
| [Ejecutar las pruebas](#pruebas) | Pest y `pdo_sqlite` | SQLite en memoria |

Usa **PHP 8.4** y **Composer 2** desde la raíz del proyecto. Aunque [composer.json](composer.json) admite PHP 8.2, varias dependencias de [composer.lock](composer.lock) requieren al menos 8.4. Comprueba la versión con `php -v` y las extensiones con `php -m`. Necesitarás conexión a Internet para descargar las dependencias y cargar Bootstrap y sus iconos desde el CDN.

## Demo local

En PowerShell, ejecuta:

```powershell
composer install
powershell -NoProfile -File .\demo.ps1
```

Abre **[Planit en tu equipo](http://127.0.0.1:8735/login)** y pulsa **Probar la demo como Moldo**. El primer comando solo hace falta al instalar o actualizar dependencias. Para detener la demo, pulsa `Ctrl+C` en la terminal.

El [lanzador](demo.ps1) genera una clave y una base SQLite por ejecución, carga vuelos con fechas relativas y abre el servidor en la interfaz local. Al volver a iniciarlo tendrás datos nuevos. No necesitas importar un volcado SQL ni configurar MySQL. Los estilos e iconos de Bootstrap se cargan por CDN.

> Los cobros y los reembolsos son simulados. La demo local captura los correos en un buzón de prueba sin conectar a SMTP. Usa únicamente información ficticia. Las cuentas de administración de ejemplo tienen permisos de escritura y están pensadas para una instalación local aislada.

Si necesitas un código de verificación, abre el [buzón de demo](#correo) en el mismo navegador.

## Recorrido de tres minutos

1. **Mis viajes.** Entra como Moldo. Abre `MOL001` para descargar las tarjetas de una reserva con check-in completado. Cambia a inglés desde la cabecera y vuelve a descargarlas: el PDF se genera en el idioma activo.
2. **Check-in.** Abre `MOL002` desde el acceso directo. Selecciona pasaporte y usa números ficticios diferentes por pasajero, como `AB100001`, `AB100002` y `AB100003`. Elige asientos o deja que el sistema los asigne. Confirma y descarga las tarjetas.
3. **Gestión.** Compara las reservas próximas, voladas y canceladas. Prueba a cancelar `MOL003` para ver cómo cambia de estado.
4. **Compra como invitado.** Cierra sesión. Desde **Planea tu vuelo**, elige un destino y una fecha con precio. Compara Easy y Comfort, añade pasajeros y una maleta, revisa el desglose y confirma la compra simulada. Anota el localizador y consulta la reserva en **Mis viajes** con ese código y el correo que usaste en la compra.

| Mis viajes | Check-in online |
| --- | --- |
| ![Reservas y accesos de la demo](docs/mis-viajes.png) | ![Formulario de check-in](docs/check-in.png) |

| Tarjeta de embarque · `MOL001` | Administración · Gestión de vuelos |
| --- | --- |
| [![Vista previa de la tarjeta con asiento y equipaje](docs/tarjeta-embarque.png)](docs/tarjeta-embarque.png) | [![Panel con filtros de ruta, horarios, avión asignado y ocupación](docs/admin-vuelos.png)](docs/admin-vuelos.png) |

### Perfiles locales

| Perfil | Acceso | Qué explorar |
| --- | --- | --- |
| Invitado | Sin cuenta | Buscador, compra y consulta por localizador y correo |
| Pasajero (Moldo) | Botón de demo o `moldo@planit.local` · `Usuario123` | Reservas, pasajeros frecuentes y tarjetas |
| Administración (Moldo) | `admin@planit.local` · `Admin123` | Vuelos y reservas |
| Superadministración (Moldo) | `superadmin@planit.local` · `Super123` | Gestión de usuarios y roles |

Para explorar el panel, cierra la sesión de pasajero, entra con la cuenta de administración y abre **Gestión de vuelos**. Filtra por origen o destino y consulta el avión asignado y las plazas disponibles.

## Instalación con MySQL

MySQL es la opción predeterminada de [.env.example](.env.example). Sigue estos pasos en una instalación nueva. Si ya tienes un archivo `.env`, conserva tu configuración y tu clave.

**1. Instala las dependencias y prepara el entorno local.**

```sh
composer install
php -r "file_exists('.env') || copy('.env.example', '.env');"
php artisan key:generate
```

**2. Crea una base vacía** desde tu cliente MySQL. Si ya tienes una base llamada `planit` con datos, elige otro nombre y úsalo también en el paso siguiente.

```sql
CREATE DATABASE planit CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

**3. Configura la conexión en `.env`.** Sustituye el usuario y la contraseña por los de tu instalación local. La cuenta debe poder crear tablas y escribir en esa base.

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=planit
DB_USERNAME=tu_usuario
DB_PASSWORD="tu_contraseña"
```

**4. Carga los datos y arranca la aplicación.**

> Los seeders reconstruyen datos del catálogo y de las reservas. Ejecuta `migrate --seed` únicamente sobre una base de desarrollo dedicada. No necesitas importar ningún archivo SQL.

```sh
php artisan config:clear
php artisan migrate --seed
php artisan serve
```

Abre [Planit con MySQL](http://127.0.0.1:8000/login) y entra con uno de los [perfiles locales](#perfiles-locales). En los siguientes arranques basta con iniciar MySQL y ejecutar `php artisan serve`.

## Correo

**Buzón de demo.** El [lanzador](demo.ps1) lo activa automáticamente. Para usarlo con MySQL en tu equipo, configura estas variables en `.env` y ejecuta `php artisan config:clear`:

```dotenv
APP_ENV=local
PLANIT_DEMO=true
SESSION_DRIVER=file
MAIL_MAILER=log
```

Accede por `127.0.0.1` o `::1`. Abre el sobre de la cabecera o **Buzón de demo** en la pantalla de acceso. Allí puedes leer códigos de verificación, consultar compras y cancelaciones o descargar el PDF del check-in. Si solicitas otro código, pulsa **Actualizar buzón**. Se conservan los últimos 10 mensajes de la sesión. Usa esta opción solo en una instalación local aislada: quien solicita el código puede leerlo en esa misma sesión.

**Registro local.** Con los valores predeterminados (`PLANIT_DEMO=false` y `MAIL_MAILER=log`), los correos se escriben en los registros locales, incluidos el contenido y los adjuntos. Usa datos ficticios.

**SMTP opcional.** Para enviar mensajes reales mediante PHPMailer, configura tus propios datos únicamente en `.env`. Sustituye los ejemplos por los valores de tu proveedor y ejecuta `php artisan config:clear`.

```dotenv
PLANIT_DEMO=false
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_SCHEME=tls
MAIL_USERNAME=usuario@example.com
MAIL_PASSWORD="tu_clave_smtp"
MAIL_FROM_ADDRESS=usuario@example.com
MAIL_FROM_NAME="Planit"
```

Si tu proveedor utiliza TLS implícito, configura `MAIL_PORT=465` y `MAIL_SCHEME=smtps`. Las notificaciones específicas de compra y cancelación del buzón de demo son locales.

## Arquitectura

Planit es un **monolito por capas**. La web y la API REST se despliegan juntas como una sola aplicación Laravel y comparten la base de datos. Para el alcance de esta demo, esta decisión simplifica la instalación y permite guardar una compra de ida y vuelta en una única transacción.

La aplicación sigue el patrón **MVC** de Laravel. Los controladores web preparan vistas Blade con Bootstrap 5 y JavaScript. Los de la API devuelven JSON. Ambos reutilizan la lógica de negocio de la [capa de servicios](app/Services) y acceden a los datos mediante [modelos Eloquent](app/Models).

```mermaid
flowchart LR
    Web[Web · Blade y JavaScript] --> R[Rutas web y sesión]
    API[API REST] --> A[Rutas públicas y protegidas con JWT]
    subgraph Planit[Aplicación Laravel]
        R --> C[Controladores web]
        A --> J[Controladores API]
        C --> S[Servicios compartidos]
        J --> S
        S --> E[Modelos Eloquent]
    end
    E --> DB[(MySQL o SQLite)]
```

- **Cálculo del equipaje.** Tanto [Mis reservas](app/Http/Controllers/MisReservasController.php) como el [detalle de reserva de la API](app/Http/Controllers/Api/ReservaController.php) usan [EquipajeService](app/Services/EquipajeService.php) para consultar el equipaje de cada pasajero.
- **Compra por trayectos.** [CompraService](app/Services/CompraService.php) vuelve a calcular la tarifa desde el vuelo almacenado. Una ida y vuelta genera dos localizadores, cada uno con sus pasajeros, maletas y pago. Ambos trayectos se guardan en una única transacción.
- **Check-in.** [DocumentacionService](app/Services/DocumentacionService.php) determina qué documentos admite la ruta. [AsientosService](app/Services/AsientosService.php) construye el mapa de cabina y prioriza las filas estándar al asignar plazas automáticamente.
- **Idiomas.** [SetLocale](app/Http/Middleware/SetLocale.php) lee la preferencia de idioma. Las vistas y las [tarjetas de embarque](resources/views/boarding-passes.blade.php) usan el mismo catálogo de traducciones.
- **Datos.** Las [migraciones](database/migrations) definen el esquema y los [seeders](database/seeders) generan el catálogo y los escenarios de demostración. Consulta el [modelo relacional](docs/modelo_relacional.png) y el [diagrama UML](docs/diagrama_uml.png).

## API

Abre Swagger en la [demo](http://127.0.0.1:8735/swagger) o en la [instalación con MySQL](http://127.0.0.1:8000/swagger). Consulta también la [especificación](public/swagger.json) y las [rutas](routes/api.php).

Para consultar las reservas de Moldo, envía este JSON a `POST /api/login`:

```json
{"email": "moldo@planit.local", "password": "Usuario123"}
```

Copia el campo `token` de la respuesta y usa `Authorization: Bearer <token>` en `GET /api/reservas`. El token dura una hora. Al cerrar sesión, elimínalo del cliente: el servidor no lo revoca.

| Método | Ruta | Acceso |
| --- | --- | --- |
| GET | `/api/vuelos` | Público |
| POST | `/api/login` | Correo y contraseña de la cuenta de ejemplo |
| GET | `/api/perfil` | JWT |
| GET | `/api/reservas` y `/api/reservas/{id}` | JWT del propietario |
| POST | `/api/logout` | JWT |

### Consultas de ejemplo

```http
GET /api/vuelos?origen=Madrid&destino=Roma&pasajeros=2&orden=precio&per_page=10
GET /api/reservas?estado=confirmada&page=1
```

- **Vuelos:** cada resultado representa una salida en venta con plazas suficientes. Añade `fecha=AAAA-MM-DD` para filtrar por salida prevista. `orden=fecha` es el valor predeterminado; `orden=precio` aplica las promociones antes de paginar. `precio` (Easy) y `precio_comfort` son importes por persona en EUR. `pasajeros` indica las plazas necesarias, de 1 a 180.
- **Reservas:** el listado devuelve resúmenes. Usa el `id` de una reserva en `GET /api/reservas/{id}` para consultar pasajeros, asientos y equipaje. En cada grupo de equipaje, `{"20": 2}` significa dos piezas de 20 kg. `precio_total` incluye la compra y los extras de check-in pagados, antes de reembolsos. Un coste histórico desconocido se devuelve como `null`.
- **Paginación:** `page` empieza en 1 y `per_page` admite de 1 a 100 (30 por defecto). `meta.count` cuenta la página actual; `meta.total` cuenta todos los resultados y `meta.last_page` indica la última página.
- **Idioma y errores:** usa `Accept-Language: es` o `en`. Los mensajes se traducen y los códigos de estado conservan sus valores. Los errores usan `message`; los de validación (422) incluyen `errors` por campo.

## Pruebas

[GitHub Actions](.github/workflows/tests.yml) ejecuta la suite con PHP 8.4 y SQLite en memoria en cada push y en las solicitudes de cambios dirigidas a `main`. La insignia de la portada muestra el estado de `main`. También puedes iniciar una ejecución manual desde [Actions](https://github.com/moldo21/Planit/actions/workflows/tests.yml).

**Resultado local del 21 de diciembre de 2026:** 164 pruebas superadas y 1.955 comprobaciones con PHP 8.4.27 y SQLite en memoria. La suite incluye [pruebas unitarias](tests/Unit) y [pruebas funcionales](tests/Feature).

Prepara `.env` y la clave local siguiendo el primer paso de [instalación](#instalación-con-mysql). [phpunit.xml](phpunit.xml) configura SQLite en memoria y correo en memoria. Antes de ejecutar la suite, comprueba que la terminal no imponga otras variables `DB_*` y limpia la caché de configuración:

```sh
php artisan config:clear
php artisan test
```

En Windows, si la DLL de PDO SQLite está disponible pero desactivada, sustituye el segundo comando por:

```powershell
php -d extension=pdo_sqlite vendor/bin/pest --compact
```

[DemoPlanitTest](tests/Feature/DemoPlanitTest.php) instala el esquema y los datos desde cero. Recorre la compra de ida y vuelta con equipaje, los accesos de invitado y usuario, el check-in, los PDF en ambos idiomas, los paneles de gestión, las operaciones de pasajeros frecuentes y una cancelación con registro de reembolso. El resto de la [suite](tests) cubre, entre otros casos, autenticación, permisos, API y asientos duplicados.

## Alcance y próximos pasos

- **Vuelos directos.** La [red de rutas](docs/red-planit.md) y los horarios se generan para la demo. Una búsqueda de ida y vuelta combina dos vuelos directos. Las conexiones con escalas quedan fuera del alcance actual.
- **Pagos simulados.** Las compras y los reembolsos permiten recorrer el flujo completo sin mover dinero. Una posible ampliación sería integrar una pasarela en entorno de pruebas.
- **Disponibilidad.** El siguiente paso para la planificación de la flota es medir la ocupación de los aviones y la frecuencia por ruta con distintos calendarios.

## Autoría y licencia

© 2026 Andrei David Moldovan.

Puedes descargar, estudiar y ejecutar Planit en local para aprender, evaluar el proyecto o revisar mi trabajo en un proceso de selección. La redistribución, la explotación comercial y la creación de obras derivadas requieren autorización previa por escrito, con las excepciones indicadas en la [licencia de uso](LICENSE).

Las dependencias, imágenes y demás recursos de terceros conservan sus propias licencias.
