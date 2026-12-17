"""Encode actual QR drawing pixels as PNG and independently scan the PNG."""
import ctypes as c
import ctypes.util
import io
import sys

from PIL import Image

library = ctypes.util.find_library("zbar")
if not library:
    raise SystemExit("Install the ZBar shared library (libzbar0 on Debian).")
zbar = c.CDLL(library)


def bind(name, result, *args):
    fn = getattr(zbar, "zbar_" + name)
    fn.restype = result
    fn.argtypes = args
    return fn


ptr = c.c_void_p
uint = c.c_uint
create_scanner = bind("image_scanner_create", ptr)
destroy_scanner = bind("image_scanner_destroy", None, ptr)
create_image = bind("image_create", ptr)
destroy_image = bind("image_destroy", None, ptr)
set_format = bind("image_set_format", None, ptr, c.c_ulong)
set_size = bind("image_set_size", None, ptr, uint, uint)
set_data = bind("image_set_data", None, ptr, ptr, c.c_ulong, ptr)
scan = bind("scan_image", c.c_int, ptr, ptr)
first = bind("image_first_symbol", ptr, ptr)
get_type = bind("symbol_get_type", c.c_int, ptr)
get_data = bind("symbol_get_data", c.c_char_p, ptr)

expected = sys.argv[2]
raw_input = sys.stdin.buffer.read()
if sys.argv[1] == "--png":
    with Image.open(io.BytesIO(raw_input)) as png:
        assert png.format == "PNG", "Browser download is not PNG"
        assert png.width == png.height and 0 < png.width <= 1024
        image = png.convert("L")
    content = io.BytesIO(raw_input)
else:
    size = int(sys.argv[1])
    assert 0 < size <= 1024
    bitmap = Image.frombytes("L", (size, size), raw_input)
    content = io.BytesIO()
    bitmap.save(content, "PNG")
    image = Image.open(io.BytesIO(content.getvalue())).convert("L")
for variant in (image, image.resize((240, 240), Image.Resampling.BOX).transpose(Image.Transpose.ROTATE_90)):
    raw = c.create_string_buffer(variant.tobytes())
    scanner, handle = create_scanner(), create_image()
    try:
        assert scanner and handle
        set_format(handle, int.from_bytes(b"Y800", "little"))
        set_size(handle, *variant.size)
        set_data(handle, c.cast(raw, ptr), len(raw) - 1, None)
        assert scan(scanner, handle) == 1, "Expected exactly one QR symbol"
        symbol = first(handle)
        assert symbol and get_type(symbol) == 64, "Expected a QR code"
        assert get_data(symbol).decode("utf-8") == expected, "Decoded destination differs"
    finally:
        if handle:
            destroy_image(handle)
        if scanner:
            destroy_scanner(scanner)
sys.stdout.buffer.write(content.getvalue())
