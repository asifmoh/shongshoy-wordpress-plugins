CREATE TABLE articles (
  post_id INTEGER PRIMARY KEY,
  revision INTEGER NOT NULL,
  hash TEXT NOT NULL,
  status TEXT NOT NULL CHECK (status IN ('queued','ready','deleted','failed')),
  article TEXT,
  document_count INTEGER NOT NULL DEFAULT 0,
  changed INTEGER NOT NULL
);
CREATE INDEX article_status_changed ON articles(status, changed);
CREATE TABLE search_quotas (
  id INTEGER PRIMARY KEY CHECK (id=1),
  day TEXT NOT NULL,
  day_used INTEGER NOT NULL,
  month TEXT NOT NULL,
  month_used INTEGER NOT NULL
);
