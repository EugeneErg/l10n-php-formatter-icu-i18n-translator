<?php

declare(strict_types=1);

namespace EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10n;

use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10nPhpException;
use IntlChar;
use PhpToken;

use function chr;
use function count;
use function hexdec;
use function is_int;
use function is_string;
use function ltrim;
use function octdec;
use function preg_replace_callback;
use function sprintf;
use function strlen;
use function strtr;
use function substr;
use function trim;

use const T_ARRAY;
use const T_CLOSE_TAG;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_DOUBLE_ARROW;
use const T_INLINE_HTML;
use const T_LNUMBER;
use const T_OPEN_TAG;
use const T_RETURN;

/**
 * The value a PHP file returns — "<?php return [...];" — read without running the file: only arrays,
 * strings, whole numbers and the joining of strings are taken, as var_export writes them. Running a
 * translation file would run whatever code it holds.
 */
final class PhpReturn
{
    /**
     * An escape sequence of a double-quoted string.
     */
    private const ESCAPE = '/\\\\(?:[nrtvef\\\\$"]|[0-7]{1,3}|x[0-9A-Fa-f]{1,2}|u\\{[0-9A-Fa-f]+\\})/';

    private const SIMPLE = ['n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v", 'e' => "\e", 'f' => "\f", '\\' => '\\', '$' => '$', '"' => '"'];

    private int $at = 0;

    /**
     * @param list<PhpToken> $tokens the tokens that mean something: no whitespace, no comments
     */
    private function __construct(private readonly array $tokens)
    {
    }

    /**
     * @return array<mixed>|int|string
     *
     * @throws L10nPhpException
     */
    public static function read(string $code): array|int|string
    {
        $tokens = PhpToken::tokenize($code);

        if (($tokens[0] ?? null)?->id !== T_OPEN_TAG) {
            throw new L10nPhpException('Not a .l10n.php file: it does not start with "<?php".');
        }

        $meaningful = [];

        foreach ($tokens as $token) {
            if (!$token->isIgnorable() && !($token->id === T_INLINE_HTML && trim($token->text) === '')) {
                $meaningful[] = $token;
            }
        }

        $reader = new self($meaningful);
        $reader->expect(T_RETURN);
        $value = $reader->expression();
        $reader->expect(';');

        if ($reader->is(T_CLOSE_TAG)) {
            ++$reader->at;
        }

        if ($reader->at < count($reader->tokens)) {
            throw $reader->unexpected();
        }

        return $value;
    }

    private static function number(PhpToken $token): int
    {
        $number = (int) strtr($token->text, ['_' => '']);

        if ((string) $number !== strtr($token->text, ['_' => ''])) {
            throw new L10nPhpException(sprintf('Not a .l10n.php file: unexpected "%s" on line %d.', $token->text, $token->line));
        }

        return $number;
    }

    private static function text(string $literal): string
    {
        $inner = substr($literal, 1, -1);

        if ($literal[0] === "'") {
            return strtr($inner, ['\\\\' => '\\', "\\'" => "'"]);
        }

        return (string) preg_replace_callback(self::ESCAPE, static function (array $match): string {
            $sequence = substr($match[0], 1);

            return match (true) {
                isset(self::SIMPLE[$sequence]) => self::SIMPLE[$sequence],
                $sequence[0] === 'x' => chr((int) hexdec(substr($sequence, 1))),
                $sequence[0] === 'u' => self::character($sequence),
                default => chr((int) octdec($sequence)&0xFF),
            };
        }, $inner);
    }

    /**
     * The UTF-8 of "\u{…}".
     */
    private static function character(string $sequence): string
    {
        $digits = ltrim(substr($sequence, 2, -1), '0');
        $code = strlen($digits) > 6 ? 0x110000 : (int) hexdec('0' . $digits);

        if ($code > 0x10FFFF) {
            throw new L10nPhpException(sprintf('Not a .l10n.php file: "\\%s" is beyond Unicode.', $sequence));
        }

        return IntlChar::chr($code);
    }

    /**
     * @return array<mixed>|int|string
     */
    private function expression(): array|int|string
    {
        $value = $this->term();

        while ($this->is('.')) {
            ++$this->at;
            $next = $this->term();

            if (!is_string($value) || !is_string($next)) {
                throw new L10nPhpException('Not a .l10n.php file: only texts are joined.');
            }

            $value .= $next;
        }

        return $value;
    }

    /**
     * @return array<mixed>|int|string
     */
    private function term(): array|int|string
    {
        $token = $this->next();

        return match (true) {
            $token->is(T_CONSTANT_ENCAPSED_STRING) => self::text($token->text),
            $token->is(T_LNUMBER) => self::number($token),
            $token->is('[') => $this->items(']'),
            $token->is(T_ARRAY) => $this->longArray(),
            default => throw $this->unexpected(-1),
        };
    }

    /**
     * @return array<mixed>
     */
    private function longArray(): array
    {
        $this->expect('(');

        return $this->items(')');
    }

    /**
     * @return array<mixed>
     */
    private function items(string $close): array
    {
        $items = [];

        while (!$this->is($close)) {
            $key = $this->expression();

            if ($this->is(T_DOUBLE_ARROW)) {
                ++$this->at;

                if (!is_string($key) && !is_int($key)) {
                    throw new L10nPhpException('Not a .l10n.php file: an array is not a key.');
                }

                $items[$key] = $this->expression();
            } else {
                $items[] = $key;
            }

            if (!$this->is(',')) {
                break;
            }

            ++$this->at;
        }

        $this->expect($close);

        return $items;
    }

    private function is(int|string $kind): bool
    {
        return isset($this->tokens[$this->at]) && $this->tokens[$this->at]->is($kind);
    }

    private function expect(int|string $kind): void
    {
        if (!$this->next()->is($kind)) {
            throw $this->unexpected(-1);
        }
    }

    private function next(): PhpToken
    {
        return $this->tokens[$this->at++] ?? throw new L10nPhpException('Not a .l10n.php file: it ends too early.');
    }

    private function unexpected(int $shift = 0): L10nPhpException
    {
        $token = $this->tokens[$this->at + $shift];

        return new L10nPhpException(sprintf('Not a .l10n.php file: unexpected "%s" on line %d.', $token->text, $token->line));
    }
}
