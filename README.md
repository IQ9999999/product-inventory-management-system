# Product Inventory Management System

A REST API for managing **products, categories, and suppliers**, built on **Laravel 11.x**
with **Laravel Sanctum** token authentication, **MySQL 8**, and **Redis** (cache + rate
limiter). It supports full product CRUD with filtering, pagination, soft deletes, response
caching, rate limiting, and OpenAPI/Swagger documentation.

The entire stack runs in **Docker** as a production-style build: application code and PHP
dependencies are baked into the image, and the container prepares itself on startup
(migrations, docs, caches). The host does **not** need PHP, MySQL, or Redis installed.

## Prerequisites

| Tool           | Version | Notes                                              |
| -------------- | ------- | -------------------------------------------------- |
| Docker Engine  | 24+     | Includes the `docker compose` v2 plugin            |
| Docker Compose | v2      | Invoked as `docker compose` (not `docker-compose`) |

> **No native PHP, MySQL, or Redis is required or used.** Everything runs inside Docker.

### Container stack

| Service | Image / build              | Purpose                                                           | Host port |
| ------- | -------------------------- | ----------------------------------------------------------------- | --------- |
| `app`   | `Dockerfile` (multi-stage) | PHP 8.3 / php-fpm; code + `vendor/` baked in; runs the entrypoint | —         |
| `web`   | `docker/nginx/Dockerfile`  | nginx; serves baked `public/`, proxies PHP to `app:9000`          | **8080**  |
| `mysql` | `mysql:8.0`                | Application database (internal network only)                      | —         |
| `redis` | `redis:alpine`             | Cache + rate-limiter store, password-protected (internal only)    | —         |

Notes on the production build:

- There is **no bind mount**. The image is self-contained: a `composer:2` stage installs
  production dependencies (`--no-dev --optimize-autoloader`), and the runtime stage copies
  the application plus that `vendor/`. Code changes require an image rebuild.
- The `app` entrypoint (`docker/app/entrypoint.sh`) waits for MySQL, runs `migrate --force`,
  generates the OpenAPI docs, and caches config/routes/views before php-fpm starts.
- `mysql` and `redis` ports are **not published** — they are reachable only inside the
  Docker network.

## Quick Start

```bash
# 1. Create the environment file (ships with working defaults)
cp .env.example .env

# 2. Build the images and start everything
docker compose up -d --build
```

That's it. The `app` container runs migrations, generates the API docs, and warms the
caches automatically on startup. The API is reachable at **http://localhost:8080** once the
`app` container finishes its boot sequence (watch it with `docker compose logs -f app` —
it prints `[entrypoint] Application ready.`).

> The shipped `.env.example` contains a pre-generated `APP_KEY` and a default
> `REDIS_PASSWORD` so the stack runs out of the box. **Replace both with your own values
> before any real deployment** (see [Environment Configuration](#environment-configuration)).

### Load sample data (optional)

Production startup applies the schema but does **not** seed sample data. To create sample
categories, suppliers, products, and a test user, run the seeder once:

```bash
docker compose exec app php artisan db:seed --force
```

This creates a test user:

| Field    | Value              |
| -------- | ------------------ |
| email    | `test@example.com` |
| password | `password`         |

## Environment Configuration

Configuration lives in `.env` (copied from `.env.example`). Values are injected into the
`app` container via Docker Compose `env_file`, so `.env` is **not** baked into the image.
Connection hosts use the Docker service names (`mysql`, `redis`), not `localhost`.

> **After editing `.env`, recreate the containers** so the new values are picked up and the
> config cache is rebuilt: `docker compose up -d` (add `--force-recreate` if needed).

Two values are special and are the most common cause of a broken first run:

- **`APP_KEY`** must be a base64-encoded 32-byte key (AES-256). It cannot be an arbitrary
  string — a wrong-length value causes `Unsupported cipher or incorrect key length` and a
  500 on session/web routes. Generate one with:

    ```bash
    echo "base64:$(openssl rand -base64 32)"
    # or, inside the container: docker compose exec app php artisan key:generate --show
    ```

- **`REDIS_PASSWORD`** must be a real string and must match on both sides. Do **not** use the
  literal word `null`: Docker Compose would start Redis requiring the password `"null"`,
  while Laravel reads `null` as "no password", producing `NOAUTH Authentication required`
  (which crash-loops the `app` container).

Key settings:

```dotenv
APP_ENV=production
APP_DEBUG=false                # true leaks stack traces; keep false outside local debugging
APP_URL=http://localhost:8080
APP_KEY=base64:...             # generated; replace for real deployments

# Database — internal "mysql" service host
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=inventory
DB_USERNAME=inventory
DB_PASSWORD=secret

# Cache + rate limiter — internal "redis" service host
CACHE_STORE=redis
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=change_me_strong_redis_secret   # real string, never "null"

# Auth / Sanctum — issued tokens expire after this many minutes (1440 = 24h)
SANCTUM_TOKEN_EXPIRATION=1440

# CORS — comma-separated allowed origins; restrict in production
CORS_ALLOWED_ORIGINS=*
```

### Domain settings (`config/inventory.php`)

| Key                   | Env var                         | Default | Meaning                                           |
| --------------------- | ------------------------------- | ------- | ------------------------------------------------- |
| `low_stock_threshold` | `INVENTORY_LOW_STOCK_THRESHOLD` | 10      | Boundary for `low_stock` vs `in_stock`            |
| `cache_ttl`           | `INVENTORY_CACHE_TTL`           | 300     | Product-list cache TTL, seconds (clamped 1–86400) |
| `default_page_size`   | —                               | 15      | Products per page                                 |
| `rate_limit`          | `API_RATE_LIMIT`                | 60      | Requests/min on the API (clamped 1–1000)          |
| `login_max_attempts`  | —                               | 5       | Failed logins per minute before throttling        |
| `max_suppliers`       | —                               | 100     | Max suppliers per product                         |

## API Overview

All endpoints are served under the `/api` prefix. Protected endpoints require a Sanctum
bearer token (`Authorization: Bearer <token>`) and are rate limited.

| Method    | Path                 | Auth | Description                          |
| --------- | -------------------- | ---- | ------------------------------------ |
| POST      | `/api/login`         | No   | Authenticate; returns a bearer token |
| POST      | `/api/logout`        | Yes  | Revoke the current token             |
| GET       | `/api/products`      | Yes  | List products (filters + pagination) |
| POST      | `/api/products`      | Yes  | Create a product                     |
| GET       | `/api/products/{id}` | Yes  | Retrieve a product                   |
| PUT/PATCH | `/api/products/{id}` | Yes  | Update a product (partial supported) |
| DELETE    | `/api/products/{id}` | Yes  | Soft-delete a product                |
| GET       | `/api/categories`    | Yes  | List categories                      |
| GET       | `/api/suppliers`     | Yes  | List suppliers                       |
| GET       | `/api/documentation` | No   | Swagger UI                           |
| GET       | `/api/openapi.json`  | No   | OpenAPI 3 document (JSON)            |

**Product list filters** (query params on `GET /api/products`): `category_id`,
`min_price`, `max_price`, `stock_level` (`in_stock` \| `low_stock` \| `out_of_stock`),
and `page`.

### Example: authenticate and call a protected endpoint

```bash
# Log in and capture the token (requires sample data — see "Load sample data")
TOKEN=$(curl -s -X POST http://localhost:8080/api/login \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"test@example.com","password":"password"}' \
  | sed -E 's/.*"token":"([^"]+)".*/\1/')

# List products, filtered
curl -s http://localhost:8080/api/products?stock_level=in_stock \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN"

# Create a product
curl -s -X POST http://localhost:8080/api/products \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d '{"name":"Widget","price":"19.99","stock_quantity":7,"sku":"WID-001","category_id":1,"supplier_ids":[1,2]}'
```

## API Documentation

- **Swagger UI:** http://localhost:8080/api/documentation
- **OpenAPI JSON:** http://localhost:8080/api/openapi.json

The document is generated from `#[OA\...]` attributes in the controllers (and
`app/OpenApi/OpenApiDefinition.php`) and is regenerated automatically each time the `app`
container starts. It is **generated output** — do not edit `storage/api-docs/api-docs.json`
by hand. To regenerate manually after changing annotations:

```bash
docker compose exec app php artisan l5-swagger:generate
```

## Running Tests

The production image is built with `--no-dev` and excludes the `tests/` directory, so the
test suite cannot run in the running `app` container. Run it as a one-off using a bind mount
that overlays the source and installs dev dependencies:

```bash
# Full suite (mounts the source, installs dev deps, runs tests)
docker compose run --rm -v "$PWD":/var/www/html app \
  sh -c "composer install && php artisan test"

# A single test class
docker compose run --rm -v "$PWD":/var/www/html app \
  sh -c "composer install && php artisan test --filter=ProductCreationTest"
```

The suite includes property-based tests (`innmind/black-box`), feature tests for each
endpoint, and integration tests for caching, rate limiting, login throttling, and the
OpenAPI docs.

## Common Commands

```bash
# Rebuild the images after changing code (no bind mount, so a rebuild is required)
docker compose up -d --build

# Run an Artisan command in the running container
docker compose exec app php artisan <command>

# Rebuild schema + reseed sample data
docker compose exec app php artisan migrate:fresh --seed --force

# Inspect the database / cache (ports are internal — exec into the containers)
docker compose exec mysql mysql -u inventory -psecret inventory
docker compose exec redis redis-cli -a "$REDIS_PASSWORD"

# Logs / lifecycle
docker compose logs -f app
docker compose down            # add -v to also drop the database volume
```

## Production Notes

This setup is production-shaped but ships with development-friendly defaults. Before
deploying:

- Replace the committed `APP_KEY` in `.env` with a freshly generated key.
- Replace all default secrets (`DB_PASSWORD`, `MYSQL_ROOT_PASSWORD`, `REDIS_PASSWORD`) with
  strong, environment-specific values.
- Keep `APP_ENV=production` and `APP_DEBUG=false`.
- The `3306` / `6379` host ports are already unpublished; the database and cache are
  reachable only on the Docker network.
- Terminate TLS at the edge (load balancer / reverse proxy) and add HSTS there.
- Restrict `CORS_ALLOWED_ORIGINS` to your trusted front-end origin(s).

## Project Layout

```
.
├── app/
│   ├── Http/
│   │   ├── Controllers/Api/   # AuthController, ProductController, CategoryController, OpenApiController
│   │   ├── Requests/          # Form Request validation (Login, Store/Update/IndexProduct)
│   │   └── Resources/         # API Resources (Product, ProductCollection, Category, Supplier)
│   ├── Models/                # Product (scope/accessor/mutator/soft deletes), Category, Supplier, User
│   ├── Services/              # AuthService, ProductService, ProductCacheService, ProductFilter
│   └── OpenApi/               # Central OpenAPI definition (Info, security scheme, schemas)
├── config/inventory.php       # Domain configuration (thresholds, TTL, rate limit, page size)
├── database/                  # Migrations, factories, seeders
├── docker/
│   ├── app/entrypoint.sh      # Startup: migrate, generate docs, cache config/routes/views
│   └── nginx/
│       ├── Dockerfile         # nginx image with baked public/
│       └── default.conf       # nginx site config (root public/, fastcgi → app:9000)
├── routes/api.php             # API routes + middleware
├── tests/                     # Feature, integration, and property-based tests
├── Dockerfile                 # Multi-stage PHP 8.3 / php-fpm app image
└── docker-compose.yml         # app, web, mysql, redis services
```
