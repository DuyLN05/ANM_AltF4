<header class="mast">
    <?=brand()?>
    <div class="header-tools">
        <div class="online">Hệ thống trực tuyến</div>
        <button class="plain" data-open="help"><?=icon('help',18)?> Hướng dẫn</button>
    </div>
</header>
<main class="entry">
    <section class="illustration" aria-label="Phản ánh sự cố trường học">
        <div class="art"><img src="assets/shield.png" fetchpriority="high" alt="Khiên bảo vệ dữ liệu" width="1536" height="1024"></div>
        <h2>Phản ánh sự cố<br><span>trong trường học</span></h2>
        <div class="features"><span><?=icon('it',18)?>Tin học</span><span><?=icon('equipment',18)?>Thiết bị</span><span><?=icon('electricity',18)?>Điện</span><span><?=icon('facilities',18)?>Cơ sở vật chất</span></div>
    </section>
    <section class="panel login">
        <h1>Chào mừng trở lại</h1>
        <p>Đăng nhập để báo sự cố trong trường và theo dõi phản hồi.</p>
        <?php if ($error): ?><div class="alert" role="alert"><?=esc($error)?></div><?php endif; ?>
        <form action="./" method="post" id="login-form">
            <?=hiddenFields('login')?>
            <label for="email">Email</label>
            <div class="input-wrap"><?=icon('mail',19)?><input id="email" type="email" name="email" placeholder="Nhập địa chỉ email" required autocomplete="username" maxlength="150" value="<?=esc(is_string($_POST['email']??null)?$_POST['email']:'')?>"></div>
            <label for="password">Mật khẩu</label>
            <div class="input-wrap"><?=icon('lock',19)?><input id="password" type="password" name="password" placeholder="Nhập mật khẩu" required autocomplete="current-password" maxlength="72"><button type="button" class="plain toggle" aria-label="Hiện mật khẩu" aria-pressed="false"><?=icon('eye')?><?=icon('eyeoff')?></button></div>
            <button class="btn primary submit" type="submit">Đăng nhập <?=icon('arrow',20)?></button>
        </form>
    </section>
</main>
<footer class="landing-footer"><span>© <?=date('Y')?> SecureAccess</span><span>An ninh mạng <b>·</b> Đề tài 15</span></footer>
<dialog id="help" aria-labelledby="help-title">
    <div class="row"><h2 id="help-title">Hướng dẫn thực hành</h2><button class="plain" data-close aria-label="Đóng"><?=icon('close')?></button></div>
    <p>Nhập email và mật khẩu, sau đó nhấn <strong>Đăng nhập</strong>. Đăng xuất để chuyển sang tài khoản khác.</p>
    <ol>
        <li><strong>An</strong> chọn <strong>Báo sự cố</strong>, nhập phòng hoặc khu vực, tích các sự cố cần xử lý và thêm ghi chú nếu có.</li>
        <li><strong>An</strong> gửi phản ánh và ghi lại mã phiếu. <strong>Bình</strong> mở mã đó trong mục Phản ánh sự cố để kiểm tra quyền sở hữu.</li>
        <li><strong>Toàn</strong> phân công phiếu cho <strong>Duy</strong>. Duy có thể xem và trả lời đến khi bị thu hồi phân công.</li>
        <li>Dùng tài khoản quản trị để xem <strong>Nhật ký truy cập</strong> hoặc chạy <strong>Kiểm thử phân quyền</strong> và tải kết quả.</li>
    </ol>
    <p class="muted">Bản thực hành cục bộ dùng dữ liệu giả. Không nhập thông tin cá nhân thật.</p>
    <button class="btn primary" data-close>Đã hiểu</button>
</dialog>
