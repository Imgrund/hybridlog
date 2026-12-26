"""Where the build keeps its files, and how one step hands over to the next."""
import pickle
import time
from pathlib import Path

BUILD = Path(__file__).resolve().parent / 'build'
SOURCE = BUILD / 'source'

# Two measures of the scan's own frame, in its millimetres: the height of the
# soles, and how far back the axis stands that the body turns about.
FLOOR = -14.
AXIS = -92.

STARTED = time.time()


def say(message):
    """A line of progress, with the seconds since the step began."""
    print(f'{time.time() - STARTED:6.1f} s  {message}', flush=True)


def save(name, value):
    (BUILD / f'{name}.pkl').write_bytes(pickle.dumps(value))


def load(name):
    return pickle.loads((BUILD / f'{name}.pkl').read_bytes())
