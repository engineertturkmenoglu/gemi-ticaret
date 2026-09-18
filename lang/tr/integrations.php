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
    'screening' => [
        'title' => 'Yaptırım taraması',
        'help' => 'Bu kurulumda tanımlı liste ile karşılaştırılır. Eşleşme hiçbir şeyi engellemez: kaydedilir, burada gösterilir ve bu tarafın yer aldığı operasyonlarda istisna olarak açılır.',
        'never' => 'Hiç taranmadı.',
        'no_list' => 'Tanımlı yaptırım listesi yok, bu yüzden sistem tarama yapmıyor. Açmak için SANCTIONS_LIST_PATH değerini bir CSV dosyasına ayarlayın.',
        'screen' => 'Şimdi tara',
        'again' => 'Yeniden tara',
        'when' => ':provider, liste sürümü :version',
        'clear' => ':version liste sürümünde eşleşme yok.',
        'hit' => ':count eşleşme bulundu. Aşağıda inceleyin.',
        'clear_reason' => 'Bu taraf neden bizim tarafımız değil',
        'clear_hint' => 'Tarama kaydıyla birlikte saklanır, karar sonradan gözden geçirilebilir.',
        'clear_action' => 'Eşleşmeyi temize al',
        'cleared' => 'Eşleşme temize alındı; gerekçe kayda geçti.',
        'cleared_by' => 'Temize alan: :who',
        'not_a_hit' => 'Bu taramada temize alınacak bir şey yok.',
        'reasons' => [
            'exact_name' => 'adlar aynı',
            'name_contained' => 'bir ad diğerini kapsıyor',
            'identifier' => 'kimlik numarası eşleşiyor',
        ],
    ],
    'screening_outcomes' => [
        'clear' => 'Eşleşme yok',
        'hit' => 'İncelenecek eşleşme',
        'cleared' => 'Temize alındı',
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
