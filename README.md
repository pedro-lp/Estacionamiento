# Estacionamiento

> Sitio en línea: https://estacionamiento.pedrodev.uk

Sistema web en PHP para administrar estacionamientos por cliente.

El proyecto permite registrar usuarios, vehiculos, cajones, resguardos, reservaciones, pagos, reportes, graficas, bitacora y generacion de PDFs. La version actual separa la informacion por cliente para que un cliente no vea datos de otro, salvo usuarios con rol de administrador general.

## Stack

- PHP
- MySQL
- Bootstrap 5.3 y Chart.js 4 locales (`public/assets/vendor`, sin CDN)
- FPDF (`setasign/fpdf`) por Composer para reportes PDF
- Chat de ayuda propio sobre MySQL (sin servicios de terceros)

## Modulos Principales

- Login (sin registro publico: las cuentas las crea un administrador).
- Administracion de clientes.
- Administracion de usuarios por rol, cliente y horario.
- Registro y edicion de vehiculos.
- Control de cajones disponibles, ocupados y reservados.
- Resguardo y reserva de vehiculos.
- Calculo de pagos.
- Reportes, graficas y PDFs.
- Bitacora de acciones por usuario.

## Configuracion

Instala dependencias con `composer install` (vendor/ no se versiona). El servidor web debe apuntar a `public/`; ver `docs/nginx.conf.example` y `docs/DESPLIEGUE.md`.

La conexion a MySQL ya no debe editarse directo en `conexion.php`. Usa variables de entorno:

```bash
DB_HOST=localhost
DB_NAME=estacionamiento_dev
DB_USER=estacionamiento_user
DB_PASSWORD=tu-clave
```

Para desarrollo local tambien puedes crear `config.local.php` tomando como base `config.local.example.php`. Ese archivo esta ignorado por Git.

Para el chat de ayuda agrega `APP_SECRET` (cadena aleatoria de 32 caracteres o mas) en `config.local.php` o como variable de entorno. Se usa para guardar las IP solo como HMAC. Ejecuta tambien `database/migrations/2026_12_12_chat_ayuda.sql` (respaldo antes).

El cliente final abre `ayuda.php?c=<slug del cliente>` (sin login); el personal con permiso `chat.atender` responde desde `chat/index.php`.

## Base de Datos

Para una instalacion nueva:

```bash
mysql -u estacionamiento_user -p estacionamiento_dev < database.sql
```

Para una base existente, primero respalda la base y despues ejecuta:

```bash
mysql -u estacionamiento_user -p estacionamiento_dev < migrations/2026_05_10_multi_cliente_seguridad.sql
mysql -u estacionamiento_user -p estacionamiento_dev < database/migrations/2026_12_12_chat_ayuda.sql
mysql -u estacionamiento_user -p estacionamiento_dev < database/migrations/2026_12_12_password_255.sql
```

El esquema incluye `clientes`, permisos dinamicos, horarios por usuario, aislamiento por `cliente_id` y `bitacora`.

## Archivos Relevantes

- `database.sql`: esquema inicial de base de datos.
- `migrations/2026_05_10_multi_cliente_seguridad.sql`: migracion desde una base anterior.
- `conexion.php`: conexion principal a MySQL y helpers de seguridad.
- `public/index.php`: vista principal de cajones (todas las paginas estan en `public/`).
- `public/clientes.php`: alta y estado de clientes.
- `public/bitacora.php`: acciones realizadas por usuarios.
- `public/pagar.php` y `public/pagaradd.php`: flujo de cobro.
- `public/generarpdf.php`, `public/pdfresguardo.php`, `public/reservarpdf.php`: reportes PDF (exigen permiso).
- `public/ayuda.php`, `public/ayuda/api.php`, `public/chat/`, `chat_lib.php`: chat de ayuda sin login y bandeja del personal.
- `database/migrations/`: migraciones nuevas; `database/scripts/`: creacion de base/usuario y respaldo.
- `bin/migrar_passwords.php` y `bin/purgar_chat.php`: scripts de linea de comandos (simulacro por defecto).
- `docs/DESPLIEGUE.md` y `docs/nginx.conf.example`: despliegue.

## Nota de Mantenimiento

Antes de rentarlo en produccion, revisa certificados HTTPS, respaldos automaticos, rotacion de contrasenas y politicas de retencion de bitacora.
