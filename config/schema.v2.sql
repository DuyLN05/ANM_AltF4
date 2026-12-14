ALTER TABLE records ADD COLUMN classification TEXT NOT NULL DEFAULT 'private' CHECK(classification IN ('public','internal','private','restricted'));
ALTER TABLE personal_shares ADD COLUMN expires_at TEXT;
CREATE TABLE access_requests (
 id INTEGER PRIMARY KEY AUTOINCREMENT, requested_record_id INTEGER NOT NULL, requester_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
 reason TEXT NOT NULL, duration_hours INTEGER NOT NULL CHECK(duration_hours IN (1,24,72,168)),
 status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','approved','denied','cancelled')),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, decided_at TEXT, decided_by INTEGER REFERENCES users(id)
);
CREATE UNIQUE INDEX idx_request_pending ON access_requests(requester_id,requested_record_id) WHERE status='pending';
CREATE INDEX idx_request_record ON access_requests(requested_record_id,status);
CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, message TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, read_at TEXT);
CREATE INDEX idx_notifications_user ON notifications(user_id,id);
CREATE TABLE attachments (id INTEGER PRIMARY KEY AUTOINCREMENT, record_id INTEGER NOT NULL REFERENCES records(id) ON DELETE CASCADE, uploaded_by INTEGER NOT NULL REFERENCES users(id), filename TEXT NOT NULL, mime TEXT NOT NULL, bytes INTEGER NOT NULL CHECK(bytes BETWEEN 1 AND 2097152), data BLOB NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE INDEX idx_attachments_record ON attachments(record_id);
