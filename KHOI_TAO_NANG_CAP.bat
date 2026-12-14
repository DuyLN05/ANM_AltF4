@echo off
setlocal
chcp 65001 >nul
if /I not "%~dp0"=="C:\xampp\htdocs\SecureAccess\" (
    echo Hãy đặt thư mục SecureAccess tại C:\xampp\htdocs\SecureAccess trước khi chạy tệp này.
    echo Nếu cài XAMPP nơi khác, dùng lệnh Terminal trong README.md với đường dẫn phù hợp.
    pause
    exit /b 1
)
set "SA_PHP=C:\xampp\php\php.exe"
if not exist "%SA_PHP%" (
    echo Không tìm thấy PHP của XAMPP tại C:\xampp\php\php.exe.
    echo Xem hướng dẫn trong README.md.
    pause
    exit /b 1
)
pushd "%~dp0"
echo SecureAccess - Khởi tạo hoặc nâng cấp cơ sở dữ liệu.
echo Khi nâng cấp, hãy dừng Apache và sao lưu dữ liệu trước theo README.md.
"%SA_PHP%" tools\setup.php init
if errorlevel 1 (
    echo Chưa hoàn tất. Hãy đọc thông báo phía trên; không xóa dữ liệu cũ.
    popd
    pause
    exit /b 1
)
echo Đã hoàn tất. Mở XAMPP, Start Apache rồi truy cập http://localhost/SecureAccess/
popd
pause
exit /b 0
