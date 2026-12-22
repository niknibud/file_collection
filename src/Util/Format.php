<?php

declare(strict_types=1);

namespace App\Util;

final class Format
{
    public static function fileSize(int|string|float $bytes): string
    {
        $value = (float) $bytes;
        $units = ['Б', 'КБ', 'МБ', 'ГБ'];
        $i = 0;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }
        return round($value, 2) . ' ' . $units[$i];
    }

    public static function dateTime(?string $dateTime): string
    {
        if ($dateTime === null || $dateTime === '') {
            return '—';
        }
        $timestamp = strtotime($dateTime);
        return $timestamp === false ? '—' : date('d.m.Y H:i', $timestamp);
    }
}
