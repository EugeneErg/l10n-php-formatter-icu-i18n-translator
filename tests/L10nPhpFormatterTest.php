<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10n\L10nFile;
use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10nPhpFormatter;
use EugeneErg\PoFormatterIcuI18nTranslator\PoFormatter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class L10nPhpFormatterTest extends TestCase
{
    private const POT = <<<'EOD'
        msgid ""
        msgstr ""
        "Content-Type: text/plain; charset=UTF-8\n"
        "Project-Id-Version: Shop 1.0\n"
        "X-Domain: shop\n"

        msgid "Hello"
        msgstr ""

        #, php-format
        msgid "Hello, %s!"
        msgstr ""

        msgctxt "verb"
        msgid "Post"
        msgstr ""

        #, php-format
        msgid "%d item"
        msgid_plural "%d items"
        msgstr[0] ""
        msgstr[1] ""

        EOD;

    #[Test]
    public function aFileIsWrittenAsWordPressLoadsIt(): void
    {
        $code = $this->translator(new L10nPhpFormatter())->getFile('l10n.php', 'shop', 'ru');
        $loaded = $this->load($code);

        $this->assertSame('ru', $loaded['language'] ?? null);
        $this->assertIsString($loaded['plural-forms'] ?? null);
        $this->assertStringStartsWith('nplurals=3;', $loaded['plural-forms']);
        $this->assertSame(['language', 'plural-forms', 'messages'], array_keys($loaded), 'the headers of the translation, not of the POT');
        $this->assertSame([
            'Hello' => 'Привет',
            'Hello, %s!' => 'Привет, %s!',
            "verb\x04Post" => 'Опубликовать',
            '%d item' => "%d товар\0%d товаров\0%d товаров",
        ], $loaded['messages'] ?? null);
        $this->assertSame($loaded['messages'], L10nFile::read($code)->messages, 'read as PHP runs it');
    }

    #[Test]
    public function machineTranslationsCanBeLeftOut(): void
    {
        $code = $this->translator(new L10nPhpFormatter(machine: false))->getFile('l10n.php', 'shop', 'ru');

        $this->assertSame([], $this->load($code)['messages'] ?? null, 'every text here is a provider\'s');
        $this->assertStringContainsString("\t'messages' => [],\n", $code);
    }

    #[Test]
    public function aFileIsReadBackAsItsTranslations(): void
    {
        $code = $this->translator(new L10nPhpFormatter())->getFile('l10n.php', 'shop', 'ru');

        $file = (new L10nPhpFormatter())->parse($code, 'ru');

        $this->assertSame(['en', 'ru'], array_keys($file->trees));
        $other = $this->translator(new L10nPhpFormatter(), []);
        $other->importTranslations('l10n.php', 'shop', $code, 'ru');
        $this->assertSame($code, $other->getFile('l10n.php', 'shop', 'ru'));
        $this->assertSame((new PoFormatter())->languages(), (new L10nPhpFormatter())->languages());
    }

    #[Test]
    public function aWpCliFileIsRead(): void
    {
        $code = "<?php\nreturn ['domain'=>'shop','plural-forms'=>'nplurals=2; plural=(n != 1);','language'=>'de_DE','x-custom'=>'kept','messages'=>['Hello'=>'Hallo','%d item'=>'%d Artikel' . \"\\0\" . '%d Artikel',\"verb\\4Post\"=>'Veröffentlichen']];";

        $file = L10nFile::read($code);

        $this->assertSame(['domain' => 'shop', 'plural-forms' => 'nplurals=2; plural=(n != 1);', 'language' => 'de_DE', 'x-custom' => 'kept'], $file->headers);
        $this->assertSame(['Hello' => 'Hallo', '%d item' => "%d Artikel\0%d Artikel", "verb\x04Post" => 'Veröffentlichen'], $file->messages);

        $other = $this->translator(new L10nPhpFormatter(), []);
        $other->importTranslations('l10n.php', 'shop', $code, 'de_DE');
        $written = L10nFile::read($other->getFile('l10n.php', 'shop', 'de_DE'));
        $this->assertSame("%d Artikel\0%d Artikel", $written->messages['%d item'] ?? null);
        $this->assertSame('Hallo', $written->messages['Hello'] ?? null);
        $this->assertSame('Veröffentlichen', $written->messages["verb\x04Post"] ?? null);
    }

    /**
     * @return array<mixed>
     */
    private function load(string $code): array
    {
        $path = tempnam(sys_get_temp_dir(), 'l10n');
        $this->assertIsString($path);
        file_put_contents($path, $code);

        try {
            $loaded = include $path;
        } finally {
            unlink($path);
        }

        $this->assertIsArray($loaded);

        return $loaded;
    }

    /**
     * @param array<string, string>|null $dictionary
     */
    private function translator(L10nPhpFormatter $formatter, array|null $dictionary = null): Translator
    {
        $memory = new InMemoryTranslator(['po' => new PoFormatter(), 'l10n.php' => $formatter], $dictionary ?? ['Hello' => 'Привет', 'Post' => 'Опубликовать', 'item' => 'товар', 'items' => 'товаров', 'Hallo' => 'Hello', 'Artikel' => 'item', 'Veröffentlichen' => 'Post']);
        $memory->translator->addFile('po', 'shop', self::POT, 'en');

        return $memory->translator;
    }
}
