#!/usr/bin/env bash
# Run all baseline Fakers with public option profiles in two independently loaded trees.
# usage: run.sh BASE_TREE FIX_TREE OUT_DIR SEEDS WORKERS   (PHP=php8.4 to choose the binary)
#        php identical.php --dir=OUT_DIR --workers=WORKERS --seeds=SEEDS
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
base=$1; fix=$2; out=$3; seeds=$4; workers=$5
if [[ "${STDNUM_SWEEP_STORAGE_READY:-}" != 1 ]]; then
  exec python3 "$here/../../Integration/verification_storage.py" sweep \
    --base "$base" --head "$fix" --out "$out" --seeds "$seeds" --workers "$workers"
fi
mkdir -p "$out"
if [[ -e "$out/faker-classes.json" ]] || compgen -G "$out/*.gz*" >/dev/null; then
  echo 'Use a fresh sweep capture directory.' >&2
  exit 1
fi
"${PHP:-php}" -r '
  $inventory = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
  $classes = array_column(array_filter($inventory["rows"], static fn ($row) => $row["fakeable"]), "class");
  sort($classes, SORT_STRING);
  echo json_encode($classes, JSON_THROW_ON_ERROR), PHP_EOL;
' "$base/resources/registry/faker-quality.generated.json" > "$out/faker-classes.json"
start=$(date +%s)
pids=()
for ((w = 0; w < workers; w++)); do
  "${PHP:-php}" -d memory_limit=-1 "$here/arm.php" --tree="$base" --role=base --worker=$w --workers=$workers --seeds=$seeds --out="$out/base.$w.gz" &
  pids+=("$!")
  "${PHP:-php}" -d memory_limit=-1 "$here/arm.php" --tree="$fix" --role=fix --worker=$w --workers=$workers --seeds=$seeds --out="$out/fix.$w.gz" &
  pids+=("$!")
done
failed=0
for pid in "${pids[@]}"; do
  if ! wait "$pid"; then failed=1; fi
done
if ((failed)); then
  echo 'A Faker sweep child failed; the comparison is incomplete.' >&2
  exit 1
fi
echo "arms done in $(( $(date +%s) - start )) s"
