<?php

namespace App\Catalog;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final readonly class CatalogUploadProcessor
{
    public function __construct(private CatalogScanner $scanner) {}

    public function prepare(UploadedFile $file, string $purpose, bool $scan = true): PreparedCatalogFile
    {
        $size = $file->getSize();
        $maximum = $purpose === 'media' ? 5 * 1024 * 1024 : 10 * 1024 * 1024;
        if (! is_int($size) || $size < 1) {
            $this->invalid('file');
        }
        abort_if($size > $maximum, 413);

        $raw = file_get_contents($file->getRealPath());
        if (! is_string($raw) || strlen($raw) !== $size) {
            $this->invalid('file');
        }
        $sha256 = hash('sha256', $raw);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($raw);
        if (! is_string($mime)) {
            $this->invalid('file');
        }

        if ($purpose === 'evidence' && $mime === 'application/pdf' && $this->validPdfEnvelope($raw)) {
            $contents = $raw;
            $extension = 'pdf';
        } elseif (($mime === 'image/jpeg' && str_starts_with($raw, "\xFF\xD8\xFF"))
            || ($mime === 'image/png' && str_starts_with($raw, "\x89PNG\r\n\x1A\n"))) {
            if ($purpose === 'evidence') {
                $this->validateImage($raw, $mime);
                $contents = $raw;
                $extension = $mime === 'image/jpeg' ? 'jpg' : 'png';
            } else {
                [$contents, $mime, $extension] = $this->reencodeImage($raw, $mime);
                abort_if(strlen($contents) > 5 * 1024 * 1024, 422);
            }
        } else {
            $this->invalid('file');
        }

        if ($scan) {
            $this->scanner->assertClean($mime, $contents);
        }
        $name = str_replace('\\', '/', $file->getClientOriginalName());
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = mb_substr($name, 0, 255);

        return new PreparedCatalogFile($contents, $sha256, $mime, $extension, (string) $size, $name === '' ? null : $name);
    }

    public function scan(PreparedCatalogFile $file): void
    {
        $this->scanner->assertClean($file->mimeType, $file->contents);
    }

    /** @return array{string,string,string} */
    private function reencodeImage(string $bytes, string $mime): array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg') || ! function_exists('imagepng')) {
            abort(503, 'Image decoding is unavailable.');
        }
        $this->validateImage($bytes, $mime);
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            $this->invalid('file');
        }
        $temporary = tempnam(sys_get_temp_dir(), 'catalog-image-');
        if (! is_string($temporary)) {
            imagedestroy($image);
            abort(503, 'Image encoding is unavailable.');
        }
        try {
            @chmod($temporary, 0600);
            $encoded = $mime === 'image/jpeg' ? imagejpeg($image, $temporary, 90) : imagepng($image, $temporary, 6);
            $outputSize = filesize($temporary);
            if (! $encoded || ! is_int($outputSize) || $outputSize < 1 || $outputSize > 5 * 1024 * 1024) {
                $this->invalid('file');
            }
            $output = file_get_contents($temporary);
            if (! is_string($output) || strlen($output) !== $outputSize) {
                abort(503, 'Image encoding could not be read safely.');
            }
        } finally {
            imagedestroy($image);
            @unlink($temporary);
        }

        return [$output, $mime, $mime === 'image/jpeg' ? 'jpg' : 'png'];
    }

    private function validateImage(string $bytes, string $mime): array
    {
        if (! function_exists('imagecreatefromstring')) {
            abort(503, 'Image decoding is unavailable.');
        }
        $metadata = @getimagesizefromstring($bytes);
        $expectedType = $mime === 'image/jpeg' ? IMAGETYPE_JPEG : IMAGETYPE_PNG;
        if (! is_array($metadata) || ($metadata[2] ?? null) !== $expectedType) {
            $this->invalid('file');
        }
        $width = $metadata[0];
        $height = $metadata[1];
        if ($width < 1 || $height < 1 || $width > 4096 || $height > 4096 || $width * $height > 12_000_000) {
            $this->invalid('file');
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            $this->invalid('file');
        }
        imagedestroy($image);

        return $metadata;
    }

    private function validPdfEnvelope(string $bytes): bool
    {
        if (! preg_match('/^%PDF-1\.[0-7](?:\r\n|\r|\n)/', $bytes)
            || ! preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/s', $bytes, $match)) {
            return false;
        }
        $offset = (int) $match[1];
        if ($offset < 9 || $offset >= strlen($bytes)) {
            return false;
        }
        $xref = substr($bytes, $offset, 5);

        return str_starts_with($xref, "xref\n") || str_starts_with($xref, "xref\r")
            || preg_match('/^\d+\s+\d+\s+obj/', substr($bytes, $offset, 64)) === 1;
    }

    private function invalid(string $field): never
    {
        throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
    }
}
