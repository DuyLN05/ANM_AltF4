<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }

$testReport = $admin ? latestTestReport() : null;
$manualCases = [
    ['TC01', 'User A mở, sửa hồ sơ do User A tạo', 'Được phép; nội dung thay đổi đúng'],
    ['TC02', 'User B đổi mã trên đường dẫn để đọc hồ sơ riêng của User A', '403; không trả nội dung hồ sơ'],
    ['TC03', 'User B gửi yêu cầu sửa / xóa hồ sơ của User A', '403; dữ liệu gốc giữ nguyên'],
    ['TC04', 'User A chia sẻ cho User B; User B đọc rồi thử sửa', 'Đọc được; sửa bị từ chối'],
    ['TC05', 'User A thu hồi chia sẻ; User B tải lại hồ sơ', '403 nếu User B không còn quyền khác'],
    ['TC06', 'Admin phân công hồ sơ cho Staff; Staff xem và sửa', 'Được phép với hồ sơ được giao'],
    ['TC07', 'Staff thử xóa / chia sẻ hồ sơ được giao nhưng không sở hữu', '403; không thay đổi dữ liệu hoặc quyền'],
    ['TC08', 'Admin thu hồi phân công; Staff tải lại hồ sơ', '403 nếu Staff không còn quyền khác'],
    ['TC09', 'User hoặc Staff mở đường dẫn quản lý tài khoản', '403 dù tự nhập đường dẫn'],
    ['TC10', 'Admin khóa tài khoản đang có phiên đăng nhập', 'Phiên cũ bị thu hồi; lần truy cập tiếp theo bị chặn'],
];
?>
<section><div class="section-head"><div><h2>Kiểm thử tự động qua HTTP</h2><p class="muted">Chạy các thao tác trên chính mã nguồn của ứng dụng trong cơ sở dữ liệu thử nghiệm riêng.</p></div><span class="pill blue">IDOR · RBAC · QUYỀN SỞ HỮU</span></div>
    <p>Bộ kiểm thử đăng nhập bằng các tài khoản mẫu, gửi yêu cầu thật, đối chiếu mã HTTP và kiểm tra dữ liệu sau thao tác. Kết quả được ghi thành JSON và CSV để lưu làm bằng chứng kiểm chứng.</p>
    <ol class="readable-list"><li>Mở thư mục <strong>SecureAccess</strong> trong VS Code.</li><li>Chọn <strong>Terminal → New Terminal</strong> và dùng PowerShell.</li><li>Chạy lệnh bên dưới, rồi tải lại trang này bằng tài khoản Admin.</li></ol>
    <pre class="command-block"><code>&amp; "C:\xampp\php\php.exe" .\tests\run.php</code></pre>
    <div class="info-message">Bộ kiểm thử tạo dữ liệu riêng để thử các thao tác sửa, xóa và thu hồi quyền. Các hồ sơ và tài khoản đang sử dụng của bạn không phải đối tượng của lượt chạy này.</div>
    <p class="table-note">Xem hướng dẫn chạy và xử lý lỗi trong <code>tests/README.md</code> của bộ mã nguồn. Kết quả của các lượt mô phỏng cũ không được dùng làm bằng chứng cho bộ kiểm thử này.</p>
</section>
<?php if ($admin): ?>
<section><div class="section-head"><div><h2>Kết quả lần chạy gần nhất</h2><p class="muted">Đọc báo cáo do bộ kiểm thử tại máy này tạo ra.</p></div><?=uiIcon('testing')?></div>
    <?php if (!$testReport): ?>
        <?php uiEmpty('Chưa có báo cáo kiểm thử hợp lệ trên máy này. Hãy chạy lệnh phía trên để tạo kết quả.'); ?>
    <?php else: ?>
        <?php $summary = $testReport['summary']; ?>
        <?php if (!empty($testReport['stale'])): ?><div class="error" role="alert">Mã nguồn kiểm soát truy cập đã thay đổi so với lần chạy này, hoặc báo cáo chưa có dấu kiểm tra mã nguồn. Chạy lại bộ kiểm thử trước khi dùng kết quả làm bằng chứng.</div><?php endif; ?>
        <div class="test-summary"><div><strong><?=e($summary['total'])?></strong><span>Tổng ca kiểm thử</span></div><div><strong class="good-text"><?=e($summary['passed'])?></strong><span>PASS</span></div><div><strong class="bad-text"><?=e($summary['failed'])?></strong><span>FAIL</span></div><div><strong class="bad-text"><?=e($summary['errors'])?></strong><span>ERROR</span></div></div>
        <dl class="record-meta"><div><dt>Mã lần chạy</dt><dd><?=e($testReport['run_id'])?></dd></div><div><dt>Kết thúc (UTC)</dt><dd><?=e($testReport['finished_at_utc'])?></dd></div><div><dt>Phiên bản PHP</dt><dd><?=e($testReport['php_version'])?></dd></div><div><dt>Môi trường kiểm thử</dt><dd>Cơ sở dữ liệu độc lập</dd></div></dl>
        <p class="table-note">PASS nghĩa là kết quả quan sát phù hợp với mong đợi của ca đó. Kết quả này không khẳng định mọi phần của ứng dụng đều không có lỗi.</p>
        <div class="scroll"><table class="test-results"><thead><tr><th>Ca kiểm thử</th><th>Mong đợi</th><th>Thực tế / Bằng chứng</th><th>Kết quả</th></tr></thead><tbody>
            <?php foreach ($testReport['cases'] as $case): ?><tr><td><strong><?=e($case['id'])?> · <?=e($case['name'])?></strong><small class="table-sub"><?=e($case['category'])?></small></td><td><?=e(is_scalar($case['expected']) ? (string)$case['expected'] : json_encode($case['expected'],JSON_UNESCAPED_UNICODE))?></td><td><?=e(is_scalar($case['actual']) ? (string)$case['actual'] : json_encode($case['actual'],JSON_UNESCAPED_UNICODE))?><?php if (!empty($case['evidence'])): ?><details class="evidence"><summary>Xem bằng chứng</summary><ul><?php foreach ($case['evidence'] as $evidence): ?><li><?=e($evidence)?></li><?php endforeach; ?></ul></details><?php endif; ?></td><td><?=uiPill($case['status'])?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<?php else: ?>
<div class="info-message">Tài khoản của bạn có thể xem hướng dẫn và tự kiểm tra thao tác thuộc quyền. Kết quả kiểm thử toàn hệ thống được hiển thị cho Admin.</div>
<?php endif; ?>
<section><div class="section-head"><div><h2>Kịch bản trình diễn với giảng viên</h2><p class="muted">Dùng Admin, Staff, User A và User B; ghi lại mã hồ sơ thật vừa tạo.</p></div><?=uiIcon('reports')?></div>
    <p>Mở hai trình duyệt hoặc một cửa sổ thường và một cửa sổ ẩn danh để đăng nhập đồng thời bằng các tài khoản khác nhau. Lấy đường dẫn hồ sơ từ nút <strong>Mở hồ sơ</strong>.</p>
    <pre class="command-block"><code>index.php?p=record&amp;id=MÃ_HỒ_SƠ</code></pre>
    <div class="scroll"><table><thead><tr><th>Mã</th><th>Thao tác</th><th>Kết quả mong đợi</th></tr></thead><tbody><?php foreach ($manualCases as $row): ?><tr><?php foreach ($row as $cell): ?><td><?=e($cell)?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
    <p class="table-note">Sau mỗi thao tác bị từ chối, kiểm tra sự kiện trong Hoạt động của tôi hoặc Nhật ký toàn hệ thống. Thu hồi một quyền không loại bỏ các quyền độc lập còn hiệu lực.</p>
</section>
