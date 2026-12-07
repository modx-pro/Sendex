<?php

/**
 * Minimal SMTP sink for the integration scenarios (#175).
 *
 * Usage: php smtp-sink.php <port> <output-dir> [host]
 *
 * Accepts plain SMTP (no AUTH, no STARTTLS) and writes every message to
 * <output-dir>/message-<n>.eml plus one JSON line per message in
 * <output-dir>/envelope.jsonl, so assertions can check recipients without parsing MIME.
 * Runs until it is killed by the orchestrator.
 */

$port = isset($argv[1]) ? (int) $argv[1] : 1025;
$dir = isset($argv[2]) ? rtrim((string) $argv[2], '/') : sys_get_temp_dir() . '/sendex-smtp';
$host = isset($argv[3]) ? (string) $argv[3] : '127.0.0.1';

/**
 * @param string $line Raw SMTP command line
 * @return string Bare address from "MAIL FROM:<a@b>" / "RCPT TO:<a@b>"
 */
function sink_extract_address($line)
{
    if (preg_match('/<([^>]*)>/', $line, $matches) === 1) {
        return $matches[1];
    }

    $parts = explode(':', $line, 2);

    return isset($parts[1]) ? trim($parts[1]) : '';
}

/**
 * @param resource $connection
 * @return string|null
 */
function sink_read_line($connection)
{
    $line = fgets($connection, 8192);

    return $line === false ? null : rtrim($line, "\r\n");
}

/**
 * @param resource $connection
 * @param string $dir
 * @param int $counter
 * @return int Updated message counter
 */
function sink_handle_connection($connection, $dir, $counter)
{
    fwrite($connection, "220 sendex-it-sink ESMTP\r\n");

    $from = '';
    $recipients = array();

    while (($line = sink_read_line($connection)) !== null) {
        $upper = strtoupper($line);

        if (strpos($upper, 'EHLO') === 0) {
            fwrite($connection, "250-sendex-it-sink\r\n250 8BITMIME\r\n");
            continue;
        }
        if (strpos($upper, 'HELO') === 0) {
            fwrite($connection, "250 sendex-it-sink\r\n");
            continue;
        }
        if (strpos($upper, 'MAIL FROM:') === 0) {
            $from = sink_extract_address($line);
            $recipients = array();
            fwrite($connection, "250 OK\r\n");
            continue;
        }
        if (strpos($upper, 'RCPT TO:') === 0) {
            $recipients[] = sink_extract_address($line);
            fwrite($connection, "250 OK\r\n");
            continue;
        }
        if ($upper === 'DATA') {
            fwrite($connection, "354 End data with <CR><LF>.<CR><LF>\r\n");
            $data = '';
            while (($dataLine = sink_read_line($connection)) !== null) {
                if ($dataLine === '.') {
                    break;
                }
                if (strpos($dataLine, '..') === 0) {
                    $dataLine = substr($dataLine, 1);
                }
                $data .= $dataLine . "\r\n";
            }

            $counter++;
            $file = $dir . '/message-' . $counter . '.eml';
            file_put_contents($file, $data);
            $entry = array(
                'file' => 'message-' . $counter . '.eml',
                'from' => $from,
                'to' => $recipients,
                'size' => strlen($data),
            );
            file_put_contents(
                $dir . '/envelope.jsonl',
                json_encode($entry, JSON_UNESCAPED_SLASHES) . "\n",
                FILE_APPEND | LOCK_EX
            );
            fwrite($connection, '250 OK: queued as message-' . $counter . "\r\n");
            continue;
        }
        if ($upper === 'RSET') {
            $from = '';
            $recipients = array();
            fwrite($connection, "250 OK\r\n");
            continue;
        }
        if ($upper === 'NOOP') {
            fwrite($connection, "250 OK\r\n");
            continue;
        }
        if ($upper === 'QUIT') {
            fwrite($connection, "221 Bye\r\n");
            break;
        }
        if (strpos($upper, 'AUTH') === 0 || strpos($upper, 'STARTTLS') === 0) {
            fwrite($connection, "502 Not supported\r\n");
            continue;
        }

        fwrite($connection, "250 OK\r\n");
    }

    return $counter;
}

if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
    fwrite(STDERR, 'Cannot create mail directory ' . $dir . PHP_EOL);
    exit(1);
}

$server = @stream_socket_server('tcp://' . $host . ':' . $port, $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, 'Cannot listen on ' . $host . ':' . $port . ' -- ' . $errstr . ' (' . $errno . ')' . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, 'smtp sink listening on ' . $host . ':' . $port . ', writing to ' . $dir . PHP_EOL);

$counter = 0;
while (true) {
    $connection = @stream_socket_accept($server, -1);
    if ($connection === false) {
        continue;
    }
    stream_set_timeout($connection, 60);
    $counter = sink_handle_connection($connection, $dir, $counter);
    fclose($connection);
}
