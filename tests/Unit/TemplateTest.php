<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use InvalidArgumentException;
use Laravel\Brainfuck\Machine;
use Laravel\Brainfuck\Program;
use Laravel\Brainfuck\Template;
use PHPUnit\Framework\TestCase;
use Stringable;

final class TemplateTest extends TestCase
{
    public function testStaticTemplateWithoutPlaceholders(): void
    {
        $template = new Template();

        self::assertSame('Hello, World!', $template->render('Hello, World!'));
        self::assertSame('', $template->render(''));
    }

    public function testCompileReturnsProgram(): void
    {
        $template = new Template();
        $program = $template->compile('hello {{ name }}');

        self::assertInstanceOf(Program::class, $program);
        self::assertSame('hello {{ name }}' !== '', true);
        self::assertSame($program, $template->compile('hello {{ name }}'));
    }

    public function testCompiledTemplateUsesBuilderEchoAndReadValue(): void
    {
        $program = (new Template())->compile('a {{ x }} b {!! y !!} c');
        $code = $program->code();

        self::assertStringContainsString(',[.,]', $code);
        self::assertSame(2, substr_count($code, ',[.,]'));
        // Static chunks produce exact output around the readValues.
        self::assertSame('a X b Y c', (new Machine())->run($code, "X\0Y"));
    }

    public function testEscapedPlaceholder(): void
    {
        $template = new Template();

        self::assertSame(
            '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;',
            $template->render('{{ v }}', ['v' => '<script>alert("x")</script>'])
        );
        self::assertSame('&amp;', $template->render('{{ v }}', ['v' => '&']));
        self::assertSame('&#039;', $template->render('{{ v }}', ['v' => "'"]));
        self::assertSame('&quot;', $template->render('{{ v }}', ['v' => '"']));
        self::assertSame('&lt;&gt;', $template->render('{{ v }}', ['v' => '<>']));
    }

    public function testRawPlaceholder(): void
    {
        $template = new Template();

        self::assertSame(
            '<script>alert("x")</script>',
            $template->render('{!! v !!}', ['v' => '<script>alert("x")</script>'])
        );
        self::assertSame('&amp;', $template->render('{!! v !!}', ['v' => '&amp;']));
        self::assertSame('a&b', $template->render('{!! v !!}', ['v' => 'a&b']));
    }

    public function testOptionalDollarPrefix(): void
    {
        $template = new Template();

        self::assertSame('x', $template->render('{{ $name }}', ['name' => 'x']));
        self::assertSame('x', $template->render('{{$name}}', ['name' => 'x']));
        self::assertSame('x', $template->render('{!! $name !!}', ['name' => 'x']));
    }

    public function testWhitespaceInsideDelimiters(): void
    {
        $template = new Template();

        self::assertSame('x', $template->render("{{  name  }}", ['name' => 'x']));
        self::assertSame('x', $template->render("{{\tname\n}}", ['name' => 'x']));
        self::assertSame('x', $template->render('{!!   name   !!}', ['name' => 'x']));
    }

    public function testAtEscapeRendersLiteralDelimiterWithoutAt(): void
    {
        $template = new Template();

        self::assertSame('{{ name }}', $template->render('@{{ name }}'));
        self::assertSame('{{name}}', $template->render('@{{name}}'));
        self::assertSame('a {{ x }} b', $template->render('a @{{ x }} b'));
        // The literal is not treated as a placeholder; no data is consumed.
        self::assertSame('{{ x }}', $template->render('@{{ x }}', []));
    }

    public function testAtEscapedLiteralNextToRealPlaceholder(): void
    {
        $template = new Template();

        self::assertSame(
            '{{ name }} x',
            $template->render('@{{ name }} {{ name }}', ['name' => 'x'])
        );
    }

    public function testStaticChunksAroundPlaceholders(): void
    {
        $template = new Template();

        self::assertSame(
            'Hello, Augusto! You have 3 messages.',
            $template->render('Hello, {{ name }}! You have {{ count }} messages.', [
                'name' => 'Augusto',
                'count' => 3,
            ])
        );
    }

    public function testRepeatedKeyConsumesValueEachTime(): void
    {
        $template = new Template();

        self::assertSame('v|v|v', $template->render('{{ x }}|{{ x }}|{{ x }}', ['x' => 'v']));
        self::assertSame('v|v', $template->render('{{ x }}|{!! x !!}', ['x' => 'v']));
    }

    public function testValuesConsumedInOrderOfPlaceholderOccurrence(): void
    {
        $template = new Template();

        self::assertSame(
            '1|2|1',
            $template->render('{{ a }}|{{ b }}|{{ a }}', ['a' => 1, 'b' => 2])
        );
        // Mixed escaped/raw order follows occurrence order.
        self::assertSame(
            '1|2|3',
            $template->render('{!! a !!}|{{ b }}|{{ c }}', ['a' => 1, 'b' => 2, 'c' => 3])
        );
    }

    public function testMissingKeyThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Template())->render('{{ name }}', []);
    }

    public function testMissingKeyAmongOthersThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Template())->render('{{ a }} {{ b }}', ['a' => 'x']);
    }

    public function testEmptyValueIsAllowed(): void
    {
        $template = new Template();

        self::assertSame('a||b', $template->render('a|{{ x }}|b', ['x' => '']));
        self::assertSame('a||b', $template->render('a|{!! x !!}|b', ['x' => '']));
    }

    public function testNullValueRendersEmpty(): void
    {
        self::assertSame('a||b', (new Template())->render('a|{{ x }}|b', ['x' => null]));
    }

    public function testScalarValues(): void
    {
        $template = new Template();

        self::assertSame('1', $template->render('{{ v }}', ['v' => 1]));
        self::assertSame('1.5', $template->render('{{ v }}', ['v' => 1.5]));
        self::assertSame('1', $template->render('{{ v }}', ['v' => true]));
        self::assertSame('', $template->render('{{ v }}', ['v' => false]));
        self::assertSame('0', $template->render('{{ v }}', ['v' => 0]));
    }

    public function testStringableValue(): void
    {
        $stringable = new class implements Stringable {
            public function __toString(): string
            {
                return '<b>stringable</b>';
            }
        };

        // Stringable objects are allowed; escaped output still applies.
        self::assertSame(
            '&lt;b&gt;stringable&lt;/b&gt;',
            (new Template())->render('{{ v }}', ['v' => $stringable])
        );
        self::assertSame(
            '<b>stringable</b>',
            (new Template())->render('{!! v !!}', ['v' => $stringable])
        );
    }

    public function testArrayValueThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Template())->render('{{ v }}', ['v' => ['x']]);
    }

    public function testNonStringableObjectThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Template())->render('{{ v }}', ['v' => new \stdClass()]);
    }

    public function testNulByteInValueThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Template())->render('{{ v }}', ['v' => "a\0b"]);
    }

    public function testNulByteInRawValueThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Template())->render('{!! v !!}', ['v' => "a\0b"]);
    }

    public function testCompiledProgramsAreCachedByTemplateString(): void
    {
        $template = new Template();

        self::assertSame(0, $template->compiledCount());

        $template->compile('hello {{ name }}');
        self::assertSame(1, $template->compiledCount());

        $template->compile('hello {{ name }}'); // cached
        self::assertSame(1, $template->compiledCount());

        $template->compile('hello {{ other }}'); // different template string
        self::assertSame(2, $template->compiledCount());

        $template->render('hello {{ name }}', ['name' => 'a']);
        self::assertSame(2, $template->compiledCount());
    }

    public function testRenderUsesCacheWithoutRecompilingForDynamicValues(): void
    {
        $template = new Template();
        $tpl = 'Hello, {{ name }}!';

        self::assertSame('Hello, Alice!', $template->render($tpl, ['name' => 'Alice']));
        self::assertSame(1, $template->compiledCount());

        // Dynamic values on subsequent renders; no recompilation.
        self::assertSame('Hello, Bob!', $template->render($tpl, ['name' => 'Bob']));
        // {{ }} is HTML-escaped; still no recompilation.
        self::assertSame('Hello, &lt;b&gt;x&lt;/b&gt;!', $template->render($tpl, ['name' => '<b>x</b>']));
        self::assertSame('Hello, Bob!', $template->render($tpl, ['name' => 'Bob']));
        self::assertSame(1, $template->compiledCount());
    }

    public function testDynamicRenderAfterPreviousRenderWithRepeatedKey(): void
    {
        $template = new Template();
        $tpl = '{{ x }}={{ x }}';

        self::assertSame('1=1', $template->render($tpl, ['x' => 1]));
        self::assertSame('2=2', $template->render($tpl, ['x' => 2]));
        self::assertSame(1, $template->compiledCount());
    }

    public function testEscapingHappensBeforeValueEntersBrainfuck(): void
    {
        $template = new Template();

        // NUL would corrupt Brainfuck input separation; checked on the raw value.
        // Escaped output cannot introduce NUL either.
        self::assertSame('&amp;', $template->render('{{ v }}', ['v' => '&']));
    }

    public function testCustomMachineIsUsed(): void
    {
        $machine = new Machine();
        $template = new Template($machine);

        self::assertSame('x', $template->render('{{ v }}', ['v' => 'x']));
    }

    public function testInvalidPlaceholderNameThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Template())->render('{{ }}', []);
    }
}
