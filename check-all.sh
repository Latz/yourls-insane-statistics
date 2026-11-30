#!/usr/bin/env bash
# Runs all checks (PHPUnit with coverage, PHPCS, PHPStan), writes one Markdown report per check to reports/
# and prints a summary.
# Usage: ./check-all.sh
set -uo pipefail
cd "$(dirname "$0")"
export PATH="$HOME/.config/composer/vendor/bin:$PATH"
root="$PWD/"

logdir=$(mktemp -d)
reports=reports
mkdir -p "$reports"
names=() results=() times=() details=()

# strip_ansi: removes colour codes from stdin.
strip_ansi() { sed 's/\x1b\[[0-9;]*m//g'; }

# report_header <file> <title> <status>
report_header() { printf '# %s\n\nStatus: **%s** · %s\n\n' "$2" "$3" "$(date '+%F %T')" > "$1"; }

# report_log <file> <log>: appends the cleaned log as a code block (for checks without structured output).
report_log() { { echo '```'; strip_ansi < "$2" | tail -n 80; echo '```'; } >> "$1"; }

# run <name> <slug> <detail-regex> <command...>: runs the command, logs output, records status/time/detail, writes reports/<slug>.md.
run() {
  local name=$1 slug=$2 re=$3; shift 3
  local log="$logdir/$slug.log" md="$reports/$slug.md" start=$SECONDS rc status
  echo "▶ $name"
  "$@" >"$log" 2>&1; rc=$?
  status=$([ "$rc" = 0 ] && echo PASS || echo FAIL)
  names+=("$name"); times+=("$((SECONDS - start))s"); results+=("$status")
  report_header "$md" "$name" "$status"
  if declare -F "report_$slug" >/dev/null; then "report_$slug" "$md" "$log"; else report_log "$md" "$log"; fi
  # Detail: all matching log lines joined (e.g. "OK (94 tests) · Lines: 94%"), else the first line of the report body.
  detail=$(strip_ansi < "$log" | grep -E "$re" | sed 's/^ *//' | paste -sd'·' | cut -c1-90)
  details+=("${detail:-$(sed -n 5p "$md")}")
}

# PHPCS: JSON report written by phpcs itself to $logdir/phpcs.json.
report_phpcs() {
  jq -r --arg root "$root" '[.files|to_entries[]|.key as $f|.value.messages[]|{f:($f|ltrimstr($root)),line,type,source,message}]
    | if length==0 then "No violations." else
      "\(length) violations\n\n| File | Line | Type | Rule | Message |\n|---|---|---|---|---|",
      (sort_by(.f,.line)[]|"| \(.f) | \(.line) | \(.type) | \(.source) | \(.message|gsub("\\|";"\\|")) |") end' "$logdir/phpcs.json" >> "$1"
}

# PHPStan: JSON on stdout (= log).
report_phpstan() {
  jq -r --arg root "$root" '[.files|to_entries[]|.key as $f|.value.messages[]|{f:($f|ltrimstr($root)),line,identifier,message}] as $m
    | ($m|length) as $n | if $n==0 and (.errors|length)==0 then "No errors." else
      "\($n) errors\n\n| File | Line | Identifier | Message |\n|---|---|---|---|",
      ($m|sort_by(.f,.line)[]|"| \(.f) | \(.line) | \(.identifier // "") | \(.message|gsub("\\|";"\\|")) |"),
      (.errors[]|"\n- \(.)") end' "$2" >> "$1"
}

run "PHPUnit"   phpunit   '^OK|^Tests:|FAILURES|Lines:'     composer --working-dir=tests/phpunit run coverage
run "PHPCS"     phpcs     'A TOTAL'                         phpcs --report=summary --report-width=80 --report-json="$logdir/phpcs.json"
run "PHPStan"   phpstan   '^$'                              bash -c 'tests/phpunit/vendor/bin/phpstan analyse --no-progress --no-interaction --memory-limit=1G --error-format=json 2>/dev/null'

echo; echo "══ Summary ═══════════════════════════════════════════════════════"
printf '%-10s %-5s %-6s %s\n' Check Result Time Detail
fail=0
for i in "${!names[@]}"; do
  [ "${results[$i]}" = FAIL ] && fail=1
  printf '%-10s %-5s %-6s %s\n' "${names[$i]}" "${results[$i]}" "${times[$i]}" "${details[$i]}"
done
echo "Reports: $reports/*.md   Logs: $logdir"
exit $fail
