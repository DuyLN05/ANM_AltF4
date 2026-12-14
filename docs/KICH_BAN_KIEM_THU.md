# Kịch bản kiểm thử và trình diễn

## Chuẩn bị

1. Chạy `tools/setup.php demo` theo README; lưu mật khẩu mới in trong Terminal.
2. Mở hai trình duyệt hoặc hai hồ sơ trình duyệt độc lập. Một cửa sổ thường và một cửa sổ ẩn danh cũng đủ cho việc so sánh từng cặp tài khoản. **Hai tab thường cùng trình duyệt dùng chung phiên**, không đủ để đăng nhập hai tài khoản khác nhau.
3. Lấy ID hồ sơ thực tế trong Terminal hoặc danh sách trên web. Các ID không cố định.
4. Với mỗi ca, lưu: người thực hiện, hồ sơ, thao tác, kết quả mong đợi, kết quả thực tế, mã HTTP khi có và ảnh màn hình/nhật ký.

## Mười kịch bản trình diễn chính

| Mã | Thao tác | Mong đợi | Bằng chứng |
|---|---|---|---|
| M01 | User A mở và sửa hồ sơ riêng của A | Đọc thành công 200; lưu thành công 303 rồi xem nội dung mới | Ảnh hồ sơ và sự kiện RECORD_UPDATED |
| M02 | User B nhập đường dẫn chi tiết hồ sơ riêng của A | 403, không trả tiêu đề/nội dung hồ sơ riêng | Trang 403, log DENIED có record_id |
| M03 | User B gửi POST sửa/xóa với ID hồ sơ của A | 403; hồ sơ A không đổi | Kết quả tự động HTTP + trạng thái DB trước/sau |
| M04 | A chia sẻ hồ sơ cho B bằng email; B mở hồ sơ | B đọc được 200; không có quyền sửa/xóa/chia sẻ tiếp | Giao diện chỉ đọc; ca tự động thử POST bị 403 |
| M05 | A thu hồi chia sẻ; B tải lại | 403 nếu không có quyền độc lập khác | Log SHARE_REVOKED và DENIED |
| M06 | Admin phân công hồ sơ của A cho Staff; Staff mở/sửa | Đọc 200, lưu 303; chủ sở hữu vẫn là A | Giao diện Staff và trường chủ sở hữu |
| M07 | Staff thử xóa/chia sẻ hồ sơ của A được giao | 403; hồ sơ và danh sách người nhận không đổi | Ca tự động, log DENIED |
| M08 | Admin thu hồi phân công; Staff tải lại | 403 nếu không còn nguồn quyền khác | ASSIGNMENT_REVOKED rồi DENIED |
| M09 | User/Staff nhập `index.php?p=users` và thử POST đổi vai trò | GET và POST vượt quyền đều 403 | Ảnh 403 + bằng chứng tự động |
| M10 | Admin khóa tài khoản đang đăng nhập ở cửa sổ khác | Yêu cầu tiếp theo chuyển về đăng nhập; tab đang mở phát hiện ở lần kiểm tra phiên | USER_ACCESS_CHANGED và SESSION_REVOKED |

## Trình diễn IDOR dễ hiểu

1. Đăng nhập A, tạo hồ sơ “Hồ sơ riêng A”. Sao chép đường dẫn từ **Mở hồ sơ**. Ví dụ minh họa:

```text
http://localhost/SecureAccess/index.php?p=record&id=17
```

2. Đăng nhập B ở cửa sổ độc lập. Dán **đường dẫn thật vừa sao chép**.
3. Nếu chưa chia sẻ/phân công, trang phải trả **403 — Truy cập bị từ chối**. Không xuất hiện nội dung riêng của A.
4. Quay lại A: chia sẻ cho email của B. B tải lại cùng đường dẫn và đọc được.
5. A thu hồi chia sẻ. B tải lại lại và bị chặn.

Thử cùng một ID qua các trạng thái quyền chứng minh máy chủ kiểm tra quan hệ sở hữu/quyền; thay ID hoặc giấu ID không phải biện pháp bảo vệ chính.

## Thử POST sửa/xóa và giả vai trò

Để tránh phải cài công cụ khác, chạy bộ kiểm thử tích hợp:

```powershell
& "C:\xampp\php\php.exe" .\tests\run.php
```

Mã trong `tests/run.php` tự đăng nhập từng tài khoản, lấy CSRF token hợp lệ và gửi POST với ID của người khác. Như vậy 403 được kiểm chứng từ quyền đối tượng/thao tác, không chỉ do thiếu token. Runner đọc database thử nghiệm trước và sau để đảm bảo yêu cầu bị từ chối không sửa/xóa/chia sẻ dữ liệu.

Các ca phụ còn kiểm tra:

- User gửi `role=admin` khi đăng ký hoặc `user_id` của người khác khi tạo/sửa hồ sơ: máy chủ chỉ ghi các trường cho phép.
- Staff không được phân công không thấy hồ sơ trong danh sách và không mở được bằng ID.
- Thu hồi phân công khi còn chia sẻ: mất quyền sửa nhưng vẫn đọc được.
- Không xóa bằng GET; POST xóa cần CSRF và xác nhận.
- User không đọc báo cáo của người khác; không xử lý báo cáo thay Admin.
- Đổi mật khẩu giữ phiên hiện tại và thu hồi phiên khác.
- Các trang quản trị và thao tác quản trị bị kiểm tra độc lập ở máy chủ.
- Sandbox cũ không còn chấp nhận action tạo kết quả mô phỏng.

## Dùng kết quả trong báo cáo

1. Mở `C:\xampp\secureaccess_data\test-results\latest.csv` bằng Excel hoặc trình soạn thảo.
2. Chèn bảng **Ca kiểm thử – Mong đợi – Thực tế – PASS/FAIL/ERROR**; chỉ dùng kết quả thật từ máy mình.
3. Thêm ít nhất các ảnh M01, M02, M04/M05, M06/M08, M09 và nhật ký từ chối.
4. Nêu PHP/Apache đang chạy trên máy, ngày chạy và `run_id` trong JSON.
5. Nếu sửa mã phân quyền, chạy lại bộ kiểm thử rồi cập nhật kết quả.

## Giới hạn cần trình bày đúng

Các ca tự động dùng PHP built-in server và database tạm. Chúng xác nhận hành vi của mã ứng dụng trong môi trường đó; việc chạy Apache/XAMPP và chặn tệp qua `.htaccess` cần kiểm tra tại máy:

- `http://localhost/SecureAccess/config/schema.sqlite.sql` phải bị chặn.
- `http://localhost/SecureAccess/tests/run.php` phải bị chặn, không chạy kiểm thử từ trình duyệt.
- `http://localhost/SecureAccess/includes/core.php` phải bị chặn.

Không ghi “an toàn tuyệt đối” hoặc “đã kiểm thử mọi lỗ hổng”. Kết luận nên gắn với các ca, phiên bản mã, môi trường và phạm vi đã xác minh.

