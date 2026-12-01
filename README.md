# CAPTCHA Plugin for aseqbase

Integrate an image generator CAPTCHA acceptor with the following features into each selected form on an aseqbase website:

## Features

* **Target Forms Configuration**: Indicate target forms for CAPTCHA codes through admin panel using:
  - CSS selectors
  - Page address/URL patterns
  - Entire website (global)
* **Unicode Character Support**: Configure accepted Unicode characters for CAPTCHAs through admin panel
* **Activation Control**: Activate or deactivate CAPTCHAs through admin panel
* **Multiple CAPTCHA Types**: Image-based, Math-based, and Text-based CAPTCHAs
* **Customizable Appearance**: Width, height, font size, noise level, distortion level
* **Session Management**: Automatic CAPTCHA session handling with expiry
* **AJAX Refresh**: Refresh CAPTCHA without page reload
* **Admin Panel**: Full management interface for configurations and targets

## Installation

### Option 1: Composer Create Project
```bash
composer create-project aseqbase/captcha
```

### Option 2: Composer Require
```bash
composer require aseqbase/captcha
cd vendor/aseqbase/captcha
composer dev:install
```

### Option 3: Manual Installation
1. Copy the `~captcha` directory to your aseqbase project
2. Run the initialization script to create database tables
3. Configure the plugin through the admin panel

## Requirements

* PHP 8.1+
* aseqbase 1.0+
* GD extension (for image generation)
* MySQL/MariaDB database

## Database Tables

The plugin creates three tables:
1. `Captcha_Config` - CAPTCHA configurations
2. `Captcha_Target` - Target form mappings
3. `Captcha_Session` - Active CAPTCHA sessions

## Admin Panel

Access the CAPTCHA admin panel at `/administrator/captcha/configs`

### Configurations
Manage CAPTCHA configurations:
- **Name**: Unique identifier
- **Title**: Display name
- **Description**: Configuration description
- **Active**: Enable/disable this configuration
- **CAPTCHA Type**: Image, Math, or Text
- **Dimensions**: Width and height of CAPTCHA image
- **Font Size**: Text size in the CAPTCHA
- **Length**: Number of characters
- **Expiry**: Minutes before CAPTCHA expires
- **Noise Level**: Visual noise (0-5)
- **Distortion Level**: Text distortion (0-3)
- **Allowed Characters**: JSON array of Unicode characters

### Target Forms
Define which forms use CAPTCHA:
- **Configuration**: Which CAPTCHA config to use
- **Target Type**: 
  - `selector` - CSS selector (e.g., `.contact-form`, `#login-form`)
  - `url` - URL pattern (e.g., `/contact/*`, `/login`)
  - `global` - Entire website (all forms)
- **Target Value**: The selector, URL pattern, or empty for global
- **Priority**: Higher priority targets take precedence
- **Active**: Enable/disable this target

## Usage

### Automatic Integration
The plugin automatically injects CAPTCHA into targeted forms based on admin configuration. No code changes required.

### Manual Integration
To manually add CAPTCHA to a form:

```php
module("Captcha");
$captcha = new \MiMFa\Module\Captcha("default"); // Configuration name
$captcha->AllowedChars = range('A', 'Z'); // Custom characters
echo $captcha->Handle();
```

### Validation
Validate CAPTCHA in form handlers:

```php
// In your form handler
if (!\MiMFa\Module\Captcha::ValidateFromPost()) {
    deliverError("Invalid CAPTCHA code");
    return;
}
// Continue with form processing
```

### AJAX Validation
```javascript
// Refresh CAPTCHA
$('#captcha-refresh').click(function() {
    var img = $('#captcha-img');
    var src = img.attr('src').split('?')[0];
    img.attr('src', src + '?' + Date.now());
});

// Validate via AJAX
$.post('/captcha/validate', {
    captcha_session: $('#captcha_session').val(),
    captcha_code: $('#captcha_code').val()
}, function(response) {
    if (response.valid) {
        // Success
    } else {
        // Show error
    }
});
```

## API Endpoints

| Endpoint | Method | Description |
|----------|--------|-------------|
| `/captcha/image/{sessionId}` | GET | Get CAPTCHA image |
| `/captcha/refresh` | POST | Generate new CAPTCHA |
| `/captcha/validate` | POST | Validate CAPTCHA code |
| `/captcha/test` | GET | Test page |
| `/captcha/demo` | GET | Demo page |

## Configuration Options

### Captcha Module Properties
```php
$captcha = new \MiMFa\Module\Captcha($configName, $allowedChars);
$captcha->InputName = "captcha_code";      // Input field name
$captcha->RefreshLabel = "Refresh";         // Refresh button label
$captcha->RefreshIcon = "rotate-right";     // Refresh icon
$captcha->AllowRefresh = true;              // Show refresh button
$captcha->ShowLabel = true;                 // Show label
$captcha->Label = "CAPTCHA Code";           // Label text
$captcha->Placeholder = "Enter code";       // Input placeholder
$captcha->Required = true;                  // Required field
$captcha->CaseSensitive = false;            // Case sensitive validation
```

### Image Generation Options
```php
$captcha->Width = 200;          // Image width
$captcha->Height = 80;          // Image height
$captcha->FontSize = 30;        // Font size
$captcha->FontPath = null;      // TTF font path (optional)
$captcha->BackgroundColor = [240, 240, 240];  // RGB background
$captcha->TextColor = [0, 0, 0];              // RGB text color
$captcha->NoiseLevel = 3;       // Noise level (0-5)
$captcha->DistortionLevel = 2;  // Distortion level (0-3)
$captcha->Length = 5;           // Code length
$captcha->ExpiryMinutes = 10;   // Session expiry
```

## Unicode Character Support

The plugin supports full Unicode character sets. Configure allowed characters in the admin panel as a JSON array:

```json
["A", "B", "C", "أ", "ب", "ج", "0", "1", "2", "α", "β", "γ"]
```

Or programmatically:

```php
// Arabic + Latin + Numbers
$chars = array_merge(range('أ', 'ي'), range('A', 'Z'), range('0', '9'));

// Chinese characters
$chars = ['中', '文', '验', '证', '码', '测', '试'];

// Emoji CAPTCHA (fun!)
$chars = ['😀', '😃', '😄', '😁', '😆', '😅', '😂', '🤣', '😊', '😇'];
```

## Extending the Plugin

### Custom CAPTCHA Types
Create a new module extending the base Captcha class:

```php
namespace MiMFa\Module;

class MathCaptcha extends Captcha
{
    public function generateCode()
    {
        $a = random_int(1, 20);
        $b = random_int(1, 20);
        $this->Code = "{$a} + {$b}";
        return (string)($a + $b);
    }
    
    public function getImage()
    {
        // Render math equation as image
        parent::getImage();
    }
}
```

### Custom Validation
Override the validate method:

```php
class CustomCaptcha extends Captcha
{
    public function validate($inputCode, $sessionId = null)
    {
        // Custom validation logic
        return parent::validate($inputCode, $sessionId);
    }
}
```

## Security Considerations

1. **Session Expiry**: CAPTCHAs expire after configured minutes (default 10)
2. **One-time Use**: Each CAPTCHA can only be used once
3. **Rate Limiting**: Consider implementing rate limiting on validation endpoint
4. **HTTPS**: Always use HTTPS in production
5. **Clean Expired Sessions**: Automatic cleanup runs periodically

## Troubleshooting

### CAPTCHA Not Showing
1. Check GD extension is installed: `php -m | grep gd`
2. Verify database tables created correctly
3. Check admin panel for active configuration
4. Verify target form matches configuration

### Validation Failing
1. Check session hasn't expired
2. Verify case sensitivity setting
3. Check for whitespace in input
4. Ensure CAPTCHA session ID is being passed

### Image Not Generating
1. Check PHP error logs
2. Verify write permissions on temp directory
3. Check memory limit for large images

## License

MIT License - see LICENSE file for details.

## Support

- Documentation: https://github.com/aseqbase/captcha/wiki
- Issues: https://github.com/aseqbase/captcha/issues
- Website: https://aseqbase.ir

## Changelog

### 1.0.0
- Initial release
- Image-based CAPTCHA with GD
- Admin panel for configurations and targets
- CSS selector, URL pattern, and global targeting
- Unicode character support
- AJAX refresh and validation
- Automatic form integration