<?php
/**
 * TWIZA Universe — a univers' own photo (ADR-331 step 2c).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  UPLOADS LIVE IN img/twizauniverse/, NOT IN THE MODULE.                 │
 * │                                                                        │
 * │  The module folder is code, in git; a photo put there by the screen   │
 * │  would be an untracked file a redeploy can lose. img/ is where the     │
 * │  shop keeps what people upload.                                        │
 * │                                                                        │
 * │  A photo is checked to be a real JPEG, PNG or WebP (by its content,    │
 * │  not its name), at most 8 MB, at least 1000 px wide — the hero is      │
 * │  half a 1240 px page and this shop's pictures already look soft. Its   │
 * │  name is new on every upload, so no cache ever serves the old one.    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class HeroImageStore
{
    public const MAX_BYTES = 8388608;

    public const MIN_WIDTH = 1000;

    /** A card is a third of the page: 600 px is enough. */
    public const CARD_MIN_WIDTH = 600;

    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    public static function dir(): string
    {
        return _PS_IMG_DIR_ . 'twizauniverse/';
    }

    public static function uri(string $file): string
    {
        return _PS_IMG_ . 'twizauniverse/' . rawurlencode(basename($file));
    }

    /** The stored file's path, or '' — a name that is not a bare file name is never followed. */
    public static function path(string $file): string
    {
        $file = basename($file);

        return $file !== '' && is_file(self::dir() . $file) ? self::dir() . $file : '';
    }

    /**
     * Store an upload for a univers.
     *
     * @param array<string, mixed> $upload one entry of $_FILES
     *
     * @return array{ok: bool, file: string, error: string} error is an English message id for the screen
     */
    public function store(array $upload, string $code, int $minWidth = self::MIN_WIDTH): array
    {
        $fail = static function (string $error): array {
            return ['ok' => false, 'file' => '', 'error' => $error];
        };

        if ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $upload['tmp_name'])) {
            return $fail('The photo could not be received.');
        }

        $error = self::check((string) $upload['tmp_name'], (int) $upload['size'], $minWidth);

        if ($error !== '') {
            return $fail($error);
        }

        $info = getimagesize((string) $upload['tmp_name']);

        if (!is_dir(self::dir()) && !@mkdir(self::dir(), 0755, true)) {
            return $fail('The photo could not be stored.');
        }

        if (!is_file(self::dir() . 'index.php')) {
            @copy(_PS_IMG_DIR_ . 'index.php', self::dir() . 'index.php');
        }

        $file = preg_replace('/[^a-z0-9-]/', '', $code) . '-' . date('YmdHis') . '.' . self::TYPES[$info[2]];

        if (!move_uploaded_file((string) $upload['tmp_name'], self::dir() . $file)) {
            return $fail('The photo could not be stored.');
        }

        @chmod(self::dir() . $file, 0644);

        return ['ok' => true, 'file' => $file, 'error' => ''];
    }

    /**
     * What is wrong with a file as a univers photo, or '' — by its content,
     * never its name.
     */
    public static function check(string $path, int $size, int $minWidth = self::MIN_WIDTH): string
    {
        if ($size > self::MAX_BYTES) {
            return 'The photo is larger than 8 MB.';
        }

        $info = @getimagesize($path);

        if (!is_array($info) || !isset(self::TYPES[$info[2]])) {
            return 'The photo must be a JPEG, PNG or WebP image.';
        }

        if ((int) $info[0] < $minWidth) {
            return $minWidth >= self::MIN_WIDTH ? 'The photo must be at least 1000 pixels wide.' : 'The picture must be at least 600 pixels wide.';
        }

        return '';
    }

    public function remove(string $file): void
    {
        $path = self::path($file);

        if ($path !== '') {
            @unlink($path);
        }
    }
}
