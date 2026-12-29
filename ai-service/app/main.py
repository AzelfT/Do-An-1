"""AI Service: API nội bộ cho Laravel (chỉ lắng nghe 127.0.0.1:8001).

Chạy:  uvicorn app.main:app --host 127.0.0.1 --port 8001
"""
import hmac
import json
import tempfile
import time
from pathlib import Path

from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, UploadFile
from fastapi.concurrency import run_in_threadpool
from fastapi.responses import StreamingResponse
from pydantic import BaseModel, Field

from . import config, ingest, quotes, rag, vectorstore

app = FastAPI(title="Trợ lý học tập ảo - AI Service")


def require_key(x_internal_key: str = Header(default="")):
    if not config.INTERNAL_KEY or not hmac.compare_digest(x_internal_key.encode(), config.INTERNAL_KEY.encode()):
        raise HTTPException(status_code=401, detail="Sai hoặc thiếu X-Internal-Key")


class HistoryItem(BaseModel):
    role: str
    content: str


class ChatRequest(BaseModel):
    course_id: int
    course_name: str = ""
    question: str = Field(min_length=1, max_length=2000)
    history: list[HistoryItem] = []
    top_k: int = 20
    top_n: int = 5
    temperature: float = 0.2
    system_prompt: str = ""


class SuggestRequest(BaseModel):
    course_name: str = ""
    question: str = ""
    chunk_ids: list[int] = Field(min_length=1, max_length=10)


@app.get("/health", dependencies=[Depends(require_key)])
def health():
    try:
        vectors, error = vectorstore.store().count(), None
    except Exception as e:  # noqa: BLE001 - chưa có bảng / chưa nối được CSDL thì vẫn báo rõ thay vì lỗi 500
        vectors, error = None, type(e).__name__
    return {
        "status": "ok",
        "llm_model": config.GEMINI_MODEL,
        "llm_key": bool(config.GEMINI_API_KEY),
        "embed_model": config.EMBED_MODEL,
        "rerank": config.RERANK_ENABLED,
        "vector_store": config.VECTOR_STORE,
        "vectors": vectors,
        "vector_error": error,
    }


@app.post("/ingest", dependencies=[Depends(require_key)])
def ingest_document(document_id: int = Form(), course_id: int = Form(), file: UploadFile = File()):
    """Nhận file từ Laravel (multipart) nên hai ứng dụng không cần chung ổ đĩa."""
    name = file.filename or "tai-lieu"
    tmp = tempfile.NamedTemporaryFile(suffix=Path(name).suffix.lower(), delete=False)
    try:
        with tmp:
            while block := file.file.read(1024 * 1024):
                tmp.write(block)
        chunks = ingest.build_chunks(tmp.name, name)
        count = rag.index_document(document_id, course_id, chunks)
    except ValueError as e:
        raise HTTPException(status_code=422, detail=str(e))
    finally:
        Path(tmp.name).unlink(missing_ok=True)
    return {"num_chunks": count}


@app.delete("/documents/{document_id}", dependencies=[Depends(require_key)])
async def delete_document(document_id: int):
    await run_in_threadpool(rag.delete_document, document_id)
    return {"ok": True}


def _sse(event: str, data) -> str:
    return f"event: {event}\ndata: {json.dumps(data, ensure_ascii=False)}\n\n"


@app.post("/chat", dependencies=[Depends(require_key)])
def chat(req: ChatRequest):
    history = [h.model_dump() for h in req.history]

    def events():
        started = time.time()
        try:
            query = rag.rewrite_question(req.question, history)
            chunks = rag.retrieve(req.course_id, query, req.top_k, req.top_n)
            if not chunks:
                text = f"{config.NOT_FOUND} này. Bạn có thể hỏi lại cách khác hoặc liên hệ giảng viên."
                yield _sse("token", {"text": text})
                yield _sse("sources", [])
                yield _sse("done", {"answered": False, "rewritten_query": query,
                                    "latency_ms": int((time.time() - started) * 1000), "tokens_used": 0})
                return

            yield _sse("sources", [{"rank": i, "chunk_id": c["id"], "file": c["file"], "page": c["page"],
                                    "section": c["section"], "score": round(c["score"], 4)}
                                   for i, c in enumerate(chunks, start=1)])
            system, user = rag.build_prompt(req.course_name, query, history, chunks, req.system_prompt)
            answer, tokens = "", None
            for text, usage in rag.stream_answer(system, user, req.temperature):
                if text:
                    answer += text
                    yield _sse("token", {"text": text})
                tokens = usage or tokens
            answered = not answer.strip().startswith(config.NOT_FOUND)
            # Trích nguyên văn phần tài liệu ứng với từng [n], hiện ngay dưới câu trả lời
            yield _sse("quotes", quotes.extract(query, answer, chunks) if answered else [])
            yield _sse("done", {
                "answered": answered,
                "rewritten_query": query,
                "latency_ms": int((time.time() - started) * 1000),
                "tokens_used": tokens,
            })
        except Exception as e:  # báo lỗi cho Laravel thay vì cắt luồng
            yield _sse("error", {"message": f"AI Service lỗi: {e}"})

    return StreamingResponse(events(), media_type="text/event-stream", headers={"Cache-Control": "no-cache"})


@app.post("/suggest", dependencies=[Depends(require_key)])
def suggest(req: SuggestRequest):
    try:
        return {"questions": rag.suggest_questions(req.course_name, req.chunk_ids, req.question)}
    except Exception as e:
        raise HTTPException(status_code=502, detail=f"Không tạo được câu hỏi ôn tập: {e}")
