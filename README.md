# Video hosting — foundation

The Symfony application, Composer dependencies and tests live in `app/`. The root `docker-compose.yaml` defines shared services; `docker-compose.override.yaml` adds local development settings automatically, and `docker-compose.prod.yaml` adds server settings. Local Docker defaults are in the root `.env`; its example credentials are not suitable for production. PHP and Nginx configuration remains under `docker/`.

## Development and server environments

`docker-compose.yaml` and `docker-compose.override.yaml` form the default local setup. They mount the `app/` source tree, use local development values from the root `.env`, and include Mailpit. Changes to PHP source are visible without rebuilding.

`docker-compose.yaml` and `docker-compose.prod.yaml` form the server-oriented setup. PHP and Nginx images contain a snapshot of the application and do not mount the local source tree. PHP uses `docker/php/php.prod.ini`, runs without root privileges, and installs production Composer dependencies only. Mailpit is not included. The database uses a separate Compose project and volume from local development. Code or configuration changes require rebuilding the images.

To prepare a server configuration, copy `docker/.env.prod.example` to `docker/.env.prod` and fill in every empty value with real settings. This file is ignored by Git and excluded from the Docker build context. Make sure `DATABASE_URL` matches the PostgreSQL credentials, and URL-encode special characters in connection URLs. Supply a real mail transport and the public HTTPS origin in `APP_BASE_URL`.

```sh
docker compose --env-file docker/.env.prod -f docker-compose.yaml -f docker-compose.prod.yaml config --quiet
docker compose --env-file docker/.env.prod -f docker-compose.yaml -f docker-compose.prod.yaml up -d --build
docker compose --env-file docker/.env.prod -f docker-compose.yaml -f docker-compose.prod.yaml exec php-fpm php bin/console doctrine:migrations:migrate --no-interaction
```

The server-oriented Nginx port listens only on `127.0.0.1`; a separately configured HTTPS reverse proxy must terminate TLS and forward requests to it. These files do not deploy the app or provide backups, monitoring, a real mail provider, or a public-launch-ready security setup. Keep the environment file private and back up the production database independently.

## Local development

Install Docker with the Linux engine, then run:

```sh
docker compose build
docker compose run --rm php-fpm composer install
docker compose up -d
```

Open `http://localhost:8000/api/health`: the response should be `{"status":"ok"}`. Nginx forwards requests to PHP-FPM. This endpoint verifies that the PHP application responds; it does not check PostgreSQL or other dependencies. The configuration and default database credentials are for local development only, not production.

Run checks with:

```sh
docker compose exec php-fpm php bin/console doctrine:database:create --env=test --if-not-exists
docker compose exec php-fpm php bin/console doctrine:migrations:migrate --env=test --no-interaction
docker compose exec php-fpm php vendor/bin/phpunit
docker compose exec php-fpm php vendor/bin/phpstan analyse src tests --level=5 --no-progress
docker compose exec php-fpm php bin/console doctrine:migrations:status
```

The `composer install` step is required on first startup because `/app/vendor` is a separate Docker volume; repeat it when dependencies change. Rebuild with `docker compose up -d --build` after changing `docker/php/php.ini`. PostgreSQL data lives in the `database_data` named volume, not in `docker/database/`. Stop containers with `docker compose down`. Database and dependency volumes persist; volumes are not backups. Do not expose the development setup to the internet.

Apply migrations to the development database with `docker compose exec php-fpm php bin/console doctrine:migrations:migrate --no-interaction`. Registration accepts JSON at `POST /api/register` with `email` and `password` fields; passwords must contain 12–72 bytes. Email is normalized to lowercase. Open `http://localhost:8025` to view locally intercepted verification emails; Mailpit does not send them to real recipients. Confirmation links are valid for 24 hours and can be used once. Request another link with `POST /api/verification-email/resend` and a JSON `email` field; issuing a new link invalidates the old one.

After confirming the email, send JSON with `email` and `password` to `POST /api/login`. The server keeps the login in a session cookie. `GET /api/me` returns the current user's id, email and a CSRF token; it returns 401 when logged out. To log out, send `POST /api/logout` with the token in the `X-CSRF-Token` header and the session cookie. Login currently expects the normalized lowercase email. Rate limiting and production session/HTTPS settings are still required before public deployment.

This is a local development flow. Nginx access logs omit query strings, but other logging and analytics must also avoid exposing tokens. Before a public launch, configure a real sender and trusted public URL, add rate limiting and reliable queued delivery, and require verified email during login. Confirmation is currently performed when the link is opened, so automated link scanners may also trigger it; replace this with an explicit confirmation action when building the interface.

## First learning step

`HealthController` maps an HTTP GET request to a JSON response. Its functional test starts Symfony's test client and checks the response. Try running the test, then read the controller and test together. PostgreSQL is configured but this first endpoint does not connect to it.
