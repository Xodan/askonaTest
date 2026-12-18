# askonaTest — JSON API на чистом PHP 8.2+

Тестовое задание. Форма и обработка регистрации

## Запуск через Docker

Нужен Docker с плагином Compose (`docker compose version`). Из корня проекта:

```bash
docker compose up --build -d
```

Приложение откроется на http://localhost:8080.

```bash
docker compose logs -f app    # логи приложения и миграций
docker compose down           # остановить (данные БД остаются в volume)
docker compose down -v        # остановить и удалить БД
docker compose up --build -d  # пересобрать после изменений кода
```

Порт и реквизиты БД можно переопределить файлом `.env` в корне (Compose подхватывает его автоматически, в git он не попадает):

```dotenv
APP_PORT=8081
DB_NAME=askona_test
DB_USER=askona
DB_PASSWORD=askona_secret
MYSQL_ROOT_PASSWORD=root_secret
```

Без `.env` работают значения по умолчанию. Приложение читает `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` в `config.php`; дефолты совпадают с `docker-compose.yml`. Поэтому `php migrate.php` можно запускать и вручную внутри контейнера: `docker compose exec app php migrate.php`.


