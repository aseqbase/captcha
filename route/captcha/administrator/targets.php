<?php
use MiMFa\Library\Convert;
use MiMFa\Library\Struct;
use MiMFa\Module\Table;

$data = $data ?? [];
$configId = receiveGet("ConfigId") ?? get($data, "ConfigId");
$config = $configId ? table("Captcha_Config")->SelectRow("*", ["Id=:id"], [":id" => $configId]) : null;

$routeHandler = function ($data) use ($configId, $config) {
    module("Table");
    $module = new Table(table("Captcha_Target"));
    $module->KeyColumns = ["TargetType", "TargetValue"];
    $module->IncludeColumns = ["Id", "ConfigId", "TargetType", "TargetValue", "Priority", "IsActive", "Status", "CreateTime", "UpdateTime"];
    $module->ExcludeColumns = ["Id", "ConfigId"];

    if ($configId) {
        $module->SelectCondition = "ConfigId=:ConfigId ORDER BY Priority DESC";
        $module->SelectParameters = [":ConfigId" => $configId];
    } else {
        $module->SelectCondition = "ORDER BY Priority DESC";
    }

    $module->PrependControls = fn($v, $row) => [
        Struct::Icon("eye", "/administrator/captcha/test-target?Id=$v", ["tooltip" => "Test Target", "target" => "blank"])
    ];

    $module->RemoveRequestHandler = fn($id) => null; // Don't allow delete via table, use custom handler
    $module->Controlable = $module->Updatable = true;
    $module->ViewAccess = false;
    $module->UpdateAccess = \_::$User->AdminAccess;

    $targetTypes = [
        'selector' => 'CSS Selector',
        'url' => 'Page URL Pattern',
        'global' => 'Entire Website'
    ];

    $module->CellsValues = [
        "ConfigId" => fn($v) => $config ? Struct::Span($config["Title"]) : Struct::Link($v, "/administrator/captcha/targets?ConfigId=$v"),
        "TargetType" => fn($v) => Struct::Span($targetTypes[$v] ?? $v, ["class" => "badge bg-info"]),
        "TargetValue" => fn($v) => Struct::Code($v ?: "(Global - All Forms)"),
        "IsActive" => fn($v) => Struct::Span($v ? "Active" : "Inactive", ["class" => $v ? "text-success" : "text-danger"]),
        "Status" => fn($v) => Struct::Span($v > 0 ? "Published" : ($v < 0 ? "Unpublished" : "Drafted")),
        "CreateTime" => fn($v) => Convert::ToShownDateTimeString($v),
        "UpdateTime" => fn($v) => Convert::ToShownDateTimeString($v)
    ];

    $module->CellsTypes = [
        "Id" => "number",
        "ConfigId" => function ($t, $v) use ($configId) {
            $std = new stdClass();
            $std->Title = "Configuration";
            $std->Value = $v ?: $configId;
            if ($configId) {
                $std->Type = "Hidden";
            } else {
                $std->Type = "Select";
                $std->Options = table("Captcha_Config")->SelectPairs("Id", "Title", "Status=1");
            }
            return $std;
        },
        "TargetType" => function ($t, $v) use ($targetTypes) {
            $std = new stdClass();
            $std->Type = "Select";
            $std->Value = $v ?? "selector";
            $std->Options = $targetTypes;
            return $std;
        },
        "TargetValue" => function ($t, $v) use ($configId) {
            $std = new stdClass();
            $std->Type = "text";
            $std->Placeholder = "CSS selector (e.g. .contact-form), URL pattern (e.g. /contact/*), or empty for global";
            if (($v ?? '') === '' || ($configId && ($config['TargetType'] ?? '') === 'global')) {
                $std->Attributes = ["readonly" => true];
                $std->Placeholder = "Global - Applies to all forms";
            }
            return $std;
        },
        "Priority" => "int",
        "IsActive" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "Switch";
            $std->Value = isEmpty($v) ? 1 : $v;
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
    ->Get(function () use ($routeHandler, $config) {
        $title = $config ? "'{$config["Title"]}' 'Target Forms'" : "'" . \_::$Joint->Captcha->AdminTitle . "' 'Target Forms'";
        $desc = $config ? "Manage which forms use the '{$config["Title"]}' CAPTCHA" : "Manage CAPTCHA target forms across all configurations";

        (\_::$Front->AdminView)($routeHandler, [
            "ConfigId" => $configId,
            "Image" => "target",
            "Title" => $title,
            "Description" => $desc
        ]);
    })
    ->Default(fn() => response($routeHandler($data)))
    ->Handle();