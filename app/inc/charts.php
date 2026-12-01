<?php
declare(strict_types=1);

/** Graficos SVG generados en el servidor (sin librerias externas). */

function chart_bars(array $labels, array $values, string $unit = 'min', int $h = 150): string
{
    $n = max(1, count($values));
    $max = max(1, max(array_map('intval', $values ?: [0])));
    $w = 620;
    $gap = 12;
    $bw = max(6, ($w - $gap * ($n + 1)) / $n);
    $baseY = $h - 26;
    $bars = '';
    $labs = '';

    $labelList = array_values($labels);
    $i = 0;
    foreach (array_values($values) as $v) {
        $v = (int) $v;
        $x = $gap + $i * ($bw + $gap);
        $bh = $max > 0 ? ($v / $max) * ($baseY - 12) : 0;
        $y = $baseY - $bh;
        $label = $labelList[$i] ?? '';
        $bars .= '<rect class="bar" x="' . round($x, 1) . '" y="' . round($y, 1) . '" width="' . round($bw, 1)
            . '" height="' . round(max(2, $bh), 1) . '" rx="5"><title>' . e($label . ': ' . $v . ' ' . $unit) . '</title></rect>';
        $labs .= '<text class="label" x="' . round($x + $bw / 2, 1) . '" y="' . ($h - 8) . '" text-anchor="middle">' . e($label) . '</text>';
        $i++;
    }

    return '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img">'
        . '<line class="axis" x1="0" y1="' . $baseY . '" x2="' . $w . '" y2="' . $baseY . '"/>'
        . $bars . $labs . '</svg>';
}

function chart_line(array $labels, array $values, int $h = 160): string
{
    $values = array_values(array_map('intval', $values));
    $labelList = array_values($labels);
    $n = count($values);
    $max = max(1, max($values ?: [0]));
    $w = 620;
    $padX = 14;
    $baseY = $h - 28;
    $topY = 12;

    $points = [];
    foreach ($values as $i => $v) {
        $x = $n > 1 ? $padX + $i * (($w - 2 * $padX) / ($n - 1)) : $w / 2;
        $y = $baseY - ($v / $max) * ($baseY - $topY);
        $points[] = [round($x, 1), round($y, 1)];
    }

    $poly = implode(' ', array_map(fn($p) => $p[0] . ',' . $p[1], $points));
    $area = '';
    if ($points) {
        $area = 'M' . $points[0][0] . ',' . $baseY . ' L' . implode(' L', array_map(fn($p) => $p[0] . ',' . $p[1], $points))
            . ' L' . end($points)[0] . ',' . $baseY . ' Z';
    }

    $dots = '';
    $labs = '';
    foreach ($points as $i => $p) {
        $dots .= '<circle class="point" cx="' . $p[0] . '" cy="' . $p[1] . '" r="3.4"><title>'
            . e(($labelList[$i] ?? '') . ': ' . $values[$i] . ' min') . '</title></circle>';
        $labs .= '<text class="label" x="' . $p[0] . '" y="' . ($h - 8) . '" text-anchor="middle">'
            . e($labelList[$i] ?? '') . '</text>';
    }

    return '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img">'
        . '<defs><linearGradient id="grad" x1="0" y1="0" x2="0" y2="1">'
        . '<stop offset="0%" stop-color="#7c5cff" stop-opacity=".55"/>'
        . '<stop offset="100%" stop-color="#7c5cff" stop-opacity="0"/></linearGradient></defs>'
        . '<line class="grid-line" x1="0" y1="' . $topY . '" x2="' . $w . '" y2="' . $topY . '"/>'
        . '<line class="axis" x1="0" y1="' . $baseY . '" x2="' . $w . '" y2="' . $baseY . '"/>'
        . '<path class="area" d="' . $area . '"/>'
        . '<polyline class="line" points="' . $poly . '"/>'
        . $dots . $labs . '</svg>';
}

function donut(int $pct, int $size = 116): string
{
    $pct = max(0, min(100, $pct));
    $r = 46;
    $c = 2 * M_PI * $r;
    $dash = $c * $pct / 100;
    $center = $size / 2;
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '" role="img">'
        . '<circle cx="' . $center . '" cy="' . $center . '" r="' . $r . '" fill="none" stroke="var(--card-3)" stroke-width="11"/>'
        . '<circle cx="' . $center . '" cy="' . $center . '" r="' . $r . '" fill="none" stroke="var(--accent)" stroke-width="11"'
        . ' stroke-linecap="round" stroke-dasharray="' . round($dash, 1) . ' ' . round($c, 1) . '"'
        . ' transform="rotate(-90 ' . $center . ' ' . $center . ')"/>'
        . '<text x="' . $center . '" y="' . ($center + 6) . '" text-anchor="middle" fill="var(--text)"'
        . ' font-size="22" font-weight="700" font-family="var(--font)">' . $pct . '%</text></svg>';
}

/** Etiquetas cortas de dias para los graficos (L, M, X...). */
function day_labels(array $dates): array
{
    $names = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];
    $out = [];
    foreach (array_keys($dates) as $d) {
        $out[$d] = $names[(int) date('N', strtotime((string) $d))] ?? substr((string) $d, -2);
    }
    return $out;
}
