<?php

declare(strict_types=1);

namespace Technovation\FelGt\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Fechas en la zona horaria de Guatemala (UTC-6, sin horario de verano).
 */
final class GuatemalaClock
{
    public const TIMEZONE = 'America/Guatemala';

    public static function timezone(): DateTimeZone
    {
        return new DateTimeZone(self::TIMEZONE);
    }

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', self::timezone());
    }

    public static function convert(DateTimeInterface $date): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($date)->setTimezone(self::timezone());
    }
}
