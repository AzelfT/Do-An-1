from pathlib import Path

import pytest

from app import ingest, quotes

SAMPLE = Path(__file__).resolve().parents[2] / "tai-lieu-mau" / "CTDL_Chuong3_Sap_xep.md"


@pytest.fixture(scope="module")
def chunks():
    return [{"id": 100 + i, **c} for i, c in enumerate(ingest.build_chunks(str(SAMPLE), SAMPLE.name))]


def rank_of(chunks, phrase):
    return next(i for i, c in enumerate(chunks, start=1) if phrase in c["content"])


@pytest.mark.parametrize("question, claim, expected", [
    ("Quick Sort có độ phức tạp trung bình là bao nhiêu?", "Độ phức tạp trung bình của Quick Sort là O(n log n)", "Độ phức tạp trung bình của Quick Sort là O(n log n)"),
    ("Merge Sort cần bao nhiêu bộ nhớ phụ?", "Merge Sort cần thêm O(n) bộ nhớ phụ cho bước trộn", "cần thêm O(n) bộ nhớ phụ"),
    ("Làm sao tránh trường hợp xấu nhất của Quick Sort?", "Chọn chốt ngẫu nhiên hoặc trung vị của ba phần tử", "chọn chốt ngẫu nhiên"),
    ("Selection Sort có ổn định không?", "Selection Sort không phải là thuật toán ổn định", "Selection Sort không ổn định"),
])
def test_quote_is_verbatim_and_matches_the_claim(chunks, question, claim, expected):
    n = rank_of(chunks, expected)
    [q] = quotes.extract(question, f"{claim} [{n}].", chunks)
    assert q["rank"] == n and q["chunk_id"] == chunks[n - 1]["id"]
    assert expected in q["quote"]
    assert q["quote"] in chunks[n - 1]["content"]  # nguyên văn, không bị viết lại
    assert len(q["quote"]) <= quotes.MAX_CHARS


def test_each_citation_gets_the_text_before_it():
    c = quotes.claims("Bubble Sort có tính ổn định [1]. Quick Sort thì không ổn định chút nào [2], [3].")
    assert "Bubble" in c[1] and "Bubble" not in c[2]
    assert c[2] == c[3]


def test_invalid_rank_is_ignored_and_missing_citation_uses_first_source(chunks):
    assert [q["rank"] for q in quotes.extract("Merge Sort?", "Merge Sort ổn định [9].", chunks)] == [1]
    assert [q["rank"] for q in quotes.extract("Merge Sort?", "Merge Sort ổn định.", chunks)] == [1]
    assert quotes.extract("x", "y [1]", []) == []


def test_long_text_without_sentences_is_cut_at_a_word():
    content = "từ " * 400
    q = quotes.best_quote(content, "từ", "từ")
    assert len(q) <= quotes.MAX_CHARS and q in content


def test_quote_is_about_the_thing_that_was_asked():
    chunk = ("Merge Sort có độ phức tạp O(n log n) ở mọi trường hợp và là thuật toán ổn định.\n\n"
             "| Thuật toán | Trung bình | Xấu nhất |\n|---|---|---|\n| Quick Sort | O(n log n) | O(n^2) |\n| Merge Sort | O(n log n) | O(n log n) |")
    out = quotes.extract("Trường hợp xấu nhất của Quick Sort là bao nhiêu?",
                         "Trường hợp xấu nhất của thuật toán Quick Sort là O(n^2) [1].", [{"id": 5, "content": chunk}])
    assert out[0]["quote"] == "| Thuật toán | Trung bình | Xấu nhất |\n|---|---|---|\n| Quick Sort | O(n log n) | O(n^2) |"
