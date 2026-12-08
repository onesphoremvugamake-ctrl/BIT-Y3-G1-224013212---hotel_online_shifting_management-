<?php

function profile_image_file_path($storedPath)
{
    if (!is_string($storedPath) || preg_match('~^uploads/profiles/[a-f0-9]{32}\.(?:jpg|png|webp)$~D', $storedPath) !== 1) {
        return null;
    }

    $filename = basename($storedPath);
    return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR
        . 'uploads' . DIRECTORY_SEPARATOR . 'profiles' . DIRECTORY_SEPARATOR . $filename;
}

function profile_image_url($storedPath)
{
    return profile_image_file_path($storedPath) !== null ? app_url($storedPath) : null;
}

function remove_profile_image($storedPath)
{
    $filePath = profile_image_file_path($storedPath);
    if ($filePath !== null && is_file($filePath) && !unlink($filePath)) {
        error_log('Could not remove profile image: ' . $filePath);
    }
}
