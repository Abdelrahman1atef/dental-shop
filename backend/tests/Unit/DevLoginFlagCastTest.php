<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A flag that says "off" must read as off.
 *
 * Both dev-login flags were `(bool) env(...)`, and Laravel's environment reader only maps `true`, `false`, `null` and
 * the empty string: every other string stays a string, and `(bool) 'off'` is true. A deployment that wrote `=off`,
 * believing it had disabled a password-less sign-in, would have enabled it. `filter_var(..., FILTER_VALIDATE_BOOL)`
 * is the fix, and this is the test that fails if somebody writes the cast back.
 */
final class DevLoginFlagCastTest extends TestCase
{
    private const FLAGS = ['admin_identity' => 'ADMIN_IDENTITY_DEV_LOGIN',
        'customer_identity' => 'CUSTOMER_IDENTITY_DEV_LOGIN'];

    /** @return array<string, array{0: string, 1: bool}> */
    public static function spellings(): array
    {
        return [
            'off' => ['off', false],
            'no' => ['no', false],
            'false' => ['false', false],
            '0' => ['0', false],
            'empty' => ['', false],
            'on' => ['on', true],
            'yes' => ['yes', true],
            'true' => ['true', true],
            '1' => ['1', true],
        ];
    }

    #[DataProvider('spellings')]
    public function test_a_flag_spelling_reads_the_way_it_says(string $spelling, bool $expected): void
    {
        foreach (self::FLAGS as $config => $variable) {
            $previous = getenv($variable);
            putenv($variable.'='.$spelling);
            try {
                $values = require config_path($config.'.php');
                self::assertSame($expected, $values['dev_login'],
                    $config.' read "'.$spelling.'" as '.var_export($values['dev_login'], true));
            } finally {
                $previous === false ? putenv($variable) : putenv($variable.'='.$previous);
            }
        }
    }
}
