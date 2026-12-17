<?php

declare(strict_types=1);

namespace App\Modules\Website\Application;

/**
 * A minimal, deterministic ZIP writer (deflate) built on zlib, so releases need no extra PHP
 * extension. Fixed timestamps mean the same files always produce the same archive and checksum.
 */
final class ZipWriter
{
    /** @param array<string, string> $files path => contents, sorted by path */
    public static function build(array $files): string
    {
        ksort($files);
        $data = '';
        $central = '';
        $dosTime = 0;      // 00:00:00
        $dosDate = 0x5A21; // 2025-01-01
        foreach ($files as $path => $contents) {
            $name = ltrim(str_replace('\\', '/', (string) $path), '/');
            $crc = crc32($contents);
            $deflated = (string) gzdeflate($contents, 6);
            [$method, $body] = strlen($deflated) < strlen($contents) ? [8, $deflated] : [0, $contents];
            $offset = strlen($data);
            $header = pack('VvvvvvVVVvv', 0x04034B50, 20, 0x0800, $method, $dosTime, $dosDate, $crc, strlen($body), strlen($contents), strlen($name), 0);
            $data .= $header.$name.$body;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, 0x0800, $method, $dosTime, $dosDate, $crc, strlen($body), strlen($contents), strlen($name), 0, 0, 0, 0, 0, $offset).$name;
        }

        return $data.$central.pack('VvvvvVVv', 0x06054B50, 0, 0, count($files), count($files), strlen($central), strlen($data), 0);
    }

    /**
     * Reads an archive written by build(): for tests and for serving simulated releases.
     *
     * @return array<string, string>
     */
    public static function read(string $zip): array
    {
        $files = [];
        $pos = 0;
        while (substr($zip, $pos, 4) === pack('V', 0x04034B50)) {
            /** @var array{method: int, csize: int, size: int, nlen: int, xlen: int} $h */
            $h = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/vxlen', substr($zip, $pos + 4, 26));
            $name = substr($zip, $pos + 30, $h['nlen']);
            $body = substr($zip, $pos + 30 + $h['nlen'] + $h['xlen'], $h['csize']);
            $files[$name] = $h['method'] === 8 ? (string) gzinflate($body) : $body;
            $pos += 30 + $h['nlen'] + $h['xlen'] + $h['csize'];
        }

        return $files;
    }
}
