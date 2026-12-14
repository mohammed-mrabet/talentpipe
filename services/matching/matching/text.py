"""Text extraction and normalisation."""

from __future__ import annotations

import io
import re
import unicodedata

from pypdf import PdfReader

MAX_PAGES = 10
MAX_CHARS = 60_000


class UnreadableCv(Exception):
    """The PDF has no extractable text (scanned image, encrypted, broken)."""


def extract_pdf_text(data: bytes) -> str:
    """Extracts the text of a PDF, bounded in pages and characters (no runaway on hostile files)."""
    try:
        reader = PdfReader(io.BytesIO(data))
        if reader.is_encrypted:
            raise UnreadableCv("encrypted PDF")
        parts: list[str] = []
        for page in reader.pages[:MAX_PAGES]:
            parts.append(page.extract_text() or "")
            if sum(map(len, parts)) > MAX_CHARS:
                break
    except UnreadableCv:
        raise
    except Exception as exc:  # pypdf raises many exception types on malformed files
        raise UnreadableCv(f"unreadable PDF: {type(exc).__name__}") from exc
    text = " ".join(parts)[:MAX_CHARS]
    if len(text.strip()) < 30:
        raise UnreadableCv("no extractable text (scanned document?)")
    return text


def normalize(text: str) -> str:
    """Lower case, no accents, single spaces; keeps characters meaningful in skill names (+ # . /)."""
    text = unicodedata.normalize("NFKD", text)
    text = "".join(c for c in text if not unicodedata.combining(c))
    text = text.lower()
    text = re.sub(r"[^a-z0-9+#./\- ]+", " ", text)
    return re.sub(r"\s+", " ", text).strip()


STOPWORDS = set(
    """a au aux avec ce ces dans de des du elle en et eux il je la le les leur lui ma mais me meme mes moi mon ne nos
    notre nous on ou par pas pour qu que qui sa se ses son sur ta te tes toi ton tu un une vos votre vous c d j l m n s t y
    etre avoir fait faire plus tres bien sans sous entre vers chez afin ainsi
    the and for with from that this you your our are was were will have has had not but into over under about
    of to in on at by an as is be or it its we they them their""".split()
)


def tokens(text: str) -> list[str]:
    return [t for t in normalize(text).split() if len(t) > 1 and t not in STOPWORDS and not t.isdigit()]
