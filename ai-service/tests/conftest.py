"""Kiểm thử không cần MySQL, mô hình embedding hay Gemini: các phần đó được thay bằng bản giả."""
import os
import sys
from pathlib import Path

os.environ.update(INTERNAL_KEY="khoa-test", GEMINI_API_KEY="", VECTOR_STORE="mysql", DATABASE_URL="")
sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
