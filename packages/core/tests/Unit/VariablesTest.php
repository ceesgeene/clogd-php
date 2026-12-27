<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\Internal\Variables;
use PHPUnit\Framework\TestCase;

/** The sources of one load: layer order, empty values, read tracking. */
final class VariablesTest extends TestCase
{
    public function testTheEnvironmentBeatsDefaults(): void
    {
        $vars = new Variables(
            'log_',
            ['STDERR' => 'info', 'FILE' => 'off', '' => 'stderr: debug'],
            ['LOG_STDERR' => 'debug', 'log_file' => '', 'OTHER' => 'x'],
        );
        self::assertSame('LOG_', $vars->prefix);
        self::assertSame('LOG', $vars->compact);
        self::assertSame('debug', $vars->get('STDERR'));
        self::assertSame('off', $vars->get('FILE')); // an empty value brings the default back
        self::assertSame('stderr: debug', $vars->get(''));
        self::assertNull($vars->get('OTHER'));
        self::assertSame(['LOG_STDERR' => true, 'LOG_FILE' => true, 'LOG' => true], $vars->defaulted()); // names with a default, in order
    }

    public function testAnEmptyValueUnsetsExceptForPatternVariables(): void
    {
        $vars = new Variables('LOG_', ['STDERR' => 'info'], ['LOG_STDERR' => '', 'LOG_STDERR_EXCLUDE' => '']);
        self::assertSame('info', $vars->get('STDERR'));
        self::assertSame(['STDERR_EXCLUDE' => ''], $vars->withPrefix('STDERR_EXCLUDE'));
    }

    public function testOnlyReadVariablesTakeEffectAndOnlyUnreadOnesAreLinted(): void
    {
        $vars = new Variables('LOG_', ['FILE' => 'info'], ['LOG_STDERR' => 'debug', 'LOG_STDER' => 'debug', 'LOG' => 'x: y']);
        $vars->get('STDERR');
        $vars->get('MISSING');
        self::assertSame(['LOG_STDERR' => 'debug'], $vars->effective());
        self::assertSame(['LOG', 'LOG_STDER'], $vars->unread()); // defaults are never linted
        self::assertSame('LOG', $vars->display(''));
        self::assertSame('LOG_GROUP_NOISE', $vars->display('GROUP_NOISE'));
    }
}
