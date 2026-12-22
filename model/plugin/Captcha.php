<?php
namespace MiMFa\Plugin;

use MiMFa\Library\Convert;
use MiMFa\Library\Struct;

/**
 * CAPTCHA Plugin
 * Main plugin class for CAPTCHA functionality
 *
 * @copyright All rights are reserved for MiMFa Development Group
 * @author Mohammad Fathi
 * @see https://aseqbase.ir, https://github.com/aseqbase/aseqbase
 */
class Captcha // extends \MiMFa\Library\PluginBase
{
    /**
     * @field text
     */
    public $Title = "CAPTCHA";
    /**
     * @field texts
     */
    public $Description = "Image generator CAPTCHA acceptor with admin panel";
    /**
     * @field path
     */
    public $Image = "shield-check";
    /**
     * @field text
     */
    public $AdminTitle = "CAPTCHA";
    /**
     * @field texts
     */
    public $AdminDescription = "Manage CAPTCHA configurations and targets";
    /**
     * @field path
     */
    public $AdminImage = "cog";

    /**
     * Default CAPTCHA configuration name
     * @field text
     */
    public $DefaultConfigName = "default";

    /**
     * CAPTCHA URL path
     * @field text
     */
    public $UrlPath = "/captcha";
    /**
     * @field text
     */
    public $RootUrlPath = "/captcha/";

    /**
     * Enable CAPTCHA globally
     * @field bool
     */
    public $Enabled = true;

    /**
     * Default CAPTCHA type (image, math, text)
     * @field select
     * @options image
     */
    public $DefaultType = "image";

    /**
     * Default CAPTCHA width
     * @field int
     * @options min:100, max:500
     */
    public $DefaultWidth = 200;
    /**
     * Default CAPTCHA height
     * @field int
     * @options min:50, max:200
     */
    public $DefaultHeight = 80;
    /**
     * Default font size
     * @field int
     * @options min:12, max:60
     */
    public $DefaultFontSize = 30;
    /**
     * Default noise level (0-5)
     * @field int
     * @options min:0, max:5
     */
    public $DefaultNoiseLevel = 3;
    /**
     * Default distortion level (0-3)
     * @field int
     * @options min:0, max:3
     */
    public $DefaultDistortionLevel = 2;
    /**
     * Default code length
     * @field int
     * @options min:3, max:10
     */
    public $DefaultLength = 5;
    /**
     * Default expiry in minutes
     * @field int
     * @options min:1, max:60
     */
    public $DefaultExpiryMinutes = 10;

    /**
     * Default allowed characters
     * @field json
     */
    public $DefaultAllowedChars = null;

    /**
     * Case sensitive validation
     * @field bool
     */
    public $CaseSensitive = false;

    /**
     * Auto-validate on form submission
     * @field bool
     */
    public $AutoValidate = true;

    /**
     * Show CAPTCHA label
     * @field bool
     */
    public $ShowLabel = true;
    /**
     * Label text
     * @field text
     */
    public $Label = "CAPTCHA Code";
    /**
     * Input placeholder
     * @field text
     */
    public $Placeholder = "Enter the code above";

    /**
     * Allow CAPTCHA refresh
     * @field bool
     */
    public $AllowRefresh = true;
    /**
     * Refresh button label
     * @field text
     */
    public $RefreshLabel = "Refresh";
    /**
     * Refresh button icon
     * @field text
     */
    public $RefreshIcon = "rotate-right";

    /**
     * Input field name
     * @field text
     */
    public $InputName = "captcha_code";
    /**
     * Session field name
     * @field text
     */
    public $SessionName = "captcha_session";

    /**
     * CSS class for container
     * @field text
     */
    public $Class = "captcha-container";
    /**
     * CSS class for image
     * @field text
     */
    public $ImageClass = "captcha-image";
    /**
     * CSS class for input
     * @field text
     */
    public $InputClass = "captcha-input";

    /**
     * Required field
     * @field bool
     */
    public $Required = true;
    /**
     * Error message
     * @field text
     */
    public $ErrorMessage = "Invalid CAPTCHA code";

    /**
     * TTF font path (optional)
     * @field text
     */
    public $FontPath = null;
    /**
     * Background color RGB
     * @field json
     */
    public $BackgroundColor = [240, 240, 240];
    /**
     * Text color RGB
     * @field json
     */
    public $TextColor = [0, 0, 0];

    /**
     * Clean expired sessions probability (1 in N requests)
     * @field int
     * @options min:1, max:1000
     */
    public $CleanupProbability = 100;

    /**
     * Get active CAPTCHA configuration from database
     * @param string $name Configuration name
     * @return array|null
     */
    public function getConfig($name = null)
    {
        $name = $name ?? $this->DefaultConfigName;
        return table("Captcha_Config")->SelectRow("*", ["Name=:name AND IsActive=1 AND Status=1"], [":name" => $name]);
    }

    /**
     * Get all active CAPTCHA configurations
     * @return array
     */
    public function getAllConfigs()
    {
        return table("Captcha_Config")->Select("*", ["IsActive=1 AND Status=1"], "ORDER BY UpdateTime DESC");
    }

    /**
     * Get active targets for a configuration
     * @param int $configId
     * @return array
     */
    public function getTargets($configId)
    {
        return table("Captcha_Target")
            ->Select("*", ["ConfigId=:id AND IsActive=1 AND Status=1"], [":id" => $configId], "ORDER BY Priority DESC");
    }

    /**
     * Find matching CAPTCHA config for a form
     * @param array $form Form data
     * @return array|null
     */
    public function getConfigForForm($form)
    {
        if (!$this->Enabled || !is_array($form)) {
            return null;
        }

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
                        // This is a simplified check - in practice you might want to parse the form template
                        $formContent = $form["Content"] ?? "";
                        $formTemplate = $form["Template"] ?? "";
                        $match = stripos($formContent, $selector) !== false ||
                                 stripos($formTemplate, $selector) !== false;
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
     * Validate CAPTCHA from form submission
     * Delegates to the module's static method to avoid duplication
     * @param array $data Form data
     * @return bool
     */
    public static function Validate($data = null)
    {
        // Use the module's validation to avoid code duplication
        return \MiMFa\Module\Captcha\Captcha::ValidateFromPost($data);
    }

    /**
     * Clean expired CAPTCHA sessions
     */
    public function cleanExpired()
    {
        table("Captcha_Session")->Delete("ExpiresAt < NOW()");
    }

    /**
     * Periodic cleanup based on probability
     */
    public function maybeCleanExpired()
    {
        $probability = max(1, min(100000, (int)$this->CleanupProbability));
        if (random_int(1, $probability) === 1) {
            $this->cleanExpired();
        }
    }
}