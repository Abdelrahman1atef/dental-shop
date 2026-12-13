#!/usr/bin/env bash
set -eu
# Check committed files as well as working-tree edits. git diff --check alone
# cannot see markers already committed on a topic branch.
if git grep -nI -E '^[[:blank:]]*(<{7,}|>{7,}|\|{7,}|={7,}[[:blank:]]*$)' -- "$@"; then
  echo 'Unresolved merge conflict marker in tracked source.' >&2
  exit 1
else
  status=$?
  if [ "$status" -ne 1 ]; then
    exit "$status"
  fi
fi
