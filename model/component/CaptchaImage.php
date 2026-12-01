<?php
namespace MiMFa\Component;

use MiMFa\Library\Convert;
use MiMFa\Library\Storage;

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
        $sessionId = $sessionId ?? receiveGet("id");
        if (!$sessionId) {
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

        $config = table("Captcha_Config")->SelectRow("*", ["Id=:id"], [":id" => $session["ConfigId"]]);
        if (!$config) {
            responseStatus(404);
            return;
        }

        // Generate and output image
        self::OutputImage($session["Code"], $config);
    }

    /**
     * Output CAPTCHA image
     * @param string $code The CAPTCHA code
     * @param array $config Configuration array
     */
    private static function OutputImage($code, $config)
    {
        $width = $config["Width"] ?? 200;
        $height = $config["Height"] ?? 80;
        $fontSize = $config["FontSize"] ?? 30;
        $noiseLevel = $config["NoiseLevel"] ?? 3;
        $distortionLevel = $config["DistortionLevel"] ?? 2;
        $bgColor = [240, 240, 240];
        $textColor = [0, 0, 0];

        $image = imagecreatetruecolor($width, $height);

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
        $charWidth = $width / max(1, strlen($code));
        $x = 10;
        $y = $height / 2 + $fontSize / 3;

        for ($i = 0; $i < strlen($code); $i++) {
            $char = $code[$i];
            $angle = random_int(-15, 15);
            $charX = $x + $i * $charWidth + random_int(-3, 3);
            $charY = $y + random_int(-5, 5);

            // Try to use a TTF font if available
            $fontPath = __DIR__ . "/../../../aseq/asset/fonts/DejaVuSans.ttf";
            if (file_exists($fontPath)) {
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
            $x1 = random_int(0, $width);
            $y1 = random_int(0, $height);
            $x2 = random_int(0, $width);
            $y2 = random_int(0, $height);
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
        $data = $data ?? receive();
        $sessionId = get($data, "captcha_session");
        $code = get($data, "captcha_code");

        if (!$sessionId || !$code) {
            return false;
        }

        $session = table("Captcha_Session")->SelectRow("*", [
            "Id=:id AND ExpiresAt > NOW() AND IsUsed=0"
        ], [":id" => $sessionId]);

        if (!$session) {
            return false;
        }

        $expectedCode = $session["Code"];
        $inputCode = strtoupper(trim($code));

        if ($inputCode !== $expectedCode) {
            return false;
        }

        // Mark as used
        table("Captcha_Session")->Update([
            "IsUsed" => 1,
            "UsedAt" => date('Y-m-d H:i:s')
        ], ["Id=:id"], [":id" => $sessionId]);

        return true;
    }

    /**
     * Clean expired sessions
     */
    public static function CleanExpired()
    {
        table("Captcha_Session")->Delete("ExpiresAt < NOW()");
    }
}

// Register routes for CAPTCHA image
if (isset(\_::$Router)) {
    \_::$Router->On("captcha/image/{id}")->Get(function() {
        \MiMFa\Component\CaptchaImage::HandleImage(\_::$Address->UrlResource);
    });

    \_::$Router->On("captcha/refresh")->Post(function() {
        $sessionId = popReceived("captcha_session", null, "POST");
        if ($sessionId) {
            // Invalidate old session
            table("Captcha_Session")->Update(["IsUsed" => 1], ["Id=:id"], [":id" => $sessionId]);
        }
        // Generate new CAPTCHA
        module("Captcha");
        $captcha = new \MiMFa\Module\Captcha();
        deliverJson(["session" => $captcha->SessionId, "image" => $captcha->getImageUrl()]);
    });
}