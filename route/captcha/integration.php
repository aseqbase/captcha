<?php
use MiMFa\Module\Captcha\Captcha;

/**
 * CAPTCHA Form Integration
 * Provides helper functions for integrating CAPTCHA into forms
 *
 * To use in your form templates or controllers:
 *
 * 1. In your form GET handler, check if form needs CAPTCHA and inject:
 *    $captchaConfig = \_::$Joint->Captcha->getConfigForForm($form);
 *    if ($captchaConfig) {
 *        $captcha = new Captcha($captchaConfig["Name"]);
 *        // Add $captcha->GetInner() to your form fields
 *    }
 *
 * 2. In your form POST handler, validate CAPTCHA:
 *    $captchaConfig = \_::$Joint->Captcha->getConfigForForm($form);
 *    if ($captchaConfig) {
 *        if (!Captcha::ValidateFromPost()) {
 *            // Handle validation error
 *        }
 *    }
 */

// Helper function to check if a form needs CAPTCHA
function captchaFormNeedsCaptcha($formName)
{
    $form = table("Form")->SelectRow("*", ["Name=:name"], [":name" => $formName]);
    if (!$form) return null;

    return \_::$Joint->Captcha->getConfigForForm($form);
}

// Helper function to get CAPTCHA HTML for a form
function captchaGetFormField($formName)
{
    $config = captchaFormNeedsCaptcha($formName);
    if (!$config) return "";

    module("Captcha");
    $captcha = new Captcha($config["Name"]);
    $captcha->InputName = \_::$Joint->Captcha->InputName ?? $captcha->InputName;
    $captcha->SessionName = \_::$Joint->Captcha->SessionName ?? $captcha->SessionName;
    return $captcha->GetInner();
}

// Helper function to validate CAPTCHA for a form
function captchaValidateForm($formName, $data = null)
{
    $config = captchaFormNeedsCaptcha($formName);
    if (!$config) return true; // No CAPTCHA required

    $data = $data ?? receive();
    return Captcha::ValidateFromPost(
        $data,
        \_::$Joint->Captcha->InputName ?? "captcha_code",
        \_::$Joint->Captcha->SessionName ?? "captcha_session"
    );
}

// Periodic cleanup of expired CAPTCHA sessions
// This is registered once in initialize.php, not here to avoid duplication
// register_shutdown_function(function() {
//     \_::$Joint->Captcha->maybeCleanExpired();
// });