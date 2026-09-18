<?php

declare(strict_types=1);

return [
    'rates' => [
        'title' => 'Kur beslemesi',
        'help' => 'Yayımlanan kurlar her gün çekilir ve yayımlandıkları kaynak ve tarihle saklanır. Aynı gün ve kaynak için sizin elle girdiğiniz kur yine üstün gelir.',
        'off' => 'Tanımlı kur beslemesi yok, kurlar elle giriliyor. Açmak için EXCHANGE_RATE_FEED değerini ayarlayın.',
        'on' => 'Günlük kurlar :provider kaynağından çekiliyor.',
        'date' => 'Şu tarihin kurlarını çek',
        'sync' => 'Şimdi çek',
        'synced' => ':date için :count kur saklandı.',
        'items' => ':count kur',
    ],
    'outcomes' => [
        'succeeded' => 'Çekildi',
        'empty' => 'Yayım yok',
        'failed' => 'Başarısız',
        'skipped' => 'Tanımlı değil',
    ],
    'errors' => [
        'not_configured' => 'Bunun için tanımlı sağlayıcı yok (:detail).',
        'transport' => 'Sağlayıcıya ulaşılamadı: :detail',
        'unreadable' => 'Sağlayıcı, sistemin okuyamadığı bir yanıt döndü: :detail',
    ],
];
