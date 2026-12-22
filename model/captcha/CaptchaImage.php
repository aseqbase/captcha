<?php
namespace MiMFa\Module\Captcha;

use MiMFa\Module\Captcha\Captcha;

/**
 * CAPTCHA Image Generator Component
 * Handles CAPTCHA image generation and validation endpoints
 *
 * @copyright All rights are reserved for MiMFa Development Group
 * @author Mohammad Fathi
 * @see https://aseqbase.ir, https://github.com/aseqbase/aseqbase
 */
class CaptchaImage
{
    /**
     * Handle CAPTCHA image request
     * @param string $sessionId The CAPTCHA session ID
     */
    public static function HandleImage($sessionId = null)
    {
        $sessionId = $sessionId ?? get(receiveGet(), "id");
        if (!is_string($sessionId) || preg_match('/\\A[a-f0-9]{64}\\z/i', $sessionId) !== 1) {
            responseStatus(400);
            return;
        }

        $session = table("Captcha_Session")->SelectRow("*", [
            "Id=:id AND ExpiresAt > NOW()"
        ], [":id" => $sessionId]);

        if (!$session) {
            responseStatus(404);
            return;
        }

        $config = table("Captcha_Config")->SelectRow("*", ["Id=:id AND IsActive=1 AND Status=1"], [":id" => $session["ConfigId"]]);
        if (!$config) {
            responseStatus(404);
            return;
        }

        // Generate and output image using the Captcha module logic
        self::OutputImage($session["Code"], $config);
    }

    /**
     * Output CAPTCHA image
     * @param string $code The CAPTCHA code
     * @param array $config Configuration array
     */
    private static function OutputImage($code, $config)
    {
        // Clamp database-backed values to the same safe ranges exposed by the admin UI.
        $width = max(100, min(500, (int)($config["Width"] ?? 200)));
        $height = max(50, min(200, (int)($config["Height"] ?? 80)));
        $fontSize = max(12, min(60, (int)($config["FontSize"] ?? 30)));
        $noiseLevel = max(0, min(5, (int)($config["NoiseLevel"] ?? 3)));
        $distortionLevel = max(0, min(3, (int)($config["DistortionLevel"] ?? 2)));

        $normalizeColor = static function ($value, $fallback) {
            $color = is_string($value) ? json_decode($value, true) : $value;
            if (!is_array($color) || count($color) !== 3) {
                return $fallback;
            }
            return array_map(static fn($channel) => max(0, min(255, (int)$channel)), array_values($color));
        };
        $bgColor = $normalizeColor($config["BackgroundColor"] ?? null, [240, 240, 240]);
        $textColor = $normalizeColor($config["TextColor"] ?? null, [0, 0, 0]);
        $fontPath = is_string($config["FontPath"] ?? null) ? $config["FontPath"] : null;

        $image = imagecreatetruecolor($width, $height);
        if (!$image) {
            responseStatus(500);
            return;
        }

        // Background
        $bg = imagecolorallocate($image, ...$bgColor);
        imagefill($image, 0, 0, $bg);

        // Add noise
        if ($noiseLevel > 0) {
            self::addNoise($image, $noiseLevel);
        }

        // Add distortion
        if ($distortionLevel > 0) {
            self::addDistortion($image, $distortionLevel, $width, $height);
        }

        // Draw text
        $text = imagecolorallocate($image, ...$textColor);
        $characters = preg_split('//u', $code, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) {
            $characters = str_split($code);
        }
        $charWidth = $width / max(1, count($characters));
        $x = 10;
        $y = $height / 2 + $fontSize / 3;

        for ($i = 0; $i < count($characters); $i++) {
            $char = $characters[$i];
            $angle = random_int(-15, 15);
            $charX = $x + $i * $charWidth + random_int(-3, 3);
            $charY = $y + random_int(-5, 5);

            // Try to use a TTF font if available
            if ($fontPath && file_exists($fontPath) && function_exists("imagettftext")) {
                imagettftext($image, $fontSize, $angle, $charX, $charY, $text, $fontPath, $char);
            } else {
                imagestring($image, 5, $charX, $charY - $fontSize/2, $char, $text);
            }
        }

        // Add more noise on top
        if ($noiseLevel > 2) {
            self::addNoise($image, $noiseLevel, true);
        }

        header('Content-Type: image/png');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        imagepng($image);
        imagedestroy($image);
    }

    /**
     * Add noise to image
     */
    private static function addNoise($image, $level, $onTop = false)
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $noiseCount = $width * $height / 150 * $level;

        for ($i = 0; $i < $noiseCount; $i++) {
            $x = random_int(0, $width - 1);
            $y = random_int(0, $height - 1);
            $color = imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255));
            imagesetpixel($image, $x, $y, $color);
        }

        // Add random lines
        $lineCount = $level;
        for ($i = 0; $i < $lineCount; $i++) {
            $x1 = random_int(0, $width - 1);
            $y1 = random_int(0, $height - 1);
            $x2 = random_int(0, $width - 1);
            $y2 = random_int(0, $height - 1);
            $color = imagecolorallocate($image, random_int(100, 200), random_int(100, 200), random_int(100, 200));
            imageline($image, $x1, $y1, $x2, $y2, $color);
        }
    }

    /**
     * Add distortion to image
     */
    private static function addDistortion($image, $level, $width, $height)
    {
        for ($i = 0; $i < $level; $i++) {
            $x1 = random_int(0, $width);
            $y1 = random_int(0, $height);
            $x2 = random_int(0, $width);
            $y2 = random_int(0, $height);
            $color = imagecolorallocate($image, random_int(150, 220), random_int(150, 220), random_int(150, 220));
            imageellipse($image, $x1, $y1, random_int(20, 80), random_int(20, 80), $color);
        }
    }

    /**
     * Validate CAPTCHA from form submission
     * @param array $data Form data
     * @return bool
     */
    public static function Validate($data = null)
    {
        // Delegate to the main Captcha module to avoid duplication
        return Captcha::ValidateFromPost($data);
    }

    /**
     * Clean expired sessions
     */
    public static function CleanExpired()
    {
        Captcha::CleanExpired();
    }
}