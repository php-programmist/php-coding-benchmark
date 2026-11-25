#!/usr/bin/env sh
set -eu

cd "$(dirname "$0")/.."

up() {
    if docker compose ps --status running --services 2>/dev/null | grep -qx php; then
        return 0
    fi

    docker compose up -d php

    i=0
    while [ "$i" -lt 60 ]; do
        if docker compose exec -T php true >/dev/null 2>&1; then
            return 0
        fi
        i=$((i + 1))
        sleep 1
    done

    echo "php container did not start" >&2
    exit 1
}

run() {
    up
    docker compose exec -T php "$@"
}

case "${1:-}" in
    up)
        up
        ;;
    test)
        shift
        run composer test "$@"
        ;;
    phpstan)
        shift
        run composer phpstan "$@"
        ;;
    cs-check)
        shift
        run composer cs-check "$@"
        ;;
    cs-fix)
        shift
        run composer cs-fix "$@"
        ;;
    composer)
        shift
        run composer "$@"
        ;;
    console)
        shift
        run php bin/console "$@"
        ;;
    cache-clear)
        shift
        run php bin/console cache:clear "$@"
        ;;
    init)
        run php bin/console doctrine:database:create --if-not-exists --no-interaction
        run php bin/console doctrine:migrations:migrate --no-interaction
        run php bin/console doctrine:database:create --if-not-exists --no-interaction --env=test
        run php bin/console doctrine:migrations:migrate --no-interaction --env=test
        ;;
    shell)
        up
        docker compose exec php sh
        ;;
    down)
        docker compose down
        ;;
    *)
        cat <<'EOF'
Usage: scripts/dev.sh <command>

  up            start php container
  test          run PHPUnit
  phpstan       run PHPStan
  cs-check      run CS Fixer in dry-run mode
  cs-fix        apply CS Fixer
  composer      run composer inside container
  console       run bin/console
  cache-clear   clear Symfony cache
  init          create databases and run migrations for dev and test
  shell         open shell in container
  down          stop containers
EOF
        exit 1
        ;;
esac
