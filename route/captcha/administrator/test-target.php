<?php
use MiMFa\Library\Struct;
use MiMFa\Library\Convert;

$id = receiveGet("Id");
$target = $id ? table("Captcha_Target")->SelectRow("*", ["Id=:id"], [":id" => $id]) : null;

if (!$target) {
    route(404);
}

$config = table("Captcha_Config")->SelectRow("*", ["Id=:id"], [":id" => $target["ConfigId"]]);

$data = $data ?? [];
$routeHandler = function ($data) use ($target, $config) {
    module("Table");
    $module = new Table(table("Form"));
    $module->KeyColumns = ["Name", "Title"];
    $module->IncludeColumns = ["Id", "Name", "Title", "Status", "UpdateTime"];
    $module->ExcludeColumns = ["Id"];
    $module->SelectCondition = "ORDER BY UpdateTime DESC";
    $module->Controlable = false;
    $module->Updatable = false;
    $module->ViewAccess = false;

    // Filter forms based on target type
    $forms = [];
    $allForms = table("Form")->Select("*", ["Status=1"]);

    foreach ($allForms as $form) {
        $match = false;
        switch ($target["TargetType"]) {
            case 'global':
                $match = true;
                break;
            case 'selector':
                $selector = $target["TargetValue"];
                if ($selector) {
                    // Check if form matches selector (simplified check)
                    $formHtml = route("/form/{$form["Name"]}", print: false);
                    if ($formHtml && stripos($formHtml, $selector) !== false) {
                        $match = true;
                    }
                }
                break;
            case 'url':
                $pattern = $target["TargetValue"];
                if ($pattern) {
                    $formUrl = "/form/{$form["Name"]}";
                    if (fnmatch($pattern, $formUrl) || fnmatch($pattern, $form["Name"])) {
                        $match = true;
                    }
                }
                break;
        }

        if ($match) {
            $forms[] = $form;
        }
    }

    // Create a temporary array-based table for display
    $module->DataSource = $forms;
    $module->CellsValues = [
        "Name" => fn($v, $k, $r) => Struct::Link("\${{$v}}", "/form/{$r["Name"]}", ["target" => "blank"]),
        "Title" => fn($v) => $v,
        "Status" => fn($v) => Struct::Span($v > 0 ? "Published" : ($v < 0 ? "Unpublished" : "Drafted")),
        "UpdateTime" => fn($v) => Convert::ToShownDateTimeString($v)
    ];
    $module->CellsTypes = [
        "Id" => "number",
        "Name" => "text",
        "Title" => "text",
        "Status" => function ($t, $v) {
            $std = new stdClass();
            $std->Type = "Select";
            $std->Value = isEmpty($v) ? 1 : $v;
            $std->Options = [-1 => "Unpublished", 0 => "Drafted", 1 => "Published"];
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
        }
    ];

    pod($module, $data);

    $output = Struct::Heading4("Target: {$target["TargetType"]} = " . ($target["TargetValue"] ?: "Global"));
    $output .= Struct::Paragraph("Configuration: {$config["Title"]} ({$config["CaptchaType"]})");
    $output .= $module->ToString();

    return $output;
};

(new Router())->if(\_::$User->HasAccess(\_::$User->AdminAccess))
    ->Get(function () use ($routeHandler, $target, $config) {
        (\_::$Front->AdminView)($routeHandler, [
            "Image" => "search",
            "Title" => "'Test' 'CAPTCHA' 'Target'",
            "Description" => "Forms matching the target: {$target["TargetType"]} = " . ($target["TargetValue"] ?: "Global")
        ]);
    })
    ->Default(fn() => response($routeHandler($data)))
    ->Handle();