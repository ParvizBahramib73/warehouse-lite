CREATE TABLE IF NOT EXISTS admins (
  id TEXT PRIMARY KEY,username TEXT NOT NULL UNIQUE,password_hash TEXT NOT NULL,totp_secret TEXT NOT NULL,
  last_totp_step INTEGER NOT NULL DEFAULT -1,last_login TEXT,role TEXT NOT NULL DEFAULT 'owner',created_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS sessions (
  id TEXT PRIMARY KEY,admin_id TEXT NOT NULL REFERENCES admins(id) ON DELETE CASCADE,
  csrf TEXT NOT NULL,expires_at INTEGER NOT NULL,created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_sessions_expires ON sessions(expires_at);
CREATE TABLE IF NOT EXISTS failed_logins (username TEXT NOT NULL,client_hash TEXT NOT NULL,at INTEGER NOT NULL);
CREATE INDEX IF NOT EXISTS idx_failed_logins ON failed_logins(username,at);
CREATE TABLE IF NOT EXISTS accounts (
  id TEXT PRIMARY KEY,name TEXT NOT NULL,phone TEXT NOT NULL DEFAULT '',email TEXT NOT NULL DEFAULT '',
  notes TEXT NOT NULL DEFAULT '',plan TEXT NOT NULL CHECK(plan IN('unassigned','trial','paid','gift','revoked')),
  trial_started_at TEXT,expires_at TEXT,
  sync_enabled INTEGER NOT NULL DEFAULT 0 CHECK(sync_enabled IN(0,1)),
  admin_read_consent INTEGER NOT NULL DEFAULT 0 CHECK(admin_read_consent IN(0,1)),
  privacy_version TEXT,consent_at TEXT,created_at TEXT NOT NULL,updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_accounts_created ON accounts(created_at DESC);
CREATE TABLE IF NOT EXISTS receipts (
  id TEXT PRIMARY KEY,account_id TEXT NOT NULL REFERENCES accounts(id),amount_rial INTEGER NOT NULL CHECK(amount_rial>0),
  method TEXT NOT NULL,reference TEXT NOT NULL DEFAULT '',note TEXT NOT NULL DEFAULT '',paid_at TEXT NOT NULL,created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_receipts_month ON receipts(paid_at);
CREATE TABLE IF NOT EXISTS devices (
  id TEXT PRIMARY KEY,account_id TEXT NOT NULL REFERENCES accounts(id),label TEXT NOT NULL,
  token_hash TEXT NOT NULL UNIQUE,created_at TEXT NOT NULL,revoked_at TEXT,last_seen_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_devices_account ON devices(account_id);
CREATE TABLE IF NOT EXISTS consents (
  id TEXT PRIMARY KEY,account_id TEXT NOT NULL REFERENCES accounts(id),device_id TEXT NOT NULL REFERENCES devices(id),
  sync_enabled INTEGER NOT NULL,admin_read_consent INTEGER NOT NULL,privacy_version TEXT,created_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS snapshots (
  account_id TEXT PRIMARY KEY REFERENCES accounts(id),revision INTEGER NOT NULL,payload TEXT NOT NULL,
  iv TEXT NOT NULL,tag TEXT NOT NULL,hash TEXT NOT NULL,counts_json TEXT NOT NULL,updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS audit (
  id TEXT PRIMARY KEY,admin_id TEXT NOT NULL REFERENCES admins(id),action TEXT NOT NULL,
  account_id TEXT,details_json TEXT NOT NULL,created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_audit_recent ON audit(created_at DESC);
CREATE TABLE IF NOT EXISTS idempotency (
  k TEXT NOT NULL,admin_id TEXT NOT NULL REFERENCES admins(id),value TEXT NOT NULL,created_at TEXT NOT NULL,
  PRIMARY KEY(k,admin_id)
);

CREATE TABLE IF NOT EXISTS client_rate (
  device_id TEXT NOT NULL, operation TEXT NOT NULL, time_slot INTEGER NOT NULL,
  hits INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY(device_id,operation,time_slot)
);
