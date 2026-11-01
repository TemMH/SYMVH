# Video hosting — foundation

The Compose file stays in the project root so `docker compose` finds it automatically. The PHP image definition is in `docker/php/Dockerfile`; `.dockerignore` stays at the root because the build context is the project root.

## Local development

Install Docker with the Linux engine, then run:

```sh
docker compose build
docker compose run --rm app composer install
docker compose up -d
```

Open `http://localhost:8000/api/health`: the response should be `{"status":"ok"}`. This endpoint verifies that the PHP application responds; it does not check PostgreSQL or other dependencies. The built-in PHP server and default database credentials are for local development only, not production.

Run checks with:

```sh
docker compose exec app php vendor/bin/phpunit
docker compose exec app php vendor/bin/phpstan analyse src tests --level=5 --no-progress
docker compose exec app php bin/console doctrine:migrations:status
```

The `composer install` step is required on first startup because `/app/vendor` is a separate Docker volume; repeat it when dependencies change. Stop containers with `docker compose down`. Database and dependency volumes persist; volumes are not backups. Do not expose the development setup to the internet.

## First learning step

`HealthController` maps an HTTP GET request to a JSON response. Its functional test starts Symfony's test client and checks the response. Try running the test, then read the controller and test together. PostgreSQL is configured but this first endpoint does not connect to it.
