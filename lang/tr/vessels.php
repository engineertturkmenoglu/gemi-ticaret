<?php

declare(strict_types=1);

return [
    'title' => 'Gemiler',
    'subtitle' => 'Şirketinizin kiraladığı, nomine ettiği veya yük teslim aldığı gemiler.',
    'new' => 'Yeni gemi',
    'edit' => 'Gemiyi düzenle',
    'search' => 'Ad veya IMO numarası ara',
    'all_types' => 'Tüm tipler',
    'empty' => 'Filtrelerinize uyan gemi yok.',
    'fetch' => 'Bilgileri getir',
    'fetch_help' => 'Boş alanları bağlı gemi veri sağlayıcısından doldurur. Girdiğiniz değerler asla değiştirilmez.',
    'source' => 'Bilgi kaynağı: :source, :time',
    'fields' => [
        'name' => 'Ad',
        'vessel_type' => 'Tip',
        'imo_number' => 'IMO numarası',
        'flag_country_code' => 'Bayrak',
        'mmsi' => 'MMSI',
        'call_sign' => 'Çağrı işareti',
        'year_built' => 'İnşa yılı',
        'deadweight' => 'Taşıma kapasitesi (DWT)',
        'deadweight_unit' => 'Birim',
        'gross_tonnage' => 'Gros tonaj',
        'notes' => 'Notlar',
    ],
    'types' => [
        'bulk_carrier' => 'Dökme yük gemisi',
        'general_cargo' => 'Genel yük gemisi',
        'multipurpose' => 'Çok amaçlı',
        'tanker' => 'Tanker',
        'container' => 'Konteyner gemisi',
        'roro' => 'Ro-Ro',
        'barge' => 'Mavna',
        'other' => 'Diğer',
    ],
    'errors' => [
        'invalid_imo' => 'Geçerli bir IMO numarası değil (geçerli kontrol hanesiyle 7 rakam).',
        'imo_exists' => 'Şirketinizde bu IMO numarasına sahip bir gemi zaten var.',
    ],
    'flash' => [
        'saved' => 'Gemi kaydedildi.',
        'fetched' => 'Sağlayıcıdan :count alan dolduruldu.|Sağlayıcıdan :count alan dolduruldu.',
        'nothing_fetched' => 'Sağlayıcı bu gemi için yeni bilgi döndürmedi.',
    ],
];
