# l10n-php-formatter-icu-i18n-translator

WordPress `.l10n.php` files for [eugene-erg/icu-i18n-translator](https://github.com/EugeneErg/icu-i18n-translator):
the PHP arrays WordPress 6.5+ loads before a MO file, as `wp i18n make-php` writes them. Plural forms, contexts and
printf placeholders are handled as in [PO files](https://github.com/EugeneErg/po-formatter-icu-i18n-translator),
whose formatter this one builds on.

```bash
composer require eugene-erg/l10n-php-formatter-icu-i18n-translator
```

```php
use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10nPhpFormatter;
use EugeneErg\PoFormatterIcuI18nTranslator\PoFormatter;

$translator = new Translator(/* … */, formatters: ['po' => new PoFormatter(), 'l10n.php' => new L10nPhpFormatter()]);

$translator->addFile('po', 'shop', file_get_contents('languages/shop.pot'), 'en');
file_put_contents('languages/shop-de_DE.po', $translator->getFile('po', 'shop', 'de_DE'));
file_put_contents('languages/shop-de_DE.l10n.php', $translator->getFile('l10n.php', 'shop', 'de_DE'));
```

## Keep the PO file as the one that is edited

A `.l10n.php` file is what a PO file holds without its comments and flags, and less:

- It cannot say which translations wait for a person (`fuzzy` in PO). **Written**, machine translations are included
  by default, so a site shows them at once; pass `new L10nPhpFormatter(machine: false)` to write only the checked
  ones. **Read**, every translation is taken as a person's.
- It keeps no plural text: WordPress looks a plural up by its singular. **Read**, a plural has its singular as its
  plural text too.

So edit the PO file and make this one from it. With
[eugene-erg/sync-icu-i18n-translator](https://github.com/EugeneErg/sync-icu-i18n-translator) it is a derived file:
written anew after its PO file, never read back.

```php
new FilePattern('languages/{domain}-{locale}.po', 'po', '{domain}', 'languages/{domain}.pot', [
    new DerivedFile('languages/{domain}-{locale}.mo', 'mo'),
    new DerivedFile('languages/{domain}-{locale}.l10n.php', 'l10n.php'),
]);
```

## The file

```php
<?php

return [
	'language' => 'de_DE',
	'plural-forms' => 'nplurals=2; plural=(n != 1);',
	'messages' => [
		'Hello' => 'Hallo',
		'verb' . "\4" . 'Post' => 'Veröffentlichen',
		'%d item' => '%d Artikel' . "\0" . '%d Artikel',
	],
];
```

- A context is joined to its text by EOT (`\x04`), the plural forms by NUL, as WordPress does.
- The headers are the translation's own, `language` and `plural-forms`, from the PO formatter; WordPress takes the
  plural forms from them. Other headers stay in the PO file.
- The file keeps no `php-format` flag: a text read back is printf when it has a printf conversion (`%s`, `%1$d`…).

**A file is read without running it.** Running a translation file would run whatever code it holds, so the file is
tokenized and only `<?php return …;` with arrays (`[]` or `array()`), strings, whole numbers and `.` between strings is
taken — what `var_export` and WP-CLI write. Anything else — a call, a variable, a constant, code after the return —
throws `L10nPhpException` (`TranslatorExceptionInterface`), as does an array without `messages` or a header or message
that is not a text.

## Testing

```bash
composer install
composer check      # pint --test, phpstan (level max, strict and deprecation rules), phpunit
```

## Supported versions

| Version | Since | Bug fixes | Security fixes |
|---|---|---|---|
| 1.x — LTS | 2026-12-03 | until 2.0 | until 2028-12-03 |

What the rows promise, and how to report a vulnerability: the [support policy](https://github.com/EugeneErg/.github/blob/main/SUPPORT.md) and the [security policy](https://github.com/EugeneErg/.github/blob/main/SECURITY.md).

What changed in each version: [releases](https://github.com/EugeneErg/l10n-php-formatter-icu-i18n-translator/releases).

## License

MIT
