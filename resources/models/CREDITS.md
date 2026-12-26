# Model credits

## `body-zones.glb`, `body-relief.webp`, `body-shadow.webp`

An écorché in a glass skin: the muscles the freshness model names
(`config/muscle_map.php`), grouped into sixteen zones, with the muscles
around them that no zone claims, a neutral core underneath, the skin drawn as
glass over all of it, and the heart. 44,036 vertices and 68,754 triangles for
the right side, which the viewer draws a second time in a mirror. 933 kB in
three files: the meshes, the relief of the fibres, and the shadow the figure
casts on its turntable.

### License, and what it obliges

> BodyParts3D, Copyright© The Database Center for Life Science
> licensed by CC Attribution-Share Alike 2.1 Japan

- **Source:** [BodyParts3D / Anatomography](http://lifesciencedb.jp/bp3d/),
  Database Center for Life Science. Polygons derived from a full-body MRI
  set of one adult male ("TARO"). Fetched from the
  [STL conversion by Kevin Mattheus Moerman](https://github.com/Kevin-Mattheus-Moerman/BodyParts3D).
- **License:** CC Attribution-Share Alike 2.1 Japan. Share-alike, and the
  dataset's own README says so in as many words: "You must distribute any
  derivative work based on part or whole of the data from this database
  under this License."
- **What that binds:** these three files. All of them are computed from the
  BodyParts3D data, so they are adaptations of it, carry CC BY-SA 2.1 Japan
  and the credit above, and anyone who receives them may reuse them under the
  same terms. It does not reach the application around them: a page that
  serves the model is a collection, not an adaptation of it.
- **Watch out:** the NBDC archive mirror
  ([dbarchive.biosciencedbc.jp](https://dbarchive.biosciencedbc.jp/en/bodyparts3d/lic.html))
  states CC BY 4.0 for the same dataset, which contradicts the license file
  shipped with the data. The stricter of the two is the one honoured here.
  Do not "correct" this to CC BY on the strength of the mirror.

### What was changed

The source is 934 separately named structures, about 1.25 GB of binary STL.
`scripts/body-model/` fetches the 95 the figure needs, and its README carries
the commands and the reasons. In short:

- Only the right side is used. The left one is its mirror image.
- 89 muscles, tendons and bones were cleaned of stray fragments. Muscles are
  cut at the wrist and the ankle, the external oblique at the edge of the
  abdominals and the lat beside the lower spine, where both go on as sheets
  that would hide the muscle under them.
- The muscles were smoothed and reduced from 3.6 million triangles to 42,600,
  and the fibres that took out were baked into a relief, together with the
  light each point gets and the direction the fibres run in.
- The core and the glass around the figure are not structures of the source.
  They are computed: from the distance to the muscles and bones along trunk
  and limbs, from the scan's skin at the head, the hands and the feet.
- The skin was made anonymous. Both sides are averaged into each other, the
  head keeps its size and loses every feature, the gaps between the toes are
  closed, and so is the figure between the legs.
- The heart is the outside of `wall of heart` with its chambers filled, joined
  by the aorta, the superior vena cava and the trunk of the pulmonary artery.
- The shadow is computed from the finished figure.

### What this model is, and is not

The zones are real muscle bellies, so a zone border is a muscle border. The
flat SVG map beside it (`resources/data/body-polygons.json`, MIT, from the
body-highlighter project family) is what the page paints first and what stays
where a solid cannot be shown.

It is one adult male body, not the athlete's, and it is nobody's portrait.
Nothing in the reading depends on the geometry: the figure shows where a zone
is, the colour shows what the data says about it.

The heart is the one part with a reading of its own. It shows through the
chest, beats at the athlete's resting pulse with their HRV as the unevenness
between beats, and answers to a tap with the cardiovascular finding.

### Alternatives considered

- **MakeHuman base mesh** (CC0) was the first model and carries no licence
  obligation at all. It is a base mesh, so it is smooth by construction: no
  muscle relief, and the zones had to be painted regions.
- **Z-Anatomy** (CC BY-SA 4.0) is tidier than BodyParts3D but shares the
  same share-alike obligation, without the advantage of being the source
  everything else derives from.
- **Blender Studio Human Base Meshes** (CC0) would give better proportions
  and no obligation, but a base mesh again has no muscle relief, and it
  ships as a `.blend` that needs Blender to export.
- **SMPL / STAR / SUPR** are non-commercial *and* carry an explicit
  redistribution ban, so they cannot live in a repository at all.
