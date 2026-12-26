#!/bin/zsh
# The structures zones.py names, eight at a time, into build/source.
set -eu
cd "$(dirname "$0")"
REPO=Kevin-Mattheus-Moerman/BodyParts3D
# One commit of it, so that the figure cannot change behind our back.
COMMIT=2c83c698788cff57f6317bddcf712e7acfbea7d8
DATA=https://raw.githubusercontent.com/$REPO/$COMMIT/assets/BodyParts3D_data
LIST="https://api.github.com/repos/$REPO/contents/assets/BodyParts3D_data/stl?per_page=1000&ref=$COMMIT"
mkdir -p build/source
cd build/source

# The two indexes zones.py resolves against: every structure the dataset
# names, and every one it ships a mesh for. The second is not a file in that
# repository, it is the repository: its directory listing.
[ -s parts_list.txt ] || curl -sfL "$DATA/parts_list_e.txt" -o parts_list.txt
[ -s stl_list.tsv ] || curl -sfL "$LIST" | python3 -c "
import json, sys
rows = sorted((file['name'], file['size']) for file in json.load(sys.stdin) if file['name'].endswith('.stl'))
assert rows, 'empty file list'
sys.stdout.writelines(f'{name}\t{size}\n' for name, size in rows)
" > stl_list.tsv || { rm -f stl_list.tsv; echo 'no list of the meshes' >&2; exit 1; }

wanted=(${(f)"$(python3 ../../zones.py)"})
missing=()
for structure in $wanted; do [ -s "$structure.stl" ] || missing+=$structure; done
# To a temporary name first: an interrupted download must not look finished.
[ $#missing -eq 0 ] || print -l $missing | xargs -P 8 -I{} sh -c \
    'curl -sfL -o "$2.part" "$1/stl/$2.stl" && mv "$2.part" "$2.stl"' _ "$DATA" {} || true

for structure in $wanted; do [ -s "$structure.stl" ] || { echo "missing: $structure" >&2; exit 1; }; done
echo "$#wanted structures, $(du -shL . | cut -f1)"
