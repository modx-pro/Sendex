<?php

$chunks = array();

$tmp = array(
    'tpl.Sendex.subscribe.auth'  => array(
        'file'        => 'subscribe.auth',
        'description' => '',
    ),
    'tpl.Sendex.subscribe.guest' => array(
        'file'        => 'subscribe.guest',
        'description' => '',
    ),
    'tpl.Sendex.unsubscribe'     => array(
        'file'        => 'unsubscribe',
        'description' => '',
    ),
    'tpl.Sendex.confirm'         => array(
        'file'        => 'confirm',
        'description' => '',
    ),
    'tpl.Sendex.activate'        => array(
        'file'        => 'activate',
        'description' => '',
    ),
);

foreach ($tmp as $k => $v) {
    /* @avr modChunk $chunk */
    $chunk = $modx->newObject('modChunk');
    $chunk->fromArray(array(
        'id'          => 0,
        'name'        => $k,
        'description' => @$v['description'],
        'snippet'     => file_get_contents($sources['source_core'] . '/elements/chunks/chunk.' . $v['file'] . '.tpl'),
        'static'      => BUILD_CHUNK_STATIC,
        'source'      => 1,
        'static_file' => 'core/components/' . PKG_NAME_LOWER . '/elements/chunks/chunk.' . $v['file'] . '.tpl',
    ), '', true, true);

    $chunks[] = $chunk;
}

unset($tmp);
return $chunks;
