<?php

declare(strict_types=1);

/**
 * Проверка минимального покрытия по отчёту PHPUnit (формат Clover).
 *
 * Использование: php bin/coverage-check.php [build/clover.xml] [80]
 * Код возврата 1, если покрытие ниже порога.
 */

$clover = $argv[1] ?? 'build/clover.xml';
$minimum = (float) ($argv[2] ?? '80');

if (!is_file($clover)) {
    fwrite(STDERR, "Файл покрытия не найден: {$clover}\n");
    exit(2);
}

$xml = simplexml_load_file($clover);
if ($xml === false) {
    fwrite(STDERR, "Не удалось прочитать {$clover}\n");
    exit(2);
}

$nodes = $xml->xpath('/coverage/project/metrics');
$metrics = is_array($nodes) && isset($nodes[0]) ? $nodes[0] : null;
if ($metrics === null) {
    fwrite(STDERR, "В {$clover} нет метрик покрытия.\n");
    exit(2);
}

$total = (int) (string) $metrics['statements'];
$covered = (int) (string) $metrics['coveredstatements'];
$percent = $total > 0 ? $covered / $total * 100 : 0.0;

printf("Покрытие (statements): %.2f%% (%d/%d). Порог: %.0f%%.\n", $percent, $covered, $total, $minimum);

if ($percent + 0.0001 < $minimum) {
    fwrite(STDERR, "Покрытие ниже порога.\n");
    exit(1);
}

echo "Покрытие в норме.\n";
