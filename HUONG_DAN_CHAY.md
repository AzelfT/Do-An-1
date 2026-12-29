# Hướng dẫn chạy Trợ lý học tập ảo trên Laragon

## Cấu trúc thư mục

| Thư mục | Nội dung |
|---|---|
| `tro-ly-hoc-tap/` | Website Laravel 12 (giao diện, đăng nhập, quản lý môn học, tài liệu, hội thoại) |
| `ai-service/` | AI Service Python FastAPI (nạp tài liệu, tìm kiếm lai, gọi Gemini) |
| `TroLyHocTapAo.mdj` | Sơ đồ StarUML |
| `Bao_cao_do_an.docx` | Báo cáo |

`C:\laragon\www\tro-ly-hoc-tap` là liên kết (junction) trỏ tới `D:\Study\DoAn1\tro-ly-hoc-tap`, nên Laragon tự tạo tên miền **http://tro-ly-hoc-tap.test**.

## Lần đầu cài đặt (đã làm sẵn)

1. Tạo CSDL `tro_ly_hoc_tap` (utf8mb4_unicode_ci) và chạy `php artisan migrate:fresh --seed`.
2. Tạo môi trường Python `ai-service\.venv` và cài `requirements.txt`.
3. **Bạn cần tự làm:** mở `ai-service\.env`, dán Gemini API key vào dòng `GEMINI_API_KEY=` (lấy key tại https://aistudio.google.com/apikey).

## Mỗi lần chạy

1. Mở Laragon, bấm **Start All** (Apache + MySQL). Tên miền `tro-ly-hoc-tap.test` đã có trong file hosts.
2. Chạy `start-ai-service.bat` (cửa sổ AI Service, cổng 8001).
3. Chạy `start-queue-worker.bat` (tự bật Redis nếu chưa chạy, rồi xử lý job nạp tài liệu).
5. Mở http://tro-ly-hoc-tap.test

## Tài khoản mẫu (mật khẩu: `password`)

| Email | Vai trò |
|---|---|
| admin@tlht.test | Quản trị viên |
| giangvien@tlht.test | Giảng viên môn CTDL |
| sinhvien@tlht.test | Sinh viên môn CTDL |

## Luồng thử nghiệm

1. Đăng nhập giảng viên > **Tài liệu** > tải file PDF/DOCX/PPTX của môn CTDL > chờ trạng thái **Sẵn sàng**.
2. Đăng nhập sinh viên > **Hỏi đáp** > chọn môn CTDL > **Hội thoại mới** > đặt câu hỏi.
3. Bấm vào trích dẫn `[1]`, `[2]` để xem đoạn nguồn ở khung bên phải.
4. Giảng viên xem **Thống kê**; quản trị viên chỉnh tham số ở **Cấu hình** (gồm giới hạn câu hỏi mỗi ngày, mặc định 50 câu/người, 0 = không giới hạn).

## Quên mật khẩu / email

Website **gửi email thật qua Gmail SMTP** (email xác minh tài khoản và đặt lại mật khẩu). Cấu hình trong `tro-ly-hoc-tap\.env`: `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_USERNAME`/`MAIL_FROM_ADDRESS` = Gmail gửi, `MAIL_PASSWORD` = App Password 16 ký tự (myaccount.google.com/apppasswords). Sửa `.env` xong chạy `php artisan config:clear`.

Kiểm tra gửi mail (trong thư mục `tro-ly-hoc-tap`):

```
C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe artisan mail:test ten@vlute.edu.vn
```

Muốn quay lại hộp thư thử nghiệm **Mailpit** (không cần Internet, xem thư tại http://127.0.0.1:8025): đặt `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025` rồi `config:clear`. Bản `.env` cũ dùng Mailpit được lưu ở `.env.bak-mailpit`.

Tài khoản tự đăng ký phải bấm liên kết xác minh trong email mới dùng được; nhớ xem thư mục Spam.

## Đánh giá tự động (Chương 5)

Soạn câu hỏi vào `ai-service\eval\cau_hoi_mau.csv` (hoặc file CSV khác cùng cột), rồi chạy trong thư mục `ai-service`:

```
.venv\Scripts\python.exe -X utf8 eval\evaluate.py --course 1 --course-name "Cấu trúc dữ liệu và giải thuật"
```

Thêm `--no-llm` để chỉ đo truy xuất, `--csv duong_dan.csv` để dùng bộ câu hỏi khác. Kết quả chi tiết ghi vào `eval\ket_qua_*.csv`.

## Model Gemini

Mặc định `GEMINI_MODEL=gemini-3.1-flash-lite` (nhanh, khoảng 1–3 giây), tự chuyển sang `GEMINI_FALLBACK_MODELS=gemini-3.6-flash` khi model chính lỗi. Đo tốc độ các model: `.venv\Scripts\python.exe -X utf8 scripts\bench_llm.py gemini-3.1-flash-lite gemini-3.6-flash`.

## Đổi sang mô hình đúng báo cáo

Trong `ai-service\.env`: `EMBED_MODEL=BAAI/bge-m3`, `RERANK_ENABLED=true`, khởi động lại AI Service, rồi bấm **Xử lý lại** cho từng tài liệu (vector của mô hình mới được lưu vào collection riêng).

## Lỗi thường gặp

| Hiện tượng | Cách xử lý |
|---|---|
| Tài liệu đứng ở "Chờ xử lý" | Chưa chạy `start-queue-worker.bat` hoặc Redis chưa bật |
| "Không kết nối được AI Service" | Chưa chạy `start-ai-service.bat` |
| "Chưa khai báo GEMINI_API_KEY" | Dán key vào `ai-service\.env` rồi chạy lại AI Service |
| Lỗi 401 từ AI Service | `AI_INTERNAL_KEY` (Laravel) và `INTERNAL_KEY` (ai-service) phải giống nhau |
| Sửa giao diện không thấy thay đổi | Chạy `npm run build` trong `tro-ly-hoc-tap` |
| Không vào được `tro-ly-hoc-tap.test` | Laragon chưa ghi được file hosts: chạy Laragon bằng *Run as administrator* rồi Reload Apache, hoặc tự thêm dòng `127.0.0.1 tro-ly-hoc-tap.test` vào `C:\Windows\System32\drivers\etc\hosts` (mở Notepad bằng quyền admin) |
| Gemini báo 404 / 503 | Model không còn hoặc đang quá tải: đổi `GEMINI_MODEL` trong `ai-service\.env` (đã chạy tốt: `gemini-3.6-flash`, `gemini-3.5-flash`, `gemini-flash-lite-latest`) rồi chạy lại AI Service |
