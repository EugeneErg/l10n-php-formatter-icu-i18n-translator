<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10n\L10nFile;
use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10n\PhpReturn;
use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10nPhpException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class PhpReturnTest extends TestCase
{
    #[Test]
    public function literalsAreReadAsPhpReadsThem(): void
    {
        $code = <<<'EOD'
            <?php
            /** made by hand */
            return array( // long syntax
                'a\'b\\c\n' => "\n\r\t\v\e\f\\\$\"\101\x41\u{1F600}\u{000041}\q\377",
                10 => 'ten',
                1_000 => ['list', ['nested']],
                'joined' => 'a' . "b" . 'c',
            );
            ?>

            EOD;

        $this->assertSame(eval(substr($code, 5, -4)), PhpReturn::read($code));
        $this->assertSame('x', PhpReturn::read("<?php return 'x';"));
        $this->assertSame([], PhpReturn::read('<?php return [];'));
    }

    #[Test]
    public function whatIsWrittenIsReadBack(): void
    {
        $file = new L10nFile(['language' => 'de_DE', '404' => 'numeric'], ["a\0b" => "c\0d", "x'\\y" => "\r\n", '7' => 'seven']);

        $read = L10nFile::read($file->write());

        $this->assertEquals($file, $read);
        $this->assertSame(['language' => 'de_DE', '404' => 'numeric'], $read->headers);
    }

    #[Test]
    #[DataProvider('provideAnotherFileIsRefusedCases')]
    public function anotherFileIsRefused(string $code, string $message): void
    {
        $this->expectExceptionObject(new L10nPhpException($message));

        L10nFile::read($code);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAnotherFileIsRefusedCases(): iterable
    {
        yield 'no open tag' => ["return [];\n", 'Not a .l10n.php file: it does not start with "<?php".'];

        yield 'html before' => ['x<?php return [];', 'Not a .l10n.php file: it does not start with "<?php".'];

        yield 'a call' => ["<?php return system('id');", 'Not a .l10n.php file: unexpected "system" on line 1.'];

        yield 'code after' => ['<?php return []; echo 1;', 'Not a .l10n.php file: unexpected "echo" on line 1.'];

        yield 'html after' => ["<?php return []; ?>\nx", 'Not a .l10n.php file: unexpected "x" on line 2.'];

        yield 'no return' => ['<?php [];', 'Not a .l10n.php file: unexpected "[" on line 1.'];

        yield 'cut' => ["<?php return ['a' =>", 'Not a .l10n.php file: it ends too early.'];

        yield 'unclosed' => ["<?php return ['a' 'b'];", "Not a .l10n.php file: unexpected \"'b'\" on line 1."];

        yield 'a variable' => ['<?php return "$x";', 'Not a .l10n.php file: unexpected """ on line 1.'];

        yield 'a hex number' => ['<?php return 0x1F;', 'Not a .l10n.php file: unexpected "0x1F" on line 1.'];

        yield 'a joined array' => ["<?php return 'a' . [];", 'Not a .l10n.php file: only texts are joined.'];

        yield 'an array key' => ["<?php return [[] => 'a'];", 'Not a .l10n.php file: an array is not a key.'];

        yield 'beyond Unicode' => ['<?php return "\\u{110000}";', 'Not a .l10n.php file: "\\u{110000}" is beyond Unicode.'];

        yield 'far beyond Unicode' => ['<?php return "\\u{FFFFFFFFFFFFFFFFFFFF}";', 'Not a .l10n.php file: "\\u{FFFFFFFFFFFFFFFFFFFF}" is beyond Unicode.'];

        yield 'no messages' => ["<?php return ['domain' => 'x'];", 'Not a .l10n.php file: it returns no array of messages.'];

        yield 'a text' => ["<?php return 'x';", 'Not a .l10n.php file: it returns no array of messages.'];

        yield 'a header array' => ["<?php return ['domain' => [], 'messages' => []];", 'Not a .l10n.php file: the header "domain" is not a text.'];

        yield 'a message array' => ["<?php return ['messages' => ['a' => []]];", 'Not a .l10n.php file: the message "a" is not a text.'];
    }
}
