<?php
declare(strict_types=1);
if (!defined('SA_WEB_ENTRY')) {
    http_response_code(403);
    exit;
}

/** Central policy. Unknown operations/roles are denied. Never use a posted role/owner. */
function canRecord(array $record, string $operation, ?array $actor = null): bool
{
    global $me;
    $actor = $actor ?? ($me ?: null);
    if (!$actor || $actor['status'] !== 'active'
        || !in_array($actor['role'], ['admin', 'staff', 'user'], true)
        || !in_array($operation, ['read', 'edit', 'delete', 'share', 'assign'], true)) {
        return false;
    }
    if ($actor['role'] === 'admin') {
        return true;
    }
    if ($operation === 'assign') {
        return false;
    }
    if ((int)$record['user_id'] === (int)$actor['id']) {
        return true;
    }
    if (($record['classification'] ?? 'private') === 'restricted') return false;
    if ($actor['role'] === 'staff' && (int)($record['assigned_to'] ?? 0) === (int)$actor['id']
        && in_array($operation, ['read', 'edit'], true)) {
        return true;
    }
    if ($operation === 'read') {
        if (($record['owner_status'] ?? '') === 'active' && ($record['classification'] === 'public' || ($record['classification'] === 'internal' && $actor['role'] === 'staff'))) return true;
        // Sharing is a separate, read-only grant. A locked owner's shares are suspended.
        return (bool)q("SELECT 1 FROM personal_shares s JOIN users owner ON owner.id=? AND owner.status='active' WHERE s.record_id=? AND s.recipient_id=? AND (s.expires_at IS NULL OR s.expires_at>CURRENT_TIMESTAMP)", [
            $record['user_id'], $record['id'], $actor['id'],
        ])->fetchColumn();
    }
    return false;
}

function getRecord(int $id)
{
    return q('SELECT r.*,o.fullname AS owner_name,o.status AS owner_status,s.fullname AS assigned_name FROM records r JOIN users o ON o.id=r.user_id LEFT JOIN users s ON s.id=r.assigned_to WHERE r.id=?', [$id])->fetch();
}

function requireRecord(int $id, string $operation = 'read'): array
{
    $record = getRecord($id);
    // Identical outward response for nonexistent IDs and unauthorized existing records.
    if (!$record || !canRecord($record, $operation)) {
        rejectAccess('record_' . $operation, ['record_id' => $id]);
    }
    return $record;
}

/** Filter in SQL before rows are rendered; the same object policy checks every detail/mutation. */
function visibleRecords(string $mode = 'all', string $search = '', string $classification = ''): array
{
    global $me;
    if (!$me || !in_array($me['role'], ['admin', 'staff', 'user'], true)) {
        return [];
    }
    $shared = "EXISTS(SELECT 1 FROM personal_shares ps WHERE ps.record_id=r.id AND ps.recipient_id=? AND o.status='active' AND r.classification<>'restricted' AND (ps.expires_at IS NULL OR ps.expires_at>CURRENT_TIMESTAMP))";
    $sql = 'SELECT r.*,o.fullname AS owner_name,o.status AS owner_status,s.fullname AS assigned_name,' . $shared . ' AS is_shared FROM records r JOIN users o ON o.id=r.user_id LEFT JOIN users s ON s.id=r.assigned_to WHERE ';
    $params = [$me['id']];
    if ($mode === 'assigned') {
        if (!in_array($me['role'], ['admin', 'staff'], true)) {
            return [];
        }
        if ($me['role'] === 'admin') {
            $sql .= 'r.assigned_to IS NOT NULL';
        } else {
            $sql .= "r.assigned_to=? AND r.classification<>'restricted'";
            $params[] = $me['id'];
        }
    } elseif ($mode === 'shared') {
        $sql .= $shared;
        $params[] = $me['id'];
    } elseif ($mode === 'own') {
        $sql .= 'r.user_id=?';
        $params[] = $me['id'];
    } elseif ($mode === 'all') {
        if ($me['role'] === 'admin') {
            $sql .= '1=1';
        } else {
            $sql .= "(r.user_id=? OR (r.classification<>'restricted' AND ((?='staff' AND r.assigned_to=?) OR " . $shared . " OR (o.status='active' AND (r.classification='public' OR (r.classification='internal' AND ?='staff'))))))";
            array_push($params, $me['id'], $me['role'], $me['id'], $me['id'], $me['role']);
        }
    } else {
        return [];
    }
    if ($search !== '') { $sql .= ' AND (instr(lower(r.title),lower(?))>0 OR CAST(r.id AS TEXT)=?)'; array_push($params,$search,$search); }
    if (in_array($classification,['public','internal','private','restricted'],true)) { $sql .= ' AND r.classification=?'; $params[]=$classification; }
    return q($sql . ' ORDER BY r.id DESC LIMIT 200', $params)->fetchAll();
}

