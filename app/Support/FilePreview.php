<?php

namespace App\Support;

/**
 * Which kind of in-page preview popup (public/js/file-preview.js) a stored file can open in.
 */
class FilePreview
{
    public const IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg'];

    /** "image" or "pdf" for files the popup can show, null for anything else (those open in a new tab). */
    public static function type(?string $path): ?string
    {
        $extension = strtolower(pathinfo(parse_url((string) $path, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));

        if (in_array($extension, self::IMAGE_EXTENSIONS, true)) {
            return 'image';
        }

        return $extension === 'pdf' ? 'pdf' : null;
    }
}
