<?php
use MiMFa\Library\Convert;
use MiMFa\Library\Struct;
use MiMFa\Module\Captcha;

/**
 * CAPTCHA Form Integration
 * Automatically injects CAPTCHA into targeted forms based on admin configuration
 */

// Hook into form rendering to add CAPTCHA
beforeUsing("aseq/model/module/Form.php", "Form", function() {
    // This runs before Form module is loaded
});

// Hook into form handling to validate CAPTCHA
afterUsing("aseq/model/module/Form.php", "Form", function() {
    // This runs after Form module is loaded
});

// Add CAPTCHA validation to form submission
\_::$Router->On("form")->Default(function($router) {
    // Check if current form needs CAPTCHA
    $formName = \_::$Address->UrlResource;
    if (!$formName) return;

    $form = table("Form")->SelectRow("*", ["Name=:name"], [":name" => $formName]);
    if (!$form) return;

    // Check if form matches any active CAPTCHA target
    $captchaConfig = getActiveCaptchaForForm($form);
    if (!$captchaConfig) return;

    // For GET requests, inject CAPTCHA into form
    if (\_::$Address->UrlMethod === "GET") {
        injectCaptchaIntoForm($captchaConfig);
    }
    // For POST requests, validate CAPTCHA
    elseif (\_::$Address->UrlMethod === "POST") {
        validateCaptchaForForm($captchaConfig);
    }
});

/**
 * Get active CAPTCHA configuration for a form
 * @param array $form Form data
 * @return array|null CAPTCHA configuration or null
 */
function getActiveCaptchaForForm($form)
{
    $targets = table("Captcha_Target")
        ->Select("t.*, c.*")
        ->Join("Captcha_Config c", "t.ConfigId=c.Id")
        ->Where("t.IsActive=1 AND t.Status=1 AND c.IsActive=1 AND c.Status=1")
        ->OrderBy("t.Priority DESC")
        ->Get();

    foreach ($targets as $target) {
        $match = false;
        switch ($target["TargetType"]) {
            case 'global':
                $match = true;
                break;
            case 'selector':
                $selector = $target["TargetValue"];
                if ($selector) {
                    // Check if form matches selector
                    // This is a simplified check - in practice you'd render the form and check
                    $formUrl = "/form/{$form["Name"]}";
                    // For now, we'll check if the form's template or content contains the selector
                    $match = stripos($form["Template"] ?? "", $selector) !== false ||
                             stripos($form["Content"] ?? "", $selector) !== false;
                }
                break;
            case 'url':
                $pattern = $target["TargetValue"];
                if ($pattern) {
                    $formUrl = "/form/{$form["Name"]}";
                    $match = fnmatch($pattern, $formUrl) ||
                             fnmatch($pattern, $form["Name"]) ||
                             fnmatch($pattern, $form["Title"] ?? "");
                }
                break;
        }

        if ($match) {
            return $target;
        }
    }

    return null;
}

/**
 * Inject CAPTCHA into form rendering
 * @param array $config CAPTCHA configuration
 */
function injectCaptchaIntoForm($config)
{
    // This will be called during form rendering
    // We store the config in a global for the form to pick up
    \_::$CaptchaConfig = $config;
}

/**
 * Validate CAPTCHA for form submission
 * @param array $config CAPTCHA configuration
 */
function validateCaptchaForForm($config)
{
    $data = receive();
    $sessionId = get($data, "captcha_session");
    $code = get($data, "captcha_code");

    if (!$sessionId || !$code) {
        deliverError("CAPTCHA code is required");
        return;
    }

    $session = table("Captcha_Session")->SelectRow("*", [
        "Id=:id AND ExpiresAt > NOW() AND IsUsed=0"
    ], [":id" => $sessionId]);

    if (!$session) {
        deliverError("CAPTCHA session expired or invalid");
        return;
    }

    if ($session["ConfigId"] != $config["ConfigId"]) {
        deliverError("Invalid CAPTCHA configuration");
        return;
    }

    $expectedCode = $session["Code"];
    $inputCode = strtoupper(trim($code));

    if ($inputCode !== $expectedCode) {
        deliverError("Invalid CAPTCHA code");
        return;
    }

    // Mark as used
    table("Captcha_Session")->Update([
        "IsUsed" => 1,
        "UsedAt" => date('Y-m-d H:i:s')
    ], ["Id=:id"], [":id" => $sessionId]);

    // Continue with form processing
    return true;
}

/**
 * Get CAPTCHA field HTML for form injection
 * @param array $config CAPTCHA configuration
 * @return string HTML for CAPTCHA field
 */
function getCaptchaFieldHtml($config)
{
    module("Captcha");
    $captcha = new Captcha($config["Name"]);

    return $captcha->GetInner();
}

// Hook to modify Form module's GetFields method to include CAPTCHA
if (class_exists('\MiMFa\Module\Form')) {
    $originalGetFields = [\MiMFa\Module\Form::class, 'GetFields'];

    // We'll use a different approach - hook into form rendering
    beforeUsing("aseq/model/module/Form.php", "GetFields", function() {
        // Check if we have a CAPTCHA config to inject
        if (isset(\_::$CaptchaConfig)) {
            $config = \_::$CaptchaConfig;
            module("Captcha");
            $captcha = new Captcha($config["Name"]);
            yield $captcha->GetInner();
        }
    });
}

// Periodic cleanup of expired CAPTCHA sessions
register_shutdown_function(function() {
    if (rand(1, 100) === 1) { // 1% chance on each request
        Captcha::CleanExpired();
    }
});