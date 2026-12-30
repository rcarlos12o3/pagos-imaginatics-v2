<?php

return [

    /*
    | Cuentas donde pagan los clientes, según la moneda del servicio. Salen en la
    | imagen de la orden de pago y en el texto de WhatsApp: se cambian solo aquí.
    */
    'cuentas' => [
        'PEN' => [
            ['nombre' => 'BCP', 'numero' => '19393234096052', 'color' => '#002a8d', 'logos' => []],
            ['nombre' => 'INTERBANK', 'numero' => '5623108838683', 'color' => '#009739', 'logos' => []],
            ['nombre' => 'BBVA', 'numero' => '0011-0057-0294807188', 'color' => '#004481', 'logos' => []],
            ['nombre' => 'Yape / Plin', 'numero' => '989613295', 'color' => '#742284', 'logos' => ['/img/metodos/yape.png', '/img/metodos/plin.png']],
        ],
        'USD' => [
            ['nombre' => 'BCP dólares', 'numero' => '19393234114171', 'color' => '#002a8d', 'logos' => []],
            ['nombre' => 'CCI (otros bancos)', 'numero' => '00219319323411417114', 'color' => '#002a8d', 'logos' => []],
        ],
    ],

];
