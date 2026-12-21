<?php
declare(strict_types=1);

// 生成本地测试用的示例图片：php dev/make-samples.php [输出目录]
$dir = $argv[1] ?? (sys_get_temp_dir() . '/pixora-samples');
if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
    fwrite(STDERR, "无法创建输出目录：{$dir}\n");
    exit(1);
}

$palettes = [
    ['#2b46f0', '#7f9cff', '#ffb21a'],
    ['#ff8a3d', '#ffb21a', '#0e1721'],
    ['#0e7a5f', '#7ee2b8', '#eef1f4'],
    ['#5b2bd9', '#c46bff', '#ffd27a'],
    ['#0f6fa8', '#68c8ee', '#ffb21a'],
    ['#1a2430', '#41556b', '#ff7a59'],
    ['#c7352e', '#ff9d6e', '#ffe3b3'],
    ['#26734d', '#a7e3c0', '#f7fafc'],
];

function hexRgb(string $hex): array
{
    $hex = ltrim($hex, '#');
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
}

foreach ($palettes as $i => $palette) {
    $w = 1280;
    $h = $i % 2 === 0 ? 860 : 960;
    $im = imagecreatetruecolor($w, $h);
    [$r1, $g1, $b1] = hexRgb($palette[0]);
    [$r2, $g2, $b2] = hexRgb($palette[1]);
    [$r3, $g3, $b3] = hexRgb($palette[2]);

    for ($y = 0; $y < $h; $y += 4) {
        for ($x = 0; $x < $w; $x += 4) {
            $t = ($x / $w) * 0.62 + ($y / $h) * 0.38;
            $r = (int) ($r1 + ($r2 - $r1) * $t);
            $g = (int) ($g1 + ($g2 - $g1) * $t);
            $b = (int) ($b1 + ($b2 - $b1) * $t);
            imagefilledrectangle($im, $x, $y, $x + 3, $y + 3, imagecolorallocate($im, $r, $g, $b));
        }
    }

    $accent = imagecolorallocatealpha($im, $r3, $g3, $b3, 28);
    imagefilledellipse($im, (int) ($w * 0.72), (int) ($h * 0.3), (int) ($w * 0.34), (int) ($w * 0.34), $accent);
    $soft = imagecolorallocatealpha($im, 255, 255, 255, 96);
    imagefilledellipse($im, (int) ($w * 0.24), (int) ($h * 0.72), (int) ($w * 0.26), (int) ($w * 0.26), $soft);

    // 底部山形剪影
    $ink = imagecolorallocatealpha($im, 10, 17, 24, 40);
    $points = [0, $h, 0, (int) ($h * 0.76), (int) ($w * 0.22), (int) ($h * 0.56), (int) ($w * 0.44), (int) ($h * 0.78), (int) ($w * 0.68), (int) ($h * 0.5), $w, (int) ($h * 0.74), $w, $h];
    imagefilledpolygon($im, $points, $ink);

    $name = sprintf('%s/sample-%02d.jpg', $dir, $i + 1);
    imagejpeg($im, $name, 88);
    imagedestroy($im);
}

// 一张带透明背景的 PNG
$png = imagecreatetruecolor(640, 640);
imagealphablending($png, false);
imagesavealpha($png, true);
imagefilledrectangle($png, 0, 0, 640, 640, imagecolorallocatealpha($png, 0, 0, 0, 127));
imagefilledellipse($png, 320, 320, 400, 400, imagecolorallocatealpha($png, 43, 70, 240, 0));
imagefilledellipse($png, 320, 320, 160, 160, imagecolorallocatealpha($png, 255, 178, 26, 0));
imagepng($png, $dir . '/sample-transparent.png');
imagedestroy($png);

// 一张动态 GIF（两帧）
$g1 = imagecreatetruecolor(320, 240);
imagefilledrectangle($g1, 0, 0, 320, 240, imagecolorallocate($g1, 43, 70, 240));
imagefilledellipse($g1, 110, 120, 100, 100, imagecolorallocate($g1, 255, 178, 26));
$g2 = imagecreatetruecolor(320, 240);
imagefilledrectangle($g2, 0, 0, 320, 240, imagecolorallocate($g2, 255, 178, 26));
imagefilledellipse($g2, 210, 120, 100, 100, imagecolorallocate($g2, 14, 23, 33));
// 用 Imagick 之外的办法手工拼两帧并不可靠，这里用 GD 生成静态 GIF 作为格式测试。
imagegif($g1, $dir . '/sample.gif');
imagedestroy($g1);
imagedestroy($g2);

// 一张更大的渐变 PNG，用来验证缩略图
$big = imagecreatetruecolor(1600, 1000);
for ($x = 0; $x < 1600; $x += 8) {
    $color = imagecolorallocate($big, (int) (43 + 200 * $x / 1600), (int) (70 + 100 * $x / 1600), (int) (240 - 180 * $x / 1600));
    imagefilledrectangle($big, $x, 0, $x + 7, 1000, $color);
}
imagefilledellipse($big, 1100, 300, 360, 360, imagecolorallocate($big, 255, 200, 80));
imagepng($big, $dir . '/sample-large.png');
imagedestroy($big);

echo "samples written to: {$dir}\n";
foreach (glob($dir . '/*') as $file) {
    echo basename($file) . ' ' . filesize($file) . " bytes\n";
}
