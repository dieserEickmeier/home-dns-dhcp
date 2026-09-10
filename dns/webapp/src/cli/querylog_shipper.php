<?php
/**
 * Tails /var/log/pdns/querylog.log (written by the recursor's Lua hook,
 * see dns/querylog.lua) and ships new lines into the query_log table.
 * Runs as a long-lived supervisor program.
 */

require_once __DIR__ . '/../lib/Database.php';

const LOG_FILE = '/var/log/pdns/querylog.log';
const OFFSET_FILE = '/var/log/pdns/querylog.offset';

function readOffset(): int
{
    return is_file(OFFSET_FILE) ? (int) file_get_contents(OFFSET_FILE) : 0;
}

function writeOffset(int $offset): void
{
    file_put_contents(OFFSET_FILE, (string) $offset);
}

$db = Database::get();
$offset = readOffset();
$lastCleanup = 0;

while (true) {
    clearstatcache(true, LOG_FILE);

    if (is_file(LOG_FILE)) {
        $size = filesize(LOG_FILE);

        // log file was rotated/truncated
        if ($size < $offset) {
            $offset = 0;
        }

        if ($size > $offset) {
            $fh = fopen(LOG_FILE, 'r');
            fseek($fh, $offset);

            $rows = [];
            while (($line = fgets($fh)) !== false) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $parts = explode("\t", $line);
                if (count($parts) !== 4) {
                    continue;
                }
                [$ts, $client, $qname, $qtype] = $parts;
                $ts = (int) $ts;
                if ($ts <= 0) {
                    continue;
                }
                $rows[] = sprintf(
                    "(FROM_UNIXTIME(%d), '%s', '%s', '%s')",
                    $ts,
                    mysqli_real_escape_string($db, $client),
                    mysqli_real_escape_string($db, $qname),
                    mysqli_real_escape_string($db, $qtype)
                );
            }

            $offset = ftell($fh);
            fclose($fh);
            writeOffset($offset);

            if (!empty($rows)) {
                foreach (array_chunk($rows, 500) as $chunk) {
                    mysqli_query($db, "INSERT INTO query_log (ts, client, qname, qtype) VALUES " . implode(',', $chunk));
                }
            }
        }
    }

    if (time() - $lastCleanup > 3600) {
        mysqli_query($db, "DELETE FROM query_log WHERE ts < (NOW() - INTERVAL 7 DAY)");
        $lastCleanup = time();
    }

    sleep(1);
}
