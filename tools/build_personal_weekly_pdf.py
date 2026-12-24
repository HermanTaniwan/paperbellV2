"""Build the verified LWEKA6PSH6 master into a 30-sheet manual-print pack."""
import hashlib
import sys
from pathlib import Path

from pypdf import PdfReader, PdfWriter, Transformation
from pypdf.generic import RectangleObject


def build(source, destination):
    source, destination = Path(source), Path(destination)
    if hashlib.md5(source.read_bytes()).hexdigest() != "09feaf0fa70782e2d0c72584ac997996":
        raise ValueError("Source differs from the inspected two-page weekly master")
    reader = PdfReader(source)
    if len(reader.pages) != 2:
        raise ValueError("Expected a two-page spread")
    width, height = 269.25, 484.5  # Same Personal dimensions as LCALPSH6.
    for page in reader.pages:
        # The uploaded master has a nonzero MediaBox origin; retain all artwork.
        x, y = float(page.mediabox.left), float(page.mediabox.bottom)
        page.add_transformation(Transformation().translate(-x, -y))
        page.mediabox = RectangleObject([0, 0, width, height])
        page.cropbox = RectangleObject([0, 0, width, height])
    writer = PdfWriter()
    writer.add_blank_page(width, height)
    for _ in range(29):
        for page in reader.pages:
            writer.add_page(page)
    writer.add_blank_page(width, height)
    if destination.exists():
        raise FileExistsError("Preserve the existing production PDF before replacing it")
    destination.parent.mkdir(parents=True, exist_ok=True)
    with destination.open("xb") as stream:
        writer.write(stream)
    print(f"Created {destination}: 60 pages, 30 sheets, 29 weekly spreads")


if __name__ == "__main__":
    build(*sys.argv[1:])
