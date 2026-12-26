"""Extract the requested calendar size so the print document has one paper size."""
import sys
from pypdf import PdfReader, PdfWriter


def prepare_calendar(source, output, paper):
    if paper not in ('A5', 'B5'):
        raise ValueError('Calendar paper must be A5 or B5')
    page = PdfReader(source).pages[0 if paper == 'A5' else 1]
    expected = (148, 210) if paper == 'A5' else (182, 257)
    for box in (page.mediabox, page.cropbox):
        dimensions = sorted(float(v) * float(page.get('/UserUnit', 1)) * 25.4 / 72
                            for v in (box.width, box.height))
        if any(abs(actual - target) > 1 for actual, target in zip(dimensions, expected)):
            raise ValueError(f'Calendar page does not match {paper}: {dimensions}')
    writer = PdfWriter()
    writer.add_page(page)
    with open(output, 'wb') as stream:
        writer.write(stream)


if __name__ == '__main__':
    prepare_calendar(*sys.argv[1:])
