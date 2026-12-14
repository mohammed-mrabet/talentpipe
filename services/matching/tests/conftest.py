import io

from reportlab.lib.pagesizes import A4
from reportlab.pdfgen import canvas


def make_pdf(text: str, encrypt: str | None = None) -> bytes:
    """A real PDF with extractable text (fictitious CVs for tests)."""
    buf = io.BytesIO()
    c = canvas.Canvas(buf, pagesize=A4, encrypt=encrypt)
    y = 800
    for line in text.splitlines() or [""]:
        c.drawString(40, y, line)
        y -= 16
        if y < 40:
            c.showPage()
            y = 800
    c.save()
    return buf.getvalue()
