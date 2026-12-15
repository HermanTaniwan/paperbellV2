import io
import math
import re
import sys
import zlib
from pathlib import Path
from typing import Any

from PIL import Image, ImageChops
from pypdf import PdfReader, PdfWriter, Transformation
from pypdf._page import PageObject
from pypdf._cmap import get_encoding
from pypdf.generic import ArrayObject, ByteStringObject, ContentStream, DecodedStreamObject, DictionaryObject, FloatObject, NameObject, NumberObject
from pypdf.generic._image_xobject import _xobj_to_image
from reportlab.lib.utils import ImageReader
from reportlab.pdfgen import canvas


MM_TO_POINTS = 72 / 25.4
PAPER_WIDTH_POINTS = 105 * MM_TO_POINTS
PAPER_HEIGHT_POINTS = 182 * MM_TO_POINTS
A6_HEIGHT_POINTS = 148 * MM_TO_POINTS
LETTER_WIDTH_POINTS = 215.9 * MM_TO_POINTS
LETTER_HEIGHT_POINTS = 279.4 * MM_TO_POINTS
B6_WIDTH_POINTS = 128.02 * MM_TO_POINTS
B6_HEIGHT_POINTS = 182.12 * MM_TO_POINTS
REFERENCE_A6_HEIGHT_POINTS = 148 * MM_TO_POINTS
LABEL_SCALE = 0.72
LABEL_RIGHT_SHIFT_POINTS = 5 * MM_TO_POINTS
DEFAULT_TOP_MARGIN_MM = 2
PAGE_GAP_POINTS = 1.5 * MM_TO_POINTS
PROMO_BOTTOM_POINTS = 2 * MM_TO_POINTS
PROMO_GAP_POINTS = 0
CONTENT_PADDING_POINTS = 0.25 * MM_TO_POINTS
CONTINUATION_NOISE_LIMIT_POINTS = 7 * MM_TO_POINTS
MAX_SOURCE_PAGES = 20
PROMO_WHITE_THRESHOLD = 18
PROMO_IMAGE = Path(__file__).resolve().parents[1] / "assets" / "label-unboxing.jpeg"


def grayscale_label(page: PageObject) -> None:
    """Keep label vectors sharp while removing color from artwork and images."""
    converted = {}

    def gray_image(image: Image.Image) -> DecodedStreamObject:
        bitmap = image.convert("L")
        result = DecodedStreamObject()
        result.update({NameObject("/Type"): NameObject("/XObject"),
                       NameObject("/Subtype"): NameObject("/Image"),
                       NameObject("/Width"): NumberObject(bitmap.width),
                       NameObject("/Height"): NumberObject(bitmap.height),
                       NameObject("/ColorSpace"): NameObject("/DeviceGray"),
                       NameObject("/BitsPerComponent"): NumberObject(8)})
        result.set_data(bitmap.tobytes())
        if "A" in image.getbands():
            result[NameObject("/SMask")] = gray_image(image.getchannel("A"))
        return result.flate_encode()

    def gray_color(operands: Any) -> float:
        values = [float(value) for value in operands]
        if len(values) == 4:
            cyan, magenta, yellow, black = values
            values = [1 - min(1, ink + black) for ink in (cyan, magenta, yellow)]
        if len(values) == 3:
            return sum(value * weight for value, weight in zip(values, (0.299, 0.587, 0.114)))
        return values[0]

    def visit(container: Any, resources: Any, is_page: bool = False) -> None:
        stream = container.get_contents() if is_page else ContentStream(container, page.pdf)
        if stream is None:
            return
        operations = []
        for operands, operator in stream.operations:
            if operator in (b"rg", b"RG", b"k", b"K", b"sc", b"SC", b"scn", b"SCN") and operands and all(
                isinstance(value, (int, float)) for value in operands
            ):
                operations.append(([FloatObject(gray_color(operands))], b"G" if operator.isupper() else b"g"))
            elif operator in (b"cs", b"CS"):
                # All following numeric color values are converted to DeviceGray.
                operations.append(([NameObject("/DeviceGray")], operator))
            elif operator == b"INLINE IMAGE":
                # Let pypdf decode abbreviated inline image settings and filters.
                inline_page = PageObject.create_blank_page(width=1, height=1)
                inline_page[NameObject("/Resources")] = resources
                inline_stream = ContentStream(None, page.pdf)
                inline_stream.operations = [(operands, operator)]
                inline_page[NameObject("/Contents")] = inline_stream
                image = inline_page.images[0].image
                bitmap = image.convert("L")
                operations.append(({"settings": DictionaryObject({NameObject("/W"): NumberObject(bitmap.width),
                                                  NameObject("/H"): NumberObject(bitmap.height),
                                                  NameObject("/BPC"): NumberObject(8),
                                                  NameObject("/CS"): NameObject("/G"),
                                                  NameObject("/F"): NameObject("/Fl")}),
                                    "data": zlib.compress(bitmap.tobytes())}, operator))
            else:
                operations.append((operands, operator))
        stream.operations = operations
        if is_page:
            container[NameObject("/Contents")] = stream
        else:
            container.set_data(stream.get_data())
        for name, reference in list(resources.get("/XObject", {}).items()):
            item = reference.get_object()
            if id(item) in converted:
                resources["/XObject"][name] = converted[id(item)]
            elif item.get("/Subtype") == "/Image" and not item.get("/ImageMask"):
                _, _, image = _xobj_to_image(item)
                replacement = gray_image(image)
                converted[id(item)] = replacement
                resources["/XObject"][name] = replacement
            elif item.get("/Subtype") == "/Form":
                replacement = DecodedStreamObject()
                replacement.update({key: value for key, value in item.items()
                                    if key not in ("/Filter", "/DecodeParms", "/Length")})
                replacement.set_data(item.get_data())
                converted[id(item)] = replacement
                resources["/XObject"][name] = replacement
                visit(replacement, replacement.get("/Resources", resources))

    visit(page, page["/Resources"], True)


def color_hole_counts(page: PageObject) -> None:
    """Change only matching glyph colors, retaining fonts, positions and barcodes."""
    visited = set()
    forms = {}

    def recolor(container: Any, resources: Any, is_page: bool = False) -> None:
        if id(container) in visited:
            return
        visited.add(id(container))
        stream = container.get_contents() if is_page else ContentStream(container, page.pdf)
        if stream is None:
            return
        fonts = resources.get("/Font", {})
        font = None
        font_stack = []
        fill = [([FloatObject(0)], b"g")]
        stroke = [([FloatObject(0)], b"G")]
        original_colors = {}
        text = []
        glyphs = []
        strings = {}
        for operation_index, (operands, operator) in enumerate(stream.operations):
            if operator == b"q":
                font_stack.append((font, fill, stroke))
            elif operator == b"Q" and font_stack:
                font, fill, stroke = font_stack.pop()
            elif operator == b"Tf":
                font = get_encoding(fonts[operands[0]].get_object())
            elif operator in (b"g", b"rg", b"k", b"cs"):
                fill = [(operands, operator)]
            elif operator in (b"G", b"RG", b"K", b"CS"):
                stroke = [(operands, operator)]
            elif operator in (b"sc", b"scn"):
                fill = [entry for entry in fill if entry[1] not in (b"sc", b"scn")] + [(operands, operator)]
            elif operator in (b"SC", b"SCN"):
                stroke = [entry for entry in stroke if entry[1] not in (b"SC", b"SCN")] + [(operands, operator)]
            elif operator in (b"BT", b"ET", b"Tm", b"Td", b"TD", b"T*", b"Do"):
                text.append("\n")
                glyphs.append(None)
            if operator not in (b"Tj", b"TJ", b"'", b'"') or font is None:
                continue
            if operator in (b"'", b'"'):
                text.append("\n")
                glyphs.append(None)
            values = operands[0] if operator == b"TJ" else [operands[-1]]
            for value_index, value in enumerate(values):
                if not isinstance(value, (str, bytes)):
                    continue
                raw = value.original_bytes if hasattr(value, "original_bytes") else bytes(value)
                encoding, mapping = font
                try:
                    decoded = raw.decode(encoding) if isinstance(encoding, str) else "".join(encoding.get(c, chr(c)) for c in raw)
                    units = ([c.encode(encoding) for c in decoded] if isinstance(encoding, str)
                             else [bytes([c]) for c in raw])
                except (UnicodeError, LookupError):
                    continue
                if b"".join(units) != raw:
                    continue
                key = (operation_index, value_index)
                strings[key] = [(unit, None) for unit in units]
                original_colors[key] = fill + stroke
                for glyph_index, character in enumerate(decoded):
                    mapped = mapping.get(character, character)
                    text.extend(mapped)
                    glyphs.extend([(key, glyph_index)] * len(mapped))

        for match in re.finditer(r"(?<!\w)(26|6)\s*lubang\b", "".join(text), re.IGNORECASE):
            color = (1, 0, 0) if match[1] == "6" else (0, 0, 1)
            for glyph in glyphs[match.start():match.end()]:
                if glyph is not None:
                    key, index = glyph
                    strings[key][index] = (strings[key][index][0], color)

        def show_string(key: tuple, value: Any) -> list:
            units = strings.get(key, [])
            if not any(color is not None for _, color in units):
                return [([value], b"Tj")]
            result = []
            start = 0
            while start < len(units):
                color = units[start][1]
                end = start + 1
                while end < len(units) and units[end][1] == color:
                    end += 1
                if color is not None:
                    result.extend([([FloatObject(c) for c in color], b"rg"),
                                   ([FloatObject(c) for c in color], b"RG")])
                result.append(([ByteStringObject(b"".join(unit for unit, _ in units[start:end]))], b"Tj"))
                if color is not None:
                    result.extend(original_colors[key])
                start = end
            return result

        colored_operations = {index for (index, _), units in strings.items()
                              if any(color is not None for _, color in units)}
        operations = []
        for index, (operands, operator) in enumerate(stream.operations):
            if index in colored_operations:
                if operator == b'"':
                    operations.extend([([operands[0]], b"Tw"), ([operands[1]], b"Tc")])
                if operator in (b"'", b'"'):
                    operations.append(([], b"T*"))
                values = operands[0] if operator == b"TJ" else [operands[-1]]
                for value_index, value in enumerate(values):
                    if isinstance(value, (str, bytes)):
                        operations.extend(show_string((index, value_index), value))
                    else:
                        operations.append(([ArrayObject([value])], b"TJ"))
            else:
                operations.append((operands, operator))
        stream.operations = operations
        if is_page:
            container[NameObject("/Contents")] = stream
        else:
            container.set_data(stream.get_data())
        for name, reference in list(resources.get("/XObject", {}).items()):
            form = reference.get_object()
            if form.get("/Subtype") == "/Form":
                if id(form) in forms:
                    resources["/XObject"][name] = forms[id(form)]
                    continue
                decoded_form = DecodedStreamObject()
                decoded_form.update({key: value for key, value in form.items()
                                     if key not in ("/Filter", "/DecodeParms", "/Length")})
                decoded_form.set_data(form.get_data())
                forms[id(form)] = decoded_form
                resources["/XObject"][name] = decoded_form
                recolor(decoded_form, decoded_form.get("/Resources", resources))

    recolor(page, page["/Resources"], True)


def color_is_white(color: object) -> bool:
    if color is None:
        return False
    if isinstance(color, (int, float)):
        return float(color) >= 0.98
    if isinstance(color, (list, tuple)):
        values = [float(value) for value in color]
        if len(values) == 4:  # CMYK white contains no ink.
            return all(value <= 0.02 for value in values)
        return bool(values) and all(value >= 0.98 for value in values)
    return False


def object_is_visible(object_type: str, item: dict) -> bool:
    if object_type in ("char", "image"):
        return True
    if object_type == "line":
        return item.get("stroke", True) is not False and not color_is_white(
            item.get("stroking_color")
        )
    if object_type in ("rect", "curve"):
        fill_visible = item.get("fill", False) and not color_is_white(
            item.get("non_stroking_color")
        )
        stroke_visible = item.get("stroke", False) and not color_is_white(
            item.get("stroking_color")
        )
        return fill_visible or stroke_visible
    return True


def page_content_height(page: Any, page_height: float) -> float:
    """Return the visible content height measured down from the top edge."""
    bottoms = []
    for object_type in ("char", "line", "rect", "curve", "image"):
        for item in page.objects.get(object_type, []):
            if not object_is_visible(object_type, item):
                continue
            bottom = item.get("bottom")
            if bottom is not None:
                bottoms.append(float(bottom))
    if not bottoms:
        return 0
    return min(page_height, max(bottoms) + CONTENT_PADDING_POINTS)


def multiply_pdf_matrices(left: list[float], right: list[float]) -> list[float]:
    """Multiply two six-value PDF transformation matrices."""
    return [
        left[0] * right[0] + left[1] * right[2],
        left[0] * right[1] + left[1] * right[3],
        left[2] * right[0] + left[3] * right[2],
        left[2] * right[1] + left[3] * right[3],
        left[4] * right[0] + left[5] * right[2] + right[4],
        left[4] * right[1] + left[5] * right[3] + right[5],
    ]


def fast_text_content_height(page: PageObject) -> float:
    """Estimate visible content depth using pypdf's lightweight text visitor.

    Marketplace labels end with a text footer. Reading its transformed baseline
    avoids retaining the unused bottom of a one-page A6 document without the
    substantially slower pdfplumber layout pass.
    """
    page_height = float(page.mediabox.height)
    bottoms: list[float] = []

    def visit_text(
        text: str,
        current_matrix: list[float],
        text_matrix: list[float],
        _font: Any,
        font_size: float,
    ) -> None:
        if not text.strip():
            return
        matrix = multiply_pdf_matrices(text_matrix, current_matrix)
        vertical_scale = math.hypot(matrix[2], matrix[3])
        if vertical_scale <= 0:
            return
        # The transformed origin lies near the glyph baseline. Half the scaled
        # font size is a conservative estimate of the descender below it.
        bottom = page_height - matrix[5] + (float(font_size) * vertical_scale * 0.5)
        if 0 <= bottom <= page_height:
            bottoms.append(bottom)

    page.extract_text(visitor_text=visit_text)
    if not bottoms:
        return page_height
    return min(page_height, max(bottoms) + CONTENT_PADDING_POINTS)


def vertical_crop(
    source_page: PageObject, top_offset: float, crop_height: float
) -> PageObject:
    """Create a top-referenced vertical slice, preserving vector quality."""
    source_width = float(source_page.mediabox.width)
    source_height = float(source_page.mediabox.height)
    cropped_page = PageObject.create_blank_page(width=source_width, height=crop_height)
    cropped_page.merge_transformed_page(
        source_page,
        Transformation().translate(0, crop_height - source_height + top_offset),
        expand=False,
    )
    return cropped_page


def promo_image_and_aspect() -> tuple[ImageReader, float]:
    if not PROMO_IMAGE.is_file():
        raise RuntimeError(f"Gambar pemberitahuan unboxing tidak ditemukan: {PROMO_IMAGE}")

    with Image.open(PROMO_IMAGE) as source:
        bitmap = source.convert("RGB")
    white = Image.new("RGB", bitmap.size, "white")
    difference = ImageChops.difference(bitmap, white).convert("L")
    content_box = difference.point(
        lambda value: 255 if value > PROMO_WHITE_THRESHOLD else 0
    ).getbbox()
    if content_box and content_box[1] > 0:
        # Only trim the top: this is the edge that must touch the end of the
        # resi. Preserve the original horizontal alignment and bottom artwork.
        bitmap = bitmap.crop((0, content_box[1], bitmap.width, bitmap.height))

    image = ImageReader(bitmap.convert("L"))
    image_width, image_height = bitmap.size
    if image_width <= 0 or image_height <= 0:
        raise RuntimeError("Ukuran gambar pemberitahuan unboxing tidak valid")

    return image, image_height / image_width


def promo_overlay(
    image: ImageReader,
    rendered_x: float,
    rendered_y: float,
    rendered_width: float,
    rendered_height: float,
    page_width: float,
    page_height: float,
) -> PageObject:
    stream = io.BytesIO()
    overlay_canvas = canvas.Canvas(stream, pagesize=(page_width, page_height))
    overlay_canvas.drawImage(
        image,
        rendered_x,
        rendered_y,
        width=rendered_width,
        height=rendered_height,
        preserveAspectRatio=True,
        mask="auto",
    )
    overlay_canvas.save()
    stream.seek(0)
    return PdfReader(stream).pages[0]


def prepare_label(
    source_path: str,
    output_path: str,
    top_margin_mm: float = DEFAULT_TOP_MARGIN_MM,
    driver_page_mode: str = "custom",
) -> None:
    if top_margin_mm < 0 or top_margin_mm >= 20:
        raise ValueError("Margin atas harus antara 0 dan kurang dari 20 mm")
    if driver_page_mode not in ("custom", "letter", "b6", "a6"):
        raise ValueError("Mode halaman driver harus custom, letter, b6, atau a6")

    output_width = PAPER_WIDTH_POINTS
    output_height = PAPER_HEIGHT_POINTS
    if driver_page_mode == "letter":
        output_width = LETTER_WIDTH_POINTS
        output_height = LETTER_HEIGHT_POINTS
    elif driver_page_mode == "b6":
        output_width = B6_WIDTH_POINTS
        output_height = B6_HEIGHT_POINTS
    elif driver_page_mode == "a6":
        output_height = A6_HEIGHT_POINTS
    physical_left = max(0, (output_width - PAPER_WIDTH_POINTS) / 2)
    physical_bottom = 0 if driver_page_mode == "a6" else output_height - PAPER_HEIGHT_POINTS

    reader = PdfReader(source_path)
    if reader.is_encrypted:
        raise RuntimeError("PDF label terenkripsi tidak didukung")
    if not reader.pages:
        raise RuntimeError("PDF label tidak memiliki halaman")
    if len(reader.pages) > MAX_SOURCE_PAGES:
        raise RuntimeError(
            f"PDF label lebih dari {MAX_SOURCE_PAGES} halaman; tidak aman diproses otomatis"
        )

    promo_image, promo_aspect = promo_image_and_aspect()
    crop_heights = []
    if len(reader.pages) == 1:
        source_page = reader.pages[0]
        if source_page.rotation:
            source_page.transfer_rotation_to_content()
        crop_heights.append((source_page, fast_text_content_height(source_page)))
    else:
        import pdfplumber

        with pdfplumber.open(source_path) as layout_pdf:
            for index, source_page in enumerate(reader.pages):
                if source_page.rotation:
                    # Rotated marketplace labels are uncommon. Keeping the complete
                    # page avoids accidentally clipping content in a different axis.
                    source_page.transfer_rotation_to_content()
                    content_height = float(source_page.mediabox.height)
                else:
                    source_height = float(source_page.mediabox.height)
                    content_height = page_content_height(layout_pdf.pages[index], source_height)

                if index > 0 and content_height <= CONTINUATION_NOISE_LIMIT_POINTS:
                    continue
                crop_heights.append((source_page, max(content_height, CONTENT_PADDING_POINTS)))

    if not crop_heights:
        raise RuntimeError("PDF label tidak memiliki konten yang dapat dicetak")

    for source_page, _ in crop_heights:
        grayscale_label(source_page)
        color_hole_counts(source_page)

    max_source_width = max(float(page.mediabox.width) for page, _ in crop_heights)
    max_source_height = max(float(page.mediabox.height) for page, _ in crop_heights)
    if driver_page_mode == "a6":
        # Render the marketplace label at 75% of its natural size. Content that
        # still exceeds the physical A6 sheet is split vertically.
        base_scale = min(1.0, PAPER_WIDTH_POINTS / max_source_width) * 0.75
    else:
        reference_fit = min(
            PAPER_WIDTH_POINTS / max_source_width,
            REFERENCE_A6_HEIGHT_POINTS / max_source_height,
        )
        base_scale = reference_fit * LABEL_SCALE

    label_top = output_height - (top_margin_mm * MM_TO_POINTS)
    scale = base_scale
    if scale <= 0:
        raise RuntimeError("Skala gabungan resi tidak valid")

    page_bottom = physical_bottom + PROMO_BOTTOM_POINTS
    if label_top <= page_bottom:
        raise RuntimeError("Area cetak resi tidak valid")

    output_pages: list[PageObject] = []

    def new_output_page() -> PageObject:
        page = PageObject.create_blank_page(width=output_width, height=output_height)
        output_pages.append(page)
        return page

    output_page = new_output_page()
    cursor_top = label_top
    for index, (source_page, crop_height) in enumerate(crop_heights):
        full_page_height = label_top - page_bottom
        remaining_page_height = cursor_top - page_bottom
        rendered_crop_height = crop_height * scale
        if (
            rendered_crop_height <= full_page_height
            and rendered_crop_height > remaining_page_height
        ):
            output_page = new_output_page()
            cursor_top = label_top

        consumed_height = 0.0
        while consumed_height < crop_height - 0.01:
            available_height = cursor_top - page_bottom
            if available_height <= 0.01:
                output_page = new_output_page()
                cursor_top = label_top
                available_height = cursor_top - page_bottom

            slice_height = min(crop_height - consumed_height, available_height / scale)
            cropped_page = vertical_crop(source_page, consumed_height, slice_height)
            rendered_width = float(cropped_page.mediabox.width) * scale
            rendered_height = slice_height * scale
            horizontal_space = max(0, PAPER_WIDTH_POINTS - rendered_width)
            left_offset = physical_left + min(LABEL_RIGHT_SHIFT_POINTS, horizontal_space)
            bottom_offset = cursor_top - rendered_height
            output_page.merge_transformed_page(
                cropped_page,
                Transformation().scale(scale, scale).translate(left_offset, bottom_offset),
                expand=False,
            )
            cursor_top = bottom_offset
            consumed_height += slice_height

            if consumed_height < crop_height - 0.01:
                output_page = new_output_page()
                cursor_top = label_top

        if index < len(crop_heights) - 1:
            if cursor_top - PAGE_GAP_POINTS <= page_bottom:
                output_page = new_output_page()
                cursor_top = label_top
            else:
                cursor_top -= PAGE_GAP_POINTS

    promo_width = max_source_width * scale
    promo_height = promo_width * promo_aspect
    promo_x = physical_left + min(
        LABEL_RIGHT_SHIFT_POINTS,
        max(0, PAPER_WIDTH_POINTS - promo_width),
    )
    promo_y = cursor_top - PROMO_GAP_POINTS - promo_height
    if promo_y < page_bottom - 0.1 and driver_page_mode != "a6":
        output_page = new_output_page()
        promo_y = label_top - promo_height
    if promo_y < page_bottom - 0.1 and driver_page_mode != "a6":
        raise RuntimeError("Gambar pemberitahuan unboxing melebihi tinggi kertas 182 mm")
    if promo_y >= page_bottom - 0.1:
        promo_y = max(page_bottom, promo_y)
        output_page.merge_page(
            promo_overlay(
                promo_image,
                promo_x,
                promo_y,
                promo_width,
                promo_height,
                output_width,
                output_height,
            )
        )
    writer = PdfWriter()
    for output_page in output_pages:
        writer.add_page(output_page)
    with open(output_path, "wb") as output:
        writer.write(output)


if __name__ == "__main__":
    if len(sys.argv) not in (3, 4, 5):
        raise SystemExit(
            "usage: prepare_label_pdf.py source.pdf output.pdf [top_margin_mm] [custom|letter|b6|a6]"
        )
    prepare_label(
        sys.argv[1],
        sys.argv[2],
        float(sys.argv[3]) if len(sys.argv) >= 4 else DEFAULT_TOP_MARGIN_MM,
        sys.argv[4] if len(sys.argv) == 5 else "custom",
    )
