<?php

declare(strict_types=1);

return [
    'rates_title' => 'Kurlar',
    'rates_subtitle' => 'Tutarları :currency para birimine ve sözleşme para birimleri arasında çevirmek için kullanılan kurlar. Her kurun kaynağı ve tarihi vardır; kur olmadan çevrim yapılmaz.',
    'add_rate' => 'Kur ekle',
    'add_rate_help' => '1 baz para birimi = kur karşıt para birimi. Aynı çift, tarih ve kaynak yeniden girilirse o kur güncellenir.',
    'rates_list' => 'Kayıtlı kurlar',
    'no_rates' => 'Henüz kur girilmedi.',
    'platform_rate' => 'Platform',
    'company_rate' => 'Şirket',
    'fields' => [
        'base' => 'Baz',
        'quote' => 'Karşıt',
        'rate' => 'Kur',
        'rate_date' => 'Tarih',
        'source' => 'Kaynak',
        'pair' => 'Çift',
        'scope' => 'Giriş kaynağı',
    ],
    'hints' => [
        'source' => 'ör. TCMB, ECB, banka kotasyonu',
    ],
    'errors' => [
        'rate' => 'İki farklı bilinen para birimi için pozitif bir kur girin.',
        'source' => 'Kurun kaynağını yazın.',
        'future_date' => 'Kur tarihi gelecekte olamaz.',
        'platform_rate' => 'Platform kurları silinemez; kendi kurunuzu ekleyin.',
    ],
    'flash' => [
        'rate_saved' => 'Kur kaydedildi.',
        'rate_deleted' => 'Kur silindi.',
    ],
];
