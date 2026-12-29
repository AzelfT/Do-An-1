import json

import pytest
from fastapi.testclient import TestClient

from app import config, rag
from app.main import app

client = TestClient(app)
KEY = {"X-Internal-Key": "khoa-test"}
CHUNKS = [{"id": 11, "file": "ctdl.pdf", "page": 4, "section": "Chương 3", "score": 0.9,
           "content": "Quick Sort chọn một chốt.\n\nĐộ phức tạp trung bình của Quick Sort là O(n log n)."}]


def events(body: str) -> list[tuple[str, object]]:
    out = []
    for block in body.strip().split("\n\n"):
        name, data = block.split("\n", 1)
        out.append((name[7:], json.loads(data[6:])))
    return out


@pytest.mark.parametrize("headers", [{}, {"X-Internal-Key": "sai"}])
def test_every_endpoint_needs_the_internal_key(headers):
    calls = [client.get("/health", headers=headers), client.delete("/documents/1", headers=headers),
             client.post("/chat", json={"course_id": 1, "question": "x"}, headers=headers),
             client.post("/suggest", json={"chunk_ids": [1]}, headers=headers),
             client.post("/quiz", json={"course_id": 1}, headers=headers),
             client.post("/summarize", json={"document_id": 1}, headers=headers),
             client.post("/ingest", data={"document_id": 1, "course_id": 1}, files={"file": ("a.txt", b"x")}, headers=headers)]
    assert [r.status_code for r in calls] == [401] * 7


def test_chat_streams_sources_tokens_quotes_done(monkeypatch):
    monkeypatch.setattr(rag, "retrieve", lambda *a: CHUNKS)
    monkeypatch.setattr(rag, "stream_answer", lambda *a: iter([("Trung bình là ", None), ("O(n log n) [1].", 50)]))
    ev = events(client.post("/chat", json={"course_id": 1, "question": "Độ phức tạp trung bình?"}, headers=KEY).text)
    assert [e for e, _ in ev] == ["sources", "token", "token", "quotes", "done"]
    assert ev[0][1][0]["section"] == "Chương 3"
    assert ev[3][1] == [{"rank": 1, "chunk_id": 11, "quote": "Độ phức tạp trung bình của Quick Sort là O(n log n)."}]
    assert ev[4][1]["answered"] is True and ev[4][1]["tokens_used"] == 50


def test_refusal_has_no_quote(monkeypatch):
    monkeypatch.setattr(rag, "retrieve", lambda *a: CHUNKS)
    monkeypatch.setattr(rag, "stream_answer", lambda *a: iter([(config.NOT_FOUND + " về cây AVL.", 9)]))
    ev = dict(events(client.post("/chat", json={"course_id": 1, "question": "AVL?"}, headers=KEY).text))
    assert ev["quotes"] == [] and ev["done"]["answered"] is False


def test_ingest_receives_the_uploaded_file(monkeypatch):
    got = {}
    monkeypatch.setattr(rag, "index_document", lambda d, c, chunks: got.update(d=d, c=c, text=chunks[0]["content"]) or len(chunks))
    r = client.post("/ingest", data={"document_id": 5, "course_id": 2}, headers=KEY,
                    files={"file": ("Bài 1.txt", "Nội dung bài học đủ dài để giữ lại.".encode())})
    assert r.json() == {"num_chunks": 1} and got == {"d": 5, "c": 2, "text": "Nội dung bài học đủ dài để giữ lại."}
    bad = client.post("/ingest", data={"document_id": 5, "course_id": 2}, headers=KEY, files={"file": ("a.exe", b"x")})
    assert bad.status_code == 422 and "không hỗ trợ" in bad.json()["detail"]


def test_rrf_prefers_items_found_by_both_searches():
    assert rag.rrf([[1, 2, 3], [3, 4]])[0] == 3


def test_parse_questions_accepts_only_a_list_of_strings():
    assert rag.parse_questions('```json\n["A?", "B?", 3, "C?", "D?"]\n```') == ["A?", "B?", "C?"]
    assert rag.parse_questions("không có gì") == []


def test_fallback_model_is_used_when_the_main_model_fails(monkeypatch):
    class Models:
        def generate_content_stream(self, model, **_):
            if model == config.GEMINI_MODEL:
                raise RuntimeError("503")
            return iter([type("P", (), {"text": "ok", "usage_metadata": None})()])

    monkeypatch.setattr(rag, "llm", lambda: type("C", (), {"models": Models()})())
    assert [t for t, _ in rag.stream_answer("s", "u", 0.2)] == ["ok"]


def test_rrf_scores_returns_actual_fused_scores():
    scores = dict(rag.rrf_scores([[1, 2, 3], [3, 4]], k=60))
    assert scores[3] == pytest.approx(1 / 63 + 1 / 61)
    assert scores[3] > scores[1]


def test_index_document_rolls_back_new_chunks_if_vector_add_fails(monkeypatch):
    from app import db, vectorstore

    deleted_db, deleted_vec = [], []

    class FakeStore:
        def add(self, *a):
            raise RuntimeError("vector store down")

        def delete_ids(self, ids):
            deleted_vec.extend(ids)

    monkeypatch.setattr(rag, "embed_passages", lambda texts: [[0.1, 0.2] for _ in texts])
    monkeypatch.setattr(db, "get_chunk_ids", lambda doc_id: [10, 11])
    monkeypatch.setattr(db, "insert_chunks", lambda *a: [20, 21])
    monkeypatch.setattr(db, "delete_chunks_by_ids", lambda ids: deleted_db.extend(ids))
    monkeypatch.setattr(vectorstore, "store", lambda: FakeStore())

    with pytest.raises(RuntimeError, match="vector store down"):
        rag.index_document(1, 1, [{"content": "a"}, {"content": "b"}])
    # Chỉ dọn id mới (20, 21); id cũ (10, 11) còn nguyên
    assert deleted_db == [20, 21]
    assert deleted_vec == [20, 21]


def test_parse_quiz_and_endpoints(monkeypatch):
    raw = json.dumps([
        {"question": "Quick Sort trung bình?", "options": ["O(n)", "O(n log n)", "O(n^2)", "O(1)"],
         "correct_index": 1, "explanation": "Chia đôi mảng.", "source_rank": 1},
        {"question": "Sai số đáp án", "options": ["A", "B"], "correct_index": 0},
        {"question": "Sai index", "options": ["A", "B", "C", "D"], "correct_index": 5},
    ])
    parsed = rag.parse_quiz(f"```json\n{raw}\n```", CHUNKS)
    assert len(parsed) == 1
    assert parsed[0]["correct_index"] == 1 and parsed[0]["source_file"] == "ctdl.pdf"

    monkeypatch.setattr(rag, "generate_quiz", lambda **kw: parsed)
    r = client.post("/quiz", json={"course_id": 1, "course_name": "CTDL", "num_questions": 5}, headers=KEY)
    assert r.status_code == 200 and len(r.json()["questions"]) == 1

    monkeypatch.setattr(rag, "summarize_document", lambda *a: "### 1. Ý chính\nQuick Sort")
    r2 = client.post("/summarize", json={"document_id": 1, "document_name": "ctdl.pdf"}, headers=KEY)
    assert r2.status_code == 200 and "Ý chính" in r2.json()["summary"]
