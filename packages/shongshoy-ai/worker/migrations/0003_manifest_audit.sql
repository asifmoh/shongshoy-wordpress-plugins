CREATE TABLE manifest_clock (
  id INTEGER PRIMARY KEY CHECK (id=1),
  version INTEGER NOT NULL
);
INSERT INTO manifest_clock (id,version) VALUES (1,0);

CREATE TRIGGER manifest_article_insert AFTER INSERT ON articles
BEGIN
  UPDATE manifest_clock SET version=version+1 WHERE id=1;
END;

CREATE TRIGGER manifest_article_change AFTER UPDATE OF hash,status ON articles
WHEN OLD.hash<>NEW.hash OR OLD.status<>NEW.status
BEGIN
  UPDATE manifest_clock SET version=version+1 WHERE id=1;
END;
