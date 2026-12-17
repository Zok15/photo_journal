# Photo Journal

Pet project: Laravel API для работы с фотосериями с асинхронной обработкой через очереди и outbox-паттерн.  
Проект используется для проработки событийной архитектуры, очередей и фоновых задач, outbox-паттерна для интеграций и чёткого разделения HTTP / domain / integration слоёв.

---

[Загрузка серий через API импорта](IMPORT.md)

## Stack

Backend: Laravel 12 (PHP 8.2+)  
Database: MySQL (development)  
Queues: Laravel queue (database driver)  
Frontend: Vue + Vite (pnpm)  
DB UI (dev): Adminer  

---

## Production Infrastructure

- Hosting provider: Hetzner (Linux VPS).
- Main domain: `photolog.org`.
- Public image delivery domains: `photos.photolog.org` and `photos-dev.photolog.org`.
- Photo object storage: Cloudflare R2.
- DNS and domain records: Cloudflare DNS.
- Transactional email service: Resend (password reset and system emails).

---

## Requirements

- PHP `^8.2`
- Laravel Framework `^12.0`
- Composer 2.x
- Node.js 20+ and pnpm
- MySQL 8+ (for local app runtime)

---

## Local development

Проект предполагает локальный запуск:
- HTTP-сервера приложения
- Queue worker (обязателен для бизнес-логики)
- Frontend dev-server (опционально)

Схема базы данных управляется Laravel migrations.

Минимальный набор команд для работы с проектом:

$ composer install  
$ pnpm install  
$ cp .env.example .env  
$ php artisan key:generate  
$ php artisan migrate  
$ php -d upload_max_filesize=100M -d post_max_size=2048M -d max_file_uploads=100 artisan serve  
$ php artisan queue:work --tries=3  
$ pnpm run dev  

---

## Frontend Ready Checklist

Перед стартом разработки UI:

1. Поднять базу и миграции
- `php artisan migrate`

2. Заполнить демо-данные (админ + стартовая серия/фото/теги)
- `php artisan db:seed`

3. Проверить CORS и API URL
- `CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173`
- `VITE_API_BASE_URL=http://127.0.0.1:8091/api/v1`

4. Запустить backend на отдельном порту
- `php -d upload_max_filesize=100M -d post_max_size=2048M -d max_file_uploads=100 artisan serve --host=127.0.0.1 --port=8091`

5. Для загрузки больших серий (до ~100 фото по 100MB)
- убедиться, что backend запущен с лимитами выше;
- `post_max_size` должен быть выше суммарного payload (для больших пачек ставим не меньше `2048M`).

6. Быстрый smoke-check auth
- `curl -X POST http://127.0.0.1:8091/api/v1/auth/login -H "Content-Type: application/json" -d '{"email":"admin@example.com","password":"admin12345"}'`
- использовать `token` из ответа в заголовке `Authorization: Bearer <token>`
- `curl http://127.0.0.1:8091/api/v1/profile -H "Authorization: Bearer <token>"`
- `curl http://127.0.0.1:8091/api/v1/auth/me -H "Authorization: Bearer <token>"` (deprecated alias, still supported)

Админка:
- URL: `http://127.0.0.1:8091/admin`
- Email: `admin@example.com`
- Password: `admin12345`

---

## Adminer (development only)

Локальный просмотр данных MySQL:

$ php -S 127.0.0.1:8081 tools/adminer/adminer.php

Используется только в development-среде и не является частью приложения.

---

## Architecture overview

Core flow: create series → async processing → outbox → integrations

API:  
POST /api/v1/series

Controller:
- валидирует входные данные
- создаёт Series
- диспатчит job ProcessSeries(seriesId)

Job ProcessSeries:
- загружает Series
- выполняет доменную обработку
- эмитит событие SeriesUploaded

Event listener:
- перехватывает SeriesUploaded
- создаёт запись в outbox_events  
  type = series.uploaded  
  status = pending  

Outbox polling:
- команда php artisan outbox:poll
- диспатчит job DispatchOutboxEvent(outboxEventId)

Job DispatchOutboxEvent:
- обрабатывает outbox-событие
- переводит статус pending → done
- увеличивает attempts
- заполняет processed_at
- в будущем вызывает реальные интеграции (AI, webhooks, уведомления)

---

## Why outbox pattern

- интеграционные события не теряются
- поддерживаются retries и идемпотентность
- интеграции изолированы от HTTP и domain-логики
- единая безопасная точка расширения

---

## API (current)

Актуальный контракт API вынесен в `API.md`.

Кратко:
- series: CRUD (`/api/v1/series`)
- photos: CRUD внутри series (`/api/v1/series/{series}/photos`)
- tags: привязка к фото + ручное создание/редактирование (`/api/v1/tags`)

---

## Useful commands

$ php artisan optimize:clear  
$ php artisan queue:work --once -vvv  
$ php artisan outbox:poll  

---

## Local vision tags (free)

Для распознавания содержимого изображения (птицы, цветы, палитра, сезон) можно включить локальный сервис на базе CLIP:

1. Подготовить Python 3.11 и модели
- `cd tools/vision_tagger`
- `python3 -m venv .venv`
- `source .venv/bin/activate`
- `pip install -r requirements.txt`
- `python prepare_moderation.py`

2. Запустить сервис:
- `uvicorn app:app --host 127.0.0.1 --port 8010`

3. Включить его в Laravel (`.env`):
- `VISION_TAGGER_ENABLED=true`
- `VISION_TAGGER_URL=http://127.0.0.1:8010/tag`
- `VISION_TAGGER_TIMEOUT=20`
- `VISION_TAGGER_MAX_TAGS=8`

Флаги пайплайна обработки серии:
- `PHOTO_PREVIEW_ENABLED=true`


Поисковые теги задаются в `tools/vision_tagger/labels.py` и `search_topics.py`. В версии `b32-v6` композиция, свет и жанр оцениваются по полному кадру. Для названий достопримечательностей при наличии центрального фрагмента требуется совпадение с полным кадром. Названия мест являются предположениями по изображению. Координаты и внешние сервисы не используются. Из конкурирующих видов в каждой зоологической группе выбирается один.

## Иерархия тегов

Фильтры галереи, дневника и календаря используют `resources/tag-tree.json`. После изменения словаря выполните `python3 tools/vision_tagger/export_tag_tree.py` и добавьте обновлённый JSON в тот же коммит. У каждого тега один родитель. Явные связи в `BRANCHES` имеют приоритет перед группами распознавания.

Запрос `?tag=bird` находит серии с самим тегом или любым его потомком. При запросе `?tag=bird,water` серия должна соответствовать обеим веткам. Ответы публичного списка и `/tags` содержат `tag_parents` только для доступных тегов и их предков. Добавлять родительские теги в базу не требуется.

## Модерация фотографий

Сервис возвращает поисковые теги CLIP и отдельный результат модерации по протоколу `schema=5`. Для каждого фото в `photo_moderations` сохраняются хеш входного файла, версии моделей, оценки, версия правил, автоматическое решение и причины. Одинаковые файлы используют общие оценки. Решение модератора относится только к конкретному фото.

По умолчанию работает `MODERATION_MODEL=notsosafety-small` FP32. В `config/moderation.php` заданы индивидуальные пороги для восьми категорий обнажённости и сексуального контента. Остальные оценки, включая насилие, сохраняются для анализа. Для включения дополнительных правил нужна проверка на размеченных примерах. Альтернативная модель `swiftformer-s` блокирует по NSFW от 0,5. Выберите одну модель и укажите одно значение при подготовке весов, запуске Python и в Laravel. Ревизии и контрольные суммы находятся в `tools/vision_tagger/models.json`.

`ProcessSeries` обрабатывает до 24 фотографий за задание. Добавление фотографий временно скрывает опубликованную серию. При изменении состава результаты старого задания теряют силу. Одного отклонённого фото достаточно для отказа. После удаления проверка учитывает только оставшиеся кадры. Превью создаются до распознавания. При сбое очередь делает до пяти попыток. Если все попытки исчерпаны или распознавание отключено, серия из очереди на публикацию возвращается в черновики с пояснением для автора.

Для повторной проверки одной серии выполните `php artisan moderation:recheck <slug>`. Команда скрывает серию до завершения проверки и пропускает черновики, пустые серии и решения модератора по всей серии. Изменение порогов позволяет пересчитать решение по сохранённым оценкам. При замене словаря или обработки изображений обновите `VISION_TAGGER_MODEL_VERSION`. Команда обновления тегов сама по себе не меняет видимость.

### Обновление

При деплое через GitHub Actions сборка и проверка моделей выполняются на runner. Для сервера нужны Python 3.10 или 3.11 с venv, PHP с GD и доступ к systemd. Сервис использует ONNX Runtime с лимитом памяти 1408 МиБ. Перед выкладкой проверьте в Laravel значение `VISION_TAGGER_ENABLED=true` и адрес сервиса. Workflow включает режим обслуживания и останавливает очередь на время обновления. При сбое проверки `/health` очередь останется остановленной до исправления сервиса и повторного деплоя.

Для ручного обновления выполните следующие действия.

1. Приостановите загрузки и дождитесь завершения старых заданий. Сохраните предыдущие образы и файлы моделей.
2. Подготовьте веса и заново экспортируйте признаки для словаря B/32 v6. Разверните совместимые версии Python, Laravel и клиента. Протокол старого сервиса несовместим с новым.
3. Выполните `php artisan migrate --force`, обновите кеш конфигурации при его использовании и перезапустите обработчики очереди. Для очереди на БД задайте `DB_QUEUE_RETRY_AFTER=1260`, чтобы интервал превышал тайм-аут задания в 1200 секунд.
4. Проверьте `/health` и пробную загрузку. Миграция сохраняет статусы существующих серий. Для отката остановите приём заданий, дождитесь опустошения очереди и верните предыдущие версии всех сервисов, настроек и весов. Новые таблицу и колонку можно оставить для сохранения решений.

---

## Roadmap

- Preview generation & EXIF parsing in jobs  
- AI tags and shooting recommendations via outbox  
- Authentication (Sanctum) + access policies  
- Internal admin panel (optional)  

---

## License

MIT
