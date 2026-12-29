"""Đọc cấu hình từ file .env của AI Service."""
import os
import tempfile
from pathlib import Path
from urllib.parse import unquote, urlparse

from dotenv import load_dotenv

BASE_DIR = Path(__file__).resolve().parent.parent
load_dotenv(BASE_DIR / ".env")


def _bool(name: str, default: str = "false") -> bool:
    return os.getenv(name, default).strip().lower() in ("1", "true", "yes", "on")


INTERNAL_KEY = os.getenv("INTERNAL_KEY", "")

GEMINI_API_KEY = os.getenv("GEMINI_API_KEY", "")
GEMINI_MODEL = os.getenv("GEMINI_MODEL", "gemini-3.1-flash-lite")
# Model dự phòng, dùng khi model chính lỗi (404/503/quá thời gian) trước khi trả chữ nào
GEMINI_FALLBACK_MODELS = [m.strip() for m in os.getenv("GEMINI_FALLBACK_MODELS", "gemini-3.6-flash").split(",") if m.strip()]
GEMINI_TIMEOUT_MS = int(os.getenv("GEMINI_TIMEOUT_MS", "45000"))
# Còn model dự phòng thì chỉ chờ model đang gọi chừng này: có lúc Gemini treo tới hết giờ rồi mới báo lỗi
GEMINI_FALLBACK_AFTER_MS = int(os.getenv("GEMINI_FALLBACK_AFTER_MS", "20000"))


def _db() -> dict:
    """Kết nối MySQL: ưu tiên DATABASE_URL (mysql://user:pass@host:port/db), không có thì dùng các biến DB_*."""
    url = os.getenv("DATABASE_URL", "").strip()
    if url:
        u = urlparse(url)
        cfg = dict(host=u.hostname, port=u.port or 3306, database=u.path.lstrip("/"),
                   user=unquote(u.username or ""), password=unquote(u.password or ""))
    else:
        cfg = dict(host=os.getenv("DB_HOST", "127.0.0.1"), port=int(os.getenv("DB_PORT", "3306")),
                   database=os.getenv("DB_DATABASE", "tro_ly_hoc_tap"),
                   user=os.getenv("DB_USERNAME", "root"), password=os.getenv("DB_PASSWORD", ""))
    if _bool("DB_SSL"):  # MySQL trên mạng (Aiven...) bắt buộc TLS; có CA thì kiểm tra luôn chứng chỉ máy chủ
        pem = os.getenv("DB_SSL_CA_PEM", "").replace("\\n", "\n").strip()
        if pem:
            ca = Path(tempfile.gettempdir()) / "mysql-ca.pem"
            ca.write_text(pem + "\n", encoding="utf-8")
            cfg["ssl"] = {"ca": str(ca), "check_hostname": True, "verify_mode": "required"}
        else:
            cfg["ssl"] = {"check_hostname": False, "verify_mode": "none"}
    return cfg


DB = _db()

# Tên bắt đầu bằng "gemini-" thì gọi API embedding của Gemini, còn lại chạy cục bộ bằng sentence-transformers
EMBED_MODEL = os.getenv("EMBED_MODEL", "intfloat/multilingual-e5-small")
RERANK_ENABLED = _bool("RERANK_ENABLED")
RERANK_MODEL = os.getenv("RERANK_MODEL", "BAAI/bge-reranker-v2-m3")
RERANK_MIN_SCORE = float(os.getenv("RERANK_MIN_SCORE", "0.05"))
# Ngưỡng cosine tối thiểu khi tắt rerank (0 = tắt lọc). Tùy mô hình: gemini-embedding-001 (~0.5), e5-small (~0.75)
VECTOR_MIN_SCORE = float(os.getenv("VECTOR_MIN_SCORE", "0.0"))
MAX_UPLOAD_MB = int(os.getenv("MAX_UPLOAD_MB", "50"))

CHUNK_SIZE = int(os.getenv("CHUNK_SIZE", "350"))
CHUNK_OVERLAP = int(os.getenv("CHUNK_OVERLAP", "60"))

# Nơi lưu vector: chroma (thư mục cục bộ), mysql (bảng chunk_vectors, dùng khi máy chủ không giữ được file)
# hoặc none: service không nối CSDL, website tự lưu, tự tìm rồi gửi kèm các đoạn (CSDL chỉ mở cho website, ví dụ InfinityFree)
VECTOR_STORE = os.getenv("VECTOR_STORE", "chroma").strip().lower()
EMBED_DIM = int(os.getenv("EMBED_DIM", "768"))  # số chiều khi dùng embedding của Gemini
CHROMA_DIR = str((BASE_DIR / os.getenv("CHROMA_DIR", "./chroma_data")).resolve())

# Câu trả lời mở đầu bằng cụm này được coi là "không tìm thấy" (answered = false)
NOT_FOUND = "Tài liệu môn học chưa có thông tin"
