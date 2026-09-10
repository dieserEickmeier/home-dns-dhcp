CREATE TABLE query_log (
  id      BIGINT AUTO_INCREMENT PRIMARY KEY,
  ts      DATETIME NOT NULL,
  client  VARCHAR(45) NOT NULL,
  qname   VARCHAR(255) NOT NULL,
  qtype   VARCHAR(16) NOT NULL
) Engine=InnoDB CHARACTER SET 'utf8mb4';

CREATE INDEX ts_index ON query_log(ts);
CREATE INDEX qname_index ON query_log(qname);

INSERT INTO app_settings (`key`, `value`) VALUES ('query_log_enabled', '0');
