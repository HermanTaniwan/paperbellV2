import tempfile
import sys
from pathlib import Path

from pypdf import PdfReader
from reportlab.pdfgen import canvas
from PIL import Image, ImageChops
from reportlab.lib.utils import ImageReader
import pdfplumber

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from tools.prepare_label_pdf import A6_HEIGHT_POINTS, MM_TO_POINTS, PAPER_WIDTH_POINTS, prepare_label


def source_pdf(path: Path, height_mm: float, content_depth_mm: float) -> None:
    page_height = height_mm * MM_TO_POINTS
    output = canvas.Canvas(str(path), pagesize=(PAPER_WIDTH_POINTS, page_height))
    output.drawString(10, page_height - 15, "SHIPPING LABEL")
    output.drawString(10, page_height - content_depth_mm * MM_TO_POINTS, "END OF LABEL")
    output.save()


def assert_grayscale_images(page) -> None:
    for image in page.images:
        red, green, blue = image.image.convert("RGB").split()
        assert ImageChops.difference(red, green).getbbox() is None
        assert ImageChops.difference(red, blue).getbbox() is None


with tempfile.TemporaryDirectory(prefix="paperbell-a6-label-") as directory:
    root = Path(directory)

    long_source = root / "long.pdf"
    long_output = root / "long-ready.pdf"
    source_pdf(long_source, 375, 370)
    prepare_label(str(long_source), str(long_output), 2, "a6")
    long_pages = PdfReader(str(long_output)).pages
    assert len(long_pages) == 2
    assert all(abs(float(page.mediabox.width) - PAPER_WIDTH_POINTS) < 0.1 for page in long_pages)
    assert all(abs(float(page.mediabox.height) - A6_HEIGHT_POINTS) < 0.1 for page in long_pages)
    assert sum(len(list(page.images)) for page in long_pages) == 0

    short_source = root / "short.pdf"
    short_output = root / "short-ready.pdf"
    source_pdf(short_source, 148, 35)
    prepare_label(str(short_source), str(short_output), 2, "a6")
    short_pages = PdfReader(str(short_output)).pages
    assert len(short_pages) == 1
    assert sum(len(list(page.images)) for page in short_pages) > 0
    for page in short_pages:
        assert_grayscale_images(page)

    colors_source = root / "colors.pdf"
    colors_output = root / "colors-ready.pdf"
    output = canvas.Canvas(str(colors_source), pagesize=(PAPER_WIDTH_POINTS, A6_HEIGHT_POINTS))
    output.setFillColorRGB(1, 0, 0)
    output.drawString(10, 400, "JNE WARNING")
    output.setFillColorCMYK(1, 0, 0, 0)
    output.rect(180, 380, 20, 15, fill=1, stroke=0)
    logo = Image.new("RGB", (8, 8), "blue")
    output.drawImage(ImageReader(logo), 210, 380, 15, 15)
    output.drawInlineImage(logo, 230, 380, 15, 15)
    output.drawImage(ImageReader(Image.new("RGBA", (8, 8), (255, 0, 0, 128))),
                     250, 380, 15, 15, mask="auto")
    output.setFillColorRGB(0, 0, 0)
    for y, label in [(380, "A5 6 Lubang"), (360, "B5 26 lubang"),
                     (340, "36 lubang / 126 lubang / 20 lubang")]:
        output.drawString(10, y, label)
    # Embedded subset fonts and text split across show operators occur in marketplace PDFs.
    from reportlab.pdfbase import pdfmetrics
    from reportlab.pdfbase.ttfonts import TTFont
    import reportlab
    pdfmetrics.registerFont(TTFont("FixtureVera", str(Path(reportlab.__file__).parent / "fonts" / "Vera.ttf")))
    output.beginForm("variant")
    output.setFont("FixtureVera", 10)
    text = output.beginText(10, 320)
    text.textOut("6 ")
    text.textOut("lubang")
    output.drawText(text)
    output.endForm()
    output.doForm("variant")
    text = output.beginText(10, 300)
    text.setFont("Helvetica", 10)
    text._code.append("[(26 ) -25 (lubang)] TJ")
    output.drawText(text)
    output.save()
    prepare_label(str(colors_source), str(colors_output), 2, "a6")
    with pdfplumber.open(colors_output) as pdf:
        chars = pdf.pages[0].chars
        red = "".join(c["text"] for c in chars if c["non_stroking_color"] == (1, 0, 0))
        blue = "".join(c["text"] for c in chars if c["non_stroking_color"] == (0, 0, 1))
        black = "".join(c["text"] for c in chars if c["non_stroking_color"] in (0, (0,), (0, 0, 0)))
        assert red == "6 Lubang6 lubang", red
        assert blue == "26 lubang26 lubang", blue
        assert "36 lubang / 126 lubang / 20 lubang" in black, black
        for character in chars:
            color = character["non_stroking_color"]
            assert isinstance(color, (int, float)) or len(color) == 1 or color in ((1, 0, 0), (0, 0, 1)), color
        assert all(isinstance(rect["non_stroking_color"], (int, float)) for rect in pdf.pages[0].rects)
        with pdfplumber.open(colors_source) as original:
            original_chars = original.pages[0].chars
            assert len(chars) == len(original_chars)
            for before, after in zip(original_chars, chars):
                assert before["text"] == after["text"]
                assert abs(after["x0"] - (before["x0"] * 0.75 + 5 * MM_TO_POINTS)) < 0.01, (before["text"], before["x0"], after["x0"])
                assert abs(after["top"] - (before["top"] * 0.75 + 2 * MM_TO_POINTS)) < 0.01
    source_text = PdfReader(colors_source).pages[0].extract_text()
    output_text = PdfReader(colors_output).pages[0].extract_text()
    assert source_text.split() == output_text.split(), (source_text, output_text)
    assert_grayscale_images(PdfReader(colors_output).pages[0])

print("A6 label preparation tests passed")
