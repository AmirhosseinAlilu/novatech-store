<?php

$fixturesDir = __DIR__ . '/../fixtures';
if (! is_dir($fixturesDir)) {
    mkdir($fixturesDir, 0777, true);
}

// 1. Valid review JPEG image using GD
$im = imagecreatetruecolor(200, 200);
$bg = imagecolorallocate($im, 76, 175, 80);
imagefill($im, 0, 0, $bg);
$textColor = imagecolorallocate($im, 255, 255, 255);
imagestring($im, 5, 20, 90, "E2E Review Image", $textColor);
imagejpeg($im, $fixturesDir . '/valid-review.jpg', 90);
imagedestroy($im);

// Copy to frontend/e2e/fixtures as well
$frontendFixturesDir = __DIR__ . '/../../frontend/e2e/fixtures';
if (! is_dir($frontendFixturesDir)) {
    mkdir($frontendFixturesDir, 0777, true);
}
copy($fixturesDir . '/valid-review.jpg', $frontendFixturesDir . '/valid-review.jpg');

// 2. Invalid file (PHP text disguised as .jpg)
$invalidContent = "<?php echo 'malicious'; ?>";
file_put_contents($fixturesDir . '/invalid-file.jpg', $invalidContent);
file_put_contents($frontendFixturesDir . '/invalid-file.jpg', $invalidContent);

echo "Fixtures generated successfully.\n";
