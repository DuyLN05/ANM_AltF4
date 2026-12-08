# Kết quả lịch sử — bản Đề tài 15 trước nâng cấp Access Plus

**Không phải kết quả kiểm thử bản Access Plus.** Chạy lại KIEM_THU.bat trên máy để có kết quả mới.

# Báo cáo kiểm chứng khi đóng gói — SecureAccess Đề tài 15

> Đây là kết quả đã chạy trong môi trường dựng gói; chưa phải kết quả trên laptop XAMPP của sinh viên. Cần chạy lại trên máy nộp bài.

## 1. Môi trường và phiên bản

- Run ID: `20261207T015239Z-94af0371`.
- Bắt đầu (UTC): `2026-12-07T01:52:39+00:00`.
- Kết thúc (UTC): `2026-12-07T01:52:45+00:00`.
- PHP: `8.4.28`, PDO SQLite; máy chủ PHP built-in trên localhost.
- Tài khoản kiểm thử có cookie riêng, mật khẩu ngẫu nhiên; database tạm độc lập được xóa sau lượt chạy.
- Không kết nối, đọc hoặc sửa database của người dùng trên laptop.
- SHA-256 của bảy tệp lõi theo thuật toán trong runner: `1862ab4a8ef233f3e8e22045b934ae4fd9193f1f03a494b480055ceeba7e1aa9`.

## 2. Tổng hợp

| Nhóm kiểm tra | Đạt | Không đạt/lỗi |
|---|---:|---:|
| HTTP thực tế: xác thực, vai trò, sở hữu, chia sẻ, phân công, phiên, CSRF, báo cáo, nhật ký | 61 | 0 |
| Nâng cấp SQLite và giữ dữ liệu cũ | 20 | 0 |
| Thay đổi quyền bằng CLI | 6 | 0 |

Ngoài ba bộ trên, 28 tệp PHP qua kiểm tra cú pháp; JavaScript qua kiểm tra cú pháp. Kiểm tra dựng 37 trang bằng HTTP qua các vai trò không gặp lỗi PHP. Trang kết quả hiển thị báo cáo hợp lệ, cảnh báo đúng khi dấu mã nguồn thay đổi và xử lý JSON lỗi mà không gây HTTP 500.

Chưa chụp/đánh giá trực quan bố cục trong trình duyệt vì môi trường dựng thiếu chương trình Chromium thực thi. Chưa kiểm tra Apache/.htaccess hoặc PHP XAMPP trên laptop người dùng.

## 3. Kết quả từng ca HTTP

| Mã | Kịch bản | Mong đợi | Thực tế | Kết quả |
|---|---|---|---|---|
| AUTH-1 | Đăng nhập tài khoản mẫu admin | HTTP 303 với thông tin hợp lệ | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| AUTH-2 | Đăng nhập tài khoản mẫu admin2 | HTTP 303 với thông tin hợp lệ | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| AUTH-3 | Đăng nhập tài khoản mẫu staff | HTTP 303 với thông tin hợp lệ | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| AUTH-4 | Đăng nhập tài khoản mẫu staff2 | HTTP 303 với thông tin hợp lệ | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| AUTH-5 | Đăng nhập tài khoản mẫu alice | HTTP 303 với thông tin hợp lệ | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| AUTH-6 | Đăng nhập tài khoản mẫu bob | HTTP 303 với thông tin hợp lệ | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| AUTH-7 | Chưa đăng nhập không mở được hồ sơ | HTTP 303 chuyển về đăng nhập, không lộ nội dung | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| OWN-1 | Chủ sở hữu xem hồ sơ của mình | HTTP 200 có nội dung đúng | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| IDOR-1 | Đổi mã URL để đọc hồ sơ người khác | HTTP 403 và không có nội dung hồ sơ | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| IDOR-2 | Danh sách không lộ hồ sơ ngoài quyền | HTTP 200; không xuất hiện tiêu đề hồ sơ của User A | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| IDOR-3 | POST sửa trái phép không thay đổi DB | HTTP 403; hàng dữ liệu giữ nguyên | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| IDOR-4 | POST xóa trái phép không xóa dữ liệu | HTTP 403; hàng dữ liệu còn nguyên | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| IDOR-5 | Mã hồ sơ không tồn tại không được tiết lộ | HTTP 403 như hồ sơ ngoài quyền | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| OWN-2 | Tạo hồ sơ không nhận user_id giả từ trình duyệt | HTTP 303; chủ sở hữu lấy từ phiên User A | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| OWN-3 | Sửa hồ sơ của mình không chuyển chủ sở hữu | HTTP 303; nội dung đổi, user_id giữ nguyên | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| CSRF-1 | POST thiếu CSRF bị chặn | HTTP 403; dữ liệu không đổi | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| OWN-4 | Xóa hồ sơ yêu cầu xác nhận | HTTP 422; dữ liệu vẫn tồn tại | HTTP 422; đối chiếu dữ liệu: đạt | PASS |
| OWN-5 | Chủ sở hữu xóa hồ sơ sau xác nhận | HTTP 303; hàng dữ liệu đã bị xóa | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| METHOD-1 | GET không thực hiện thao tác xóa | HTTP 200; hồ sơ còn nguyên | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| SHARE-1 | Chủ sở hữu chia sẻ chỉ đọc | HTTP 303; có bản ghi chia sẻ | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| SHARE-2 | Người được chia sẻ xem được hồ sơ | HTTP 200 và có nội dung | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| SHARE-3 | Quyền đọc không cho phép sửa | HTTP 403; dữ liệu không đổi | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| SHARE-4 | Quyền đọc không cho phép xóa | HTTP 403; hồ sơ vẫn tồn tại | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| SHARE-5 | Người nhận không tự chia sẻ tiếp | HTTP 403; không tạo quyền cho người thứ ba | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| SHARE-6 | Thu hồi chia sẻ có hiệu lực ngay | Thu hồi HTTP 303, đọc tiếp HTTP 403 | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| STAFF-1 | Nhân viên đọc hồ sơ được giao | HTTP 200 và có nội dung | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| STAFF-2 | Nhân viên cập nhật hồ sơ được giao | HTTP 303; nội dung đổi, chủ sở hữu không đổi | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| STAFF-3 | Nhân viên không xóa hồ sơ người khác | HTTP 403; hồ sơ còn nguyên | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| STAFF-4 | Nhân viên không chia sẻ hồ sơ được giao | HTTP 403; không phát sinh chia sẻ | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| STAFF-5 | Nhân viên khác không đọc hồ sơ chưa được giao | HTTP 403 | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| STAFF-6 | Nhân viên vẫn có quyền trên hồ sơ mình tạo | HTTP 200 có nội dung riêng | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| RBAC-1 | User không mở trang quản lý tài khoản | HTTP 403 | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| RBAC-2 | Staff không mở nhật ký toàn hệ thống | HTTP 403 | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| RBAC-3 | User không tự nâng vai trò bằng POST | HTTP 403; vai trò và auth_version không đổi | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| RBAC-4 | Staff không tự nhận hồ sơ bằng POST | HTTP 403; phân công không đổi | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| ADMIN-1 | Admin xem dữ liệu ngoài sở hữu | HTTP 200 có nội dung | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| ADMIN-2 | Admin sửa hồ sơ người khác | HTTP 303; nội dung mới được lưu | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| ADMIN-3 | Admin xóa hồ sơ người khác | HTTP 303; hồ sơ bị xóa | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| ASSIGN-1 | Admin chuyển phân công sang nhân viên khác | HTTP 303; nhân viên mới đọc được, nhân viên cũ bị 403 | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| ASSIGN-2 | Admin thu hồi phân công có hiệu lực ngay | Thu hồi HTTP 303; đọc tiếp HTTP 403 | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| ASSIGN-3 | Chỉ được phân công cho tài khoản Staff đang hoạt động | HTTP 422; không phân công cho User | HTTP 422; đối chiếu dữ liệu: đạt | PASS |
| ASSIGN-4 | Thu hồi phân công không xóa quyền đọc độc lập | Vẫn HTTP 200 nhờ chia sẻ; sửa bị HTTP 403 | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| RBAC-5 | Đăng ký không nhận vai trò Admin từ form giả | HTTP 303; tài khoản mới luôn là User active | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| ADMIN-4 | Admin không tự hạ quyền của chính mình | HTTP 409; tài khoản vẫn là Admin | HTTP 409; đối chiếu dữ liệu: đạt | PASS |
| ADMIN-5 | Admin không tự khóa tài khoản | HTTP 409; trạng thái vẫn active | HTTP 409; đối chiếu dữ liệu: đạt | PASS |
| SESSION-1 | Khóa tài khoản vô hiệu hóa phiên cũ | Admin HTTP 303; phiên User B bị chuyển về đăng nhập | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| SESSION-2 | Mở khóa không hồi sinh phiên cũ | Mở khóa HTTP 303; cookie cũ vẫn cần đăng nhập lại | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| SESSION-3 | Hạ vai trò Staff thu hồi quyền trong phiên cũ | HTTP 303 ở phiên cũ; đăng nhập lại không được sửa hồ sơ từng được giao | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| SESSION-4 | Đổi mật khẩu thu hồi các phiên đăng nhập khác | Đổi mật khẩu HTTP 303; phiên thứ hai bị chuyển về đăng nhập | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| REPORT-1 | Người dùng gửi báo cáo truy cập trái quyền | HTTP 303; báo cáo thuộc người đang đăng nhập | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| REPORT-2 | Báo cáo của người khác không lộ trong danh sách | HTTP 200; không có tiêu đề báo cáo riêng User A | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| REPORT-3 | User không tự đánh dấu xử lý báo cáo | HTTP 403; trạng thái báo cáo vẫn open | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| REPORT-4 | Admin xử lý được báo cáo | HTTP 303; trạng thái resolved | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| SHARE-7 | Khóa chủ hồ sơ tạm dừng quyền chia sẻ | Người nhận đọc HTTP 403 khi chủ sở hữu bị khóa | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| AUDIT-1 | Máy chủ ghi nhật ký các yêu cầu bị từ chối | Có DENIED, DENIED_CSRF và người thực hiện | DENIED của User B: 11; DENIED_CSRF: 1 | PASS |
| AUDIT-2 | Admin xem được nhật ký toàn hệ thống | HTTP 200 và có sự kiện DENIED | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| LEGACY-1 | Endpoint mô phỏng cũ không tạo kết quả PASS giả | POST action=test trả 403; bảng mô phỏng không thêm dữ liệu | HTTP 403; đối chiếu dữ liệu: đạt | PASS |
| LEGACY-2 | Tham số secure trên URL không sinh kết quả kiểm thử | HTTP 200 chỉ hiển thị hướng dẫn; không ghi kết quả mô phỏng | HTTP 200; đối chiếu dữ liệu: đạt | PASS |
| LOGIN-1 | Giới hạn năm lần đăng nhập sai theo tài khoản | Năm lần sai HTTP 422; lần thứ sáu HTTP 429 | HTTP 429; đối chiếu dữ liệu: đạt | PASS |
| LOGIN-2 | Tài khoản hợp lệ khác vẫn đăng nhập được trên localhost | HTTP 303 khi chưa chạm ngưỡng giới hạn IP | HTTP 303; đối chiếu dữ liệu: đạt | PASS |
| INTEGRITY-1 | Các phép thử không làm hỏng khóa ngoại | PRAGMA foreign_key_check trả về 0 lỗi | Lỗi khóa ngoại: 0 | PASS |

## 4. Bằng chứng

- `bang-chung/http-results.json`: thông tin lượt chạy, nhận diện nguồn và toàn bộ bằng chứng từng ca.
- `bang-chung/http-results.csv`: bảng kết quả để đưa vào báo cáo.
- `bang-chung/migration-results.txt`: đầu ra 20 kiểm tra nâng cấp dữ liệu.
- `bang-chung/cli-results.txt`: đầu ra 6 kiểm tra quản trị qua CLI.
- `bang-chung/report-ui-checks.json`: đối chiếu hiển thị báo cáo hợp lệ/lỗi/lỗi thời.

## 5. Kết luận theo phạm vi

Trong lượt chạy đã ghi, các thao tác hợp lệ được chấp nhận, các ca truy cập ngoài quyền bị từ chối, và các yêu cầu ghi bị từ chối không thay đổi hồ sơ/quyền được đối chiếu. Các ca chia sẻ chỉ đọc, thu hồi phân công, đổi vai trò và khóa tài khoản đều cho kết quả đúng chính sách đã công bố.

Kết luận này gắn với các ca và phiên bản mã đã thử, không phải khẳng định website không còn mọi lỗ hổng. Dữ liệu đã hiển thị trước thời điểm thu hồi không thể được xóa khỏi người đã xem. Cần thử lại với Apache/XAMPP tại máy và kiểm tra đường dẫn tệp nội bộ bị chặn. Ma trận quyền và kịch bản thủ công nằm trong cùng thư mục docs.

Kết quả mẫu được đóng gói trong docs và không tự cài vào màn hình “kết quả lần chạy gần nhất” trên máy của sinh viên. Trang đó chỉ đọc file do lượt kiểm thử trên máy tạo ra.
