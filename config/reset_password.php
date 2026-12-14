
<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied');
}

require __DIR__ . '/database.php';

$email = trim(readline('Nhap email: '));
$password = readline('Nhap mat khau moi: ');

if (strlen($password) < 12 || strlen($password) > 72) {
    exit("Mat khau can 12-72 byte.\n");
}

$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare(
    "UPDATE users SET password = ? WHERE email = ?"
);

$stmt->execute([$hash, $email]);

if ($stmt->rowCount() > 0) {
    echo "Dat lai mat khau thanh cong!\n";
} else {
    echo "Khong tim thay tai khoan!\n";
}
