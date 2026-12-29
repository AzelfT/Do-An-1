"""AI Service: API nội bộ cho Laravel (chỉ lắng nghe 127.0.0.1:8001).

Chạy:  uvicorn app.main:app --host 127.0.0.1 --port 8001
"""
import json
import time
from pathlib import Path

from fastapi import Depends, FastAPI, Header, HTTPException
from fastapi.concurrency import run_in_threadpool
from fastapi.responses import StreamingResponse
from pydantic import BaseModel, Field

from . import config, ingest, rag

app = FastAPI(title="Trợ lý học tập ảo - AI Service")


def require_key(x_internal_key: str = Header(default="")):
    if not config.INTERNAL_KEY or x_internal_key != config.INTERNAL_KEY:
        raise HTTPException(status_code=401, detail="Sai hoặc thiếu X-Internal-Key")


class IngestRequest(BaseModel):
    document_id: int
    course_id: int
    file_path: str
    file_name: str = ""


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


@app.get("/health")
def health():
    return {
        "status": "ok",
        "llm_model": config.GEMINI_MODEL,
        "llm_key": bool(config.GEMINI_API_KEY),
        "embed_model": config.EMBED_MODEL,
        "rerank": config.RERANK_ENABLED,
        "vectors": rag.collection().count(),
    }


@app.post("/ingest", dependencies=[Depends(require_key)])
async def ingest_document(req: IngestRequest):
    if not Path(req.file_path).is_file():
        raise HTTPException(status_code=400, detail=f"Không tìm thấy file: {req.file_path}")
    try:
        chunks = await run_in_threadpool(ingest.build_chunks, req.file_path, req.file_name)
        count = await run_in_threadpool(rag.index_document, req.document_id, req.course_id, chunks)
    except ValueError as e:
        raise HTTPException(status_code=422, detail=str(e))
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

            yield _sse("sources", [{"rank": i, "chunk_id": c["id"], "file": c["file"], "page": c["page"], "score": round(c["score"], 4)}
                                   for i, c in enumerate(chunks, start=1)])
            system, user = rag.build_prompt(req.course_name, query, history, chunks, req.system_prompt)
            answer, tokens = "", None
            for text, usage in rag.stream_answer(system, user, req.temperature):
                if text:
                    answer += text
                    yield _sse("token", {"text": text})
                tokens = usage or tokens
            yield _sse("done", {
                "answered": not answer.strip().startswith(config.NOT_FOUND),
                "rewritten_query": query,
                "latency_ms": int((time.time() - started) * 1000),
                "tokens_used": tokens,
            })
        except Exception as e:  # báo lỗi cho Laravel thay vì cắt luồng
            yield _sse("error", {"message": f"AI Service lỗi: {e}"})

    return StreamingResponse(events(), media_type="text/event-stream", headers={"Cache-Control": "no-cache"})
