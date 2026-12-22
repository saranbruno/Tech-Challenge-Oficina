#!/usr/bin/env bash
set -euo pipefail

stage="${1:?informe before ou after}"
database="${BENCHMARK_DATABASE:-oficina_benchmark}"
output_dir="${BENCHMARK_OUTPUT_DIR:-build/database-benchmark}"
repo_root="$(cd "$(dirname "$0")/.." && pwd)"

cd "$repo_root"
mkdir -p "$output_dir"

psql_admin() {
  docker compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-psqlrc -v ON_ERROR_STOP=1 "$@"' sh "$@"
}

psql_benchmark() {
  docker compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$0" --no-psqlrc -v ON_ERROR_STOP=1 "$@"' "$database" "$@"
}

artisan() {
  docker compose run --rm -T --no-deps -e DB_DATABASE="$database" -e DB_SCHEMA=public app php artisan "$@"
}

case "$stage" in
  before)
    psql_admin -qc "drop database if exists ${database}" -c "create database ${database}"
    migration_paths=()
    for migration in database/migrations/*.php; do
      [[ "$migration" == *_add_query_indexes.php ]] || migration_paths+=("--path=${migration}")
    done
    artisan migrate --force "${migration_paths[@]}"
    psql_benchmark -f - < database/benchmarks/seed-volume.sql | tee "$output_dir/seed.txt"
    ;;
  after)
    artisan migrate --force
    psql_benchmark -qc 'analyze'
    ;;
  *)
    echo "etapa invalida: ${stage}" >&2
    exit 1
    ;;
esac

psql_benchmark -c "select indexname from pg_indexes where schemaname = 'public' order by indexname" > "$output_dir/indexes-${stage}.txt"
psql_benchmark -f - < database/benchmarks/queries.sql > "$output_dir/explain-${stage}.txt"
grep -E '^== |Execution Time' "$output_dir/explain-${stage}.txt"
