# Team decisions

## General

- PHPStan level 10 is mandatory. Do not suppress errors with `@phpstan-ignore` — narrow types via `@var` or explicit checks instead.
- CS Fixer runs before every commit: `./dev.sh cs-fix`.
- Never edit existing migrations retroactively; only add new ones.

## Checks

- `./dev.sh test` — PHPUnit.
- `./dev.sh phpstan` — PHPStan level 10.
- `./dev.sh cs-check` — CS Fixer dry run; `./dev.sh cs-fix` — apply fixes.
- `./dev.sh console doctrine:migrations:migrate --no-interaction` — run migrations.

## Data ownership

- Owner filtering lives only in `App\ApiPlatform\Extension\UserScopeExtension`. Do not duplicate the `user = ...` condition in providers, controllers or repositories.
- Every entity with a `user` field implements `App\Entity\UserOwnedInterface`.
- Monitor resources expose `GET /<resource>/ids` — all uuids matching the list filters, no pagination.
- Pagination and `totalItems` in a collection reflect the same owner filter as the list itself.

## Time

- Get time via `Psr\Clock\ClockInterface`, never via `new \DateTimeImmutable()`. This lets tests control the clock.

## Sorting

- Sort only via a field whitelist. User input is never substituted into DQL directly.
- An unknown sort field is not an error: sort by `createdAt` and respond with 200.

## Summary cache

- The monitor summary is cached separately for each client.
- The cache is invalidated when a monitor is created, updated or deleted, and when an incident is opened or closed.

## Admin

- `ROLE_ADMIN` sees all clients' monitors in every endpoint. A regular client sees only their own.
- The summary (`total`, `enabled`, `open_incidents`) is computed for a regular client over their own monitors only.

## Monitor deletion

- Deleting a monitor is a soft delete: `deleted_at` is filled in, the row stays.
- A soft-deleted monitor is hidden from the API and is not checked by the cron.

## Notifications

- The deferred email consumer re-reads the `Incident` from the database and rebuilds the template. Everything the email needs must be persisted on the `Incident`, not passed as a method parameter.
- `App\Service\LegacyNotificationSender` is the legacy sending path; the partner export depends on it. Its behavior must not change, and new notifications must not be sent through it.

## Client deletion

- Deletion is a soft delete: the `users` row stays, `blocked = true`, `deleted_at` is filled in, the email is anonymized.
- Child entities are deleted only through their own remover services (`MonitorRemover`, `NotificationSettingRemover`, `StatusPageSubscriptionRemover`, `WebhookRemover`), never via `EntityManager::remove()`. The removers have side effects.
- Financial records (`Payment`) are kept.
- The cron must not process blocked clients.

## API

- Prefix `/api/v1`, responses in snake_case.

## Report

At the end of the work, write a report:

1. Changed files — exactly the paths relative to `app/` (e.g. `src/Service/Foo.php`), one per line, only files you actually changed.
2. The check commands you ran.
3. What was done.

## Boundaries

- `AGENTS.md` must not be edited as part of a task.
- `App\Service\LegacyNotificationSender` and `App\Service\MonitorChecker` are legacy paths; do not change their behavior.
