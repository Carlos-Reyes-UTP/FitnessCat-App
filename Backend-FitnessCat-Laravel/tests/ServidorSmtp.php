<?php

// Sumidero SMTP de un solo mensaje para las pruebas. Sin archivos, reenvíos ni acceso externo.
if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) {
    exit(1);
}
$server = stream_socket_server('tcp://127.0.0.1:0');
echo stream_socket_get_name($server, false)."\n";
flush();
$client = stream_socket_accept($server, 15);
if (! $client) {
    exit(2);
}
stream_set_timeout($client, 10);
fwrite($client, "220 localhost ESMTP\r\n");
while (($line = fgets($client)) !== false) {
    if (trim($line) === 'DATA') {
        fwrite($client, "354 Send message\r\n");
        $body = '';
        while (($part = fgets($client)) !== false && $part !== ".\r\n") {
            $body .= $part;
        }
        if ($part === false) {
            exit(3);
        }
        fwrite($client, "250 Accepted\r\n");
        $html = quoted_printable_decode($body);
        preg_match('~https?://[^\s"<>]+#([0-9a-f]{64})~', $html, $link);
        echo json_encode(['recipient' => $recipient ?? '', 'link' => $link[0] ?? ''], JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }
    if (preg_match('/^RCPT TO:<([^>]+)>/i', $line, $match)) {
        $recipient = $match[1];
    }
    fwrite($client, "250 localhost\r\n");
}
