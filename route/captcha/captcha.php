<?php
use MiMFa\Library\Convert;
use MiMFa\Library\Struct;
use MiMFa\Module\Captcha\CaptchaImage;
use MiMFa\Module\Captcha\Captcha;

/**
 * CAPTCHA Public Routes
 * Handles CAPTCHA image generation and refresh
 */

// CAPTCHA Image endpoint
\_::$Router->On("captcha/image/{id}")->Get(function() {
    $sessionId = \_::$Address->UrlResource;
    CaptchaImage::HandleImage($sessionId);
});

// CAPTCHA Refresh endpoint (AJAX)
\_::$Router->On("captcha/refresh")->Post(function() {
    module("Captcha");
    $sessionName = \_::$Joint->Captcha->SessionName ?? "captcha_session";
    $data = receive();
    $sessionId = get($data, $sessionName);
    $configName = \_::$Joint->Captcha->DefaultConfigName ?? "default";

    if (is_string($sessionId) && $sessionId !== "") {
        // Preserve the configuration used by the current challenge.
        $session = table("Captcha_Session")->SelectRow("ConfigId", [
            "Id=:id AND IsUsed=0 AND ExpiresAt > NOW()"
        ], [":id" => $sessionId]);

        if ($session && !empty($session["ConfigId"])) {
            $config = table("Captcha_Config")->SelectRow("Name", [
                "Id=:id AND IsActive=1 AND Status=1"
            ], [":id" => $session["ConfigId"]]);
            if (!empty($config["Name"])) {
                $configName = $config["Name"];
            }
        }

        // Invalidate the previous challenge before issuing a replacement.
        table("Captcha_Session")->Update(["IsUsed" => 1], ["Id=:id AND IsUsed=0"], [":id" => $sessionId]);
    }

    $captcha = new Captcha($configName);
    $captcha->SessionName = $sessionName;
    deliverJson(["session" => $captcha->SessionId, "image" => $captcha->getImageUrl()]);
});

// CAPTCHA Validation endpoint (for AJAX forms)
\_::$Router->On("captcha/validate")->Post(function() {
    $data = receive();
    $valid = CaptchaImage::Validate($data);

    if ($valid) {
        deliverJson(["valid" => true, "message" => "CAPTCHA validated successfully"]);
    } else {
        responseStatus(400);
        deliverJson(["valid" => false, "message" => "Invalid CAPTCHA code"]);
    }
});

// Test CAPTCHA page (only in debug mode)
if ((\_::$Front->DebugMode ?? false) || (\_::$Back->DebugMode ?? false)) {
    \_::$Router->On("captcha/test")->Get(function() {
        module("Captcha");
        $captcha = new Captcha(\_::$Joint->Captcha->DefaultConfigName);

        view(\_::$Front->DefaultViewName, [
            "WindowTitle" => "CAPTCHA Test",
            "Content" => function() use ($captcha) {
                yield Struct::Heading1("CAPTCHA Test");
                yield Struct::Paragraph("Test the CAPTCHA integration below:");
                yield $captcha->Handle();
                yield Struct::Form(
                    Struct::HiddenInput("captcha_session", $captcha->SessionId) .
                    Struct::Input("captcha_code", null, ["placeholder" => "Enter CAPTCHA code", "class" => "form-control mb-2"]) .
                    Struct::SubmitButton("Validate", "Validate", ["class" => "btn btn-primary"]),
                    "/captcha/validate",
                    ["method" => "POST"]
                );
            }
        ]);
    });

    // CAPTCHA Demo page
    \_::$Router->On("captcha/demo")->Get(function() {
        module("Captcha");
        $captcha = new Captcha(\_::$Joint->Captcha->DefaultConfigName);

        view(\_::$Front->DefaultViewName, [
            "WindowTitle" => "CAPTCHA Demo",
            "Content" => function() use ($captcha) {
                yield Struct::Heading1("CAPTCHA Demo");
                yield Struct::Paragraph("This demonstrates the CAPTCHA plugin with different configurations.");

                // Default CAPTCHA
                yield Struct::Heading2("Default CAPTCHA");
                yield $captcha->Handle();

                // Custom CAPTCHA with different config
                yield Struct::Heading2("Custom CAPTCHA (Numbers Only)");
                $customCaptcha = new Captcha("default", range(0, 9));
                yield $customCaptcha->Handle();

                // Custom CAPTCHA with Unicode
                yield Struct::Heading2("Custom CAPTCHA (Unicode)");
                $arabicPersianChars = preg_split('//u', 'ءأإآابتثجحخدذرزسشصضطظعغفقكلمنهويةىپچژگک', -1, PREG_SPLIT_NO_EMPTY);
                $unicodeChars = array_merge(range('A', 'Z'), $arabicPersianChars ?: [], range('0', '9'));
                $unicodeCaptcha = new Captcha("default", $unicodeChars);
                yield $unicodeCaptcha->Handle();
            }
        ]);
    });
}