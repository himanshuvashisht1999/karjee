<?php
/**
 * Roboflow settings for Germination Check camera counting.
 *
 * Copy this file to roboflow.php in the same folder and fill it in. roboflow.php is in .gitignore (it holds the
 * secret API key) and is read only by the server: the key never goes to the phone.
 * While 'enabled' is false (or roboflow.php is missing) the app counts with the green colour rule.
 *
 * Two ways to count:
 *  'seedling_workflow' (default, NO training): a Roboflow Workflow with a ready-made model (e.g. SAM 3) finds every
 *        "seedling" in the straightened tray photo. A cavity with a seedling = germinated, without = failed.
 *  'cavity_model': a model trained on our own trays that answers "germinated" / "empty" per cavity (needs training).
 */
return [
    'enabled'  => false,

    // Roboflow > Settings > API Keys > "Private API Key"
    'api_key'  => '',

    'mode'     => 'seedling_workflow',

    // ---- mode 'seedling_workflow' ----
    // From the Workflow's "Deploy" screen: https://serverless.roboflow.com/<workspace>/workflows/<workflow_id>
    'workspace'   => '',
    'workflow_id' => '',
    // Extra inputs the Workflow asks for besides the image, e.g. ['classes' => 'seedling'] or ['prompt' => 'seedling'].
    // Leave empty when the prompt is set inside the Workflow itself.
    'workflow_inputs' => [],
    // Name of the image input in the Workflow (usually "image")
    'image_input' => 'image',
    // Seedlings found with less confidence than this (0-1) are ignored
    'seedling_min_conf' => 0.30,

    // ---- mode 'cavity_model' ----
    'model'    => '',
    'version'  => 1,
    'germinated_classes' => ['germinated'],
    'empty_classes'      => ['empty', 'failed'],
    'min_confidence'     => 20,     // 0-100, asked from the API

    // ---- both ----
    'api_base'     => 'https://serverless.roboflow.com',
    // Below this confidence (0-1) a cavity is shown yellow "?" (unsure)
    'unsure_below' => 0.50,
    // true = every yellow cavity must be checked before saving; false = result is shown and saved directly
    'require_check' => false,
    // Seconds to wait for Roboflow before falling back to the colour rule
    'timeout'      => 30,
];
