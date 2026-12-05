<?php

namespace App\Platform\Files\Scanning;

use Closure;

/**
 * Talks to clamd with its INSTREAM command: the file is sent in chunks, each preceded
 * by its length as a 4-byte big-endian number, and ended by a zero length. clamd answers
 * "stream: OK" or "stream: <signature> FOUND".
 */
final class ClamAvScanner implements VirusScanner
{
    private const CHUNK = 65536;

    /** @param  Closure(): (resource|false)  $connect  opens a connection to clamd */
    public function __construct(private readonly Closure $connect) {}

    public static function tcp(string $host, int $port, float $timeout = 30.0): self
    {
        return new self(function () use ($host, $port, $timeout) {
            $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $error, $timeout);
            if ($socket !== false) {
                stream_set_timeout($socket, (int) ceil($timeout));
            }

            return $socket;
        });
    }

    public function scan($stream): ScanResult
    {
        $socket = ($this->connect)();

        if ($socket === false) {
            throw new ScannerUnavailable('The virus scanner cannot be reached.');
        }

        try {
            $this->write($socket, "zINSTREAM\0");

            while (! feof($stream)) {
                $chunk = fread($stream, self::CHUNK);
                if ($chunk === false) {
                    throw new ScannerUnavailable('The file could not be read for scanning.');
                }
                if ($chunk !== '') {
                    $this->write($socket, pack('N', strlen($chunk)).$chunk);
                }
            }

            $this->write($socket, pack('N', 0));
            $reply = trim((string) stream_get_contents($socket), "\0\r\n ");
        } finally {
            fclose($socket);
        }

        if ($reply === 'stream: OK') {
            return ScanResult::clean();
        }

        if (preg_match('/^stream: (.+) FOUND$/', $reply, $match) === 1) {
            return ScanResult::infected($match[1]);
        }

        // "INSTREAM size limit exceeded" and other errors: not an answer about the file.
        throw new ScannerUnavailable('The virus scanner did not give an answer: '.substr($reply, 0, 120));
    }

    /** @param  resource  $socket */
    private function write($socket, string $bytes): void
    {
        $length = strlen($bytes);
        $written = 0;

        while ($written < $length) {
            $result = fwrite($socket, substr($bytes, $written));
            if ($result === false || $result === 0) {
                throw new ScannerUnavailable('The connection to the virus scanner was lost.');
            }
            $written += $result;
        }
    }
}
