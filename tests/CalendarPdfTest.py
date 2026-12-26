import sys
import tempfile
import unittest
from pathlib import Path

from pypdf import PdfReader, PdfWriter

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools'))
from prepare_calendar_pdf import prepare_calendar


class CalendarPdfTest(unittest.TestCase):
    def test_selected_size_is_the_only_page_without_scaling(self):
        with tempfile.TemporaryDirectory() as directory:
            source = Path(directory) / 'mixed.pdf'
            writer = PdfWriter()
            for width, height in ((148, 210), (182, 257)):
                writer.add_blank_page(width=width * 72 / 25.4, height=height * 72 / 25.4)
            writer.write(source)
            for paper, index in (('A5', 0), ('B5', 1)):
                output = Path(directory) / f'{paper}.pdf'
                prepare_calendar(source, output, paper)
                result = PdfReader(output)
                self.assertEqual(len(result.pages), 1)
                self.assertEqual(result.pages[0].mediabox, PdfReader(source).pages[index].mediabox)

    def test_rejects_a5_in_b5_slot(self):
        with tempfile.TemporaryDirectory() as directory:
            source = Path(directory) / 'incorrect.pdf'
            writer = PdfWriter()
            for _ in range(2):
                writer.add_blank_page(width=148 * 72 / 25.4, height=210 * 72 / 25.4)
            writer.write(source)
            with self.assertRaisesRegex(ValueError, 'does not match B5'):
                prepare_calendar(source, Path(directory) / 'out.pdf', 'B5')


if __name__ == '__main__':
    unittest.main()
