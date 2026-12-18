<?php
declare(strict_types=1);
require_once __DIR__.'/policy.php';
require_once __DIR__.'/incidents.php';

function natural(mixed $raw): int
{
    if (!is_string($raw) && !is_int($raw)) return 0;
    return (int)filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
}

function ticketId(mixed $raw): int
{
    if (is_string($raw) && preg_match('/^(?:PH-)?0*([0-9]{1,10})$/iD',$raw,$m)) {
        $raw = $m[1];
    }
    return natural($raw);
}

function field(array $input, string $key, int $max): string
{
    $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    if ($value === '' || !mb_check_encoding($value,'UTF-8') || mb_strlen($value)>$max) {
        throw new HttpFault("Vui lòng nhập từ 1 đến $max ký tự cho mỗi trường tương ứng.",422);
    }
    return $value;
}

function ticketList(PDO $db, array $actor): array
{
    [$filter,$values] = ticketFilter($actor,'list');
    $sql = "SELECT t.id,t.subject,t.location,t.tasks,t.owner_id,t.agent_id,t.answer IS NOT NULL AS answered,
            t.created_at,t.updated_at, o.display_name AS owner, a.display_name AS agent
            FROM tickets t JOIN accounts o ON t.owner_id=o.id
            LEFT JOIN accounts a ON t.agent_id=a.id
            WHERE $filter ORDER BY t.updated_at DESC,t.id DESC";
    $rows = query($db,$sql,$values)->fetchAll();
    foreach ($rows as &$row) {
        if ($row['tasks']!==null) $row['tasks'] = json_decode($row['tasks'],true,512,JSON_THROW_ON_ERROR);
        $row['state'] = $row['answered'] ? 'done' : ($row['agent_id'] === null ? 'new' : 'active');
        unset($row['answered']);
    }
    return $rows;
}

function recordEvent(PDO $db, array $actor, string $op, array $input, int $code): void
{
    $id = in_array($op,['view','edit','delete','assign','resolve','create'],true)
        ? (natural($input['id'] ?? null) ?: null) : null;
    query($db,'INSERT INTO events(actor_id,operation,ticket_id,outcome) VALUES(?,?,?,?)',
        [$actor['id'],$op,$id,$code]);
}

function findTicket(PDO $db, array $actor, string $op, int $id): ?array
{
    [$filter,$args] = ticketFilter($actor,$op);
    $sql = "SELECT t.id,t.owner_id,t.subject,t.location,t.tasks,t.body,t.answer,t.agent_id,t.created_at,t.updated_at,
            o.display_name AS owner,a.display_name AS agent
            FROM tickets t JOIN accounts o ON o.id=t.owner_id
            LEFT JOIN accounts a ON a.id=t.agent_id WHERE t.id=? AND $filter";
    if ($op !== 'view') $sql .= ' FOR UPDATE';
    $ticket = query($db,$sql,[$id,...$args])->fetch();
    if (!$ticket) return null;
    if ($ticket['tasks']!==null) $ticket['tasks'] = json_decode($ticket['tasks'],true,512,JSON_THROW_ON_ERROR);
    return $ticket;
}

function ticketOperation(PDO $db, array $actor, string $op, array $input): array
{
    requireGrant($actor,$op);
    if ($op === 'list') return ['tickets'=>ticketList($db,$actor)];
    if ($op === 'audit') {
        return ['events'=>$db->query('SELECT e.*,a.display_name,a.role FROM events e
            JOIN accounts a ON e.actor_id=a.id ORDER BY e.id DESC LIMIT 200')->fetchAll()];
    }
    if ($op === 'create') {
        $report = incidentInput($input);
        query($db,'INSERT INTO tickets(owner_id,subject,location,tasks,body) VALUES(?,?,?,?,?)',
            [$actor['id'],$report['subject'],$report['location'],json_encode($report['tasks'],JSON_THROW_ON_ERROR),$report['body']]);
        return ['id'=>(int)$db->lastInsertId()];
    }

    $id = natural($input['id'] ?? null);
    $ticket = findTicket($db,$actor,$op,$id);
    if (!$ticket) throw new HttpFault('Phiếu không tồn tại hoặc bạn không có quyền thực hiện thao tác này.',403);

    switch ($op) {
        case 'view':
            return ['ticket'=>$ticket];
        case 'edit':
            $report = incidentInput($input);
            query($db,'UPDATE tickets SET subject=?,location=?,tasks=?,body=? WHERE id=?',
                [$report['subject'],$report['location'],json_encode($report['tasks'],JSON_THROW_ON_ERROR),$report['body'],$id]);
            break;
        case 'delete':
            query($db,'DELETE FROM tickets WHERE id=?',[$id]);
            break;
        case 'assign':
            $raw = $input['agent_id'] ?? null;
            // A second administrator may have assigned this ticket since the queue was loaded.
            if (isset($input['from_queue'])) {
                if ($ticket['agent_id']!==null) throw new HttpFault('Phiếu đã có người phụ trách. Danh sách đã được cập nhật.',409);
                if (!natural($raw)) throw new HttpFault('Hãy chọn một nhân viên hợp lệ.',422);
            }
            if ($raw === '0' || $raw === 0) {
                $agentId = null;
            } else {
                $agentId = natural($raw);
                if (!query($db,"SELECT id FROM accounts WHERE role='staff' AND id=?",[$agentId])->fetchColumn()) {
                    throw new HttpFault('Hãy chọn một nhân viên hợp lệ.',422);
                }
            }
            query($db,'UPDATE tickets SET agent_id=? WHERE id=?',[$agentId,$id]);
            break;
        case 'resolve':
            query($db,'UPDATE tickets SET answer=? WHERE id=?',[field($input,'answer',4000),$id]);
            break;
        default:
            throw new HttpFault('Thao tác không được hỗ trợ.',403);
    }
    return ['id'=>$id];
}

// Shared by normal requests and isolated scenario runs. The caller owns the transaction.
function dispatch(PDO $db, array $actor, string $op, array $input): array
{
    if (!$db->inTransaction()) throw new LogicException('Transaction required');
    if (isset($input['id'])) $input['id'] = ticketId($input['id']);
    try {
        $data = ticketOperation($db,$actor,$op,$input);
        if ($op !== 'list' && $op !== 'audit') {
            recordEvent($db,$actor,$op,$op==='create' ? $data : $input,200);
        }
        return [200,$data];
    } catch (HttpFault $e) {
        recordEvent($db,$actor,$op,$input,$e->getCode());
        return [$e->getCode(),['error'=>$e->getMessage()]];
    }
}
