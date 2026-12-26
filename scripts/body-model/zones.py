"""Which structures of BodyParts3D make up the figure, found by their names.

By name rather than by FMA id on purpose: a rename upstream then surfaces as
a missing muscle instead of as a silently empty zone.

Only the right side is read. The left one is drawn as its mirror image, which
halves the file, and no reading depends on how the two halves of one scanned
man differ.
"""
import re

from work import SOURCE

# Each zone is the set of muscles that actually does the work the zone is
# named for. Sub-heads are pulled in explicitly (a deltoid in BodyParts3D
# is three separate parts, and the front and back of it belong to two
# different zones), which is the whole reason for going to this dataset.
#
# What lies under another muscle on every side is left out: the internal
# oblique, the vastus intermedius, the gluteus minimus. Nobody would ever
# see them, and thin sheets that close together poke through each other
# once they lose their triangles.
ZONES = {
    'CHEST':          [r'part of right pectoralis major'],
    'FRONT_DELTOIDS': [r'(clavicular|acromial) part of right deltoid'],
    'BACK_DELTOIDS':  [r'spinal part of right deltoid'],
    'BICEPS':         [r'head of right biceps brachii', r'^right (brachialis|coracobrachialis)$'],
    'TRICEPS':        [r'head of right triceps brachii'],
    'FOREARM':        [r'^right (brachioradialis|palmaris longus|anconeus)$',
                       r'^right (abductor pollicis longus|extensor digiti minimi)$',
                       r'right (flexor|extensor) carpi', r'^right (flexor|extensor) digitorum$',
                       r'head of right flexor digitorum superficialis',
                       r'^right flexor digitorum profundus$', r'head of right pronator teres'],
    'ABS':            [r'^right rectus abdominis$'],
    'OBLIQUES':       [r'^right external oblique$'],
    'QUADRICEPS':     [r'^right rectus femoris$', r'^right vastus (lateralis|medialis)$'],
    'HAMSTRING':      [r'head of right biceps femoris', r'^right (semitendinosus|semimembranosus)$'],
    'GLUTEAL':        [r'^right gluteus maximus$'],
    'CALVES':         [r'head of right gastrocnemius', r'^right soleus$'],
    'TRAPEZIUS':      [r'(descending|transverse|ascending) part of right trapezius'],
    'UPPER_BACK':     [r'^right latissimus dorsi$', r'^right rhomboid (major|minor)$',
                       r'^right infraspinatus muscle$', r'^right teres (major|minor)$'],
    'LOWER_BACK':     [r'^right iliocostalis (lumborum|thoracis)$', r'^right longissimus thoracis$',
                       r'^right multifidus$'],
    'ABDUCTORS':      [r'^right gluteus medius$', r'^right tensor fasciae latae$'],
}

# Muscles no zone claims, the Achilles tendon and the kneecap. They are drawn
# in the neutral tone: without them the inside of the thigh, the shin and the
# side of the neck would be holes.
REST = [r'^right (sternocleidomastoid|serratus anterior|iliacus|sartorius|gracilis|pectineus)$',
        r'^right adductor (longus|magnus)$',
        r'^right (tibialis anterior|fibularis longus|extensor digitorum longus|flexor digitorum longus)$',
        r'^right (calcaneal tendon|patella)$']

# Read for the form of the core only, never drawn: they fill the space the
# muscles above leave between them.
FILL = [r'^right (splenius capitis|levator scapulae|scalenus anterior|scalenus medius)$',
        r'^right (sternohyoid|fibularis brevis)$']
BONES = [r'^right (femur|tibia|fibula|humerus|radius|ulna|clavicle|scapula|hip bone)$', r'^sacrum$']

# Hands, feet and the outline everywhere else. See form.py for what is left
# of a person in it.
SKIN = [r'^skin$']

# The dataset lists `heart` as well and ships a mesh only for its wall,
# which is all that is ever seen of one.
HEART = [r'^wall of heart$']
VESSELS = [r'^(ascending aorta|arch of aorta|superior vena cava|pulmonary artery)$']

PARTS = {**ZONES, 'NONE': REST, 'FILL': FILL, 'BONES': BONES, 'SKIN': SKIN, 'HEART': HEART, 'VESSELS': VESSELS}


def resolve():
    """The structures of every part by id, and the name behind each id."""
    names = {}
    for line in (SOURCE / 'parts_list.txt').read_text(encoding='utf-8', errors='replace').splitlines():
        structure, _, name = line.partition('\t')
        # Ids become file names and addresses, so nothing but an id gets in.
        if name and re.fullmatch(r'[A-Z]+[0-9]+', structure):
            names[structure] = name

    shipped = {line.split('\t')[0].removesuffix('.stl') for line in (SOURCE / 'stl_list.tsv').read_text().splitlines()}

    selection = {}
    owner = {}
    for part, patterns in PARTS.items():
        found = sorted(
            structure for structure, name in names.items()
            if structure in shipped and any(re.search(pattern, name, re.I) for pattern in patterns)
        )
        assert found, f'{part} matches nothing'
        for structure in found:
            assert structure not in owner, f'{names[structure]} is claimed by {owner[structure]} and {part}'
            owner[structure] = part
        selection[part] = found

    return selection, names


if __name__ == '__main__':
    # What fetch.sh asks for: one structure per line.
    for structures in resolve()[0].values():
        print(*structures, sep='\n')
