<?php

declare(strict_types=1);

return [
    'title' => 'Gemi miktarları',
    'open' => 'Miktarlar',
    'subtitle' => ':commodity · :load → :discharge. Mutabakatta karşılaştırılan konşimento, draft survey ve gemi rakamları.',
    'none' => 'Henüz girilmedi.',
    'record' => 'Rakam kaydet',
    'record_help' => 'Rakamı rapordaki gibi girin. Saatler, rakamın ait olduğu limanın yerel saatidir.',
    'submit' => 'Rakamı kaydet',
    'correct' => 'Düzelt',
    'moisture_value' => 'rutubet %:pct',
    'dry' => 'kuru :quantity',
    'as_captured' => ':value :unit olarak girildi',
    'by_surveyor' => 'sörveyör :name',
    'reference_value' => 'ref. :reference',
    'kinds' => [
        'bill_of_lading' => 'Konşimento',
        'load_draft_survey' => 'Yükleme limanı draft survey',
        'discharge_draft_survey' => 'Tahliye limanı draft survey',
        'ship_figure_load' => 'Yüklemede gemi rakamı',
        'ship_figure_discharge' => 'Tahliyede gemi rakamı',
    ],
    'fields' => [
        'kind' => 'Rakam',
        'quantity' => 'Miktar',
        'unit' => 'Birim',
        'measured_at' => 'Rakam tarihi',
        'confidence' => 'Güvenilirlik',
        'moisture_pct' => 'Rutubet (%)',
        'surveyor' => 'Sörveyör',
        'source_document' => 'Kaynak belge',
        'reference' => 'Rapor / konşimento no',
        'notes' => 'Notlar',
    ],
    'hints' => [
        'measured_at' => 'Rakamın belirlendiği limanın yerel saati.',
        'moisture' => 'Yaş baz. Kuru miktarların karşılaştırılmasında kullanılır.',
    ],
    'errors' => [
        'positive' => 'Miktar sıfırdan büyük olmalıdır.',
        'confidence' => 'Doğrulanmış, sörveyör, tahmini veya itirazlı seçin.',
        'moisture_not_governed' => 'Bu emtia rutubete tabi değil; rutubeti boş bırakın veya emtiayı değiştirin.',
        'moisture_range' => 'Rutubet %0 veya üzeri ve %100\'ün altında olmalıdır.',
        'not_a_surveyor' => 'Seçilen taraf bir sörveyör değil.',
        'document_not_in_operation' => 'Kaynak belge bu operasyona ekli olmalıdır.',
    ],
    'flash' => [
        'recorded' => 'Rakam kaydedildi.',
        'corrected' => 'Rakam düzeltildi; önceki rakam saklanıyor.',
    ],
];
