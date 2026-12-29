# Chương 3. Các thuật toán sắp xếp

## 3.1. Sắp xếp nổi bọt (Bubble Sort)

Sắp xếp nổi bọt duyệt mảng nhiều lần, mỗi lần so sánh hai phần tử kề nhau và đổi chỗ nếu chúng sai thứ tự. Sau mỗi lượt duyệt, phần tử lớn nhất còn lại sẽ "nổi" về cuối mảng.

Độ phức tạp thời gian của Bubble Sort là O(n^2) trong trường hợp trung bình và xấu nhất. Trường hợp tốt nhất (mảng đã có thứ tự, có dùng cờ kiểm tra đổi chỗ) là O(n). Bubble Sort là thuật toán sắp xếp ổn định và chỉ cần O(1) bộ nhớ phụ.

## 3.2. Sắp xếp chọn (Selection Sort)

Sắp xếp chọn tìm phần tử nhỏ nhất trong phần chưa sắp xếp rồi đưa về đầu. Thuật toán luôn thực hiện khoảng n^2/2 phép so sánh nên độ phức tạp là O(n^2) ở mọi trường hợp. Selection Sort không ổn định.

## 3.3. Sắp xếp nhanh (Quick Sort)

Quick Sort hoạt động theo chiến lược chia để trị. Thuật toán chọn một phần tử làm chốt (pivot), phân hoạch mảng thành hai phần: các phần tử nhỏ hơn chốt đứng trước, các phần tử lớn hơn chốt đứng sau, rồi sắp xếp đệ quy hai phần này.

Độ phức tạp trung bình của Quick Sort là O(n log n). Trường hợp xấu nhất là O(n^2), xảy ra khi chốt luôn là phần tử nhỏ nhất hoặc lớn nhất, ví dụ chọn phần tử đầu tiên trên mảng đã sắp xếp. Để tránh trường hợp xấu, có thể chọn chốt ngẫu nhiên hoặc chọn trung vị của ba phần tử. Quick Sort không ổn định và dùng O(log n) bộ nhớ cho ngăn xếp đệ quy.

## 3.4. Sắp xếp trộn (Merge Sort)

Merge Sort cũng dùng chiến lược chia để trị: chia mảng thành hai nửa, sắp xếp đệ quy từng nửa, sau đó trộn hai nửa đã sắp xếp thành một mảng có thứ tự.

Merge Sort có độ phức tạp O(n log n) ở mọi trường hợp và là thuật toán ổn định. Nhược điểm là cần thêm O(n) bộ nhớ phụ cho bước trộn.

## 3.5. So sánh

| Thuật toán | Trung bình | Xấu nhất | Ổn định | Bộ nhớ phụ |
|---|---|---|---|---|
| Bubble Sort | O(n^2) | O(n^2) | Có | O(1) |
| Selection Sort | O(n^2) | O(n^2) | Không | O(1) |
| Quick Sort | O(n log n) | O(n^2) | Không | O(log n) |
| Merge Sort | O(n log n) | O(n log n) | Có | O(n) |

Với dữ liệu lớn trong bộ nhớ, Quick Sort thường nhanh nhất trên thực tế. Khi cần tính ổn định hoặc sắp xếp danh sách liên kết, nên dùng Merge Sort.
