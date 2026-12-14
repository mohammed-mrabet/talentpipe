import pytest

from matching.text import UnreadableCv, extract_pdf_text
from tests.conftest import make_pdf


def test_extracts_text_from_a_real_pdf():
    text = extract_pdf_text(make_pdf("Camille Exemple\nDeveloppeuse Symfony et Vue.js\nDocker, PostgreSQL"))
    assert "Symfony" in text and "PostgreSQL" in text


@pytest.mark.parametrize(
    "data",
    [b"not a pdf", b"%PDF-1.7 broken", make_pdf("")],
    ids=["garbage", "truncated", "no text (like a scanned CV)"],
)
def test_unreadable_files_are_reported_not_crashing(data):
    with pytest.raises(UnreadableCv):
        extract_pdf_text(data)


def test_encrypted_pdf_is_unreadable():
    with pytest.raises(UnreadableCv):
        extract_pdf_text(make_pdf("Secret CV with Symfony and Docker skills listed", encrypt="pw"))
