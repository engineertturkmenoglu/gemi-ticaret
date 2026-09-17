<?php

declare(strict_types=1);

return [
    'settings_title' => 'Yapay zekâ',
    'settings_subtitle' => 'Hangi sağlayıcı yanıtlıyor, ne için kullanıldı ve ne kadar tuttu. Yapay zekâ önerir, insan onaylar. Ödeyeceğiniz ya da hesabını vereceğiniz her rakam modelle değil kodla hesaplanır.',
    'status_title' => 'Sağlayıcı',
    'usage_title' => 'Bu ayın kullanımı',
    'usage_since' => ':date tarihinden bu yana, şirket saat diliminde.',
    'log_title' => 'Son çağrılar',
    'log_help' => 'İstemler ve yanıtlar burada saklanmaz: bu bir kullanım kaydı, döküm değil.',
    'no_usage' => 'Henüz hiç yapay zekâ çağrısı yapılmadı.',
    'test' => 'Bağlantıyı test et',
    'test_help' => 'İçinde hiçbir operasyon verisi olmayan sabit bir selam gönderir.',
    'disabled_help' => 'Yapay zekâ kapalı. Bütün ekranlar onsuz çalışır; onu kullanacak özellikler tahmin yürütmek yerine kapalı olduğunu söyler.',
    'state' => [
        'on' => 'Hazır',
        'off' => 'Kapalı',
    ],
    'fields' => [
        'state' => 'Durum',
        'provider' => 'Sağlayıcı',
        'model' => 'Model',
        'spent' => 'Bu ay harcanan',
        'purpose' => 'Kullanım amacı',
        'calls' => 'Çağrı',
        'failed' => 'Başarısız',
        'tokens' => 'Jeton',
        'cost' => 'Maliyet (USD)',
        'when' => 'Zaman',
        'who' => 'İsteyen',
        'latency' => 'Süre',
        'result' => 'Sonuç',
    ],
    'purposes' => [
        'connection_test' => 'Bağlantı testi',
        'explain_operation' => 'Bu operasyonu açıkla',
        'extract_contract' => 'Sözleşme çıkarımı',
        'extract_sof' => 'Olgu tutanağı çıkarımı',
        'executive_reading' => 'Yönetici yorumu',
        'claim_letter' => 'Talep mektubu taslağı',
    ],
    'statuses' => [
        'succeeded' => 'Yanıtlandı',
        'failed' => 'Başarısız',
        'refused' => 'Gönderilmedi',
    ],
    'errors' => [
        'disabled' => 'Bu kurulumda yapay zekâ kapalı.',
        'not_configured' => 'Tanımlı bir yapay zekâ sağlayıcısı yok: ortama model ve API anahtarı ekleyin.',
        'transport' => 'Sağlayıcıya ulaşılamadı: :detail',
        'empty' => 'Sağlayıcı boş yanıt döndü.',
        'budget' => 'Bu ayın yapay zekâ bütçesi (:detail USD) doldu; başka çağrı yapılmıyor.',
    ],
    'flash' => [
        'tested' => ':model :ms ms içinde yanıtladı: :answer',
    ],
];
