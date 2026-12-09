<?php

// Generate Hadir app icons from a simple dial motif. Supersampled for smooth edges.
function icon(int $size, bool $maskable, string $path): void
{
    $scale = 4;
    $s = $size * $scale;
    $img = imagecreatetruecolor($s, $s);
    imagesavealpha($img, true);
    imageantialias($img, true);

    $pine = imagecolorallocate($img, 0x23, 0x4D, 0x3E);
    $cream = imagecolorallocate($img, 0xF3, 0xEC, 0xDC);
    $amber = imagecolorallocate($img, 0xD9, 0x9A, 0x2B);
    $muted = imagecolorallocatealpha($img, 0xF3, 0xEC, 0xDC, 70);

    imagefilledrectangle($img, 0, 0, $s, $s, $pine);

    $cx = $s / 2;
    $cy = $s / 2;
    $factor = $maskable ? 0.58 : 0.68;
    $r = $s * 0.5 * $factor;

    // outer dial ring
    imagesetthickness($img, (int) round($s * 0.030));
    imageellipse($img, (int) $cx, (int) $cy, (int) ($r * 2), (int) ($r * 2), $cream);

    // inner subtle ring
    imagesetthickness($img, (int) round($s * 0.004));
    imageellipse($img, (int) $cx, (int) $cy, (int) ($r * 1.72), (int) ($r * 1.72), $muted);

    // tick marks
    for ($i = 0; $i < 12; $i++) {
        $angle = deg2rad($i * 30 - 90);
        $major = $i % 3 === 0;
        $inner = $r * ($major ? 0.80 : 0.86);
        $outer = $r * 0.95;
        imagesetthickness($img, (int) round($s * ($major ? 0.024 : 0.014)));
        imageline(
            $img,
            (int) ($cx + cos($angle) * $inner),
            (int) ($cy + sin($angle) * $inner),
            (int) ($cx + cos($angle) * $outer),
            (int) ($cy + sin($angle) * $outer),
            $major ? $cream : $muted,
        );
    }

    // hour hand (points to ~10)
    $angle = deg2rad(-60);
    imagesetthickness($img, (int) round($s * 0.038));
    imageline($img, (int) $cx, (int) $cy, (int) ($cx + cos($angle) * $r * 0.42), (int) ($cy + sin($angle) * $r * 0.42), $cream);

    // minute hand (points to 2)
    $angle = deg2rad(30);
    imagesetthickness($img, (int) round($s * 0.030));
    imageline($img, (int) $cx, (int) $cy, (int) ($cx + cos($angle) * $r * 0.62), (int) ($cy + sin($angle) * $r * 0.62), $cream);

    // amber second hand
    $angle = deg2rad(160);
    imagesetthickness($img, (int) round($s * 0.010));
    imageline($img, (int) ($cx - cos($angle) * $r * 0.16), (int) ($cy - sin($angle) * $r * 0.16), (int) ($cx + cos($angle) * $r * 0.70), (int) ($cy + sin($angle) * $r * 0.70), $amber);

    // center cap
    imagefilledellipse($img, (int) $cx, (int) $cy, (int) ($s * 0.048), (int) ($s * 0.048), $pine);
    imagesetthickness($img, (int) round($s * 0.010));
    imageellipse($img, (int) $cx, (int) $cy, (int) ($s * 0.048), (int) ($s * 0.048), $cream);

    $out = imagecreatetruecolor($size, $size);
    imagecopyresampled($out, $img, 0, 0, 0, 0, $size, $size, $s, $s);
    imagepng($out, $path);
    imagedestroy($img);
    imagedestroy($out);
}

$dir = __DIR__.'/public/icons';
if (! is_dir($dir)) {
    mkdir($dir, 0777, true);
}

icon(192, false, $dir.'/icon-192.png');
icon(512, false, $dir.'/icon-512.png');
icon(512, true, $dir.'/icon-maskable-512.png');
icon(180, false, $dir.'/apple-touch-icon.png');

echo "icons generated\n";
