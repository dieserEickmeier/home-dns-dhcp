<?php
require_once __DIR__ . '/../lib/DnsConfig.php';
require_once __DIR__ . '/../lib/DhcpConfig.php';

DnsConfig::fullSync();
DhcpConfig::writeReservationsFile();
echo "sync ok\n";
