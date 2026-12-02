<?php
use MiMFa\Library\DataBase;
use MiMFa\Library\Struct;

/**
 * CAPTCHA Plugin Initialization
 * Sets up database tables, default configuration, admin menus, and routes
 */

// Load the Captcha plugin
plugin("Captcha");
\_::$Joint->Captcha = new MiMFa\Plugin\Captcha();

// Initialize CAPTCHA database tables
try {
    $db = \_::$Back->DataBase;

    // CAPTCHA Configurations table
    $db->Execute("
        CREATE TABLE IF NOT EXISTS Captcha_Config (
            Id INT AUTO_INCREMENT PRIMARY KEY,
            Name VARCHAR(255) NOT NULL,
            Title VARCHAR(255),
            Description TEXT,
            IsActive TINYINT(1) DEFAULT 1,
            AllowedChars TEXT COMMENT 'JSON array of allowed Unicode characters',
            CaptchaType VARCHAR(50) DEFAULT 'image' COMMENT 'image, math, text',
            Width INT DEFAULT 200,
            Height INT DEFAULT 80,
            FontSize INT DEFAULT 30,
            NoiseLevel INT DEFAULT 3 COMMENT '0-5',
            DistortionLevel INT DEFAULT 2 COMMENT '0-3',
            Length INT DEFAULT 5,
            ExpiryMinutes INT DEFAULT 10,
            BackgroundColor TEXT COMMENT 'JSON array of RGB values',
            TextColor TEXT COMMENT 'JSON array of RGB values',
            FontPath VARCHAR(500),
            CaseSensitive TINYINT(1) DEFAULT 0,
            CreateTime DATETIME DEFAULT CURRENT_TIMESTAMP,
            UpdateTime DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            Status TINYINT DEFAULT 1,
            UNIQUE KEY unique_name (Name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // CAPTCHA Target Forms table
    $db->Execute("
        CREATE TABLE IF NOT EXISTS Captcha_Target (
            Id INT AUTO_INCREMENT PRIMARY KEY,
            ConfigId INT NOT NULL,
            TargetType ENUM('selector', 'url', 'global') NOT NULL DEFAULT 'selector',
            TargetValue TEXT NOT NULL COMMENT 'CSS selector, URL pattern, or empty for global',
            Priority INT DEFAULT 0,
            IsActive TINYINT(1) DEFAULT 1,
            CreateTime DATETIME DEFAULT CURRENT_TIMESTAMP,
            UpdateTime DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            Status TINYINT DEFAULT 1,
            FOREIGN KEY (ConfigId) REFERENCES Captcha_Config(Id) ON DELETE CASCADE,
            INDEX idx_config_active (ConfigId, IsActive),
            INDEX idx_target_type (TargetType)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // CAPTCHA Sessions table (for storing generated CAPTCHAs)
    $db->Execute("
        CREATE TABLE IF NOT EXISTS Captcha_Session (
            Id VARCHAR(64) PRIMARY KEY,
            ConfigId INT NOT NULL,
            Code VARCHAR(255) NOT NULL,
            IpAddress VARCHAR(45),
            UserAgent TEXT,
            CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
            ExpiresAt DATETIME NOT NULL,
            IsUsed TINYINT(1) DEFAULT 0,
            UsedAt DATETIME NULL,
            FOREIGN KEY (ConfigId) REFERENCES Captcha_Config(Id) ON DELETE CASCADE,
            INDEX idx_expires (ExpiresAt),
            INDEX idx_ip_code (IpAddress, Code),
            INDEX idx_config (ConfigId)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Insert default CAPTCHA configuration if not exists
    $existing = $db->Table("Captcha_Config")->SelectRow("Id", ["Name=:name"], [":name" => "default"]);
    if (!$existing) {
        $db->Table("Captcha_Config")->Insert([
            "Name" => "default",
            "Title" => "Default CAPTCHA",
            "Description" => "Default image-based CAPTCHA configuration",
            "IsActive" => 1,
            "AllowedChars" => json_encode(range('A', 'Z')), // A-Z by default
            "CaptchaType" => "image",
            "Width" => 200,
            "Height" => 80,
            "FontSize" => 30,
            "NoiseLevel" => 3,
            "DistortionLevel" => 2,
            "Length" => 5,
            "ExpiryMinutes" => 10,
            "BackgroundColor" => json_encode([240, 240, 240]),
            "TextColor" => json_encode([0, 0, 0]),
            "FontPath" => null,
            "CaseSensitive" => 0,
            "Status" => 1
        ]);

        // Add default global target
        $configId = $db->Table("Captcha_Config")->Last("Id");
        $db->Table("Captcha_Target")->Insert([
            "ConfigId" => $configId,
            "TargetType" => "global",
            "TargetValue" => "",
            "Priority" => 0,
            "IsActive" => 1,
            "Status" => 1
        ]);
    }

} catch (\Exception $e) {
    report("CAPTCHA initialization error: " . $e->getMessage(), "error");
}

// Register CAPTCHA admin menu
if (isset(\_::$Front->AdminMenus["Administrator-Content"]["Items"])) {
    $menus = [
        "Administrator-Captcha" => [
            "Name" => \_::$Joint->Captcha->AdminTitle,
            "Access" => \_::$User->AdminAccess,
            "Path" => "/administrator/captcha/configs",
            "Description" => \_::$Joint->Captcha->AdminDescription,
            "Image" => \_::$Joint->Captcha->AdminImage,
            "Items" => [
                ["Name" => "CONFIGURATIONS", "Path" => "/administrator/captcha/configs", "Description" => "Manage CAPTCHA configurations", "Image" => "cog"],
                ["Name" => "TARGET FORMS", "Path" => "/administrator/captcha/targets", "Description" => "Manage which forms use CAPTCHA", "Image" => "target"],
            ]
        ]
    ];
    \_::$Front->AdminMenus["Administrator-Content"]["Items"] += $menus;
}

// Register CAPTCHA routes
run("route/captcha/administrator/configs");
run("route/captcha/administrator/targets");
run("route/captcha/administrator/test-target");
run("route/captcha/captcha");
run("route/captcha/integration");

// Periodic cleanup of expired CAPTCHA sessions
register_shutdown_function(function() {
    if (isset(\_::$Joint->Captcha)) {
        \_::$Joint->Captcha->maybeCleanExpired();
    }
});

// Note: We don't reset the router or add catch-all routes here
// to avoid interfering with other plugins and the main application routing.
// The captcha routes are registered explicitly above via run().