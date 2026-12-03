<?php

declare(strict_types=1);

namespace EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10n;

use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10nPhpException;

use function is_array;
use function is_string;
use function sprintf;
use function var_export;

/**
 * A WordPress .l10n.php file: the headers WordPress reads ("plural-forms", "language"…) and the messages,
 * each a key — the context and the text, joined by EOT — and its translation, the plural forms joined by NUL.
 */
final readonly class L10nFile
{
    /**
     * @param array<array-key, string> $headers
     * @param array<array-key, string> $messages keys as PHP keeps them: a text of digits ("404") as a number
     */
    public function __construct(public array $headers, public array $messages)
    {
    }

    /**
     * @throws L10nPhpException
     */
    public static function read(string $content): self
    {
        $value = PhpReturn::read($content);

        if (!is_array($value) || !is_array($value['messages'] ?? null)) {
            throw new L10nPhpException('Not a .l10n.php file: it returns no array of messages.');
        }

        $headers = [];
        $messages = [];

        foreach ($value as $name => $header) {
            if ($name !== 'messages') {
                $headers[$name] = is_string($header) ? $header : throw new L10nPhpException(sprintf('Not a .l10n.php file: the header "%s" is not a text.', $name));
            }
        }

        foreach ($value['messages'] as $key => $translation) {
            $messages[$key] = is_string($translation) ? $translation : throw new L10nPhpException(sprintf('Not a .l10n.php file: the message "%s" is not a text.', $key));
        }

        return new self($headers, $messages);
    }

    public function write(): string
    {
        $code = "<?php\n\nreturn [\n";

        foreach ($this->headers as $name => $header) {
            $code .= "\t" . var_export($name, true) . ' => ' . var_export($header, true) . ",\n";
        }

        if ($this->messages === []) {
            return $code . "\t'messages' => [],\n];\n";
        }

        $code .= "\t'messages' => [\n";

        foreach ($this->messages as $key => $translation) {
            $code .= "\t\t" . var_export($key, true) . ' => ' . var_export($translation, true) . ",\n";
        }

        return $code . "\t],\n];\n";
    }
}
