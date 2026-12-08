# Thiết kế và khắc phục theo Đề tài 15

## 1. Đối chiếu đề bài

| Yêu cầu giảng viên | Hiện thực trong bản này |
|---|---|
| Website cho Admin, Staff, User | Ba giá trị vai trò trong users; giao diện theo vai trò; quản trị đổi vai trò. |
| Ma trận quyền theo vai trò và sở hữu | Trang Ma trận quyền, hồ sơ có user_id, phân công assigned_to và chia sẻ chỉ đọc. |
| Kiểm tra quyền tại máy chủ | core.php kiểm tra phiên; authorization.php tập trung chính sách; actions.php kiểm tra mọi lệnh ghi. |
| Tài khoản mẫu | Công cụ CLI demo tạo bốn tài khoản với mật khẩu ngẫu nhiên và hồ sơ minh họa. |
| Hợp lệ được chấp nhận, ngoài quyền bị từ chối | tests/run.php gửi yêu cầu HTTP thật, so mã HTTP và trạng thái dữ liệu; có ca dương và ca âm. |
| Website và kịch bản kiểm chứng | Toàn bộ mã nguồn, công cụ cài đặt, ma trận, kịch bản và bằng chứng đi kèm. |
| Công nghệ đề xuất | PHP phù hợp danh sách ngôn ngữ; SQLite được giữ từ hệ thống cũ, khác MySQL/SQL Server gợi ý. Cần xác nhận yêu cầu môi trường nếu giảng viên bắt buộc DBMS cụ thể. |

## 2. Những gì đã thay so với mã cũ nhận được

Bản mã cũ có hai vai trò Admin/User và kiểm tra chủ sở hữu ở các lệnh sửa/xóa. Không nên khẳng định mã cũ chắc chắn có lỗi IDOR ở các lệnh đó nếu chưa có bằng chứng. Điểm chưa đáp ứng đề bài là thiếu Staff/phân công, chưa có ma trận ba vai trò và phần Sandbox gán PASS/FAIL theo lựa chọn chế độ mô phỏng.

Bản mới bổ sung vai trò Staff, kiểm tra quyền đọc chi tiết theo ID, kiểm tra danh sách theo quyền, kiểm tra lại actor khi ghi, thu hồi phiên và bài kiểm thử tích hợp thực tế. Kết quả mô phỏng cũ được giữ trong database cho tương thích lịch sử nhưng không hiển thị thành bằng chứng kiểm thử mới.

## 3. Luồng xử lý

1. `index.php` là điểm vào HTTP duy nhất. Tên trang nằm trong danh sách cho phép.
2. `includes/core.php` đọc tài khoản từ database, kiểm tra trạng thái và phiên bản quyền ở mỗi yêu cầu.
3. Các trang quản trị gọi `requireAdmin()` trước khi đọc dữ liệu quản trị.
4. `visibleRecords()` giới hạn ngay trong câu SQL trước khi dựng danh sách.
5. Chi tiết hồ sơ gọi `requireRecord(id, 'read')`; sửa/xóa/chia sẻ gọi cùng chính sách với đúng hành động.
6. Mỗi thao tác ghi có transaction, lấy khóa ghi SQLite rồi đọc lại tài khoản. Kiểm tra quyền và thay đổi dữ liệu nằm trong cùng transaction.
7. Quyền không thỏa dẫn đến AppError 403; transaction được rollback, sau đó ghi nhật ký từ chối và dừng dựng trang.

Định danh hồ sơ chỉ dùng để tìm đối tượng, không phải bằng chứng tài khoản được phép truy cập.

## 4. Ví dụ lỗi và cách phòng tránh

Đoạn dưới là **ví dụ minh họa cách viết có thể gây IDOR**, không phải endpoint đang bật trong website:

```php
// Thiếu kiểm tra quyền: chỉ biết ID không đồng nghĩa có quyền sửa.
$stmt = $pdo->prepare('UPDATE records SET content=? WHERE id=?');
$stmt->execute([$content, $id]);
```

Nguyên tắc được áp dụng trong mã thật:

```php
$id = postId();
requireRecord($id, 'edit');
q('UPDATE records SET title=?,content=?,updated_at=CURRENT_TIMESTAMP WHERE id=?',
  [input('title', 200), input('content', 10000), $id]);
```

Lệnh trên chạy bên trong transaction đã khóa ghi và xác minh lại tài khoản; `canRecord()` chỉ cho Admin, chủ sở hữu hoặc Staff đang được phân công sửa. Người chỉ được chia sẻ quyền đọc bị từ chối. Không dùng một biến `role` hoặc `user_id` do trình duyệt gửi để quyết định quyền.

Prepared statements bảo vệ cấu trúc câu SQL, nhưng không tự quyết định ai được phép sửa hàng dữ liệu; do đó vẫn cần kiểm tra quyền đối tượng.

## 5. Các biện pháp nền tảng còn giữ

| Biện pháp | Mã liên quan / ý nghĩa |
|---|---|
| Băm mật khẩu | password_hash/password_verify, không lưu mật khẩu thô. |
| CSRF | Token ngẫu nhiên trong phiên, so sánh hash_equals, kiểm tra mọi POST kể cả đăng nhập. |
| Chặn XSS khi hiển thị | htmlspecialchars cho dữ liệu và thuộc tính; không chèn dữ liệu người dùng thành HTML hoạt động. |
| Truy vấn tham số | PDO prepare/execute; tên bảng/cột nội bộ cố định. |
| Cookie và phiên | HttpOnly, SameSite=Strict, secure khi HTTPS, strict session, đổi ID khi đăng nhập/đổi mật khẩu. |
| Thu hồi phiên | auth_version đổi khi đổi quyền/trạng thái/mật khẩu; kiểm tra mới từ DB. |
| Hết hạn | 30 phút không hoạt động hoặc 8 giờ tổng thời gian phiên; heartbeat không kéo dài idle. |
| Giới hạn đăng nhập | 5 lần sai/email hoặc 30 lần sai/IP trong 15 phút; kiểm tra và ghi thất bại dưới khóa ghi SQLite. |
| Thao tác nguy hiểm | POST + CSRF; xóa cần xác nhận; User không được thay owner/role qua trường ẩn. |
| Headers | CSP chỉ nguồn cùng website, nosniff, chống nhúng iframe, no-store, no-referrer. |
| Dữ liệu ngoài webroot | SQLite, sessions, backups, báo cáo test lưu trong secureaccess_data. |
| Giới hạn thực hành | Chỉ localhost; CLI hỗ trợ thiết lập nhưng không chạy từ HTTP. |

## 6. Dữ liệu và nâng cấp

Các bảng chính: `users`, `records`, `personal_shares`, `reports`, `audit_logs`, `login_attempts`. Bảng `security_tests` cũ được lưu lại để không mất dữ liệu, không dùng làm số ca PASS thật.

Migration sử dụng `PRAGMA user_version`, tạo bản sao nhất quán bằng `VACUUM INTO`, đổi bảng users theo quy trình SQLite (tắt FK trước transaction, tạo bảng mới, sao chép, đổi tên, kiểm tra FK, commit rồi bật lại). Tài khoản/mật khẩu không được tạo lại từ đầu. Các trường tùy chỉnh chưa hỗ trợ làm migration dừng để tránh mất dữ liệu.

`tests/migration.php` kiểm tra dữ liệu cũ, shares, hash, trạng thái khóa, AUTOINCREMENT, index/trigger, bản sao và rollback khi có khóa ngoại lỗi. `tests/cli.php` kiểm tra thu hồi phân công cũ khi Staff được nâng lên Admin qua công cụ cục bộ.

## 7. Phạm vi và giới hạn

- Đây là đồ án trên laptop cục bộ. Chưa chuẩn bị triển khai internet, email khôi phục mật khẩu, HTTPS public, MFA hoặc vận hành nhiều máy chủ.
- Admin được quyền đọc tất cả hồ sơ theo chính sách đã định nghĩa; không phải mọi tài khoản đều chỉ được đọc của mình.
- Nhật ký trong SQLite là bằng chứng thực hành, không phải hệ thống lưu log chống sửa đổi bởi người có quyền quản lý máy/DB.
- Người điều khiển máy chủ có thể dùng CLI/database; đây là phạm vi quản trị được tin cậy. Quyền web không bảo vệ khỏi việc chính quản trị hệ điều hành sửa file.
- Khóa tài khoản chặn yêu cầu tiếp theo, không thể thu hồi dữ liệu đã tải hoặc sao chép trước đó. Yêu cầu đã được chấp nhận trước thời điểm thu hồi có thể hoàn tất.
- Danh sách hiển thị tối đa 200 mục gần nhất; đây là giới hạn giao diện đồ án, không phải phân trang đầy đủ cho dữ liệu lớn.
- Kiểm thử được thực thi với PHP 8.4.28 trong môi trường dựng. Cần chạy lại trên Apache/PHP XAMPP của sinh viên và thu bằng chứng từ máy nộp bài.
- SQLite được giữ để tương thích bản đang dùng; không tuyên bố đã đáp ứng yêu cầu MySQL/SQL Server nếu giảng viên quy định bắt buộc.

## 8. Nguồn tham khảo chính thức

- [OWASP Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html): quyền tối thiểu, mặc định từ chối, kiểm tra quyền từng yêu cầu, kiểm thử tích hợp.
- [OWASP IDOR Prevention Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Insecure_Direct_Object_Reference_Prevention_Cheat_Sheet.html): kiểm tra quan hệ giữa tài khoản và đối tượng, thử nhiều tài khoản có phạm vi quyền khác nhau.
- [PHP password_hash](https://www.php.net/manual/en/function.password-hash.php): băm mật khẩu bằng API chuẩn.
- [SQLite ALTER TABLE](https://www.sqlite.org/lang_altertable.html): quy trình thay đổi cấu trúc bảng và kiểm tra khóa ngoại.

