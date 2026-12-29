<?php
namespace MiMFa\Module\Captcha;

use MiMFa\Library\Struct;
use MiMFa\Module\Module;
use Override;

/**
 * CAPTCHA Module - Image generator CAPTCHA acceptor
 * Integrates CAPTCHA validation into selected forms on aseqbase website
 *
 * @copyright All rights are reserved for MiMFa Development Group
 * @author Mohammad Fathi
 * @see https://aseqbase.ir, https://github.com/aseqbase/aseqbase
 * @link https://github.com/aseqbase/aseqbase/wiki/Modules#captcha See the Documentation
 */
class Captcha extends Module
{
    public $ConfigId = null;
    public $ConfigName = "default";
    public $SessionId = null;
    public $Code = null;
    public $InputName = "captcha_code";
    public $SessionName = "captcha_session";
    public $RefreshLabel = "Refresh";
    public $RefreshIcon = "rotate-right";
    public $Class = "captcha-container";
    public $ImageClass = "captcha-image";
    public $InputClass = "captcha-input";
    public $AllowRefresh = true;
    public $ShowLabel = true;
    public $Label = "CAPTCHA Code";
    public $Placeholder = "Enter the code above";
    public $Required = true;
    public $ErrorMessage = "Invalid CAPTCHA code";
    public $CaseSensitive = false;
    public $AutoValidate = true;

    // Image generation properties
    public $Width = 200;
    public $Height = 80;
    public $FontSize = 30;
    public $FontPath = null;
    public $BackgroundColor = [240, 240, 240];
    public $TextColor = [0, 0, 0];
    public $NoiseLevel = 3;
    public $DistortionLevel = 2;
    public $Length = 5;
    public $AllowedChars = [];
    public $ExpiryMinutes = 10;
    private $HasCustomAllowedChars = false;

    /**
     * Create the CAPTCHA module
     * @param string|null $configName Configuration name to use
     * @param array|null $allowedChars Allowed Unicode characters
     */
    public function __construct($configName = null, $allowedChars = null)
    {
        parent::__construct();
        $this->ConfigName = $configName ?? $this->ConfigName;
        $this->HasCustomAllowedChars = is_array($allowedChars) && count($allowedChars) > 0;
        $this->AllowedChars = $allowedChars ?? $this->AllowedChars;
        $this->loadConfig();
        $this->generateSession();
    }

    /**
     * Load configuration from database
     */
    public function loadConfig()
    {
        $config = table("Captcha_Config")->SelectRow("*", ["Name=:name AND IsActive=1 AND Status=1"], [":name" => $this->ConfigName]);
        if ($config) {
            $this->ConfigId = $config["Id"];
            $this->Width = max(100, min(500, (int)($config["Width"] ?? $this->Width)));
            $this->Height = max(50, min(200, (int)($config["Height"] ?? $this->Height)));
            $this->FontSize = max(12, min(60, (int)($config["FontSize"] ?? $this->FontSize)));
            $this->NoiseLevel = max(0, min(5, (int)($config["NoiseLevel"] ?? $this->NoiseLevel)));
            $this->DistortionLevel = max(0, min(3, (int)($config["DistortionLevel"] ?? $this->DistortionLevel)));
            $this->Length = max(1, min(32, (int)($config["Length"] ?? $this->Length)));
            $this->ExpiryMinutes = max(1, min(1440, (int)($config["ExpiryMinutes"] ?? $this->ExpiryMinutes)));
            $configuredChars = json_decode($config["AllowedChars"] ?? "[]", true);
            if (!$this->HasCustomAllowedChars && is_array($configuredChars) && !empty($configuredChars)) {
                $this->AllowedChars = $configuredChars;
            }
            if (empty($this->AllowedChars)) {
                $this->AllowedChars = range('A', 'Z');
            }
            // Load and normalize RGB colors if stored.
            $this->BackgroundColor = self::NormalizeColor(json_decode($config["BackgroundColor"] ?? "[]", true), $this->BackgroundColor);
            $this->TextColor = self::NormalizeColor(json_decode($config["TextColor"] ?? "[]", true), $this->TextColor);
            $this->FontPath = $config["FontPath"] ?? $this->FontPath;
            $this->CaseSensitive = (bool)($config["CaseSensitive"] ?? $this->CaseSensitive);
        }
    }

    /**
     * Generate a new CAPTCHA session
     */
    public function generateSession()
    {
        $this->SessionId = bin2hex(random_bytes(32));
        $this->Code = $this->generateCode();

        $expiryMinutes = max(1, min(1440, (int)$this->ExpiryMinutes));
        $expiresAt = date('Y-m-d H:i:s', strtotime("+{$expiryMinutes} minutes"));
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';

        table("Captcha_Session")->Insert([
            "Id" => $this->SessionId,
            "ConfigId" => $this->ConfigId,
            "Code" => self::NormalizeCode($this->Code, $this->CaseSensitive),
            "IpAddress" => $ip,
            "UserAgent" => $ua,
            "ExpiresAt" => $expiresAt
        ]);

        return $this->SessionId;
    }

    /**
     * Generate random CAPTCHA code
     */
    public function generateCode()
    {
        $chars = is_array($this->AllowedChars) ? $this->AllowedChars : [];
        $chars = array_values(array_filter(array_map('strval', $chars), static fn($char) => $char !== ''));
        if (empty($chars)) {
            $chars = array_merge(range('A', 'Z'), range('0', '9'));
        }

        // Bound configuration values so malformed database settings cannot create
        // unbounded work or unexpectedly large CAPTCHA values.
        $length = max(1, min(32, (int)$this->Length));
        $code = '';
        $maxIndex = count($chars) - 1;
        for ($i = 0; $i < $length; $i++) {
            $code .= $chars[random_int(0, $maxIndex)];
        }
        return $code;
    }

    /**
     * Get CAPTCHA image URL
     */
    public function getImageUrl()
    {
        return "/captcha/image/{$this->SessionId}";
    }

    /**
     * Validate CAPTCHA code
     * @param string $inputCode The user input code
     * @param string|null $sessionId The session ID (optional, uses current if not provided)
     * @return bool True if valid, false otherwise
     */
    public function validate($inputCode, $sessionId = null)
    {
        $sessionId = $sessionId ?? get(popReceived($this->SessionName, "POST"), $this->SessionName) ?? $this->SessionId;
        if (!is_string($sessionId) || preg_match('/\\A[a-f0-9]{64}\\z/i', $sessionId) !== 1 || !is_string($inputCode)) {
            return false;
        }

        $session = table("Captcha_Session")->SelectRow("*", [
            "Id=:id AND ExpiresAt > NOW() AND IsUsed=0"
        ], [":id" => $sessionId]);

        if (!$session) {
            return false;
        }

        $expectedCode = $session["Code"];
        $caseSensitive = $this->CaseSensitive;
        if (!empty($session["ConfigId"])) {
            $config = table("Captcha_Config")->SelectRow("CaseSensitive", ["Id=:id AND IsActive=1 AND Status=1"], [":id" => $session["ConfigId"]]);
            if (!$config) {
                return false;
            }
            $caseSensitive = (bool)($config["CaseSensitive"] ?? false);
        }
        $inputCode = self::NormalizeCode($inputCode, $caseSensitive);

        if ($inputCode !== $expectedCode) {
            return false;
        }

        // Atomically consume the challenge. A conditional UPDATE prevents
        // concurrent requests from successfully validating the same session.
        return self::ConsumeSession($sessionId);
    }

    /**
     * Get CAPTCHA image as binary data
     */
    public function getImage()
    {
        if (!$this->Code) {
            $this->generateSession();
        }

        $image = imagecreatetruecolor($this->Width, $this->Height);

        // Background
        $bgColor = imagecolorallocate($image, ...$this->BackgroundColor);
        imagefill($image, 0, 0, $bgColor);

        // Add noise
        if ($this->NoiseLevel > 0) {
            $this->addNoise($image);
        }

        // Add distortion lines
        if ($this->DistortionLevel > 0) {
            $this->addDistortion($image);
        }

        // Draw text
        $textColor = imagecolorallocate($image, ...$this->TextColor);
        $fontSize = $this->FontSize;
        $charWidth = $this->Width / max(1, $this->Length);
        $x = 10;
        $y = $this->Height / 2 + $fontSize / 3;

        $characters = preg_split('//u', $this->Code, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) {
            $characters = str_split($this->Code);
        }
        for ($i = 0; $i < count($characters); $i++) {
            $char = $characters[$i];
            $angle = random_int(-15, 15);
            $charX = $x + $i * $charWidth + random_int(-3, 3);
            $charY = $y + random_int(-5, 5);

            if ($this->FontPath && file_exists($this->FontPath) && function_exists("imagettftext")) {
                imagettftext($image, $fontSize, $angle, $charX, $charY, $textColor, $this->FontPath, $char);
            } else {
                imagestring($image, 5, $charX, $charY - $fontSize/2, $char, $textColor);
            }
        }

        // Add more noise on top
        if ($this->NoiseLevel > 2) {
            $this->addNoise($image, true);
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
    private function addNoise($image, $onTop = false)
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $noiseCount = $width * $height / 150 * $this->NoiseLevel;

        for ($i = 0; $i < $noiseCount; $i++) {
            $x = random_int(0, $width - 1);
            $y = random_int(0, $height - 1);
            $color = imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255));
            imagesetpixel($image, $x, $y, $color);
        }

        // Add random lines
        $lineCount = $this->NoiseLevel;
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
    private function addDistortion($image)
    {
        $width = imagesx($image);
        $height = imagesy($image);

        for ($i = 0; $i < $this->DistortionLevel; $i++) {
            $x1 = random_int(0, $width);
            $y1 = random_int(0, $height);
            $x2 = random_int(0, $width);
            $y2 = random_int(0, $height);
            $color = imagecolorallocate($image, random_int(150, 220), random_int(150, 220), random_int(150, 220));
            imageellipse($image, $x1, $y1, random_int(20, 80), random_int(20, 80), $color);
        }
    }

    #[Override]
    public function GetInner()
    {
        if (!$this->Code) {
            $this->generateSession();
        }

        $hiddenInput = Struct::HiddenInput($this->SessionName, $this->SessionId);
        $imageUrl = $this->getImageUrl();
        $mainClass = $this->MainClass ?? "captcha-" . substr($this->SessionId, 0, 8);

        $content = [];

        if ($this->ShowLabel) {
            $content[] = Struct::Label($this->Label, ["for" => $this->InputName, "class" => "captcha-label"]);
        }

        $content[] = Struct::Division([
            Struct::Image($imageUrl, "CAPTCHA", ["class" => $this->ImageClass, "id" => "captcha-img-{$mainClass}"]),
            $this->AllowRefresh ? Struct::Button(
                Struct::Icon($this->RefreshIcon),
                "javascript:void(0)",
                [
                    "class" => "btn btn-sm btn-outline-secondary captcha-refresh",
                    "title" => $this->RefreshLabel
                ]
            ) : ""
        ], ["class" => "captcha-image-wrapper"]);

        $content[] = Struct::Input($this->InputName, null, [
            "class" => $this->InputClass . " form-control",
            "placeholder" => $this->Placeholder,
            "required" => $this->Required,
            "autocomplete" => "off",
            "autocapitalize" => "off",
            "spellcheck" => "false"
        ]);

        $content[] = $hiddenInput;

        return Struct::Division($content, ["class" => $this->Class, "id" => $mainClass]);
    }

    /**
     * Get validation script for client-side
     */
    public function GetScript()
    {
        $sessionName = json_encode($this->SessionName);
        return Struct::Script("
            if (!window.__aseqbaseCaptchaRefreshBound) {
                window.__aseqbaseCaptchaRefreshBound = true;
                document.addEventListener('click', async function(event) {
                    const button = event.target.closest('.captcha-refresh');
                if (!button) return;

                const wrapper = button.closest('.captcha-image-wrapper');
                const container = wrapper ? wrapper.parentElement : null;
                if (!container) return;

                const image = wrapper.querySelector('img');
                const sessionName = {$sessionName};
                const sessionInput = Array.from(container.querySelectorAll('input')).find(input => input.name === sessionName);
                if (!image || !sessionInput) return;

                button.disabled = true;
                try {
                    const body = new URLSearchParams();
                    body.set({$sessionName}, sessionInput.value);
                    const response = await fetch('/captcha/refresh', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
                        body: body.toString()
                    });
                    const result = await response.json();
                    if (!response.ok || !result.session || !result.image) {
                        throw new Error('Unable to refresh CAPTCHA');
                    }
                    sessionInput.value = result.session;
                    image.src = result.image + (result.image.includes('?') ? '&' : '?') + Date.now();
                } catch (error) {
                    console.error(error);
                    } finally {
                        button.disabled = false;
                    }
                });
            }
        ");
    }

    /**
     * Static method to validate CAPTCHA from form submission
     * @param array $data Form data
     * @return bool
     */
    public static function ValidateFromPost($data = null, $inputName = "captcha_code", $sessionName = "captcha_session")
    {
        $data = $data ?? receive();
        $sessionId = get($data, $sessionName);
        $code = get($data, $inputName);

        if (!is_string($sessionId) || preg_match('/\\A[a-f0-9]{64}\\z/i', $sessionId) !== 1 || !is_string($code) || trim($code) === "") {
            return false;
        }

        $session = table("Captcha_Session")->SelectRow("*", [
            "Id=:id AND ExpiresAt > NOW() AND IsUsed=0"
        ], [":id" => $sessionId]);

        if (!$session) {
            return false;
        }

        $expectedCode = $session["Code"];
        $config = table("Captcha_Config")->SelectRow("CaseSensitive", ["Id=:id AND IsActive=1 AND Status=1"], [":id" => $session["ConfigId"]]);
        if (!$config) {
            return false;
        }
        $caseSensitive = (bool)($config["CaseSensitive"] ?? false);
        $inputCode = self::NormalizeCode($code, $caseSensitive);

        if ($inputCode !== $expectedCode) {
            return false;
        }

        // Atomically consume the challenge. A conditional UPDATE prevents
        // concurrent requests from successfully validating the same session.
        return self::ConsumeSession($sessionId);
    }

    /**
     * Invalidate an existing, unexpired CAPTCHA session during refresh.
     */
    public static function InvalidateSession($sessionId): bool
    {
        if (!is_string($sessionId) || preg_match('/\\A[a-f0-9]{64}\\z/i', $sessionId) !== 1) {
            return false;
        }
        return self::ConsumeSession($sessionId);
    }

    /**
     * Atomically mark a CAPTCHA session as used.
     *
     * The affected-row count is checked so only the request that changes
     * IsUsed from 0 to 1 can validate the session successfully.
     */
    private static function ConsumeSession(string $sessionId): bool
    {
        $table = table("Captcha_Session");
        $params = [
            "IsUsed" => 1,
            "UsedAt" => date('Y-m-d H:i:s'),
            ":id" => $sessionId
        ];
        $condition = ["Id=:id AND ExpiresAt > NOW() AND IsUsed=0"];
        $query = $table->UpdateQuery($condition, $params);
        $database = $table->GetDatabase();
        $statement = $database->Execute($query, $params, $executed);

        return $executed && is_object($statement)
            && method_exists($statement, "rowCount")
            && $statement->rowCount() === 1;
    }

    /**
     * Normalize an RGB color triplet to valid GD channel values.
     */
    private static function NormalizeColor($color, $fallback)
    {
        if (!is_array($color) || count($color) !== 3) {
            return $fallback;
        }
        return array_map(static fn($channel) => max(0, min(255, (int)$channel)), array_values($color));
    }

    /**
     * Normalize CAPTCHA input consistently with the session's case-sensitivity setting.
     */
    private static function NormalizeCode($code, $caseSensitive)
    {
        $code = trim($code);
        if ($caseSensitive) {
            return $code;
        }
        return function_exists("mb_strtoupper") ? mb_strtoupper($code, "UTF-8") : strtoupper($code);
    }

    /**
     * Clean expired sessions
     */
    public static function CleanExpired()
    {
        table("Captcha_Session")->Delete("ExpiresAt < NOW()");
    }
}