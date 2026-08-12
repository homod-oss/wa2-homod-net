<?php

// Polyfill for the missing PHP `fileinfo` extension on this shared host.
// Covers only what league/mime-type-detection actually calls: file() and buffer().

if (! defined('FILEINFO_MIME_TYPE')) {
    define('FILEINFO_MIME_TYPE', 16);
}
if (! defined('FILEINFO_MIME')) {
    define('FILEINFO_MIME', 1040);
}

if (! class_exists('finfo', false)) {
    class finfo
    {
        private array $extMap = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
            'webp' => 'image/webp', 'bmp' => 'image/bmp', 'svg' => 'image/svg+xml',
            'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'opus' => 'audio/opus', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav',
            'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime', '3gp' => 'video/3gpp',
            'pdf' => 'application/pdf', 'zip' => 'application/zip', 'json' => 'application/json',
            'txt' => 'text/plain', 'csv' => 'text/csv', 'html' => 'text/html', 'xml' => 'text/xml',
            'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'sql' => 'application/sql', 'enc' => 'application/octet-stream',
        ];

        public function __construct(private int $mode = FILEINFO_MIME_TYPE, private ?string $magicFile = null) {}

        public function file(string $path, int $options = 0): string|false
        {
            if (! is_file($path)) {
                return false;
            }
            $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
            if (isset($this->extMap[$ext])) {
                return $this->extMap[$ext];
            }
            $handle = @fopen($path, 'rb');
            if (! $handle) {
                return 'application/octet-stream';
            }
            $bytes = fread($handle, 256) ?: '';
            fclose($handle);

            return $this->sniff($bytes) ?: 'application/octet-stream';
        }

        public function buffer(string $string, int $options = 0): string|false
        {
            return $this->sniff(substr($string, 0, 256)) ?: 'application/octet-stream';
        }

        private function sniff(string $bytes): ?string
        {
            if ($bytes === '') {
                return null;
            }
            if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
                return 'image/jpeg';
            }
            if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
                return 'image/png';
            }
            if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) {
                return 'image/gif';
            }
            if (str_starts_with($bytes, 'RIFF') && str_contains(substr($bytes, 8, 4), 'WEBP')) {
                return 'image/webp';
            }
            if (str_starts_with($bytes, '%PDF')) {
                return 'application/pdf';
            }
            if (str_starts_with($bytes, 'OggS')) {
                return 'audio/ogg';
            }
            if (str_starts_with($bytes, 'ID3') || (strlen($bytes) > 1 && ord($bytes[0]) === 0xFF && (ord($bytes[1]) & 0xE0) === 0xE0)) {
                return 'audio/mpeg';
            }
            if (strlen($bytes) >= 8 && substr($bytes, 4, 4) === 'ftyp') {
                return 'video/mp4';
            }
            if (str_starts_with($bytes, "PK\x03\x04")) {
                return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            }
            if ($this->looksLikeText($bytes)) {
                return 'text/plain';
            }

            return null;
        }

        private function looksLikeText(string $bytes): bool
        {
            if ($bytes === '' || str_contains($bytes, "\x00")) {
                return false;
            }
            $trimmed = $this->trimIncompleteUtf8($bytes);
            if ($trimmed === '') {
                return preg_match('/^[\x09\x0A\x0D\x20-\x7E]+$/', $bytes) === 1;
            }

            return preg_match('//u', $trimmed) === 1;
        }

        private function trimIncompleteUtf8(string $bytes): string
        {
            $len = strlen($bytes);
            for ($cut = 0; $cut < 4 && $len - $cut > 0; $cut++) {
                $i = $len - 1 - $cut;
                $byte = ord($bytes[$i]);
                if ($byte < 0x80) {
                    break;
                }
                if (($byte & 0xC0) === 0xC0) {
                    return substr($bytes, 0, $i);
                }
            }

            return $bytes;
        }
    }
}
