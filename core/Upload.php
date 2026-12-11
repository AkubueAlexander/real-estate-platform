<?php

declare(strict_types=1);

final class Upload
{
    /**
     * Securely store an uploaded file. Returns relative path on success, throws on failure.
     * $category is one of: properties, profiles, documents, verification
     */
    public static function store(array $file, string $category, array $allowedMime, int $maxBytes): string
    {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload failed.');
        }
        if ($file['size'] > $maxBytes) {
            throw new RuntimeException('File exceeds maximum allowed size.');
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Invalid upload.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);

        if (!in_array($mime, $allowedMime, true)) {
            throw new RuntimeException('File type not allowed.');
        }

        $ext = self::extensionForMime($mime);
        $safeCategory = preg_replace('/[^a-z_]/', '', $category);
        $dir = __DIR__ . '/../uploads/' . $safeCategory;
        if (!is_dir($dir)) mkdir($dir, 0755, true);

        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $destination = $dir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new RuntimeException('Could not save uploaded file.');
        }
        @chmod($destination, 0644);

        return 'uploads/' . $safeCategory . '/' . $filename;
    }

    private static function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            default => 'bin',
        };
    }

    /** Basic server-side image resize/compress using GD, returns success. */
    public static function resizeImage(string $absPath, int $maxWidth = 1920, int $quality = 82): bool
    {
        [$width, $height, $type] = @getimagesize($absPath) ?: [0, 0, 0];
        if (!$width || $width <= $maxWidth) return true;

        $src = match ($type) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($absPath),
            IMAGETYPE_PNG => imagecreatefrompng($absPath),
            IMAGETYPE_WEBP => imagecreatefromwebp($absPath),
            default => null,
        };
        if (!$src) return false;

        $newHeight = (int)round($height * ($maxWidth / $width));
        $dst = imagecreatetruecolor($maxWidth, $newHeight);
        if ($type === IMAGETYPE_PNG) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $maxWidth, $newHeight, $width, $height);

        $ok = match ($type) {
            IMAGETYPE_JPEG => imagejpeg($dst, $absPath, $quality),
            IMAGETYPE_PNG => imagepng($dst, $absPath, 8),
            IMAGETYPE_WEBP => imagewebp($dst, $absPath, $quality),
            default => false,
        };
        return $ok;
    }


    public static function watermarkImage(string $absPath, string $posterName, string $siteName = 'ESTATEXCHANGE'): bool
    {
        $fontPath = __DIR__ . '/../assets/fonts/DejaVuSans-Bold.ttf';
        if (!is_file($fontPath)) {
            error_log('Watermark skipped: font file missing at ' . $fontPath);
            return false;
        }
        if (!function_exists('imagettftext')) {
            error_log('Watermark skipped: GD FreeType support unavailable.');
            return false;
        }

        [$width, $height, $type] = @getimagesize($absPath) ?: [0, 0, 0];
        if (!$width || !$height) return false;

        $img = match ($type) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($absPath),
            IMAGETYPE_PNG  => imagecreatefrompng($absPath),
            IMAGETYPE_WEBP => imagecreatefromwebp($absPath),
            default => null,
        };
        if (!$img) return false;

        imagealphablending($img, true);
        imagesavealpha($img, true);

        // Drop any trailing " · <date/time>" so old-style "Name · 2026-08-18 14:54:23"
        // values still work but render clean, no date.
        $name = trim(preg_split('/\s*·\s*/', $posterName)[0]);

        $lines = [
            'POSTED ON',
            mb_strtoupper($siteName),
            mb_strtoupper($name),
        ];

        $padding = 24; // horizontal safety margin so text never touches the edges

        // Start from a sensible size, then shrink until every line fits inside
        // the image width. This is what keeps it "clean" on any photo dimensions.
        $fontSize = max(12, (int) round($width / 22));
        do {
            $maxLineWidth = 0;
            foreach ($lines as $line) {
                $box = imagettfbbox($fontSize, 0, $fontPath, $line);
                $maxLineWidth = max($maxLineWidth, abs($box[4] - $box[0]));
            }
            if ($maxLineWidth <= $width - ($padding * 2) || $fontSize <= 10) {
                break;
            }
            $fontSize--;
        } while (true);

        $lineGap = (int) round($fontSize * 1.3);

        // GD alpha runs 0 (opaque) -> 127 (fully transparent).
        // ~35% opaque white text, faint dark shadow so it still reads on light backgrounds.
        $textColor   = imagecolorallocatealpha($img, 255, 255, 255, 82);
        $shadowColor = imagecolorallocatealpha($img, 0, 0, 0, 100);

        $totalBlockHeight = ($lineGap * (count($lines) - 1)) + $fontSize;
        $startY = (int) round(($height - $totalBlockHeight) / 2) + $fontSize;

        foreach ($lines as $i => $line) {
            $box = imagettfbbox($fontSize, 0, $fontPath, $line);
            $textWidth = abs($box[4] - $box[0]);
            $x = (int) round(($width - $textWidth) / 2);
            $y = $startY + ($i * $lineGap);

            imagettftext($img, $fontSize, 0, $x + 2, $y + 2, $shadowColor, $fontPath, $line);
            imagettftext($img, $fontSize, 0, $x, $y, $textColor, $fontPath, $line);
        }

        $ok = match ($type) {
            IMAGETYPE_JPEG => imagejpeg($img, $absPath, 90),
            IMAGETYPE_PNG  => imagepng($img, $absPath, 8),
            IMAGETYPE_WEBP => imagewebp($img, $absPath, 90),
            default => false,
        };
        return $ok;
    }
}
