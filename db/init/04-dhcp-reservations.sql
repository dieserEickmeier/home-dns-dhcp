CREATE TABLE dhcp_reservations (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  mac      VARCHAR(17) NOT NULL,
  ip       VARCHAR(45) NOT NULL,
  hostname VARCHAR(63) DEFAULT NULL,
  UNIQUE KEY mac_unique (mac),
  UNIQUE KEY ip_unique (ip)
) Engine=InnoDB CHARACTER SET 'utf8mb4';

-- migrated from the previous static dhcp/reservations.conf
INSERT INTO dhcp_reservations (mac, ip, hostname) VALUES
  ('b8:27:eb:63:5a:1a', '192.168.169.23', 'lx-zigbee'),
  ('b8:27:eb:e8:b3:36', '192.168.169.209', 'lx-zigbee2'),
  ('6c:4b:90:3a:16:df', '192.168.169.99', 'lx-host'),
  ('18:e8:29:fa:0d:b8', '192.168.169.19', 'ap1'),
  ('18:e8:29:c9:0e:54', '192.168.169.14', 'ap2'),
  ('74:ac:b9:b3:ae:d3', '192.168.169.21', 'ap3'),
  ('74:ac:b9:20:0f:fb', '192.168.169.8', 'ap4'),
  ('6c:bf:b5:02:af:fd', '192.168.169.101', 'nas'),
  ('b8:27:eb:af:10:2e', '192.168.169.95', 'lx-octopi'),
  ('40:2a:8f:0a:c5:22', '192.168.169.141', 'wechselrichter');
