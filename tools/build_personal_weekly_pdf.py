"""Build verified Personal monthly/weekly masters into 30-sheet print packs."""
import hashlib
from io import BytesIO
import sys
from pathlib import Path

from pypdf import PdfReader, PdfWriter, Transformation
from pypdf.generic import RectangleObject
from reportlab.pdfgen.canvas import Canvas


ARTWORK = Path(__file__).parent / "artwork" / "personal-endpaper.png"


def endpapers(width, height):
    """Place the supplied front artwork unchanged; mirror the back's binding margin."""
    if hashlib.md5(ARTWORK.read_bytes()).hexdigest() != "8df108268c0f12e070e1d64433ed5f73":
        raise ValueError("Endpaper differs from the supplied Personal artwork")
    stream = BytesIO()
    canvas = Canvas(stream, pagesize=(width, height), invariant=1)
    for back in (False, True):
        canvas.saveState()
        if back:
            canvas.translate(width, 0)
            canvas.scale(-1, 1)
        canvas.drawImage(str(ARTWORK), 0, 0, width=width, height=height)
        canvas.restoreState()
        canvas.showPage()
    canvas.save()
    stream.seek(0)
    return PdfReader(stream)


def build(source, destination):
    source, destination = Path(source), Path(destination)
    if hashlib.md5(source.read_bytes()).hexdigest() not in {
        "37cda96aff3a1db383edc68aa57f8bea",  # Monthly (2), revised lines.
        "935179c0c9aa766f4c0918aafe9c5595",  # Weekly (3), revised lines.
    }:
        raise ValueError("Source differs from the inspected two-page Personal masters")
    reader = PdfReader(source)
    if len(reader.pages) != 2:
        raise ValueError("Expected a two-page spread")
    width, height = 269.25, 484.5  # Same Personal dimensions as LCALPSH6.
    for page in reader.pages:
        # Normalize the origin without changing the artwork's scale.
        x, y = float(page.mediabox.left), float(page.mediabox.bottom)
        page.add_transformation(Transformation().translate(-x, -y))
        page.mediabox = RectangleObject([0, 0, width, height])
        page.cropbox = RectangleObject([0, 0, width, height])
    writer = PdfWriter()
    covers = endpapers(width, height)
    writer.add_page(covers.pages[0])
    for _ in range(29):
        for page in reader.pages:
            writer.add_page(page)
    writer.add_page(covers.pages[1])
    if destination.exists():
        raise FileExistsError("Preserve the existing production PDF before replacing it")
    destination.parent.mkdir(parents=True, exist_ok=True)
    with destination.open("xb") as stream:
        writer.write(stream)
    print(f"Created {destination}: 60 pages, 30 sheets, 29 spreads")


if __name__ == "__main__":
    build(*sys.argv[1:])
