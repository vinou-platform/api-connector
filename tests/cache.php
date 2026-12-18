<?php
/**
 * Tests for the file cache of images (FileHandler\Images). No dependencies, no network:
 *
 *   php tests/cache.php
 */
require __DIR__ . '/../Classes/Tools/Helper.php';
require __DIR__ . '/../Classes/FileHandler/Images.php';

use Vinou\ApiConnector\FileHandler\Images;

$failed = 0;
function check($label, $condition) {
    global $failed;
    echo ($condition ? '  ok    ' : '  FAIL  ') . $label . "\n";
    if (!$condition)
        $failed++;
}

// smallest valid PNG: one transparent pixel
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

echo "Image data\n";
check('a PNG is accepted', Images::isImageData($png));
check('the 404 body of the Vinou-API is refused', !Images::isImageData('not found'));
check('an HTML error page is refused', !Images::isImageData('<html><body>Bad Gateway</body></html>'));
check('an empty answer is refused', !Images::isImageData(''));
check('a failed download (false) is refused', !Images::isImageData(false));

exit($failed ? 1 : 0);
