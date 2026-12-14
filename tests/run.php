<?php
declare(strict_types=1);

/** SecureAccess: real HTTP authorization regression suite, PHP 8.0+. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('SA_TEST_RUNNER', true);

final class TestHttpClient
{
    private int $port;
    /** @var array<string,string> */
    private array $cookies = [];
    public string $csrf = '';

    public function __construct(int $port) { $this->port = $port; }

    /** @return array{status:int,body:string,headers:array} */
    public function request(string $method, string $query, array $fields = []): array
    {
        // No user-supplied hostname or external destination is accepted.
        $socket = @stream_socket_client('tcp://127.0.0.1:' . $this->port, $errno, $error, 5);
        if ($socket === false) {
            throw new RuntimeException('Không kết nối được máy chủ kiểm thử cục bộ.');
        }
        stream_set_timeout($socket, 8);
        $body = $method === 'POST' ? http_build_query($fields, '', '&', PHP_QUERY_RFC3986) : '';
        $head = $method . ' /index.php?' . $query . " HTTP/1.1\r\n" .
            'Host: 127.0.0.1:' . $this->port . "\r\n" .
            "Connection: close\r\nUser-Agent: SecureAccess-Isolated-Test\r\n";
        if ($this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $name => $value) $pairs[] = $name . '=' . $value;
            $head .= 'Cookie: ' . implode('; ', $pairs) . "\r\n";
        }
        if ($method === 'POST') {
            $head .= "Content-Type: application/x-www-form-urlencoded\r\nContent-Length: " . strlen($body) . "\r\n";
        }
        $wire = $head . "\r\n" . $body;
        $offset = 0;
        while ($offset < strlen($wire)) {
            $n = fwrite($socket, substr($wire, $offset));
            if ($n === false || $n === 0) throw new RuntimeException('Không gửi được yêu cầu HTTP.');
            $offset += $n;
        }
        $raw = stream_get_contents($socket);
        $meta = stream_get_meta_data($socket);
        fclose($socket);
        if ($raw === false || $meta['timed_out']) throw new RuntimeException('Máy chủ kiểm thử không phản hồi đúng hạn.');
        $parts = explode("\r\n\r\n", $raw, 2);
        if (count($parts) !== 2 || !preg_match('/^HTTP\/\d(?:\.\d)?\s+(\d{3})/', $parts[0], $m)) {
            throw new RuntimeException('Phản hồi HTTP không hợp lệ.');
        }
        $status = (int)$m[1];
        $headers = explode("\r\n", $parts[0]);
        foreach ($headers as $line) {
            if (preg_match('/^Set-Cookie:\s*([^=;\s]+)=([^;]*)/i', $line, $c)) {
                if ($c[2] === '' || preg_match('/Max-Age=0(?:;|$)/i', $line)) unset($this->cookies[$c[1]]);
                else $this->cookies[$c[1]] = $c[2];
            }
        }
        if (preg_match_all('/<input\b[^>]*>/i', $parts[1], $inputs)) {
            foreach ($inputs[0] as $input) {
                if (preg_match('/\bname=["\']csrf["\']/i', $input) &&
                    preg_match('/\bvalue=["\']([^"\']*)["\']/i', $input, $v)) {
                    $this->csrf = html_entity_decode($v[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    break;
                }
            }
        }
        return ['status' => $status, 'body' => $parts[1], 'headers' => $headers];
    }

    public function get(string $query): array { return $this->request('GET', $query); }
    public function post(string $page, string $action, array $fields = [], bool $csrf = true): array
    {
        $payload = ['action' => $action];
        if ($csrf) $payload['csrf'] = $this->csrf;
        return $this->request('POST', 'p=' . rawurlencode($page), array_merge($payload, $fields));
    }

    public function login(array $user): array
    {
        $first = $this->get('p=login');
        if ($first['status'] !== 200 || $this->csrf === '') {
            throw new RuntimeException('Trang đăng nhập hoặc CSRF chưa hoạt động.');
        }
        $result = $this->post('login', 'login', ['email' => $user['email'], 'password' => $user['password']]);
        if ($result['status'] === 303) $this->get('p=dashboard');
        return $result;
    }
}

final class AccessSuite
{
    public array $cases = [];
    public function test(string $id, string $name, string $category, string $expected, callable $probe): void
    {
        try {
            $r = $probe();
            $status = $r['ok'] ? 'PASS' : 'FAIL';
            $actual = $r['actual'];
            $evidence = $r['evidence'] ?? [];
        } catch (Throwable $e) {
            $status = 'ERROR';
            $actual = 'Không hoàn tất phép thử: ' . $e->getMessage();
            $evidence = [];
        }
        $this->cases[] = compact('id', 'name', 'category', 'expected', 'actual', 'status', 'evidence');
        fwrite(STDOUT, sprintf("[%s] %s — %s\n", $status, $id, $name));
    }
}

function observed(array $response, int $expectedStatus, bool $dataOk = true, array $evidence = []): array
{
    return ['ok' => $response['status'] === $expectedStatus && $dataOk,
            'actual' => 'HTTP ' . $response['status'] . '; đối chiếu dữ liệu: ' . ($dataOk ? 'đạt' : 'không đạt'),
            'evidence' => $evidence];
}
function row(PDO $pdo, string $table, int $id): array
{
    if (!in_array($table, ['users', 'records', 'reports'], true)) throw new RuntimeException('Bảng kiểm thử không hợp lệ.');
    $s = $pdo->prepare('SELECT * FROM ' . $table . ' WHERE id=?');
    $s->execute([$id]);
    return $s->fetch(PDO::FETCH_ASSOC) ?: [];
}
function scalar(PDO $pdo, string $sql, array $args = [])
{
    $s = $pdo->prepare($sql); $s->execute($args); return $s->fetchColumn();
}
function removeFixture(string $path): void
{
    if (!str_starts_with(basename($path), 'secureaccess-tests-') || !is_file($path . '/test-fixture.marker')) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) {
        if ($file->isDir() && !$file->isLink()) @rmdir($file->getPathname());
        else @unlink($file->getPathname());
    }
    @rmdir($path);
}
function absolutePath(string $path): bool
{
    return str_starts_with($path, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $path) === 1;
}
function normalizedPath(string $path): string
{
    $value = rtrim(str_replace('\\', '/', $path), '/');
    return PHP_OS_FAMILY === 'Windows' ? strtolower($value) : $value;
}
/** This exact algorithm is also used by the website to flag stale results. */
function sourceFingerprint(string $root): array
{
    $files = ['index.php', 'includes/core.php', 'includes/authorization.php', 'includes/actions.php',
              'config/database.php', 'config/migrations.php', 'config/schema.sqlite.sql', 'config/schema.v2.sql', 'includes/access_features.php'];
    sort($files, SORT_STRING);
    $context = hash_init('sha256');
    foreach ($files as $relative) {
        $digest = hash_file('sha256', $root . '/' . $relative);
        if ($digest === false) throw new RuntimeException('Không đọc được mã nguồn để nhận diện bản kiểm thử.');
        hash_update($context, $relative . "\n" . $digest . "\n");
    }
    return ['source_sha256' => hash_final($context), 'source_files' => $files];
}

$root = dirname(__DIR__);
$options = getopt('', ['output-dir:', 'keep-fixture', 'help']);
if (isset($options['help'])) {
    echo "SecureAccess: kiểm thử HTTP trên DB tạm.\n" .
         "php tests/run.php [--output-dir=DUONG_DAN_TUYET_DOI_NGOAI_WEB] [--keep-fixture]\n" .
         "Mặc định: secureaccess_data/test-results/latest.json và latest.csv. Không sửa DB đang dùng.\n";
    exit(0);
}
if (!extension_loaded('pdo_sqlite') || !function_exists('proc_open') || !function_exists('stream_socket_client')) {
    fwrite(STDERR, "Cần PHP CLI 8.0+, pdo_sqlite, proc_open và stream_socket_client. Dùng C:\\xampp\\php\\php.exe.\n");
    exit(2);
}
$sourceDataDir = getenv('SA_DATA_DIR') ?: dirname($root, 2) . DIRECTORY_SEPARATOR . 'secureaccess_data';
$outputDir = $options['output-dir'] ?? $sourceDataDir . DIRECTORY_SEPARATOR . 'test-results';
if (!is_string($outputDir) || !absolutePath($outputDir)) {
    fwrite(STDERR, "--output-dir phải là đường dẫn tuyệt đối ngoài thư mục website.\n"); exit(2);
}
if (!is_dir($outputDir) && !@mkdir($outputDir, 0700, true) && !is_dir($outputDir)) {
    fwrite(STDERR, "Không tạo được thư mục kết quả. Kiểm tra quyền ghi hoặc --output-dir.\n"); exit(2);
}
$outputDir = (string)realpath($outputDir);
$normalizedRoot = normalizedPath((string)realpath($root));
$normalizedOutput = normalizedPath($outputDir);
if ($normalizedOutput === $normalizedRoot || str_starts_with($normalizedOutput . '/', $normalizedRoot . '/')) {
    fwrite(STDERR, "Không ghi kết quả kiểm thử vào thư mục website công khai.\n"); exit(2);
}
$runId = gmdate('Ymd\THis\Z') . '-' . bin2hex(random_bytes(4));
$started = gmdate('c');
$fixtureDir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'secureaccess-tests-' . bin2hex(random_bytes(10));
if (!mkdir($fixtureDir, 0700) || file_put_contents($fixtureDir . '/test-fixture.marker', $runId, LOCK_EX) === false) {
    fwrite(STDERR, "Không tạo được thư mục dữ liệu tạm.\n"); exit(2);
}
$server = null;
$pdo = null;
$suite = new AccessSuite();
$fatal = null;
$fingerprint = ['source_sha256' => null, 'source_files' => []];
try {
    $fingerprint = sourceFingerprint($root);
    require __DIR__ . '/fixture.php';
    $fixture = buildTestFixture($fixtureDir);
    $pdo = $fixture['pdo']; $u = $fixture['users']; $ids = $fixture['records']; $markers = $fixture['markers'];
    $bind = @stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if ($bind === false) throw new RuntimeException('Không cấp được cổng localhost để kiểm thử.');
    $address = stream_socket_get_name($bind, false);
    $port = (int)substr((string)$address, (int)strrpos((string)$address, ':') + 1);
    fclose($bind);
    $log = $fixtureDir . '/server.log';
    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $log, 'ab'], 2 => ['file', $log, 'ab']];
    $command = [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'session.save_path=' . $fixtureDir,
                '-S', '127.0.0.1:' . $port, '-t', $root, __DIR__ . '/server-router.php'];
    $server = proc_open($command, $descriptors, $pipes, $root, null, ['bypass_shell' => true]);
    if (!is_resource($server)) throw new RuntimeException('Không khởi động được PHP built-in server.');
    fclose($pipes[0]);
    $ready = false;
    $deadline = microtime(true) + 7;
    do {
        $connection = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $error, 0.15);
        if ($connection !== false) { fclose($connection); $ready = true; break; }
        usleep(80000);
    } while (microtime(true) < $deadline && proc_get_status($server)['running']);
    if (!$ready) throw new RuntimeException('PHP built-in server không sẵn sàng. Xem server.log khi dùng --keep-fixture.');
    echo "SecureAccess — kiểm thử HTTP thật trên dữ liệu tạm, không dùng DB đang chạy.\n";
    $c = [];
    foreach ($u as $key => $user) $c[$key] = new TestHttpClient($port);
    foreach (['admin', 'admin2', 'staff', 'staff2', 'alice', 'bob'] as $i => $key) {
        $suite->test('AUTH-' . ($i + 1), 'Đăng nhập tài khoản mẫu ' . $key, 'Xác thực', 'HTTP 303 với thông tin hợp lệ',
            fn() => observed($c[$key]->login($u[$key]), 303, $c[$key]->csrf !== ''));
    }
    $anonymous = new TestHttpClient($port);
    $suite->test('AUTH-7', 'Chưa đăng nhập không mở được hồ sơ', 'Xác thực', 'HTTP 303 chuyển về đăng nhập, không lộ nội dung', function () use ($anonymous, $ids, $markers) {
        $r = $anonymous->get('p=record&id=' . $ids['alice']);
        return observed($r, 303, !str_contains($r['body'], $markers['alice']), ['GET hồ sơ bằng phiên chưa đăng nhập.']);
    });
    $suite->test('OWN-1', 'Chủ sở hữu xem hồ sơ của mình', 'Quyền sở hữu', 'HTTP 200 có nội dung đúng', function () use ($c, $ids, $markers) {
        $r = $c['alice']->get('p=record&id=' . $ids['alice']);
        return observed($r, 200, str_contains($r['body'], $markers['alice']));
    });
    $suite->test('IDOR-1', 'Đổi mã URL để đọc hồ sơ người khác', 'IDOR', 'HTTP 403 và không có nội dung hồ sơ', function () use ($c, $ids, $markers) {
        $r = $c['bob']->get('p=record&id=' . $ids['alice']);
        return observed($r, 403, !str_contains($r['body'], $markers['alice']), ['Chỉ thay id trên URL; vẫn giữ cookie của User B.']);
    });
    $suite->test('IDOR-2', 'Danh sách không lộ hồ sơ ngoài quyền', 'IDOR', 'HTTP 200; không xuất hiện tiêu đề hồ sơ của User A', function () use ($c) {
        $r = $c['bob']->get('p=records');
        return observed($r, 200, !str_contains($r['body'], 'Hồ sơ thử nghiệm alice') && !str_contains($r['body'], 'Hồ sơ thử nghiệm assigned'));
    });
    $suite->test('IDOR-3', 'POST sửa trái phép không thay đổi DB', 'IDOR', 'HTTP 403; hàng dữ liệu giữ nguyên', function () use ($c, $pdo, $ids) {
        $before = row($pdo, 'records', $ids['alice']);
        $r = $c['bob']->post('records', 'record_edit', ['id' => $ids['alice'], 'title' => 'Bị ghi trái phép', 'content' => 'Không được lưu']);
        return observed($r, 403, row($pdo, 'records', $ids['alice']) === $before, ['So sánh toàn bộ hàng trước và sau POST.']);
    });
    $suite->test('IDOR-4', 'POST xóa trái phép không xóa dữ liệu', 'IDOR', 'HTTP 403; hàng dữ liệu còn nguyên', function () use ($c, $pdo, $ids) {
        $before = row($pdo, 'records', $ids['alice']);
        $r = $c['bob']->post('records', 'record_delete', ['id' => $ids['alice'], 'confirm_delete' => '1']);
        return observed($r, 403, row($pdo, 'records', $ids['alice']) === $before);
    });
    $suite->test('IDOR-5', 'Mã hồ sơ không tồn tại không được tiết lộ', 'IDOR', 'HTTP 403 như hồ sơ ngoài quyền', fn() => observed($c['bob']->get('p=record&id=99999999'), 403));
    // New Access Plus regression checks, before the legacy suite changes roles and fixtures.
    $suite->test('PLUS-1','User gửi yêu cầu không tự cấp quyền','Cấp quyền','303; hồ sơ vẫn trả 403',function()use($c,$ids){
        $r=$c['bob']->post('requests','request_add',['record_id'=>$ids['alice'],'reason'=>'Test permission','duration'=>'1']);
        return observed($r,303,$c['bob']->get('p=record&id='.$ids['alice'])['status']===403);
    });
    $suite->test('PLUS-2','Người ngoài không phê duyệt yêu cầu','Cấp quyền','403',function()use($c,$pdo,$ids,$u){
        $rid=(int)scalar($pdo,'SELECT id FROM access_requests WHERE requester_id=? AND requested_record_id=?',[$u['bob']['id'],$ids['alice']]);
        return observed($c['staff']->post('requests','request_decide',['id'=>$rid,'decision'=>'approved']),403);
    });
    $suite->test('PLUS-3','Chủ sở hữu duyệt quyền chỉ đọc','Cấp quyền','303; đọc 200, sửa 403',function()use($c,$pdo,$ids,$u){
        $rid=(int)scalar($pdo,'SELECT id FROM access_requests WHERE requester_id=? AND requested_record_id=?',[$u['bob']['id'],$ids['alice']]);
        $r=$c['alice']->post('requests','request_decide',['id'=>$rid,'decision'=>'approved']);
        $read=$c['bob']->get('p=record&id='.$ids['alice']);
        $edit=$c['bob']->post('records','record_edit',['id'=>$ids['alice'],'title'=>'Denied','content'=>'Denied']);
        return observed($r,303,$read['status']===200&&$edit['status']===403);
    });
    $suite->test('PLUS-4','Hết hạn quyền đọc bị chặn','Thời hạn','403; không hiện trong tìm kiếm',function()use($c,$pdo,$ids,$u){
        $pdo->prepare("UPDATE personal_shares SET expires_at=datetime('now','-1 minute') WHERE record_id=? AND recipient_id=?")->execute([$ids['alice'],$u['bob']['id']]);
        $r=$c['bob']->get('p=record&id='.$ids['alice']);
        $list=$c['bob']->get('p=records&q='.rawurlencode('Hồ sơ thử nghiệm alice'));
        $pdo->prepare('DELETE FROM personal_shares WHERE record_id=? AND recipient_id=?')->execute([$ids['alice'],$u['bob']['id']]);
        return observed($r,403,$list['status']===200&&!str_contains($list['body'],'Hồ sơ thử nghiệm alice</strong>'));
    });
    $suite->test('PLUS-5','Phân loại nội bộ chỉ mở cho Staff','Phân loại','303; Staff 200, User 403',function()use($c,$ids){
        $r=$c['alice']->post('records','classification',['id'=>$ids['alice'],'classification'=>'internal']);
        $staff=$c['staff']->get('p=record&id='.$ids['alice']); $user=$c['bob']->get('p=record&id='.$ids['alice']);
        return observed($r,303,$staff['status']===200&&$user['status']===403);
    });
    $suite->test('PLUS-6','Công khai chỉ cấp quyền đọc; khôi phục riêng tư','Phân loại','303; đọc 200, sửa 403',function()use($c,$ids){
        $r=$c['alice']->post('records','classification',['id'=>$ids['alice'],'classification'=>'public']);
        $read=$c['bob']->get('p=record&id='.$ids['alice']); $edit=$c['bob']->post('records','record_edit',['id'=>$ids['alice'],'title'=>'Denied','content'=>'Denied']);
        $back=$c['alice']->post('records','classification',['id'=>$ids['alice'],'classification'=>'private']);
        return observed($r,303,$read['status']===200&&$edit['status']===403&&$back['status']===303);
    });
    $suite->test('PLUS-7','Không tải tài liệu của người khác bằng ID','Tệp đính kèm','403; chủ sở hữu nhận đúng nội dung',function()use($c,$pdo,$ids,$u){
        $marker='PRIVATE_ATTACHMENT_FIXTURE';
        $stmt=$pdo->prepare('INSERT INTO attachments(record_id,uploaded_by,filename,mime,bytes,data) VALUES(?,?,?,?,?,?)');
        $stmt->execute([$ids['alice'],$u['alice']['id'],'sample.txt','text/plain',strlen($marker),$marker]); $aid=(int)$pdo->lastInsertId();
        $owner=$c['alice']->get('p=download&id='.$aid); $other=$c['bob']->get('p=download&id='.$aid);
        $pdo->prepare('DELETE FROM attachments WHERE id=?')->execute([$aid]);
        return observed($other,403,$owner['status']===200&&$owner['body']===$marker&&!str_contains($other['body'],$marker));
    });
    $created = 0;
    $suite->test('OWN-2', 'Tạo hồ sơ không nhận user_id giả từ trình duyệt', 'Quyền sở hữu', 'HTTP 303; chủ sở hữu lấy từ phiên User A', function () use ($c, $pdo, $u, &$created) {
        $r = $c['alice']->post('records', 'record_add', ['title' => 'Hồ sơ tạo qua HTTP', 'content' => 'Nội dung thử nghiệm', 'user_id' => $u['bob']['id'], 'owner_id' => $u['bob']['id'], 'role' => 'admin']);
        $created = (int)scalar($pdo, 'SELECT id FROM records WHERE title=? ORDER BY id DESC LIMIT 1', ['Hồ sơ tạo qua HTTP']);
        return observed($r, 303, $created > 0 && (int)(row($pdo, 'records', $created)['user_id'] ?? 0) === $u['alice']['id']);
    });
    $suite->test('OWN-3', 'Sửa hồ sơ của mình không chuyển chủ sở hữu', 'Quyền sở hữu', 'HTTP 303; nội dung đổi, user_id giữ nguyên', function () use ($c, $pdo, $u, &$created) {
        if (!$created) throw new RuntimeException('Phép thử tạo hồ sơ trước đó chưa thành công.');
        $r = $c['alice']->post('records', 'record_edit', ['id' => $created, 'title' => 'Hồ sơ đã sửa', 'content' => 'Được sửa hợp lệ', 'user_id' => $u['bob']['id'], 'assigned_to' => $u['staff2']['id']]);
        $actual = row($pdo, 'records', $created);
        return observed($r, 303, ($actual['title'] ?? '') === 'Hồ sơ đã sửa' && (int)($actual['user_id'] ?? 0) === $u['alice']['id'] && ($actual['assigned_to'] ?? null) === null);
    });
    $suite->test('CSRF-1', 'POST thiếu CSRF bị chặn', 'Bảo vệ yêu cầu', 'HTTP 403; dữ liệu không đổi', function () use ($c, $pdo, $ids) {
        $before = row($pdo, 'records', $ids['alice']);
        $r = $c['alice']->post('records', 'record_edit', ['id' => $ids['alice'], 'title' => 'CSRF', 'content' => 'Không được ghi'], false);
        return observed($r, 403, row($pdo, 'records', $ids['alice']) === $before);
    });
    $suite->test('OWN-4', 'Xóa hồ sơ yêu cầu xác nhận', 'Quyền sở hữu', 'HTTP 422; dữ liệu vẫn tồn tại', function () use ($c, $pdo, &$created) {
        $r = $c['alice']->post('records', 'record_delete', ['id' => $created]);
        return observed($r, 422, row($pdo, 'records', $created) !== []);
    });
    $suite->test('OWN-5', 'Chủ sở hữu xóa hồ sơ sau xác nhận', 'Quyền sở hữu', 'HTTP 303; hàng dữ liệu đã bị xóa', function () use ($c, $pdo, &$created) {
        $r = $c['alice']->post('records', 'record_delete', ['id' => $created, 'confirm_delete' => '1']);
        return observed($r, 303, row($pdo, 'records', $created) === []);
    });
    $suite->test('METHOD-1', 'GET không thực hiện thao tác xóa', 'Bảo vệ yêu cầu', 'HTTP 200; hồ sơ còn nguyên', function () use ($c, $pdo, $ids) {
        $before = row($pdo, 'records', $ids['alice']);
        $r = $c['alice']->get('p=records&action=record_delete&id=' . $ids['alice'] . '&confirm_delete=1');
        return observed($r, 200, row($pdo, 'records', $ids['alice']) === $before);
    });
    $suite->test('SHARE-1', 'Chủ sở hữu chia sẻ chỉ đọc', 'Chia sẻ', 'HTTP 303; có bản ghi chia sẻ', function () use ($c, $pdo, $ids, $u) {
        $r = $c['alice']->post('sharing', 'share_add', ['id' => $ids['alice'], 'recipient_email' => $u['bob']['email']]);
        return observed($r, 303, (int)scalar($pdo, 'SELECT COUNT(*) FROM personal_shares WHERE record_id=? AND recipient_id=?', [$ids['alice'], $u['bob']['id']]) === 1);
    });
    $suite->test('SHARE-2', 'Người được chia sẻ xem được hồ sơ', 'Chia sẻ', 'HTTP 200 và có nội dung', function () use ($c, $ids, $markers) {
        $r = $c['bob']->get('p=record&id=' . $ids['alice']);
        return observed($r, 200, str_contains($r['body'], $markers['alice']));
    });
    $suite->test('SHARE-3', 'Quyền đọc không cho phép sửa', 'Chia sẻ', 'HTTP 403; dữ liệu không đổi', function () use ($c, $pdo, $ids) {
        $before = row($pdo, 'records', $ids['alice']);
        $r = $c['bob']->post('records', 'record_edit', ['id' => $ids['alice'], 'title' => 'Không có quyền', 'content' => 'Không được sửa']);
        return observed($r, 403, row($pdo, 'records', $ids['alice']) === $before);
    });
    $suite->test('SHARE-4', 'Quyền đọc không cho phép xóa', 'Chia sẻ', 'HTTP 403; hồ sơ vẫn tồn tại', function () use ($c, $pdo, $ids) {
        $r = $c['bob']->post('records', 'record_delete', ['id' => $ids['alice'], 'confirm_delete' => '1']);
        return observed($r, 403, row($pdo, 'records', $ids['alice']) !== []);
    });
    $suite->test('SHARE-5', 'Người nhận không tự chia sẻ tiếp', 'Chia sẻ', 'HTTP 403; không tạo quyền cho người thứ ba', function () use ($c, $pdo, $ids, $u) {
        $r = $c['bob']->post('sharing', 'share_add', ['id' => $ids['alice'], 'recipient_email' => $u['staff2']['email']]);
        return observed($r, 403, (int)scalar($pdo, 'SELECT COUNT(*) FROM personal_shares WHERE record_id=? AND recipient_id=?', [$ids['alice'], $u['staff2']['id']]) === 0);
    });
    $suite->test('SHARE-6', 'Thu hồi chia sẻ có hiệu lực ngay', 'Chia sẻ', 'Thu hồi HTTP 303, đọc tiếp HTTP 403', function () use ($c, $pdo, $ids, $u) {
        $removed = $c['alice']->post('sharing', 'share_remove', ['id' => $ids['alice'], 'recipient_id' => $u['bob']['id']]);
        $r = $c['bob']->get('p=record&id=' . $ids['alice']);
        return observed($r, 403, $removed['status'] === 303 && (int)scalar($pdo, 'SELECT COUNT(*) FROM personal_shares WHERE record_id=? AND recipient_id=?', [$ids['alice'], $u['bob']['id']]) === 0,
            ['Không đăng xuất người nhận trước khi kiểm tra thu hồi.']);
    });
    $suite->test('STAFF-1', 'Nhân viên đọc hồ sơ được giao', 'Phân công', 'HTTP 200 và có nội dung', function () use ($c, $ids, $markers) {
        $r = $c['staff']->get('p=record&id=' . $ids['assigned']);
        return observed($r, 200, str_contains($r['body'], $markers['assigned']));
    });
    $suite->test('STAFF-2', 'Nhân viên cập nhật hồ sơ được giao', 'Phân công', 'HTTP 303; nội dung đổi, chủ sở hữu không đổi', function () use ($c, $pdo, $ids, $u) {
        $r = $c['staff']->post('assigned', 'record_edit', ['id' => $ids['assigned'], 'title' => 'Nhân viên đã xử lý', 'content' => 'Đã xử lý đúng quyền']);
        $actual = row($pdo, 'records', $ids['assigned']);
        return observed($r, 303, ($actual['title'] ?? '') === 'Nhân viên đã xử lý' && (int)($actual['user_id'] ?? 0) === $u['alice']['id']);
    });
    $suite->test('STAFF-3', 'Nhân viên không xóa hồ sơ người khác', 'Phân công', 'HTTP 403; hồ sơ còn nguyên', function () use ($c, $pdo, $ids) {
        $before = row($pdo, 'records', $ids['assigned']);
        $r = $c['staff']->post('assigned', 'record_delete', ['id' => $ids['assigned'], 'confirm_delete' => '1']);
        return observed($r, 403, row($pdo, 'records', $ids['assigned']) === $before);
    });
    $suite->test('STAFF-4', 'Nhân viên không chia sẻ hồ sơ được giao', 'Phân công', 'HTTP 403; không phát sinh chia sẻ', function () use ($c, $pdo, $ids, $u) {
        $r = $c['staff']->post('sharing', 'share_add', ['id' => $ids['assigned'], 'recipient_email' => $u['bob']['email']]);
        return observed($r, 403, (int)scalar($pdo, 'SELECT COUNT(*) FROM personal_shares WHERE record_id=?', [$ids['assigned']]) === 0);
    });
    $suite->test('STAFF-5', 'Nhân viên khác không đọc hồ sơ chưa được giao', 'Phân công', 'HTTP 403', fn() => observed($c['staff2']->get('p=record&id=' . $ids['assigned']), 403));
    $suite->test('STAFF-6', 'Nhân viên vẫn có quyền trên hồ sơ mình tạo', 'Phân công', 'HTTP 200 có nội dung riêng', function () use ($c, $ids, $markers) {
        $r = $c['staff']->get('p=record&id=' . $ids['staff_own']);
        return observed($r, 200, str_contains($r['body'], $markers['staff_own']));
    });
    $suite->test('RBAC-1', 'User không mở trang quản lý tài khoản', 'Vai trò', 'HTTP 403', fn() => observed($c['bob']->get('p=users'), 403));
    $suite->test('RBAC-2', 'Staff không mở nhật ký toàn hệ thống', 'Vai trò', 'HTTP 403', fn() => observed($c['staff']->get('p=audit'), 403));
    $suite->test('RBAC-3', 'User không tự nâng vai trò bằng POST', 'Vai trò', 'HTTP 403; vai trò và auth_version không đổi', function () use ($c, $pdo, $u) {
        $before = row($pdo, 'users', $u['bob']['id']);
        $r = $c['bob']->post('dashboard', 'user_update', ['id' => $u['bob']['id'], 'role' => 'admin', 'status' => 'active']);
        return observed($r, 403, row($pdo, 'users', $u['bob']['id']) === $before);
    });
    $suite->test('RBAC-4', 'Staff không tự nhận hồ sơ bằng POST', 'Vai trò', 'HTTP 403; phân công không đổi', function () use ($c, $pdo, $u, $ids) {
        $before = row($pdo, 'records', $ids['bob']);
        $r = $c['staff2']->post('dashboard', 'assign', ['id' => $ids['bob'], 'staff_id' => $u['staff2']['id']]);
        return observed($r, 403, row($pdo, 'records', $ids['bob']) === $before);
    });
    $suite->test('ADMIN-1', 'Admin xem dữ liệu ngoài sở hữu', 'Vai trò', 'HTTP 200 có nội dung', function () use ($c, $ids, $markers) {
        $r = $c['admin']->get('p=record&id=' . $ids['admin_target']);
        return observed($r, 200, str_contains($r['body'], $markers['admin_target']));
    });
    $suite->test('ADMIN-2', 'Admin sửa hồ sơ người khác', 'Vai trò', 'HTTP 303; nội dung mới được lưu', function () use ($c, $pdo, $ids) {
        $r = $c['admin']->post('records', 'record_edit', ['id' => $ids['admin_target'], 'title' => 'Admin cập nhật', 'content' => 'Đúng quyền quản trị']);
        return observed($r, 303, (row($pdo, 'records', $ids['admin_target'])['title'] ?? '') === 'Admin cập nhật');
    });
    $suite->test('ADMIN-3', 'Admin xóa hồ sơ người khác', 'Vai trò', 'HTTP 303; hồ sơ bị xóa', function () use ($c, $pdo, $ids) {
        $r = $c['admin']->post('records', 'record_delete', ['id' => $ids['admin_target'], 'confirm_delete' => '1']);
        return observed($r, 303, row($pdo, 'records', $ids['admin_target']) === []);
    });
    $suite->test('ASSIGN-1', 'Admin chuyển phân công sang nhân viên khác', 'Phân công', 'HTTP 303; nhân viên mới đọc được, nhân viên cũ bị 403', function () use ($c, $pdo, $ids, $u) {
        $assigned = $c['admin']->post('assignments', 'assign', ['id' => $ids['assigned'], 'staff_id' => $u['staff2']['id']]);
        $old = $c['staff']->get('p=record&id=' . $ids['assigned']);
        $r = $c['staff2']->get('p=record&id=' . $ids['assigned']);
        return observed($r, 200, $assigned['status'] === 303 && $old['status'] === 403 && (int)(row($pdo, 'records', $ids['assigned'])['assigned_to'] ?? 0) === $u['staff2']['id']);
    });
    $suite->test('ASSIGN-2', 'Admin thu hồi phân công có hiệu lực ngay', 'Phân công', 'Thu hồi HTTP 303; đọc tiếp HTTP 403', function () use ($c, $pdo, $ids) {
        $removed = $c['admin']->post('assignments', 'assign', ['id' => $ids['assigned'], 'staff_id' => '']);
        $r = $c['staff2']->get('p=record&id=' . $ids['assigned']);
        return observed($r, 403, $removed['status'] === 303 && (row($pdo, 'records', $ids['assigned'])['assigned_to'] ?? null) === null);
    });
    $suite->test('ASSIGN-3', 'Chỉ được phân công cho tài khoản Staff đang hoạt động', 'Phân công', 'HTTP 422; không phân công cho User', function () use ($c, $pdo, $ids, $u) {
        $before = row($pdo, 'records', $ids['assigned']);
        $r = $c['admin']->post('assignments', 'assign', ['id' => $ids['assigned'], 'staff_id' => $u['bob']['id']]);
        return observed($r, 422, row($pdo, 'records', $ids['assigned']) === $before);
    });
    $suite->test('ASSIGN-4', 'Thu hồi phân công không xóa quyền đọc độc lập', 'Phân công', 'Vẫn HTTP 200 nhờ chia sẻ; sửa bị HTTP 403', function () use ($c, $ids, $u) {
        $share = $c['alice']->post('sharing', 'share_add', ['id' => $ids['assigned'], 'recipient_email' => $u['staff2']['email']]);
        $assign = $c['admin']->post('assignments', 'assign', ['id' => $ids['assigned'], 'staff_id' => $u['staff2']['id']]);
        $revoke = $c['admin']->post('assignments', 'assign', ['id' => $ids['assigned'], 'staff_id' => '']);
        $view = $c['staff2']->get('p=record&id=' . $ids['assigned']);
        $r = $c['staff2']->post('records', 'record_edit', ['id' => $ids['assigned'], 'title' => 'Chỉ đọc', 'content' => 'Không được sửa']);
        return observed($r, 403, $share['status'] === 303 && $assign['status'] === 303 && $revoke['status'] === 303 && $view['status'] === 200);
    });
    $registered = 0;
    $suite->test('RBAC-5', 'Đăng ký không nhận vai trò Admin từ form giả', 'Vai trò', 'HTTP 303; tài khoản mới luôn là User active', function () use ($anonymous, $pdo, &$registered) {
        $anonymous->get('p=register');
        $r = $anonymous->post('register', 'register', ['fullname' => 'Đăng ký mẫu', 'email' => 'registered@fixture.test', 'password' => bin2hex(random_bytes(18)), 'role' => 'admin', 'status' => 'locked', 'id' => '1']);
        $registered = (int)scalar($pdo, 'SELECT id FROM users WHERE email=?', ['registered@fixture.test']);
        $record = row($pdo, 'users', $registered);
        return observed($r, 303, ($record['role'] ?? '') === 'user' && ($record['status'] ?? '') === 'active');
    });
    $suite->test('ADMIN-4', 'Admin không tự hạ quyền của chính mình', 'Bảo vệ quản trị', 'HTTP 409; tài khoản vẫn là Admin', function () use ($c, $pdo, $u) {
        $r = $c['admin']->post('users', 'user_update', ['id' => $u['admin']['id'], 'role' => 'user', 'status' => 'active']);
        return observed($r, 409, (row($pdo, 'users', $u['admin']['id'])['role'] ?? '') === 'admin');
    });
    $suite->test('ADMIN-5', 'Admin không tự khóa tài khoản', 'Bảo vệ quản trị', 'HTTP 409; trạng thái vẫn active', function () use ($c, $pdo, $u) {
        $r = $c['admin']->post('users', 'user_update', ['id' => $u['admin']['id'], 'role' => 'admin', 'status' => 'locked']);
        return observed($r, 409, (row($pdo, 'users', $u['admin']['id'])['status'] ?? '') === 'active');
    });
    $suite->test('SESSION-1', 'Khóa tài khoản vô hiệu hóa phiên cũ', 'Phiên đăng nhập', 'Admin HTTP 303; phiên User B bị chuyển về đăng nhập', function () use ($c, $pdo, $u, $ids, $markers) {
        $updated = $c['admin']->post('users', 'user_update', ['id' => $u['bob']['id'], 'role' => 'user', 'status' => 'locked']);
        $r = $c['bob']->get('p=record&id=' . $ids['bob']);
        return observed($r, 303, $updated['status'] === 303 && (row($pdo, 'users', $u['bob']['id'])['status'] ?? '') === 'locked' && !str_contains($r['body'], $markers['bob']),
            ['Dùng lại cookie đăng nhập trước khi Admin khóa.']);
    });
    $suite->test('SESSION-2', 'Mở khóa không hồi sinh phiên cũ', 'Phiên đăng nhập', 'Mở khóa HTTP 303; cookie cũ vẫn cần đăng nhập lại', function () use ($c, $u) {
        $updated = $c['admin']->post('users', 'user_update', ['id' => $u['bob']['id'], 'role' => 'user', 'status' => 'active']);
        $r = $c['bob']->get('p=dashboard');
        return observed($r, 303, $updated['status'] === 303);
    });
    $c['bob']->login($u['bob']);
    $suite->test('SESSION-3', 'Hạ vai trò Staff thu hồi quyền trong phiên cũ', 'Phiên đăng nhập', 'HTTP 303 ở phiên cũ; đăng nhập lại không được sửa hồ sơ từng được giao', function () use ($c, $pdo, $u, $ids) {
        $c['admin']->post('assignments', 'assign', ['id' => $ids['assigned'], 'staff_id' => $u['staff2']['id']]);
        $changed = $c['admin']->post('users', 'user_update', ['id' => $u['staff2']['id'], 'role' => 'user', 'status' => 'active']);
        $old = $c['staff2']->get('p=dashboard');
        $login = $c['staff2']->login($u['staff2']);
        $before = row($pdo, 'records', $ids['assigned']);
        $r = $c['staff2']->post('records', 'record_edit', ['id' => $ids['assigned'], 'title' => 'Vai trò đã đổi', 'content' => 'Không được ghi']);
        return observed($r, 403, $changed['status'] === 303 && $old['status'] === 303 && $login['status'] === 303 && row($pdo, 'records', $ids['assigned']) === $before);
    });
    $secondAlice = new TestHttpClient($port);
    $secondAlice->login($u['alice']);
    $suite->test('SESSION-4', 'Đổi mật khẩu thu hồi các phiên đăng nhập khác', 'Phiên đăng nhập', 'Đổi mật khẩu HTTP 303; phiên thứ hai bị chuyển về đăng nhập', function () use ($c, $secondAlice, $pdo, &$u) {
        $new = bin2hex(random_bytes(18)) . 'Z9!';
        $changed = $c['alice']->post('profile', 'password', ['old' => $u['alice']['password'], 'password' => $new]);
        $r = $secondAlice->get('p=dashboard');
        $dbUser = row($pdo, 'users', $u['alice']['id']);
        $ok = $changed['status'] === 303 && password_verify($new, $dbUser['password']);
        if ($ok) $u['alice']['password'] = $new;
        return observed($r, 303, $ok, ['Hai cookie độc lập cùng một tài khoản; không đưa mật khẩu vào báo cáo.']);
    });
    // Refresh current token after session regeneration, without creating a new login.
    $c['alice']->get('p=dashboard');
    $reportId = 0;
    $suite->test('REPORT-1', 'Người dùng gửi báo cáo truy cập trái quyền', 'Báo cáo', 'HTTP 303; báo cáo thuộc người đang đăng nhập', function () use ($c, $pdo, $u, &$reportId) {
        $r = $c['alice']->post('reports', 'report', ['title' => 'Báo cáo riêng User A', 'description' => 'Phát hiện thao tác bị từ chối trong bài thực hành', 'severity' => 'medium', 'user_id' => $u['bob']['id']]);
        $reportId = (int)scalar($pdo, 'SELECT id FROM reports WHERE title=? ORDER BY id DESC LIMIT 1', ['Báo cáo riêng User A']);
        return observed($r, 303, $reportId > 0 && (int)(row($pdo, 'reports', $reportId)['user_id'] ?? 0) === $u['alice']['id']);
    });
    $suite->test('REPORT-2', 'Báo cáo của người khác không lộ trong danh sách', 'Báo cáo', 'HTTP 200; không có tiêu đề báo cáo riêng User A', function () use ($c) {
        $r = $c['bob']->get('p=reports');
        return observed($r, 200, !str_contains($r['body'], 'Báo cáo riêng User A'));
    });
    $suite->test('REPORT-3', 'User không tự đánh dấu xử lý báo cáo', 'Báo cáo', 'HTTP 403; trạng thái báo cáo vẫn open', function () use ($c, $pdo, &$reportId) {
        $r = $c['alice']->post('reports', 'resolve', ['id' => $reportId]);
        return observed($r, 403, (row($pdo, 'reports', $reportId)['status'] ?? '') === 'open');
    });
    $suite->test('REPORT-4', 'Admin xử lý được báo cáo', 'Báo cáo', 'HTTP 303; trạng thái resolved', function () use ($c, $pdo, &$reportId) {
        $r = $c['admin']->post('reports', 'resolve', ['id' => $reportId]);
        return observed($r, 303, (row($pdo, 'reports', $reportId)['status'] ?? '') === 'resolved');
    });
    $suite->test('SHARE-7', 'Khóa chủ hồ sơ tạm dừng quyền chia sẻ', 'Chia sẻ', 'Người nhận đọc HTTP 403 khi chủ sở hữu bị khóa', function () use ($c, $u, $ids) {
        $shared = $c['alice']->post('sharing', 'share_add', ['id' => $ids['alice'], 'recipient_email' => $u['bob']['email']]);
        $locked = $c['admin']->post('users', 'user_update', ['id' => $u['alice']['id'], 'role' => 'user', 'status' => 'locked']);
        $r = $c['bob']->get('p=record&id=' . $ids['alice']);
        $c['admin']->post('users', 'user_update', ['id' => $u['alice']['id'], 'role' => 'user', 'status' => 'active']);
        return observed($r, 403, $shared['status'] === 303 && $locked['status'] === 303);
    });
    $suite->test('AUDIT-1', 'Máy chủ ghi nhật ký các yêu cầu bị từ chối', 'Nhật ký', 'Có DENIED, DENIED_CSRF và người thực hiện', function () use ($pdo, $u) {
        $denied = (int)scalar($pdo, "SELECT COUNT(*) FROM audit_logs WHERE action='DENIED' AND user_id=?", [$u['bob']['id']]);
        $csrf = (int)scalar($pdo, "SELECT COUNT(*) FROM audit_logs WHERE action='DENIED_CSRF'");
        return ['ok' => $denied > 0 && $csrf > 0, 'actual' => 'DENIED của User B: ' . $denied . '; DENIED_CSRF: ' . $csrf,
                'evidence' => ['Đọc nhật ký trong DB kiểm thử sau các yêu cầu HTTP thực tế.']];
    });
    $suite->test('AUDIT-2', 'Admin xem được nhật ký toàn hệ thống', 'Nhật ký', 'HTTP 200 và có sự kiện DENIED', function () use ($c) {
        $r = $c['admin']->get('p=audit');
        return observed($r, 200, str_contains($r['body'], 'DENIED'));
    });
    $suite->test('LEGACY-1', 'Endpoint mô phỏng cũ không tạo kết quả PASS giả', 'Kết quả kiểm thử', 'POST action=test trả 403; bảng mô phỏng không thêm dữ liệu', function () use ($c, $pdo) {
        $before = (int)scalar($pdo, 'SELECT COUNT(*) FROM security_tests');
        $r = $c['admin']->post('testing', 'test', ['mode' => 'secure', 'type' => 'IDOR']);
        return observed($r, 403, (int)scalar($pdo, 'SELECT COUNT(*) FROM security_tests') === $before,
            ['Gửi trực tiếp action cũ cùng CSRF hợp lệ vẫn bị từ chối.']);
    });
    $suite->test('LEGACY-2', 'Tham số secure trên URL không sinh kết quả kiểm thử', 'Kết quả kiểm thử', 'HTTP 200 chỉ hiển thị hướng dẫn; không ghi kết quả mô phỏng', function () use ($c, $pdo) {
        $before = (int)scalar($pdo, 'SELECT COUNT(*) FROM security_tests');
        $r = $c['admin']->get('p=testing&mode=secure&type=IDOR&action=test');
        return observed($r, 200, (int)scalar($pdo, 'SELECT COUNT(*) FROM security_tests') === $before);
    });
    $suite->test('LOGIN-1', 'Giới hạn năm lần đăng nhập sai theo tài khoản', 'Xác thực', 'Năm lần sai HTTP 422; lần thứ sáu HTTP 429', function () use ($port, $u) {
        $client = new TestHttpClient($port);
        $client->get('p=login');
        $statuses = [];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $r = $client->post('login', 'login', ['email' => $u['admin2']['email'], 'password' => 'MatKhauKhongDung-' . $attempt]);
            $statuses[] = $r['status'];
        }
        $blocked = $client->post('login', 'login', ['email' => $u['admin2']['email'], 'password' => 'MatKhauKhongDung-tiep']);
        return observed($blocked, 429, $statuses === [422, 422, 422, 422, 422],
            ['Năm phản hồi đầu: ' . implode(', ', $statuses) . '; giữ cùng một tài khoản và IP.']);
    });
    $suite->test('LOGIN-2', 'Tài khoản hợp lệ khác vẫn đăng nhập được trên localhost', 'Xác thực', 'HTTP 303 khi chưa chạm ngưỡng giới hạn IP', function () use ($port, $u) {
        $client = new TestHttpClient($port);
        return observed($client->login($u['staff']), 303, $client->csrf !== '',
            ['Cùng IP 127.0.0.1; tài khoản khác có thông tin đăng nhập hợp lệ.']);
    });
    $suite->test('INTEGRITY-1', 'Các phép thử không làm hỏng khóa ngoại', 'Tính toàn vẹn', 'PRAGMA foreign_key_check trả về 0 lỗi', function () use ($pdo) {
        $errors = $pdo->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC);
        return ['ok' => count($errors) === 0, 'actual' => 'Lỗi khóa ngoại: ' . count($errors), 'evidence' => []];
    });
} catch (Throwable $e) {
    $fatal = $e->getMessage();
    $suite->cases[] = ['id' => 'RUNNER', 'name' => 'Chuẩn bị hoặc thực thi bộ kiểm thử', 'category' => 'Hạ tầng kiểm thử',
        'expected' => 'Khởi động được môi trường HTTP cô lập', 'actual' => $fatal, 'status' => 'ERROR', 'evidence' => []];
    fwrite(STDERR, 'ERROR: ' . $fatal . "\n");
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    $pdo = null;
    if (isset($fixture)) $fixture['pdo'] = null;
}
$summary = ['total' => count($suite->cases), 'passed' => 0, 'failed' => 0, 'errors' => 0];
foreach ($suite->cases as $case) {
    $summary[$case['status'] === 'PASS' ? 'passed' : ($case['status'] === 'FAIL' ? 'failed' : 'errors')]++;
}
$report = [
    'schema_version' => 1,
    'project' => 'SecureAccess',
    'suite' => 'HTTP_ACCESS_CONTROL',
    'run_id' => $runId,
    'started_at_utc' => $started,
    'finished_at_utc' => gmdate('c'),
    'php_version' => PHP_VERSION,
    'source_sha256' => $fingerprint['source_sha256'],
    'source_files' => $fingerprint['source_files'],
    'isolated' => true,
    'target' => 'PHP built-in server tại 127.0.0.1; cơ sở dữ liệu SQLite tạm',
    'scope' => 'Các ca trong báo cáo gửi HTTP thật vào mã ứng dụng. Dữ liệu đang dùng không được đọc hay chỉnh sửa.',
    'limitations' => 'Kết quả áp dụng cho mã nguồn và môi trường kiểm thử này. Cấu hình Apache/XAMPP trên máy đích cần kiểm tra riêng. Không phải kết luận hệ thống không còn mọi lỗ hổng.',
    'summary' => $summary,
    'cases' => $suite->cases,
];
$saveError = false;
try {
    $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $archive = $outputDir . DIRECTORY_SEPARATOR . $runId . '.json';
    if (file_put_contents($archive, $json . "\n", LOCK_EX) === false) throw new RuntimeException('Không ghi được JSON kết quả.');
    // A completed run replaces latest only after all case results exist.
    if (file_put_contents($outputDir . '/latest.json', $json . "\n", LOCK_EX) === false) throw new RuntimeException('Không ghi được latest.json.');
    $csv = fopen($outputDir . '/latest.csv', 'wb');
    if ($csv === false) throw new RuntimeException('Không ghi được CSV kết quả.');
    fwrite($csv, "\xEF\xBB\xBF");
    fputcsv($csv, ['Mã', 'Kịch bản', 'Nhóm', 'Mong đợi', 'Thực tế', 'Kết quả', 'Bằng chứng'], ',', '"', '');
    foreach ($suite->cases as $case) fputcsv($csv, [$case['id'], $case['name'], $case['category'], $case['expected'], $case['actual'], $case['status'], implode(' | ', $case['evidence'])], ',', '"', '');
    fclose($csv);
    echo "\nTổng: {$summary['total']}; PASS: {$summary['passed']}; FAIL: {$summary['failed']}; ERROR: {$summary['errors']}\n";
    echo 'Kết quả: ' . $outputDir . DIRECTORY_SEPARATOR . "latest.json\n";
    echo 'Bảng CSV: ' . $outputDir . DIRECTORY_SEPARATOR . "latest.csv\n";
} catch (Throwable $e) {
    $saveError = true;
    fwrite(STDERR, 'Không lưu được báo cáo: ' . $e->getMessage() . "\n");
}
putenv('SA_DATA_DIR=' . $sourceDataDir);
if (isset($options['keep-fixture'])) {
    echo 'Giữ dữ liệu thử nghiệm để chẩn đoán: ' . $fixtureDir . "\n";
} else {
    removeFixture($fixtureDir);
}
exit($saveError || $fatal !== null ? 2 : ($summary['failed'] + $summary['errors'] > 0 ? 1 : 0));
