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
             client.post("/ingest", data={"document_id": 1, "course_id": 1}, files={"file": ("a.txt", b"x")}, headers=headers)]
    assert [r.status_code for r in calls] == [401] * 5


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
