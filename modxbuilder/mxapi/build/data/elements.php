<?php
/**
 * Элементы пакета. Сборка берёт их отсюда, а не из базы стенда; по этому же списку check.archive.php сверяет архив.
 * file — путь от core/components/mxapi/elements/. Новый элемент добавляется сюда и в resolver.uninstall.php.
 */
return [
    'modPlugin' => [
        'mxApiUserClients' => [
            'file' => 'plugins/plugin.mxapiuserclients.php',
            'description' => 'Вкладка mxApi на странице правки пользователя: клиенты интеграции.',
            'events' => ['OnManagerPageBeforeRender'],
        ],
    ],
];
