#!/bin/zsh
# Every step from the scan to the three files that ship. Each leaves its
# result in build/, so after a change it is enough to run from there on:
# ./build.sh bake parts export shadow
set -e
cd "$(dirname "$0")"

steps=($@)
(( $#steps )) || steps=(trim form reduce bake parts export shadow)
for step in $steps; do
    echo "== $step"
    uv run --no-project --python 3.12 --with-requirements requirements.txt --exclude-newer '7 days' \
        python "$step.py"
done
