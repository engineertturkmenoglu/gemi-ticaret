<?php

declare(strict_types=1);

return [
    'title' => 'Şirket ayarları',
    'saved' => 'Şirket ayarları kaydedildi.',
    'sections' => [
        'identity' => 'Şirket',
        'regional' => 'Dil ve zaman',
        'regional_help' => 'Kendi tercihini belirlememiş üyeler için varsayılanlar. Zamanlar her zaman UTC olarak saklanır.',
        'figures' => 'Para birimi ve birimler',
        'figures_help' => 'Rakamların nasıl gösterileceği. Kayıtlı tutarlar orijinal para biriminde, miktarlar temel birimde saklanır; bu ayarları değiştirmek kayıtlı veriyi asla değiştirmez.',
    ],
    'fields' => [
        'name' => 'Şirket adı',
        'country_code' => 'Ülke',
        'default_locale' => 'Varsayılan dil',
        'default_timezone' => 'Varsayılan saat dilimi',
        'reporting_currency' => 'Raporlama para birimi',
        'mass_unit' => 'Ağırlık görüntüleme birimi',
        'volume_unit' => 'Hacim görüntüleme birimi',
    ],
    'hints' => [
        'default_locale' => 'Üyeler bunu profillerinden değiştirebilir.',
        'default_timezone' => 'Liman olayları her zaman liman saat diliminde gösterilir.',
        'reporting_currency' => 'Farklı para birimlerindeki toplamlar her zaman kullanılan kuru, kaynağını ve tarihini gösterir.',
    ],
];
