## Running tests

Set the local MySQL passwords in `.env` as shown in `.env.example`. Keep `DB_PASSWORD` tied to `MYSQL_PASSWORD` so Laravel can authenticate to the test container. PHP needs the `pdo_mysql` extension.

```sh
docker compose up -d --wait mysql-test
php artisan config:clear
vendor/bin/phpunit --do-not-cache-result
```

PHPUnit uses the dedicated `ship_label_test` database on `127.0.0.1:3307`. The test database is reset by Laravel's database tests, and the container discards its data when stopped. Stop it with `docker compose stop mysql-test`.
