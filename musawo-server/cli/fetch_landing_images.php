<?php
/**
 * Downloads the landing-page photos (picked on the Doop canvas "Musawo — landing pages")
 * into public/assets/img/landing/ and the Flutter app's assets/images/.
 *
 * Run once, then commit the images:
 *     php cli/fetch_landing_images.php
 *
 * The images are served from our own origin because the Content-Security-Policy only
 * allows images from 'self'. All photos are from Pexels (free to use, no attribution
 * required); credits are listed in public/assets/img/landing/CREDITS.md.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$web = $root . '/public/assets/img/landing';
$app = dirname($root) . '/musawo_app/assets/images';

// target file => [Pexels photo id, width]
$photos = [
    "$web/signin-clinician.jpg" => [7446989, 1400],  // clinician with clipboard and stethoscope (sign-in panel)
    "$web/facility.jpg"         => [36000439, 1600], // clinic building under a blue sky (facility register)
    "$web/clinician.jpg"        => [35724804, 1000], // nurse in scrubs with stethoscope (clinician sign-up)
    "$app/login_header.jpg"     => [6146971, 1000],  // students studying on the grass (app login header)
];

$failed = 0;
foreach ($photos as $target => [$id, $width]) {
    $dir = dirname($target);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        fwrite(STDERR, "Cannot create $dir\n");
        $failed++;
        continue;
    }
    $url = "https://images.pexels.com/photos/$id/pexels-photo-$id.jpeg?auto=compress&cs=tinysrgb&fit=crop&w=$width";
    $data = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 30, 'user_agent' => 'Musawo/1.0']]));
    if ($data === false || strlen($data) < 10000 || substr($data, 0, 3) !== "\xFF\xD8\xFF") {
        fwrite(STDERR, "FAILED  $url\n");
        $failed++;
        continue;
    }
    file_put_contents($target, $data);
    printf("saved   %s (%d KB)\n", substr($target, strlen(dirname($root)) + 1), strlen($data) / 1024);
}
exit($failed > 0 ? 1 : 0);
