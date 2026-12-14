# Hướng dẫn sử dụng SecureAccess Access Plus

## Luồng trình diễn

1. User B mở mục Yêu cầu cấp quyền, nhập mã hồ sơ riêng của A (ví dụ #3 nếu dữ liệu mẫu trên máy có mã đó), lý do, 1 giờ. B chưa có quyền xem. Mã không tồn tại cũng được ghi nhận để không tiết lộ hồ sơ.
2. User A đăng nhập, mở Yêu cầu cấp quyền, chấp thuận hoặc từ chối. Admin cũng có quyền xử lý. Staff không sở hữu hồ sơ không có quyền duyệt. B mở Thông báo rồi Được chia sẻ với tôi. B xem được nếu quyền còn hiệu lực nhưng không sửa/xóa được.
3. A mở hồ sơ, phần Chia sẻ chỉ đọc, thu hồi quyền. B thử truy cập lại, phải bị từ chối nếu không có quyền độc lập khác. Để kiểm thử hết hạn tự động, chọn thời hạn 1 giờ và thử lại sau khi hết hạn. Bộ kiểm thử tự động dùng thời gian hết hạn trong database tạm, không đụng dữ liệu đang dùng.
4. A mở hồ sơ, đổi phân loại. Riêng tư = chủ sở hữu/Admin/phân công/chia sẻ còn hạn; Nội bộ = thêm Staff chỉ đọc; Công khai = thêm tài khoản đang đăng nhập chỉ đọc; Bảo mật cao = chỉ chủ sở hữu/Admin, thu hồi phân công và chia sẻ cũ. Khi chủ sở hữu khóa, chia sẻ và quyền đọc do phân loại bị tạm ngưng; phân công vẫn theo chính sách cũ. Đổi phân loại có thể mở quyền rộng hơn nên dùng dữ liệu mẫu.
5. Chủ sở hữu hoặc Staff có quyền sửa tải TXT/PDF/PNG/JPEG lên (tối đa 2 MB, 10 tài liệu/hồ sơ). Người có quyền xem tải được. Người khác truy cập URL tải tệp bị 403. Tệp trả dạng đính kèm, không chạy trong trình duyệt; không quét virus. Thu hồi quyền không xóa bản người dùng đã tải xuống trước đó.
6. Lọc theo phân loại, tìm mã hoặc tiêu đề hồ sơ trong phạm vi được phép; SQLite chỉ hỗ trợ chuyển chữ hoa/thường ASCII mặc định. Thông báo chỉ hiển thị cho tài khoản nhận. Lịch sử từ chối được lấy từ nhật ký cá nhân. Không công khai máy chủ localhost.

## Kiểm thử mong đợi

Bộ `tests/run.php` được thêm PLUS-1..7: yêu cầu chưa duyệt, người ngoài không duyệt, duyệt chỉ đọc, hết hạn, nội bộ, công khai chỉ đọc, tải tệp đúng quyền. Các ca cũ vẫn giữ. Kết quả phải thu trên môi trường XAMPP bằng KIEM_THU.bat. Chưa chạy HTTP bản mới khi đóng gói vì thiếu pdo_sqlite. Không coi báo cáo cũ là kết quả mới.

## Chính sách

Admin và chủ sở hữu quản lý phân loại và cấp/thu hồi quyền. Nhân viên có quyền sửa hồ sơ được phân công nhưng không thể đổi phân loại hay chia sẻ hồ sơ đó. Quyền đọc qua phân loại không cấp quyền sửa, tải lên hoặc xóa. Tài liệu kế thừa quyền của hồ sơ. Thông báo không gửi email và không phải hệ thống giám sát thời gian thực. Yêu cầu tối đa 30 yêu cầu đang chờ hoặc trong 24 giờ; người dùng có thể hủy yêu cầu chờ.
