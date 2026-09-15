<?php

declare(strict_types=1);

return [
    'title' => 'Limanlar',
    'subtitle' => 'Tüm şirketlerin paylaştığı referans limanlar ile şirketinizin tanımladığı liman, terminal ve iskeleler. Operasyonel olaylar her zaman limanın kendi saat diliminde gösterilir.',
    'new' => 'Yeni liman',
    'edit' => 'Limanı düzenle',
    'search' => 'Ad veya UN/LOCODE ara',
    'all_countries' => 'Tüm ülkeler',
    'all_scopes' => 'Tüm limanlar',
    'scope_global' => 'Referans limanlar',
    'scope_company' => 'Bizim limanlarımız',
    'reference' => 'Referans',
    'company_defined' => 'Şirket tanımlı',
    'reference_notice' => 'Referans limanlar CargoFlow tarafından yönetilir ve düzenlenemez. Farklı bilgilere ihtiyacınız varsa kendi limanınızı tanımlayın.',
    'local_time' => 'Şu anki yerel saat',
    'empty' => 'Filtrelerinize uyan liman yok.',
    'fields' => [
        'name' => 'Ad',
        'unlocode' => 'UN/LOCODE',
        'country_code' => 'Ülke',
        'timezone' => 'Saat dilimi',
        'latitude' => 'Enlem',
        'longitude' => 'Boylam',
    ],
    'hints' => [
        'unlocode' => 'Beş karakter, ör. TRISK. Özel terminal veya iskeleler için boş bırakın.',
        'timezone' => 'Zorunlu: olay tutanakları ve starya limanın yerel saatini kullanır.',
    ],
    'errors' => [
        'unlocode_exists' => 'Bu UN/LOCODE ile bir liman zaten var.',
    ],
    'flash' => [
        'saved' => 'Liman kaydedildi.',
    ],
];
