# api

<<< PENDIENTE >>> Descripción del proyecto en una línea.

> Las reglas personales viven en `~/.claude/CLAUDE.md` (Claude Code) y en las
> User Rules de Cursor. Este archivo solo contiene lo **específico de este repo**
> más el perfil aplicado: **work-laravel**.

## Stack

- Stack detectado: laravel
- <<< PENDIENTE >>> versiones exactas (lenguaje, framework, BD)

## Estructura

- <<< PENDIENTE >>> describir módulos / carpetas principales

## Comandos

- Build: `composer install`
- Tests: `php artisan test`
- Run local: `php artisan serve`
- <<< PENDIENTE >>> otros comandos críticos (migraciones, scripts, etc.)

## Decisiones de arquitectura / didácticas

<<< PENDIENTE >>> Las decisiones no obvias propias de este proyecto.

## Glosario del dominio

<<< PENDIENTE >>>
- **Término1**: qué significa
- **Término2**: qué significa

---

## Perfil: work-laravel (trabajo, PHP/Laravel)

### Stack

- PHP 8.2+, Laravel 10/11.
- Composer para dependencias y autoload (PSR-4).
- MySQL/PostgreSQL como default salvo que el proyecto indique otra cosa.

### PHP

- `declare(strict_types=1);` en archivos nuevos.
- Tipar siempre parámetros y retornos (incluye `?Type`, union types, `void`).
- **PSR-12** para estilo. Usar el formateador ya configurado en el repo (Pint, PHP-CS-Fixer) antes de commitear.
- No usar `array` genérico para DTOs cuando se puede tipar con una clase o `readonly` DTO.
- No silenciar errores con `@` ni `catch (\Throwable $e) {}` vacío.

### Laravel — convenciones

- Eloquent para el 90% de los casos; Query Builder crudo solo cuando Eloquent no alcanza (y comentar por qué).
- **Form Requests** para validación de input en controllers, no validar inline con `$request->validate()` salvo casos triviales de un solo campo.
- **Resources** (`JsonResource`) para dar forma a las respuestas JSON — nunca devolver el modelo Eloquent crudo en una API.
- **Policies** para autorización, no `if ($user->role === 'admin')` disperso en controllers.
- Lógica de negocio en **Actions/Services**, no en el controller ni en el modelo (evitar "fat models" y "fat controllers" por igual).
- **Jobs/Queues** para trabajo que no debe bloquear el request (emails, exports, integraciones externas).
- **Events/Listeners** cuando una acción dispara efectos secundarios desacoplados; no encadenar todo dentro de un solo método.

### Eloquent / Base de datos

- **Cuidado con N+1**: usar `with()`/`load()` explícito. Si el repo tiene `Model::preventLazyLoading()` activado en local/testing, no desactivarlo.
- Migraciones son **append-only**: nunca editar una migración ya aplicada/mergeada; crear una nueva.
- Nombres de tablas en `snake_case` plural, columnas `snake_case`.
- `$fillable` explícito en modelos (no `$guarded = []` salvo justificación).
- Transacciones (`DB::transaction()`) para operaciones multi-tabla que deben ser atómicas.
- Prepared statements siempre (Eloquent/Query Builder ya lo hacen) — **nunca** `DB::raw()` con datos interpolados sin bind.

### Validación y seguridad

- Validar en Form Request, nunca confiar en validación del frontend.
- `$request->validated()` para leer input, no `$request->all()` directo hacia `create()`/`update()` (mass assignment).
- CSRF: Laravel lo maneja por default en rutas web; no desactivarlo sin justificar.
- Contraseñas: hashing con `Hash::make()` (bcrypt/argon2 según config), nunca custom.
- Sanctum/Passport según lo que ya use el proyecto — no mezclar ambos sin razón.

### Tests

- Pest o PHPUnit — seguir el que ya esté en el repo, no migrar sin acuerdo.
- Feature tests para endpoints (HTTP + DB), Unit tests para lógica aislada (Actions/Services).
- `RefreshDatabase` o `DatabaseTransactions` en tests que tocan BD — nunca dejar datos entre tests.
- Factories para generar datos de prueba, no inserts manuales repetidos.
- Mínimo: happy path + 1 caso de error (validación fallida, no autorizado, no encontrado) por endpoint.

### API

- Versionado de rutas si el proyecto expone API externa (`/api/v1/...`).
- Respuestas de error consistentes (usar el `Handler`/`renderable` de excepciones, no `try/catch` disperso devolviendo formatos distintos).
- Rate limiting (`throttle` middleware) en endpoints públicos o de autenticación.

### <<< PENDIENTE >>> Específico de Beesion / cliente

- Estándar de versión PHP/Laravel exacto de la organización, si aplica.
- Convención de nombres de paquetes/namespaces internos.
- Repositorio Composer privado (si existe), similar al Nexus de Blazepath.
- Patrones obligatorios de logging/observabilidad para servicios PHP.
