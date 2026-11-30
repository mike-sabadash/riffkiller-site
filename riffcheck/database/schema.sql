-- Riff Check schema (SQLite). Money is stored in cents. Times are ISO-8601 UTC strings.
-- Applied idempotently by src/db.php on first connection.

CREATE TABLE IF NOT EXISTS customers (
  id INTEGER PRIMARY KEY,
  name TEXT NOT NULL,
  email TEXT NOT NULL,
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS customers_email ON customers(email);

CREATE TABLE IF NOT EXISTS riffs (
  id INTEGER PRIMARY KEY,
  slug TEXT NOT NULL UNIQUE,
  artist TEXT NOT NULL,
  title TEXT NOT NULL,
  section TEXT NOT NULL DEFAULT '',
  reference_url TEXT NOT NULL DEFAULT '',
  image_url TEXT NOT NULL DEFAULT '',
  difficulty TEXT NOT NULL DEFAULT '',
  is_available INTEGER NOT NULL DEFAULT 1,
  sort INTEGER NOT NULL DEFAULT 100,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS orders (
  id INTEGER PRIMARY KEY,
  public_number TEXT UNIQUE,
  access_token TEXT NOT NULL UNIQUE,
  customer_id INTEGER NOT NULL REFERENCES customers(id),
  riff_id INTEGER REFERENCES riffs(id),
  order_type TEXT NOT NULL CHECK (order_type IN ('catalog','custom')),
  custom_artist TEXT NOT NULL DEFAULT '',
  custom_title TEXT NOT NULL DEFAULT '',
  custom_section TEXT NOT NULL DEFAULT '',
  custom_reference_url TEXT NOT NULL DEFAULT '',
  custom_timecode TEXT NOT NULL DEFAULT '',
  customer_problem TEXT NOT NULL,
  commercial_status TEXT NOT NULL DEFAULT 'DRAFT',
  upload_status TEXT NOT NULL DEFAULT 'PENDING',
  production_status TEXT NOT NULL DEFAULT 'NOT_STARTED',
  amount_cents INTEGER NOT NULL,
  currency TEXT NOT NULL DEFAULT 'USD',
  consent_at TEXT NOT NULL,
  publish_permission INTEGER NOT NULL DEFAULT 0,
  lang TEXT NOT NULL DEFAULT 'en',
  utm_source TEXT NOT NULL DEFAULT '',
  utm_medium TEXT NOT NULL DEFAULT '',
  utm_campaign TEXT NOT NULL DEFAULT '',
  internal_notes TEXT NOT NULL DEFAULT '',
  diagnosis TEXT NOT NULL DEFAULT '{}',
  response_message TEXT NOT NULL DEFAULT '',
  owner_message TEXT NOT NULL DEFAULT '',
  edit_status TEXT NOT NULL DEFAULT '',
  translation_status TEXT NOT NULL DEFAULT '',
  due_at TEXT,
  paid_at TEXT,
  delivered_at TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS orders_status ON orders(commercial_status, production_status);

CREATE TABLE IF NOT EXISTS media_assets (
  id INTEGER PRIMARY KEY,
  order_id INTEGER NOT NULL REFERENCES orders(id),
  asset_type TEXT NOT NULL CHECK (asset_type IN ('customer_video','response_video')),
  storage_key TEXT NOT NULL,
  preview_key TEXT NOT NULL DEFAULT '',
  mime_type TEXT NOT NULL DEFAULT '',
  expected_size INTEGER NOT NULL DEFAULT 0,
  size INTEGER NOT NULL DEFAULT 0,
  duration REAL,
  width INTEGER,
  height INTEGER,
  validation_status TEXT NOT NULL DEFAULT 'UPLOADING',
  validation_error TEXT NOT NULL DEFAULT '',
  is_current INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS media_order ON media_assets(order_id, asset_type, is_current);

CREATE TABLE IF NOT EXISTS payments (
  id INTEGER PRIMARY KEY,
  order_id INTEGER NOT NULL REFERENCES orders(id),
  provider TEXT NOT NULL,
  provider_payment_id TEXT UNIQUE,
  checkout_url TEXT NOT NULL DEFAULT '',
  amount_cents INTEGER NOT NULL,
  currency TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'CREATED',
  expires_at TEXT,
  provider_ref TEXT NOT NULL DEFAULT '',      -- e.g. blockchain transaction id once paid
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS payments_order ON payments(order_id);

-- Every webhook event is stored once; a repeated delivery is recognised by (provider, event_id).
CREATE TABLE IF NOT EXISTS payment_events (
  id INTEGER PRIMARY KEY,
  provider TEXT NOT NULL,
  event_id TEXT NOT NULL,
  event_type TEXT NOT NULL,
  provider_payment_id TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL,
  UNIQUE(provider, event_id)
);

CREATE TABLE IF NOT EXISTS order_events (
  id INTEGER PRIMARY KEY,
  order_id INTEGER NOT NULL REFERENCES orders(id),
  event_type TEXT NOT NULL,
  metadata TEXT NOT NULL DEFAULT '{}',
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS order_events_order ON order_events(order_id);

CREATE TABLE IF NOT EXISTS settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS waitlist (
  id INTEGER PRIMARY KEY,
  email TEXT NOT NULL UNIQUE,
  created_at TEXT NOT NULL,
  notified_at TEXT
);

-- Notifications are deduplicated by key, so a repeated webhook never notifies twice.
CREATE TABLE IF NOT EXISTS notifications (
  id INTEGER PRIMARY KEY,
  dedupe_key TEXT NOT NULL UNIQUE,
  channel TEXT NOT NULL,
  recipient TEXT NOT NULL DEFAULT '',
  subject TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL,
  error TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL
);

-- Daily totals only: no cookies, no IP, no ids, no customer text.
CREATE TABLE IF NOT EXISTS analytics (
  day TEXT NOT NULL,
  name TEXT NOT NULL,
  source TEXT NOT NULL DEFAULT '',
  count INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (day, name, source)
);

CREATE TABLE IF NOT EXISTS rate_limits (
  bucket TEXT PRIMARY KEY,
  window_start INTEGER NOT NULL,
  count INTEGER NOT NULL
);

-- One-time data changes shipped through git (deploy/data-ops/*.php), each applied once. Owner 30.11.2026.
CREATE TABLE IF NOT EXISTS data_ops (
  name TEXT PRIMARY KEY,
  applied_at TEXT NOT NULL,
  result TEXT
);
