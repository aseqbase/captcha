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
    if (is_string($sessionId) && $sessionId !== "") {
        // Invalidate the previous challenge before issuing a replacement.
        table("Captcha_Session")->Update(["IsUsed" => 1], ["Id=:id AND IsUsed=0"], [":id" => $sessionId]);
    }

    $captcha = new Captcha(\_::$Joint->Captcha->DefaultConfigName);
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
                $unicodeChars = array_merge(range('A', 'Z'), range('أ', 'ي'), range('0', '9'));
                $unicodeCaptcha = new Captcha("default", $unicodeChars);
                yield $unicodeCaptcha->Handle();
            }
        ]);
    });
}