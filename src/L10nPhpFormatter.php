<?php

declare(strict_types=1);

namespace EugeneErg\L10nPhpFormatterIcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10n\L10nFile;
use EugeneErg\PoFormatterIcuI18nTranslator\Po\Entry;
use EugeneErg\PoFormatterIcuI18nTranslator\Po\PoReader;
use EugeneErg\PoFormatterIcuI18nTranslator\Po\PoString;
use EugeneErg\PoFormatterIcuI18nTranslator\PoFormatter;

use function array_flip;
use function explode;
use function implode;
use function preg_match;
use function str_contains;
use function trim;

/**
 * WordPress .l10n.php files, the PHP arrays WordPress 6.5+ loads instead of MO: what a PO file holds,
 * without the comments and the flags. The messages go through the PO formatter, so plural forms, contexts
 * and printf placeholders are read and written as there.
 *
 * Like MO, the file cannot say which translations wait for a person: the machine ones (fuzzy in PO) are
 * written by default, so a site shows them; with $machine false only the checked ones are. It also keeps
 * no plural text — WordPress looks a plural up by its singular — so a plural read back has the singular
 * as its plural text too. Keep the PO file as the one that is edited.
 */
final readonly class L10nPhpFormatter implements FormatterInterface
{
    /**
     * The headers of the translation the file keeps — WordPress reads the plural forms from it — by their PO
     * names. Other headers belong to the PO file.
     */
    private const HEADERS = ['Plural-Forms' => 'plural-forms', 'Language' => 'language'];

    /**
     * A printf conversion, by which a text read back is taken as printf (the file keeps no php-format flag).
     */
    private const PRINTF = '/%(?:\\d+\\$)?[-+ 0#\']*\\d*(?:\\.\\d+)?(?:hh|h|ll|l|L|q|j|z|t)?[diouxXeEfFgGaAcsp]/';

    public function __construct(
        private PoFormatter $po = new PoFormatter(),
        private bool $machine = true,
        private PoReader $reader = new PoReader(),
    ) {
    }

    /**
     * @return array<string, string> the headers the file keeps, by its names
     */
    private static function headers(string $text): array
    {
        $headers = [];

        foreach (explode("\n", $text) as $line) {
            $parts = explode(':', $line, 2);

            if (isset($parts[1], self::HEADERS[trim($parts[0])])) {
                $headers[self::HEADERS[trim($parts[0])]] = trim($parts[1]);
            }
        }

        return $headers;
    }

    public function languages(): FileLanguages
    {
        return $this->po->languages();
    }

    /**
     * @throws L10nPhpException
     */
    public function parse(string $content, string $locale): TranslationFile
    {
        return $this->po->parse($this->toPo(L10nFile::read($content)), $locale);
    }

    public function format(TranslationFile $file): string
    {
        $headers = [];
        $messages = [];

        foreach ($this->reader->read($this->po->format($file)) as $block) {
            $entry = $block->entry;

            if ($entry?->isHeader() === true) {
                $headers = self::headers($entry->msgstr[0] ?? '');
            } elseif ($entry !== null && ($entry->isTranslated() || ($this->machine && $entry->isMachine()))) {
                $messages[$entry->key()] = implode("\0", $entry->msgstr);
            }
        }

        return (new L10nFile($headers, $messages))->write();
    }

    private function toPo(L10nFile $file): string
    {
        $header = "Content-Type: text/plain; charset=UTF-8\n";
        $names = array_flip(self::HEADERS);

        foreach ($file->headers as $key => $value) {
            if (isset($names[$key])) {
                $header .= $names[$key] . ': ' . $value . "\n";
            }
        }

        $blocks = [PoString::lines('msgid', '') . "\n" . PoString::lines('msgstr', $header)];

        foreach ($file->messages as $key => $translation) {
            [$context, $original] = Entry::split((string) $key);
            $lines = [];

            if (preg_match(self::PRINTF, $original . "\0" . $translation) === 1) {
                $lines[] = '#, php-format';
            }

            if ($context !== null) {
                $lines[] = PoString::lines('msgctxt', $context);
            }

            $lines[] = PoString::lines('msgid', $original);

            if (str_contains($translation, "\0")) {
                $lines[] = PoString::lines('msgid_plural', $original);

                foreach (explode("\0", $translation) as $index => $form) {
                    $lines[] = PoString::lines("msgstr[{$index}]", $form);
                }
            } else {
                $lines[] = PoString::lines('msgstr', $translation);
            }

            $blocks[] = implode("\n", $lines);
        }

        return implode("\n\n", $blocks) . "\n";
    }
}
