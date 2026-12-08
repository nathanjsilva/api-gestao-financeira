<?php

/*
|--------------------------------------------------------------------------
| Filas desativadas
|--------------------------------------------------------------------------
|
| A aplicacao nao usa filas: toda operacao e processada imediatamente, na
| propria requisicao. O driver "sync" e fixo para que nenhuma variavel de
| ambiente reative o processamento assincrono, e falhas nao sao gravadas.
|
*/

return [

    'default' => 'sync',

    'connections' => [
        'sync' => [
            'driver' => 'sync',
        ],
    ],

    'failed' => [
        'driver' => 'null',
    ],

];
