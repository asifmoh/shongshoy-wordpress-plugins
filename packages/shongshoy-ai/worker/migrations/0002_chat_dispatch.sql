CREATE TABLE chat_dispatch (
  id TEXT PRIMARY KEY,
  expires INTEGER NOT NULL
);
CREATE INDEX chat_dispatch_expiry ON chat_dispatch(expires);
