<?php
use MiMFa\Library\Convert;
use MiMFa\Library\Struct;
use MiMFa\Module\Table;

$data = $data ?? [];
$routeHandler = function ($data) {
    module("Table");
    $module = new Table(table("Captcha_Config"));
    $module->KeyColumns = ["Name", "Title"];
    $module->IncludeColumns = ["Id", "Name", "Title", "Description", "IsActive", "CaptchaType", "Width", "Height", "Length", "ExpiryMinutes", "NoiseLevel", "DistortionLevel", "Status", "CreateTime", "UpdateTime"];
    $module->ExcludeColumns = ["Id"];
    $module->SelectCondition = "ORDER BY UpdateTime DESC";
    $module->PrependControls = fn($v, $row) => [
        Struct::Icon("cog", "/administrator/captcha/targets?ConfigId=$v", ["tooltip" => "Manage Targets"]),
        Struct::Icon("eye", "/captcha/image/$v", ["tooltip" => "Preview CAPTCHA", "target" => "blank"]),
        Struct::Icon("list-alt", "/administrator/captcha/targets?ConfigId=$v", ["tooltip" => "Manage Target Forms"])
    ];
    $module->RemoveRequestHandler = fn($id) => \_::$Back->DataBase->if()->Table("Captcha_Target")->Delete("ConfigId=:Id", [":Id" => $id])->then()->Table("Captcha_Session")->Delete("ConfigId=:Id", [":Id" => $id])?null:null;
    $module->Controlable = $module->Updatable = true;
    $module->ViewAccess = false;
    $module->UpdateAccess = \_::$User->AdminAccess;
    $module->CellsValues = [
        "Name" => fn($v, $k, $r) => Struct::Link("\${{$v}}", "/administrator/captcha/targets?ConfigId={$r["Id"]}"),
        "Title" => fn($v, $k, $r) => Struct::Link($v, "/captcha/image/{$r["Id"]}", ["target" => "blank"]),
        "IsActive" => fn($v) => Struct::Span($v ? "Active" : "Inactive", ["class" => $v ? "text-success" : "text-danger"]),
        "Status" => fn($v) => Struct::Span($v > 0 ? "Published" : ($v < 0 ? "Unpublished" : "Drafted")),
        "CreateTime" => fn($v) => Convert::ToShownDateTimeString($v),
        "UpdateTime" => fn($v) => Convert::ToShownDateTimeString($v)
    ];
    $module->CellsTypes = [
        "Id" => "number",
        "Name" => "text",
        "Title" => "text",
        "Description" => "texts",
        "IsActive" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "Switch";
            $std->Value = isEmpty($v) ? 1 : $v;
            return $std;
        },
        "CaptchaType" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "Select";
            $std->Value = $v ?? \_::$Joint->Captcha->DefaultType;
            $std->Options = ["image" => "Image CAPTCHA", "math" => "Math CAPTCHA", "text" => "Text CAPTCHA"];
            return $std;
        },
        "Width" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "number";
            $std->Value = $v ?? \_::$Joint->Captcha->DefaultWidth;
            $std->Attributes = ["min" => 100, "max" => 500];
            return $std;
        },
        "Height" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "number";
            $std->Value = $v ?? \_::$Joint->Captcha->DefaultHeight;
            $std->Attributes = ["min" => 50, "max" => 200];
            return $std;
        },
        "FontSize" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "number";
            $std->Value = $v ?? \_::$Joint->Captcha->DefaultFontSize;
            $std->Attributes = ["min" => 12, "max" => 60];
            return $std;
        },
        "Length" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "number";
            $std->Value = $v ?? \_::$Joint->Captcha->DefaultLength;
            $std->Attributes = ["min" => 3, "max" => 10];
            return $std;
        },
        "ExpiryMinutes" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "number";
            $std->Value = $v ?? \_::$Joint->Captcha->DefaultExpiryMinutes;
            $std->Attributes = ["min" => 1, "max" => 60];
            return $std;
        },
        "NoiseLevel" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "Select";
            $std->Value = $v ?? \_::$Joint->Captcha->DefaultNoiseLevel;
            $std->Options = [0 => "None", 1 => "Low", 2 => "Medium-Low", 3 => "Medium", 4 => "High", 5 => "Very High"];
            return $std;
        },
        "DistortionLevel" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "Select";
            $std->Value = $v ?? \_::$Joint->Captcha->DefaultDistortionLevel;
            $std->Options = [0 => "None", 1 => "Low", 2 => "Medium", 3 => "High"];
            return $std;
        },
        "AllowedChars" => "json",
        "BackgroundColor" => "json",
        "TextColor" => "json",
        "FontPath" => "text",
        "CaseSensitive" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "Switch";
            $std->Value = isEmpty($v) ? 0 : $v;
            return $std;
        },
        "Status" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "Select";
            $std->Value = isEmpty($v) ? 1 : $v;
            $std->Options = [-1 => "Unpublished", 0 => "Drafted", 1 => "Published"];
            return $std;
        },
        "Access" => function () {
            $std = new stdClass();
            $std->Type = "number";
            $std->Attributes = ["min" => \_::$User->BanAccess, "max" => \_::$User->SuperAccess];
            return $std;
        },
        "UpdateTime" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = \_::$User->HasAccess(\_::$User->SuperAccess) ? "calendar" : "hidden";
            $std->Value = Convert::ToDateTimeString();
            return $std;
        },
        "CreateTime" => function ($t, $v) {
            return \_::$User->HasAccess(\_::$User->SuperAccess) ? "calendar" : (isValid($v) ? "hidden" : false);
        },
        "MetaData" => "json"
    ];
    pod($module, $data);
    return $module->ToString();
};

(new Router())->if(\_::$User->HasAccess(\_::$User->AdminAccess))
    ->Get(function () use ($routeHandler) {
        (\_::$Front->AdminView)($routeHandler, [
            "Image" => \_::$Joint->Captcha->AdminImage,
            "Title" => "'" . \_::$Joint->Captcha->AdminTitle . "' 'Configurations'",
            "Description" => \_::$Joint->Captcha->AdminDescription
        ]);
    })
    ->Default(fn() => response($routeHandler($data)))
    ->Handle();