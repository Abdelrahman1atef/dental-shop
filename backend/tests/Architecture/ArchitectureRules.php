<?php

namespace Tests\Architecture;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

final class ArchitectureRules
{
    /** @return list<string> */
    public static function scan(string $root): array
    {
        $app = $root.DIRECTORY_SEPARATOR.'app';
        if (! is_dir($app)) {
            throw new RuntimeException('ARCH-BE-001 missing backend/app source root');
        }

        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        if ($files === []) {
            throw new RuntimeException('ARCH-BE-001 zero backend PHP source files discovered');
        }

        $violations = [];
        foreach ($files as $file) {
            $source = file_get_contents($file);
            try {
                $tokens = token_get_all($source, TOKEN_PARSE);
            } catch (Throwable $error) {
                $violations[] = 'ARCH-BE-002 '.str_replace($root.DIRECTORY_SEPARATOR, '', $file).': '.$error->getMessage();

                continue;
            }

            $relative = str_replace($root.DIRECTORY_SEPARATOR, '', $file);
            $isBusiness = str_contains($relative, DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR)
                || (str_contains($relative, DIRECTORY_SEPARATOR.'Purchasing'.DIRECTORY_SEPARATOR)
                    && ! str_ends_with($relative, 'Controller.php'));
            if (! $isBusiness) {
                continue;
            }

            foreach ($tokens as $index => $token) {
                if (! is_array($token) || $token[0] !== T_USE) {
                    continue;
                }
                $statement = self::useStatement($tokens, $index);
                if (str_contains($statement, 'App\\Http\\Controllers\\') || str_contains($statement, 'Illuminate\\Http\\JsonResponse')) {
                    $violations[] = 'ARCH-BE-003 '.$relative.':'.$token[2].' business code depends on HTTP/controller response concerns';
                }
            }
        }

        return ['files='.count($files), ...$violations];
    }

    private static function useStatement(array $tokens, int|false $index): string
    {
        if ($index === false) {
            return '';
        }
        $parts = [];
        for ($i = $index + 1; isset($tokens[$i]); $i++) {
            $token = $tokens[$i];
            $text = is_array($token) ? $token[1] : $token;
            if ($text === ';') {
                break;
            }
            $parts[] = $text;
        }

        return implode('', $parts);
    }
}
