# clinica-backend-api

API REST (Laravel + PostgreSQL) de la app interna de la clínica: pacientes, asignaciones a salas, citas, procedimientos, inventario de insumos, reportes y catálogos.

> Estado: **fase 0 pendiente**. El repositorio solo contiene documentación y reglas; el proyecto Laravel aún no se ha generado.

## Documentación

| Documento | Contenido |
|---|---|
| [`AGENTS.md`](AGENTS.md) | Reglas obligatorias (seguridad, convenciones, git) para personas y agentes de IA |
| `clinica-infra` (repo hermano) | Docker Compose de producción, Caddy y respaldos |
| `../../Documentación/Propuesta-Clinica.md` | Diseño completo: modelo de datos, endpoints, roles, despliegue y decisiones |
| `../../Documentación/seeders/` | Migración y seeders ya preparados de departamentos (14) y distritos (262) |

## Stack

PHP 8.4 (en Docker) · Laravel 12 · PostgreSQL 18 · Sanctum · spatie/laravel-permission · dompdf · maatwebsite/excel

## Requisitos

- Docker Desktop con Docker Compose v2. **PHP y Composer no se instalan en la máquina**: corren en contenedores.

## Puesta en marcha

Se completará en la fase 0 (Docker Compose, `.env.example`, migraciones y seeders).

## Despliegue

Oracle Cloud *Always Free* (una VM con Docker Compose + Caddy para HTTPS). Más adelante, DigitalOcean con PostgreSQL administrado. Detalle en la sección 9 de la propuesta.
