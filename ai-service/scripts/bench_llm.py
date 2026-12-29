"""Đo thời gian trả lời của các model Gemini với một prompt RAG mẫu.

Chạy: .venv\\Scripts\\python.exe -X utf8 scripts\\bench_llm.py gemini-3.6-flash gemini-3.5-flash
"""
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from google import genai  # noqa: E402
from google.genai import types  # noqa: E402

from app import config  # noqa: E402

client = genai.Client(api_key=config.GEMINI_API_KEY, http_options=types.HttpOptions(
    timeout=90_000, retry_options=types.HttpRetryOptions(attempts=1)))
context = Path(__file__).resolve().parents[2].joinpath("tai-lieu-mau", "CTDL_Chuong3_Sap_xep.md").read_text(encoding="utf-8")
prompt = f"<context>\n[1] {context}\n</context>\n\nCâu hỏi: Quick Sort có độ phức tạp trung bình và xấu nhất là bao nhiêu?"

for model in sys.argv[1:]:
    t = time.time()
    first = None
    try:
        for part in client.models.generate_content_stream(model=model, contents=prompt,
                                                          config=types.GenerateContentConfig(temperature=0.2)):
            if part.text and first is None:
                first = time.time() - t
        print(f"{model}: token đầu {first:.1f}s, xong {time.time() - t:.1f}s")
    except Exception as e:
        print(f"{model}: LỖI sau {time.time() - t:.1f}s: {str(e)[:120]}")
