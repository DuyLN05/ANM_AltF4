<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }

$matrix = [
    ['Tạo hồ sơ', 'Có, thuộc sở hữu của mình', 'Có, thuộc sở hữu của mình', 'Có, thuộc sở hữu của mình'],
    ['Xem hồ sơ của mình', 'Có', 'Có', 'Có'],
    ['Sửa / xóa hồ sơ của mình', 'Có', 'Có', 'Có'],
    ['Xem hồ sơ của người khác', 'Tất cả hồ sơ', 'Được phân công, chia sẻ còn hạn hoặc theo phân loại', 'Được chia sẻ còn hạn hoặc công khai'],
    ['Sửa hồ sơ của người khác', 'Có', 'Chỉ hồ sơ được phân công (không bảo mật cao)', 'Không'],
    ['Xóa hồ sơ của người khác', 'Có', 'Không', 'Không'],
    ['Chia sẻ / thu hồi hồ sơ của mình', 'Có', 'Có', 'Có'],
    ['Chia sẻ / thu hồi hồ sơ của người khác', 'Có', 'Không', 'Không'],
    ['Phân công / thu hồi phân công', 'Có, giao cho Nhân viên đang hoạt động', 'Không', 'Không'],
    ['Đổi vai trò / khóa tài khoản', 'Có, có bảo vệ tài khoản quản trị', 'Không', 'Không'],
    ['Tạo và xem báo cáo sự cố', 'Tạo, xem tất cả', 'Tạo, xem của mình', 'Tạo, xem của mình'],
    ['Đánh dấu báo cáo đã xử lý', 'Có', 'Không', 'Không'],
    ['Xem nhật ký hoạt động', 'Toàn hệ thống hoặc của mình', 'Chỉ của mình', 'Chỉ của mình'],
    ['Phê duyệt yêu cầu đọc có thời hạn','Có','Hồ sơ mình sở hữu','Hồ sơ mình sở hữu'],
    ['Đổi phân loại','Có','Hồ sơ mình sở hữu','Hồ sơ mình sở hữu'],
    ['Tải tài liệu xuống','Có','Khi có quyền đọc','Khi có quyền đọc'],
    ['Tải lên / xóa tài liệu','Có','Khi có quyền sửa','Hồ sơ mình sở hữu'],
    ['Xem kết quả kiểm thử tự động', 'Có', 'Xem hướng dẫn kiểm thử', 'Xem hướng dẫn kiểm thử'],
];
?>
<section><div class="section-head"><div><h2>Ma trận vai trò và quyền sở hữu</h2><p class="muted">Áp dụng cho tài khoản đã đăng nhập và đang hoạt động.</p></div><?=uiIcon('permissions')?></div>
    <div class="scroll"><table class="matrix"><thead><tr><th>Chức năng</th><th>Quản trị viên · Admin</th><th>Nhân viên · Staff</th><th>Người dùng · User</th></tr></thead><tbody>
        <?php foreach ($matrix as $row): ?><tr><?php foreach ($row as $i=>$cell): ?><?php if ($i === 0): ?><th scope="row"><?=e($cell)?></th><?php else: ?><td><?=e($cell)?></td><?php endif; ?><?php endforeach; ?></tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<div class="dash-grid">
    <section><h2>Ba cách có quyền trên hồ sơ</h2><ol class="readable-list"><li><strong>Quyền sở hữu:</strong> người tạo quản lý hồ sơ của mình.</li><li><strong>Phân công:</strong> Nhân viên được xem và sửa hồ sơ được giao.</li><li><strong>Chia sẻ:</strong> người nhận được đọc hồ sơ; không được cấp quyền sửa hay chia sẻ tiếp từ quyền này.</li></ol><p class="muted">Admin được quản lý toàn bộ hồ sơ theo chính sách hệ thống.</p></section>
    <section><h2>Thu hồi quyền có nghĩa gì?</h2><p>Thu hồi chia sẻ loại bỏ quyền đọc được cấp bởi lần chia sẻ đó. Thu hồi phân công loại bỏ quyền xử lý được cấp bởi phân công.</p><p class="muted">Nếu tài khoản còn một quyền hợp lệ khác, như là chủ sở hữu, Admin hoặc còn được chia sẻ, hệ thống vẫn áp dụng quyền còn lại. Không suy ra quyền sửa từ quyền đọc.</p></section>
</div>
<section><h2>Máy chủ là nơi quyết định</h2><p>Ẩn nút chỉ giúp giao diện dễ sử dụng. Với mỗi yêu cầu, máy chủ kiểm tra tài khoản, vai trò, chủ sở hữu và quyền được cấp trước khi đọc hoặc thay đổi dữ liệu.</p><p class="muted">Khi tài khoản bị khóa hoặc bị đổi vai trò, phiên cũ bị thu hồi. Mọi thao tác tiếp theo phải đáp ứng quyền mới; trang đang mở kiểm tra trạng thái phiên định kỳ.</p></section>
<section><h2>Chính sách phân loại</h2><p>Riêng tư là mặc định. Nội bộ thêm quyền đọc cho Staff; công khai chỉ trong hệ thống đã đăng nhập. Bảo mật cao chỉ cho chủ sở hữu và Admin, không chia sẻ hoặc phân công. Các chia sẻ có thời hạn hết hiệu lực tự động tại máy chủ; các quyền độc lập còn hiệu lực vẫn được áp dụng.</p></section>