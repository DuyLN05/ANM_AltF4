# SecureAccess V5 — Security Platform

**Hướng dẫn nâng cấp V5:** xem `HUONG_DAN_V5.txt`. Bản này chỉ nâng cấp giao diện từ Access Plus; hướng dẫn chức năng và cơ sở dữ liệu bên dưới vẫn áp dụng.

# SecureAccess — Access Plus (phiên bản 2)

**Cài nâng cấp:** dừng Apache, sao lưu mã và toàn bộ `C:\xampp\secureaccess_data` ra ngoài htdocs; thay thư mục mã SecureAccess bằng thư mục trong ZIP. Chạy `KHOI_TAO_NANG_CAP.bat`, sau đó Start Apache, Ctrl+F5. Không cần tạo lại tài khoản mẫu. Mật khẩu cũ giữ nguyên. Tệp `secureaccess.sqlite` cũ không được xóa. Nếu đã nâng cấp schema v2 thì không chạy bản mã v1 với DB v2; khi cần khôi phục, dừng Apache, dùng bản mã cũ kèm bản sao dữ liệu trước v2.

**Tính năng mới:** yêu cầu quyền đọc theo mã hồ sơ, chủ sở hữu/Admin duyệt hoặc từ chối; chia sẻ có thời hạn 1 giờ, 24 giờ, 3 ngày, 7 ngày (chia sẻ trực tiếp có thể vô thời hạn); thông báo cá nhân; phân loại và bộ lọc; tài liệu đính kèm; trang 403 và thương hiệu mới. Quyền được kiểm tra trên PHP ở mỗi yêu cầu. Tài liệu lưu trong SQLite ngoài htdocs; không chạy tệp tải lên. Chỉ dùng tài liệu mẫu, không có quét mã độc. Tài khoản, hồ sơ và chia sẻ cũ được giữ; mặc định riêng tư, chia sẻ cũ không có hạn.

**Kiểm thử:** chạy `KIEM_THU.bat` để lấy kết quả HTTP mới. Bản đóng gói Access Plus đã kiểm tra cú pháp PHP, kiểm tra logic quyền với dữ liệu giả lập, và thực thi SQL nâng cấp/lọc trên SQLite qua Python. Môi trường tạo gói thiếu PDO SQLite, vì vậy chưa chạy bộ HTTP/PHP SQLite hoàn chỉnh. Báo cáo cũ trong docs là lịch sử, không dùng làm bằng chứng cho bản này. Xem `docs/ACCESS_PLUS.md`.

---

# SecureAccess — Đề tài 15

**Kiểm thử và khắc phục lỗi người dùng truy cập dữ liệu không thuộc quyền của mình.**

Bản này tập trung vào ba vai trò **Quản trị viên (Admin), Nhân viên (Staff), Người dùng (User)**; quyền sở hữu hồ sơ; phân công; chia sẻ chỉ đọc; và kiểm thử quyền bằng yêu cầu HTTP thật.

## 1. Bắt đầu nếu bạn đang dùng bản SecureAccess cũ

1. Trong XAMPP, **Stop Apache**. Đóng các tab SecureAccess đang đăng nhập.
2. Sao lưu thư mục mã cũ `C:\xampp\htdocs\SecureAccess` vào một thư mục **ngoài htdocs**, ví dụ `C:\xampp\secureaccess_backup\SecureAccess_cu`.
3. Sao lưu thêm thư mục `C:\xampp\secureaccess_data` khi Apache đã dừng. Đây là nơi chứa tài khoản, hồ sơ và mật khẩu đã băm. **Giữ nguyên thư mục dữ liệu đang dùng.**
4. Giải nén ZIP. Đặt thư mục **SecureAccess** mới vào `C:\xampp\htdocs\SecureAccess`. Kiểm tra phải có `C:\xampp\htdocs\SecureAccess\index.php`, không lồng thêm một thư mục SecureAccess ở bên trong. Dùng trọn bộ mã mới để các tệp chức năng cũ không còn nằm trong website.
5. Mở thư mục này bằng VS Code. Chọn **Terminal → New Terminal**, dùng **PowerShell**, chạy:

```powershell
cd C:\xampp\htdocs\SecureAccess
& "C:\xampp\php\php.exe" .\tools\setup.php init
```

6. Khi Terminal báo **Sẵn sàng** và in số tài khoản/hồ sơ hiện có, mở XAMPP và **Start Apache**.
7. Mở **http://localhost/SecureAccess/**. Nếu Apache của bạn chạy cổng 8080 thì mở **http://localhost:8080/SecureAccess/**. Bản này dùng SQLite; không cần bật MySQL.
8. Đăng nhập lại bằng tài khoản cũ. Các phiên cũ không dùng lại ở phiên bản này. Nhấn **Ctrl + F5** nếu trình duyệt còn giữ giao diện cũ.

Có thể thay bước gõ lệnh ở mục 5 bằng mở tệp `KHOI_TAO_NANG_CAP.bat` trong thư mục SecureAccess mới. Các tệp `.bat` dùng đường dẫn XAMPP mặc định ở ổ C; nếu bạn cài nơi khác, dùng lệnh PHP tương ứng với máy của mình.

### Cơ sở dữ liệu và sao lưu

- Đường dẫn mặc định: `C:\xampp\secureaccess_data\secureaccess.sqlite`.
- Nâng cấp tự sao lưu cơ sở dữ liệu cũ vào `C:\xampp\secureaccess_data\backups\` trước khi đổi cấu trúc.
- Giữ ID, tài khoản, hash mật khẩu, trạng thái khóa, hồ sơ, quyền chia sẻ, báo cáo và nhật ký đã có.
- Bổ sung vai trò Staff, người được phân công và số phiên bản quyền để thu hồi phiên cũ.
- Không có database rỗng hoặc tài khoản thật được đóng gói trong ZIP.
- Nếu cấu trúc cũ có cột tùy chỉnh không được hỗ trợ hoặc khóa ngoại lỗi, nâng cấp dừng; không tự xóa hoặc sửa dữ liệu để tiếp tục.
- Nếu mở web báo thiếu database, kiểm tra đường dẫn trước khi chạy lệnh tạo mới. Khi nâng cấp, số tài khoản/hồ sơ sau lệnh phải phù hợp dữ liệu bạn đang dùng.

## 2. Cài mới hoặc tạo tài khoản mẫu để bảo vệ đồ án

Sau khi chạy `init`, tạo các tài khoản minh họa bằng:

```powershell
& "C:\xampp\php\php.exe" .\tools\setup.php demo
```

Hoặc mở `TAO_TAI_KHOAN_MAU.bat`.

| Tài khoản mẫu | Vai trò |
|---|---|
| `admin.demo@secureaccess.test` | Quản trị viên |
| `staff.demo@secureaccess.test` | Nhân viên |
| `user.a.demo@secureaccess.test` | Người dùng A |
| `user.b.demo@secureaccess.test` | Người dùng B |

**Mỗi mật khẩu được sinh ngẫu nhiên và in trong Terminal khi tạo tài khoản. Lưu chúng riêng trước khi đóng cửa sổ.** Không dùng mật khẩu email thật. Chạy lại lệnh không đổi mật khẩu đã có hoặc tự mở khóa tài khoản. Nếu tài khoản mẫu đã đổi vai trò hoặc bị khóa, lệnh dừng để giữ trạng thái đã chỉnh.

Lệnh cũng tạo năm hồ sơ mẫu: hồ sơ riêng của A, riêng của B, hồ sơ của A được giao cho Staff, hồ sơ của B chia sẻ cho A và hồ sơ riêng của Staff. Terminal in ID cụ thể; không giả định ID luôn là 1, 2, 3.

Nếu cần tạo một Admin riêng:

```powershell
& "C:\xampp\php\php.exe" .\tools\setup.php admin admin@example.test "Quản trị viên"
```

Tài khoản chưa có sẽ được tạo với mật khẩu ngẫu nhiên. Tài khoản đã tồn tại và đang hoạt động được cấp quyền Admin nhưng giữ nguyên mật khẩu. Thao tác từ CLI là công cụ của người quản lý máy, không phải chức năng public của website.

Nếu quên mật khẩu tài khoản trong đồ án:

```powershell
& "C:\xampp\php\php.exe" .\tools\setup.php reset-password admin.demo@secureaccess.test
```

Thay email bằng đúng tài khoản cần đặt lại. Lệnh in mật khẩu mới, thu hồi phiên cũ và **không tự mở khóa** tài khoản đang khóa.

## 3. Chức năng chính

| Chức năng | Cách sử dụng |
|---|---|
| Đăng nhập / đăng ký / đăng xuất | Tài khoản tự đăng ký luôn có vai trò User; vai trò trong biểu mẫu không được tin cậy. |
| Hồ sơ dữ liệu | Tạo, xem, sửa, xóa trong phạm vi quyền; có đường dẫn chi tiết theo ID để kiểm thử. |
| Hồ sơ được giao | Staff đọc/sửa hồ sơ Admin phân công; không xóa hoặc chia sẻ hồ sơ người khác. |
| Chia sẻ chỉ đọc | Chủ sở hữu hoặc Admin nhập email người nhận, cấp quyền đọc và thu hồi quyền. |
| Ma trận quyền | Bảng quyền theo cả vai trò và quyền sở hữu, giải thích các quyền độc lập. |
| Phân công hồ sơ | Admin giao hoặc thu hồi hồ sơ cho Staff đang hoạt động. |
| Quản lý tài khoản | Admin đổi vai trò, khóa/mở khóa; bảo vệ tài khoản Admin hiện tại và Admin cuối cùng. |
| Nhật ký | Hoạt động cá nhân; Admin xem toàn bộ và lọc truy cập bị từ chối. |
| Báo cáo sự cố | Mỗi tài khoản tạo/xem báo cáo của mình; Admin xem toàn bộ và xử lý. |
| Kiểm chứng phân quyền | Hướng dẫn trình diễn, kết quả bộ kiểm thử HTTP; Admin xem bằng chứng của lượt chạy. |
| Tài khoản của tôi | Đổi họ tên/mật khẩu; đổi mật khẩu thu hồi các phiên khác. |

Các mục đã gỡ: **An toàn tài khoản**, **Kiểm tra mật khẩu**, **Hướng dẫn an toàn**, **Lịch sử đăng nhập** tách riêng; Sandbox chọn chế độ rồi tự gán PASS/FAIL; các bài mô phỏng SQL Injection/XSS/CSRF ngoài trọng tâm. Các biện pháp bảo vệ tương ứng như prepared statements, mã hóa đầu ra và CSRF token vẫn có trong mã máy chủ.

## 4. Quyền ngắn gọn

- **Admin:** quản lý toàn bộ hồ sơ, tài khoản, phân công và nhật ký.
- **Staff:** quản lý hồ sơ của mình; đọc/sửa hồ sơ được phân công; đọc hồ sơ được chia sẻ.
- **User:** quản lý hồ sơ của mình; đọc hồ sơ được chia sẻ.
- Chia sẻ không tự cấp quyền sửa/xóa/chia sẻ tiếp. Phân công không tự cấp quyền xóa/chia sẻ hồ sơ người khác.
- Thu hồi một quyền không xóa các quyền độc lập khác còn hợp lệ. Ví dụ Staff bị thu hồi phân công nhưng còn được chia sẻ thì vẫn đọc được, nhưng không sửa được.
- Khi khóa hoặc đổi vai trò, phiên cũ bị từ chối ở yêu cầu tiếp theo. Trang đang mở kiểm tra phiên mỗi 15 giây khi đang hiển thị; dữ liệu đã nhìn thấy trước đó không thể bị thu hồi khỏi trí nhớ/ảnh chụp của người xem.

Xem đầy đủ tại `docs/MA_TRAN_QUYEN.md` và menu **Ma trận quyền**.

## 5. Chạy kiểm thử thật

```powershell
cd C:\xampp\htdocs\SecureAccess
& "C:\xampp\php\php.exe" .\tests\run.php
& "C:\xampp\php\php.exe" .\tests\migration.php
& "C:\xampp\php\php.exe" .\tests\cli.php
```

Hoặc mở `KIEM_THU.bat`. Không cần cài Python, Node.js, Postman hoặc Burp Suite để chạy bộ kiểm thử đi kèm.

`tests/run.php` khởi chạy PHP server ở `127.0.0.1` trên một cổng trống, tạo database tạm và tài khoản kiểm thử riêng, gửi yêu cầu HTTP với cookie riêng cho từng tài khoản, rồi đối chiếu mã trạng thái và dữ liệu. Nó không đọc/sửa database thật của bạn. Sau khi chạy, đăng nhập Admin và mở **Kiểm chứng phân quyền** để xem kết quả.

Kết quả của máy bạn được ghi tại:

```text
C:\xampp\secureaccess_data\test-results\latest.json
C:\xampp\secureaccess_data\test-results\latest.csv
```

PASS nghĩa là ca đó đạt điều kiện mong đợi. FAIL nghĩa là đã quan sát kết quả sai. ERROR nghĩa là môi trường hoặc quá trình kiểm thử không thực hiện được ca đó. Khi mã phân quyền thay đổi, trang sẽ nhắc chạy lại nếu dấu kiểm tra mã nguồn không khớp báo cáo.

Bằng chứng đã chạy khi đóng gói ở `docs/bang-chung/` là kết quả trong môi trường xây dựng; **không được xem là kết quả đã chạy trên laptop của bạn**. Thực hiện lại các lệnh trên rồi dùng CSV/ảnh màn hình trên máy mình để nộp.

## 6. Yêu cầu kỹ thuật và phạm vi

- PHP **8.0 trở lên**, PDO SQLite và Session; bật `extension=pdo_sqlite` trong `C:\xampp\php\php.ini` nếu thiếu, sau đó restart Apache.
- Kiểm thử cần `proc_open` và HTTP stream của PHP hoạt động. Cấu hình mặc định XAMPP thường đáp ứng; nếu bị tắt, xem `tests/README.md` và làm thêm kịch bản thủ công.
- Các tệp nội bộ, SQL, công cụ CLI, tài liệu và bằng chứng bị chặn HTTP bởi `.htaccess`. Website chỉ mở qua `localhost` hoặc `127.0.0.1` trên máy của bạn.
- Dữ liệu và session nằm ngoài webroot. Không tải các thư mục này lên kho mã công khai.
- Chạy ngoài Apache khi cần: `php -S 127.0.0.1:8080 server-router.php`; phải dùng router đi kèm để các thư mục nội bộ không được phục vụ.
- Đồ án hiện dùng **PHP + SQLite** để giữ cơ sở dữ liệu đang hoạt động của bạn với XAMPP. Đề bài gợi ý **MySQL hoặc SQL Server**. SQLite khác hai lựa chọn gợi ý đó; nếu giảng viên bắt buộc một trong hai, cần chuyển tầng cơ sở dữ liệu trước khi nộp. Bản này không phải bản MySQL/C++.
- Mã được kiểm tra thực thi trên PHP 8.4.28. Chưa kiểm tra trực tiếp Apache/PHP trên laptop của bạn, nên bước mở web và chạy kiểm thử tại máy là cần thiết.

## 7. Gặp lỗi thường gặp

| Hiện tượng | Cách xử lý |
|---|---|
| 404 khi mở website | Kiểm tra đường dẫn thư mục `...\SecureAccess\index.php` và cổng Apache. |
| Không tìm thấy database | Giữ lại đúng `secureaccess_data`, đọc đường dẫn do lệnh init in ra; không xóa file SQLite cũ. |
| `could not find driver` hoặc thông báo pdo_sqlite | Bật `extension=pdo_sqlite` đúng php.ini; khởi động lại Apache. |
| 403 trên hồ sơ người khác | Đây là kết quả đúng khi tài khoản không có quyền. Kiểm tra Ma trận quyền và phân công/chia sẻ. |
| 403 trên mọi trang | Mở bằng `http://localhost/...`, không dùng IP mạng LAN hay tên máy. |
| Biểu mẫu báo phiên không hợp lệ | Tải lại trang/đăng nhập lại rồi gửi; CSRF token thay đổi khi đăng nhập hoặc đổi mật khẩu. |
| 429 khi đăng nhập | Chờ 15 phút từ các lần sai gần nhất. Giới hạn 5 lần sai/email hoặc 30 lần sai/IP; không xóa database để xử lý. |
| Khóa tài khoản nhưng tab còn nội dung | Yêu cầu tiếp theo bị chặn; tab đang hiển thị kiểm tra phiên mỗi 15 giây. Nội dung đã hiển thị không thể xóa khỏi ảnh chụp/copy. |
| Chưa thấy kết quả tự động | Chạy `tests/run.php`, đăng nhập Admin và tải lại trang; không chọn một nút để tạo PASS. |

## 8. Tệp cần đọc để viết báo cáo

- `docs/MA_TRAN_QUYEN.md`: chính sách quyền.
- `docs/KICH_BAN_KIEM_THU.md`: kịch bản demo và bằng chứng cần thu thập.
- `docs/THIET_KE_VA_KHAC_PHUC.md`: thiết kế, kiểm soát ở máy chủ, giới hạn và nguồn tham khảo.
- `docs/BAO_CAO_KIEM_THU.md`: kết quả thực tế khi đóng gói.
- `includes/authorization.php`: chính sách truy cập tập trung.
- `includes/actions.php`: kiểm tra quyền trước thao tác ghi.
- `config/migrations.php`: nâng cấp không làm mất dữ liệu.

