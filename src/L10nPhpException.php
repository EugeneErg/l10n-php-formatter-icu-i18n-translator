<?php

declare(strict_types=1);

namespace EugeneErg\L10nPhpFormatterIcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use InvalidArgumentException;

/**
 * Content that is not a WordPress .l10n.php file.
 */
final class L10nPhpException extends InvalidArgumentException implements TranslatorExceptionInterface
{
}
