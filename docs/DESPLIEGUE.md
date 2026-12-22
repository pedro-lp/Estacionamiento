# Despliegue directo a produccion

No hay datos en produccion que proteger, pero igual se hace respaldo antes de migrar. Sin GitHub Actions: se despliega a mano.
Todo lo de este documento lo ejecuta Pedro en el servidor; el repositorio no se conecta a ningun servidor.

## Estructura

- `public/`: unica carpeta que ve el navegador (paginas, `assets/`, `img/`, `chat/`, `ayuda/`).
- Fuera de la web: `conexion.php`, `chat_lib.php`, `config.local.php`, `database.sql`, `migrations/`, `database/`, `bin/`, `vendor/`, `composer.*`.
- `respaldos/AAAA/MM/DD/`: respaldos (ignorados por git, salvo su README).

## Pasos

1. Respaldo (si la base ya existe):
   `DB_NAME=... DB_USER=... DB_PASSWORD=... ./database/scripts/02_respaldo.sh`
2. Codigo: `git pull` en el servidor y `composer install --no-dev --optimize-autoloader` (vendor/ no esta en git).
3. Configuracion: copia `config.local.example.php` a `config.local.php` (permisos 600) con los datos reales y un `APP_SECRET`
   largo y aleatorio: `php -r 'echo bin2hex(random_bytes(32));'`. Tambien se puede usar variables de entorno (`DB_*`, `APP_SECRET`).
4. Base nueva: edita el marcador de contrasena en `database/scripts/01_crear_base_y_usuario.sql` (sin guardar el valor en git) y ejecutalo
   con la cuenta administradora; luego carga `database.sql` y las migraciones de `database/migrations/` en orden de fecha.
   Base existente: ejecuta `migrations/2026_05_10_multi_cliente_seguridad.sql` si aun no se aplico y las de `database/migrations/`.
5. Contrasenas: `php bin/migrar_passwords.php` (simulacro; muestra conteos) y despues `php bin/migrar_passwords.php --aplicar`.
   Se detiene si `usuarios.password` mide menos de 255 (primero la migracion `2026_12_12_password_255.sql`).
6. nginx: toma `docs/nginx.conf.example`, ajustalo (dominio, certificado, socket de PHP-FPM) y recarga nginx. El root debe ser `public/`.
7. Verificacion minima: `https://<dominio>/conexion.php`, `/config.local.php`, `/database.sql` y `/vendor/autoload.php` deben dar 404.

## Primer administrador

`database.sql` crea el usuario `admin` (rol Administrador General) con una contrasena inicial conocida: cambiala antes de abrir el sitio.
Genera el hash y actualiza la fila:

```bash
php -r 'echo password_hash(trim(fgets(STDIN)), PASSWORD_DEFAULT), "\n";'   # escribe la clave nueva y Enter
```

```sql
UPDATE usuarios SET password = '<HASH_GENERADO>' WHERE Usuario = 'admin';
```

Ya no hay registro publico: el administrador general crea clientes, y el administrador de cada cliente crea las cuentas de su personal
desde `adminUsu.php`. Una cuenta sin rol valido recibe el rol activo con menos permisos.

## Chat de ayuda

- El cliente final abre `https://<dominio>/ayuda.php?c=<slug del cliente>` (solo clientes activos). Sin login; cookie `ayuda_<id>` HttpOnly, 30 dias.
- El personal con permiso `chat.atender` (Administrador General, Cajero y Administrador Cliente por omision) atiende en `/chat/`.
  El administrador general ve los chats de cualquier cliente con el selector, solo en lectura.
- Privacidad: nombre opcional, sin correo, IP guardada solo como HMAC (necesita `APP_SECRET`), aviso visible en la pagina.
- Retencion: `php bin/purgar_chat.php` (simulacro) y `php bin/purgar_chat.php --aplicar` cierran las inactivas (30 dias) y borran las de mas de 90 dias.
  Programa el `--aplicar` una vez al dia en cron cuando hayas revisado el simulacro.
- Si la aplicacion vive en un subdirectorio, la cookie usa la ruta de `ayuda/api.php`; en un dominio propio la ruta es `/ayuda`.

## Pendiente conocido

`public/resguardar.php` guarda la foto subida en `public/img/` con el nombre original. nginx ya impide ejecutar PHP en `img/`
(ver el ejemplo), pero conviene validar la extension y el tipo de imagen en una tarea aparte.

## Seguridad (revision 13-dic-2026)

- Migracion nueva `database/migrations/2026_12_13_login_intentos.sql` (tabla `login_intentos`): ejecutala con respaldo previo. Sin ella el login sigue
  funcionando pero sin limite de intentos (queda un aviso en el log). Bloqueo: 5 fallos en 15 minutos por IP + usuario; la IP se guarda solo como HMAC
  con `APP_SECRET` (si no esta configurado, el limite se desactiva y se registra en el log).
- Fotos de resguardos: ahora se guardan en `storage/fotos/<cliente_id>/` (fuera de `public/`, 0750/0640) y se sirven con `public/foto.php`
  (sesion + permiso `resguardos.cobrar` + cliente del resguardo). `storage/` esta en `.gitignore`; el usuario de PHP-FPM debe poder escribir en la raiz del
  proyecto (o crea `storage/fotos` con ese dueno). Las fotos viejas (`img/...` en `resguardo.foto`) siguen en `public/img/` y `foto.php` las sirve igual;
  nginx puede dejar de exponer `public/img/` salvo `logo.png` y `carro.png`. Respalda `storage/` junto con la base.
- Sesion: cookie con prefijo `__Host-` cuando hay HTTPS, expira a los 30 minutos de inactividad, y los permisos/rol/cliente se recargan de la base en cada
  pagina protegida (una cuenta desactivada pierde acceso en la siguiente peticion).
- Cabeceras enviadas desde PHP: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`.

### CSP pendiente (no aplicada)

Una `Content-Security-Policy` estricta (`script-src 'self'`) romperia hoy estas paginas; habria que mover a archivos `.js` en `public/assets/`:

- `graficas.php` y `reporteGraf.php`: bloque `<script>` en linea que construye las graficas de Chart.js (pasar los datos con atributos `data-*` o un JSON).
- `resguardar.php`, `resguardarRes.php`: `<script>` que muestra el formulario tras verificar placas, y los `window.open('pdf...')` / `window.location` que imprime PHP.
- `pagar.php`, `pagaradd.php`: `window.location` y `window.open` impresos desde PHP (reemplazar por `header("Location: ...")` y un enlace al PDF).
- `login.php`, `entrar.php`: `alert()` en linea (mostrar el error con un `div` en la pagina).
- Atributos `style="..."` en varias paginas (permitirlos con `style-src 'self' 'unsafe-inline'` mientras tanto).
- Mapa del terreno (fase 3): migracion `database/migrations/2027_02_mapa_terreno.sql` (reverso `_down.sql`). Las imagenes se guardan en
  `storage/terrenos/<cliente_id>/` (0750/0640, fuera de `public/`) y se sirven con `public/terreno.php` (sesion + permiso `cajones.ver` + cliente activo).
  El editor es `public/mapa.php` (permiso `cajones.editar`). Respalda `storage/` junto con la base. Pruebas: `DB_SOCKET=... DB_NAME=est_mapa php tests/mapa_test.php`.
