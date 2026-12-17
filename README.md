# clinica-backend-api

API REST (Laravel + PostgreSQL) de la app interna de la clínica: pacientes, asignaciones a salas, citas, procedimientos, inventario de insumos, reportes y catálogos.

## Documentación

| Documento | Contenido |
|---|---|
| [`AGENTS.md`](AGENTS.md) | Reglas obligatorias (seguridad, convenciones, git) para personas y agentes de IA |
| `clinica-infra` (repo hermano) | Docker Compose de producción, Caddy y respaldos |
| `../../Documentación/Propuesta-Clinica.md` | Diseño completo: modelo de datos, glosario de nombres, endpoints, roles, despliegue y decisiones |

## Stack

PHP 8.4 (en Docker) · Laravel 13 · PostgreSQL 18 · Sanctum · spatie/laravel-permission · Pest

## Requisitos

- Docker Desktop con Docker Compose v2. **PHP y Composer no se instalan en la máquina**: corren en contenedores.
- PostgreSQL 18, de una de estas dos formas:
  - **a) Instalado en tu máquina** (opción por defecto). La API, desde Docker, lo alcanza en `host.docker.internal`.
  - **b) En Docker**: no necesitas instalar nada; se activa con el perfil `db`.

## Puesta en marcha (desarrollo)

```bash
# 1. Variables de entorno (nunca se suben a git)
cp .env.example .env
#    Cambia DB_PASSWORD y ADMIN_PASSWORD por valores propios.
```

**2a. PostgreSQL instalado en tu máquina** (pgAdmin o `psql` como superusuario `postgres`):

```sql
CREATE ROLE clinica LOGIN PASSWORD '<la DB_PASSWORD de tu .env>';
CREATE DATABASE clinica      OWNER clinica ENCODING 'UTF8' TEMPLATE template0;
CREATE DATABASE clinica_test OWNER clinica ENCODING 'UTF8' TEMPLATE template0;
```

En `.env`: `DB_HOST=host.docker.internal` y `DB_PORT` = el puerto de tu PostgreSQL (por defecto 5432).

**2b. PostgreSQL en Docker**: en `.env` descomenta `COMPOSE_PROFILES=db` y usa `DB_HOST=db`, `DB_PORT=5432`. La base y `clinica_test` se crean solas la primera vez; desde tu máquina queda en `127.0.0.1:5440` (`DB_FORWARD_PORT`).

```bash
# 3. Construir la imagen e instalar dependencias
docker compose build
docker compose run --rm api composer install
docker compose run --rm api php artisan key:generate

# 4. Levantar la API (y PostgreSQL si usas la opción b)
docker compose up -d

# 5. Tablas, roles, administrador inicial, departamentos y distritos
docker compose exec api php artisan migrate --seed
```

- API: http://localhost:8010 (solo accesible desde tu máquina; puerto `API_PORT`).
- El administrador inicial usa `ADMIN_EMAIL` / `ADMIN_PASSWORD` del `.env` y **debe cambiar la contraseña** al primer inicio de sesión.
- Las pruebas usan siempre la base `clinica_test` (nunca la de desarrollo; `tests/TestCase.php` lo impide).
- **`vendor/` vive en un volumen de Docker**, no en tu carpeta: en Windows, leerlo desde la carpeta compartida hacía que cada petición tardara 5–10 s. Por eso las dependencias se instalan siempre con `docker compose run --rm api composer install` (o `docker compose exec api composer install`). La carpeta `vendor/` que veas en Windows puede estar desactualizada; la API no la usa.
- `LOG_FILE_PERMISSION=0666` (solo desarrollo): los comandos `artisan` corren como root y la API como `www-data`; así ambos pueden escribir los logs.

## Comandos frecuentes

| Qué | Comando |
|---|---|
| Pruebas (Pest, base `clinica_test`) | `docker compose exec api php artisan test` |
| Formato del código | `docker compose exec api ./vendor/bin/pint` |
| Vulnerabilidades en dependencias | `docker compose exec api composer audit` |
| Rutas | `docker compose exec api php artisan route:list` |
| Rehacer la base desde cero | `docker compose exec api php artisan migrate:fresh --seed` |

## Endpoints disponibles (fase 0)

| Método | Ruta | Descripción |
|---|---|---|
| `POST` | `/api/v1/auth/login` | Inicia sesión (5 intentos por minuto). Devuelve el token, su vencimiento y el usuario |
| `GET` | `/api/v1/auth/me` | Usuario autenticado, roles y permisos |
| `POST` | `/api/v1/auth/logout` | Revoca el token actual |
| `PUT` | `/api/v1/auth/password` | Cambia la contraseña y cierra las demás sesiones |
| `GET` | `/up` | Health check |

No hay registro público ni recuperación de contraseña: un administrador crea los usuarios y restablece contraseñas.

## Despliegue

Oracle Cloud *Always Free* (una VM con Docker Compose + Caddy para HTTPS). Más adelante, DigitalOcean con PostgreSQL administrado. La imagen de producción se construye con el *target* `prod` del `Dockerfile`; la orquestación vive en `clinica-infra`.
