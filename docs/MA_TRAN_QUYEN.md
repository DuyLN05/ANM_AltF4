# Ma trận quyền — SecureAccess / Đề tài 15

## Tiền điều kiện

Tài khoản phải đăng nhập, có trạng thái `active`, phiên chưa hết hạn và `auth_version` khớp cơ sở dữ liệu. Vai trò hợp lệ là `admin`, `staff`, `user`; vai trò/thao tác không được định nghĩa bị từ chối.

## Ma trận chính sách

| Thao tác | Admin | Staff | User |
|---|---|---|---|
| Tạo hồ sơ | Có, tự nhận làm chủ sở hữu | Có, tự nhận làm chủ sở hữu | Có, tự nhận làm chủ sở hữu |
| Xem/sửa/xóa hồ sơ mình sở hữu | Có | Có | Có |
| Xem hồ sơ người khác | Tất cả | Được phân công hoặc được chia sẻ | Được chia sẻ |
| Sửa hồ sơ người khác | Có | Chỉ hồ sơ được phân công | Không |
| Xóa hồ sơ người khác | Có | Không | Không |
| Cấp/thu hồi chia sẻ hồ sơ mình | Có | Có | Có |
| Cấp/thu hồi chia sẻ hồ sơ người khác | Có | Không | Không |
| Phân công/thu hồi phân công | Có; chỉ giao cho Staff đang hoạt động | Không | Không |
| Xem danh sách và đổi quyền tài khoản | Có, trừ thay đổi vai trò/trạng thái của chính mình | Không | Không |
| Khóa/mở khóa tài khoản | Có; phải giữ Admin hoạt động | Không | Không |
| Đổi họ tên/mật khẩu chính mình | Có | Có | Có |
| Xem báo cáo sự cố | Tất cả | Của mình | Của mình |
| Tạo báo cáo sự cố | Có, của mình | Có, của mình | Có, của mình |
| Đánh dấu báo cáo đã xử lý | Có | Không | Không |
| Nhật ký cá nhân | Có | Có | Có |
| Nhật ký toàn hệ thống | Có | Không | Không |
| Xem hướng dẫn kiểm thử | Có | Có | Có |
| Xem báo cáo kiểm thử tự động trên web | Có | Không | Không |

## Quyền được cộng theo các nguồn hợp lệ

Một tài khoản có thể có nhiều nguồn quyền trên cùng hồ sơ. Ví dụ Staff là người được phân công và đồng thời được chia sẻ chỉ đọc:

1. Khi còn phân công: xem và sửa được.
2. Khi Admin thu hồi phân công: quyền sửa bị mất; vẫn xem được nhờ chia sẻ.
3. Khi chủ sở hữu thu hồi cả chia sẻ: không còn xem được nếu không có quyền khác.

Đây là kết quả đúng theo chính sách. Thu hồi một nguồn quyền không tự xóa quyền sở hữu hoặc vai trò Admin.

## Các tình huống đặc biệt

- Staff vẫn có đầy đủ quyền với hồ sơ do chính Staff tạo; việc cấm xóa/chia sẻ chỉ áp dụng hồ sơ của người khác được phân công.
- Mỗi hồ sơ có tối đa một Staff được phân công tại một thời điểm; Admin có thể chuyển người phụ trách.
- Có thể chia sẻ cho nhiều tài khoản đang hoạt động. Người nhận không được tự thêm người nhận khác.
- Chia sẻ do chủ sở hữu cấp bị tạm ngừng khi chủ sở hữu khóa; nếu mở khóa, chia sẻ còn lưu sẽ hoạt động lại. Admin có thể thu hồi hẳn chia sẻ.
- Phân công do Admin cấp vẫn có hiệu lực cho Staff hoạt động dù chủ sở hữu hồ sơ đang khóa. Admin vẫn quản lý hồ sơ đó.
- Staff đổi sang vai trò khác sẽ bị xóa phân công cũ. Đổi lại Staff không tự khôi phục những phân công đã bị thu hồi.
- Khóa/đổi vai trò hoặc đặt lại mật khẩu tăng `auth_version`. Các phiên cũ thất bại ở lần kiểm tra tiếp theo. Đổi mật khẩu trong web giữ phiên hiện tại bằng ID phiên mới, đồng thời thu hồi các phiên khác.
- Hồ sơ không tồn tại và hồ sơ không thuộc quyền trả cùng phản hồi 403 cho đường dẫn chi tiết; không dùng thông báo để xác nhận hồ sơ riêng có tồn tại.
- Ẩn nút là phần trình bày. Các POST được gửi thủ công vẫn phải qua chính sách ở máy chủ.

## Ánh xạ chính sách sang dữ liệu

| Nguồn quyền | Trường/bảng | Nơi kiểm tra |
|---|---|---|
| Vai trò | `users.role` | `requireAdmin()`, `canRecord()` |
| Tình trạng và phiên | `users.status`, `users.auth_version` | `includes/core.php`, kiểm tra lại trong transaction ghi |
| Chủ sở hữu | `records.user_id` | `canRecord()`; lúc tạo lấy ID từ phiên máy chủ |
| Phân công | `records.assigned_to` | `canRecord()`, `assign` chỉ cho Admin |
| Chia sẻ | `personal_shares(record_id,recipient_id)` | Nhánh đọc của `canRecord()` |
| Danh sách | Điều kiện SQL theo tài khoản/vai trò/quyền | `visibleRecords()` |
| Nhật ký | `audit_logs` | `audit()` và bộ lọc tài khoản trong view |


## Bổ sung phiên bản Access Plus

Xem chính sách phân loại, yêu cầu cấp quyền và tài liệu đính kèm tại `ACCESS_PLUS.md`. Chia sẻ có thể hết hạn; các quyền đọc độc lập vẫn được áp dụng. Mọi hồ sơ cũ mặc định riêng tư. Bảo mật cao không cho phép chia sẻ hoặc phân công. Admin/chủ sở hữu được đổi phân loại và duyệt yêu cầu.
