#!/usr/bin/env bash
# SPDX-License-Identifier: MIT
set -euo pipefail

# A physical no-dev Composer installation, with no host framework or development dependencies.
php_bin="${1:-php}"
consumer_dir="${2:?Usage: run.sh php-binary isolated-consumer-directory}"
tooling_dir="${3:-}"
fixture_dir="$(cd "$(dirname "$0")" && pwd)"
source_dir="$(cd "$fixture_dir/../../.." && pwd)"
storage_tool="$fixture_dir/../verification_storage.py"
if [[ "${STDNUM_CORE_STORAGE_READY:-}" != 1 ]]; then
    args=(core --php "$php_bin" --work-dir "$consumer_dir")
    if [[ -n "$tooling_dir" ]]; then
        args+=(--tooling-dir "$tooling_dir")
    fi
    exec python3 "$storage_tool" "${args[@]}"
fi
consumer_dir="$(cd "$consumer_dir" && pwd)"
# The shared manager created and byte/full-mode checked the physical snapshot.
(
    cd "$consumer_dir"
    if [[ "${STDNUM_CORE_REUSE_DEPENDENCIES:-0}" != 1 ]]; then
        COMPOSER_DISABLE_NETWORK=1 python3 "$storage_tool" command --cwd "$consumer_dir" --log "$consumer_dir/install.log" -- \
            "$php_bin" "$(command -v composer)" update --no-dev --no-interaction --no-progress --no-scripts
    fi
    python3 "$storage_tool" command --cwd "$consumer_dir" --log "$consumer_dir/validate.log" -- \
        "$php_bin" "$(command -v composer)" validate --strict
    python3 "$storage_tool" command --cwd "$consumer_dir" --log "$consumer_dir/platform.log" -- \
        "$php_bin" "$(command -v composer)" check-platform-reqs --no-dev
)
"$php_bin" "$fixture_dir/probe.php" "$consumer_dir" > "$consumer_dir/probe.json"
cat "$consumer_dir/probe.json"
if [[ -n "$tooling_dir" ]]; then
    # The test runner stays outside the production dependency graph.
    tooling_dir="$(cd "$tooling_dir" && pwd)"
    if [[ -f "$tooling_dir/vendor/bin/pest" ]]; then
        STDNUM_CORE_CONSUMER="$consumer_dir" "$php_bin" "$tooling_dir/vendor/bin/pest" \
            --parallel --processes=28 -c "$fixture_dir/phpunit.xml" --bootstrap "$tooling_dir/vendor/autoload.php" \
            --log-junit="$consumer_dir/isolation.junit.xml"
    else
        STDNUM_CORE_CONSUMER="$consumer_dir" "$php_bin" "$tooling_dir/vendor/bin/paratest" \
            -p28 -c "$fixture_dir/phpunit.xml" --bootstrap "$tooling_dir/vendor/autoload.php" \
            --log-junit="$consumer_dir/isolation.junit.xml"
    fi
fi
