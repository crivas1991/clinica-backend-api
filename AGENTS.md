# AGENTS.md — clinica-backend-api

Reglas para cualquier agente de IA (Claude Code, Copilot, Cursor…) o persona que trabaje en este repositorio. **Son obligatorias.** Si una tarea pide algo que las rompe, detente y pregunta antes de seguir.

## Contexto

- **Qué es:** API REST de la app interna de una clínica: pacientes, asignaciones a salas, citas, procedimientos, inventario de insumos, reportes (PDF/Excel) y catálogos.
- **Quién la usa:** solo el frontend `clinica-frontend`, **desde su servidor** (Next.js). El navegador **nunca** llama a esta API directamente.
- **Diseño completo** (modelo de datos, endpoints, roles, decisiones): `../../Documentación/Propuesta-Clinica.md`. Léelo antes de crear tablas o endpoints.
- **Usuarios:** personal interno, máximo ~10 usuarios simultáneos. Se manejan **datos de salud**: trátalos como datos sensibles.

## Stack

| Pieza | Versión / paquete |
|---|---|
| Lenguaje | PHP 8.4 (**solo en Docker**, no se instala en la máquina) |
| Framework | Laravel 12 (o la última estable) |
| Base de datos | PostgreSQL 18 |
| Autenticación | Laravel Sanctum (tokens) |
| Roles y permisos | spatie/laravel-permission (`admin`, `recepcion`, `medico`) |
| PDF / Excel | barryvdh/laravel-dompdf / maatwebsite/excel |
| Documentación API | L5-Swagger (**solo en desarrollo**) |
| Pruebas / formato | **Pest** / Laravel Pint |

Comandos: siempre a través de Docker (`docker compose exec api php artisan …`, `docker compose run --rm composer …`). No asumas que hay PHP o Composer en la máquina.

## Convenciones

- **Todo el código en inglés y con las convenciones de Laravel:**
  - Tablas en plural `snake_case` (`patients`, `room_assignments`); modelos en singular `PascalCase` (`Patient`, `RoomAssignment`).
  - Columnas en `snake_case`; llaves foráneas `{modelo_singular}_id` (`patient_id`); pivotes en singular y orden alfabético (`branch_doctor`).
  - Controladores `PatientController`, Form Requests `StorePatientRequest` / `UpdatePatientRequest`, Policies `PatientPolicy`, Resources `PatientResource`, seeders `PatientSeeder`.
  - Rutas REST en plural y `kebab-case`: `/api/v1/patients`, `/api/v1/room-assignments`. Llaves del JSON en `snake_case`.
  - Variables, métodos y comentarios en inglés.
- **Glosario obligatorio:** la traducción de cada término del negocio está en la sección *Glosario de nombres* de la propuesta. No inventes otra traducción; si falta un término, pregunta.
- **Excepción: los estados van en español** (decisión del usuario), como valores `snake_case` sin tildes: `pendiente`, `en_espera`, `iniciada`, `completado`, `cancelado`, `no_asistio` (solo citas). Definirlos como **Enums de PHP** respaldados por string (`enum RoomAssignmentStatus: string { case EnEspera = 'en_espera'; … }`), nunca como strings sueltos.
- **Lo que ve el usuario va en español:** mensajes de validación y errores (`lang/es`, `APP_LOCALE=es`), PDF y Excel. Zona horaria `America/El_Salvador`; moneda USD.
- Rutas bajo `/api/v1`. Respuestas JSON; errores con el formato de Laravel `{ "message": "...", "errors": { ... } }`.
- Validación **siempre** con Form Requests. Autorización **siempre** con Policies o permisos de spatie.
- Catálogos: no se borran, se desactivan (`is_active = false`). Pacientes: borrado lógico (`SoftDeletes`).
- Operaciones con varias tablas (registro de paciente, asignación a sala, movimiento de inventario) **dentro de una transacción**.
- Seeders idempotentes (`upsert` / `updateOrCreate`). Datos de ejemplo solo en desarrollo.

---

## 🔒 Reglas de seguridad (obligatorias)

### 1. Login sólido

- Autenticación con **Sanctum tokens** que **expiran** (`config/sanctum.php` → `expiration`, ej. 480 min = una jornada). Nada de tokens eternos.
- `POST /auth/logout` **revoca** el token actual. Cambiar la contraseña o desactivar al usuario **revoca todos** sus tokens.
- Mensaje de error **genérico**: siempre `Credenciales incorrectas`, sin decir si el correo existe o no.
- Un usuario con `is_active = false` no puede iniciar sesión.
- Política de contraseñas con `Illuminate\Validation\Rules\Password`: mínimo 10 caracteres, letras y números.
- Registrar en la bitácora los inicios de sesión exitosos y fallidos (sin guardar la contraseña escrita).
- **No hay registro público de usuarios**: solo un `admin` crea usuarios.
- **No hay recuperación de contraseña** (decisión del usuario): no crear rutas de *forgot/reset password* ni enviar correos. Si alguien olvida su contraseña, un `admin` le asigna una nueva desde la pantalla de usuarios; eso **revoca todos sus tokens** y obliga a cambiarla en el siguiente inicio de sesión (`must_change_password`).
- Cada endpoint protegido usa `auth:sanctum` **y** su Policy/permiso. Un médico solo ve lo suyo; recepción solo su sucursal (ver matriz de roles en la propuesta).

### 2. Ningún token ni clave en el código

- Todo secreto va en `.env`: `APP_KEY`, contraseñas de la base de datos, credenciales SMTP, etc. **`.env` nunca se sube a git.**
- `.env.example` solo lleva **nombres de variables y valores ficticios** (`DB_PASSWORD=cambiar`).
- Prohibido escribir claves, tokens o contraseñas en código, pruebas, seeders, comentarios, documentación o mensajes de commit. El usuario administrador inicial toma su contraseña de una variable de entorno (`ADMIN_PASSWORD`).
- Nunca devolver ni registrar en logs: contraseñas, tokens, `APP_KEY`, cabeceras `Authorization`. Usa `$hidden` en los modelos y `#[\SensitiveParameter]` en funciones que reciben secretos.
- Si encuentras un secreto en el repositorio o en el historial: **detente y avisa**; hay que rotarlo, no solo borrarlo.
- Activar en GitHub *Secret scanning* y *Push protection*.

### 3. Solo HTTPS

- En producción la app solo se sirve por HTTPS (Caddy con Let's Encrypt delante). HTTP redirige a HTTPS.
- `APP_URL=https://...` y `URL::forceScheme('https')` cuando `app()->isProduction()`.
- Configurar `TrustProxies` **solo** para el proxy propio (red interna de Docker), no `*`.
- Cabecera HSTS (ver regla 7).
- La conexión a PostgreSQL gestionado (cuando se use) va con `DB_SSLMODE=require`.

### 4. Contraseñas con hash

- Siempre con `Hash::make()` (bcrypt o argon2id) y el cast `'password' => 'hashed'` en `User`.
- Nunca guardar contraseñas en texto plano ni cifrado reversible. Nunca compararlas con `==`: usar `Hash::check()` / `Auth::attempt()`.
- El campo `password` nunca sale en una respuesta JSON.

### 5. Limitar peticiones (rate limiting)

Definidos en `AppServiceProvider` con `RateLimiter::for()`:

| Limitador | Límite | Clave |
|---|---|---|
| `login` | 5 por minuto | correo + IP del cliente |
| `api` | 60 por minuto | usuario autenticado |
| `reportes` | 10 por minuto | usuario autenticado |

- Al superar el límite: `429 Too Many Requests`.
- Como todas las peticiones llegan desde el servidor de Next.js, la **IP real del cliente** viene en `X-Forwarded-For`; solo se confía en ella porque `TrustProxies` acepta únicamente al contenedor del frontend.

### 6. Sin modo depuración en producción

- Producción: `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`.
- Los errores devuelven mensajes genéricos; **nunca** stack traces, SQL ni rutas de archivos.
- Telescope, Debugbar y similares solo en `require-dev` y nunca registrados en producción. Swagger (`/api/documentation`) **deshabilitado en producción**.
- En PHP: `expose_php=Off`, `display_errors=Off`. Nunca `phpinfo()`, `dd()` ni `dump()` en código que se sube.

### 6b. Protección contra XSS

**XSS (Cross-Site Scripting)**: un atacante guarda texto con código (ej. `<script>…</script>` en el nombre de un paciente) y ese código se ejecuta en el navegador de otro usuario cuando la app muestra el dato, pudiendo robar su sesión o actuar en su nombre.

En esta API:
- Las respuestas son **solo JSON** (`Content-Type: application/json`), nunca HTML armado con datos del usuario.
- En vistas Blade (PDF del reporte): **siempre `{{ $variable }}`** (escapa el HTML). **Prohibido `{!! !!}`** con datos que vengan de usuarios o de la base de datos.
- Validar formato y longitud de cada campo en los Form Requests (`max:150`, `regex`, `email`, etc.).
- Se escapa **al mostrar**, no se "limpia" al guardar: el dato se guarda tal cual lo escribieron.

### 7. Cabeceras de seguridad

Middleware global `SecurityHeaders` que agrega:

| Cabecera | Valor |
|---|---|
| `Strict-Transport-Security` | `max-age=31536000; includeSubDomains` (solo en producción) |
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` |
| `Referrer-Policy` | `no-referrer` |
| `Content-Security-Policy` | `default-src 'none'; frame-ancestors 'none'` (es una API, no sirve páginas) |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=()` |

Además, quitar `X-Powered-By` y la versión del servidor (`server_tokens off` en Nginx).

**CORS:** el navegador no llama a la API, así que CORS queda **cerrado** (sin `*`). Si algún día se abre, solo al dominio exacto del frontend.

### 8. Archivos subidos

Hoy **no hay subida de archivos** en el alcance. Si se agrega (ej. logo de la clínica, documentos del paciente):
- Lista blanca de tipos validada por **contenido real** (`mimetypes:` + `finfo`), no por la extensión.
- Tamaño máximo explícito (ej. `max:2048` KB).
- Prohibidos: `.php`, `.phtml`, `.html`, `.svg`, `.js`, ejecutables y archivos comprimidos.
- Guardar con **nombre aleatorio** (UUID) en `storage/app/private`, **nunca** en `public/`.
- Servir el archivo a través de un endpoint que verifica permisos, con `Content-Disposition: attachment` cuando aplique.
- Imágenes: volver a codificarlas (eso elimina contenido oculto).

### 9. Sin paquetes con vulnerabilidades

- Antes de agregar un paquete: comprobar que está mantenido, es conocido y realmente hace falta. Pregunta antes de agregar uno nuevo.
- Ejecutar **`composer audit`** después de instalar o actualizar; si reporta vulnerabilidades, no continuar hasta resolverlas.
- `composer.lock` **siempre** se sube a git. En producción: `composer install --no-dev --optimize-autoloader`.
- Imágenes Docker oficiales y con versión fija (`php:8.4-fpm-alpine`, `postgres:18-alpine`), nunca `latest`.
- Activar Dependabot en GitHub.

### 10. Git: nada de commits sin confirmación

- **Nunca** hacer `git commit`, `git push`, crear ramas remotas ni abrir PRs sin que el usuario lo **confirme explícitamente** en ese momento.
- Antes de proponer un commit: mostrar la lista de archivos, un resumen de los cambios y el mensaje propuesto (Conventional Commits: `feat:`, `fix:`, `docs:`…).
- Revisar antes de cada commit que no vaya ningún `.env`, llave, dump de base de datos ni archivo con datos de pacientes.
- Nunca `--force`, `--no-verify` ni reescribir historial sin autorización.

---

## Otras reglas de seguridad

- **SQL injection:** solo Eloquent o Query Builder con *bindings*. Prohibido concatenar entradas del usuario en `DB::raw()`, `whereRaw()` u `orderByRaw()`; los ordenamientos dinámicos usan una lista blanca de columnas.
- **Asignación masiva:** `$fillable` explícito en cada modelo; nunca `$guarded = []`.
- **IDOR:** nunca confiar en un `id` que manda el cliente sin verificar con la Policy que el usuario puede verlo o modificarlo.
- **Datos personales en logs:** no registrar nombres, documentos, teléfonos ni diagnósticos de pacientes en los logs de la aplicación. La bitácora de auditoría es la única excepción y es solo para administradores.
- **Base de datos:** el puerto de PostgreSQL no se expone fuera de Docker en producción. La app usa un usuario de base de datos con permisos limitados, no el superusuario.

## Antes de dar una tarea por terminada

- [ ] `php artisan test` (Pest) pasa.
- [ ] `./vendor/bin/pint --test` sin errores.
- [ ] `composer audit` sin vulnerabilidades.
- [ ] Cada endpoint nuevo tiene Form Request, Policy/permiso, rate limit y prueba (incluida una prueba de acceso denegado).
- [ ] Ningún secreto, `dd()` ni `dump()` en el diff.
- [ ] Si cambió el modelo de datos o un endpoint, se actualizó `Documentación/Propuesta-Clinica.md` (o se avisó al usuario).
