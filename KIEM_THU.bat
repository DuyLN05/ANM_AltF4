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
set "SA_TEST_EXIT=0"
echo [1/3] Kiểm thử quyền bằng HTTP thật trên cơ sở dữ liệu tạm.
"%SA_PHP%" tests\run.php
if errorlevel 1 set "SA_TEST_EXIT=1"
echo [2/3] Kiểm thử giữ dữ liệu khi nâng cấp SQLite.
"%SA_PHP%" tests\migration.php
if errorlevel 1 set "SA_TEST_EXIT=1"
echo [3/3] Kiểm thử quyền khi quản trị bằng CLI.
"%SA_PHP%" tests\cli.php
if errorlevel 1 set "SA_TEST_EXIT=1"
if "%SA_TEST_EXIT%"=="0" (
    echo Tất cả bộ kiểm thử đã đạt. Đăng nhập Admin, mở Kiểm chứng phân quyền để xem báo cáo HTTP.
) else (
    echo Có kiểm thử chưa đạt hoặc lỗi môi trường. Giữ thông báo lỗi để kiểm tra; không sửa kết quả thành PASS.
)
popd
pause
exit /b %SA_TEST_EXIT%
