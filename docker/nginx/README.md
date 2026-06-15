# nginx + PHP-FPM — Why This Setup Exists

This directory holds the nginx configuration (`default.conf`) for the `web` container.
This README explains why the project serves Laravel through **nginx in front of
PHP-FPM**, how requests flow, and what the alternatives are — so anyone picking up the
project understands the choice rather than just inheriting it.

## TL;DR

- **PHP-FPM does not speak HTTP.** It understands the FastCGI protocol only.
- nginx terminates HTTP, serves static files, and forwards dynamic requests to
  PHP-FPM over FastCGI.
- This is the conventional, production-realistic way to run Laravel and is what
  Requirement 13.1 of the spec asks for ("the PHP-FPM application" + "the web server"
  as separate containers).

## Request Flow

```
Client (curl / browser / API consumer)
   │  HTTP  → host port 8080
   ▼
web container (nginx)
   │  • serves static files from public/ directly
   │  • routes everything else to index.php
   │  FastCGI → app:9000
   ▼
app container (PHP-FPM)
   │  • runs Laravel, executes the request
   │  • talks to mysql (MySQL 8) and redis over the Docker network
   ▼
response travels back out through nginx → client
```

## Why a separate web server at all?

PHP's classic execution model is **per-request**: a request arrives, PHP boots, runs
your script, returns a response, and discards everything. In that model PHP has no
long-running HTTP listener of its own, so it relies on a process manager (PHP-FPM) that
accepts work over **FastCGI**, not HTTP. A web server (nginx here) sits in front to:

- **Terminate HTTP** and translate to FastCGI for PHP-FPM.
- **Serve static assets** (images, CSS, JS) directly — faster and without waking PHP.
- **Pin the document root to `public/`** so only that folder is web-reachable and the
  rest of the application code stays private. This is the security boundary Laravel
  expects.
- Provide a production-like edge (buffering slow clients, upload limits, TLS in real
  deployments).

## What `default.conf` does

- `listen 80` — nginx serves HTTP inside the container on port 80 (published to the
  host as `8080` in `docker-compose.yml`).
- `root /var/www/html/public` — document root is Laravel's `public/` directory.
- `client_max_body_size 20M` — upload/payload ceiling for API requests.
- `location /` → `try_files ... /index.php?$query_string` — static files are served if
  they exist, otherwise the request is handed to Laravel's front controller.
- `location ~ \.php$` → `fastcgi_pass app:9000` — PHP requests are forwarded over
  FastCGI to the `app` (PHP-FPM) service on the Docker network.
- `location ~ /\.(?!well-known).*` → `deny all` — blocks access to dotfiles (e.g.
  `.env`, `.git`) while still allowing `.well-known`.

## Alternatives we considered

| Option                                            | Model                                                                | Why we did **not** use it here                                                                                                                                         |
| ------------------------------------------------- | -------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `php artisan serve`                               | PHP's built-in dev server; one request at a time                     | Development only — single-threaded, not for anything beyond local use                                                                                                  |
| **nginx + PHP-FPM** (chosen)                      | Per-request boot, worker pool, separate web server                   | Production-realistic, predictable, no code-discipline gotchas; matches Requirement 13.1                                                                                |
| Laravel Octane (Swoole / RoadRunner / FrankenPHP) | Boots once, stays in memory (Node/Rails-style), built-in HTTP server | Higher throughput but adds operational care (memory leaks, stale singletons) we don't need at this scale; would also change the two-container split the spec specifies |

**Why not Octane:** its performance edge is real but solves a problem this inventory API
doesn't have yet. The per-request model gives strong crash isolation (one bad request
can't corrupt shared memory) and requires no special "long-lived process" coding
discipline. If high traffic becomes a concern later, Octane (FrankenPHP) is the natural
upgrade path and would let us collapse `web` + `app` into a single container.

## Related files

- `../../docker-compose.yml` — defines the `app`, `web`, `mysql`, and `redis` services.
- `../../Dockerfile` — builds the PHP-FPM `app` image (PHP 8.3 + extensions + Composer).
- `default.conf` — the nginx site config described above.
