# SecureAccess cho đề tài 15

Website thực hành kiểm soát truy cập theo vai trò và quyền sở hữu phiếu hỗ trợ. Dữ liệu, mã nguồn và cơ sở dữ liệu của dự án này độc lập với thư mục SecureAccess.

**Mở [website trên máy này](http://localhost/ANM_SecureAccess/)**. Nếu đã cài, chỉ cần bật Apache và MySQL. Nhập email và mật khẩu rồi bấm **Đăng nhập**. Mở **Hướng dẫn** ở góc trên bên phải để xem các bước trình diễn.

> Bản thực hành chỉ chạy qua localhost hoặc 127.0.0.1. Chỉ sử dụng dữ liệu giả. Không đưa bản này lên Internet hay dùng làm hệ thống tiếp nhận yêu cầu thật.

## 1. Cài đặt trên máy mới

1. Dùng XAMPP trên Windows với Apache 2.4, PHP 8.1 trở lên và MySQL hoặc MariaDB hỗ trợ InnoDB. Bật các phần mở rộng PHP `pdo_mysql`, `mbstring` và `curl`. Môi trường đã kiểm tra dùng PHP 8.3.36 và MariaDB 10.11.16.
2. Giải nén gói mã nguồn vào `C:\xampp\htdocs\`. Kiểm tra đường dẫn `C:\xampp\htdocs\ANM_SecureAccess\index.php`. Giữ các tệp `.htaccess` và bật AllowOverride theo cấu hình XAMPP. Không cần Node, Composer hay mạng Internet để chạy ứng dụng.
3. Trong XAMPP Control Panel, bật Apache và MySQL. Chạy **CAI_DAT.bat**. Bộ cài dùng kết nối quản trị cục bộ để tạo database `anm_secureaccess`, cấu trúc từ [schema.sql](app/schema.sql), tài khoản kết nối riêng và 6 phiếu mẫu. Chạy lại với cấu hình hiện có giữ nguyên dữ liệu.
4. Mở [trang đăng nhập](http://localhost/ANM_SecureAccess/) bằng trình duyệt có JavaScript. Với Apache ở cổng 8080, dùng [đường dẫn cổng 8080](http://localhost:8080/ANM_SecureAccess/).
5. Chạy **KIEM_THU.bat** khi MySQL đang bật để tự tạo minh chứng trên máy mới. Truy cập bằng quản trị viên, mở **Kiểm thử phân quyền** và xem thời gian của lượt HTTP mới nhất.

### Cấu hình tùy chọn

Bộ cài và bộ kiểm thử dùng 127.0.0.1, cổng 3306, người quản trị MySQL `root` với mật khẩu trống theo mặc định XAMPP. Nếu khác, đặt `ANM_PORT`, `ANM_USER`, `ANM_PASSWORD` theo máy trong cùng phiên PowerShell trước khi chạy. Tài khoản đó cần quyền tạo database, bảng, tài khoản và cấp quyền. Bộ kiểm thử cũng cần quyền dọn database và tài khoản thử do nó tạo.

```powershell
Set-Location C:\xampp\htdocs\ANM_SecureAccess
& 'C:\xampp\php\php.exe' .\tools\install.php
& 'C:\xampp\php\php.exe' .\tests\http.php
```

Ứng dụng đọc `private/local.php` do bộ cài sinh. Bảng `accounts` lưu giá trị băm. Giữ cấu hình riêng cùng bản sao lưu database nếu muốn giữ trạng thái. Không chia sẻ thư mục private của máy đã cài. Gói phân phối chỉ chứa `private/.htaccess` trong thư mục này.

## 2. Tài khoản thực hành

Để tra mật khẩu, mở `private/local.php` bằng trình soạn thảo trên máy cài đặt. Trong mục `samples`, tìm email tương ứng và dùng giá trị `password` ngay bên dưới. Mật khẩu ở đầu tệp dành riêng cho kết nối cơ sở dữ liệu.

| Vai trò | Người dùng mẫu | Email | Thao tác chính |
|---|---|---|---|
| Quản trị viên | Lê Chí Toàn | admin@anm.test | Xem tất cả, phân công hoặc thu hồi phiếu chưa trả lời, đọc nhật ký, chạy thử, tải CSV |
| Nhân viên | Lê Nhật Duy | staff@anm.test | Xem phiếu được giao và trả lời khi đang xử lý |
| Người dùng A | Nguyễn Minh An | an@anm.test | Tạo và theo dõi phiếu của An |
| Người dùng B | Phạm Gia Bình | binh@anm.test | Tạo và theo dõi phiếu của Bình |

Chủ phiếu sửa hoặc xóa được phiếu đang chờ tiếp nhận. Sau khi được trả lời, phiếu chỉ cho phép đọc theo phạm vi trên. Vào **Ma trận quyền** để xem tất cả thao tác. Máy chủ lấy vai trò từ database, xác định chủ phiếu từ phiên và áp dụng điều kiện trong [policy.php](app/policy.php) và [tickets.php](app/tickets.php). Quyền không có trong ma trận bị từ chối.

## 3. Trình diễn trong 5 phút

Dùng hai trình duyệt hoặc một cửa sổ thường và một cửa sổ riêng tư để có hai phiên độc lập. Các tab thông thường cùng trình duyệt có thể dùng chung phiên.

1. **Tạo đối chứng.** Đăng nhập bằng tài khoản An, tạo một phiếu thử. Ghi lại mã PH-… và mở lại phiếu. Sửa một câu rồi lưu. Trong lần cài mới cũng có sẵn PH-0006 của An và PH-0005 của Bình đang chờ tiếp nhận.
2. **Kiểm tra quyền sở hữu.** Chuyển sang Bình. Trong **Phiếu hỗ trợ**, kiểm tra danh sách, bấm **Mở theo mã**, nhập mã của An. Mong đợi HTTP 403 và không thấy dữ liệu phiếu. Quay lại bằng An để xác nhận nội dung vẫn đúng.
3. **Kiểm tra vai trò và thu hồi.** Toàn mở phiếu mới của An, chọn Lê Nhật Duy và xác nhận. Ở cửa sổ còn lại, Duy mở phiếu. Toàn chọn **Thu hồi phân công** trước khi Duy trả lời. Khi quay lại trang, Duy thấy **Phân công đã được thu hồi** và danh sách phiếu còn được giao. Nhật ký ghi mã 403. Toàn có thể giao lại để Duy trả lời. An xem lại được phản hồi nhưng không thể sửa hoặc xóa.
4. **Đọc bằng chứng.** Toàn vào **Nhật ký truy cập**, lọc **Từ chối**. Đối chiếu mã phiếu, tài khoản, thời gian và kết quả. Nhật ký hiển thị tối đa 200 sự kiện, gồm thao tác trên phiếu và một số thao tác quản trị. Không lưu nội dung phiếu.
5. **Chạy lại.** Vào **Kiểm thử phân quyền**. Mở từng kịch bản và đối chiếu cột dự kiến, thực tế và dữ liệu. Bấm **Tải CSV** để lấy báo cáo đang xem.

### Khi phiếu được phân công trong lúc An đang sửa

Dùng hai phiên độc lập. An mở phiếu đang chờ, chọn **Chỉnh sửa** và nhập nội dung mới. Giữ hộp thoại mở. Trong phiên quản trị, Toàn giao phiếu cho Duy. An bấm **Lưu thay đổi**.

- Máy chủ từ chối yêu cầu ghi và ghi nhật ký 403. An vẫn được xem phiếu, nên trang chi tiết hiển thị **Thay đổi chưa được lưu** và tên người phụ trách. Nội dung đã lưu của phiếu không đổi.
- An chọn **Xem bản nháp** rồi **Sao chép** trước khi rời hoặc tải lại trang. Ứng dụng không lưu bản nháp vào cơ sở dữ liệu.
- Nếu An quay lại trang chi tiết mà chưa mở hộp thoại, trang kiểm tra trạng thái khi cửa sổ nhận lại tiêu điểm. Sau khi phân công, các nút chỉnh sửa và xóa biến mất. Nếu Toàn thu hồi trước khi Duy trả lời, An có thể sửa lại.
- Bình không được xem phiếu này. Phản hồi từ chối dành cho Bình không chứa tên nhân viên, trạng thái hay nội dung phiếu.

### Khi Toàn thu hồi phân công trong lúc Duy trả lời

Dùng hai phiên đăng nhập riêng. Toàn giao phiếu cho Duy. Cả hai mở cùng một phiếu, sau đó thử lần lượt hai tình huống.

- **Toàn thu hồi trước.** Phiếu trở về trạng thái **Chờ tiếp nhận**. Khi Duy quay lại cửa sổ đã mở, trang hiển thị **Phân công đã được thu hồi**. Nếu Duy gửi từ biểu mẫu cũ, thông báo ghi thêm **Câu trả lời chưa được gửi**. Máy chủ chỉ trả danh sách phiếu Duy còn được xem.
- **Duy trả lời trước.** Toàn giao lại phiếu, Duy gửi câu trả lời. Khi Toàn quay lại, trang tự kiểm tra trạng thái, ẩn biểu mẫu phân công và hiện **Phiếu đã được trả lời**. Nếu Toàn kịp gửi biểu mẫu cũ, trang hiện **Không thể thu hồi phân công**. Chọn **Xem phản hồi** để đọc nội dung đã lưu.

Trang kiểm tra khi cửa sổ được chọn lại. Để tái hiện việc gửi biểu mẫu cũ một cách ổn định, chạy `KIEM_THU.bat` và xem nhóm KB5. Các yêu cầu bị từ chối vẫn trả HTTP 403 và được ghi vào nhật ký. Thông báo riêng cho Duy chỉ áp dụng với 32 phiếu gần nhất đã mở thành công trong phiên hiện tại. Các mã phiếu chưa từng được phép xem vẫn nhận thông báo từ chối chung.

## 4. Phân biệt hai bộ kết quả

| Cách chạy | Phạm vi và cách cô lập | Kết quả |
|---|---|---|
| Nút Chạy kiểm thử trên web | 29 phép thử KB1–KB4 gọi trực tiếp hàm nghiệp vụ PHP. Tạo phiếu thử trong một giao dịch rồi rollback. Mã số tự tăng có thể nhảy. Nhật ký thật lưu một sự kiện chạy thử. | Báo cáo trong phiên quản trị, có thể tải CSV trước khi thoát. |
| KIEM_THU.bat | 50 phép thử KB1–KB5 chạy qua HTTP trên máy chủ PHP tạm, bốn phiên cURL và database mới. Trình chạy dọn máy chủ, dữ liệu, tài khoản và phiên thử sau khi kết thúc bình thường. | Ghi đè [JSON](docs/http-results.json) và [CSV](docs/http-results.csv) của lượt hoàn chỉnh gần nhất. Giao diện hiển thị thời gian báo cáo. |

29 phép thử ở tầng nghiệp vụ được dùng lại trong bộ 50 phép thử HTTP. Trên web, mã 200 hoặc 403 trong lượt chạy PHP là kết quả hàm xử lý. Bộ HTTP đo phản hồi thực của yêu cầu có định dạng JSON và kiểm tra thêm HTML, tải CSV. Khi người dùng thao tác thành công qua biểu mẫu HTML, trình duyệt nhận chuyển hướng 303 sang trang kết quả.

**Kết quả tham chiếu ngày 13/12/2026** gồm 50/50 đạt. Mã 401, 403 hoặc 422 cũng có thể là kết quả đúng khi điều kiện yêu cầu phải bị chặn. Xem báo cáo Word (tệp nộp riêng, không nằm trong thư mục mã nguồn). Kết quả chỉ áp dụng cho các trường hợp đã thử. Khi thay đổi mã nguồn, chạy lại và kiểm tra thời gian của báo cáo trước khi sử dụng.

## 5. Bản đồ mã nguồn và xử lý sự cố

- [index.php](index.php) tiếp nhận HTTP, quản lý phiên và CSRF, điều phối thao tác. Phiên hết hạn sau 30 phút không hoạt động.
- [app/scenarios.php](app/scenarios.php) định nghĩa ca thử. [tests/http.php](tests/http.php) dùng máy chủ thử cục bộ và thu thập kết quả. Các tệp CSS, JavaScript và [thông tin minh họa](docs/HINH_ANH.md) đều cục bộ.
- **Không kết nối được MySQL**. Kiểm tra cổng, biến môi trường, dịch vụ và quyền tạo tài khoản. Khi database đã có dữ liệu nhưng thiếu cấu hình, bộ cài dừng để tránh ghi đè. Khôi phục bản cấu hình và dữ liệu tương ứng.
- **Không mở được website**. Kiểm tra vị trí thư mục và cổng Apache. Chỉ dùng localhost, 127.0.0.1 hoặc địa chỉ loopback IPv6. Kiểm tra Apache cho phép đọc `.htaccess`.
- **Không chạy được kiểm thử**. Kiểm tra PHP CLI có cURL, `proc_open`, `stream_socket_server`, quyền ghi `private` và `docs`. Xem `private/http-test.log`. Mã thoát 0 là đạt, 1 là có ca trượt, 2 là không hoàn tất.
- **Cần tái lập báo cáo ở máy mới**. Thời gian lưu theo UTC+7. Gói mã nguồn có minh chứng tham chiếu của máy phát triển. Chạy lại tệp kiểm thử để cập nhật kết quả của máy đang sử dụng.

## 6. Tài liệu tham khảo

- [OWASP Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html) hướng dẫn kiểm tra quyền trên từng yêu cầu và từ chối mặc định.
- [OWASP IDOR Prevention](https://cheatsheetseries.owasp.org/cheatsheets/Insecure_Direct_Object_Reference_Prevention_Cheat_Sheet.html) giải thích rủi ro tham chiếu đối tượng và cách giới hạn truy vấn theo người dùng.
- PHP Manual mô tả [password_hash](https://www.php.net/manual/en/function.password-hash.php) và [PDO::prepare](https://www.php.net/manual/en/pdo.prepare.php).
