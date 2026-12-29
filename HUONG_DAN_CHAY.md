# Hướng dẫn chạy Trợ lý học tập ảo

| Bạn muốn | Làm theo |
|---|---|
| Mở nhanh trên máy chưa cài gì | [Cách 1: bấm đúp `mo-app.bat`](#cách-1-mở-nhanh-không-cần-laragon) |
| Chạy như trong báo cáo (Laragon, Redis, ChromaDB) | [Cách 2: Laragon](#cách-2-laragon) |
| Đưa lên mạng để người khác vào được | [Cách 3: Vercel](#cách-3-đưa-lên-vercel) |

## Cấu trúc thư mục

| Thư mục | Nội dung |
|---|---|
| `tro-ly-hoc-tap/` | Website Laravel 12 (giao diện, đăng nhập, quản lý môn học, tài liệu, hội thoại) |
| `ai-service/` | AI Service Python FastAPI (nạp tài liệu, tìm kiếm lai, gọi Gemini) |
| `mo-app.bat`, `mo-app.ps1` | Mở app trên máy không có Laragon |
| `deploy-vercel.ps1` | Triển khai lên Vercel |
| `Bao_cao_do_an.docx`, `Thuyet_trinh_do_an.pptx` | Báo cáo và slide thuyết trình |
| `TroLyHocTapAo.mdj` | Sơ đồ StarUML của bản tháng 11/2026 (chưa có 3 bảng mới) |

## Cách 1: mở nhanh, không cần Laragon

Cần có: Windows 10/11, Python 3.11 trở lên, Internet.

1. Bấm đúp `mo-app.bat`.
2. Lần đầu, dán Gemini API key khi được hỏi (lấy miễn phí tại https://aistudio.google.com/apikey). Bỏ trống thì app vẫn mở nhưng chưa hỏi đáp được.
3. Chờ vài phút: lần đầu script tải PHP và MySQL (khoảng 280 MB) vào thư mục `.cong-cu`, không cài gì vào Windows. Những lần sau mở trong chưa đến nửa phút.
4. Trình duyệt tự mở http://127.0.0.1:8000. Đăng nhập bằng tài khoản mẫu bên dưới.
5. Dùng xong, quay lại cửa sổ đen và nhấn **Enter** để tắt.

Cách này lưu vector trong MySQL và tạo embedding bằng API Gemini nên không phải tải mô hình nặng. Dữ liệu nằm ở `.cong-cu\mysql-data`; xóa thư mục này là mất hết dữ liệu đã nhập.

Nếu báo cổng bận: `powershell -ExecutionPolicy Bypass -File .\mo-app.ps1 -CongWeb 8010 -CongAI 8011 -CongDb 3317`

## Cách 2: Laragon

`C:\laragon\www\tro-ly-hoc-tap` là liên kết (junction) trỏ tới `D:\Study\DoAn1\tro-ly-hoc-tap`, nên Laragon tự tạo tên miền **http://tro-ly-hoc-tap.test**.

### Lần đầu cài đặt (đã làm sẵn)

1. Tạo CSDL `tro_ly_hoc_tap` (utf8mb4_unicode_ci) và chạy `php artisan migrate:fresh --seed`.
2. Tạo môi trường Python `ai-service\.venv` và cài `requirements-local.txt` (gồm cả ChromaDB và mô hình embedding cục bộ).
3. **Bạn cần tự làm:** mở `ai-service\.env`, dán Gemini API key vào dòng `GEMINI_API_KEY=` (lấy key tại https://aistudio.google.com/apikey).

### Cập nhật từ bản tháng 11/2026

Sao lưu CSDL, rồi chạy một lần:

1. Trong `tro-ly-hoc-tap`: `composer install`, `php artisan migrate`, `npm install`, `npm run build`.
2. Trong `ai-service`: `.venv\Scripts\pip install -r requirements-local.txt`.
3. Tắt và mở lại `start-ai-service.bat`, `start-queue-worker.bat`.

Lệnh `migrate` giữ dữ liệu cũ: đánh giá "hữu ích" thành 5 sao, "không hữu ích" thành 1 sao.

### Mỗi lần chạy

1. Mở Laragon, bấm **Start All** (Apache + MySQL). Tên miền `tro-ly-hoc-tap.test` đã có trong file hosts.
2. Chạy `start-ai-service.bat` (cửa sổ AI Service, cổng 8001).
3. Chạy `start-queue-worker.bat` (tự bật Redis nếu chưa chạy, rồi xử lý job nạp tài liệu).
4. Mở http://tro-ly-hoc-tap.test

## Cách 3: đưa lên Vercel

Cần có: Node.js, tài khoản Vercel, tài khoản Aiven (MySQL miễn phí, vì Vercel không có MySQL) và Gemini API key.

**Bước 1. Tạo CSDL trên Aiven**

1. Đăng ký tại https://aiven.io, chọn **Create service** > **MySQL** > gói **Free**, chọn vùng gần Singapore nếu có.
2. Chờ trạng thái **Running**, mở **Overview** > **Connection information**, chép **Service URI** (bắt đầu bằng `mysql://`).

**Bước 2. Chạy script** trong thư mục dự án:

```powershell
powershell -ExecutionPolicy Bypass -File .\deploy-vercel.ps1
```

Script mở trình duyệt để bạn đăng nhập Vercel, rồi hỏi: Service URI, Gemini API key, email và mật khẩu quản trị viên, mật khẩu cho tài khoản mẫu (Enter để bỏ qua), Gmail gửi thư (Enter để bỏ qua). Cuối cùng script in ra địa chỉ website.

**Bước 3. Thử trên mạng:** đăng nhập quản trị viên, tạo môn, gán người dùng, tải một file dưới 4 MB, hỏi thử một câu và chấm sao.

Sửa mã xong muốn đưa lên lại, giữ nguyên cấu hình: thêm `-ChiCapNhat` vào cuối lệnh trên.

Khác với bản trên máy: file tối đa 4 MB, câu trả lời hiện một lần khi xong, tài liệu được xử lý ngay lúc tải lên. Nếu bỏ qua Gmail thì người dùng không tự đăng ký được (không nhận được thư xác minh); quản trị viên tạo tài khoản cho họ ở mục **Người dùng**.

## Tài khoản mẫu (mật khẩu: `password`)

| Email | Vai trò |
|---|---|
| admin@tlht.test | Quản trị viên |
| giangvien@tlht.test | Giảng viên môn CTDL |
| sinhvien@tlht.test | Sinh viên môn CTDL |

## Luồng thử nghiệm

1. Đăng nhập giảng viên > **Tài liệu** > tải file PDF/DOCX/PPTX của môn CTDL > chờ trạng thái **Sẵn sàng**.
2. Đăng nhập sinh viên > **Hỏi đáp** > chọn môn CTDL > **Hội thoại mới** > đặt câu hỏi.
3. Dưới câu trả lời, khung **Trích từ tài liệu** hiện nguyên văn phần đã dùng. Bấm `[1]`, `[2]` hoặc **Xem cả đoạn** để xem đoạn nguồn ở khung bên phải, phần trích được tô vàng.
4. Chấm 1–5 sao, ghi góp ý; bấm **Gợi ý câu hỏi ôn tập** để nhận 3 câu hỏi tiếp theo (tính một lượt hỏi).
5. Giảng viên và quản trị viên mở **Thống kê** để xem số lượt ở từng mức sao của từng môn; vào một môn rồi bấm mức sao để đọc các câu bị chấm ở mức đó; quản trị viên chỉnh tham số ở **Cấu hình** (gồm giới hạn câu hỏi mỗi ngày, mặc định 50 câu/người, 0 = không giới hạn).

## Quên mật khẩu / email

Website **gửi email thật qua Gmail SMTP** (email xác minh tài khoản và đặt lại mật khẩu). Cấu hình trong `tro-ly-hoc-tap\.env`: `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_USERNAME`/`MAIL_FROM_ADDRESS` = Gmail gửi, `MAIL_PASSWORD` = App Password 16 ký tự (myaccount.google.com/apppasswords). Sửa `.env` xong chạy `php artisan config:clear`.

Kiểm tra gửi mail (trong thư mục `tro-ly-hoc-tap`):

```
C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe artisan mail:test ten@vlute.edu.vn
```

Muốn quay lại hộp thư thử nghiệm **Mailpit** (không cần Internet, xem thư tại http://127.0.0.1:8025): đặt `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025` rồi `config:clear`. Bản `.env` cũ dùng Mailpit được lưu ở `.env.bak-mailpit`.

Tài khoản tự đăng ký phải bấm liên kết xác minh trong email mới dùng được; nhớ xem thư mục Spam.

## Chạy test

- Website, trong `tro-ly-hoc-tap`: `php vendor\bin\phpunit` (45 test, dùng SQLite trong bộ nhớ nên không đụng tới CSDL thật).
- AI Service, trong `ai-service`: `.venv\Scripts\pip install pytest`, rồi `.venv\Scripts\python -X utf8 -m pytest` (21 test, không gọi Gemini).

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
| `mo-app.bat` báo thiếu Python | Cài Python tại https://www.python.org/downloads (tick **Add python.exe to PATH**) rồi chạy lại |
| Bản Vercel báo lỗi CSDL sau một thời gian không dùng | Vào Aiven xem dịch vụ MySQL còn **Running** không; nếu đã tắt thì bấm **Power on** |
| Tài liệu đứng ở "Chờ xử lý" | Chưa chạy `start-queue-worker.bat` hoặc Redis chưa bật |
| "Không kết nối được AI Service" | Chưa chạy `start-ai-service.bat` |
| "Chưa khai báo GEMINI_API_KEY" | Dán key vào `ai-service\.env` rồi chạy lại AI Service (hoặc mở lại `mo-app.bat`) |
| Lỗi 401 từ AI Service | `AI_INTERNAL_KEY` (Laravel) và `INTERNAL_KEY` (ai-service) phải giống nhau |
| Sửa giao diện không thấy thay đổi | Chạy `npm run build` trong `tro-ly-hoc-tap` |
| Không vào được `tro-ly-hoc-tap.test` | Laragon chưa ghi được file hosts: chạy Laragon bằng *Run as administrator* rồi Reload Apache, hoặc tự thêm dòng `127.0.0.1 tro-ly-hoc-tap.test` vào `C:\Windows\System32\drivers\etc\hosts` (mở Notepad bằng quyền admin) |
| Gemini báo 404 / 503 | Model không còn hoặc đang quá tải: đổi `GEMINI_MODEL` trong `ai-service\.env` (đã chạy tốt: `gemini-3.6-flash`, `gemini-3.5-flash`, `gemini-flash-lite-latest`) rồi chạy lại AI Service |
