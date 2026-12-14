# Kiểm thử quyền truy cập bằng HTTP thật

Thư mục này phục vụ **Đề tài 15: Kiểm thử và khắc phục lỗi người dùng truy cập dữ liệu không thuộc quyền của mình**. Bộ HTTP gồm **61 ca** khi chạy đầy đủ. Bộ kiểm thử không cho chọn trước kết quả PASS/FAIL. Mỗi kết quả được tính từ mã HTTP, dữ liệu phản hồi và trạng thái cơ sở dữ liệu sau thao tác.

## Chạy trên Windows với XAMPP

1. Mở thư mục `C:\xampp\htdocs\SecureAccess` bằng VS Code.
2. Mở **Terminal → New Terminal**. Nếu dùng PowerShell, chạy:

```powershell
cd C:\xampp\htdocs\SecureAccess
& "C:\xampp\php\php.exe" .\tests\run.php
```

3. Chờ đến dòng tổng kết `Tổng: ...; PASS: ...; FAIL: ...; ERROR: ...`.
4. Đăng nhập website bằng Admin, mở **Kiểm chứng phân quyền** để xem báo cáo mới nhất. Có thể mở `C:\xampp\secureaccess_data\test-results\latest.csv` bằng Excel để đưa bảng kiểm thử vào báo cáo đồ án.

Nếu dùng Command Prompt thay vì PowerShell:

```bat
cd /d C:\xampp\htdocs\SecureAccess
C:\xampp\php\php.exe tests\run.php
```

PHP CLI cần `pdo_sqlite`, `proc_open` và `stream_socket_client`. Đây là các khả năng PHP sử dụng để mở DB, khởi chạy máy chủ thử riêng và gửi yêu cầu HTTP; không cần cài Python, Node.js, Composer hay công cụ kiểm thử bên ngoài. Nếu máy báo thiếu `pdo_sqlite`, kiểm tra `php.ini` của đúng PHP trong XAMPP. Nếu `proc_open` bị tắt, bộ kiểm thử dừng và báo lỗi, không tự tạo kết quả PASS.

## Bộ kiểm thử hoạt động như thế nào?

`run.php` tạo một thư mục tạm có tên `secureaccess-tests-...`, tạo DB SQLite riêng, sinh sáu tài khoản mẫu với mật khẩu ngẫu nhiên trong bộ nhớ, rồi chạy một PHP server tại `127.0.0.1` trên cổng trống. Mỗi tài khoản dùng cookie độc lập. Toàn bộ phép thử gửi HTTP vào `index.php` và thực thi chính mã ứng dụng được bàn giao.

DB đang dùng của bạn **không được mở, đọc hoặc chỉnh sửa bởi bộ HTTP này**. Thư mục dữ liệu chính chỉ nhận các file kết quả trong `test-results`. Máy chủ thử tự dừng và thư mục dữ liệu tạm tự xóa sau khi chạy. Mật khẩu mẫu, cookie, CSRF token và nội dung hồ sơ không được đưa vào JSON/CSV kết quả.

| Nhóm | Nội dung được kiểm chứng |
|---|---|
| Xác thực | Các tài khoản hợp lệ đăng nhập; người chưa đăng nhập không xem hồ sơ. |
| Giới hạn đăng nhập | Năm lần sai theo tài khoản dẫn tới giới hạn ở lần tiếp theo; tài khoản khác vẫn đăng nhập được khi chưa chạm ngưỡng IP. |
| Quyền sở hữu | Tạo/sửa/xóa hồ sơ của mình; giả `user_id`, `owner_id`, `assigned_to` không chuyển quyền. |
| IDOR | Đổi mã trên URL, POST sửa/xóa hồ sơ người khác; kiểm tra dữ liệu không bị đọc hoặc thay đổi. |
| Chia sẻ | Chỉ đọc; không sửa/xóa/chia sẻ tiếp; thu hồi có hiệu lực với cookie cũ; khóa chủ sở hữu tạm dừng chia sẻ. |
| Phân công | Staff đọc/sửa hồ sơ được giao; không xóa/chia sẻ hồ sơ người khác; đổi nhân viên/thu hồi có hiệu lực ngay. |
| Vai trò | User/Staff không gọi trực tiếp chức năng Admin; Admin thực hiện được thao tác tương ứng. |
| Phiên | Khóa, mở khóa, hạ vai trò và đổi mật khẩu không để phiên cũ giữ quyền. |
| Bảo vệ yêu cầu | POST thiếu CSRF bị 403; GET không xóa dữ liệu; xóa cần xác nhận. |
| Báo cáo | Báo cáo có chủ sở hữu; chỉ Admin đánh dấu đã xử lý. |
| Nhật ký | Yêu cầu bị chặn được ghi lại; Admin xem được nhật ký; khóa ngoại vẫn hợp lệ. |
| Loại bỏ mô phỏng | Gửi lại action `test` cũ bị từ chối; thêm `mode=secure` vào URL không tạo kết quả PASS. |

Một tài khoản có thể nhận nhiều quyền độc lập. Ví dụ, Staff vừa được giao xử lý vừa được chia sẻ chỉ đọc: sau khi Admin thu hồi phân công, tài khoản vẫn xem được nhờ chia sẻ, nhưng không sửa được. Bộ kiểm thử kiểm tra đúng quy tắc này.

## Đọc kết quả

- **PASS:** phản hồi và trạng thái dữ liệu cùng khớp với mong đợi.
- **FAIL:** phép thử chạy xong nhưng kết quả không đúng chính sách quyền đã định.
- **ERROR:** phép thử không hoàn tất, ví dụ máy chủ thử không chạy hoặc bước chuẩn bị bị lỗi.

Mã thoát CLI: `0` khi toàn bộ ca đạt; `1` khi có FAIL/ERROR trong các ca; `2` khi lỗi chuẩn bị hoặc lưu báo cáo. Không sử dụng số lần PASS để kết luận website đã an toàn trước mọi loại tấn công.

Mỗi lượt tạo:

- `latest.json`: toàn bộ kết quả mới nhất để Admin xem trên web.
- `latest.csv`: bảng có mã ca, mô tả, mong đợi, thực tế, kết quả, bằng chứng.
- `<run_id>.json`: bản lưu riêng của lượt chạy.

Thời gian trong báo cáo là **UTC** và tên lượt chạy là duy nhất. Trường `source_sha256` nhận diện bảy file lõi định tuyến, kiểm tra quyền và cấu hình DB được ghi trong `source_files`; website so sánh để cảnh báo khi các file này đã đổi kể từ lần kiểm thử. Đây không phải chữ ký chống giả mạo của người có quyền sửa file trên máy.

Báo cáo chỉ khẳng định kết quả trên mã nguồn và môi trường ghi trong file. Cần chạy lại trên máy XAMPP của bạn sau khi cài hoặc sửa mã. Bộ HTTP dùng PHP built-in server, vì vậy cấu hình Apache như `.htaccess` cần được kiểm tra riêng theo hướng dẫn bàn giao.

## Tùy chọn

Đổi nơi lưu kết quả; phải là thư mục ngoài website:

```powershell
& "C:\xampp\php\php.exe" .\tests\run.php --output-dir="C:\xampp\secureaccess_data\test-results"
```

Giữ thư mục thử để xem `server.log` khi có lỗi:

```powershell
& "C:\xampp\php\php.exe" .\tests\run.php --keep-fixture
```

Đường dẫn thư mục tạm được in sau cùng. Sau khi chẩn đoán, có thể xóa riêng thư mục `secureaccess-tests-...` được thông báo. Không sửa DB thật để làm một ca kiểm thử chuyển thành PASS.

## Kiểm tra nâng cấp dữ liệu cũ

Bộ kiểm tra riêng xác nhận chuyển từ schema hai vai trò sang ba vai trò mà vẫn giữ dữ liệu cũ:

```powershell
& "C:\xampp\php\php.exe" .\tests\migration.php
```

Nó dùng DB tạm riêng để đối chiếu dữ liệu, khóa ngoại, sao lưu và tính lặp lại của quá trình nâng cấp. Kết quả nâng cấp và kết quả HTTP là hai loại bằng chứng khác nhau; không gộp số ca một cách gây nhầm lẫn.

## Tệp trong thư mục

- `run.php`: điều phối, HTTP client, các ca kiểm thử và xuất báo cáo.
- `fixture.php`: tạo tài khoản và hồ sơ thử trong DB tạm.
- `server-router.php`: dùng cùng router giới hạn tài nguyên của ứng dụng.
- `migration.php`: kiểm tra nâng cấp schema SQLite cũ.
- `cli.php`: kiểm tra việc thu hồi phân công khi đổi vai trò qua CLI; chạy bằng `php tests/cli.php`.

Các script chỉ được chạy bằng PHP CLI; truy cập bằng trình duyệt bị chặn.
