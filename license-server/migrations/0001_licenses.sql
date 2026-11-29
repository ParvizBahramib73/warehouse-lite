CREATE TABLE IF NOT EXISTS licenses (
  installation_id TEXT PRIMARY KEY,
  plan TEXT NOT NULL CHECK(plan IN ('trial','paid','gift','revoked')),
  started_at INTEGER NOT NULL,
  expires_at INTEGER,
  revoked_at INTEGER,
  note TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_license_updated ON licenses(updated_at DESC);
