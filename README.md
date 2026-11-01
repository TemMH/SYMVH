# Video hosting — foundation

The root Compose file includes one Compose file per service under `docker/`: Nginx in `nginx/`, PHP-FPM in `php/`, and PostgreSQL in `database/`. Shared local development defaults are in `docker/.env`; its example credentials are not suitable for production. PHP settings live in `docker/php/php.ini` and are copied into the image at build time. `.dockerignore` stays at the root because the build context is the project root. Docker Compose 2.20.3 or newer is required for `include`.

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

Apply migrations to the development database with `docker compose exec php-fpm php bin/console doctrine:migrations:migrate --no-interaction`. Registration accepts JSON at `POST /api/register` with `email` and `password` fields; passwords must contain 12–72 bytes. Email is normalized to lowercase. This initial endpoint does not yet provide login, email verification, rate limiting, or production-ready account security.

## First learning step

`HealthController` maps an HTTP GET request to a JSON response. Its functional test starts Symfony's test client and checks the response. Try running the test, then read the controller and test together. PostgreSQL is configured but this first endpoint does not connect to it.
