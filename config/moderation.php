<?php

$models = json_decode(file_get_contents(base_path('tools/vision_tagger/models.json')), true, flags: JSON_THROW_ON_ERROR);
$model = env('MODERATION_MODEL', 'notsosafety-small');

return [
    'model' => $model,
    'revision' => $models[$model]['revision'],
    'labels' => $models[$model]['labels'],
    // Only these classes block publication. All other scores are retained.
    'thresholds' => $model === 'swiftformer-s' ? ['nsfw' => 0.50] : [
        'nudity/genitalia_male' => 0.9293023347854614,
        'nudity/genitalia_female' => 0.9382292032241821,
        'nudity/anus' => 0.9188433289527893,
        'nudity/breasts' => 0.9421703815460205,
        'sexual/act' => 0.9449541568756104,
        'sexual/semen' => 0.9313592910766602,
        'sexual/extreme_fetish' => 0.8114640712738037,
        'animal/sex_act' => 0.9337806701660156,
    ],
];
