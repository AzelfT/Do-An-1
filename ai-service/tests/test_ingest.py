import docx
import pymupdf
import pytest
from pptx import Presentation
from pptx.util import Inches

from app import ingest


def test_split_respects_size_and_overlap():
    text = "\n\n".join(" ".join(f"t{p}_{i}" for i in range(60)) for p in range(10))
    parts = ingest.split(text, size=150, overlap=20)
    assert len(parts) > 1
    assert all(len(p.split()) <= 150 + 20 for p in parts)
    assert parts[0].split()[-1] in parts[1].split()  # có phần chồng lấp


def test_docx_keeps_table_and_section(tmp_path):
    d = docx.Document()
    d.add_heading("Chương 1. Mở đầu", level=1)
    d.add_paragraph("Đoạn giới thiệu môn học có đủ độ dài để giữ lại.")
    t = d.add_table(rows=2, cols=2)
    for cell, text in zip([c for r in t.rows for c in r.cells], ["Thuật toán", "Độ phức tạp", "Quick Sort", "O(n log n)"]):
        cell.text = text
    d.save(tmp_path / "a.docx")
    [chunk] = ingest.build_chunks(str(tmp_path / "a.docx"), "a.docx")
    assert chunk["section"] == "Chương 1. Mở đầu"
    assert "Quick Sort | O(n log n)" in chunk["content"]


def test_pptx_reads_table_cells(tmp_path):
    p = Presentation()
    s = p.slides.add_slide(p.slide_layouts[5])
    s.shapes.title.text = "Bảng so sánh"
    t = s.shapes.add_table(1, 2, Inches(1), Inches(2), Inches(6), Inches(1)).table
    t.cell(0, 0).text, t.cell(0, 1).text = "Merge Sort", "ổn định và cần O(n)"
    p.save(tmp_path / "a.pptx")
    [chunk] = ingest.build_chunks(str(tmp_path / "a.pptx"), "a.pptx")
    assert chunk["page"] == 1 and "Merge Sort | ổn định và cần O(n)" in chunk["content"]


def test_pdf_repeated_header_and_footer_are_removed(tmp_path):
    d = pymupdf.open()
    for i in range(1, 7):
        page = d.new_page()
        page.insert_text((72, 40), "Giao trinh CTDL - VLUTE")
        page.insert_text((72, 200), f"Noi dung rieng cua phan {i} noi ve chu de so {i}.")
        page.insert_text((72, 800), f"Trang {i}")
    d.save(tmp_path / "a.pdf")
    chunks = ingest.build_chunks(str(tmp_path / "a.pdf"), "a.pdf")
    assert [c["page"] for c in chunks] == [1, 2, 3, 4, 5, 6]
    assert all("VLUTE" not in c["content"] and "Trang" not in c["content"] and "Noi dung rieng" in c["content"] for c in chunks)


def test_scanned_pdf_is_rejected_with_a_reason(tmp_path):
    d = pymupdf.open()
    d.new_page()
    d.save(tmp_path / "scan.pdf")
    with pytest.raises(ValueError, match="OCR"):
        ingest.build_chunks(str(tmp_path / "scan.pdf"), "scan.pdf")


def test_pptx_reads_speaker_notes(tmp_path):
    p = Presentation()
    s = p.slides.add_slide(p.slide_layouts[5])
    s.shapes.title.text = "Giới thiệu"
    s.notes_slide.notes_text_frame.text = "Đây là ghi chú quan trọng của giảng viên cho sinh viên."
    p.save(tmp_path / "notes.pptx")
    [chunk] = ingest.build_chunks(str(tmp_path / "notes.pptx"), "notes.pptx")
    assert "ghi chú quan trọng" in chunk["content"]


def test_long_markdown_table_keeps_header_when_split():
    header = "| Thuật toán | Trung bình | Xấu nhất |\n| --- | --- | --- |"
    rows = "\n".join(f"| Thuật_toán_{i} | O(n log n) | O(n^2) |" for i in range(30))
    parts = ingest.split(header + "\n" + rows, size=60, overlap=10)
    assert len(parts) > 1
    assert all(p.startswith("| Thuật toán |") for p in parts)
