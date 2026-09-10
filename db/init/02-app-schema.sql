-- Application settings for the DNS web UI
CREATE TABLE app_settings (
  `key`   VARCHAR(64) NOT NULL PRIMARY KEY,
  `value` TEXT
) Engine=InnoDB CHARACTER SET 'utf8mb4';

CREATE TABLE app_upstreams (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  address  VARCHAR(64) NOT NULL,
  position INT NOT NULL DEFAULT 0
) Engine=InnoDB CHARACTER SET 'utf8mb4';

-- default local zone name, overridable in web UI
INSERT INTO app_settings (`key`, `value`) VALUES ('local_zone', 'home.lan');

-- mirrors the previously used Quad9 resolver (plain DNS, DoH is not supported by
-- the recursor's forward-zones mechanism), editable/removable in web UI
INSERT INTO app_upstreams (address, position) VALUES
  ('9.9.9.9', 0),
  ('149.112.112.112', 1);
