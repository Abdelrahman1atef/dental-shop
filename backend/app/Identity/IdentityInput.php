<?php

namespace App\Identity;

use Illuminate\Http\Request;
use JsonException;
use stdClass;

final class IdentityInput
{
    public static function read(Request $request, int $maxBytes = 16384): array
    {
        if ($request->isMethodSafe()) {
            abort_if($request->getContent() !== '', 400);

            return $request->query();
        }

        abort_if($request->query() !== [], 400);
        $raw = $request->getContent();
        if ($raw === '') {
            return [];
        }
        abort_unless($request->isJson(), 415);
        abort_if(strlen($raw) > $maxBytes, 413);
        try {
            $object = json_decode($raw, depth: 32, flags: JSON_THROW_ON_ERROR);
            abort_unless($object instanceof stdClass, 400);
            self::rejectDuplicateKeys($raw);

            return json_decode($raw, associative: true, depth: 32, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400);
        }
    }

    private static function rejectDuplicateKeys(string $json): void
    {
        // Syntax has already been validated. Tokenize strings as units so that
        // escaped keys compare after decoding and punctuation in values is inert.
        $pattern = <<<'REGEX'
            ~"(?:[^"\\]|\\.)*"|[{}\[\]:]~s
            REGEX;
        abort_if(preg_match_all($pattern, $json, $result) === false, 400);
        $tokens = $result[0];
        $scopes = [];
        foreach ($tokens as $index => $token) {
            if ($token === '{' || $token === '[') {
                $scopes[] = [];
            } elseif ($token === '}' || $token === ']') {
                array_pop($scopes);
            } elseif ($token[0] === '"' && ($tokens[$index + 1] ?? '') === ':') {
                $key = ':'.json_decode($token, flags: JSON_THROW_ON_ERROR);
                $scope = count($scopes) - 1;
                abort_if(isset($scopes[$scope][$key]), 400);
                $scopes[$scope][$key] = true;
            }
        }
    }
}
