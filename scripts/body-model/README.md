# Rebuilding the figure of the body map

The solid in the body map is a derived asset: three files in
`resources/models`, computed from a scan by the scripts in this folder. They
are kept next to each other so that a change to the zones is an afternoon
rather than an archaeology project.

Read `resources/models/CREDITS.md` first. The source is share-alike, and the
obligations that puts on the output are described there.

## Run

```sh
cd scripts/body-model
./fetch.sh          # two indexes and 95 structures, 334 MB, skips what is here
./build.sh          # seven steps, two and a half minutes on a laptop
cp build/body-*.{glb,webp} ../../resources/models/
```

You need [uv](https://docs.astral.sh/uv/) and about 600 MB in `build/`, which
git ignores. Nothing here runs in CI or at deploy time. The three files are
committed; this only runs when the zones or the figure have to change.

Every step leaves its result in `build/`, so it is enough to run from the
changed one on: `./build.sh export` after a change to the quality of the
relief, `./build.sh bake parts export shadow` after one to the light.

## The seven steps

| Step | What it does |
|---|---|
| `trim` | Reads the structures of the right side, drops the crumbs, cuts muscles at wrist and ankle, and cuts back two sheets: the oblique's tendon over the abdominals and the lat's over the erectors. Left whole, they show their own load where another muscle works. |
| `form` | Computes the two bodies around the muscles as distance fields on a 2 mm grid. The core is opaque and fills what the muscles leave open; head, hands and feet belong to it. The shell is the skin over everything, drawn as glass. |
| `reduce` | Smooths the fibres out of every muscle and brings all of them to 42,000 triangles, dense where the eye gets to. |
| `bake` | Unwraps the muscles onto one square and writes down what they lost: the fibres as relief, how much light each vertex gets, and which way the fibres run past it. |
| `parts` | Brings core, shell and heart to their density and measures from which sides each zone can be seen, and where a label can hold on to it. |
| `export` | Packs everything into `body-zones.glb` and `body-relief.webp`. |
| `shadow` | Computes how much sky the floor sees past the body, `body-shadow.webp`. |

`zones.py` says which structures belong to which zone, `heart.py` builds the
organ. `mesh.py`, `field.py`, `light.py` and `work.py` hold what the steps
share.

Expect 44,036 vertices and 68,754 triangles for the right side, 611 kB of
meshes and 320 kB of relief. The build repeats itself: the same source gives
the same files, so a diff in them is a change somebody made.

## The files

`body-zones.glb` has a node per zone, plus `NONE` (muscles without a zone),
`CORE`, `SHELL` and `HEART`. Each holds one mesh, the right half, drawn a
second time in a mirror. `resources/js/body3d/asset.js` reads exactly this
shape and nothing else of glTF.

| Attribute | Stored as | Holds |
|---|---|---|
| `POSITION` | 16 bit | sixteenths of a millimetre, y up, facing +z, the soles at zero |
| `NORMAL` | octahedral, 8 bit, on core, shell and heart 16 | the smooth form's normal |
| `_BAKED` | 4 × 8 bit | long shadow, short shadow, fibre direction as a doubled angle |
| `TEXCOORD_0` | 16 bit | place on the relief, zones and `NONE` only |

Beside each zone stand `area`, its visible surface in cm² from 24 sides, and
`anchors`, points that can hold a label, each with a bit per side it is in
sight from. The viewer turns to where a picked zone shows most of itself, and
hangs its labels on the anchors.

`body-relief.webp` is two greys side by side: how far the scan's surface
tips along the two tangents that the shader works out from the normal. Two
greys rather than two colours of one picture, because a lossy picture keeps
its colours at half the resolution.

## The numbers that decide the figure

- **`BUDGET` in `reduce.py`**, 42,000 triangles. The outline of a calf at the
  closest zoom is what needs them, not the middle of a muscle: that is relief.
- **`QUALITY` in `export.py`**, 34. Side by side at the closest zoom it
  cannot be told from 52, which is 90 kB more.
- **The two radii of the head in `form.py`**. Hollows up to 52 mm across are
  filled, ridges up to 42 mm taken off, then all of it is blurred over 15 mm.
  What stays is a head of the right size in the right place, with a chin and
  without a face. Less of either and it has a nose again, and a nose at the
  size of a phone is one specific person, seen badly.
- **5.6 mm in `forms()`**, how deep the core lies under the muscles. Less and
  it breaks through the flat ones, more and the gaps between them are black
  holes.
- **`STRAND` in `bake.py`**, 11 mm, how far around a vertex the fibres are
  looked for. Smaller follows the noise of the scan, larger averages two
  heads of one muscle into a direction neither has.

## What went wrong on the way

- **Open edges.** A muscle that was cut has an open edge, and smoothing pulls
  at it from one side only: it frays into teeth, which the decimation then
  keeps. The lat spent 1,390 of its 2,200 triangles on its cut that way and
  had holes in its middle. `smooth()` treats the edge as a line of its own
  now, and `decimate()` is allowed to thin it out.
- **The core coming through.** At 9,000 triangles its flat faces cut through
  the muscles that follow the curve. `beneath()` pushes it back, and only
  where a muscle lies flat over it: in a gap between two muscles the core is
  what should be seen.
- **Dark ends.** A muscle that runs out inside a hand or the head gets no
  light there, and the darkness is dragged out over its last visible
  triangle. `carried_on()` hands the light of the visible part in.
- **Folded triangles.** A collapse can leave two triangles back to back on
  the same three corners. They have no normal, and what is computed from one
  is not a number. `decimate()` drops them.
- **The orientation.** The scan looks along -y with z up. If the source ever
  changes that, every step still runs and the figure lies on its face.

## The exposure

A legend is only worth something if a muscle has the colour that is printed
beside it, whichever way the muscle faces. The viewer meters each zone (the
mean light over what faces the reader, `resources/js/body3d/meter.js`) and
divides it out; `EXPOSURE` in `resources/js/body3d/index.js` is the level it
exposes that mean to, one number per theme.

Measure it again after any change to the light, the relief or the normals:

1. Give one zone after the other the ten steps of the legend and render each,
   from the front or from behind, in both themes.
2. Take the median colour of the zone's own pixels, compare it with
   `--load-0` to `--load-9` in OKLab.
3. Set `EXPOSURE` so that the lightness is off by nothing on average.

As shipped the median is off by .004 to .026 in the dark and .013 to .036 in
the light, where one step of the legend is .061 and .056. More important than
the size of it: from step to step every zone moves the same way as the
legend, without a tie.

## Changing the zones

Edit `ZONES` in `zones.py`. The script asserts that every pattern finds
something and that no two zones claim the same structure, so a rename in the
source or an overlap fails loudly.

Zone names have to match `config/muscle_map.php`, because the viewer looks
the meshes up by them. `NONE`, `CORE`, `SHELL` and `HEART` carry no load, and
`resources/js/body3d/index.js` knows them by name: a fifth one has to be
added there, or it will be painted as if it had a load.

## After a rebuild

Look at it in the browser, not only at the size of the files:

- every zone takes its colour, from the front and from behind
- picking opens the right zone, and the figure turns to it
- the head from the side and from above, which is where every way it can go
  wrong is hidden from the front
- wrists, ankles and the jaw line, where the muscles run out into the core
- the middle of the chest, the belly and the back: the halves meet there
- the heart sits behind the sternum and a little to the anatomical left, it
  beats, and a tap on it opens the cardiovascular finding
- both themes, and the closest zoom
