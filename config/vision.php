<?php

return [
    'enabled' => env('VISION_TAGGER_ENABLED', false),
    'url' => env('VISION_TAGGER_URL', 'http://127.0.0.1:8010/tag'),
    'model_version' => (string) env('VISION_TAGGER_MODEL_VERSION', 'v1').'-taxonomy2',
    'timeout_seconds' => (int) env('VISION_TAGGER_TIMEOUT', 10),
    'max_tags' => (int) env('VISION_TAGGER_MAX_TAGS', 8),
];
