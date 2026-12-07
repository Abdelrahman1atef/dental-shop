<?php

namespace App\Catalog;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final readonly class CatalogUploadProcessor
{
    public function __construct(private CatalogScanner $scanner) {}

    public function prepare(UploadedFile $file, string $purpose): PreparedCatalogFile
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

        if ($purpose === 'evidence' && $mime === 'application/pdf' && str_contains(substr($raw, 0, 1024), '%PDF-')) {
            $contents = $raw;
            $extension = 'pdf';
        } elseif (($mime === 'image/jpeg' && str_starts_with($raw, "\xFF\xD8\xFF"))
            || ($mime === 'image/png' && str_starts_with($raw, "\x89PNG\r\n\x1A\n"))) {
            [$contents, $mime, $extension] = $this->reencodeImage($raw, $mime);
        } else {
            $this->invalid('file');
        }

        $this->scanner->assertClean($mime, $contents);
        $name = str_replace('\\', '/', $file->getClientOriginalName());
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = mb_substr($name, 0, 255);

        return new PreparedCatalogFile($contents, $sha256, $mime, $extension, (string) $size, $name === '' ? null : $name);
    }

    /** @return array{string,string,string} */
    private function reencodeImage(string $bytes, string $mime): array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg') || ! function_exists('imagepng')) {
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
        try {
            ob_start();
            $encoded = $mime === 'image/jpeg' ? imagejpeg($image, null, 90) : imagepng($image, null, 6);
            $output = ob_get_clean();
            if (! $encoded || ! is_string($output) || $output === '') {
                $this->invalid('file');
            }
        } finally {
            imagedestroy($image);
        }

        return [$output, $mime, $mime === 'image/jpeg' ? 'jpg' : 'png'];
    }

    private function invalid(string $field): never
    {
        throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
    }
}
