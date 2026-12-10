CREATE TABLE qr_login_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  token_hash TEXT NOT NULL UNIQUE,
  session_hash TEXT NOT NULL,
  state TEXT NOT NULL DEFAULT 'pending',
  user_id INTEGER NULL,
  temporary INTEGER NOT NULL DEFAULT 0,
  redirect_to TEXT NOT NULL DEFAULT '/dashboard',
  ip TEXT NULL,
  device TEXT NULL,
  location TEXT NULL,
  created_at TEXT NOT NULL,
  expires_at TEXT NOT NULL,
  scanned_at TEXT NULL,
  decided_at TEXT NULL,
  consumed_at TEXT NULL
);
CREATE INDEX idx_qr_login_expires ON qr_login_requests (expires_at);
CREATE INDEX idx_qr_login_ip ON qr_login_requests (ip, created_at);
