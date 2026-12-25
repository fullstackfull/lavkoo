<?php

/** Makes the pictures that pictures.js took small enough for the library: 480 by 270, WebP. */
$from = (getenv('STUDIO_OUT') ?: getcwd() . '/storage/app/acceptance') . '/pictures';
$to = getcwd() . '/public/assets/lavkoo/components';
is_dir($to) || mkdir($to, 0775, true);

foreach (glob("{$from}/*.png") as $picture) {
    $large = imagecreatefrompng($picture);
    $small = imagecreatetruecolor(480, 270);
    imagecopyresampled($small, $large, 0, 0, 0, 0, 480, 270, imagesx($large), imagesy($large));
    imagewebp($small, "{$to}/" . basename($picture, '.png') . '.webp', 78);
}
echo count(glob("{$to}/*.webp")), ' pictures, ', (int) (array_sum(array_map('filesize', glob("{$to}/*.webp"))) / 1024), " KB\n";
