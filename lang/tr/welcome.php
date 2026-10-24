<?php

declare(strict_types=1);

return [
    'title' => 'Dökme ve genel kargo için operasyon zekâsı',
    'nav' => [
        'features' => 'Özellikler',
        'flow' => 'Nasıl çalışır',
        'trust' => 'Güven',
        'login' => 'Oturum aç',
        'register' => 'Hesap oluştur',
    ],
    'hero' => [
        'eyebrow' => 'Gemiden sahaya, uçtan uca',
        'title' => 'Her ton, her saat ve her dolar mutabık.',
        'lede' => 'CargoFlow, geminin konşimentosundan sahaya ulaşan son kamyona kadar yükünüzü izler; fireyi, sürastaryayı ve fazla faturayı bulur, geri alınacak parayı zaman aşımına uğramadan önünüze koyar.',
        'primary' => 'Ücretsiz hesap oluştur',
        'secondary' => 'Oturum aç',
        'note' => 'Kurulum gerektirmez · Türkçe ve İngilizce · Şirket verileri birbirinden ayrık',
    ],
    'sample' => [
        'label' => 'Örnek görünüm',
        'vessel' => 'MV Aurora',
        'route' => 'Taranto → İskenderun',
        'status' => 'Tahliye ediliyor',
        'discharged' => 'tahliye',
        'rate' => 'Son 24 saat',
        'demurrage' => 'Sürastarya',
        'variance' => 'Kamyon → saha farkı',
        'trucks' => 'yoldaki kamyon',
    ],
    'stats' => [
        'reconcile' => ['value' => '3 yönlü', 'label' => 'konşimento ≈ draft survey ≈ kantar mutabakatı'],
        'laytime' => ['value' => 'Dakika', 'label' => 'hassasiyetinde starya ve sürastarya'],
        'audit' => ['value' => 'Hash zinciri', 'label' => 'ile değiştirilemez denetim kaydı'],
        'offline' => ['value' => 'Çevrimdışı', 'label' => 'sahada telefonla kantar fişi'],
    ],
    'features' => [
        'title' => 'Para kaybettiren her noktayı tek ekranda görün',
        'lede' => 'Rakamlar belirlenimci servislerle hesaplanır; her biri kanıtına kadar açılır ve güven etiketi taşır.',
        'items' => [
            'reconciliation' => ['title' => 'Miktar mutabakatı', 'body' => 'Konşimento, draft survey ve kantar toplamını karşılaştırır; nemi kuru tona çevirir, toleransı aşan farkı parasıyla gösterir.'],
            'laytime' => ['title' => 'Starya ve sürastarya', 'body' => 'SHINC/SHEX, tatiller, duruşlar ve "bir kez sürastaryada" kuralıyla olgu tutanağından otomatik hesap; her düzeltme gerekçesiyle görünür.'],
            'claims' => ['title' => 'Talepler ve zaman aşımı', 'body' => 'İstisnadan tek tıkla kanıt paketi, talep mektubu taslağı ve zaman aşımı geri sayımı; tespit edilenden tahsil edilene kadar izlenir.'],
            'field' => ['title' => 'Saha ve kantar', 'body' => 'İnternetsiz çalışan telefon ekranı, fiş fotoğrafında konum ve düzenleme kontrolü, Excel içe aktarma; aynı fiş iki kez sayılmaz.'],
            'finance' => ['title' => 'K/Z ve kur', 'body' => 'Her kalem kendi para biriminde, işlem günündeki kurla; fazla fatura tarifeye göre yakalanır, kur farkı ayrı satırdır.'],
            'ai' => ['title' => 'Yapay zekâ önerir, siz onaylarsınız', 'body' => 'Sözleşmeden şart, belgeden olay okur; operasyonu sade dille yorumlar. Hesap yapmaz, onaysız hiçbir şeyi değiştirmez.'],
        ],
    ],
    'flow' => [
        'title' => 'Gemiden K/Z\'ye tek zincir',
        'lede' => 'Her adım bir öncekinin kanıtına dayanır; zincir koptuğu yerde sistem sizi uyarır.',
        'steps' => [
            'vessel' => ['title' => 'Gemi', 'body' => 'Konşimento, yükleme survey\'i, AIS konumu'],
            'port' => ['title' => 'Liman', 'body' => 'Olgu tutanağı, NOR, starya'],
            'truck' => ['title' => 'Kamyon', 'body' => 'Liman kantarı, fiş fotoğrafı'],
            'site' => ['title' => 'Saha', 'body' => 'Varış kantarı, fire, tolerans'],
            'invoice' => ['title' => 'Fatura', 'body' => 'Tarife kontrolü, geçici ve kesin'],
            'pnl' => ['title' => 'K/Z', 'body' => 'Sonuç, marj, kur farkı, talepler'],
        ],
    ],
    'trust' => [
        'title' => 'Kurumsal güvenlik, ilk günden',
        'items' => [
            'tenancy' => 'Her şirketin verisi ayrıdır; başka bir şirketin kaydına hiçbir yoldan ulaşılamaz.',
            'audit' => 'Her değişiklik hash zinciriyle bağlanır; geriye dönük düzeltme fark edilir.',
            'roles' => 'Yetki rol adına değil izne bakar; para yalnızca finans yetkisi olana görünür.',
            'kvkk' => 'Şoför kimlik numaraları yalnızca şifreli özet olarak tutulur; KVKK/GDPR hazır.',
        ],
    ],
    'cta' => [
        'title' => 'İlk operasyonunuzu bugün açın',
        'lede' => 'Şirket hesabınızı oluşturun, ekibinizi davet edin, ilk geminizi ekleyin.',
    ],
    'footer' => 'Yük operasyonları, uçtan uca mutabık.',
    'panel' => [
        'headline' => 'Her ton, her saat ve her dolar mutabık.',
        'lede' => 'Konşimentodan son kamyona kadar yükü izleyin; fireyi, sürastaryayı ve fazla faturayı zaman aşımından önce yakalayın.',
        'points' => [
            'reconcile' => 'Üç yönlü miktar mutabakatı',
            'laytime' => 'Dakika hassasiyetinde starya',
            'claims' => 'Zaman aşımı takipli talepler',
        ],
        'secure' => 'Şirket verileri ayrık · Hash zincirli denetim kaydı · İki adımlı doğrulama',
        'home' => 'Ana sayfa',
    ],
];
