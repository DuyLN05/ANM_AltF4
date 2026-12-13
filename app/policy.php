<?php
declare(strict_types=1);

const ROLES = ['admin'=>'Quản trị viên','staff'=>'Nhân viên','user'=>'Người dùng'];
const STATES = ['new'=>'Chờ tiếp nhận','active'=>'Đang xử lý','done'=>'Đã trả lời'];
const OPERATIONS = [
    'list'=>'Liệt kê phiếu', 'view'=>'Xem phiếu', 'create'=>'Tạo phiếu', 'edit'=>'Sửa phiếu',
    'delete'=>'Xóa phiếu', 'assign'=>'Giao hoặc thu hồi phiếu', 'resolve'=>'Trả lời phiếu',
    'audit'=>'Xem nhật ký', 'checks'=>'Chạy kiểm thử', 'export'=>'Xuất minh chứng',
];
// No entry for a role means no grant. The matrix in the UI is rendered from this table.
const GRANTS = [
    'list'    => ['admin'=>'all', 'staff'=>'assigned', 'user'=>'own'],
    'view'    => ['admin'=>'all', 'staff'=>'assigned', 'user'=>'own'],
    'create'  => ['user'=>'yes'],
    'edit'    => ['user'=>'pendingOwner'],
    'delete'  => ['user'=>'pendingOwner'],
    'assign'  => ['admin'=>'open'],
    'resolve' => ['staff'=>'working'],
    'audit'   => ['admin'=>'yes'],
    'checks'  => ['admin'=>'yes'],
    'export'  => ['admin'=>'yes'],
];
const SCOPE_NAMES = [
    'all'=>'Tất cả phiếu', 'assigned'=>'Phiếu được giao', 'own'=>'Phiếu của mình',
    'yes'=>'Cho phép', 'pendingOwner'=>'Phiếu của mình, chờ tiếp nhận',
    'open'=>'Phiếu chưa trả lời', 'working'=>'Phiếu được giao, đang xử lý',
];

final class HttpFault extends RuntimeException {}

function requireGrant(array $actor, string $op): string
{
    return GRANTS[$op][$actor['role']] ?? throw new HttpFault('Bạn không có quyền thực hiện thao tác này.',403);
}

// Applies to SELECT and SELECT ... FOR UPDATE. Never fetch a forbidden ticket into the view.
function ticketFilter(array $actor, string $op): array
{
    return match (requireGrant($actor,$op)) {
        'all' => ['1=1',[]],
        'assigned' => ['t.agent_id=?',[$actor['id']]],
        'own' => ['t.owner_id=?',[$actor['id']]],
        'pendingOwner' => ['t.owner_id=? AND t.agent_id IS NULL AND t.answer IS NULL',[$actor['id']]],
        'open' => ['t.answer IS NULL',[]],
        'working' => ['t.agent_id=? AND t.answer IS NULL',[$actor['id']]],
        default => throw new HttpFault('Không có quyền trên phiếu này.',403),
    };
}

function ticketState(array $ticket): string
{
    if ($ticket['answer'] !== null) return 'done';
    return $ticket['agent_id'] === null ? 'new' : 'active';
}

// UI hints only. The server rechecks the scoped row under a lock before writes.
function showControl(array $actor, string $op, array $ticket): bool
{
    return match (GRANTS[$op][$actor['role']] ?? null) {
        'pendingOwner' => $ticket['owner_id'] === $actor['id'] && ticketState($ticket) === 'new',
        'open' => ticketState($ticket) !== 'done',
        'working' => $ticket['agent_id'] === $actor['id'] && ticketState($ticket) === 'active',
        default => false,
    };
}
